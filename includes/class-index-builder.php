<?php
if (!defined('ABSPATH')) exit;

class WVP_Index_Builder {
    const DIR_NAME = 'warehouse-voice-picker';
    const FILE_NAME = 'index.json';

    public function __construct() {
        add_action('save_post_product', [$this,'rebuild'], 20);
        add_action('before_delete_post', [$this, 'maybe_rebuild_after_delete'], 20);
    }

    public function maybe_rebuild_after_delete($post_id) {
        if (get_post_type($post_id) === 'product') {
            $this->rebuild();
        }
    }

    public function rebuild() {
        if (!function_exists('wc_get_products')) return false;

        $products = wc_get_products([
            'limit' => -1,
            'status' => ['publish', 'private'],
            'return' => 'objects'
        ]);

        $data = [];

        foreach ($products as $product) {
            if (!$product) continue;

            $aliases_raw = get_post_meta($product->get_id(), '_wvp_aliases', true);
            $aliases = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$aliases_raw))));

            $sku = (string) $product->get_sku();

            $data[] = [
                'id' => $product->get_id(),
                'sku' => $sku,
                'name' => $product->get_name(),
                'type' => $product->get_type(),
                'aliases' => $aliases
            ];

            if ($product->is_type('variable')) {
                foreach ($product->get_children() as $variation_id) {
                    $variation = wc_get_product($variation_id);
                    if (!$variation) continue;

                    $v_aliases_raw = get_post_meta($variation_id, '_wvp_aliases', true);
                    $v_aliases = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$v_aliases_raw))));

                    $data[] = [
                        'id' => $variation->get_id(),
                        'parent_id' => $product->get_id(),
                        'sku' => (string) $variation->get_sku(),
                        'name' => $variation->get_name(),
                        'type' => 'variation',
                        'aliases' => $v_aliases
                    ];
                }
            }
        }

        $json = [
            'version' => time(),
            'generated' => current_time('mysql'),
            'count' => count($data),
            'products' => $data
        ];

        $dir = self::get_index_dir();

        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }

        return (bool) file_put_contents(
            trailingslashit($dir) . self::FILE_NAME,
            wp_json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    public static function get_index_dir() {
        $upload = wp_upload_dir();
        return trailingslashit($upload['basedir']) . self::DIR_NAME;
    }

    public static function get_index_path() {
        return trailingslashit(self::get_index_dir()) . self::FILE_NAME;
    }

    public static function get_index_url() {
        $upload = wp_upload_dir();
        return trailingslashit($upload['baseurl']) . self::DIR_NAME . '/' . self::FILE_NAME;
    }
}
