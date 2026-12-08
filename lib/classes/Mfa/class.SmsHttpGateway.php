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
 * Provider-agnostic HTTP SMS gateway (POST JSON or form).
 * Configure via config.php keys (preferred) or encrypted siteprefs. Never commit secrets.
 *
 * Config keys (cms_config):
 * - mfa_sms_enabled (bool)
 * - mfa_sms_url (string)
 * - mfa_sms_token (string) Authorization bearer or custom
 * - mfa_sms_from (string)
 * - mfa_sms_json (bool) default true
 *
 * @since 2.2.24
 */
final class SmsHttpGateway implements SmsProviderInterface
{
    public function is_enabled(): bool
    {
        $config = \cms_config::get_instance();
        if (!empty($config['mfa_sms_enabled'])) {
            return !empty($config['mfa_sms_url']);
        }
        return ((int) \cms_siteprefs::get('mfa_sms_enabled', 0) === 1)
            && trim((string) \cms_siteprefs::get('mfa_sms_url', '')) !== '';
    }

    public function send(string $e164, string $message): bool
    {
        if (!$this->is_enabled()) {
            return false;
        }
        $e164 = preg_replace('/[^\d\+]/', '', $e164);
        if ($e164 === '' || strlen($message) < 4) {
            return false;
        }

        $url = $this->setting('mfa_sms_url');
        $token = $this->setting('mfa_sms_token');
        $from = $this->setting('mfa_sms_from');
        $as_json = $this->setting_bool('mfa_sms_json', true);

        $payload = [
            'to' => $e164,
            'from' => $from,
            'message' => $message,
            'body' => $message,
        ];

        $headers = ['Accept: application/json'];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        if ($as_json) {
            $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers[] = 'Content-Type: application/json';
        } else {
            $body = http_build_query($payload);
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => 15,
                'ignore_errors' => true,
            ],
        ]);

        $result = @file_get_contents($url, false, $ctx);
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }
        // Never log token, phone, or message body.
        if ($result === false || ($code > 0 && ($code < 200 || $code >= 300))) {
            audit('', 'MFA SMS', 'Gateway send failed HTTP ' . $code);
            return false;
        }
        return true;
    }

    private function setting(string $key): string
    {
        $config = \cms_config::get_instance();
        if (isset($config[$key]) && $config[$key] !== '') {
            return (string) $config[$key];
        }
        return (string) \cms_siteprefs::get($key, '');
    }

    private function setting_bool(string $key, bool $default): bool
    {
        $config = \cms_config::get_instance();
        if (array_key_exists($key, (array) $config)) {
            return (bool) $config[$key];
        }
        $v = \cms_siteprefs::get($key, $default ? '1' : '0');
        return ((string) $v === '1' || $v === 1 || $v === true);
    }
}
