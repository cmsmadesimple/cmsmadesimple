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
 * WebAuthn / MFA factor display labels from authenticator metadata.
 *
 * @since 2.2.24
 */
final class FactorDisplay
{
    public const LABEL_PLATFORM = 'Passkey / Windows Hello';
    public const LABEL_SECURITY_KEY = 'Security key';
    public const LABEL_PASSKEY = 'Passkey';

    /**
     * Built-in auto labels (not user renames).
     *
     * @return array<int,string>
     */
    public static function auto_labels(): array
    {
        return [
            self::LABEL_PLATFORM,
            self::LABEL_SECURITY_KEY,
            self::LABEL_PASSKEY,
        ];
    }

    /**
     * @param array<int,string> $transports
     */
    public static function suggest_label(?string $attachment, array $transports = [], ?string $device_type = null): string
    {
        $attachment = $attachment !== null ? strtolower(trim($attachment)) : '';
        $transports = array_values(array_filter(array_map(static function ($t) {
            return strtolower(trim((string) $t));
        }, $transports)));
        $device_type = $device_type !== null ? strtolower(trim($device_type)) : '';

        $roaming = array_values(array_intersect($transports, ['usb', 'nfc', 'ble']));
        $internal = in_array('internal', $transports, true);

        if (
            $attachment === 'cross-platform'
            || ($roaming && !$internal)
            || ($device_type === 'multi-device' && $attachment !== 'platform')
        ) {
            // Prefer generic "Security key" (covers YubiKey and other roaming authenticators).
            return self::LABEL_SECURITY_KEY;
        }
        if ($attachment === 'platform' || $internal) {
            return self::LABEL_PLATFORM;
        }
        if (in_array('hybrid', $transports, true)) {
            return self::LABEL_PASSKEY;
        }
        return self::LABEL_PASSKEY;
    }

    /**
     * @param array<string,mixed> $meta
     * @return array{authenticatorAttachment:?string,transports:array<int,string>,credentialDeviceType:?string,label_custom:bool}
     */
    public static function normalize_meta(array $meta): array
    {
        $attachment = isset($meta['authenticatorAttachment']) ? strtolower(trim((string) $meta['authenticatorAttachment'])) : '';
        if ($attachment !== 'platform' && $attachment !== 'cross-platform') {
            $attachment = '';
        }
        $transports = [];
        if (!empty($meta['transports']) && is_array($meta['transports'])) {
            foreach ($meta['transports'] as $t) {
                $t = strtolower(trim((string) $t));
                if ($t !== '' && !in_array($t, $transports, true)) {
                    $transports[] = $t;
                }
            }
        }
        $device_raw = isset($meta['credentialDeviceType']) ? strtolower(trim((string) $meta['credentialDeviceType'])) : '';
        $device = '';
        if (in_array($device_raw, ['singledevice', 'single-device'], true)) {
            $device = 'single-device';
        } elseif (in_array($device_raw, ['multidevice', 'multi-device'], true)) {
            $device = 'multi-device';
        }
        return [
            'authenticatorAttachment' => $attachment !== '' ? $attachment : null,
            'transports' => $transports,
            'credentialDeviceType' => $device !== '' ? $device : null,
            'label_custom' => !empty($meta['label_custom']),
        ];
    }

    /**
     * @param array<string,mixed> $factor
     * @return array<string,mixed>
     */
    public static function decode_meta(array $factor): array
    {
        $raw = $factor['meta_json'] ?? null;
        if (!is_string($raw) || $raw === '') {
            return self::normalize_meta([]);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::normalize_meta([]);
        }
        return self::normalize_meta($decoded);
    }

