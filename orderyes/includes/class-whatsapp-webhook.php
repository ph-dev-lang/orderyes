<?php
/**
 * Receives and processes WhatsApp Cloud API webhooks.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles incoming WhatsApp messages and status updates.
 */
class OrderYes_WhatsApp_Webhook
{

    /**
     * REST API namespace.
     *
     * @var string
     */
    private $namespace = 'orderyes/v1';

    /**
     * Register webhook REST API routes.
     *
     * @return void
     */
    public function register()
    {
        add_action(
            'rest_api_init',
            array($this, 'register_routes')
        );
    }

    /**
     * Register GET and POST webhook endpoints.
     *
     * @return void
     */
    public function register_routes()
    {

        register_rest_route(
            $this->namespace,
            '/webhook',
            array(
                array(
                    'methods' => WP_REST_Server::READABLE,
                    'callback' => array($this, 'verify_webhook'),
                    'permission_callback' => '__return_true',
                ),
                array(
                    'methods' => WP_REST_Server::CREATABLE,
                    'callback' => array($this, 'receive_webhook'),
                    'permission_callback' => '__return_true',
                ),
            )
        );
    }

    /**
     * Verify Meta's webhook subscription request.
     *
     * @param WP_REST_Request $request REST request.
     * @return WP_REST_Response|WP_Error
     */
    public function verify_webhook($request)
    {

        $settings = get_option('orderyes_settings', array());

        $settings = is_array($settings) ? $settings : array();

        $verify_token = $settings['webhook_verify_token'] ?? '';


        $params = $request->get_query_params();

        // Support both original Meta parameter names and PHP-normalized names.
        $mode = $params['hub_mode'] ?? $params['hub.mode'] ?? '';

        $received_token = $params['hub_verify_token']
            ?? $params['hub.verify_token']
            ?? '';

        $challenge = $params['hub_challenge']
            ?? $params['hub.challenge']
            ?? '';


        if (
            !is_string($verify_token) ||
            '' === trim($verify_token) ||
            'subscribe' !== $mode ||
            !is_string($received_token) ||
            !hash_equals($verify_token, $received_token) ||
            !is_scalar($challenge) ||
            '' === (string) $challenge
        ) {
            return new WP_Error(
                'orderyes_webhook_verification_failed',
                __('WhatsApp webhook verification failed.', 'orderyes'),
                array('status' => 403)
            );
        }

        /*
         * Meta expects the challenge as plain text,
         * not as a JSON string.
         */


        $response = new WP_REST_Response(
            (string) $challenge,
            200
        );

        $response->header(
            'Content-Type',
            'text/plain; charset=utf-8'
        );

        /*
         * Return Meta's challenge as plain text.
         * WordPress must not JSON-encode this response.
         */
        add_filter(
            'rest_pre_serve_request',
            function ($served, $result, $request, $server) {

                if (
                    $request instanceof WP_REST_Request &&
                    '/orderyes/v1/webhook' === $request->get_route() &&
                    'GET' === $request->get_method() &&
                    $result instanceof WP_REST_Response &&
                    200 === $result->get_status()
                ) {
                    header('Content-Type: text/plain; charset=utf-8');

                    echo (string) $result->get_data();

                    return true;
                }

                return $served;
            },
            10,
            4
        );

        return $response;


    }

