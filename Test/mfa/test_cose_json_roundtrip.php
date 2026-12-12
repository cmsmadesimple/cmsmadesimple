<?php
/**
 * Unit-style check: COSE public key survives encode/decode (no CMS bootstrap required).
 */
require dirname(__DIR__, 2) . '/lib/classes/Mfa/class.WebAuthn.php';

use CMSMS\Mfa\WebAuthn;

$x = random_bytes(32);
$y = random_bytes(32);
$cose = [
    1 => 2,
    3 => -7,
    -1 => 1,
    -2 => $x,
    -3 => $y,
];

$json = WebAuthn::encode_public_key_json($cose);
if ($json === '' || strlen($json) < 20) {
    fwrite(STDERR, "encode failed or empty\n");
    exit(1);
}
if (json_decode($json, true) === null) {
    fwrite(STDERR, "encoded JSON invalid\n");
    exit(1);
}

$back = WebAuthn::decode_public_key_json($json);
if (($back[-2] ?? '') !== $x || ($back[-3] ?? '') !== $y) {
    fwrite(STDERR, "roundtrip binary mismatch\n");
    exit(1);
}
if ((int) ($back[1] ?? 0) !== 2 || (int) ($back[3] ?? 0) !== -7) {
    fwrite(STDERR, "roundtrip meta mismatch\n");
    exit(1);
}

// Legacy empty public_key must map to unknown_credential
try {
    WebAuthn::decode_public_key_json('');
    fwrite(STDERR, "empty should fail\n");
    exit(1);
} catch (Throwable $e) {
    if ($e->getMessage() !== 'unknown_credential') {
        fwrite(STDERR, "unexpected empty error\n");
        exit(1);
    }
}

echo "cose_roundtrip_ok=1 json_len=" . strlen($json) . PHP_EOL;
exit(0);
