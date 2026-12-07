<?php
// Hepta Show Sync for FPP - (c) Sevans Technology
// One page with Status, Connection, Show page, Songs and Log tabs, in the same look as Smart Home Tools.
// The stylesheet and Sevans artwork are inlined so the page works however FPP serves plugin files.
$hsDir = __DIR__;
function hsInline($rel) {
  global $hsDir;
  $p = $hsDir . "/" . $rel;
  return is_readable($p) ? file_get_contents($p) : "";
}
$hsMedia = isset($settings['mediaDirectory']) ? $settings['mediaDirectory'] : '/home/fpp/media';
$hsConf = $hsMedia . '/config/plugin.fpp-plugin-hepta-sync.json';
$hsStatusFile = $hsMedia . '/tmp/hepta-sync-status.json';
$hsLog = $hsMedia . '/logs/hepta-sync.log';
$hsMsg = '';
$hsTab = isset($_POST['hs_tab']) ? preg_replace('/[^a-z]/', '', $_POST['hs_tab']) : 'status';

$hsDefaults = array('enabled' => true, 'server' => 'https://sevans.io/xlights', 'show' => 'blossom-time', 'key' => '', 'uploadMedia' => true,
  'multisync' => true, 'offsetMs' => 0, 'name' => '', 'address' => '', 'lat' => null, 'lng' => null, 'message' => '',
  'showTimes' => array(), 'links' => array());
$hsCfg = $hsDefaults;
if (file_exists($hsConf)) {
  $d = json_decode(file_get_contents($hsConf), true);
  if (is_array($d)) $hsCfg = array_merge($hsDefaults, $d);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hs_action'])) {
  $a = $_POST['hs_action'];
  if ($a === 'save') {
    $lines = function ($s) { return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string)$s)), 'strlen')); };
    $upd = array();
    if ($hsTab === 'connection') {
      $key = trim($_POST['key'] ?? '');
      $upd = array(
        'enabled' => isset($_POST['enabled']),
        'server' => rtrim(trim($_POST['server'] ?? $hsDefaults['server']), '/'),
        'show' => strtolower(preg_replace('/[^a-zA-Z0-9-]/', '', $_POST['show'] ?? '')),
        'key' => $key !== '' ? $key : $hsCfg['key'], // blank keeps the saved key
        'uploadMedia' => isset($_POST['uploadMedia']),
        'multisync' => isset($_POST['multisync']),
        'offsetMs' => intval($_POST['offsetMs'] ?? 0),
      );
    } else {
      $links = array();
      foreach ($lines($_POST['links'] ?? '') as $l) {
        $parts = array_map('trim', explode('|', $l, 2));
        if (count($parts) === 2 && preg_match('#^https://#', $parts[1])) $links[] = array('label' => $parts[0], 'url' => $parts[1]);
      }
      $upd = array(
        'name' => trim($_POST['name'] ?? ''),
        'address' => trim($_POST['address'] ?? ''),
        'lat' => is_numeric($_POST['lat'] ?? '') ? floatval($_POST['lat']) : null,
        'lng' => is_numeric($_POST['lng'] ?? '') ? floatval($_POST['lng']) : null,
        'message' => trim($_POST['message'] ?? ''),
        'showTimes' => $lines($_POST['showTimes'] ?? ''),
        'links' => $links,
      );
    }
    $hsCfg = array_merge($hsCfg, $upd);
    if (file_put_contents($hsConf, json_encode($hsCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
      $hsMsg = 'Could not save settings to ' . $hsConf;
    } else {
      @chmod($hsConf, 0640);
      $hsMsg = 'Saved. Hepta Show Sync picks up changes within a few seconds.';
    }
  } elseif ($a === 'uploadAll') {
    @mkdir($hsMedia . '/tmp', 0775, true);
    touch($hsMedia . '/tmp/hepta-sync-upload-all');
    $hsMsg = 'Every song in your music folder will be uploaded. Unchanged songs are skipped.';
    $hsTab = 'songs';
  } elseif ($a === 'restart') {
    shell_exec(escapeshellcmd($hsDir . '/scripts/preStop.sh') . ' >/dev/null 2>&1');
    shell_exec(escapeshellcmd($hsDir . '/scripts/postStart.sh') . ' >/dev/null 2>&1');
    sleep(2);
    $hsMsg = 'Hepta Show Sync restarted.';
  }
}

