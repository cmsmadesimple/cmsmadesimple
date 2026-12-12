<?php
#CMS - CMS Made Simple
#(c) 2026 by the CMS Made Simple Development Team / contributors
#Visit our homepage at: https://www.cmsmadesimple.org
#
#This program is free software; you can redistribute it and/or modify
#it under the terms of the GNU General Public License as published by
#the Free Software Foundation; either version 2 of the License, or
#(at your option) any later version.

namespace CMSMS\Mfa;

/**
 * Inline SVG QR codes for TOTP otpauth:// URIs.
 *
 * Uses the bundled MIT QRCode for PHP5 library under third_party/
 * (Kazuhiko Arase). No CDN and no remote QR endpoints that would receive
 * the secret.
 *
 * @since 2.2.24
 */
final class QrSvg
{
    /**
     * Render a QR code as an inline SVG fragment (no XML declaration).
     *
     * @param string $data Payload (e.g. otpauth URI)
     * @param int $module_px Module size in SVG units
     * @param int $quiet Quiet-zone modules
     * @param string $ecc L|M|Q|H (default M)
     */
    public static function svg(string $data, int $module_px = 4, int $quiet = 4, string $ecc = 'M'): string
    {
        if ($data === '') {
            return '';
        }
        $module_px = max(1, min(16, $module_px));
        $quiet = max(0, min(8, $quiet));

        self::load_library();
        $level = self::ecc_const($ecc);
        try {
            $qr = \QRCode::getMinimumQRCode($data, $level);
        } catch (\Throwable $e) {
            // Never log $data (may contain TOTP secrets).
            return '';
        }

        $n = (int) $qr->getModuleCount();
        if ($n < 21) {
            return '';
        }

        $size = ($n + 2 * $quiet) * $module_px;
        $parts = [];
        $parts[] = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d" role="img">',
            $size,
            $size,
            $size,
            $size
        );
        $parts[] = sprintf('<rect width="%d" height="%d" fill="#ffffff"/>', $size, $size);
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if (!$qr->isDark($r, $c)) {
                    continue;
                }
                $x = ($c + $quiet) * $module_px;
                $y = ($r + $quiet) * $module_px;
                $parts[] = sprintf(
                    '<rect x="%d" y="%d" width="%d" height="%d" fill="#000000"/>',
                    $x,
                    $y,
                    $module_px,
                    $module_px
                );
            }
        }
        $parts[] = '</svg>';
        return implode('', $parts);
    }

    /**
     * Data URI for an <img src="..."> so the secret never leaves the page.
     */
    public static function data_uri(string $data, int $module_px = 4, int $quiet = 4, string $ecc = 'M'): string
    {
        $svg = self::svg($data, $module_px, $quiet, $ecc);
        if ($svg === '') {
            return '';
        }
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private static function load_library(): void
    {
        if (class_exists('QRCode', false)) {
            return;
        }
        $path = __DIR__ . DIRECTORY_SEPARATOR . 'third_party' . DIRECTORY_SEPARATOR . 'qrcode_generator.php';
        if (!is_file($path)) {
            throw new \RuntimeException('QR library missing');
        }
        require_once $path;
    }

    private static function ecc_const(string $ecc): int
    {
        self::load_library();
        switch (strtoupper($ecc)) {
            case 'L':
                return \QR_ERROR_CORRECT_LEVEL_L;
            case 'Q':
                return \QR_ERROR_CORRECT_LEVEL_Q;
            case 'H':
                return \QR_ERROR_CORRECT_LEVEL_H;
            case 'M':
            default:
                return \QR_ERROR_CORRECT_LEVEL_M;
        }
    }
}
