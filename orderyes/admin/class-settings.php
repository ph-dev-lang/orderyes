<?php
/**
 * OrderYes settings page.
 *
 * @package OrderYes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles the OrderYes settings page.
 */
class OrderYes_Settings
{

    /**
     * WordPress option name.
     *
     * @var string
     */
    private $option_name = 'orderyes_settings';

    /**
     * Register settings hooks.
     *
     * @return void
     */
    public function register()
    {

        add_action('admin_menu', array($this, 'add_settings_page'));

        add_action('admin_init', array($this, 'register_settings'));

        add_action('admin_post_orderyes_test_connection', array($this, 'handle_test_connection'));

    }

    /**
     * Register the settings and fields.
     *
     * @return void
     */
    public function register_settings()
    {

        register_setting(
            'orderyes_settings_group',
            $this->option_name,
            array(
                'type' => 'array',
                'sanitize_callback' => array($this, 'sanitize_settings'),
                'default' => array(),
            )
        );

        add_settings_section(
            'orderyes_whatsapp_section',
            __('WhatsApp Cloud API Connection', 'orderyes'),
            array($this, 'render_section_description'),
            'orderyes-settings'
        );

        $fields = array(
            'access_token' => __('Access Token', 'orderyes'),
            'phone_number_id' => __('Phone Number ID', 'orderyes'),
            'business_account_id' => __('Business Account ID', 'orderyes'),
            'app_secret' => __('Meta App Secret', 'orderyes'),
            'webhook_verify_token' => __('Webhook Verify Token', 'orderyes'),
            'default_country_code' => __('Default Country Code', 'orderyes'),
            'test_mode' => __('Test Mode', 'orderyes'),
            'test_number' => __('Test Phone Number', 'orderyes'),
        );

        foreach ($fields as $field_id => $label) {

            add_settings_field(
                $field_id,
                $label,
                array($this, 'render_field'),
                'orderyes-settings',
                'orderyes_whatsapp_section',
                array(
                    'label_for' => $field_id,
                    'field_id' => $field_id,
                )
            );
        }
    }

