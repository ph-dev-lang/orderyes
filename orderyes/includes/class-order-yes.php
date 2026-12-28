<?php
/**
 * Main OrderYes plugin class.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main plugin class.
 */
class OrderYes
{

    /**
     * Start the plugin.
     *
     * @return void
     */
    public function run()
    {
        $this->load_hooks();
    }

    /**
     * Register plugin hooks.
     *
     * @return void
     */
    private function load_hooks()
    {


        // Check and upgrade the WhatsApp message database tables.
        if (class_exists('OrderYes_Message_Log')) {
            OrderYes_Message_Log::maybe_upgrade();
        }


        if (is_admin()) {
            $settings = new OrderYes_Settings();
            $settings->register();

            $order_details = new OrderYes_Order_Details();
            $order_details->register();
        }

        if (class_exists('WooCommerce')) {
            $checkout_fields = new OrderYes_Checkout_Fields();
            $checkout_fields->register();
        }

        // Register WhatsApp webhook routes.
        $webhook = new OrderYes_WhatsApp_Webhook();
        $webhook->register();

        $privacy = new OrderYes_Privacy();
        $privacy->register();
    }
}