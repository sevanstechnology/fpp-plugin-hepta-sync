#!/usr/bin/env python3
"""Hepta Sync for Falcon Player (FPP) - (c) Sevans Technology

Runs on the show player. Watches what FPP is playing and tells the Hepta Sync cloud
exactly where the soundtrack is, on the shared Hepta Sync clock, so every phone can play
along. Also uploads the show's audio files and publishes the playlist and next show time.

Only outbound HTTPS is used: FPP never has to be reachable from the internet.
Python 3 standard library only.
"""
import hashlib
import json
import os
import shutil
import subprocess
import tempfile
import socket
import struct
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

PLUGIN = "fpp-plugin-hepta-sync"
MEDIA_DIR = os.environ.get("FPP_MEDIA_DIR", "/home/fpp/media")
CONFIG = os.path.join(MEDIA_DIR, "config", f"plugin.{PLUGIN}.json")
STATUS_FILE = os.path.join(MEDIA_DIR, "tmp", "hepta-sync-status.json")
LOG_FILE = os.path.join(MEDIA_DIR, "logs", "hepta-sync.log")
UPLOAD_ALL_FLAG = os.path.join(MEDIA_DIR, "tmp", "hepta-sync-upload-all")
FPP_API = os.environ.get("HEPTA_FPP_API", "http://127.0.0.1/api")
MUSIC_DIR = os.path.join(MEDIA_DIR, "music")
VERSION = "2026.12.07.5"

MULTISYNC_PORT = 32320
MULTISYNC_GROUP = "239.70.80.80"

DEFAULTS = {
    "enabled": True,
    "server": "https://sevans.io/xlights",
    "show": "blossom-time",
    "key": "",
    "uploadMedia": True,
    "offsetMs": 0,          # positive = phones play later
    "name": "",
    "address": "",
    "lat": None,
    "lng": None,
    "message": "",
    "showTimes": [],         # e.g. ["Nightly 5:00 - 10:00 PM", "Fri & Sat until 11 PM"]
    "links": [],             # e.g. [{"label": "Support the show", "url": "https://buymeacoffee.com/..."}]
    "multisync": True,       # also listen for FPP MultiSync packets (more precise than polling)
}


def log(*a):
    line = time.strftime("%Y-%m-%d %H:%M:%S ") + " ".join(str(x) for x in a)
    print(line, flush=True)
    try:
        os.makedirs(os.path.dirname(LOG_FILE), exist_ok=True)
        if os.path.exists(LOG_FILE) and os.path.getsize(LOG_FILE) > 2_000_000:
            os.replace(LOG_FILE, LOG_FILE + ".1")
        with open(LOG_FILE, "a") as f:
            f.write(line + "\n")
    except OSError:
        pass


def mono_ms():
    return time.monotonic() * 1000.0


class Config:
    def __init__(self):
        self.data = dict(DEFAULTS)
        self.mtime = 0

    def reload(self):
        try:
            m = os.path.getmtime(CONFIG)
        except OSError:
            return False
        if m == self.mtime:
            return False
        try:
            with open(CONFIG) as f:
                d = json.load(f)
            self.data = {**DEFAULTS, **d}
            self.mtime = m
            return True
        except (OSError, ValueError) as e:
            log("config unreadable:", e)
            return False

    def __getitem__(self, k):
        return self.data.get(k, DEFAULTS.get(k))

    @property
    def ready(self):
        return bool(self["enabled"] and self["server"] and self["show"] and self["key"])


cfg = Config()
status = {"version": VERSION, "started": int(time.time()), "errors": []}
status_lock = threading.Lock()


def set_status(**kw):
    with status_lock:
        status.update(kw)
        status["updated"] = int(time.time())
        try:
            os.makedirs(os.path.dirname(STATUS_FILE), exist_ok=True)
            tmp = STATUS_FILE + ".tmp"
            with open(tmp, "w") as f:
                json.dump(status, f)
            os.replace(tmp, STATUS_FILE)
        except OSError:
            pass


def note_error(msg):
    log("ERROR", msg)
    with status_lock:
        errs = status.setdefault("errors", [])
        errs.append({"t": int(time.time()), "msg": str(msg)[:300]})
        del errs[:-8]
    set_status()


