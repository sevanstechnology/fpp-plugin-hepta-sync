<?php
// Hepta Sync menu entries (Status/Control and Content Setup menus)
$heptaSyncPage = preg_replace('/.*\/plugins\/(.*)/', 'plugin.php?plugin=$1&page=settings.php', dirname(__FILE__));
if ($menu == "status" || $menu == "content") {
    echo "<li><a href='" . $heptaSyncPage . "'>Hepta Sync</a></li>\n";
}
?>
