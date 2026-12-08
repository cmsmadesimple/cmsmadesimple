<?php
/**
 * Offline checks for the My Account admin SSO opt-in gate.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$files = [
    'service' => $root . '/lib/classes/Mfa/class.AdminService.php',
    'settings' => $root . '/lib/classes/Mfa/class.AccountSettings.php',
    'controller' => $root . '/admin/myaccount.php',
    'template' => $root . '/admin/templates/myaccount.tpl',
    'security_template' => $root . '/admin/templates/myaccount_security.tpl',
    'language' => $root . '/admin/lang/en_US.php',
];

$failures = 0;
function check_marker(string $label, string $content, string $marker, bool $expected = true): void
{
    global $failures;
    $found = strpos($content, $marker) !== false;
    if ($found !== $expected) {
        echo 'FAIL: ' . $label . PHP_EOL;
        $failures++;
        return;
    }
    echo 'OK: ' . $label . PHP_EOL;
}

$content = [];
foreach ($files as $name => $path) {
    $value = file_get_contents($path);
    if ($value === false) {
        fwrite(STDERR, 'Unable to read ' . $path . PHP_EOL);
        exit(2);
    }
    $content[$name] = $value;
}

check_marker('generic preference defaults off', $content['service'], "get_for_user(\$user_id, self::PREF_ADMIN_SSO, '0')");
check_marker('generic preference key', $content['service'], "PREF_ADMIN_SSO = 'admin_sso_login'");
check_marker('setter is user scoped', $content['service'], 'set_admin_sso_enabled(int $user_id, bool $enabled)');
check_marker('new SSO tab header', $content['controller'], "SetTabHeader('ssotab',lang('admin_sso_tab')");
check_marker('SSO post stays on SSO tab', $content['controller'], "\$tab = isset(\$_POST['sso_save_admin_login']) ? 'ssotab' : 'securitytab'");
check_marker('SSO form has CSRF token', $content['template'], 'name="{$mfa_csrf_name}" value="{$mfa_csrf_value}"');
check_marker('SSO checkbox uses generic key', $content['template'], 'name="sso_admin_login_enabled"');
check_marker('Security tab no longer has provider toggle', $content['security_template'], 'mfa_admin_discord_enabled', false);
check_marker('safe default is explained', $content['language'], 'SSO is off for this admin account by default.');

if ($failures > 0) {
    echo 'FAILED=' . $failures . PHP_EOL;
    exit(1);
}
echo 'ALL_OK' . PHP_EOL;
exit(0);
