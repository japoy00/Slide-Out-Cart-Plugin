<?php
/**
 * Plugin Name: Woo Slide-Out Cart
 * Description: Slide-out cart with Popup.
 * Version: 1.5.0
 * Author: Jeffrey/RoyalProducts
 * License: GPLv2 or later
 */
if ( ! defined( 'ABSPATH' ) ) exit;
final class Woo_Slideout_Cart_Overrides {
    const VER = '1.3.3';
    const OPT_PRODUCTS = 'wsc_suggested_products';
    const OPT_COUNT    = 'wsc_suggest_count';
    const META_PRODUCT = '_wsc_suggested_products';
    const META_TERM    = 'wsc_suggested_products';
    public function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_action('wp_footer',        [$this, 'render_shell']);
        add_filter('woocommerce_add_to_cart_fragments', [$this, 'fragments']);
        add_shortcode('slide_cart_toggle', [$this, 'toggle_shortcode']);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'settings_link']);
        add_action('add_meta_boxes_product', [$this, 'add_product_metabox']);
        add_action('save_post_product',      [$this, 'save_product_metabox']);
        add_action('product_cat_add_form_fields',  [$this, 'term_meta_add_field']);
        add_action('product_cat_edit_form_fields', [$this, 'term_meta_edit_field']);
        add_action('created_product_cat',          [$this, 'save_term_meta']);
        add_action('edited_product_cat',           [$this, 'save_term_meta']);
        add_action('wp_ajax_wsc_update_qty',  [$this, 'ajax_update_qty']);
        add_action('wp_ajax_nopriv_wsc_update_qty',  [$this, 'ajax_update_qty']);
        add_action('wp_ajax_wsc_remove_item', [$this, 'ajax_remove_item']);
        add_action('wp_ajax_nopriv_wsc_remove_item', [$this, 'ajax_remove_item']);
    }
    public function assets() {
        if ( ! class_exists('WooCommerce') ) return;
        $base = plugin_dir_url(__FILE__) . 'assets/';
        $deps = array('jquery');
        if ( wp_script_is('wc-add-to-cart', 'registered') )     $deps[] = 'wc-add-to-cart';
        if ( wp_script_is('wc-cart-fragments', 'registered') )  $deps[] = 'wc-cart-fragments';
        wp_enqueue_style('wsc-style', $base.'css/slide-cart.css', [], self::VER);
        wp_enqueue_script('wsc-script', $base.'js/slide-cart.js', $deps, self::VER, true);
        wp_localize_script('wsc-script', 'WSC', [
            'ajax_url'   => admin_url('admin-ajax.php'),
            'open_on_add'=> true,
            'nonce'      => wp_create_nonce('wsc_nonce'),
        ]);
    }
    public function render_shell() {
        if ( ! class_exists('WooCommerce') ) return; ?>
        <div id="wsc-overlay" class="wsc-overlay" aria-hidden="true"></div>

        <!-- ✅ sm-popup now OUTSIDE / above the panel -->
        <div class="sm-popup" id="wsc-popup" aria-live="polite" aria-atomic="true" hidden>
            <span class="wsc-popup-count">1</span> item successfully added to your Cart
            <button class="wsc-popup-close" type="button" aria-label="Dismiss">&times;</button>
        </div>

        <aside id="wsc-panel" class="wsc-panel" aria-hidden="true" aria-labelledby="wsc-title" role="dialog">
            <header class="wsc-header">
                <div class="wsc-header-left">
                    <h2 id="wsc-title">My Cart Cart</h2>
                </div>
                <button class="wsc-close" type="button" aria-label="Close cart">&times;</button>
            </header>
            <div id="wsc-body" class="wsc-body"><?php $this->mini_cart_template(); ?></div>
            <footer class="wsc-footer">
                <a class="wsc-view-cart" href="<?php echo esc_url( wc_get_cart_url() ); ?>">View Cart</a>
                <a class="wsc-checkout"  href="<?php echo esc_url( wc_get_checkout_url() ); ?>">Proceed to Checkout</a>
            </footer>
        </aside>
        <div id="wsc-toast-root" aria-live="polite" aria-atomic="true"></div>
        <button id="wsc-fab" class="wsc-fab" aria-controls="wsc-panel" aria-expanded="false">
            <span class="wsc-fab-icon">🛒</span>
            <span class="wsc-fab-count" data-wsc-count><?php echo WC()->cart ? WC()->cart->get_cart_contents_count() : 0; ?></span>
        </button>
    <?php }
    public function fragments( $fragments ) {
        ob_start();
        echo WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
        $fragments['span[data-wsc-count]'] = '<span class="wsc-fab-count" data-wsc-count>'. ob_get_clean() .'</span>';
        ob_start(); $this->mini_cart_template(); $fragments['#wsc-body'] = '<div id="wsc-body" class="wsc-body">'. ob_get_clean() .'</div>';
        return $fragments;
    }
    private function mini_cart_template() {
        wc_get_template('slide-cart.php', [], '', plugin_dir_path(__FILE__) . 'templates/');
    }
    public function toggle_shortcode() {
        ob_start(); ?>
        <button class="wsc-toggle" type="button" aria-controls="wsc-panel" aria-expanded="false">
            <span class="wsc-toggle-icon">🛒</span><span class="wsc-toggle-label">Cart</span>
            <span class="wsc-toggle-count" data-wsc-count><?php echo WC()->cart->get_cart_contents_count(); ?></span>
        </button>
        <?php return ob_get_clean();
    }
    public function ajax_update_qty() {
        check_ajax_referer('wsc_nonce', 'nonce');
        $key  = sanitize_text_field($_POST['key'] ?? '');
        $qty  = max(0, intval($_POST['qty'] ?? 0));
        if (!$key) wp_send_json_error(['message'=>'Missing key']);
        WC()->cart->set_quantity($key, $qty, true);
        WC_AJAX::get_refreshed_fragments(); wp_die();
    }
    public function ajax_remove_item() {
        check_ajax_referer('wsc_nonce', 'nonce');
        $key  = sanitize_text_field($_POST['key'] ?? '');
        if (!$key) wp_send_json_error(['message'=>'Missing key']);
        WC()->cart->remove_cart_item($key);
        WC_AJAX::get_refreshed_fragments(); wp_die();
    }
    public function admin_menu() {
        add_submenu_page('woocommerce','Slide-Out Cart','Slide-Out Cart','manage_woocommerce','wsc-settings',[$this,'render_settings']);
    }
    public function admin_assets($hook) {
        if ( isset($_GET['page']) && $_GET['page'] === 'wsc-settings' ) { wp_enqueue_style('woocommerce_admin_styles'); wp_enqueue_script('selectWoo'); wp_enqueue_style('select2'); wp_enqueue_script('wc-enhanced-select'); }
    }
    public function settings_link($links) { $url = admin_url('admin.php?page=wsc-settings'); $links[] = '<a href="'.esc_url($url).'">Settings</a>'; return $links; }
    public function render_settings() {
        if ( ! current_user_can('manage_woocommerce') ) return;
        if ( isset($_POST['wsc_save_settings']) && check_admin_referer('wsc_save_settings_nonce', 'wsc_nonce') ) {
            $ids = isset($_POST['wsc_suggested_products']) ? array_map('absint', (array) $_POST['wsc_suggested_products']) : [];
            $count = isset($_POST['wsc_suggest_count']) ? max(1, intval($_POST['wsc_suggest_count'])) : 6;
            update_option(self::OPT_PRODUCTS, $ids); update_option(self::OPT_COUNT, $count);
            echo '<div class="updated"><p>Settings saved.</p></div>';
        }
        $selected_ids = get_option(self::OPT_PRODUCTS, []);
        $count = (int) get_option(self::OPT_COUNT, 6); ?>
        <div class="wrap"><h1>Slide-Out Cart Settings</h1><form method="post"><?php wp_nonce_field('wsc_save_settings_nonce','wsc_nonce'); ?>
            <table class="form-table" role="presentation">
            <tr><th scope="row"><label for="wsc_suggested_products">Global Suggested Products</label></th>
            <td style="max-width:680px;">
                <select id="wsc_suggested_products" name="wsc_suggested_products[]" class="wc-product-search" multiple="multiple" style="width:100%;" data-placeholder="<?php esc_attr_e('Search for products…','woocommerce'); ?>" data-action="woocommerce_json_search_products_and_variations">
                    <?php if ( ! empty($selected_ids) ) foreach ($selected_ids as $pid) { $p = wc_get_product($pid); if ($p) echo '<option value="'.esc_attr($pid).'" selected>'.wp_kses_post($p->get_formatted_name()).'</option>'; } ?>
                </select>
                <p class="description">These appear when no per‑product/category overrides are set.</p>
            </td></tr>
            <tr><th scope="row"><label for="wsc_suggest_count">Max suggestions</label></th>
            <td><input type="number" min="1" step="1" id="wsc_suggest_count" name="wsc_suggest_count" value="<?php echo esc_attr($count); ?>"/></td></tr>
            </table>
            <p class="submit"><button type="submit" name="wsc_save_settings" class="button button-primary">Save changes</button></p>
        </form>
        <hr/><h2>Per‑Product & Per‑Category Overrides</h2><p>Edit a product or category to curate suggestions via the “Slide‑Out Cart Suggestions” box.</p></div><?php
    }
    public function add_product_metabox() { add_meta_box('wsc_product_suggestions','Slide‑Out Cart Suggestions',[$this,'render_product_metabox'],'product','side','default'); }
    public function render_product_metabox($post) { wp_nonce_field('wsc_product_meta_nonce','wsc_product_meta_nonce'); $ids = (array) get_post_meta($post->ID, self::META_PRODUCT, true); ?>
        <p><label>Suggested products for this product</label></p>
        <select class="wc-product-search" name="wsc_product_suggested[]" multiple="multiple" style="width:100%" data-placeholder="<?php esc_attr_e('Search for products…','woocommerce'); ?>" data-action="woocommerce_json_search_products_and_variations">
            <?php foreach ($ids as $pid) { $p = wc_get_product($pid); if ($p) echo '<option value="'.esc_attr($pid).'" selected>'.wp_kses_post($p->get_formatted_name()).'</option>'; } ?>
        </select><p class="description">Overrides global and category suggestions for this product.</p><?php
    }
    public function save_product_metabox($post_id) { if ( ! isset($_POST['wsc_product_meta_nonce']) || ! wp_verify_nonce($_POST['wsc_product_meta_nonce'],'wsc_product_meta_nonce') ) return; if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) return; if ( ! current_user_can('edit_product',$post_id) ) return; $ids = isset($_POST['wsc_product_suggested']) ? array_map('absint',(array)$_POST['wsc_product_suggested']) : []; update_post_meta($post_id, self::META_PRODUCT, $ids); }
    public function term_meta_add_field() { ?>
        <div class="form-field"><label for="wsc_term_suggested"><?php esc_html_e('Slide‑Out Cart Suggestions','wsc'); ?></label>
            <select id="wsc_term_suggested" name="wsc_term_suggested[]" class="wc-product-search" multiple="multiple" style="width:100%;" data-placeholder="<?php esc_attr_e('Search for products…','woocommerce'); ?>" data-action="woocommerce_json_search_products_and_variations"></select>
            <p class="description">Curate suggestions for all products in this category.</p></div><?php
    }
    public function term_meta_edit_field($term) { $ids = (array) get_term_meta($term->term_id, self::META_TERM, true); ?>
        <tr class="form-field"><th scope="row" valign="top"><label for="wsc_term_suggested"><?php esc_html_e('Slide‑Out Cart Suggestions','wsc'); ?></label></th><td>
            <select id="wsc_term_suggested" name="wsc_term_suggested[]" class="wc-product-search" multiple="multiple" style="width:100%;" data-placeholder="<?php esc_attr_e('Search for products…','woocommerce'); ?>" data-action="woocommerce_json_search_products_and_variations">
                <?php foreach ($ids as $pid) { $p = wc_get_product($pid); if ($p) echo '<option value="'.esc_attr($pid).'" selected>'.wp_kses_post($p->get_formatted_name()).'</option>'; } ?>
            </select><p class="description">Curate suggestions for all products in this category.</p></td></tr><?php
    }
    public function save_term_meta($term_id) { $ids = isset($_POST['wsc_term_suggested']) ? array_map('absint',(array)$_POST['wsc_term_suggested']) : []; update_term_meta($term_id, self::META_TERM, $ids); }
    public static function get_selected_suggestions() { $ids = get_option(self::OPT_PRODUCTS, []); return array_filter(array_map('absint',(array)$ids)); }
    public static function get_suggest_count() { return max(1,(int)get_option(self::OPT_COUNT,6)); }
    public static function get_product_override_ids($product_id) { $ids = (array) get_post_meta($product_id, self::META_PRODUCT, true); return array_filter(array_map('absint',$ids)); }
    public static function get_category_override_ids($product_id) { $ids = []; $terms = get_the_terms($product_id,'product_cat'); if ( ! is_wp_error($terms) && ! empty($terms) ) { foreach ($terms as $t){ $tids = (array) get_term_meta($t->term_id, self::META_TERM, true); if ($tids) $ids = array_merge($ids,$tids);} } return array_filter(array_map('absint',$ids)); }
    public static function compute_suggestions_for_product($product_id,$limit=6){ $ids = self::get_product_override_ids($product_id); if (empty($ids)) $ids=self::get_category_override_ids($product_id); if (empty($ids)) $ids=self::get_selected_suggestions(); if (empty($ids) && function_exists('WC')){ $cart=WC()->cart; if($cart){ $ids=$cart->get_cross_sells(); if(empty($ids)) $ids=wc_get_related_products($product_id,$limit);} } $ids=array_values(array_unique($ids)); return array_slice($ids,0,$limit); }
}
new Woo_Slideout_Cart_Overrides();
if ( ! function_exists('wsc_get_suggested_product_ids') ) { function wsc_get_suggested_product_ids($product_id=0,$limit=6){ return Woo_Slideout_Cart_Overrides::compute_suggestions_for_product($product_id,$limit); } }
if ( ! function_exists('wsc_get_suggested_count') ) { function wsc_get_suggested_count(){ return Woo_Slideout_Cart_Overrides::get_suggest_count(); } }
