#!/usr/bin/env php
<?php
/**
 * CMSMS core MFA CLI (admin realm recovery).
 *
 * Usage:
 *   php cli/mfa.php list <username>
 *   php cli/mfa.php disable-user <username> [--type=totp|webauthn|sms|all]
 *   php cli/mfa.php unlock-user <username>
 *   php cli/mfa.php clear-recovery <username>
 *
 * Output never includes secrets, password hashes, recovery codes, or full credential ids.
 * PHP 7.4+ compatible. Run from the CMSMS root (or any cwd; script locates root).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}

$root = dirname(__DIR__);
if (!is_file($root . '/lib/include.php')) {
    fwrite(STDERR, "Cannot find CMSMS root (lib/include.php)\n");
    exit(1);
}

$CMS_ADMIN_PAGE = 1;
$CMS_LOGIN_PAGE = 1;
require_once $root . '/lib/include.php';

use CMSMS\Mfa\AdminManage;
use CMSMS\Mfa\Schema;

/**
 * @return array{0:string,1:array<string,string|bool>}
 */
function mfa_cli_parse_args(array $argv): array
{
    $cmd = isset($argv[1]) ? strtolower(trim((string) $argv[1])) : '';
    $opts = [];
    $positional = [];
    for ($i = 2; $i < count($argv); $i++) {
        $a = (string) $argv[$i];
        if (strpos($a, '--') === 0) {
            $eq = strpos($a, '=');
            if ($eq !== false) {
                $opts[substr($a, 2, $eq - 2)] = substr($a, $eq + 1);
            } else {
                $opts[substr($a, 2)] = true;
            }
        } else {
            $positional[] = $a;
        }
    }
    if (isset($positional[0])) {
        $opts['_user'] = $positional[0];
    }
    return [$cmd, $opts];
}

function mfa_cli_usage(): void
{
    $msg = <<<TXT
CMSMS MFA CLI

Commands:
  list <username>
  disable-user <username> [--type=totp|webauthn|sms|all]
  unlock-user <username>
  clear-recovery <username>
  help

Examples:
  php cli/mfa.php list Admin
  php cli/mfa.php disable-user Admin --type=all
  php cli/mfa.php unlock-user Admin

TXT;
    fwrite(STDOUT, $msg);
}

/**
 * Resolve admin user by username. Actor for audit is user id 1 (CLI system).
 *
 * @return \User|null
 */
function mfa_cli_load_user(string $username): ?\User
{
    $username = trim($username);
    if ($username === '') {
        return null;
    }
    $user = \UserOperations::get_instance()->LoadUserByUsername($username);
    return $user ?: null;
}

[$cmd, $opts] = mfa_cli_parse_args($argv);
if ($cmd === '' || $cmd === 'help' || $cmd === '--help' || $cmd === '-h') {
    mfa_cli_usage();
    exit($cmd === '' ? 1 : 0);
}

try {
    Schema::ensure();
} catch (Throwable $e) {
    fwrite(STDERR, "Schema ensure failed\n");
    exit(2);
}

$realm = Schema::REALM_ADMIN;
// CLI runs as privileged host operator; attribute audit to user_id 1 when present.
$actor_id = 1;
$admin_user = \UserOperations::get_instance()->LoadUserByID(1);
if ($admin_user) {
    // Ensure Manage Users path is used; CLI bypasses web session by acting as uid 1.
    $actor_id = (int) $admin_user->id;
}

switch ($cmd) {
    case 'list':
        $username = (string) ($opts['_user'] ?? '');
        $user = mfa_cli_load_user($username);
        if (!$user) {
            fwrite(STDERR, "User not found\n");
            exit(3);
        }
        $overview = AdminManage::user_mfa_overview($realm, (int) $user->id);
        $out = [
            'username' => $user->username,
            'user_id' => (int) $user->id,
            'enabled_count' => $overview['enabled_count'],
            'recovery_unused' => $overview['recovery_unused'],
            'factors' => $overview['factors'],
        ];
        echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(0);

    case 'disable-user':
        $username = (string) ($opts['_user'] ?? '');
        $type = isset($opts['type']) ? strtolower((string) $opts['type']) : 'all';
        $user = mfa_cli_load_user($username);
        if (!$user) {
            fwrite(STDERR, "User not found\n");
            exit(3);
        }
        if (!in_array($type, ['totp', 'webauthn', 'sms', 'all'], true)) {
            fwrite(STDERR, "Invalid --type (use totp|webauthn|sms|all)\n");
            exit(4);
        }
        // CLI host unlock: call Store directly so Manage Users session is not required.
        $n = \CMSMS\Mfa\Store::disable_all_factors($realm, (int) $user->id, $type);
        audit($actor_id, 'MFA', 'CLI disabled MFA type=' . $type . ' count=' . $n . ' for user_id=' . (int) $user->id);
        echo json_encode([
            'ok' => true,
            'username' => $user->username,
            'user_id' => (int) $user->id,
            'type' => $type,
            'disabled' => $n,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(0);

    case 'unlock-user':
        $username = (string) ($opts['_user'] ?? '');
        $user = mfa_cli_load_user($username);
        if (!$user) {
            fwrite(STDERR, "User not found\n");
            exit(3);
        }
        $disabled = \CMSMS\Mfa\Store::disable_all_factors($realm, (int) $user->id, 'all');
        $recovery = \CMSMS\Mfa\Recovery::clear($realm, (int) $user->id);
        \CMSMS\Mfa\RateLimit::clear($realm, (int) $user->id);
        audit($actor_id, 'MFA', 'CLI unlock user_id=' . (int) $user->id . ' disabled=' . $disabled . ' recovery=' . $recovery);
        echo json_encode([
            'ok' => true,
            'username' => $user->username,
            'user_id' => (int) $user->id,
            'disabled' => $disabled,
            'recovery_cleared' => $recovery,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(0);

    case 'clear-recovery':
        $username = (string) ($opts['_user'] ?? '');
        $user = mfa_cli_load_user($username);
        if (!$user) {
            fwrite(STDERR, "User not found\n");
            exit(3);
        }
        $n = \CMSMS\Mfa\Recovery::clear($realm, (int) $user->id);
        audit($actor_id, 'MFA', 'CLI cleared recovery for user_id=' . (int) $user->id . ' rows=' . $n);
        echo json_encode([
            'ok' => true,
            'username' => $user->username,
            'user_id' => (int) $user->id,
            'recovery_cleared' => $n,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
        exit(0);

    default:
        fwrite(STDERR, "Unknown command\n");
        mfa_cli_usage();
        exit(1);
}