$hsStatus = file_exists($hsStatusFile) ? json_decode(file_get_contents($hsStatusFile), true) : null;
if (!is_array($hsStatus)) $hsStatus = array();
$hsRunning = isset($hsStatus['updated']) && (time() - $hsStatus['updated'] < 20);
$hsConnected = $hsCfg['show'] && $hsCfg['key'];
$hsCloudOk = $hsRunning && ($hsStatus['cloud'] ?? '') === 'ok';
$hsLogTail = file_exists($hsLog) ? implode('', array_slice(file($hsLog), -80)) : '';
$e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
$hsBase = rtrim($hsCfg['server'], '/');
// listener page: the original show has its own page; every other show has /xlights/sync/play/?show=<code>
$hsListen = !$hsCfg['show'] ? '' : (preg_match('#/xlights$#', $hsBase) ? ($hsCfg['show'] === 'blossom-time' ? 'https://sevans.io/lights' : $hsBase . '/sync/play/?show=' . rawurlencode($hsCfg['show'])) : $hsBase . '/s/' . $hsCfg['show']);
$hsDash = $hsBase . '/dashboard/';
$hsLinksText = implode("\n", array_map(function ($l) { return $l['label'] . ' | ' . $l['url']; }, $hsCfg['links']));
$hsTiming = ($hsStatus['multisync'] ?? '') === 'receiving' ? 'MultiSync' : ((($hsStatus['positionResolution'] ?? '') === '1s') ? 'FPP status (1 s)' : 'FPP status (ms)');

// songs in the music folder, and which ones Hepta Show Sync already has
$hsUploaded = array_flip($hsStatus['uploaded'] ?? array());
$hsSongs = array();
foreach ((array)@scandir($hsMedia . '/music') as $f) {
  if ($f === '' || $f[0] === '.' || !is_file($hsMedia . '/music/' . $f)) continue;
  $hsSongs[] = array('name' => $f, 'size' => filesize($hsMedia . '/music/' . $f), 'up' => isset($hsUploaded[$f]));
}
$hsUpCount = count(array_filter($hsSongs, function ($s) { return $s['up']; }));
$hsMark = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="18" height="18" aria-hidden="true"><polygon points="50,4 85.96,21.32 94.85,60.24 69.96,91.45 30.04,91.45 5.15,60.24 14.04,21.32" fill="#7C5CFF"/><path d="M33 41a12 12 0 0 1 0 18M43 33a23 23 0 0 1 0 34M53 25a34 34 0 0 1 0 50" fill="none" stroke="#fff" stroke-width="6.5" stroke-linecap="round"/><circle cx="25" cy="50" r="5" fill="#fff"/></svg>';
?>
<style><?php echo hsInline("css/heptasync.css"); ?></style>

