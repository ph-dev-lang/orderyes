<?php
/**
 * WordPress privacy exporter and eraser for OrderYes.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles OrderYes personal data export and erasure.
 */
class OrderYes_Privacy
{

    /**
     * Number of orders processed per page.
     *
     * @var int
     */
    private $batch_size = 50;

    /**
     * Register privacy callbacks.
     *
     * @return void
     */
    public function register()
    {

        add_filter(
            'wp_privacy_personal_data_exporters',
            array($this, 'register_exporter')
        );

        add_filter(
            'wp_privacy_personal_data_erasers',
            array($this, 'register_eraser')
        );
    }

    /**
     * Register the OrderYes personal data exporter.
     *
     * @param array $exporters Registered exporters.
     * @return array
     */
    public function register_exporter($exporters)
    {

        $exporters['orderyes'] = array(
            'exporter_friendly_name' => __(
                'OrderYes WhatsApp Data',
                'orderyes'
            ),
            'callback' => array(
                $this,
                'export_personal_data',
            ),
        );

        return $exporters;
    }

    /**
     * Register the OrderYes personal data eraser.
     *
     * @param array $erasers Registered erasers.
     * @return array
     */
    public function register_eraser($erasers)
    {

        $erasers['orderyes'] = array(
            'eraser_friendly_name' => __(
                'OrderYes WhatsApp Data',
                'orderyes'
            ),
            'callback' => array(
                $this,
                'erase_personal_data',
            ),
        );

        return $erasers;
    }

    /**
     * Retrieve matching WooCommerce orders.
     *
     * @param string $email Customer email address.
     * @param int    $page  Page number.
     * @return array
     */
    private function get_customer_orders($email, $page)
    {

        if (!function_exists('wc_get_orders')) {
            return array();
        }

        return wc_get_orders(
            array(
                'billing_email' => $email,
                'limit' => $this->batch_size,
                'page' => $page,
                'orderby' => 'ID',
                'order' => 'ASC',
                'return' => 'objects',
            )
        );
    }

    /**
     * Export OrderYes personal data.
     *
     * @param string $email Customer email address.
     * @param int    $page  Page number.
     * @return array
     */
    public function export_personal_data($email, $page = 1)
    {

        $email = sanitize_email($email);
        $page = max(1, absint($page));

        $data_to_export = array();

        if (!is_email($email)) {
            return array(
                'data' => array(),
                'done' => true,
            );
        }

        $orders = $this->get_customer_orders($email, $page);

        foreach ($orders as $order) {

            if (!$order instanceof WC_Order) {
                continue;
            }

            $consent = $order->get_meta(
                '_orderyes_whatsapp_consent'
            );

            $phone = $order->get_meta(
                '_orderyes_whatsapp_phone'
            );

            $source = $order->get_meta(
                '_orderyes_whatsapp_phone_source'
            );

            $consent_at = $order->get_meta(
                '_orderyes_whatsapp_consent_at'
            );

            $version = $order->get_meta(
                '_orderyes_whatsapp_consent_version'
            );

            $consent_text = $order->get_meta(
                '_orderyes_whatsapp_consent_text'
            );

            // Skip orders without OrderYes privacy data.
            if (
                '' === $consent &&
                '' === $phone &&
                '' === $source &&
                '' === $consent_at &&
                '' === $version &&
                '' === $consent_text
            ) {
                continue;
            }

            $order_data = array(
                array(
                    'name' => __('Order ID', 'orderyes'),
                    'value' => (string) $order->get_id(),
                ),
                array(
                    'name' => __('WhatsApp Number', 'orderyes'),
                    'value' => 'yes' === $consent ? $phone : '',
                ),
                array(
                    'name' => __('Number Source', 'orderyes'),
                    'value' => $source,
                ),
                array(
                    'name' => __('WhatsApp Consent', 'orderyes'),
                    'value' => $consent,
                ),
                array(
                    'name' => __('Consent Date (GMT)', 'orderyes'),
                    'value' => $consent_at,
                ),
                array(
                    'name' => __('Consent Version', 'orderyes'),
                    'value' => $version,
                ),
                array(
                    'name' => __('Consent Wording', 'orderyes'),
                    'value' => $consent_text,
                ),
            );

            $data_to_export[] = array(
                'group_id' => 'orderyes',
                'group_label' => __(
                    'OrderYes WhatsApp Data',
                    'orderyes'
                ),
                'item_id' => 'order-' . $order->get_id(),
                'data' => $order_data,
            );
        }

        return array(
            'data' => $data_to_export,
            'done' => count($orders) < $this->batch_size,
        );
    }

    /**
     * Erase OrderYes personal data.
     *
     * @param string $email Customer email address.
     * @param int    $page  Page number.
     * @return array
     */
    public function erase_personal_data($email, $page = 1)
    {

        $email = sanitize_email($email);
        $page = max(1, absint($page));

        $items_removed = false;

        if (!is_email($email)) {
            return array(
                'items_removed' => false,
                'items_retained' => false,
                'messages' => array(),
                'done' => true,
            );
        }

        $orders = $this->get_customer_orders($email, $page);

        $meta_keys = array(
            '_orderyes_whatsapp_phone',
            '_orderyes_whatsapp_phone_source',
            '_orderyes_whatsapp_consent',
            '_orderyes_whatsapp_consent_at',
            '_orderyes_whatsapp_consent_version',
            '_orderyes_whatsapp_consent_text',
        );

        foreach ($orders as $order) {

            if (!$order instanceof WC_Order) {
                continue;
            }

            $order_changed = false;

            foreach ($meta_keys as $meta_key) {

                if ('' !== $order->get_meta($meta_key)) {

                    $order->delete_meta_data($meta_key);

                    $order_changed = true;
                }
            }

            if ($order_changed) {

                $order->save();

                $items_removed = true;
            }
        }

        return array(
            'items_removed' => $items_removed,
            'items_retained' => false,
            'messages' => array(),
            'done' => count($orders) < $this->batch_size,
        );
    }
}