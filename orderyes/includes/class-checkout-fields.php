<?php
/**
 * WhatsApp checkout fields for OrderYes.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles WhatsApp details and consent at checkout.
 */
class OrderYes_Checkout_Fields
{

    /**
     * Current consent wording version.
     *
     * Increase whenever the consent wording changes.
     *
     * @var string
     */
    private $consent_version = '1';

    /**
     * Register checkout hooks.
     *
     * @return void
     */
    public function register()
    {

        add_action(
            'wp_enqueue_scripts',
            array($this, 'enqueue_checkout_script')
        );

        add_action(
            'woocommerce_after_checkout_billing_form',
            array($this, 'render_fields')
        );

        add_action(
            'woocommerce_checkout_process',
            array($this, 'validate_fields')
        );

        add_action(
            'woocommerce_checkout_create_order',
            array($this, 'save_order_data'),
            10,
            2
        );
    }

    /**
     * Return the exact consent wording displayed at checkout.
     *
     * @return string
     */
    private function get_consent_text()
    {

        return __(
            'I agree to receive WhatsApp messages from this store about my order and delivery updates.',
            'orderyes'
        );
    }

    /**
     * Load checkout JavaScript and CSS.
     *
     * @return void
     */
    public function enqueue_checkout_script()
    {

        if (!function_exists('is_checkout') || !is_checkout()) {
            return;
        }

        if (is_order_received_page()) {
            return;
        }

        $script_path = ORDERYES_PATH . 'assets/js/checkout.js';
        $style_path = ORDERYES_PATH . 'assets/css/checkout.css';

        if (file_exists($script_path)) {

            wp_enqueue_script(
                'orderyes-checkout',
                ORDERYES_URL . 'assets/js/checkout.js',
                array('jquery'),
                (string) filemtime($script_path),
                true
            );
        }

        if (file_exists($style_path)) {

            wp_enqueue_style(
                'orderyes-checkout',
                ORDERYES_URL . 'assets/css/checkout.css',
                array(),
                (string) filemtime($style_path)
            );
        }
    }

    /**
     * Display WhatsApp fields at checkout.
     *
     * @param WC_Checkout $checkout WooCommerce checkout object.
     * @return void
     */
    public function render_fields($checkout)
    {

        $same_as_billing = $checkout->get_value(
            'orderyes_whatsapp_same_as_billing'
        );

        if ('' === $same_as_billing) {
            $same_as_billing = '1';
        }

        $alternative_phone = $checkout->get_value(
            'orderyes_whatsapp_phone'
        );

        $consent = $checkout->get_value(
            'orderyes_whatsapp_consent'
        );
        ?>

        <div id="orderyes-whatsapp-fields" class="orderyes-checkout-section">

            <h3>
                <?php esc_html_e('WhatsApp Details', 'orderyes'); ?>
            </h3>

            <p class="orderyes-checkout-description">
                <?php
                esc_html_e(
                    'Choose the number you use on WhatsApp. This helps us send you order and delivery updates if you give permission below.',
                    'orderyes'
                );
                ?>
            </p>

            <?php

            woocommerce_form_field(
                'orderyes_whatsapp_same_as_billing',
                array(
                    'type' => 'checkbox',
                    'class' => array('form-row-wide'),
                    'label' => __(
                        'My billing phone number is also my WhatsApp number.',
                        'orderyes'
                    ),
                    'required' => false,
                ),
                $same_as_billing
            );

            woocommerce_form_field(
                'orderyes_whatsapp_phone',
                array(
                    'type' => 'tel',
                    'class' => array('form-row-wide'),
                    'label' => __(
                        'Alternative WhatsApp Number',
                        'orderyes'
                    ),
                    'placeholder' => __(
                        'e.g. +91 98765 43210',
                        'orderyes'
                    ),
                    'description' => __(
                        'Enter this only if your WhatsApp number is different from your billing phone number.',
                        'orderyes'
                    ),
                    'required' => false,
                ),
                $alternative_phone
            );

            woocommerce_form_field(
                'orderyes_whatsapp_consent',
                array(
                    'type' => 'checkbox',
                    'class' => array('form-row-wide'),
                    'label' => $this->get_consent_text(),
                    'required' => false,
                ),
                $consent
            );

            ?>

            <p class="orderyes-checkout-privacy">
                <?php
                esc_html_e(
                    'This permission is optional. You can place your order without agreeing to WhatsApp messages.',
                    'orderyes'
                );
                ?>
            </p>

        </div>

        <?php
    }

    /**
     * Safely retrieve a submitted checkout value.
     *
     * @param string $key Checkout field key.
     * @return string
     */
    private function get_posted_value($key)
    {

        if (
            !isset($_POST[$key]) ||
            !is_scalar($_POST[$key])
        ) {
            return '';
        }

        return wc_clean(wp_unslash($_POST[$key]));
    }