    /**
     * Receive and validate Meta webhook notifications.
     *
     * @param WP_REST_Request $request REST request.
     * @return WP_REST_Response|WP_Error
     */
    public function receive_webhook($request)
    {

        $settings = get_option('orderyes_settings', array());

        $settings = is_array($settings) ? $settings : array();

        $app_secret = $settings['app_secret'] ?? '';

        $phone_number_id = $settings['phone_number_id'] ?? '';

        $business_account_id = $settings['business_account_id'] ?? '';



        if (
            !is_string($app_secret) ||
            '' === trim($app_secret) ||
            !is_string($phone_number_id) ||
            '' === trim($phone_number_id) ||
            !is_string($business_account_id) ||
            '' === trim($business_account_id)
        ) {
            return new WP_Error(
                'orderyes_webhook_not_configured',
                __('WhatsApp webhook credentials are not configured.', 'orderyes'),
                array('status' => 503)
            );
        }

        /*
         * Get the original request body.
         * Do not re-encode decoded JSON for signature verification.
         */
        $raw_body = $request->get_body();

        $signature = $request->get_header('x-hub-signature-256');

        if (
            !is_string($signature) ||
            !preg_match('/^sha256=[a-f0-9]{64}$/', $signature)
        ) {
            return new WP_Error(
                'orderyes_invalid_webhook_signature',
                __('Invalid WhatsApp webhook signature.', 'orderyes'),
                array('status' => 401)
            );
        }

        $expected_signature = 'sha256=' . hash_hmac(
            'sha256',
            $raw_body,
            $app_secret
        );

        if (!hash_equals($expected_signature, $signature)) {
            return new WP_Error(
                'orderyes_webhook_signature_mismatch',
                __('WhatsApp webhook signature verification failed.', 'orderyes'),
                array('status' => 401)
            );
        }


        $payload = json_decode($raw_body, true);

        // Reject malformed JSON and unexpected webhook structures.
        if (
            JSON_ERROR_NONE !== json_last_error() ||
            !is_array($payload) ||
            'whatsapp_business_account' !== ($payload['object'] ?? '') ||
            !isset($payload['entry']) ||
            !is_array($payload['entry'])
        ) {
            return new WP_Error(
                'orderyes_invalid_webhook_payload',
                __('Invalid WhatsApp webhook payload.', 'orderyes'),
                array('status' => 400)
            );
        }


        $entries = $payload['entry'] ?? array();

        if (!is_array($entries)) {
            return new WP_Error(
                'orderyes_invalid_webhook_entries',
                __('Invalid WhatsApp webhook entries.', 'orderyes'),
                array('status' => 400)
            );
        }

        foreach ($entries as $entry) {

            if (!is_array($entry)) {
                continue;
            }

            // Verify that this event belongs to our configured business account.
            $received_business_account_id = $entry['id'] ?? '';

            if (
                !is_string($received_business_account_id) ||
                '' === $received_business_account_id ||
                !hash_equals(
                    trim($business_account_id),
                    $received_business_account_id
                )
            ) {
                continue;
            }

            $changes = $entry['changes'] ?? array();

            if (!is_array($changes)) {
                continue;
            }

            foreach ($changes as $change) {

                if (
                    !is_array($change) ||
                    'messages' !== ($change['field'] ?? '')
                ) {
                    continue;
                }

                $value = $change['value'] ?? null;

                if (
                    !is_array($value) ||
                    (
                        !isset($value['messages']) &&
                        !isset($value['statuses'])
                    )
                ) {
                    continue;
                }


                $metadata = $value['metadata'] ?? array();

                $received_phone_id = '';

                if (
                    is_array($metadata) &&
                    isset($metadata['phone_number_id']) &&
                    is_string($metadata['phone_number_id'])
                ) {
                    $received_phone_id = $metadata['phone_number_id'];
                }


                /*
                 * Only process events for our configured
                 * WhatsApp business phone number.
                 */
                if (
                    '' === $received_phone_id ||
                    !hash_equals(trim($phone_number_id), $received_phone_id)
                ) {
                    continue;
                }

                $statuses = $value['statuses'] ?? array();

                if (is_array($statuses)) {
                    foreach ($statuses as $status) {
                        if (is_array($status)) {
                            $this->process_status($status);
                        }
                    }
                }

                $messages = $value['messages'] ?? array();

                if (is_array($messages)) {
                    foreach ($messages as $message) {
                        if (is_array($message)) {
                            $this->process_incoming_message($message);
                        }
                    }
                }
            }
        }

        return new WP_REST_Response(
            array('received' => true),
            200
        );
    }

