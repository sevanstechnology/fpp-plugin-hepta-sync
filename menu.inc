<?php
# Hepta Show Sync menu entries, in the same style as Smart Home Tools.
# text - menu entry text, type - status/content/help (menu area), page - PHP file, wrap - 0/1 FPP header and footer.

# The Hepta Show Sync mark before each label: a violet heptagon with sound waves.
$hsMenuIcon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="16" height="16" aria-hidden="true" '
	. 'style="vertical-align:-3px;margin-right:6px;flex:none">'
	. '<polygon points="50,4 85.96,21.32 94.85,60.24 69.96,91.45 30.04,91.45 5.15,60.24 14.04,21.32" fill="#7C5CFF"/>'
	. '<path d="M33 41a12 12 0 0 1 0 18M43 33a23 23 0 0 1 0 34M53 25a34 34 0 0 1 0 50" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round"/>'
	. '<circle cx="25" cy="50" r="5.5" fill="#fff"/></svg>';

$menuEntries = Array(
	Array('text' => $hsMenuIcon . 'Hepta Show Sync', 'type' => 'content', 'page' => 'settings.php', 'wrap' => 1),
	Array('text' => $hsMenuIcon . 'Hepta Show Sync', 'type' => 'status', 'page' => 'settings.php', 'wrap' => 1),
	Array('text' => $hsMenuIcon . 'Hepta Show Sync', 'type' => 'help', 'page' => 'help/help.php', 'wrap' => 1),
);

foreach ($menuEntries as $entry)
{
	if ($entry['type'] != $menu)
		continue;
	$nopage = (isset($entry['wrap']) && ($entry['wrap'] == 0)) ? '&nopage=1' : '';
	printf("<li><a href='plugin.php?plugin=%s&page=%s%s'>%s</a></li>\n", $plugin, $entry['page'], $nopage, $entry['text']);
}
?>
