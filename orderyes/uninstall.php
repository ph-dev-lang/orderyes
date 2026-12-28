<?php
/**
 * OrderYes uninstall handler.
 *
 * Removes OrderYes plugin settings when the plugin is deleted.
 * Preserves WooCommerce orders and their OrderYes metadata.
 *
 * @package OrderYes
 */

// Prevent direct access.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Remove OrderYes plugin settings.
 *
 * This also removes the stored WhatsApp API credentials.
 */
delete_option('orderyes_settings');

// Do not delete WooCommerce orders.
// Do not delete OrderYes WhatsApp order metadata.
// Do not delete customer billing information.