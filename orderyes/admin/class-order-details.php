<?php
/**
 * Displays OrderYes WhatsApp information in order details.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Order details display class.
 */
class OrderYes_Order_Details
{

    /**
     * Register order detail hooks.
     *
     * @return void
     */
    public function register()
    {

        add_action(
            'woocommerce_admin_order_data_after_billing_address',
            array($this, 'display_whatsapp_details')
        );
    }

    /**
     * Display WhatsApp information on the order edit screen.
     *
     * @param WC_Order $order WooCommerce order.
     * @return void
     */
    public function display_whatsapp_details($order)
    {

        if (!$order instanceof WC_Order) {
            return;
        }

        if (!current_user_can('edit_shop_order', $order->get_id())) {
            return;
        }

        $phone = $order->get_meta(
            '_orderyes_whatsapp_phone'
        );

        $source = $order->get_meta(
            '_orderyes_whatsapp_phone_source'
        );

        $consent = $order->get_meta(
            '_orderyes_whatsapp_consent'
        );

        $consent_at = $order->get_meta(
            '_orderyes_whatsapp_consent_at'
        );

        $consent_version = $order->get_meta(
            '_orderyes_whatsapp_consent_version'
        );

        ?>
        <div class="orderyes-order-details">

            <h3>
                <?php esc_html_e('OrderYes WhatsApp Details', 'orderyes'); ?>
            </h3>

            <p>
                <strong><?php esc_html_e('WhatsApp Number:', 'orderyes'); ?></strong>
                <?php echo '' !== $phone ? esc_html($phone) : esc_html__('Not provided', 'orderyes'); ?>
            </p>

            <p>
                <strong><?php esc_html_e('Number Source:', 'orderyes'); ?></strong>
                <?php echo '' !== $source ? esc_html(ucfirst($source)) : esc_html__('Not available', 'orderyes'); ?>
            </p>

            <p>
                <strong><?php esc_html_e('WhatsApp Consent:', 'orderyes'); ?></strong>
                <?php echo 'yes' === $consent ? esc_html__('Yes', 'orderyes') : esc_html__('No', 'orderyes'); ?>
            </p>

            <p>
                <strong><?php esc_html_e('Consent Date:', 'orderyes'); ?></strong>
                <?php
                if ('' !== $consent_at) {
                    echo esc_html(get_date_from_gmt($consent_at, 'Y-m-d H:i:s'));
                } else {
                    esc_html_e('Not available', 'orderyes');
                }
                ?>
            </p>

            <p>
                <strong><?php esc_html_e('Consent Version:', 'orderyes'); ?></strong>
                <?php echo '' !== $consent_version ? esc_html($consent_version) : esc_html__('Not available', 'orderyes'); ?>
            </p>

        </div>
        <?php
    }
}