<?php
use Stripe\Stripe;
use Stripe\Checkout\Session;

class PSP_Gateway {
    private $stripe_secret;
    private $stripe_webhook_secret;

    public function __construct() {
        $this->stripe_secret = get_option('psp_stripe_secret_key');
        $this->stripe_webhook_secret = get_option('psp_stripe_webhook_secret');

        add_action('rest_api_init', [$this, 'register_routes']);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'settings_init']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
    }

    public function enqueue_scripts() {
        wp_enqueue_script('psp-script', plugin_dir_url(__DIR__) . 'js/psp.js', ['jquery'], null, true);
        wp_localize_script('psp-script', 'pspData', [
            'nonce' => wp_create_nonce('wp_rest'),
            'restUrl' => esc_url_raw(rest_url('psp/v1/create-session'))
        ]);
    }

    public function register_routes() {
        register_rest_route('psp/v1', '/create-session', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_create_session'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function rest_create_session(WP_REST_Request $request) {
        $nonce = $request->get_header('X-WP-Nonce');
        if (!wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('invalid_nonce', 'Invalid or missing security token', ['status'=>403]);
        }

        $params = json_decode($request->get_body(), true);
        $amount = intval($params['amount']) * 100; // cents
        $desc = sanitize_text_field($params['description']);

        if (!$this->stripe_secret) {
            return new WP_Error('no_key', 'Stripe secret key not set', ['status'=>500]);
        }

        Stripe::setApiKey($this->stripe_secret);

        try {
            $session = Session::create([
                'payment_method_types' => ['card'],
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => ['name' => $desc],
                        'unit_amount' => $amount,
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => home_url('/payment-success?session_id={CHECKOUT_SESSION_ID}'),
                'cancel_url' => home_url('/payment-cancel'),
            ]);
            return ['url' => $session->url];
        } catch (Exception $e) {
            return new WP_Error('stripe_error', $e->getMessage(), ['status' => 400]);
        }
    }

    public function admin_menu() {
        add_options_page('PSP Gateway Settings', 'PSP Gateway', 'manage_options', 'psp_gateway', [$this, 'settings_page']);
    }

    public function settings_init() {
        register_setting('psp_settings', 'psp_stripe_secret_key');
        register_setting('psp_settings', 'psp_stripe_webhook_secret');
    }

    public function settings_page() {
        ?>
        <div class="wrap">
            <h1>PSP Gateway Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('psp_settings');
                do_settings_sections('psp_settings');
                ?>
                <table class="form-table">
                    <tr>
                        <th>Stripe Secret Key</th>
                        <td><input type="text" name="psp_stripe_secret_key" value="<?php echo esc_attr(get_option('psp_stripe_secret_key')); ?>" size="50" /></td>
                    </tr>
                    <tr>
                        <th>Stripe Webhook Signing Secret</th>
                        <td><input type="text" name="psp_stripe_webhook_secret" value="<?php echo esc_attr(get_option('psp_stripe_webhook_secret')); ?>" size="50" /></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}
