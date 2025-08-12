<?php
use Stripe\Stripe;
use Stripe\Checkout\Session;
use Stripe\PaymentLink;

class PSP_Gateway {
    private $stripe_secret;
    private $stripe_webhook_secret;
    private $crypto_provider;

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
            'restUrl' => esc_url_raw(rest_url('psp/v1/create-session')),
            'restUrlCreateLink' => esc_url_raw(rest_url('psp/v1/create-payment-link'))
        ]);
    }

    public function register_routes() {
        register_rest_route('psp/v1', '/create-session', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_create_session'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('psp/v1', '/create-payment-link', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_create_payment_link'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route('psp/v1', '/stripe-webhook', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_stripe_webhook'],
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

    public function rest_create_payment_link(WP_REST_Request $request) {
        $nonce = $request->get_header('X-WP-Nonce');
        if (!wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('invalid_nonce', 'Invalid or missing security token', ['status'=>403]);
        }

        $params = json_decode($request->get_body(), true);
        $amount = intval($params['amount']) * 100; // cents
        $desc = sanitize_text_field($params['description']);

        if ($amount <= 0) {
            return new WP_Error('invalid_amount', 'Amount must be greater than 0', ['status'=>400]);
        }

        if (!$this->stripe_secret) {
            return new WP_Error('no_key', 'Stripe secret key not set', ['status'=>500]);
        }

        Stripe::setApiKey($this->stripe_secret);

        try {
            $paymentLink = PaymentLink::create([
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => ['name' => $desc],
                        'unit_amount' => $amount,
                    ],
                    'quantity' => 1,
                ]],
                'after_completion' => [
                    'type' => 'redirect',
                    'redirect' => [
                        'url' => home_url('/payment-success'),
                    ],
                ],
            ]);

            return [
                'url' => $paymentLink->url,
                'id' => $paymentLink->id,
            ];
        } catch (Exception $e) {
            return new WP_Error('stripe_error', $e->getMessage(), ['status' => 400]);
        }
    }

    public function rest_stripe_webhook(WP_REST_Request $request) {
        $payload = $request->get_body();
        $sigHeader = $request->get_header('stripe-signature');
        $webhookSecret = $this->stripe_webhook_secret;

        if (!$webhookSecret) {
            return new WP_Error('no_webhook_secret', 'Webhook secret not configured', ['status' => 500]);
        }

        try {
            $event = \Stripe\Webhook::constructEvent($payload, $sigHeader, $webhookSecret);
        } catch (\UnexpectedValueException $e) {
            return new WP_Error('invalid_payload', 'Invalid payload', ['status' => 400]);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            return new WP_Error('invalid_signature', 'Invalid signature', ['status' => 400]);
        }

        if ($event->type === 'checkout.session.completed') {
            $session = $event->data->object;
            $amountTotal = intval($session->amount_total);
            $currency = $session->currency;
            $sessionId = isset($session->id) ? (string) $session->id : '';

            // Derive target asset and withdraw address from settings
            $asset = get_option('psp_crypto_asset');
            $withdrawAddress = get_option('psp_crypto_withdraw_address');

            if ($asset && $withdrawAddress) {
                try {
                    $client = PSP_Crypto::from_settings();
                    if ($client) {
                        // Convert USD amount to crypto and withdraw; capture refid
                        $fiatAmount = $amountTotal / 100;
                        $result = $client->market_buy_and_withdraw('USD', $asset, $fiatAmount, $withdrawAddress);

                        $record = [
                            'fiat' => 'USD',
                            'fiat_amount' => $fiatAmount,
                            'asset' => $asset,
                            'withdraw_key' => $withdrawAddress,
                            'withdraw_refid' => $result['withdraw_refid'] ?? null,
                            'txid' => null,
                            'status' => 'initiated',
                            'kraken' => $result,
                            'updated_at' => time(),
                        ];

                        // Try to fetch withdraw status to obtain txid if already available
                        try {
                            $statuses = $client->fetch_withdraw_status($asset);
                            if (is_array($statuses)) {
                                foreach ($statuses as $st) {
                                    $refid = $st['refid'] ?? null;
                                    if ($refid && $refid === ($record['withdraw_refid'] ?? '')) {
                                        $record['status'] = $st['status'] ?? $record['status'];
                                        $record['txid'] = $st['txid'] ?? null;
                                        $record['updated_at'] = time();
                                        break;
                                    }
                                }
                            }
                        } catch (Exception $e) {
                            error_log('[PSP] Kraken status fetch error: ' . $e->getMessage());
                        }

                        if (!empty($sessionId)) {
                            set_transient('psp_tx_' . $sessionId, $record, 7 * DAY_IN_SECONDS);
                        }
                    }
                } catch (Exception $e) {
                    // Log error but don't fail webhook
                    error_log('[PSP] Crypto conversion error: ' . $e->getMessage());
                    if (!empty($sessionId)) {
                        set_transient('psp_tx_' . $sessionId, [
                            'status' => 'error',
                            'error' => $e->getMessage(),
                            'updated_at' => time(),
                        ], 2 * DAY_IN_SECONDS);
                    }
                }
            }
        }

        return ['received' => true];
    }

    public function admin_menu() {
        add_options_page('PSP Gateway Settings', 'PSP Gateway', 'manage_options', 'psp_gateway', [$this, 'settings_page']);
    }

    public function settings_init() {
        register_setting('psp_settings', 'psp_stripe_secret_key');
        register_setting('psp_settings', 'psp_stripe_webhook_secret');
        register_setting('psp_settings', 'psp_crypto_provider');
        register_setting('psp_settings', 'psp_crypto_api_key');
        register_setting('psp_settings', 'psp_crypto_api_secret');
        register_setting('psp_settings', 'psp_crypto_asset');
        register_setting('psp_settings', 'psp_crypto_withdraw_address');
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
                    <tr>
                        <th>Crypto Provider</th>
                        <td>
                            <select name="psp_crypto_provider">
                                <?php $prov = esc_attr(get_option('psp_crypto_provider')); ?>
                                <option value="">None</option>
                                <option value="kraken" <?php selected($prov, 'kraken'); ?>>Kraken</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>Crypto API Key</th>
                        <td><input type="text" name="psp_crypto_api_key" value="<?php echo esc_attr(get_option('psp_crypto_api_key')); ?>" size="50" /></td>
                    </tr>
                    <tr>
                        <th>Crypto API Secret</th>
                        <td><input type="password" name="psp_crypto_api_secret" value="<?php echo esc_attr(get_option('psp_crypto_api_secret')); ?>" size="50" /></td>
                    </tr>
                    <tr>
                        <th>Target Asset</th>
                        <td><input type="text" placeholder="BTC or ETH" name="psp_crypto_asset" value="<?php echo esc_attr(get_option('psp_crypto_asset')); ?>" size="20" /></td>
                    </tr>
                    <tr>
                        <th>Withdraw Address / Key</th>
                        <td><input type="text" name="psp_crypto_withdraw_address" value="<?php echo esc_attr(get_option('psp_crypto_withdraw_address')); ?>" size="80" /></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}
