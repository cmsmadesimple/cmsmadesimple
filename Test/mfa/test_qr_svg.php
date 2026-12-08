<?php
/**
 * Offline QR SVG checks for MFA TOTP enroll (no secrets printed).
 */
require dirname(__DIR__, 2) . '/lib/classes/Mfa/class.QrSvg.php';

function check(string $name, bool $ok): void
{
    echo ($ok ? 'OK  ' : 'FAIL') . ' ' . $name . PHP_EOL;
    if (!$ok) {
        exit(1);
    }
}

$payload = 'otpauth://totp/CMSMS%20Admin:Admin?secret=JBSWY3DPEHPK3PXP&issuer=CMSMS%20Admin&algorithm=SHA1&digits=6&period=30';
$svg = CMSMS\Mfa\QrSvg::svg($payload, 4, 4, 'M');
check('svg non-empty', $svg !== '');
check('svg starts with svg tag', strpos($svg, '<svg ') === 0);
check('svg has role img', strpos($svg, 'role="img"') !== false);
check('svg has quiet white background', strpos($svg, 'fill="#ffffff"') !== false);
check('svg has dark modules', strpos($svg, 'fill="#000000"') !== false);
check('no xml declaration (inline-safe)', strpos($svg, '<?xml') === false);

$uri = CMSMS\Mfa\QrSvg::data_uri($payload, 4, 4, 'M');
check('data uri prefix', strpos($uri, 'data:image/svg+xml;base64,') === 0);
$decoded = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')), true);
check('data uri decodes', is_string($decoded) && $decoded === $svg);

$empty = CMSMS\Mfa\QrSvg::svg('');
check('empty payload yields empty svg', $empty === '');

// Write rasterizable SVG for optional OpenCV decode (fixed public test secret only).
file_put_contents(__DIR__ . '/qr_otpauth_test.svg', $svg);
echo "wrote qr_otpauth_test.svg bytes=" . strlen($svg) . PHP_EOL;
echo "ALL_OK\n";
