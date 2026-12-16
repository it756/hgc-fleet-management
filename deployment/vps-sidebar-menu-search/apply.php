<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run this installer from the VPS shell.\n");
    exit(1);
}

$root = '/var/www/fleet-management';
$package = __DIR__;
$indexPath = $root . '/index.php';
$index = @file_get_contents($indexPath);
$cssSource = $package . '/assets/css/sidebar-menu-search.css';
$jsSource = $package . '/assets/js/sidebar-menu-search.js';
if ($index === false || !is_file($cssSource) || !is_file($jsSource)) {
    fwrite(STDERR, "FleetDesk index or package assets are missing. No changes made.\n");
    exit(1);
}

$navOld = '<div class="nav-label">WORKSPACE</div><nav><?php fleet_render_nav($activeUser,$page);?></nav>';
$navNew = '<div class="nav-label">WORKSPACE</div><div class="sidebar-menu-search" role="search"><span class="sidebar-menu-search-icon" aria-hidden="true">⌕</span><input id="sidebarMenuSearch" type="search" placeholder="Find a menu…" aria-label="Search menu" autocomplete="off"><kbd>Ctrl K</kbd><button type="button" id="sidebarMenuSearchClear" aria-label="Clear menu search" hidden>×</button></div><p class="sidebar-menu-search-status" id="sidebarMenuSearchStatus" role="status" aria-live="polite" hidden></p><nav id="sidebarNavigation"><?php fleet_render_nav($activeUser,$page);?><div class="sidebar-menu-no-results" id="sidebarMenuNoResults" hidden>No menu items match that search.</div></nav>';
if (!str_contains($index, 'id="sidebarMenuSearch"')) {
    if (substr_count($index, $navOld) !== 1) {
        fwrite(STDERR, "Expected sidebar markup was not found exactly once. No changes made.\n");
        exit(1);
    }
    $index = str_replace($navOld, $navNew, $index);
}
if (!str_contains($index, 'assets/css/sidebar-menu-search.css')) {
    $pattern = '~(<link rel="stylesheet" href="assets/css/app\.css\?v=[^"]+">)~';
    if (preg_match($pattern, $index) !== 1) {
        fwrite(STDERR, "App stylesheet link was not found. No changes made.\n");
        exit(1);
    }
    $index = preg_replace($pattern, '$1<link rel="stylesheet" href="assets/css/sidebar-menu-search.css?v=1">', $index, 1, $count);
    if ($count !== 1) {
        fwrite(STDERR, "Could not add sidebar styles. No changes made.\n");
        exit(1);
    }
}
if (!str_contains($index, 'assets/js/sidebar-menu-search.js')) {
    if (substr_count($index, '</body>') !== 1) {
        fwrite(STDERR, "Page footer insertion point was not found exactly once. No changes made.\n");
        exit(1);
    }
    $index = str_replace('</body>', '<script src="assets/js/sidebar-menu-search.js?v=1"></script></body>', $index);
}

$backup = $root . '/deployment/backups/sidebar-menu-search-' . date('Ymd-His');
if (!is_dir($backup) && !mkdir($backup, 0755, true) && !is_dir($backup)) {
    fwrite(STDERR, "Could not create backup directory. No changes made.\n");
    exit(1);
}
if (!copy($indexPath, $backup . '/index.php')) {
    fwrite(STDERR, "Could not back up index.php. No changes made.\n");
    exit(1);
}
foreach ([[$cssSource, $root . '/assets/css/sidebar-menu-search.css'], [$jsSource, $root . '/assets/js/sidebar-menu-search.js']] as [$source, $destination]) {
    if (!is_dir(dirname($destination)) && !mkdir(dirname($destination), 0755, true) && !is_dir(dirname($destination))) {
        fwrite(STDERR, "Could not create an asset directory. index.php remains unchanged.\n");
        exit(1);
    }
    if (is_file($destination) && !copy($destination, $backup . '/' . basename($destination))) {
        fwrite(STDERR, "Could not back up " . basename($destination) . ". No changes made.\n");
        exit(1);
    }
    if (!copy($source, $destination)) {
        fwrite(STDERR, "Could not install " . basename($destination) . ". index.php remains unchanged.\n");
        exit(1);
    }
}
if (file_put_contents($indexPath, $index, LOCK_EX) === false) {
    fwrite(STDERR, "Could not update index.php. Assets are installed; restore index.php from " . $backup . " if needed.\n");
    exit(1);
}
echo "Sidebar menu search installed.\nBackup: " . $backup . "\nUpdated: index.php, assets/css/sidebar-menu-search.css, assets/js/sidebar-menu-search.js\n";
