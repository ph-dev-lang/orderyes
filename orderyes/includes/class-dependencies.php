<?php
/**
 * Checks required plugin dependencies.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dependency checks for OrderYes.
 */
class OrderYes_Dependencies
{

    /**
     * Check whether WooCommerce is active.
     *
     * @return bool
     */
    public static function woocommerce_is_active()
    {
        return class_exists('WooCommerce');
    }

    /**
     * Check whether WooCommerce is installed.
     *
     * @return bool
     */
    public static function woocommerce_is_installed()
    {

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();

        return isset($plugins['woocommerce/woocommerce.php']);
    }
}