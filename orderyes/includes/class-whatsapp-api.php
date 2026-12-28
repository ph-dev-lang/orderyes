<?php
/**
 * WhatsApp Cloud API client for OrderYes.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles communication with Meta's WhatsApp Cloud API.
 */
class OrderYes_WhatsApp_API
{

    /**
     * Meta Graph API version.
     *
     * @var string
     */
    private $api_version = 'v27.0';

    /**
     * API request timeout in seconds.
     *
     * @var int
     */
    private $timeout = 15;

    /**
     * Test the WhatsApp Cloud API connection.
     *
     * Checks the access token, WABA ID and configured
     * WhatsApp business phone number ID.
     *
     * Does not send any WhatsApp messages.
     *
     * @return array
     */
    public function test_connection()
    {

        $settings = get_option('orderyes_settings', array());

        if (!is_array($settings)) {
            $settings = array();
        }

        $access_token = $settings['access_token'] ?? '';
        $business_id = $settings['business_account_id'] ?? '';
        $phone_id = $settings['phone_number_id'] ?? '';

        if (
            !is_string($access_token) ||
            '' === trim($access_token)
        ) {
            return $this->error_result(
                __('Please configure your WhatsApp access token.', 'orderyes')
            );
        }

        if (
            !is_string($business_id) ||
            !preg_match('/^[0-9]+$/', $business_id)
        ) {
            return $this->error_result(
                __('Please enter a valid WhatsApp Business Account ID.', 'orderyes')
            );
        }

        if (
            !is_string($phone_id) ||
            !preg_match('/^[0-9]+$/', $phone_id)
        ) {
            return $this->error_result(
                __('Please enter a valid Phone Number ID.', 'orderyes')
            );
        }

        $endpoint = sprintf(
            'https://graph.facebook.com/%1$s/%2$s/phone_numbers',
            $this->api_version,
            rawurlencode($business_id)
        );

        $endpoint = add_query_arg(
            'fields',
            'id,display_phone_number,verified_name',
            $endpoint
        );

        $response = wp_remote_get(
            $endpoint,
            array(
                'timeout' => $this->timeout,
                'headers' => array(
                    'Authorization' => 'Bearer ' . trim($access_token),
                    'Accept' => 'application/json',
                ),
            )
        );

        if (is_wp_error($response)) {
            return $this->error_result(
                __('Could not connect to Meta. Please check your server connection.', 'orderyes')
            );
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (
            !is_array($data) ||
            $status_code < 200 ||
            $status_code >= 300
        ) {
            $message = __('Meta rejected the connection request.', 'orderyes');

            if (
                is_array($data) &&
                isset($data['error']['message']) &&
                is_string($data['error']['message'])
            ) {
                $message = sanitize_text_field(
                    $data['error']['message']
                );
            }

            return $this->error_result($message);
        }

        if (
            !isset($data['data']) ||
            !is_array($data['data'])
        ) {
            return $this->error_result(
                __('Meta returned an unexpected response.', 'orderyes')
            );
        }

        foreach ($data['data'] as $phone) {

            if (
                !is_array($phone) ||
                !isset($phone['id']) ||
                (string) $phone['id'] !== (string) $phone_id
            ) {
                continue;
            }

            return array(
                'success' => true,
                'message' => __(
                    'WhatsApp Cloud API connection successful.',
                    'orderyes'
                ),
                'display_phone_number' => sanitize_text_field(
                    $phone['display_phone_number'] ?? ''
                ),
                'verified_name' => sanitize_text_field(
                    $phone['verified_name'] ?? ''
                ),
            );
        }

        return $this->error_result(
            __('The configured Phone Number ID was not found in this WhatsApp Business Account.', 'orderyes')
        );
    }

    /**
     * Create a standardized error response.
     *
     * @param string $message Error message.
     * @return array
     */
    private function error_result($message)
    {

        return array(
            'success' => false,
            'message' => $message,
        );
    }
}