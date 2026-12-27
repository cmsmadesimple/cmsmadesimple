<?php
/**
 * Resolve Module Manager icon URLs without printing secrets.
 *
 * Usage (on a CMSMS tree):
 *   php Test/mm_module_icons_resolve.php
 */
$root = dirname(__DIR__);
$helper = $root.'/modules/ModuleManager/lib/class.modmgr_module_icons.php';
if( !is_file($helper) ) {
    fwrite(STDERR, "missing icon helper\n");
    exit(1);
}

if( !defined('CMS_ROOT_PATH') ) {
    define('CMS_ROOT_PATH', $root);
}
if( !defined('CMS_ROOT_URL') ) {
    define('CMS_ROOT_URL', 'https://example.test');
}

require_once $helper;

$fail = 0;
$default = modmgr_module_icons::default_url();
if( strpos($default, '/modules/ModuleManager/images/icon.png') === false ) {
    fwrite(STDERR, "default icon URL unexpected\n");
    $fail++;
}

$local = modmgr_module_icons::local_file('ModuleManager');
if( !$local || !is_file($local) ) {
    fwrite(STDERR, "ModuleManager local icon missing\n");
    $fail++;
}

$url = modmgr_module_icons::url_for('ModuleManager', false);
if( strpos($url, '/modules/ModuleManager/images/icon.') === false ) {
    fwrite(STDERR, "ModuleManager URL did not prefer local icon\n");
    $fail++;
}

$missing = modmgr_module_icons::url_for('DefinitelyMissingModuleXYZ', false);
if( $missing !== $default ) {
    fwrite(STDERR, "missing module should use default icon\n");
    $fail++;
}

$unsafe = modmgr_module_icons::url_for('../etc', false);
if( $unsafe !== $default ) {
    fwrite(STDERR, "unsafe module name should use default icon\n");
    $fail++;
}

$repo = modmgr_module_icons::url_for_repo('ModuleManager', 'https://cdn.example.test/modules/ModuleManager/icon.png');
if( strpos($repo, '/modules/ModuleManager/images/icon.') === false ) {
    fwrite(STDERR, "repository icon should not override a local module icon\n");
    $fail++;
}

if( $fail ) {
    fwrite(STDERR, "FAILED $fail\n");
    exit(1);
}
echo "OK\n";
exit(0);
