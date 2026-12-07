<?php
// Hepta Sync settings page for FPP - (c) Sevans Technology
$hsMedia = isset($settings['mediaDirectory']) ? $settings['mediaDirectory'] : '/home/fpp/media';
$hsConf = $hsMedia . '/config/plugin.fpp-plugin-hepta-sync.json';
$hsStatusFile = $hsMedia . '/tmp/hepta-sync-status.json';
$hsLog = $hsMedia . '/logs/hepta-sync.log';
$hsDir = dirname(__FILE__);
$hsMsg = '';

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
    $links = array();
    foreach ($lines($_POST['links'] ?? '') as $l) {
      $parts = array_map('trim', explode('|', $l, 2));
      if (count($parts) === 2 && preg_match('#^https://#', $parts[1])) $links[] = array('label' => $parts[0], 'url' => $parts[1]);
    }
    $key = trim($_POST['key'] ?? '');
    $hsCfg = array_merge($hsCfg, array(
      'enabled' => isset($_POST['enabled']),
      'server' => rtrim(trim($_POST['server'] ?? $hsDefaults['server']), '/'),
      'show' => strtolower(preg_replace('/[^a-zA-Z0-9-]/', '', $_POST['show'] ?? '')),
      'key' => $key !== '' ? $key : $hsCfg['key'], // blank keeps the saved key
      'uploadMedia' => isset($_POST['uploadMedia']),
      'multisync' => isset($_POST['multisync']),
      'offsetMs' => intval($_POST['offsetMs'] ?? 0),
      'name' => trim($_POST['name'] ?? ''),
      'address' => trim($_POST['address'] ?? ''),
      'lat' => is_numeric($_POST['lat'] ?? '') ? floatval($_POST['lat']) : null,
      'lng' => is_numeric($_POST['lng'] ?? '') ? floatval($_POST['lng']) : null,
      'message' => trim($_POST['message'] ?? ''),
      'showTimes' => $lines($_POST['showTimes'] ?? ''),
      'links' => $links,
    ));
    if (file_put_contents($hsConf, json_encode($hsCfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) {
      $hsMsg = 'Could not save settings to ' . htmlspecialchars($hsConf);
    } else {
      @chmod($hsConf, 0640);
      $hsMsg = 'Saved. Hepta Sync picks up changes within a few seconds.';
    }
  } elseif ($a === 'uploadAll') {
    @mkdir($hsMedia . '/tmp', 0775, true);
    touch($hsMedia . '/tmp/hepta-sync-upload-all');
    $hsMsg = 'Every file in your music folder will be uploaded (unchanged files are skipped).';
  } elseif ($a === 'restart') {
    shell_exec(escapeshellcmd($hsDir . '/scripts/preStop.sh') . ' >/dev/null 2>&1');
    shell_exec(escapeshellcmd($hsDir . '/scripts/postStart.sh') . ' >/dev/null 2>&1');
    sleep(2);
    $hsMsg = 'Hepta Sync restarted.';
  }
}