# ---------------------------------------------------------------------------- HTTP helpers
def http(method, url, body=None, headers=None, timeout=8, raw=False):
    h = {"User-Agent": f"hepta-sync-fpp/{VERSION}"}
    if headers:
        h.update(headers)
    data = None
    if body is not None and not hasattr(body, "read"):
        data = json.dumps(body).encode()
        h.setdefault("Content-Type", "application/json")
    elif body is not None:
        data = body
    req = urllib.request.Request(url, data=data, headers=h, method=method)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        payload = r.read()
        if raw:
            return r, payload
        return json.loads(payload or b"null")


def cloud(method, path, body=None, timeout=8, **kw):
    headers = {"Authorization": f"Bearer {cfg['key']}"}
    headers.update(kw.pop("headers", {}))
    url = cfg["server"].rstrip("/") + path
    return http(method, url, body, headers, timeout, **kw)


def fpp(path, timeout=2):
    return http("GET", FPP_API + path, timeout=timeout)


# ---------------------------------------------------------------------------- clock
class Clock:
    """Offset between this Pi's monotonic clock and the Hepta Sync server clock."""

    def __init__(self):
        self.samples = []
        self.offset = None
        self.rtt = None
        self.lock = threading.Lock()

    def sample(self):
        url = cfg["server"].rstrip("/") + "/api/time"
        t0 = mono_ms()
        d = http("GET", url, timeout=4)
        t1 = mono_ms()
        return {"rtt": t1 - t0, "offset": d["t"] - (t0 + t1) / 2, "at": t1}

    def burst(self, n=6):
        try:
            self.sample()  # warm the connection; not used
        except Exception:
            pass
        got, last = 0, None
        for _ in range(n):
            try:
                s = self.sample()
                with self.lock:
                    self.samples.append(s)
                    self.samples = [x for x in self.samples if s["at"] - x["at"] < 600_000][-40:]
                    best = min(self.samples, key=lambda x: x["rtt"])
                    good = sorted(x["offset"] for x in self.samples if x["rtt"] <= best["rtt"] * 1.25 + 3)
                    self.offset = good[len(good) // 2]
                    self.rtt = best["rtt"]
                got += 1
            except Exception as e:
                last = e
            time.sleep(0.08)
        if not got:
            raise RuntimeError(f"can't reach {cfg['server']}: {last}")

    def server_now(self, at_mono=None):
        if self.offset is None:
            return None
        return (mono_ms() if at_mono is None else at_mono) + self.offset


clock = Clock()


def clock_thread():
    while True:
        if cfg.ready:
            try:
                clock.burst(6)
                set_status(clockOffsetMs=round(clock.offset, 1), clockRttMs=round(clock.rtt, 1), cloud="ok")
            except Exception as e:
                set_status(cloud="unreachable")
                note_error(e)
                time.sleep(10)
                continue
        time.sleep(30)


# ---------------------------------------------------------------------------- what's playing
class Tracker:
    """Turns observations (file, position, when) into one steady estimate of when the
    current track started, on the server clock."""

    def __init__(self):
        self.lock = threading.Lock()
        self.file = ""
        self.state = "idle"
        self.starts = []        # recent estimates of track start (server ms)
        self.source = ""        # "multisync" or "poll"
        self.last_ms_packet = 0  # monotonic ms of the last MultiSync media packet
        self.changed = threading.Event()

    def observe(self, state, file, pos_ms, at_mono, source):
        if source == "poll" and mono_ms() - self.last_ms_packet < 2500 and state == self.state and file == self.file:
            return  # MultiSync is feeding us; it is the more precise source
        with self.lock:
            if state != self.state or file != self.file:
                self.state, self.file = state, file
                self.starts = []
                self.changed.set()
            if state == "playing" and pos_ms is not None:
                now = clock.server_now(at_mono)
                if now is None:
                    return
                self.starts.append(now - pos_ms)
                self.starts = self.starts[-12:]
                self.source = source
            elif state == "paused":
                self.paused_pos = pos_ms or 0

    def estimate(self):
        with self.lock:
            if self.state != "playing" or not self.starts:
                return self.state, self.file, None
            s = sorted(self.starts)
            return self.state, self.file, s[len(s) // 2]


tracker = Tracker()


def parse_pos(st):
    """(position in ms, True if FPP reports it finer than whole seconds)"""
    for k in ("milliseconds_elapsed", "seconds_played", "seconds_elapsed"):
        v = st.get(k)
        if v in (None, ""):
            continue
        try:
            f = float(v)
        except (TypeError, ValueError):
            continue
        if k.startswith("milli"):
            return f, True
        return f * 1000.0, ("." in str(v))
    return None, False


def parse_pos_ms(st):
    return parse_pos(st)[0]


last_status = {}


def poll_thread():
    """Poll FPP's status. When FPP only reports whole seconds, poll quickly and use the
    moment the second ticks over, which pins the position to within one poll interval."""
    global last_status
    prev = None  # (pos_ms, mid_mono, file)
    coarse = False
    while True:
        if not cfg.ready:
            time.sleep(2)
            continue
        t0 = mono_ms()
        try:
            st = fpp("/fppd/status", timeout=1.5)
        except Exception:
            set_status(fpp="unreachable")
            time.sleep(2)
            continue
        t1 = mono_ms()
        mid = (t0 + t1) / 2
        last_status = st or {}
        name = (st.get("status_name") or "").lower()
        song = st.get("current_song") or ""
        pos, fine = parse_pos(st)
        if name == "playing" and song and pos is not None:
            coarse = not fine
            if not coarse:
                tracker.observe("playing", song, pos, mid, "poll")
            elif prev and prev[2] == song and pos - prev[0] == 1000 and t1 - prev[1] < 400:
                # the second ticked between the last poll and this one
                tracker.observe("playing", song, pos, (prev[1] + mid) / 2, "poll")
            elif tracker.file != song or tracker.state != "playing":
                tracker.observe("playing", song, pos + 500, mid, "poll")  # rough until the first tick
            prev = (pos, mid, song)
        elif name == "paused" and song:
            tracker.observe("paused", song, pos, mid, "poll")
            prev = None
        else:
            tracker.observe("idle", "", None, t1, "poll")
            prev = None
        set_status(fpp="ok", fppState=name, positionResolution="1s" if coarse else "fine")
        time.sleep(0.05 if coarse else 0.25)


def multisync_thread():
    """Listen for FPP's own MultiSync media packets (sent when MultiSync is enabled)."""
    if not cfg["multisync"]:
        return
    try:
        s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM, socket.IPPROTO_UDP)
        s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        if hasattr(socket, "SO_REUSEPORT"):
            try:
                s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEPORT, 1)
            except OSError:
                pass
        s.bind(("", MULTISYNC_PORT))
        mreq = struct.pack("4sl", socket.inet_aton(MULTISYNC_GROUP), socket.INADDR_ANY)
        s.setsockopt(socket.IPPROTO_IP, socket.IP_ADD_MEMBERSHIP, mreq)
    except OSError as e:
        log("FPP itself is using the MultiSync port, so timing comes from FPP's status instead (precise to the millisecond on FPP 7+)")
        set_status(multisync="unavailable")
        return
    log("listening for FPP MultiSync packets")
    set_status(multisync="listening")
    while True:
        try:
            pkt, _ = s.recvfrom(1500)
        except OSError:
            time.sleep(1)
            continue
        at = mono_ms()
        if len(pkt) < 7 or pkt[:4] != b"FPPD" or pkt[4] != 1:  # CTRL_PKT_SYNC
            continue
        body = pkt[7:]
        if len(body) < 10:
            continue
        sync_type, file_type, _frame, secs = struct.unpack("<BBIf", body[:10])
        if file_type != 1:  # SYNC_FILE_MEDIA only
            continue
        fname = body[10:].split(b"\0", 1)[0].decode("utf-8", "replace")
        fname = os.path.basename(fname)
        if sync_type == 2:  # SYNC_PKT_SYNC
            tracker.last_ms_packet = at
            tracker.observe("playing", fname, secs * 1000.0, at, "multisync")
            set_status(multisync="receiving")
        elif sync_type == 0:  # START
            tracker.last_ms_packet = at
            tracker.observe("playing", fname, 0.0, at, "multisync")
        elif sync_type == 1:  # STOP
            tracker.last_ms_packet = at
            tracker.observe("idle", "", None, at, "multisync")


