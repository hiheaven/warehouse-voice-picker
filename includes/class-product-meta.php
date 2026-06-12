<?php
if (!defined('ABSPATH')) exit;

class WVP_Product_Meta {
    public function __construct() {
        add_action('woocommerce_product_options_general_product_data', [$this,'render_alias_field']);
        add_action('woocommerce_variation_options_inventory', [$this, 'render_variation_alias_field'], 10, 3);
        add_action('woocommerce_process_product_meta', [$this,'save_alias_field']);
        add_action('woocommerce_save_product_variation', [$this, 'save_variation_alias_field'], 10, 2);
    }

    public function render_alias_field() {
        global $post;
        woocommerce_wp_textarea_input([
            'id' => '_wvp_aliases',
            'label' => 'Voice Aliases',
            'description' => 'One alias per line. Example: ga chay, gà chay, number 81.',
            'desc_tip' => true,
            'value' => get_post_meta($post->ID, '_wvp_aliases', true)
        ]);
    }

    public function render_variation_alias_field($loop, $variation_data, $variation) {
        woocommerce_wp_textarea_input([
            'id' => "_wvp_aliases_{$loop}",
            'name' => "_wvp_aliases[{$variation->ID}]",
            'label' => 'Voice Aliases',
            'description' => 'One alias per line.',
            'value' => get_post_meta($variation->ID, '_wvp_aliases', true),
            'wrapper_class' => 'form-row form-row-full'
        ]);
    }

    public function save_alias_field($post_id) {
        if (isset($_POST['_wvp_aliases'])) {
            update_post_meta($post_id, '_wvp_aliases', sanitize_textarea_field(wp_unslash($_POST['_wvp_aliases'])));
        }
    }

    public function save_variation_alias_field($variation_id, $i) {
        if (isset($_POST['_wvp_aliases'][$variation_id])) {
            update_post_meta($variation_id, '_wvp_aliases', sanitize_textarea_field(wp_unslash($_POST['_wvp_aliases'][$variation_id])));
        }
    }
}