$hsStatus = file_exists($hsStatusFile) ? json_decode(file_get_contents($hsStatusFile), true) : null;
$hsRunning = $hsStatus && isset($hsStatus['updated']) && (time() - $hsStatus['updated'] < 20);
$hsLogTail = file_exists($hsLog) ? implode('', array_slice(file($hsLog), -15)) : '';
$e = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
$hsListen = $hsCfg['show'] ? $hsCfg['server'] . '/s/' . $hsCfg['show'] : '';
$hsLinksText = implode("\n", array_map(function ($l) { return $l['label'] . ' | ' . $l['url']; }, $hsCfg['links']));
?>
<style>
  .hs{max-width:900px;font-size:15px}
  .hs h2{display:flex;align-items:center;gap:10px}
  .hs .grid{display:grid;grid-template-columns:200px 1fr;gap:10px 16px;align-items:center}
  .hs .grid label{font-weight:600}
  .hs input[type=text],.hs input[type=password],.hs input[type=number],.hs textarea{width:100%;max-width:560px}
  .hs textarea{min-height:70px}
  .hs .help{color:#667;font-size:13px;grid-column:2}
  .hs .card{border:1px solid #d9dbe5;border-radius:12px;padding:16px;margin:14px 0;background:#fff}
  .hs .pill{display:inline-block;padding:2px 10px;border-radius:999px;font-size:13px;font-weight:600}
  .hs .ok{background:#e3f8ee;color:#11734a}.hs .bad{background:#fdecec;color:#a12121}.hs .warn{background:#fdf5e1;color:#8a6100}
  .hs pre{background:#0b0d17;color:#e6e9f2;padding:10px;border-radius:8px;font-size:12px;max-height:240px;overflow:auto;white-space:pre-wrap}
  .hs .btns{display:flex;gap:8px;flex-wrap:wrap}
  @media (max-width:700px){.hs .grid{grid-template-columns:1fr}.hs .help{grid-column:1}}
</style>
<div class="hs">
  <h2><svg width="28" height="28" viewBox="0 0 100 100"><polygon points="50,4 85.96,21.32 94.85,60.24 69.96,91.45 30.04,91.45 5.15,60.24 14.04,21.32" fill="#7C5CFF"/><path d="M33 41a12 12 0 0 1 0 18M43 33a23 23 0 0 1 0 34M53 25a34 34 0 0 1 0 50" fill="none" stroke="#fff" stroke-width="6.5" stroke-linecap="round"/><circle cx="25" cy="50" r="5" fill="#fff"/></svg>Hepta Sync</h2>
  <p>Plays your show's music on every phone in the audience, locked to the lights. FPP only connects out to Hepta Sync, so it never has to be reachable from the internet.</p>

  <?php if ($hsMsg) echo '<div class="card"><b>' . $e($hsMsg) . '</b></div>'; ?>

  <div class="card">
    <h3>Status</h3>
    <?php if (!$hsCfg['show'] || !$hsCfg['key']): ?>
      <span class="pill warn">Not connected</span> Enter your show code and show key below.
    <?php elseif (!$hsRunning): ?>
      <span class="pill bad">Not running</span> Restart FPPD, or use <i>Start / restart Hepta Sync</i> below.
    <?php else: ?>
      <p>
        Cloud: <span class="pill <?php echo ($hsStatus['cloud'] ?? '') === 'ok' ? 'ok' : 'bad'; ?>"><?php echo $e($hsStatus['cloud'] ?? 'starting'); ?></span>
        &nbsp; Clock: <?php echo isset($hsStatus['clockRttMs']) ? '±' . $e(round($hsStatus['clockRttMs'] / 2)) . ' ms' : '…'; ?>
        &nbsp; Timing source: <?php echo $e(($hsStatus['multisync'] ?? '') === 'receiving' ? 'MultiSync packets' : 'status polling (' . ($hsStatus['positionResolution'] ?? '?') . ')'); ?>
        &nbsp; Listening now: <b><?php echo $e($hsStatus['listeners'] ?? 0); ?></b>
      </p>
      <p>Now playing: <?php echo $e($hsStatus['nowPlaying'] ?? '') ?: '<i>nothing</i>'; ?>
        <?php if (!empty($hsStatus['uploading'])) echo ' &nbsp; Uploading: ' . $e($hsStatus['uploading']); ?></p>
    <?php endif; ?>
    <?php if ($hsListen): ?><p>Listener link (put this in your QR code): <a href="<?php echo $e($hsListen); ?>" target="_blank"><?php echo $e($hsListen); ?></a></p><?php endif; ?>
    <?php if ($hsStatus && !empty($hsStatus['errors'])): ?>
      <details><summary>Recent problems</summary><ul>
      <?php foreach (array_reverse($hsStatus['errors']) as $er) echo '<li>' . date('M j H:i:s', $er['t']) . ' - ' . $e($er['msg']) . '</li>'; ?>
      </ul></details>
    <?php endif; ?>
  </div>

  <form method="post">
    <div class="card">
      <h3>Connection</h3>
      <div class="grid">
        <label for="enabled">Enabled</label><input type="checkbox" id="enabled" name="enabled" <?php if ($hsCfg['enabled']) echo 'checked'; ?>>
        <label for="server">Server</label><input type="text" id="server" name="server" value="<?php echo $e($hsCfg['server']); ?>">
        <label for="show">Show code</label><input type="text" id="show" name="show" value="<?php echo $e($hsCfg['show']); ?>" placeholder="blossom-time">
        <label for="key">Show key</label><input type="password" id="key" name="key" value="" placeholder="<?php echo $hsCfg['key'] ? 'Saved - leave blank to keep' : 'hs_…'; ?>" autocomplete="off">
        <label for="uploadMedia">Upload my audio</label><input type="checkbox" id="uploadMedia" name="uploadMedia" <?php if ($hsCfg['uploadMedia']) echo 'checked'; ?>>
        <div class="help">Songs in your playlists are uploaded once so phones can play them. Changed files are re-uploaded automatically.</div>
        <label for="multisync">Use MultiSync timing</label><input type="checkbox" id="multisync" name="multisync" <?php if ($hsCfg['multisync']) echo 'checked'; ?>>
        <div class="help">Most precise. Turn on MultiSync in FPP (Status/Control &gt; MultiSync, "Send MultiSync" with Multicast). Without it, Hepta Sync reads FPP's status instead.</div>
        <label for="offsetMs">Timing nudge (ms)</label><input type="number" id="offsetMs" name="offsetMs" value="<?php echo $e($hsCfg['offsetMs']); ?>" step="5">
        <div class="help">If every phone sounds early compared with the lights, raise this. Usually 0.</div>
      </div>
    </div>

    <div class="card">
      <h3>What listeners see</h3>
      <div class="grid">
        <label for="name">Show name</label><input type="text" id="name" name="name" value="<?php echo $e($hsCfg['name']); ?>" placeholder="Evans Family Lights">
        <label for="address">Where</label><input type="text" id="address" name="address" value="<?php echo $e($hsCfg['address']); ?>" placeholder="Street or neighborhood">
        <label for="lat">Location</label>
        <div><input type="text" id="lat" name="lat" value="<?php echo $e($hsCfg['lat']); ?>" placeholder="Latitude" style="max-width:180px">
          <input type="text" id="lng" name="lng" value="<?php echo $e($hsCfg['lng']); ?>" placeholder="Longitude" style="max-width:180px"></div>
        <div class="help">Lets people find the show with "Find shows near me". Leave blank to keep it off the map.</div>
        <label for="showTimes">Show times</label><textarea id="showTimes" name="showTimes" placeholder="Nightly 5:00 – 10:00 PM&#10;Christmas Eve until midnight"><?php echo $e(implode("\n", $hsCfg['showTimes'])); ?></textarea>
        <div class="help">One per line. The next scheduled start is also shown automatically from your FPP schedule.</div>
        <label for="message">Message</label><textarea id="message" name="message" placeholder="Please turn your headlights off. Thanks for visiting!"><?php echo $e($hsCfg['message']); ?></textarea>
        <label for="links">Links</label><textarea id="links" name="links" placeholder="Support the show | https://buymeacoffee.com/..."><?php echo $e($hsLinksText); ?></textarea>
        <div class="help">One per line: <code>Label | https://address</code></div>
      </div>
    </div>
    <div class="btns">
      <button class="buttons btn-success" name="hs_action" value="save">Save</button>
      <button class="buttons" name="hs_action" value="uploadAll">Upload every song in my music folder</button>
      <button class="buttons" name="hs_action" value="restart">Start / restart Hepta Sync</button>
    </div>
  </form>

  <?php if ($hsLogTail): ?><div class="card"><h3>Log</h3><pre><?php echo $e($hsLogTail); ?></pre></div><?php endif; ?>
  <p style="color:#667;font-size:13px">Hepta Sync for FPP <?php echo $e($hsStatus['version'] ?? ''); ?> · © Sevans Technology</p>
</div>
