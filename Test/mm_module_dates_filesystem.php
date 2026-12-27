<?php
/**
 * Check filesystem date evidence helper without printing secrets.
 *
 * Usage:
 *   php Test/mm_module_dates_filesystem.php
 */
$root = dirname(__DIR__);
$helper = $root.'/modules/ModuleManager/lib/class.modmgr_module_dates.php';
if( !is_file($helper) ) {
    fwrite(STDERR, "missing dates helper\n");
    exit(1);
}
if( !defined('CMS_ROOT_PATH') ) define('CMS_ROOT_PATH', $root);

require_once $helper;

$fail = 0;
$evidence = modmgr_module_dates::filesystem_evidence('ModuleManager');
if( empty($evidence['oldest']) || empty($evidence['newest']) ) {
    fwrite(STDERR, "ModuleManager filesystem evidence missing\n");
    $fail++;
}
if( !empty($evidence['oldest']) && !empty($evidence['newest']) && $evidence['oldest'] > $evidence['newest'] ) {
    fwrite(STDERR, "oldest mtime is after newest mtime\n");
    $fail++;
}

$missing = modmgr_module_dates::filesystem_evidence('DefinitelyMissingModuleXYZ');
if( !empty($missing['oldest']) || !empty($missing['newest']) ) {
    fwrite(STDERR, "missing module should have no filesystem dates\n");
    $fail++;
}

$norm = modmgr_module_dates::normalize_db_datetime('0000-00-00 00:00:00');
if( $norm !== null ) {
    fwrite(STDERR, "zero datetime should normalize to null\n");
    $fail++;
}

if( $fail ) {
    fwrite(STDERR, "FAILED $fail\n");
    exit(1);
}
echo "OK\n";
exit(0);
