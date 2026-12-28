<?php
/**
 * Admin notices for missing dependencies.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Displays an actionable WooCommerce dependency notice.
 */
class OrderYes_Admin_Notices
{

    /**
     * Register notice hooks.
     *
     * @return void
     */
    public static function register()
    {

        add_action(
            'admin_notices',
            array(__CLASS__, 'woocommerce_required_notice')
        );
    }

    /**
     * Show a notice when WooCommerce is missing or inactive.
     *
     * @return void
     */
    public static function woocommerce_required_notice()
    {

        $can_activate = current_user_can('activate_plugins');
        $can_install = current_user_can('install_plugins');

        // Only show actionable notices to users with relevant permissions.
        if (!$can_activate && !$can_install) {
            return;
        }

        $is_installed = OrderYes_Dependencies::woocommerce_is_installed();

        if ($is_installed && $can_activate) {

            $activate_url = wp_nonce_url(
                self_admin_url(
                    'plugins.php?action=activate&plugin=' .
                    rawurlencode('woocommerce/woocommerce.php')
                ),
                'activate-plugin_woocommerce/woocommerce.php'
            );

            $message = sprintf(
                /* translators: %s: WooCommerce activation URL. */
                __('OrderYes requires WooCommerce to be active. <a href="%s">Activate WooCommerce</a> to use OrderYes.', 'orderyes'),
                esc_url($activate_url)
            );

        } elseif (!$is_installed && $can_install) {

            $install_url = self_admin_url(
                'plugin-install.php?tab=search&type=term&s=woocommerce'
            );

            $message = sprintf(
                /* translators: %s: WooCommerce installation URL. */
                __('OrderYes requires WooCommerce. <a href="%s">Install WooCommerce</a> and activate it to use OrderYes.', 'orderyes'),
                esc_url($install_url)
            );

        } else {

            $message = __(
                'OrderYes requires WooCommerce to be installed and activated. Please contact your site administrator.',
                'orderyes'
            );
        }

        printf(
            '<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
            esc_html__('OrderYes:', 'orderyes'),
            wp_kses(
                $message,
                array(
                    'a' => array(
                        'href' => array(),
                    ),
                )
            )
        );
    }
}