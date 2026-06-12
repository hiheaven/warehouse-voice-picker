<?php
if (!defined('ABSPATH')) exit;

class WVP_Ajax {
    public function __construct() {
        add_action('wp_ajax_wvp_transcribe', [$this, 'transcribe']);
        add_action('wp_ajax_nopriv_wvp_transcribe', [$this, 'transcribe']);
    }

    public function transcribe() {
        check_ajax_referer('wvp_frontend', 'nonce');

        $settings = get_option('wvp_settings', []);
        $api_key = trim($settings['openai_api_key'] ?? '');
        $model = trim($settings['openai_model'] ?? 'whisper-1');
        $prompt = trim($settings['whisper_prompt'] ?? '');

        if (!$api_key) {
            wp_send_json_error(['message' => 'OpenAI API key is missing.']);
        }

        if (empty($_FILES['audio']) || !is_uploaded_file($_FILES['audio']['tmp_name'])) {
            wp_send_json_error(['message' => 'No audio file received.']);
        }

        $file = $_FILES['audio'];
        $tmp_path = $file['tmp_name'];
        $filename = sanitize_file_name($file['name'] ?: 'audio.webm');

        $curl_file = new CURLFile($tmp_path, $file['type'] ?: 'audio/webm', $filename);

        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $api_key,
            ],
            CURLOPT_POSTFIELDS => array_filter([
                'model' => $model ?: 'whisper-1',
                'file' => $curl_file,
                'response_format' => 'json',
                'prompt' => $prompt ?: null,
				    'language' => 'vi',
    'prompt' => 'Vietnamese and English warehouse product names. Examples: ga chay, gà chay, number 81, vegan chicken, tofu, SKU.'

            ]),
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($error) {
            wp_send_json_error(['message' => $error]);
        }

        $json = json_decode($response, true);

        if ($status < 200 || $status >= 300) {
            $message = $json['error']['message'] ?? 'OpenAI transcription failed.';
            wp_send_json_error(['message' => $message, 'status' => $status]);
        }

        wp_send_json_success([
            'text' => $json['text'] ?? '',
        ]);
    }
}
