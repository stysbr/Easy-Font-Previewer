<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Easy Font Previewer - WooCommerce Integration
 * 
 * Handles Admin Meta Box and Frontend Product Page Integration.
 */
class EFP_WooCommerce_Integration
{
    public function __construct()
    {
        // Admin: Add Meta Box
        add_action('add_meta_boxes', [$this, 'add_product_meta_box']);
        add_action('save_post', [$this, 'save_product_meta']);

        // Frontend: Render Preview on Product Page
        add_action('woocommerce_single_product_summary', [$this, 'render_product_preview'], 15);
    }

    /**
     * Add Meta Box to Product Edit Screen
     */
    public function add_product_meta_box()
    {
        add_meta_box(
            'efp_font_product_meta',
            __('Font Preview Settings', 'easy-font-previewer'),
            [$this, 'render_meta_box'],
            'product',
            'side',
            'default'
        );
    }

    /**
     * Render the Meta Box Content
     */
    public function render_meta_box($post)
    {
        // Get current selected font
        $selected_font_id = get_post_meta($post->ID, '_easy_font_previewer_font_id', true);

        // Fetch all published 'fotyte_font' posts
        $fonts = get_posts([
            'post_type' => 'fotyte_font',
            'posts_per_page' => -1,
            'post_status' => 'publish',
            'orderby' => 'title',
            'order' => 'ASC',
        ]);

        // Security Nonce
        wp_nonce_field('efp_save_product_meta', 'efp_product_meta_nonce');

        echo '<p style="margin-bottom:10px;">' . esc_html__('Select a font to display the Easy Font Previewer on this product page.', 'easy-font-previewer') . '</p>';

        echo '<select name="easy_font_previewer_font_id" style="width:100%;">';
        echo '<option value="">' . esc_html__('— Select a Font —', 'easy-font-previewer') . '</option>';

        if ($fonts) {
            foreach ($fonts as $font) {
                echo '<option value="' . esc_attr($font->ID) . '" ' . selected($selected_font_id, $font->ID, false) . '>';
                echo esc_html($font->post_title);
                echo '</option>';
            }
        }

        echo '</select>';
    }

    /**
     * Save Meta Box Data
     */
    public function save_product_meta($post_id)
    {
        // Check nonce
        if (!isset($_POST['efp_product_meta_nonce']) || !wp_verify_nonce($_POST['efp_product_meta_nonce'], 'efp_save_product_meta')) {
            return;
        }

        // Check capability
        if (!current_user_can('edit_product', $post_id)) {
            return;
        }

        // Avoid autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Save or Delete Meta
        if (!empty($_POST['easy_font_previewer_font_id'])) {
            $font_id = absint($_POST['easy_font_previewer_font_id']);
            update_post_meta($post_id, '_easy_font_previewer_font_id', $font_id);
        } else {
            delete_post_meta($post_id, '_easy_font_previewer_font_id');
        }
    }

    /**
     * Render Preview on Single Product Page
     */
    public function render_product_preview()
    {
        if (!is_product()) {
            return;
        }

        global $post;
        $font_id = get_post_meta($post->ID, '_easy_font_previewer_font_id', true);

        if ($font_id) {
            echo '<div class="efp-product-integration">';
            echo do_shortcode('[easy_font_preview id="' . esc_attr($font_id) . '"]');
            echo '</div>';
        }
    }
}