# ---------------------------------------------------------------------------- media details
meta_cache = {}


def media_meta(name):
    if name in meta_cache:
        return meta_cache[name]
    title, artist, duration = os.path.splitext(name)[0], "", 0.0
    try:
        m = fpp("/media/" + urllib.parse.quote(name) + "/meta", timeout=5) or {}
        fmt = m.get("format", {}) or {}
        tags = {k.lower(): v for k, v in (fmt.get("tags") or {}).items()}
        title = tags.get("title") or title
        artist = tags.get("artist") or tags.get("album_artist") or ""
        duration = float(fmt.get("duration") or 0)
    except Exception:
        pass
    meta_cache[name] = {"file": name, "title": title, "artist": artist, "duration": round(duration, 2)}
    return meta_cache[name]


def sender_thread():
    """Push the timeline to the cloud whenever it changes, plus a heartbeat."""
    last = {"state": None, "file": None, "start": None, "sent": 0}
    while True:
        tracker.changed.wait(0.5)
        tracker.changed.clear()
        if not cfg.ready or clock.offset is None:
            continue
        state, file, start = tracker.estimate()
        if state == "playing" and start is None:
            continue  # wait for the first position
        now = clock.server_now()
        start_adj = start + float(cfg["offsetMs"] or 0) if start is not None else None
        changed = state != last["state"] or file != last["file"]
        drift = start_adj is not None and last["start"] is not None and abs(start_adj - last["start"]) > 6
        beat = now - last["sent"] > 5000
        if not (changed or drift or beat):
            continue
        if drift and not changed and now - last["sent"] < 1000:
            continue  # don't chatter while estimates settle
        body = {"status": state, "file": file, "atMs": round(now)}
        if state == "playing":
            body["posMs"] = round(now - start_adj)
        elif state == "paused":
            body["posMs"] = round(getattr(tracker, "paused_pos", 0) or 0)
        if file:
            m = media_meta(file)
            body.update(title=m["title"], artist=m["artist"], duration=m["duration"])
            if cfg["uploadMedia"]:
                uploader.want(file, urgent=True)
        if changed:
            body["force"] = True
        try:
            r = cloud("POST", f"/api/show/{cfg['show']}/state", body, timeout=5)
            last.update(state=state, file=file, start=start_adj, sent=now)
            set_status(lastSend=int(time.time()), listeners=r.get("listeners", 0), nowPlaying=file if state == "playing" else "",
                       source=tracker.source, cloud="ok")
            if changed:
                log("now", state, file or "")
        except urllib.error.HTTPError as e:
            note_error(f"state update refused: {e.code} {e.read()[:200]!r}")
            # make the page say why instead of showing a stale "Connected"
            set_status(cloud={401: "key not accepted - check the show code and key", 403: "show paused", 404: "no show with that code"}.get(e.code, f"refused ({e.code})"))
            time.sleep(5)
        except Exception as e:
            note_error(f"state update failed: {e}")
            time.sleep(2)


