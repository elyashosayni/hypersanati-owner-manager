<?php

defined('ABSPATH') || exit;

final class HOM_SMS_Kavenegar {

    public static function parse_response(
        $http_code,
        $body
    ) {

        $data = json_decode($body, true);

        if (!is_array($data)) {

            return [
                'status' => 'uncertain',
                'error_code' => 'invalid_response',
            ];
        }

        $code = absint(
            $data['return']['status'] ?? 0
        );

        if (200 !== (int) $http_code || 200 !== $code) {

            return [
                'status' => (
                    $code >= 400 && $code < 500
                    && (int) $http_code < 500
                ) ? 'failed' : 'uncertain',
                'provider_code' => (string) $code,
                'error_code' => 'provider_rejected',
            ];
        }

        $entries = $data['entries'] ?? [];

        if (!is_array($entries)) {

            return [
                'status' => 'uncertain',
                'error_code' => 'invalid_entries',
            ];
        }

        $entry = $entries[0] ?? $entries;

        $message_id = (string) (
            $entry['messageid'] ?? ''
        );

        if (!preg_match('/^[0-9]+$/D', $message_id)) {

            return [
                'status' => 'uncertain',
                'error_code' => 'missing_message_id',
            ];
        }

        return [
            'status' => 'accepted',
            'provider_message_id' => $message_id,
            'provider_code' => (string) $code,
            'error_code' => '',
        ];
    }

    public static function send($recipient, $message) {

        if (!HOM_SMS_Settings::live_allowed()) {

            return [
                'status' => 'blocked',
                'error_code' => 'live_not_allowed',
            ];
        }

        $settings = HOM_SMS_Settings::get();

        if (
            empty($settings['enabled'])
            || 'live' !== $settings['mode']
        ) {

            return [
                'status' => 'blocked',
                'error_code' => 'live_mode_disabled',
            ];
        }

        $recipient = HOM_SMS_Settings::normalize_mobile(
            $recipient
        );

        $message = trim(
            sanitize_textarea_field($message)
        );

        if (
            !$recipient
            || !$message
            || mb_strlen($message) > 1000
        ) {

            return [
                'status' => 'failed',
                'error_code' => 'invalid_message',
            ];
        }

        $url = sprintf(
            'https://api.kavenegar.com/v1/%s/sms/send.json',
            rawurlencode(KAVENEGAR_API_KEY)
        );

        $response = wp_remote_post(
            $url,
            [
                'timeout' => 20,
                'redirection' => 0,
                'sslverify' => true,
                'body' => [
                    'receptor' => $recipient,
                    'sender' => (string) HSB_KAVENEGAR_SENDER,
                    'message' => $message,
                ],
            ]
        );

        if (is_wp_error($response)) {

            return [
                'status' => 'uncertain',
                'error_code' => 'transport_error',
            ];
        }

        return self::parse_response(
            wp_remote_retrieve_response_code($response),
            wp_remote_retrieve_body($response)
        );
    }
}