    /**
     * Process an outgoing message status update.
     *
     * @param array $status WhatsApp status information.
     * @return void
     */
    private function process_status($status)
    {
        global $wpdb;

        $message_id = sanitize_text_field(
            $status['id'] ?? ''
        );

        $status_value = sanitize_key(
            $status['status'] ?? ''
        );

        $allowed_statuses = array(
            'sent',
            'delivered',
            'read',
            'failed',
        );

        if (
            '' === $message_id ||
            !in_array($status_value, $allowed_statuses, true)
        ) {
            return;
        }

        $table_name = $wpdb->prefix . 'orderyes_messages';

        $existing_message = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id FROM {$table_name}
                WHERE message_id = %s
                LIMIT 1",
                $message_id
            ),
            ARRAY_A
        );

        if (!is_array($existing_message)) {
            return;
        }

        $timestamp = isset($status['timestamp'])
            ? absint($status['timestamp'])
            : time();

        $event_time = gmdate('Y-m-d H:i:s', $timestamp);

        $error_code = '';
        $error_message = '';

        if ('failed' === $status_value) {

            $errors = $status['errors'] ?? array();

            if (isset($errors[0]) && is_array($errors[0])) {

                $error = $errors[0];

                $error_code = sanitize_text_field(
                    (string) ($error['code'] ?? '')
                );

                $error_message = sanitize_textarea_field(
                    $error['error_data']['details'] ??
                    $error['message'] ??
                    ''
                );
            }
        }

        $timestamp_columns = array(
            'sent' => 'sent_at',
            'delivered' => 'delivered_at',
            'read' => 'read_at',
            'failed' => 'failed_at',
        );

        $column = $timestamp_columns[$status_value];

        $update_data = array(
            'status' => $status_value,
            $column => $event_time,
        );

        $update_formats = array('%s', '%s');

        if ('failed' === $status_value) {
            $update_data['error_code'] = $error_code;
            $update_data['error_message'] = $error_message;

            $update_formats[] = '%s';
            $update_formats[] = '%s';
        }

        $wpdb->update(
            $table_name,
            $update_data,
            array(
                'message_id' => $message_id,
            ),
            $update_formats,
            array('%s')
        );

        /*
         * Preserve the original Meta event timestamp.
         */
        OrderYes_Message_Log::add_event(
            array(
                'message_id' => $message_id,
                'event_type' => $status_value,
                'event_time' => $event_time,
                'error_code' => $error_code,
                'error_message' => $error_message,
            )
        );
    }

    /**
     * Process an incoming customer WhatsApp message.
     *
     * @param array $message Incoming message information.
     * @return void
     */
    private function process_incoming_message($message)
    {

        $message_id = sanitize_text_field(
            $message['id'] ?? ''
        );

        $phone = sanitize_text_field(
            $message['from'] ?? ''
        );

        if ('' === $message_id || '' === $phone) {
            return;
        }

        $message_type = sanitize_key(
            $message['type'] ?? 'other'
        );

        $message_content = $this->get_message_content(
            $message,
            $message_type
        );

        $timestamp = isset($message['timestamp'])
            ? absint($message['timestamp'])
            : time();

        $event_time = gmdate('Y-m-d H:i:s', $timestamp);

        $this->save_incoming_message(
            array(
                'message_id' => $message_id,
                'phone' => $phone,
                'message_type' => $message_type,
                'message_content' => $message_content,
                'event_time' => $event_time,
            )
        );
    }

    /**
     * Extract readable content from an incoming message.
     *
     * Media files are not downloaded or retained.
     *
     * @param array  $message      Incoming message.
     * @param string $message_type Message type.
     * @return string
     */
    private function get_message_content($message, $message_type)
    {

        switch ($message_type) {

            case 'text':
                return sanitize_textarea_field(
                    $message['text']['body'] ?? ''
                );

            case 'button':
                return sanitize_textarea_field(
                    $message['button']['text'] ?? '[Button response]'
                );

            case 'interactive':

                $interactive = $message['interactive'] ?? array();

                if (isset($interactive['button_reply']['title'])) {
                    return sanitize_textarea_field(
                        $interactive['button_reply']['title']
                    );
                }

                if (isset($interactive['list_reply']['title'])) {
                    return sanitize_textarea_field(
                        $interactive['list_reply']['title']
                    );
                }

                return '[Interactive response received]';

            case 'image':
                return '[Image received]';

            case 'document':
                return '[Document received]';

            case 'audio':
                return '[Audio received]';

            case 'video':
                return '[Video received]';

            case 'location':
                return '[Location message received]';

            case 'contacts':
                return '[Contact information received]';

            default:
                return '[Unsupported message type: ' .
                    sanitize_text_field($message_type) . ']';
        }
    }

    /**
     * Save an incoming message and prevent duplicate webhook records.
     *
     * Unmatched replies are saved with order_id = 0.
     *
     * @param array $data Incoming message data.
     * @return void
     */
    private function save_incoming_message($data)
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'orderyes_messages';

        $message_id = $data['message_id'];

        // Meta can retry webhook notifications. Do not insert duplicates.
        $existing_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table_name}
                WHERE message_id = %s
                LIMIT 1",
                $message_id
            )
        );

        if ($existing_id) {
            return;
        }

        $order_id = $this->find_order_by_phone(
            $data['phone']
        );

        $result = $wpdb->insert(
            $table_name,
            array(
                'order_id' => $order_id,
                'direction' => 'incoming',
                'message_type' => $this->allowed_message_type(
                    $data['message_type']
                ),
                'message_id' => $message_id,
                'recipient_phone' => $data['phone'],
                'message_content' => $data['message_content'],
                'status' => 'received',
                'created_at' => $data['event_time'],
            ),
            array(
                '%d',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            )
        );

        if (false === $result) {
            return;
        }

        OrderYes_Message_Log::add_event(
            array(
                'message_id' => $message_id,
                'event_type' => 'received',
                'event_time' => $data['event_time'],
            )
        );
    }

    /**
     * Match an incoming phone number to the latest consented order.
     *
     * @param string $phone Customer phone number from Meta.
     * @return int Matched order ID, or zero if not found.
     */
    private function find_order_by_phone($phone)
    {

        if (!function_exists('wc_get_orders')) {
            return 0;
        }

        $phone = preg_replace('/[^0-9]/', '', $phone);

        if ('' === $phone) {
            return 0;
        }

        $orders = wc_get_orders(
            array(
                'limit' => 1,
                'orderby' => 'date',
                'order' => 'DESC',
                'return' => 'objects',
                'meta_query' => array(
                    'relation' => 'AND',
                    array(
                        'relation' => 'OR',
                        array(
                            'key' => '_orderyes_whatsapp_phone',
                            'value' => $phone,
                            'compare' => '=',
                        ),
                        array(
                            'key' => '_orderyes_whatsapp_phone',
                            'value' => '+' . $phone,
                            'compare' => '=',
                        ),
                    ),
                    array(
                        'key' => '_orderyes_whatsapp_consent',
                        'value' => 'yes',
                        'compare' => '=',
                    ),
                ),
            )
        );

        if (
            !is_array($orders) ||
            empty($orders[0]) ||
            !$orders[0] instanceof WC_Order
        ) {
            return 0;
        }

        return (int) $orders[0]->get_id();
    }

    /**
     * Restrict stored message types to supported values.
     *
     * @param string $message_type Incoming message type.
     * @return string
     */
    private function allowed_message_type($message_type)
    {

        $allowed_types = array(
            'text',
            'template',
            'image',
            'document',
            'audio',
            'video',
            'interactive',
        );

        return in_array($message_type, $allowed_types, true)
            ? $message_type
            : 'other';
    }
}