    /**
     * Add the settings page under WooCommerce.
     *
     * @return void
     */
    public function add_settings_page()
    {

        add_submenu_page(
            'woocommerce',
            __('OrderYes Settings', 'orderyes'),
            __('OrderYes', 'orderyes'),
            'manage_woocommerce',
            'orderyes-settings',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Display the section description.
     *
     * @return void
     */
    public function render_section_description()
    {

        echo '<p>';
        esc_html_e(
            'Connect your WhatsApp Business account. API credentials are stored on your server.',
            'orderyes'
        );
        echo '</p>';
    }

    /**
     * Render an individual settings field.
     *
     * @param array $args Field arguments.
     * @return void
     */
    public function render_field($args)
    {

        $settings = get_option($this->option_name, array());
        $field_id = $args['field_id'];

        $value = isset($settings[$field_id])
            ? $settings[$field_id]
            : '';

        $name = $this->option_name . '[' . $field_id . ']';

        if (in_array($field_id, array('access_token', 'app_secret', 'webhook_verify_token', ), true)) {

            $placeholder = 'access_token' === $field_id
                ? __('Leave blank to keep the saved token', 'orderyes')
                : __('Leave blank to keep the saved value', 'orderyes');

            printf(
                '<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="new-password" placeholder="%3$s">',
                esc_attr($field_id),
                esc_attr($name),
                esc_attr($placeholder)
            );

            echo '<p class="description">';

            esc_html_e(
                'The saved value is never displayed in this field. Leave blank to keep the existing value.',
                'orderyes'
            );

            echo '</p>';

            return;
        }

        if ('test_mode' === $field_id) {

            printf(
                '<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s> %4$s</label>',
                esc_attr($field_id),
                esc_attr($name),
                checked(!empty($value), true, false),
                esc_html__('Enable test mode', 'orderyes')
            );

            echo '<p class="description">';
            esc_html_e(
                'Test mode is enabled by default until you configure live messaging.',
                'orderyes'
            );
            echo '</p>';

            return;
        }

        $input_type = 'default_country_code' === $field_id
            ? 'text'
            : 'text';

        $placeholder = 'default_country_code' === $field_id
            ? '+91'
            : '';

        printf(
            '<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text" placeholder="%5$s">',
            esc_attr($input_type),
            esc_attr($field_id),
            esc_attr($name),
            esc_attr($value),
            esc_attr($placeholder)
        );
    }

    /**
     * Sanitize submitted settings.
     *
     * @param array $input Submitted settings.
     * @return array
     */
    public function sanitize_settings($input)
    {

        $input = is_array($input) ? $input : array();

        $old_settings = get_option($this->option_name, array());

        $old_settings = is_array($old_settings)
            ? $old_settings
            : array();

        $settings = array();

        $settings['access_token'] = isset($input['access_token'])
            && '' !== trim($input['access_token'])
            ? sanitize_text_field($input['access_token'])
            : ($old_settings['access_token'] ?? '');

        $settings['app_secret'] = isset($input['app_secret'])
            && is_string($input['app_secret'])
            && '' !== trim($input['app_secret'])
            ? sanitize_text_field($input['app_secret'])
            : ($old_settings['app_secret'] ?? '');

        $settings['webhook_verify_token'] = isset($input['webhook_verify_token'])
            && is_string($input['webhook_verify_token'])
            && '' !== trim($input['webhook_verify_token'])
            ? sanitize_text_field($input['webhook_verify_token'])
            : ($old_settings['webhook_verify_token'] ?? '');

        $settings['phone_number_id'] = sanitize_text_field(
            $input['phone_number_id'] ?? ''
        );

        $settings['business_account_id'] = sanitize_text_field(
            $input['business_account_id'] ?? ''
        );

        $country_code = sanitize_text_field(
            $input['default_country_code'] ?? '+91'
        );

        $settings['default_country_code'] = '' !== $country_code
            ? $country_code
            : '+91';

        $settings['test_mode'] = isset($input['test_mode'])
            ? 1
            : 0;

        $settings['test_number'] = sanitize_text_field(
            $input['test_number'] ?? ''
        );

        return $settings;
    }


    /**
     * Handle the WhatsApp API connection test.
     *
     * @return void
     */
    public function handle_test_connection()
    {

        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'orderyes'));
        }

        check_admin_referer('orderyes_test_connection');

        $api = new OrderYes_WhatsApp_API();

        $result = $api->test_connection();

        set_transient(
            'orderyes_connection_result_' . get_current_user_id(),
            $result,
            60
        );

        wp_safe_redirect(
            admin_url('admin.php?page=orderyes-settings')
        );

        exit;
    }


    /**
     * Render the complete settings page.
     *
     * @return void
     */
    public function render_settings_page()
    {

        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        ?>

        <div class="wrap">

            <h1>
                <?php esc_html_e('OrderYes Settings', 'orderyes'); ?>
            </h1>

            <form method="post" action="options.php">

                <?php
                settings_fields('orderyes_settings_group');

                do_settings_sections('orderyes-settings');

                submit_button(__('Save Settings', 'orderyes'));
                ?>

            </form>

            <?php
            $result_key = 'orderyes_connection_result_' . get_current_user_id();
            $result = get_transient($result_key);

            if (false !== $result && is_array($result)) {

                delete_transient($result_key);

                $notice_class = !empty($result['success'])
                    ? 'notice notice-success'
                    : 'notice notice-error';

                printf(
                    '<div class="%1$s"><p>%2$s</p></div>',
                    esc_attr($notice_class),
                    esc_html($result['message'] ?? '')
                );
            }
            ?>

            <hr>

            <h2><?php esc_html_e('Test WhatsApp Connection', 'orderyes'); ?></h2>

            <p>
                <?php esc_html_e(
                    'Save your API credentials first, then test the connection. This test does not send WhatsApp messages.',
                    'orderyes'
                ); ?>
            </p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                <input type="hidden" name="action" value="orderyes_test_connection">

                <?php wp_nonce_field('orderyes_test_connection'); ?>

                <?php
                submit_button(
                    __('Test WhatsApp Connection', 'orderyes'),
                    'secondary',
                    'submit',
                    false
                );
                ?>

            </form>

        </div>

        <?php
    }
}