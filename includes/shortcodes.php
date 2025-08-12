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
    <div style="display:flex; gap:8px;">
        <button id="psp-pay-btn" data-amount="<?php echo esc_attr($atts['amount']); ?>" data-description="<?php echo esc_attr($atts['description']); ?>">
            Pay (Checkout) $<?php echo esc_html($atts['amount']); ?>
        </button>
        <button id="psp-link-btn" data-amount="<?php echo esc_attr($atts['amount']); ?>" data-description="<?php echo esc_attr($atts['description']); ?>">
            Get Payment Link $<?php echo esc_html($atts['amount']); ?>
        </button>
    </div>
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
            $html = '<h2>Payment Successful!</h2><p>Thank you for your payment of $' . ($session->amount_total / 100) . '.</p>';

            // Show crypto transfer info if available
            $record = get_transient('psp_tx_' . $session_id);

            // Attempt a live refresh if we have refid but no txid yet
            if (is_array($record) && empty($record['txid']) && !empty($record['asset']) && !empty($record['withdraw_refid'])) {
                try {
                    $client = PSP_Crypto::from_settings();
                    if ($client) {
                        $statuses = $client->fetch_withdraw_status($record['asset']);
                        if (is_array($statuses)) {
                            foreach ($statuses as $st) {
                                $refid = $st['refid'] ?? null;
                                if ($refid && $refid === ($record['withdraw_refid'] ?? '')) {
                                    $record['status'] = $st['status'] ?? ($record['status'] ?? '');
                                    $record['txid'] = $st['txid'] ?? null;
                                    $record['updated_at'] = time();
                                    set_transient('psp_tx_' . $session_id, $record, 7 * DAY_IN_SECONDS);
                                    break;
                                }
                            }
                        }
                    }
                } catch (Exception $e) {
                    // ignore in UI
                }
            }

            if (is_array($record)) {
                $html .= '<div style="margin-top:12px;padding:12px;border:1px solid #ddd;">';
                $html .= '<h3 style="margin:0 0 8px;">Crypto Transfer</h3>';
                $html .= '<p style="margin:4px 0;">Asset: <strong>' . esc_html($record['asset']) . '</strong></p>';
                if (!empty($record['withdraw_refid'])) {
                    $html .= '<p style="margin:4px 0;">Withdraw Ref: <code>' . esc_html($record['withdraw_refid']) . '</code></p>';
                }
                if (!empty($record['error'])) {
                    $html .= '<p style="margin:4px 0;color:#b00;">Error: ' . esc_html($record['error']) . '</p>';
                }
                if (!empty($record['txid'])) {
                    $txid = esc_html($record['txid']);
                    $html .= '<p style="margin:4px 0;">Blockchain TXID: <code>' . $txid . '</code></p>';
                } else {
                    $html .= '<p style="margin:4px 0;">Blockchain TXID: Pending</p>';
                }
                if (!empty($record['status'])) {
                    $html .= '<p style="margin:4px 0;">Status: ' . esc_html($record['status']) . '</p>';
                }
                $html .= '</div>';
            } else {
                $html .= '<p>Crypto transfer is being processed. Please refresh this page shortly to see the TXID.</p>';
            }

            return $html;
        } else {
            return '<h2>Payment not completed.</h2>';
        }
    } catch (Exception $e) {
        return 'Error retrieving payment info: ' . $e->getMessage();
    }
});
