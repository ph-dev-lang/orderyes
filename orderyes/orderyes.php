<?php
/**
 * Plugin Name: OrderYes
 * Description: Confirm genuine COD orders through WhatsApp and help reduce RTO.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Text Domain: orderyes
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Prevent duplicate initialization.
 */
if (defined('ORDERYES_VERSION')) {
    return;
}

/**
 * Define OrderYes constants.
 */
define('ORDERYES_VERSION', '0.1.0');
define('ORDERYES_FILE', __FILE__);
define('ORDERYES_PATH', plugin_dir_path(__FILE__));
define('ORDERYES_URL', plugin_dir_url(__FILE__));


/**
 * Load required plugin files.
 */

require_once ORDERYES_PATH . 'includes/class-dependencies.php';
require_once ORDERYES_PATH . 'admin/class-admin-notices.php';
require_once ORDERYES_PATH . 'admin/class-settings.php';
require_once ORDERYES_PATH . 'admin/class-order-details.php';
require_once ORDERYES_PATH . 'includes/class-checkout-fields.php';
require_once ORDERYES_PATH . 'includes/class-privacy.php';
require_once ORDERYES_PATH . 'includes/class-order-yes.php';
require_once ORDERYES_PATH . 'includes/class-whatsapp-api.php';
require_once ORDERYES_PATH . 'includes/class-message-log.php';
require_once ORDERYES_PATH . 'includes/class-whatsapp-webhook.php';


/**
 * Create the message history database table on activation.
 */
register_activation_hook(
    ORDERYES_FILE,
    array('OrderYes_Message_Log', 'create_table')
);
/**
 * Initialize OrderYes.
 *
 * @return void
 */
function orderyes_init()
{

    if (!OrderYes_Dependencies::woocommerce_is_active()) {
        OrderYes_Admin_Notices::register();
        return;
    }

    $order_yes = new OrderYes();
    $order_yes->run();
}

add_action('plugins_loaded', 'orderyes_init', 20);