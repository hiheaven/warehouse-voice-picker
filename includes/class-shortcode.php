<?php
if (!defined('ABSPATH')) exit;

class WVP_Shortcode {
    public function __construct() {
        add_shortcode('warehouse_voice_picker', [$this, 'render']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
    }

    public function register_assets() {
        wp_register_script('wvp-fuse', 'https://cdn.jsdelivr.net/npm/fuse.js@6.6.2', [], '6.6.2', true);

        wp_register_script(
            'wvp-app',
            WVP_PLUGIN_URL . 'assets/js/wvp-app.js',
            ['wvp-fuse'],
            WVP_VERSION,
            true
        );

        wp_register_style(
            'wvp-style',
            WVP_PLUGIN_URL . 'assets/css/wvp-style.css',
            [],
            WVP_VERSION
        );
    }

    public function render() {
        wp_enqueue_script('wvp-fuse');
        wp_enqueue_script('wvp-app');
        wp_enqueue_style('wvp-style');

        $settings = get_option('wvp_settings', []);
        $index_path = WVP_Index_Builder::get_index_path();

        if (!file_exists($index_path)) {
            $builder = new WVP_Index_Builder();
            $builder->rebuild();
        }

        wp_localize_script('wvp-app', 'WVP_DATA', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wvp_frontend'),
            'indexUrl' => WVP_Index_Builder::get_index_url(),
            'speechEngine' => $settings['speech_engine'] ?? 'browser',
            'browserFallback' => !empty($settings['browser_fallback']),
            'browserLanguage' => $settings['browser_language'] ?? 'vi-VN',
        ]);

        ob_start();
        ?>
        <div class="wvp-box">
            <h3>Warehouse Voice Picker</h3>
            <div class="wvp-engine">Speech engine: <strong id="wvp-engine-label"></strong></div>

            <div class="wvp-controls">
                <button id="wvp-listen" type="button">🎤 Listen</button>
                <button id="wvp-stop" type="button" disabled>Stop</button>
            </div>

            <label for="wvp-command"><strong>Command / Transcript</strong></label>
            <textarea id="wvp-command" placeholder="Example: 3 ga chay"></textarea>

            <div class="wvp-controls">
                <button id="wvp-process" type="button">Process</button>
                <button id="wvp-clear" type="button">Clear Pick List</button>
                <button id="wvp-export" type="button">Export CSV</button>
            </div>

            <div id="wvp-status"></div>

            <h4>Result</h4>
            <div id="wvp-result"></div>

            <h4>Pick List</h4>
            <table class="wvp-table">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Product</th>
                        <th>Qty</th>
                        <th>Confidence</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="wvp-pick-list"></tbody>
            </table>
        </div>
        <?php
        return ob_get_clean();
    }
}
