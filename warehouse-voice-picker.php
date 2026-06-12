<?php
/*
Plugin Name: Warehouse Voice Picker
Description: Voice picking system for WooCommerce warehouses using product aliases, Fuse.js matching, browser speech recognition, and optional OpenAI Whisper transcription.
Version: 1.2.0
Author: Kim
Text Domain: warehouse-voice-picker
*/

if (!defined('ABSPATH')) exit;

define('WVP_VERSION', '1.2.0');
define('WVP_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WVP_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once WVP_PLUGIN_PATH . 'includes/class-settings.php';
require_once WVP_PLUGIN_PATH . 'includes/class-product-meta.php';
require_once WVP_PLUGIN_PATH . 'includes/class-index-builder.php';
require_once WVP_PLUGIN_PATH . 'includes/class-shortcode.php';
require_once WVP_PLUGIN_PATH . 'includes/class-ajax.php';

register_activation_hook(__FILE__, 'wvp_activate_plugin');

function wvp_activate_plugin() {
    if (!get_option('wvp_settings')) {
        add_option('wvp_settings', [
            'speech_engine' => 'browser',
            'openai_api_key' => '',
            'openai_model' => 'whisper-1',
            'browser_fallback' => 1,
            'browser_language' => 'vi',
            //'whisper_prompt' => 'Warehouse product names may include mixed English and Vietnamese. Transcribe short product commands exactly, such as ga chay, tofu, vegan chicken, number 81.'
        'whisper_prompt' => 'Vietnamese and English warehouse product names. Examples: ga chay, gà chay, number 81, vegan chicken, tofu, SKU'
		]);
    }

    if (class_exists('WVP_Index_Builder')) {
        $builder = new WVP_Index_Builder();
        $builder->rebuild();
    }
}

add_action('plugins_loaded', function () {
    new WVP_Settings();
    new WVP_Product_Meta();
    new WVP_Index_Builder();
    new WVP_Ajax();
    new WVP_Shortcode();
});
