<?php
use Stripe\Stripe;
use Stripe\Checkout\Session;

// Payment button shortcode
add_shortcode('psp_pay', function($atts) {
    $atts = shortcode_atts([
        'amount' => '10',
        'description' => 'Payment',
    ], $atts);

    ob_start(); ?>
    <button id="psp-pay-btn" data-amount="<?php echo esc_attr($atts['amount']); ?>" data-description="<?php echo esc_attr($atts['description']); ?>">
        Pay $<?php echo esc_html($atts['amount']); ?>
    </button>
    <?php
    return ob_get_clean();
});

// Payment success shortcode
add_shortcode('psp_payment_success', function() {
    if (!isset($_GET['session_id'])) {
        return 'No payment session found.';
    }

    $session_id = sanitize_text_field($_GET['session_id']);
    Stripe::setApiKey(get_option('psp_stripe_secret_key'));

    try {
        $session = Session::retrieve($session_id);
        if ($session->payment_status == 'paid') {
            return '<h2>Payment Successful!</h2><p>Thank you for your payment of $' . ($session->amount_total / 100) . '.</p>';
        } else {
            return '<h2>Payment not completed.</h2>';
        }
    } catch (Exception $e) {
        return 'Error retrieving payment info: ' . $e->getMessage();
    }
});
