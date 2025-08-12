<?php
/*
Plugin Name: PSP Gateway
Description: Stripe Checkout with nonce & REST API integration
Version: 1.2
Author: Your Name
*/

if (!defined('ABSPATH')) {
    exit;
}

require_once plugin_dir_path(__FILE__) . 'vendor/autoload.php';

// Include Composer autoload
require_once plugin_dir_path(__FILE__) . 'vendor/autoload.php';

// Include plugin classes and functions
require_once plugin_dir_path(__FILE__) . 'includes/class-psp-gateway.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-psp-crypto.php';
require_once plugin_dir_path(__FILE__) . 'includes/shortcodes.php';

// Initialize plugin
add_action('plugins_loaded', function() {
    new PSP_Gateway();
});
