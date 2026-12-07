# Hepta Show Sync for Falcon Player (FPP)

Plays your show's music on every phone in the audience, in step with the lights. Visitors open your show page,
tap **Listen**, and hear the soundtrack right in their browser: no app, no FM transmitter, no speakers.

This plugin runs on your FPP. It tells Hepta Show Sync exactly where the soundtrack is, uploads your songs once, and
publishes your playlist and next show time. FPP only makes **outbound** HTTPS connections; nothing on the
internet can reach it.

## Install from the Plugin Manager

1. In FPP open **Content Setup › Plugin Manager**.
2. In the box at the top (*"Find a plugin or enter a plugin.json URL"*), paste:

   ```
   https://raw.githubusercontent.com/sevanstechnology/fpp-plugin-hepta-sync/main/pluginInfo.json
   ```

   press the button next to the box to load it, then **Install**.
3. Restart FPPD when FPP asks.
4. Open **Content Setup › Hepta Show Sync**, enter your **show code** and **show key**, and press **Save**.
   The status box should say **Cloud: ok**.

Updates show up in the Plugin Manager like any other plugin.

## For the tightest timing

Turn on MultiSync in FPP (**Status/Control › MultiSync**, *Send MultiSync*, Multicast). The plugin listens to
FPP's own MultiSync packets. Without MultiSync it reads FPP's status several times a second instead.

If every phone sounds early or late against the lights, set **Timing nudge** on the plugin page
(positive = phones play later).

## What it needs

- FPP 6 or newer (Raspberry Pi, BeagleBone, Docker…), with internet access
- Python 3 (included with FPP); nothing else is installed
- A Hepta Show Sync show code and key from Sevans Technology

## Files on FPP

| File | What |
|---|---|
| `media/config/plugin.fpp-plugin-hepta-sync.json` | Settings |
| `media/logs/hepta-sync.log` | Log (also shown on the plugin page) |
| `media/tmp/hepta-sync-status.json` | Live status for the plugin page |

Docs: https://sevans.io/xlights/sync/docs/ · © 2026 Sevans Technology
