<?php
// Help › Hepta Show Sync: the same look as the plugin page, with the setup steps.
$hsHelpCss = @file_get_contents(dirname(__DIR__) . "/css/heptasync.css");
?>
<style><?php echo $hsHelpCss; ?></style>
<div id="hs">
  <div class="hs-head"><div class="hs-title"><h2>Hepta Show Sync help</h2><span>Your show's music on every phone, in step with the lights</span></div></div>
  <section class="hs-panel active">
    <ol class="hs-steps">
      <li><b>Connect:</b> Content Setup › Hepta Show Sync › <b>Connection</b>. Enter your show code and paste your <b>show key</b>, then Save. The header turns <b>Connected</b>.</li>
      <li><b>Songs:</b> songs in your scheduled playlists upload by themselves, with their album art. <b>Songs › Upload every song</b> sends the whole music folder.</li>
      <li><b>Timing:</b> turn on MultiSync in FPP (Status/Control › MultiSync, <i>Send MultiSync</i>, Multicast) for the tightest timing.</li>
      <li><b>Test:</b> open your show page on two phones side by side and tap Listen on both. If every phone is early or late against the lights, change <b>Timing nudge</b>.</li>
      <li><b>Visitors:</b> put your show page's address and QR code on your yard sign. No app needed.</li>
    </ol>
    <div class="hs-note">Full guide: <a href="https://sevans.io/xlights/sync/docs/" target="_blank">sevans.io/xlights/sync/docs</a> · Problems: <a href="https://github.com/sevanstechnology/fpp-plugin-hepta-sync/issues" target="_blank">GitHub issues</a></div>
  </section>
</div>
