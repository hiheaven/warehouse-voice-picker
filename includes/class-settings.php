<?php
if (!defined('ABSPATH')) exit;

class WVP_Settings {
    public function __construct() {
        add_action('admin_menu', [$this,'admin_menu']);
        add_action('admin_init', [$this,'register_settings']);
        add_action('admin_post_wvp_rebuild_index', [$this, 'handle_rebuild_index']);
    }

    public function admin_menu() {
        add_menu_page(
            'Warehouse Voice Picker',
            'Voice Picker',
            'manage_options',
            'wvp-settings',
            [$this,'settings_page'],
            'dashicons-microphone',
            58
        );
    }

    public function register_settings() {
        register_setting('wvp_settings_group','wvp_settings', [$this, 'sanitize_settings']);
    }

    public function sanitize_settings($input) {
        return [
            'speech_engine' => in_array(($input['speech_engine'] ?? 'browser'), ['browser','whisper'], true) ? $input['speech_engine'] : 'browser',
            'openai_api_key' => sanitize_text_field($input['openai_api_key'] ?? ''),
            'openai_model' => sanitize_text_field($input['openai_model'] ?? 'whisper-1'),
            'browser_fallback' => !empty($input['browser_fallback']) ? 1 : 0,
            'browser_language' => sanitize_text_field($input['browser_language'] ?? 'vi-VN'),
            'whisper_prompt' => sanitize_textarea_field($input['whisper_prompt'] ?? ''),
        ];
    }

    public function handle_rebuild_index() {
        if (!current_user_can('manage_options')) {
            wp_die('Permission denied');
        }

        check_admin_referer('wvp_rebuild_index');

        $builder = new WVP_Index_Builder();
        $builder->rebuild();

        wp_safe_redirect(admin_url('admin.php?page=wvp-settings&wvp_rebuilt=1'));
        exit;
    }

    public function settings_page() {
        $settings = get_option('wvp_settings', []);
        $index_exists = file_exists(WVP_Index_Builder::get_index_path());
        ?>
        <div class="wrap">
            <h1>Warehouse Voice Picker</h1>

            <?php if (!empty($_GET['wvp_rebuilt'])): ?>
                <div class="notice notice-success"><p>Product index rebuilt.</p></div>
            <?php endif; ?>

            <form method="post" action="options.php">
                <?php settings_fields('wvp_settings_group'); ?>
                <table class="form-table">
                    <tr>
                        <th>Speech Engine</th>
                        <td>
                            <label><input type="radio" name="wvp_settings[speech_engine]" value="browser" <?php checked(($settings['speech_engine'] ?? 'browser'),'browser'); ?>> Browser Speech Recognition</label><br><br>
                            <label><input type="radio" name="wvp_settings[speech_engine]" value="whisper" <?php checked(($settings['speech_engine'] ?? ''),'whisper'); ?>> OpenAI Whisper</label>
                            <p class="description">If Whisper is selected and fallback is enabled, the front-end will try browser speech when Whisper fails.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>OpenAI API Key</th>
                        <td>
                            <input type="password" class="regular-text" name="wvp_settings[openai_api_key]" value="<?php echo esc_attr($settings['openai_api_key'] ?? ''); ?>">
                            <p class="description">Stored in WordPress options. It is never exposed to the browser.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>OpenAI Transcription Model</th>
                        <td>
                            <input type="text" class="regular-text" name="wvp_settings[openai_model]" value="<?php echo esc_attr($settings['openai_model'] ?? 'whisper-1'); ?>">
                            <p class="description">Default: whisper-1</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Browser Language</th>
                        <td>
                            <input type="text" class="regular-text" name="wvp_settings[browser_language]" value="<?php echo esc_attr($settings['browser_language'] ?? 'vi-VN'); ?>">
                            <p class="description">Use vi-VN for Vietnamese workers, en-US for English. Browser speech can only use one main language at a time.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Whisper Prompt</th>
                        <td>
                            <textarea class="large-text" rows="3" name="wvp_settings[whisper_prompt]"><?php echo esc_textarea($settings['whisper_prompt'] ?? 'Warehouse product names may include mixed English and Vietnamese. Transcribe short product commands exactly, such as ga chay, tofu, vegan chicken, number 81.'); ?></textarea>
                            <p class="description">Helps Whisper understand your warehouse vocabulary.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Browser Fallback</th>
                        <td><label><input type="checkbox" name="wvp_settings[browser_fallback]" value="1" <?php checked(!empty($settings['browser_fallback'])); ?>> Use browser speech recognition if Whisper fails</label></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>

            <hr>

            <h2>Product Index</h2>
            <p>
                Status:
                <?php if ($index_exists): ?>
                    <strong>Generated</strong> —
                    <a href="<?php echo esc_url(WVP_Index_Builder::get_index_url()); ?>" target="_blank">View index.json</a>
                <?php else: ?>
                    <strong>Not generated</strong>
                <?php endif; ?>
            </p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php?action=wvp_rebuild_index')); ?>">
                <?php wp_nonce_field('wvp_rebuild_index'); ?>
                <?php submit_button('Rebuild Index', 'primary', 'submit', false); ?>
            </form>

            <hr>

            <h2>Shortcode</h2>
            <p>Put this shortcode on a page:</p>
            <code>[warehouse_voice_picker]</code>
        </div>
        <?php
    }
}