<div id="hs">
  <div class="hs-head">
    <div class="hs-logo-wrap"><?php echo str_replace('<svg ', '<svg class="hs-logo" role="img" aria-label="Sevans Technology" ', hsInline("assets/brand/sevans-logo-for-dark-bg.svg")); ?></div>
    <div class="hs-title">
      <h2>Hepta Show Sync</h2>
      <span>Your show's music on every phone, in step with the lights</span>
    </div>
    <div class="hs-spacer"></div>
    <div class="hs-stats">
      <span class="hs-stat"><span class="hs-dot <?php echo $hsCloudOk ? 'ok' : 'bad'; ?>"></span><b><?php echo $hsCloudOk ? 'Connected' : ($hsConnected ? ($hsRunning ? 'Cloud ' . $e($hsStatus['cloud'] ?? '…') : 'Not running') : 'Not set up'); ?></b></span>
      <span class="hs-stat"><b><?php echo $e($hsStatus['listeners'] ?? 0); ?></b> listening</span>
      <span class="hs-stat"><b><?php echo $hsUpCount; ?></b>/<?php echo count($hsSongs); ?> songs</span>
    </div>
  </div>

  <div class="hs-tabs" role="tablist">
    <button class="hs-tab" data-tab="status" type="button">Status</button>
    <button class="hs-tab" data-tab="connection" type="button">Connection</button>
    <button class="hs-tab" data-tab="show" type="button">Show page</button>
    <button class="hs-tab" data-tab="songs" type="button">Songs <span class="hs-count"><?php echo count($hsSongs); ?></span></button>
    <button class="hs-tab" data-tab="log" type="button">Log</button>
  </div>

  <?php if ($hsMsg) echo '<div class="hs-panel active" style="padding-bottom:0"><div class="hs-note"><b>' . $e($hsMsg) . '</b></div></div>'; ?>

  <!-- Status -->
  <section class="hs-panel" id="hs-status">
    <?php if (!$hsConnected): ?>
      <div class="hs-note gold"><b>Connect your show first.</b> Open the <b>Connection</b> tab and paste your show key.</div>
    <?php elseif (!$hsRunning): ?>
      <div class="hs-note bad"><b>Hepta Show Sync isn't running.</b> Restart FPPD, or use <b>Start / restart</b> below.</div>
    <?php endif; ?>
    <div class="hs-kpis">
      <div class="hs-kpi <?php echo $hsCloudOk ? 'ok' : 'bad'; ?>"><b><?php echo $hsCloudOk ? 'Online' : 'Offline'; ?></b><span>Hepta Show Sync cloud</span></div>
      <div class="hs-kpi"><b><?php echo $e($hsStatus['listeners'] ?? 0); ?></b><span>Phones listening now</span></div>
      <div class="hs-kpi"><b><?php echo isset($hsStatus['clockRttMs']) ? '±' . $e(max(1, round($hsStatus['clockRttMs'] / 2))) . ' ms' : '—'; ?></b><span>Clock accuracy</span></div>
      <div class="hs-kpi"><b style="font-size:17px;padding:4px 0"><?php echo $e($hsTiming); ?></b><span>Timing from</span></div>
    </div>
    <div class="hs-grid">
      <div class="hs-card">
        <div class="hs-brand">Now playing</div>
        <div class="hs-np">
          <?php if (!empty($hsStatus['nowPlaying'])): ?><img alt="" src="<?php echo $e($hsBase . '/api/show/' . $hsCfg['show'] . '/art/' . rawurlencode($hsStatus['nowPlaying'])); ?>" onerror="this.style.display='none'"><?php endif; ?>
          <div><div class="hs-name"><?php echo $e(preg_replace('/\.[^.]+$/', '', $hsStatus['nowPlaying'] ?? '')) ?: 'Nothing playing'; ?></div>
          <div class="hs-sub">Playlist: <?php echo $e($hsStatus['playlist'] ?? '—'); ?></div></div>
        </div>
        <div class="hs-sub"><?php if (!empty($hsStatus['uploading'])) echo 'Uploading ' . $e($hsStatus['uploading']) . ' · '; ?>Last report <?php echo isset($hsStatus['lastSend']) ? $e(date('g:i:s A', $hsStatus['lastSend'])) : 'never'; ?></div>
      </div>
      <div class="hs-card">
        <div class="hs-brand">Where visitors listen</div>
        <div class="hs-name"><?php echo $hsListen ? '<a href="' . $e($hsListen) . '" target="_blank">' . $e(preg_replace('#^https://#', '', $hsListen)) . '</a>' : '—'; ?></div>
        <div class="hs-sub">Put this address and its QR code on your yard sign.</div>
        <div class="hs-row"><a class="hs-btn small" href="<?php echo $e($hsDash); ?>" target="_blank">Open dashboard</a><?php if ($hsListen) echo '<a class="hs-btn small" href="' . $e($hsListen) . '" target="_blank">Open show page</a>'; ?></div>
      </div>
      <div class="hs-card">
        <div class="hs-brand">This plugin</div>
        <div class="hs-name">Hepta Show Sync <?php echo $e($hsStatus['version'] ?? ''); ?></div>
        <div class="hs-sub">Only connects out to <?php echo $e(parse_url($hsBase, PHP_URL_HOST) ?: $hsBase); ?>. FPP is never reachable from the internet.</div>
        <form method="post" class="hs-row"><input type="hidden" name="hs_tab" value="status"><button class="hs-btn small" name="hs_action" value="restart">Start / restart Hepta Show Sync</button></form>
      </div>
    </div>
    <?php if (!empty($hsStatus['errors'])): ?>
      <div class="hs-section"><h3>Recent problems</h3></div>
      <table class="hs-table"><tbody>
      <?php foreach (array_reverse($hsStatus['errors']) as $er) echo '<tr><td style="white-space:nowrap;color:var(--hs-slate)">' . date('M j g:i:s A', $er['t']) . '</td><td>' . $e($er['msg']) . '</td></tr>'; ?>
      </tbody></table>
    <?php endif; ?>
  </section>

  <!-- Connection -->
  <section class="hs-panel" id="hs-connection">
    <form method="post">
      <input type="hidden" name="hs_tab" value="connection">
      <div class="hs-form">
        <label for="enabled">Enabled</label><label class="hs-switch"><input type="checkbox" id="enabled" name="enabled" <?php if ($hsCfg['enabled']) echo 'checked'; ?>><span></span></label>
        <label for="server">Server</label><input type="text" id="server" name="server" value="<?php echo $e($hsCfg['server']); ?>">
        <label for="show">Show code</label><input type="text" id="show" name="show" value="<?php echo $e($hsCfg['show']); ?>" placeholder="from my.sevans.io › Light shows">
        <label for="key">Show key</label><input type="password" id="key" name="key" value="" placeholder="<?php echo $hsCfg['key'] ? 'Saved - leave blank to keep' : 'Paste your show key'; ?>" autocomplete="off">
        <label for="uploadMedia">Upload my songs</label><label class="hs-switch"><input type="checkbox" id="uploadMedia" name="uploadMedia" <?php if ($hsCfg['uploadMedia']) echo 'checked'; ?>><span></span></label>
        <div class="hs-help">Songs in your playlists upload once so phones can play them, with their album art. Changed files upload again.</div>
        <label for="multisync">Use MultiSync timing</label><label class="hs-switch"><input type="checkbox" id="multisync" name="multisync" <?php if ($hsCfg['multisync']) echo 'checked'; ?>><span></span></label>
        <div class="hs-help">Used when FPP's MultiSync packets can be heard. FPP 7 and newer already report the song position to the millisecond, so this is optional.</div>
        <label for="offsetMs">Timing nudge (ms)</label><input type="number" id="offsetMs" name="offsetMs" value="<?php echo $e($hsCfg['offsetMs']); ?>" step="5" style="max-width:160px">
        <div class="hs-help">If every phone sounds early compared with the lights, raise this; late, lower it. Usually 0 to 100.</div>
      </div>
      <div class="hs-bar" style="margin-top:18px"><button class="hs-btn primary" name="hs_action" value="save">Save</button></div>
    </form>
  </section>

  <!-- Show page -->
  <section class="hs-panel" id="hs-show">
    <div class="hs-note">What visitors see on the show page. You can also change the name, photo, hours and location from the <a href="<?php echo $e($hsDash); ?>" target="_blank">dashboard</a>; the dashboard's values win.</div>
    <form method="post">
      <input type="hidden" name="hs_tab" value="show">
      <div class="hs-form">
        <label for="name">Show name</label><input type="text" id="name" name="name" value="<?php echo $e($hsCfg['name']); ?>" placeholder="Blossom Time Show">
        <label for="address">Where</label><input type="text" id="address" name="address" value="<?php echo $e($hsCfg['address']); ?>" placeholder="Street or neighborhood">
        <label for="lat">Location</label>
        <div class="hs-row"><input type="text" id="lat" name="lat" value="<?php echo $e($hsCfg['lat']); ?>" placeholder="Latitude" style="max-width:170px">
          <input type="text" id="lng" name="lng" value="<?php echo $e($hsCfg['lng']); ?>" placeholder="Longitude" style="max-width:170px"></div>
        <div class="hs-help">Lets people find your show with "Find shows near me". Leave blank to stay off the map.</div>
        <label for="showTimes">Show times</label><textarea id="showTimes" name="showTimes" placeholder="Nightly 4:00 – 11:00 PM"><?php echo $e(implode("\n", $hsCfg['showTimes'])); ?></textarea>
        <div class="hs-help">One per line. The next start time from your FPP schedule is shown too.</div>
        <label for="message">Message</label><textarea id="message" name="message" placeholder="Please turn your headlights off. Thanks for visiting!"><?php echo $e($hsCfg['message']); ?></textarea>
        <label for="links">Links</label><textarea id="links" name="links" placeholder="Buy us a coffee | https://buymeacoffee.com/..."><?php echo $e($hsLinksText); ?></textarea>
        <div class="hs-help">One per line: <code>Label | https://address</code></div>
      </div>
      <div class="hs-bar" style="margin-top:18px"><button class="hs-btn primary" name="hs_action" value="save">Save</button></div>
    </form>
  </section>

  <!-- Songs -->
  <section class="hs-panel" id="hs-songs">
    <div class="hs-bar">
      <input type="text" class="hs-search" id="hsSongSearch" placeholder="Search songs">
      <form method="post" style="display:contents"><input type="hidden" name="hs_tab" value="songs"><button class="hs-btn" name="hs_action" value="uploadAll">Upload every song</button></form>
      <a class="hs-btn" href="<?php echo $e($hsDash); ?>#tracks" target="_blank">Edit titles and art</a>
    </div>
    <div class="hs-note">Songs in your scheduled playlists upload by themselves. <b><?php echo $hsUpCount; ?> of <?php echo count($hsSongs); ?></b> songs in your music folder are on Hepta Show Sync.</div>
    <?php if (!$hsSongs): ?>
      <div class="hs-empty"><span class="big">♪</span>No songs in FPP's music folder yet.</div>
    <?php else: ?>
      <table class="hs-table" id="hsSongs"><thead><tr><th>Song</th><th>Size</th><th>Hepta Show Sync</th></tr></thead><tbody>
      <?php foreach ($hsSongs as $s) echo '<tr><td>' . $e($s['name']) . '</td><td style="color:var(--hs-slate);white-space:nowrap">' . number_format($s['size'] / 1e6, 1) . ' MB</td><td>' . ($s['up'] ? '<span class="hs-pill show">Uploaded</span>' : '<span class="hs-pill">Not yet</span>') . '</td></tr>'; ?>
      </tbody></table>
    <?php endif; ?>
  </section>

  <!-- Log -->
  <section class="hs-panel" id="hs-log">
    <pre class="hs-log"><?php echo $hsLogTail ? $e($hsLogTail) : 'Nothing logged yet.'; ?></pre>
    <div class="hs-section"><h3>Also from Sevans Technology</h3></div>
    <div class="hs-note hs-also"><span><b>Smart Home Tools</b> puts Kasa, Tapo, WiZ, WLED, Govee, Hue and more in your FPP shows, on your own network. <a href="https://github.com/sevanstechnology/fpp-plugin-smarthome-tools" target="_blank">Get it in the Plugin Manager</a>.</span></div>
  </section>

  <div class="hs-foot"><?php echo str_replace('<svg ', '<svg height="20" width="20" ', hsInline("assets/brand/sevans-mark-on-dark.svg")); ?> Sevans Technology &middot; Hepta Show Sync for FPP &middot; <a href="https://sevans.io/xlights/sync/docs/" target="_blank">Docs</a></div>
</div>

<script>
(function () {
  var tabs = document.querySelectorAll('#hs .hs-tab'), start = <?php echo json_encode($hsTab); ?>;
  try { if (!<?php echo json_encode(isset($_POST['hs_tab'])); ?>) start = localStorage.getItem('hs-tab') || start; } catch (e) {}
  function show(t) {
    tabs.forEach(function (b) { b.classList.toggle('active', b.dataset.tab === t); });
    document.querySelectorAll('#hs section.hs-panel').forEach(function (p) { p.classList.toggle('active', p.id === 'hs-' + t); });
    try { localStorage.setItem('hs-tab', t); } catch (e) {}
  }
  tabs.forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.tab); }); });
  show(document.getElementById('hs-' + start) ? start : 'status');
  var q = document.getElementById('hsSongSearch');
  if (q) q.addEventListener('input', function () {
    var v = q.value.toLowerCase();
    document.querySelectorAll('#hsSongs tbody tr').forEach(function (r) { r.style.display = r.textContent.toLowerCase().indexOf(v) >= 0 ? '' : 'none'; });
  });
})();
</script>
