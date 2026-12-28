<?php
/**
 * Stores WhatsApp message history and event records for OrderYes.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles WhatsApp message history storage.
 */
class OrderYes_Message_Log
{

    /**
     * Get the messages database table name.
     *
     * @return string
     */
    private static function get_table_name()
    {
        global $wpdb;

        return $wpdb->prefix . 'orderyes_messages';
    }

    /**
     * Get the message events database table name.
     *
     * @return string
     */
    private static function get_events_table_name()
    {
        global $wpdb;

        return $wpdb->prefix . 'orderyes_message_events';
    }

    /**
     * Create or update the message history tables.
     *
     * @return void
     */
    public static function create_table()
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();

        // Main message history table.
        $table_name = self::get_table_name();

        $sql = "CREATE TABLE {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            direction varchar(20) NOT NULL,
            message_type varchar(30) NOT NULL DEFAULT 'text',
            message_id varchar(191) DEFAULT NULL,
            recipient_phone varchar(30) NOT NULL DEFAULT '',
            message_content longtext NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            error_code varchar(100) DEFAULT NULL,
            error_message text DEFAULT NULL,
            created_at datetime NOT NULL,
            sent_at datetime DEFAULT NULL,
            delivered_at datetime DEFAULT NULL,
            read_at datetime DEFAULT NULL,
            failed_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY order_id (order_id),
            KEY message_id (message_id),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql);

        // Individual message event history table.
        $events_table = self::get_events_table_name();

        $events_sql = "CREATE TABLE {$events_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            message_id varchar(191) NOT NULL,
            event_type varchar(30) NOT NULL,
            event_time datetime NOT NULL,
            recorded_at datetime NOT NULL,
            error_code varchar(100) DEFAULT NULL,
            error_message text DEFAULT NULL,
            event_key char(64) NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY event_key (event_key),
            KEY message_id (message_id),
            KEY event_type (event_type),
            KEY event_time (event_time)
        ) {$charset_collate};";

        dbDelta($events_sql);
    }


    /**
     * Check whether the message database tables need upgrading.
     *
     * @return void
     */
    public static function maybe_upgrade()
    {
        $database_version = '1.1.0';

        $installed_version = get_option(
            'orderyes_message_db_version',
            ''
        );

        if (version_compare($installed_version, $database_version, '<')) {

            self::create_table();

            update_option(
                'orderyes_message_db_version',
                $database_version
            );
        }
    }


    /**
     * Save an outgoing or incoming WhatsApp message.
     *
     * @param array $data Message information.
     * @return int|WP_Error Inserted record ID or error.
     */
    public static function add_message($data)
    {
        global $wpdb;

        if (!is_array($data)) {
            return new WP_Error(
                'orderyes_invalid_message',
                __('Invalid message information.', 'orderyes')
            );
        }

        $order_id = absint($data['order_id'] ?? 0);

        $direction = sanitize_key(
            $data['direction'] ?? ''
        );

        $allowed_directions = array(
            'outgoing',
            'incoming',
        );

        if (
            !$order_id ||
            !in_array($direction, $allowed_directions, true)
        ) {
            return new WP_Error(
                'orderyes_invalid_message_data',
                __('A valid order ID and message direction are required.', 'orderyes')
            );
        }

        $message_type = sanitize_key(
            $data['message_type'] ?? 'text'
        );

        $allowed_types = array(
            'text',
            'template',
            'image',
            'document',
            'audio',
            'video',
            'interactive',
            'other',
        );

        if (!in_array($message_type, $allowed_types, true)) {
            $message_type = 'other';
        }

        $message_id = sanitize_text_field(
            $data['message_id'] ?? ''
        );

        $recipient_phone = sanitize_text_field(
            $data['recipient_phone'] ?? ''
        );

        $message_content = isset($data['message_content'])
            ? sanitize_textarea_field($data['message_content'])
            : '';

        $status = sanitize_key(
            $data['status'] ?? 'pending'
        );

        $allowed_statuses = array(
            'pending',
            'sent',
            'delivered',
            'read',
            'failed',
            'received',
        );

        if (!in_array($status, $allowed_statuses, true)) {
            $status = 'pending';
        }

        $now = current_time('mysql', true);

        $result = $wpdb->insert(
            self::get_table_name(),
            array(
                'order_id' => $order_id,
                'direction' => $direction,
                'message_type' => $message_type,
                'message_id' => $message_id,
                'recipient_phone' => $recipient_phone,
                'message_content' => $message_content,
                'status' => $status,
                'error_code' => sanitize_text_field(
                    $data['error_code'] ?? ''
                ),
                'error_message' => sanitize_textarea_field(
                    $data['error_message'] ?? ''
                ),
                'created_at' => $now,
                'sent_at' => 'sent' === $status ? $now : null,
                'delivered_at' => 'delivered' === $status ? $now : null,
                'read_at' => 'read' === $status ? $now : null,
                'failed_at' => 'failed' === $status ? $now : null,
            ),
            array(
                '%d', // order_id
                '%s', // direction
                '%s', // message_type
                '%s', // message_id
                '%s', // recipient_phone
                '%s', // message_content
                '%s', // status
                '%s', // error_code
                '%s', // error_message
                '%s', // created_at
                '%s', // sent_at
                '%s', // delivered_at
                '%s', // read_at
                '%s', // failed_at
            )
        );

        if (false === $result) {
            return new WP_Error(
                'orderyes_message_save_failed',
                __('The WhatsApp message could not be saved.', 'orderyes')
            );
        }

        $record_id = (int) $wpdb->insert_id;

        // Save the initial message event when a WhatsApp ID exists.
        if ('' !== $message_id) {
            self::add_event(
                array(
                    'message_id' => $message_id,
                    'event_type' => $status,
                    'event_time' => $now,
                    'error_code' => $data['error_code'] ?? '',
                    'error_message' => $data['error_message'] ?? '',
                )
            );
        }

        return $record_id;
    }

    /**
     * Save an individual WhatsApp message event.
     *
     * @param array $data Event information.
     * @return int|false Event record ID or false.
     */
    public static function add_event($data)
    {
        global $wpdb;

        if (!is_array($data)) {
            return false;
        }

        $message_id = sanitize_text_field(
            $data['message_id'] ?? ''
        );

        $event_type = sanitize_key(
            $data['event_type'] ?? ''
        );

        $allowed_events = array(
            'pending',
            'sent',
            'delivered',
            'read',
            'failed',
            'received',
        );

        if (
            '' === $message_id ||
            !in_array($event_type, $allowed_events, true)
        ) {
            return false;
        }

        $event_time = isset($data['event_time'])
            ? sanitize_text_field($data['event_time'])
            : current_time('mysql', true);

        $timestamp = strtotime($event_time);

        if (false === $timestamp) {
            return false;
        }

        $event_time = gmdate('Y-m-d H:i:s', $timestamp);

        $error_code = sanitize_text_field(
            $data['error_code'] ?? ''
        );

        $error_message = sanitize_textarea_field(
            $data['error_message'] ?? ''
        );

        // Generate a unique key to prevent duplicate events.
        $event_key = hash(
            'sha256',
            $message_id . '|' . $event_type . '|' . $event_time
        );

        $events_table = self::get_events_table_name();

        $result = $wpdb->insert(
            $events_table,
            array(
                'message_id' => $message_id,
                'event_type' => $event_type,
                'event_time' => $event_time,
                'recorded_at' => current_time('mysql', true),
                'error_code' => $error_code,
                'error_message' => $error_message,
                'event_key' => $event_key,
            ),
            array(
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
                '%s',
            )
        );

        if (false !== $result) {
            return (int) $wpdb->insert_id;
        }

        // A duplicate event is already stored; return its existing ID.
        $existing_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$events_table}
                WHERE event_key = %s
                LIMIT 1",
                $event_key
            )
        );

        return $existing_id ? (int) $existing_id : false;
    }

    /**
     * Update a message status and preserve its event history.
     *
     * @param string $message_id WhatsApp message ID.
     * @param string $status New status.
     * @param string $error_code Optional error code.
     * @param string $error_message Optional error description.
     * @return bool
     */
    public static function update_message_status(
        $message_id,
        $status,
        $error_code = '',
        $error_message = ''
    ) {
        global $wpdb;

        $message_id = sanitize_text_field($message_id);
        $status = sanitize_key($status);

        $allowed_statuses = array(
            'sent',
            'delivered',
            'read',
            'failed',
        );

        if (
            '' === $message_id ||
            !in_array($status, $allowed_statuses, true)
        ) {
            return false;
        }

        $table_name = self::get_table_name();

        // Confirm that the message exists before updating it.
        $message_exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table_name}
                WHERE message_id = %s
                LIMIT 1",
                $message_id
            )
        );

        if (!$message_exists) {
            return false;
        }

        $now = current_time('mysql', true);

        $data = array(
            'status' => $status,
        );

        $formats = array('%s');

        $timestamp_columns = array(
            'sent' => 'sent_at',
            'delivered' => 'delivered_at',
            'read' => 'read_at',
            'failed' => 'failed_at',
        );

        $column = $timestamp_columns[$status];

        $data[$column] = $now;
        $formats[] = '%s';

        if ('failed' === $status) {
            $data['error_code'] = sanitize_text_field($error_code);
            $data['error_message'] = sanitize_textarea_field($error_message);

            $formats[] = '%s';
            $formats[] = '%s';
        }

        $result = $wpdb->update(
            $table_name,
            $data,
            array(
                'message_id' => $message_id,
            ),
            $formats,
            array('%s')
        );

        if (false === $result) {
            return false;
        }

        // Preserve this status change as a separate event.
        $event_id = self::add_event(
            array(
                'message_id' => $message_id,
                'event_type' => $status,
                'event_time' => $now,
                'error_code' => $error_code,
                'error_message' => $error_message,
            )
        );

        return false !== $event_id;
    }

    /**
     * Retrieve messages belonging to a WooCommerce order.
     *
     * @param int $order_id WooCommerce order ID.
     * @return array
     */
    public static function get_order_messages($order_id)
    {
        global $wpdb;

        $order_id = absint($order_id);

        if (!$order_id) {
            return array();
        }

        $table_name = self::get_table_name();

        $query = $wpdb->prepare(
            "SELECT * FROM {$table_name}
            WHERE order_id = %d
            ORDER BY created_at ASC, id ASC",
            $order_id
        );

        $messages = $wpdb->get_results($query, ARRAY_A);

        return is_array($messages) ? $messages : array();
    }

    /**
     * Retrieve all events for a WhatsApp message.
     *
     * @param string $message_id WhatsApp message ID.
     * @return array
     */
    public static function get_message_events($message_id)
    {
        global $wpdb;

        $message_id = sanitize_text_field($message_id);

        if ('' === $message_id) {
            return array();
        }

        $table_name = self::get_events_table_name();

        $query = $wpdb->prepare(
            "SELECT * FROM {$table_name}
            WHERE message_id = %s
            ORDER BY event_time ASC, id ASC",
            $message_id
        );

        $events = $wpdb->get_results($query, ARRAY_A);

        return is_array($events) ? $events : array();
    }
}