# ---------------------------------------------------------------------------- uploads
class Uploader:
    def __init__(self):
        self.queue = []
        self.cv = threading.Condition()
        self.done = {}  # name -> (size, mtime, sha)
        self.art_done = {}  # name -> mtime

    def want(self, name, urgent=False):
        with self.cv:
            if name in self.queue:
                if urgent:
                    self.queue.remove(name)
                    self.queue.insert(0, name)
                return
            if self._fresh(name):
                return
            self.queue.insert(0, name) if urgent else self.queue.append(name)
            self.cv.notify()

    def _fresh(self, name):
        p = os.path.join(MUSIC_DIR, name)
        try:
            st = os.stat(p)
        except OSError:
            return True  # nothing to upload
        d = self.done.get(name)
        return bool(d and d[0] == st.st_size and d[1] == st.st_mtime)

    def run(self):
        while True:
            with self.cv:
                while not self.queue:
                    self.cv.wait()
                name = self.queue.pop(0)
            if not cfg.ready or not cfg["uploadMedia"]:
                continue
            try:
                self.upload(name)
            except Exception as e:
                note_error(f"upload {name}: {e}")
                time.sleep(5)

    def upload(self, name):
        p = os.path.join(MUSIC_DIR, name)
        if not os.path.isfile(p):
            return
        st = os.stat(p)
        h = hashlib.sha256()
        with open(p, "rb") as f:
            for chunk in iter(lambda: f.read(1 << 20), b""):
                h.update(chunk)
        sha = h.hexdigest()
        path = f"/api/show/{cfg['show']}/media/{urllib.parse.quote(name)}"
        try:
            r, _ = cloud("HEAD", path, raw=True)
            if (r.headers.get("X-Hepta-Sha256") or "") == sha:
                self.done[name] = (st.st_size, st.st_mtime, sha)
                set_status(uploaded=sorted(self.done))
                self.upload_art(name, p, st.st_mtime)
                return
        except urllib.error.HTTPError as e:
            if e.code != 404:
                raise
        log("uploading", name, f"{st.st_size / 1e6:.1f} MB")
        set_status(uploading=name)
        with open(p, "rb") as f:
            cloud("PUT", path, f, timeout=300, headers={
                "Content-Length": str(st.st_size), "Content-Type": guess_type(name), "X-Hepta-Sha256": sha})
        self.done[name] = (st.st_size, st.st_mtime, sha)
        set_status(uploading="", lastUpload=name, uploaded=sorted(self.done))
        log("uploaded", name)
        self.upload_art(name, p, st.st_mtime)

    def upload_art(self, name, path, mtime):
        """Send the album art inside the song file (if any) so phones can show it."""
        if self.art_done.get(name) == mtime:
            return
        ffmpeg = shutil.which("ffmpeg")
        if not ffmpeg:
            self.art_done[name] = mtime
            return
        fd, out = tempfile.mkstemp(suffix=".jpg")
        os.close(fd)
        try:
            subprocess.run([ffmpeg, "-y", "-loglevel", "error", "-i", path, "-an", "-frames:v", "1",
                            "-vf", "scale='min(500,iw)':-2", out], timeout=60, check=False,
                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            size = os.path.getsize(out)
            if size > 0:
                with open(out, "rb") as f:
                    cloud("PUT", f"/api/show/{cfg['show']}/art/{urllib.parse.quote(name)}?from=file", f, timeout=60,
                          headers={"Content-Length": str(size), "Content-Type": "image/jpeg"})
                log("album art sent for", name)
            self.art_done[name] = mtime
        except Exception as e:
            note_error(f"album art {name}: {e}")
        finally:
            try:
                os.remove(out)
            except OSError:
                pass


def guess_type(name):
    ext = name.rsplit(".", 1)[-1].lower()
    return {"mp3": "audio/mpeg", "m4a": "audio/mp4", "aac": "audio/aac", "ogg": "audio/ogg", "wav": "audio/wav",
            "flac": "audio/flac", "mp4": "video/mp4"}.get(ext, "application/octet-stream")


uploader = Uploader()


# ---------------------------------------------------------------------------- show info
def playlist_media(name, depth=0):
    """Media files in an FPP playlist, in order (nested playlists included)."""
    out = []
    if not name or depth > 3:
        return out
    try:
        pl = fpp("/playlist/" + urllib.parse.quote(name), timeout=4) or {}
    except Exception:
        return out
    for section in ("leadIn", "mainPlaylist"):
        for e in pl.get(section) or []:
            if e.get("enabled") is False:
                continue
            t = e.get("type")
            if t in ("both", "media") and e.get("mediaName"):
                out.append(e["mediaName"])
            elif t == "playlist" and e.get("name"):
                out.extend(playlist_media(e["name"], depth + 1))
    return out


sysinfo = {}


def player_details():
    global sysinfo
    if not sysinfo:
        try:
            si = fpp("/system/info", timeout=4) or {}
            sysinfo = {"fpp": str(si.get("Version") or si.get("version") or ""), "platform": str(si.get("Variant") or si.get("Platform") or ""),
                       "host": str(si.get("HostName") or "")}
        except Exception:
            sysinfo = {"fpp": "", "platform": "", "host": ""}
    with status_lock:
        st = dict(status)
    timing = "MultiSync" if st.get("multisync") == "receiving" else "status polling"
    return {**sysinfo, "plugin": VERSION, "timing": timing, "resolution": st.get("positionResolution", ""),
            "offsetMs": cfg["offsetMs"] or 0, "clockRttMs": round(clock.rtt or 0, 1)}


def parse_next_start(text):
    """'Mon Dec  7 @ 05:11 PM - (Everyday)' -> {"start": epoch ms, "label": text}, in this FPP's local time."""
    import datetime
    try:
        part = " ".join(text.split(" - ")[0].replace("@", " ").split())  # 'Mon Dec 7 05:11 PM'
        now = datetime.datetime.now()
        dt = datetime.datetime.strptime(f"{part} {now.year}", "%a %b %d %I:%M %p %Y")
        if dt < now - datetime.timedelta(days=180):
            dt = dt.replace(year=now.year + 1)
        return {"start": int(time.mktime(dt.timetuple()) * 1000), "label": text.split(" - ")[0].strip()}
    except (ValueError, OverflowError):
        return {"start": 0, "label": text.split(" - ")[0].strip()}


def info_thread():
    last_body, last_sent = None, 0
    while True:
        time.sleep(3)
        if not cfg.ready:
            continue
        st = last_status or {}
        sched = st.get("scheduler") or {}
        cur = (st.get("current_playlist") or {}).get("playlist") or ""
        nxt = (sched.get("nextPlaylist") or {})
        np = st.get("next_playlist") or {}  # FPP 10: {"playlist": ..., "start_time": "Mon Dec  7 @ 05:11 PM - (Everyday)"}
        name = cur or nxt.get("playlistName") or np.get("playlist") or ""
        files = playlist_media(name)
        songs = [media_meta(f) for f in files]
        up_next = None
        playing = st.get("current_song") or ""
        if playing in files:
            i = files.index(playing)
            if i + 1 < len(files):
                up_next = songs[i + 1]
        next_show = None
        start = nxt.get("scheduledStartTime")
        if start:
            try:
                next_show = {"start": int(float(start) * 1000), "label": nxt.get("scheduledStartTimeStr", "")}
            except (TypeError, ValueError):
                pass
        elif np.get("start_time"):
            next_show = parse_next_start(np["start_time"])
        body = {
            "playlist": songs, "upNext": up_next, "nextShow": next_show,
            "showTimes": [s for s in (cfg["showTimes"] or []) if s], "message": cfg["message"] or "",
            "links": cfg["links"] or [], "address": cfg["address"] or "",
        }
        if cfg["name"]:
            body["name"] = cfg["name"]
        if cfg["lat"] not in (None, "") and cfg["lng"] not in (None, ""):
            try:
                body["lat"], body["lng"] = float(cfg["lat"]), float(cfg["lng"])
            except (TypeError, ValueError):
                pass
        if cfg["uploadMedia"]:
            for f in files:
                uploader.want(f)
        if os.path.exists(UPLOAD_ALL_FLAG):
            try:
                os.remove(UPLOAD_ALL_FLAG)
                for f in sorted(os.listdir(MUSIC_DIR)):
                    if not f.startswith("."):
                        uploader.want(f)
                log("queued every file in the music folder for upload")
            except OSError as e:
                note_error(e)
        if body != last_body or time.time() - last_sent > 600:
            try:
                cloud("POST", f"/api/show/{cfg['show']}/info", {**body, "source": player_details()})
                last_body, last_sent = body, time.time()
                set_status(lastInfo=int(time.time()), playlist=name)
            except Exception as e:
                note_error(f"info update failed: {e}")
                time.sleep(20)


# ---------------------------------------------------------------------------- song requests
def request_thread():
    """Paid song requests ("buy me a coffee, pick a song"): queue the song to play right after the current one.
    Uses FPP's "Insert Playlist After Current" command on the running playlist, limited to the requested item."""
    while True:
        time.sleep(6)
        if not cfg.ready:
            continue
        try:
            nxt = (cloud("GET", f"/api/show/{cfg['show']}/requests/next", timeout=6) or {}).get("request")
            if not nxt:
                continue
            st = fpp("/fppd/status", timeout=2) or {}
            name = (st.get("current_playlist") or {}).get("playlist") or ""
            if st.get("status_name") != "playing" or not name:
                continue  # only while a playlist is running
            pl = fpp("/playlist/" + urllib.parse.quote(name), timeout=4) or {}
            items = [e for e in (pl.get("mainPlaylist") or [])]
            pos = next((i + 1 for i, e in enumerate(items) if e.get("enabled") is not False and e.get("mediaName") == nxt["file"]), 0)
            if not pos:
                log("request: not in the running playlist:", nxt["file"])
                cloud("POST", f"/api/show/{cfg['show']}/requests/{nxt['id']}", {"status": "declined"}, timeout=6)
                continue
            http("POST", FPP_API + "/command", {"command": "Insert Playlist After Current", "args": [name, str(pos), str(pos), "false"]}, timeout=4)
            cloud("POST", f"/api/show/{cfg['show']}/requests/{nxt['id']}", {"status": "queued"}, timeout=6)
            log("request queued next:", nxt.get("title") or nxt["file"], "for", nxt.get("name") or "a visitor")
        except Exception as e:
            note_error(f"song request: {e}")
            time.sleep(10)


def config_thread():
    while True:
        set_status(configured=cfg.ready)  # keeps the plugin page's "running" check fresh
        if cfg.reload():
            log("config loaded:", cfg["server"], cfg["show"] or "(no show set)", "enabled" if cfg["enabled"] else "disabled")
            clock.samples, clock.offset = [], None
            tracker.changed.set()
        time.sleep(5)


def main():
    cfg.reload()
    log(f"Hepta Sync for FPP {VERSION} starting")
    set_status(state="running")
    for fn in (config_thread, clock_thread, poll_thread, multisync_thread, sender_thread, info_thread, uploader.run, request_thread):
        threading.Thread(target=fn, daemon=True, name=fn.__name__).start()
    while True:
        time.sleep(3600)


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        sys.exit(0)