    /**
     * Encode meta for storage (never includes secrets).
     *
     * @param array<string,mixed> $meta
     */
    public static function encode_meta(array $meta): string
    {
        $n = self::normalize_meta($meta);
        return json_encode($n, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function credential_suffix(?string $credential_id_b64): string
    {
        if ($credential_id_b64 === null || $credential_id_b64 === '') {
            return '';
        }
        $clean = preg_replace('/[^A-Za-z0-9+\/=_-]/', '', $credential_id_b64);
        if ($clean === null || strlen($clean) < 4) {
            return '';
        }
        return substr($clean, -6);
    }

    /**
     * Resolve a user-visible label for a stored factor row.
     *
     * @param array<string,mixed> $factor
     * @param array<int,array<string,mixed>> $siblings Same-user factors (for ambiguity suffix)
     */
    public static function display_label(array $factor, array $siblings = []): string
    {
        $meta = self::decode_meta($factor);
        $stored = trim((string) ($factor['label'] ?? ''));
        $custom = $meta['label_custom'] || ($stored !== '' && !in_array($stored, self::auto_labels(), true));

        if ($custom && $stored !== '') {
            return $stored;
        }

        $label = $stored;
        if ($meta['authenticatorAttachment'] !== null || $meta['transports'] || $meta['credentialDeviceType'] !== null) {
            $label = self::suggest_label(
                $meta['authenticatorAttachment'],
                $meta['transports'],
                $meta['credentialDeviceType']
            );
        } elseif ($label === '' || in_array($label, self::auto_labels(), true)) {
            // Legacy rows forced "Passkey / Windows Hello" for every WebAuthn enroll.
            $label = $label !== '' ? $label : self::LABEL_PASSKEY;
        }

        if (($factor['factor_type'] ?? '') === 'webauthn' && self::needs_suffix($factor, $label, $siblings)) {
            $suffix = self::credential_suffix(isset($factor['credential_id']) ? (string) $factor['credential_id'] : null);
            if ($suffix !== '') {
                return $label . ' (' . $suffix . ')';
            }
        }
        return $label !== '' ? $label : self::LABEL_PASSKEY;
    }

    /**
     * @param array<string,mixed> $factor
     * @param array<int,array<string,mixed>> $siblings
     */
    private static function needs_suffix(array $factor, string $label, array $siblings): bool
    {
        $meta = self::decode_meta($factor);
        if ($meta['authenticatorAttachment'] === null && !$meta['transports'] && $meta['credentialDeviceType'] === null) {
            // Ambiguous legacy rows without metadata: always suffix when a credential exists.
            return !empty($factor['credential_id']);
        }
        if (!$siblings) {
            return false;
        }
        $matches = 0;
        foreach ($siblings as $sib) {
            if (($sib['factor_type'] ?? '') !== 'webauthn') {
                continue;
            }
            if (!(int) ($sib['enabled'] ?? 0) && !(int) ($factor['enabled'] ?? 0)) {
                // still count enabled peers primarily
            }
            $sib_label = self::display_label_raw($sib);
            if ($sib_label === $label) {
                $matches++;
            }
        }
        return $matches > 1;
    }

    /**
     * Label without credential suffix (avoids recursion when counting siblings).
     *
     * @param array<string,mixed> $factor
     */
    private static function display_label_raw(array $factor): string
    {
        $meta = self::decode_meta($factor);
        $stored = trim((string) ($factor['label'] ?? ''));
        $custom = $meta['label_custom'] || ($stored !== '' && !in_array($stored, self::auto_labels(), true));
        if ($custom && $stored !== '') {
            return $stored;
        }
        if ($meta['authenticatorAttachment'] !== null || $meta['transports'] || $meta['credentialDeviceType'] !== null) {
            return self::suggest_label(
                $meta['authenticatorAttachment'],
                $meta['transports'],
                $meta['credentialDeviceType']
            );
        }
        return $stored !== '' ? $stored : self::LABEL_PASSKEY;
    }

    /**
     * Whether a disabled factor may safely be re-enabled without re-enroll.
     *
     * @param array<string,mixed> $factor
     */
    public static function factor_can_enable(array $factor): bool
    {
        if ((int) ($factor['enabled'] ?? 0) === 1) {
            return false;
        }
        $type = (string) ($factor['factor_type'] ?? '');
        if ($type === 'webauthn') {
            $pk = trim((string) ($factor['public_key'] ?? ''));
            return $pk !== '' && $pk !== '[]' && $pk !== '{}';
        }
        if ($type === 'totp') {
            return !empty($factor['secret_enc']);
        }
        if ($type === 'sms') {
            return !empty($factor['phone_e164_enc']);
        }
        return true;
    }

    /**
     * Enrich factors for templates: display_label, meta summary, credential_suffix.
     *
     * @param array<int,array<string,mixed>> $factors
     * @return array<int,array<string,mixed>>
     */
    public static function decorate_factors(array $factors): array
    {
        $out = [];
        foreach ($factors as $f) {
            $meta = self::decode_meta($f);
            $f['enabled'] = (int) ($f['enabled'] ?? 0) === 1;
            $f['can_enable'] = self::factor_can_enable($f);
            $f['display_label'] = self::display_label($f, $factors);
            $f['credential_suffix'] = self::credential_suffix(isset($f['credential_id']) ? (string) $f['credential_id'] : null);
            $f['meta_attachment'] = $meta['authenticatorAttachment'];
            $f['meta_transports'] = $meta['transports'];
            $parts = [];
            if ($meta['authenticatorAttachment']) {
                $parts[] = $meta['authenticatorAttachment'];
            }
            if ($meta['transports']) {
                $parts[] = implode(', ', $meta['transports']);
            }
            $f['meta_summary'] = implode(' / ', $parts);
            $out[] = $f;
        }
        return $out;
    }
}