    /**
     * Check whether a checkbox was selected.
     *
     * @param string $key Checkout field key.
     * @return bool
     */
    private function is_checkbox_checked($key)
    {

        return '1' === $this->get_posted_value($key);
    }

    /**
     * Normalize a phone number.
     *
     * @param string $phone Phone number.
     * @return string
     */
    private function normalize_phone($phone)
    {

        $phone = preg_replace(
            '/[\s().-]/',
            '',
            $phone
        );

        return is_string($phone) ? $phone : '';
    }

    /**
     * Check basic international phone number format.
     *
     * @param string $phone Phone number.
     * @return bool
     */
    private function is_valid_phone($phone)
    {

        return (bool) preg_match(
            '/^\+?[1-9][0-9]{6,14}$/',
            $phone
        );
    }

    /**
     * Get the selected WhatsApp phone number.
     *
     * @param bool     $same_as_billing Whether billing phone is selected.
     * @param WC_Order $order           Optional WooCommerce order.
     * @return string
     */
    private function get_whatsapp_phone($same_as_billing, $order = null)
    {

        if ($same_as_billing && $order instanceof WC_Order) {

            $phone = $order->get_billing_phone();

        } elseif ($same_as_billing) {

            $phone = $this->get_posted_value('billing_phone');

        } else {

            $phone = $this->get_posted_value(
                'orderyes_whatsapp_phone'
            );
        }

        return $this->normalize_phone($phone);
    }

    /**
     * Validate WhatsApp checkout information.
     *
     * @return void
     */
    public function validate_fields()
    {

        $consent = $this->is_checkbox_checked(
            'orderyes_whatsapp_consent'
        );

        // WhatsApp participation is optional.
        if (!$consent) {
            return;
        }

        $same_as_billing = $this->is_checkbox_checked(
            'orderyes_whatsapp_same_as_billing'
        );

        $phone = $this->get_whatsapp_phone(
            $same_as_billing
        );

        if ('' === $phone) {

            wc_add_notice(
                __(
                    'Please enter your WhatsApp number before agreeing to WhatsApp messages.',
                    'orderyes'
                ),
                'error'
            );

            return;
        }

        if (!$this->is_valid_phone($phone)) {

            wc_add_notice(
                __(
                    'Please enter a valid phone number with its country code.',
                    'orderyes'
                ),
                'error'
            );
        }
    }

    /**
     * Clear WhatsApp consent data from an order.
     *
     * @param WC_Order $order WooCommerce order.
     * @return void
     */
    private function clear_consent_data($order)
    {

        $order->update_meta_data(
            '_orderyes_whatsapp_phone',
            ''
        );

        $order->update_meta_data(
            '_orderyes_whatsapp_phone_source',
            'none'
        );

        $order->update_meta_data(
            '_orderyes_whatsapp_consent',
            'no'
        );

        $order->delete_meta_data(
            '_orderyes_whatsapp_consent_at'
        );

        $order->delete_meta_data(
            '_orderyes_whatsapp_consent_version'
        );

        $order->delete_meta_data(
            '_orderyes_whatsapp_consent_text'
        );
    }

    /**
     * Save WhatsApp information to the WooCommerce order.
     *
     * @param WC_Order $order WooCommerce order.
     * @param array    $data  Checkout data.
     * @return void
     */
    public function save_order_data($order, $data)
    {

        if (!$order instanceof WC_Order) {
            return;
        }

        $consent = $this->is_checkbox_checked(
            'orderyes_whatsapp_consent'
        );

        // Do not retain messaging details without consent.
        if (!$consent) {

            $this->clear_consent_data($order);

            return;
        }

        $same_as_billing = $this->is_checkbox_checked(
            'orderyes_whatsapp_same_as_billing'
        );

        $phone = $this->get_whatsapp_phone(
            $same_as_billing,
            $order
        );

        /*
         * Defensive validation:
         * Never save approved consent with an invalid number.
         */
        if (
            '' === $phone ||
            !$this->is_valid_phone($phone)
        ) {

            $this->clear_consent_data($order);

            return;
        }

        $order->update_meta_data(
            '_orderyes_whatsapp_phone',
            $phone
        );

        $order->update_meta_data(
            '_orderyes_whatsapp_phone_source',
            $same_as_billing ? 'billing' : 'alternative'
        );

        $order->update_meta_data(
            '_orderyes_whatsapp_consent',
            'yes'
        );

        $order->update_meta_data(
            '_orderyes_whatsapp_consent_at',
            gmdate('Y-m-d H:i:s')
        );

        $order->update_meta_data(
            '_orderyes_whatsapp_consent_version',
            $this->consent_version
        );

        $order->update_meta_data(
            '_orderyes_whatsapp_consent_text',
            $this->get_consent_text()
        );
    }
}