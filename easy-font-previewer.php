<?php
/**
 * Plugin Name: Easy Font Previewer
 * Description: A clean and modern font preview plugin for WordPress.
 * Version: 1.0.0
 * Author: mohalfan
 * Author URI: https://mohalfan.work
 * Plugin URI: https://mohalfan.work/easy-font-previewer
 * Update URI: false
 * Text Domain: easy-font-previewer
 * License: GPL v2 or later
 *
 * Based on: Font Type Tester (GPL)
 * Original Author: mitradranirban
 * Original Plugin URL: https://github.com/mitradranirban/font-type-tester
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Easy Font Previewer - Minimal Font Preview Plugin
 */

// Include WooCommerce Integration
require_once plugin_dir_path(__FILE__) . 'includes/class-efp-woocommerce-integration.php';

class EasyFontPreviewer
{
    private $version = '1.0.0';

    public function __construct()
    {
        // Custom Post Type
        add_action('init', [$this, 'efp_register_font_post_type']);

        // Admin
        add_action('add_meta_boxes', [$this, 'efp_add_font_meta_boxes']);
        add_action('save_post_fotyte_font', [$this, 'efp_save_font_meta'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'efp_enqueue_admin_scripts']);
        add_filter('upload_mimes', [$this, 'efp_allow_font_uploads']);
        add_filter('manage_fotyte_font_posts_columns', [$this, 'efp_add_admin_columns']);
        add_action('manage_fotyte_font_posts_custom_column', [$this, 'efp_render_admin_columns'], 10, 2);

        // Appearance Settings
        add_action('admin_menu', [$this, 'efp_add_admin_menu']);
        add_action('admin_init', [$this, 'efp_register_settings']);

        // Frontend
        add_action('wp_enqueue_scripts', [$this, 'efp_check_and_enqueue_assets']);

        // Shortcodes: New & Legacy
        add_shortcode('easy_font_preview', [$this, 'efp_font_preview_shortcode']);
        add_shortcode('fotyte_font_preview', [$this, 'efp_font_preview_shortcode']); // Legacy Support

        add_filter('the_content', [$this, 'efp_append_font_preview']);
    }

    /**
     * Conditional asset loading check
     */
    public function efp_check_and_enqueue_assets()
    {
        global $post;

        // Check shortcode in content
        if (is_a($post, 'WP_Post') && (has_shortcode($post->post_content, 'easy_font_preview') || has_shortcode($post->post_content, 'fotyte_font_preview'))) {
            $this->efp_load_assets();
            return;
        }

        // Check font post type single
        if (is_singular('fotyte_font')) {
            $this->efp_load_assets();
        }
    }

    /**
     * Actual asset loading (Safe & Isolated)
     */
    private function efp_load_assets()
    {
        // Prevent redundant loads
        if (wp_script_is('efp-frontend', 'enqueued')) {
            return;
        }

        // Enqueue scoped styles
        wp_register_style('efp-frontend', false, [], $this->version);
        wp_enqueue_style('efp-frontend');
        wp_add_inline_style('efp-frontend', $this->efp_get_frontend_css());
        wp_add_inline_style('efp-frontend', $this->efp_get_custom_css());

        // Enqueue vanilla JS
        wp_register_script('efp-frontend', false, [], $this->version, true);
        wp_enqueue_script('efp-frontend');
        wp_add_inline_script('efp-frontend', $this->efp_get_frontend_js());
    }

    /**
     * Register Easy Font Previewer Custom Post Type
     */
    public function efp_register_font_post_type()
    {
        $labels = [
            'name' => _x('Easy Font Previewer', 'Post type general name', 'easy-font-previewer'),
            'singular_name' => _x('Font Product', 'Post type singular name', 'easy-font-previewer'),
            'menu_name' => _x('Easy Font Previewer', 'Admin Menu text', 'easy-font-previewer'),
            'add_new' => __('Add New', 'easy-font-previewer'),
            'add_new_item' => __('Add New Font', 'easy-font-previewer'),
            'edit_item' => __('Edit Font', 'easy-font-previewer'),
            'new_item' => __('New Font', 'easy-font-previewer'),
            'view_item' => __('View Font', 'easy-font-previewer'),
            'all_items' => __('All Fonts', 'easy-font-previewer'),
            'search_items' => __('Search Fonts', 'easy-font-previewer'),
            'not_found' => __('No fonts found.', 'easy-font-previewer'),
            'not_found_in_trash' => __('No fonts found in Trash.', 'easy-font-previewer'),
        ];

        $args = [
            'labels' => $labels,
            'public' => true,
            'publicly_queryable' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'query_var' => true,
            'rewrite' => ['slug' => 'font'],
            'capability_type' => 'post',
            'has_archive' => true,
            'hierarchical' => false,
            'menu_position' => 25,
            'menu_icon' => 'dashicons-editor-textcolor',
            'supports' => ['title', 'editor', 'thumbnail'],
            'show_in_rest' => true,
        ];

        // KEEPING SLUG 'fotyte_font' FOR BACKWARD COMPATIBILITY
        register_post_type('fotyte_font', $args);
    }

    /**
     * Allow font file uploads (woff2 and woff only)
     */
    public function efp_allow_font_uploads($mime_types)
    {
        $mime_types['woff'] = 'font/woff';
        $mime_types['woff2'] = 'font/woff2';
        return $mime_types;
    }

    /**
     * Add meta boxes
     */
    public function efp_add_font_meta_boxes()
    {
        add_meta_box(
            'efp_font_files',
            __('Font Files', 'easy-font-previewer'),
            [$this, 'efp_render_font_files_meta_box'],
            'fotyte_font',
            'normal',
            'high'
        );

        add_meta_box(
            'efp_font_shortcode',
            __('Shortcode', 'easy-font-previewer'),
            [$this, 'efp_render_shortcode_meta_box'],
            'fotyte_font',
            'side',
            'high'
        );
    }

    /**
     * Render font files meta box
     */
    public function efp_render_font_files_meta_box($post)
    {
        wp_nonce_field('efp_save_font_meta', 'efp_font_nonce');

        $variants = get_post_meta($post->ID, '_font_variants', true);

        // Migration: If no variants, check for legacy single file
        if (empty($variants) || !is_array($variants)) {
            $woff2_url = get_post_meta($post->ID, '_font_preview_woff2', true);
            $woff_url = get_post_meta($post->ID, '_font_preview_woff', true);

            if ($woff2_url) {
                // Create default variant from legacy
                $variants = [
                    [
                        'label' => 'Regular',
                        'weight' => '400',
                        'woff2' => $woff2_url,
                        'woff' => $woff_url
                    ]
                ];
            } else {
                $variants = []; // Empty start
            }
        }
        ?>
        <style>
            .efp-variant-row {
                background: #f9f9f9;
                border: 1px solid #ddd;
                padding: 10px;
                margin-bottom: 10px;
                border-radius: 4px;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 10px;
            }

            .efp-variant-row input[type="text"],
            .efp-variant-row input[type="number"] {
                padding: 6px;
                line-height: 1;
            }

            .efp-url-group {
                flex-grow: 1;
                display: flex;
                gap: 5px;
                min-width: 300px;
            }

            .efp-file-url {
                flex-grow: 1;
            }

            .efp-btn-group {
                margin-top: 10px;
            }
        </style>

        <div id="efp-variants-wrapper">
            <?php
            if (!empty($variants)) {
                foreach ($variants as $index => $variant) {
                    $this->efp_render_variant_row($index, $variant);
                }
            } else {
                $this->efp_render_variant_row(0, []);
            }
            ?>
        </div>

        <div class="efp-btn-group">
            <button type="button" class="button" id="efp-add-variant">
                <?php esc_html_e('+ Add Variant', 'easy-font-previewer'); ?>
            </button>
        </div>

        <!-- Template for JS -->
        <script type="text/template" id="efp-variant-template">
                                                                                                                                    <?php $this->efp_render_variant_row('__INDEX__', []); ?>
                                                                                                                                                </script>

        <p class="description">
            <?php esc_html_e('Upload variants (e.g. Regular, Bold). If multiple variants are added, a dropdown will appear on the preview.', 'easy-font-previewer'); ?>
        </p>
        <?php
    }

    private function efp_render_variant_row($index, $data)
    {
        $label = isset($data['label']) ? $data['label'] : '';
        $weight = isset($data['weight']) ? $data['weight'] : '400';
        $woff2 = isset($data['woff2']) ? $data['woff2'] : '';
        $woff = isset($data['woff']) ? $data['woff'] : '';
        ?>
        <div class="efp-variant-row">
            <input type="text" name="efp_variants[<?php echo $index; ?>][label]" value="<?php echo esc_attr($label); ?>"
                placeholder="Label (e.g. Regular)" style="width: 110px;">
            <input type="number" name="efp_variants[<?php echo $index; ?>][weight]" value="<?php echo esc_attr($weight); ?>"
                placeholder="400" step="100" min="100" max="900" style="width: 70px;">

            <div class="efp-url-group">
                <input type="text" name="efp_variants[<?php echo $index; ?>][woff2]" value="<?php echo esc_url($woff2); ?>"
                    placeholder="WOFF2 URL" class="efp-file-url">
                <button type="button" class="button efp-upload-btn">
                    <?php esc_html_e('Select', 'easy-font-previewer'); ?>
                </button>
                <input type="hidden" name="efp_variants[<?php echo $index; ?>][woff]" value="<?php echo esc_url($woff); ?>">
            </div>

            <button type="button" class="button efp-remove-btn" title="Remove"><span class="dashicons dashicons-trash"
                    style="margin-top:4px;color:#a00;"></span></button>
        </div>
        <?php
    }

    /**
     * Render shortcode meta box
     */
    public function efp_render_shortcode_meta_box($post)
    {
        if ($post->post_status !== 'publish') {
            echo '<p>' . esc_html__('Publish to get shortcode.', 'easy-font-previewer') . '</p>';
            return;
        }
        ?>
        <p>
            <?php esc_html_e('Add to your product page:', 'easy-font-previewer'); ?>
        </p>
        <code style="display:block;padding:10px;background:#f0f0f0;border-radius:3px;">
                                                                                                            [easy_font_preview id="<?php echo esc_attr($post->ID); ?>"]
                                                                                                        </code>
        <?php
    }

    /**
     * Save font meta with security checks
     */
    public function efp_save_font_meta($post_id, $post)
    {
        // Security checks
        if (!isset($_POST['efp_font_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['efp_font_nonce'])), 'efp_save_font_meta')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        // Process Variants
        $variants = [];
        if (isset($_POST['efp_variants']) && is_array($_POST['efp_variants'])) {
            foreach ($_POST['efp_variants'] as $variant) {
                $label = sanitize_text_field($variant['label']);
                $weight = absint($variant['weight']);
                $woff2 = esc_url_raw($variant['woff2']);
                $woff = isset($variant['woff']) ? esc_url_raw($variant['woff']) : '';

                // Validation
                if (empty($woff2))
                    continue;
                if ($weight < 100 || $weight > 900)
                    $weight = 400;
                if (empty($label))
                    $label = 'Regular';

                $variants[] = [
                    'label' => $label,
                    'weight' => $weight,
                    'woff2' => $woff2,
                    'woff' => $woff
                ];
            }
        }

        // Update Variants Meta
        update_post_meta($post_id, '_font_variants', $variants);
    }

    /**
     * Enqueue admin scripts (only on font edit pages)
     */
    public function efp_enqueue_admin_scripts($hook)
    {
        global $post_type;

        if (($hook === 'post.php' || $hook === 'post-new.php') && $post_type === 'fotyte_font') {
            wp_enqueue_media();
            wp_add_inline_script('jquery', $this->efp_get_admin_js());
        }

        // Appearance Page
        if (strpos($hook, 'easy-font-previewer-appearance') !== false) {
            wp_enqueue_style('wp-color-picker');
            wp_enqueue_script('wp-color-picker');
            wp_add_inline_script('wp-color-picker', 'jQuery(document).ready(function($){ $(".efp-color-picker").wpColorPicker(); });');
        }
    }

    /**
     * Admin JavaScript for media uploader
     */
    private function efp_get_admin_js()
    {
        return '
        jQuery(function($) {
            
            // Upload Handler
            $(document).on("click", ".efp-upload-btn", function(e) {
                e.preventDefault();
                var $btn = $(this);
                
                var frame = wp.media({
                    title: "' . esc_js(__('Select Font File', 'easy-font-previewer')) . '",
                    button: { text: "' . esc_js(__('Use this font', 'easy-font-previewer')) . '" },
                    multiple: false,
                    library: { type: ["application/x-font-woff", "application/font-woff", "font/woff", "application/x-font-woff2", "font/woff2"] }
                });
                
                frame.on("select", function() {
                    var attachment = frame.state().get("selection").first().toJSON();
                    $btn.prev(".efp-file-url").val(attachment.url);
                });
                
                frame.open();
            });
            
            // Add Variant
            $("#efp-add-variant").on("click", function(e) {
                e.preventDefault();
                var template = $("#efp-variant-template").html();
                var index = $(".efp-variant-row").length;
                template = template.replace(/__INDEX__/g, index);
                $("#efp-variants-wrapper").append(template);
            });

            // Remove Variant
            $(document).on("click", ".efp-remove-btn", function(e) {
                e.preventDefault();
                if ($(".efp-variant-row").length > 1) {
                    $(this).closest(".efp-variant-row").remove();
                } else {
                    $(this).closest(".efp-variant-row").find("input").val("");
                }
            });
        });
        ';
    }

    /**
     * Add admin columns
     */
    public function efp_add_admin_columns($columns)
    {
        $new = [];
        foreach ($columns as $key => $val) {
            $new[$key] = $val;
            if ($key === 'title') {
                $new['font_status'] = __('Status', 'easy-font-previewer');
                $new['shortcode'] = __('Shortcode', 'easy-font-previewer');
            }
        }
        return $new;
    }

    /**
     * Render admin columns
     */
    public function efp_render_admin_columns($column, $post_id)
    {
        if ($column === 'font_status') {
            $variants = get_post_meta($post_id, '_font_variants', true);
            // Also check legacy
            $woff2 = get_post_meta($post_id, '_font_preview_woff2', true);

            if (!empty($variants) || $woff2) {
                echo '<span style="color:#46b450;">&#10003; ' . esc_html__('Ready', 'easy-font-previewer') . '</span>';
            } else {
                echo '<span style="color:#dc3232;">&#10007; ' . esc_html__('No font', 'easy-font-previewer') . '</span>';
            }
        } elseif ($column === 'shortcode') {
            echo '<code>[easy_font_preview id="' . esc_attr($post_id) . '"]</code>';
        }
    }

    /**
     * Add Appearance Menu
     */
    public function efp_add_admin_menu()
    {
        add_submenu_page(
            'edit.php?post_type=fotyte_font',
            __('Appearance Settings', 'easy-font-previewer'),
            __('Appearance', 'easy-font-previewer'),
            'manage_options',
            'easy-font-previewer-appearance',
            [$this, 'efp_render_appearance_page']
        );
    }

    /**
     * Register Settings
     */
    public function efp_register_settings()
    {
        register_setting('easy_font_previewer_ui_settings', 'easy_font_previewer_ui_settings', [
            'sanitize_callback' => [$this, 'efp_sanitize_settings']
        ]);

        add_settings_section(
            'efp_ui_colors',
            __('UI Colors', 'easy-font-previewer'),
            null,
            'easy-font-previewer-appearance'
        );

        $colors = [
            'ui_primary_color' => ['label' => __('Primary Color', 'easy-font-previewer'), 'default' => '#000000'],
            'ui_bg_color' => ['label' => __('Background Color', 'easy-font-previewer'), 'default' => '#ffffff'],
            'ui_border_color' => ['label' => __('Border Color', 'easy-font-previewer'), 'default' => '#e5e7eb'],
            'ui_text_color' => ['label' => __('Text Color', 'easy-font-previewer'), 'default' => '#111827'],
        ];

        foreach ($colors as $key => $data) {
            add_settings_field(
                $key,
                $data['label'],
                [$this, 'efp_render_color_picker_field'],
                'easy-font-previewer-appearance',
                'efp_ui_colors',
                ['key' => $key, 'default' => $data['default']]
            );
        }

        add_settings_section(
            'efp_ui_typography',
            __('UI Typography', 'easy-font-previewer'),
            null,
            'easy-font-previewer-appearance'
        );

        add_settings_field(
            'ui_font_family',
            __('UI Font Family', 'easy-font-previewer'),
            [$this, 'efp_render_font_field'],
            'easy-font-previewer-appearance',
            'efp_ui_typography',
            ['key' => 'ui_font_family', 'default' => 'inherit']
        );
    }

    /**
     * Render Appearance Page
     */
    public function efp_render_appearance_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <form action="options.php" method="post">
                <?php
                settings_fields('easy_font_previewer_ui_settings');
                do_settings_sections('easy-font-previewer-appearance');
                submit_button(__('Save Settings', 'easy-font-previewer'));
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render Color Picker
     */
    public function efp_render_color_picker_field($args)
    {
        $options = get_option('easy_font_previewer_ui_settings', []);
        $value = isset($options[$args['key']]) ? $options[$args['key']] : $args['default'];
        ?>
        <input type="text" name="easy_font_previewer_ui_settings[<?php echo esc_attr($args['key']); ?>]"
            value="<?php echo esc_attr($value); ?>" class="efp-color-picker"
            data-default-color="<?php echo esc_attr($args['default']); ?>">
        <?php
    }

    /**
     * Render Font Field
     */
    public function efp_render_font_field($args)
    {
        $options = get_option('easy_font_previewer_ui_settings', []);
        $value = isset($options[$args['key']]) ? $options[$args['key']] : $args['default'];
        $fonts = [
            'inherit' => 'Inherit (Theme Default)',
            'system-ui' => 'System UI',
            'Inter, sans-serif' => 'Inter',
            'Roboto, sans-serif' => 'Roboto',
        ];
        ?>
        <select name="easy_font_previewer_ui_settings[<?php echo esc_attr($args['key']); ?>]" style="max-width:300px;">
            <?php foreach ($fonts as $font_val => $font_label): ?>
                <option value="<?php echo esc_attr($font_val); ?>" <?php selected($value, $font_val); ?>>
                    <?php echo esc_html($font_label); ?>
                </option>
            <?php endforeach; ?>
            <option value="custom" <?php selected(!array_key_exists($value, $fonts), true); ?>>
                <?php esc_html_e('Custom CSS Value', 'easy-font-previewer'); ?>
            </option>
        </select>
        <p class="description">
            <?php esc_html_e('Enter custom font stack below if "Custom" is selected.', 'easy-font-previewer'); ?>
        </p>
        <input type="text" name="easy_font_previewer_ui_settings[custom_font]"
            value="<?php echo !array_key_exists($value, $fonts) ? esc_attr($value) : ''; ?>"
            placeholder="e.g. Open Sans, sans-serif" class="regular-text">
        <script>
            jQuery(function ($) {
                $('select[name="easy_font_previewer_ui_settings[<?php echo esc_js($args['key']); ?>]"]').change(function () {
                    var val = $(this).val();
                    if (val === 'custom') {
                        $('input[name="easy_font_previewer_ui_settings[custom_font]"]').show().focus();
                    } else {
                        $('input[name="easy_font_previewer_ui_settings[custom_font]"]').hide();
                    }
                }).trigger('change');
            });
        </script>
        <?php
    }

    /**
     * Sanitize Settings
     */
    public function efp_sanitize_settings($input)
    {
        $new_input = [];
        $defaults = [
            'ui_primary_color' => '#000000',
            'ui_bg_color' => '#ffffff',
            'ui_border_color' => '#e5e7eb',
            'ui_text_color' => '#111827',
            'ui_font_family' => 'inherit'
        ];

        foreach ($defaults as $key => $default) {
            if ($key === 'ui_font_family') {
                if (isset($input[$key]) && $input[$key] === 'custom' && !empty($input['custom_font'])) {
                    $new_input[$key] = sanitize_text_field($input['custom_font']);
                } elseif (isset($input[$key])) {
                    $new_input[$key] = sanitize_text_field($input[$key]);
                } else {
                    $new_input[$key] = $default;
                }
            } else {
                $new_input[$key] = isset($input[$key]) ? sanitize_hex_color($input[$key]) : $default;
            }
        }
        return $new_input;
    }

    /**
     * Shortcode handler
     */
    public function efp_font_preview_shortcode($atts)
    {
        $atts = shortcode_atts(['id' => 0], $atts, 'easy_font_preview');
        $font_id = absint($atts['id']);

        // Automatic Detection Logic
        if (!$font_id) {
            $current_id = get_the_ID();

            // Check for Product-Linked Font
            $linked_font_id = get_post_meta($current_id, '_easy_font_previewer_font_id', true);

            if ($linked_font_id) {
                $font_id = absint($linked_font_id);
            } else {
                // Legacy: The current post might be the font post itself
                $font_id = $current_id;
            }
        }

        if (!$font_id) {
            return '';
        }

        // Validate if font exists (legacy or new)
        $variants = get_post_meta($font_id, '_font_variants', true);
        $woff2 = get_post_meta($font_id, '_font_preview_woff2', true);

        if (empty($variants) && empty($woff2)) {
            return '';
        }

        return $this->efp_render_preview($font_id);
    }

    /**
     * Auto-append preview
     */
    public function efp_append_font_preview($content)
    {
        if (!is_singular('fotyte_font') || !in_the_loop() || !is_main_query()) {
            return $content;
        }

        $post_id = get_the_ID();

        // Validation handled in render_preview, avoiding duplicate check could be optimized but sticking to safe check
        return $content . $this->efp_render_preview($post_id);
    }

    /**
     * Render font preview HTML
     */
    private function efp_render_preview($font_id)
    {
        $this->efp_load_assets();

        $variants = get_post_meta($font_id, '_font_variants', true);

        if (empty($variants) || !is_array($variants)) {
            // Backward Compatibility
            $woff2 = get_post_meta($font_id, '_font_preview_woff2', true);
            $woff = get_post_meta($font_id, '_font_preview_woff', true);

            if (!empty($woff2)) {
                $variants = [
                    [
                        'label' => 'Regular',
                        'weight' => '400',
                        'woff2' => $woff2,
                        'woff' => $woff
                    ]
                ];
            } else {
                return '';
            }
        }

        $valid_variants = [];
        foreach ($variants as $v) {
            $ext_valid = false;
            // Basic WOFF check
            if (strpos($v['woff2'], '.woff') !== false) {
                $ext_valid = true;
            }
            if ($ext_valid) {
                $valid_variants[] = [
                    'label' => esc_html($v['label']),
                    'weight' => intval($v['weight']),
                    'woff2' => esc_url($v['woff2']),
                    'woff' => isset($v['woff']) ? esc_url($v['woff']) : ''
                ];
            }
        }

        if (empty($valid_variants)) {
            return '';
        }

        $font_family = 'FontPreview-' . intval($font_id);
        $instance_id = 'efp-' . intval($font_id) . '-' . wp_rand(1000, 9999);
        $variants_json = json_encode($valid_variants);
        $has_multiple_variants = count($valid_variants) > 1;

        ob_start();
        ?>
        <div id="<?php echo esc_attr($instance_id); ?>" class="easy-font-previewer efp-preview-container"
            data-variants="<?php echo esc_attr($variants_json); ?>" data-font-family="<?php echo esc_attr($font_family); ?>">

            <!-- Combined Field -->

            <!-- Preview Display -->
            <div class="efp-preview-wrapper">
                <label class="efp-label">
                    <?php esc_html_e('Preview', 'easy-font-previewer'); ?>
                </label>
                <div class="efp-preview-display">
                    <div class="efp-preview-text" contenteditable="true" spellcheck="false"
                        title="<?php esc_attr_e('Click to edit text', 'easy-font-previewer'); ?>">Type something here...</div>
                </div>
            </div>

            <!-- Typography Controls Row 1 -->
            <div class="efp-controls">
                <div class="efp-control">
                    <label>
                        <?php esc_html_e('Font Size', 'easy-font-previewer'); ?>
                        <span class="efp-size-value">32px</span>
                    </label>
                    <input type="range" class="efp-size-slider" min="12" max="120" value="32" step="1">
                </div>
                <div class="efp-control">
                    <label>
                        <?php esc_html_e('Line Height', 'easy-font-previewer'); ?>
                        <span class="efp-line-value">1.4</span>
                    </label>
                    <input type="range" class="efp-line-slider" min="1" max="2.5" value="1.4" step="0.1">
                </div>
                <div class="efp-control">
                    <label>
                        <?php esc_html_e('Letter Spacing', 'easy-font-previewer'); ?>
                        <span class="efp-spacing-value">0px</span>
                    </label>
                    <input type="range" class="efp-spacing-slider" min="-5" max="10" value="0" step="0.5">
                </div>
            </div>

            <!-- Typography Controls Row 2: Variant/Weight + Selects -->
            <div class="efp-controls">
                <?php if ($has_multiple_variants): ?>
                    <div class="efp-control">
                        <label>
                            <?php esc_html_e('Variant', 'easy-font-previewer'); ?>
                        </label>
                        <select class="efp-variant-select">
                            <?php foreach ($valid_variants as $v): ?>
                                <option value="<?php echo esc_attr($v['weight']); ?>" <?php selected($v['weight'], 400); ?>>
                                    <?php echo esc_html($v['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="efp-control">
                    <label>
                        <?php esc_html_e('Font Style', 'easy-font-previewer'); ?>
                    </label>
                    <select class="efp-style-select">
                        <option value="normal" selected>
                            <?php esc_html_e('Normal', 'easy-font-previewer'); ?>
                        </option>
                        <option value="italic">
                            <?php esc_html_e('Italic', 'easy-font-previewer'); ?>
                        </option>
                        <option value="oblique">
                            <?php esc_html_e('Oblique', 'easy-font-previewer'); ?>
                        </option>
                    </select>
                </div>
                <div class="efp-control">
                    <label>
                        <?php esc_html_e('Transform', 'easy-font-previewer'); ?>
                    </label>
                    <select class="efp-transform-select">
                        <option value="none" selected>
                            <?php esc_html_e('None', 'easy-font-previewer'); ?>
                        </option>
                        <option value="uppercase">
                            <?php esc_html_e('Uppercase', 'easy-font-previewer'); ?>
                        </option>
                        <option value="lowercase">
                            <?php esc_html_e('Lowercase', 'easy-font-previewer'); ?>
                        </option>
                        <option value="capitalize">
                            <?php esc_html_e('Capitalize', 'easy-font-previewer'); ?>
                        </option>
                    </select>
                </div>
            </div>

            <!-- Text Alignment Controls -->
            <div class="efp-controls efp-alignment-row">
                <div class="efp-control">
                    <label>
                        <?php esc_html_e('Text Align', 'easy-font-previewer'); ?>
                    </label>
                    <div class="efp-align-buttons">
                        <button type="button" class="efp-align-btn active" data-align="left"
                            aria-label="<?php esc_attr_e('Align Left', 'easy-font-previewer'); ?>">
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
                                <path d="M2 3h12v1H2V3zm0 3h8v1H2V6zm0 3h10v1H2V9zm0 3h6v1H2v-1z" />
                            </svg>
                        </button>
                        <button type="button" class="efp-align-btn" data-align="center"
                            aria-label="<?php esc_attr_e('Align Center', 'easy-font-previewer'); ?>">
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
                                <path d="M2 3h12v1H2V3zm2 3h8v1H4V6zm1 3h6v1H5V9zm2 3h2v1H7v-1z" />
                            </svg>
                        </button>
                        <button type="button" class="efp-align-btn" data-align="right"
                            aria-label="<?php esc_attr_e('Align Right', 'easy-font-previewer'); ?>">
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
                                <path d="M2 3h12v1H2V3zm4 3h8v1H6V6zm2 3h6v1H8V9zm4 3h2v1h-2v-1z" />
                            </svg>
                        </button>
                        <button type="button" class="efp-align-btn" data-align="justify"
                            aria-label="<?php esc_attr_e('Justify', 'easy-font-previewer'); ?>">
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
                                <path d="M2 3h12v1H2V3zm0 3h12v1H2V6zm0 3h12v1H2V9zm0 3h12v1H2v-1z" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Glyph Preview Section -->
            <div class="efp-glyph-section">
                <div class="efp-glyph-header">
                    <label>
                        <?php esc_html_e('Character Set', 'easy-font-previewer'); ?>
                    </label>
                </div>
                <div class="efp-glyph-grid">
                    <?php
                    $char_sets = [
                        str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ'),
                        str_split('abcdefghijklmnopqrstuvwxyz'),
                        str_split('0123456789'),
                        str_split('!@#$%^&*()_+-=[]{}|;\':",./<>?'),
                        mb_str_split('àáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ')
                    ];

                    foreach ($char_sets as $chars) {
                        foreach ($chars as $char) {
                            echo '<div class="efp-glyph-item">' . esc_html($char) . '</div>';
                        }
                    }
                    ?>
                </div>
            </div>

            <!-- Error notice (hidden) -->
            <div class="efp-error-notice" style="display:none;">
                <?php esc_html_e('Font could not be loaded. Using fallback.', 'easy-font-previewer'); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function efp_get_custom_css()
    {
        $options = get_option('easy_font_previewer_ui_settings', []);
        $primary = isset($options['ui_primary_color']) ? $options['ui_primary_color'] : '#000000';
        $bg = isset($options['ui_bg_color']) ? $options['ui_bg_color'] : '#ffffff';
        $border = isset($options['ui_border_color']) ? $options['ui_border_color'] : '#e5e7eb';
        $text = isset($options['ui_text_color']) ? $options['ui_text_color'] : '#111827';

        $font = isset($options['ui_font_family']) ? $options['ui_font_family'] : 'inherit';
        if ($font === 'custom' && !empty($options['custom_font'])) {
            $font = $options['custom_font'];
        }

        // Sanitize
        $primary = sanitize_hex_color($primary);
        $bg = sanitize_hex_color($bg);
        $border = sanitize_hex_color($border);
        $text = sanitize_hex_color($text);
        // Font sanitation handled on save, but we trust it here or could utilize esc_html in output but passing to CSS needs care. 
        // Since we sanitize text field on save, it should be reasonably safe for CSS value.

        return "
        .easy-font-previewer {
            --efp-ui-primary: {$primary};
            --efp-ui-bg: {$bg};
            --efp-ui-border: {$border};
            --efp-ui-text: {$text};
            --efp-ui-font: {$font};
        }";
    }

    private function efp_get_frontend_css()
    {
        return '
.efp-label {
    display: block;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 500;
    color: var(--efp-ui-text, #333);
}
.easy-font-previewer.efp-preview-container {
    max-width: 100%;
    margin: 24px 0;
    padding: 20px;
    background: var(--efp-ui-bg, #fff);
    border: 1px solid var(--efp-ui-border, #e0e0e0);
    border-radius: 8px;
    font-family: var(--efp-ui-font, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif);
    color: var(--efp-ui-text, #333);
    box-sizing: border-box;
}
.efp-preview-container *, .efp-preview-container *::before, .efp-preview-container *::after {
    box-sizing: border-box;
}

.efp-preview-display {
    margin: 16px 0;
    padding: 24px;
    background: #ffffff; /* Always white for preview */
    border: 1px solid var(--efp-ui-border, #e0e0e0);
    border-radius: 6px;
    min-height: 100px;
    max-height: 300px;
    overflow-y: auto;
}
.efp-preview-text {
    outline: none;
    cursor: text;
    min-height: 1.4em;
    color: #000000; /* Always black for preview */
    background: #ffffff; /* Always white */
    font-size: 32px;
    line-height: 1.4;
    word-wrap: break-word;
    overflow-wrap: break-word;
}
.efp-controls {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.efp-control {
    flex: 1;
    min-width: 140px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
    flex-direction: column;
    gap: 8px;
}
.efp-control label {
    font-size: 13px;
    font-weight: 600;
    color: var(--efp-ui-text, #444);
    display: flex;
    justify-content: space-between;
}
.efp-control input[type=range] {
    width: 100%;
    cursor: pointer;
    accent-color: var(--efp-ui-primary, #000);
}
.efp-control select {
    width: 100%;
    padding: 6px;
    border-radius: 4px;
    border: 1px solid var(--efp-ui-border, #ccc);
    background: var(--efp-ui-bg, #fff);
    color: var(--efp-ui-text, #333);
}
.efp-alignment-row {
    margin-top: 20px;
    border-top: 1px solid var(--efp-ui-border, #eee);
    padding-top: 16px;
}
.efp-align-buttons {
    display: flex;
    gap: 5px;
}
.efp-align-btn {
    border: 1px solid var(--efp-ui-border, #ccc);
    background: var(--efp-ui-bg, #fcfcfc);
    padding: 8px;
    border-radius: 4px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--efp-ui-text, #555);
    flex: 1;
}
.efp-align-btn:hover {
    border-color: var(--efp-ui-primary, #000);
}
.efp-align-btn.active {
    background: var(--efp-ui-primary, #000);
    color: #fff;
    border-color: var(--efp-ui-primary, #000);
}
.efp-glyph-section {
    margin-top: 24px;
    border-top: 1px solid var(--efp-ui-border, #eee);
    padding-top: 20px;
}
.efp-glyph-header {
    margin-bottom: 12px;
}
.efp-glyph-header label {
    font-weight: 600;
    font-size: 13px;
    color: var(--efp-ui-text);
}
.efp-glyph-grid {
    display: grid;
    gap: 10px;
}
@media (min-width: 601px) {
    .efp-glyph-grid {
        grid-template-columns: repeat(8, 1fr);
    }
}
@media (max-width: 600px) {
    .efp-glyph-grid {
        grid-template-columns: repeat(4, 1fr);
    }
}
.efp-glyph-item {
    font-size: 24px; /* Adaptive base */
    line-height: 1;
    padding: 20px 10px;
    background: var(--efp-ui-bg, #f9f9f9);
    border-radius: 4px;
    border: 1px solid var(--efp-ui-border, #eee);
    font-family: inherit;
    color: #000;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s ease;
}
.efp-glyph-item:hover {
    transform: scale(1.1);
    background: #fff;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    z-index: 1;
}

/* Scrollbar styling for preview display */
.efp-preview-display::-webkit-scrollbar {
    width: 8px;
}
.efp-preview-display::-webkit-scrollbar-track {
    background: #f1f1f1;
}
.efp-preview-display::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 4px;
}
.efp-preview-display::-webkit-scrollbar-thumb:hover {
    background: #555;
}
        ';
    }


    private function efp_get_frontend_js()
    {
        return '
(function() {
    "use strict";
    
    function initPreview(container) {
        var variants = [];
        try {
            variants = JSON.parse(container.dataset.variants || "[]");
        } catch(e) {}
        var family = container.dataset.fontFamily;
        
        // Elements
        var preview = container.querySelector(".efp-preview-text");
        var display = container.querySelector(".efp-preview-display");
        
        var sizeSlider = container.querySelector(".efp-size-slider");
        var lineSlider = container.querySelector(".efp-line-slider");
        var spacingSlider = container.querySelector(".efp-spacing-slider");
        
        // Conditional Weight Controls
        var variantSelect = container.querySelector(".efp-variant-select");
        
        var styleSelect = container.querySelector(".efp-style-select");
        var transformSelect = container.querySelector(".efp-transform-select");
        
        // Value Labels
        var sizeValue = container.querySelector(".efp-size-value");
        var lineValue = container.querySelector(".efp-line-value");
        var spacingValue = container.querySelector(".efp-spacing-value");
        
        var errorEl = container.querySelector(".efp-error-notice");
        var alignButtons = container.querySelectorAll(".efp-align-btn");
        var errorEl = container.querySelector(".efp-error-notice");
        var alignButtons = container.querySelectorAll(".efp-align-btn");
        var glyphItems = container.querySelectorAll(".efp-glyph-item");
        
        var currentAlign = "left";

        // Load font via @font-face
        function loadFont() {
            if (!variants || variants.length === 0) {
                return;
            }
            
            var styleContent = "";
            var fontsToLoad = [];
            
            variants.forEach(function(v) {
                var src = [];
                if (v.woff2) src.push("url(\"" + v.woff2 + "\") format(\"woff2\")");
                if (v.woff) src.push("url(\"" + v.woff + "\") format(\"woff\")");
                
                styleContent += "@font-face { font-family: \"" + family + "\"; font-weight: " + v.weight + "; src: " + src.join(",") + "; font-display: swap; } ";
                
                if (window.FontFace) {
                    var f = new FontFace(family, "url(\"" + v.woff2 + "\")", { weight: v.weight });
                    fontsToLoad.push(f);
                }
            });
            
            var style = document.createElement("style");
            style.textContent = styleContent;
            document.head.appendChild(style);
            
            if (window.FontFace) {
                Promise.all(fontsToLoad.map(function(f) { return f.load(); }))
                .then(function(loadedFonts) {
                    loadedFonts.forEach(function(f) { document.fonts.add(f); });
                    applyFont();
                }).catch(function() {
                    applyFont(); // Fallback
                });
            } else {
                applyFont();
            }
        }
        
        function applyFont() {
            var font = "\"" + family + "\", sans-serif";
            preview.style.fontFamily = font;
            
            // Apply font to glyphs too
            for (var i = 0; i < glyphItems.length; i++) {
                glyphItems[i].style.fontFamily = font;
            }
            
            updatePreview();
        }
        
        function updatePreview() {
            // Apply styles
            preview.style.fontSize = sizeSlider.value + "px";
            preview.style.lineHeight = lineSlider.value;
            preview.style.letterSpacing = spacingSlider.value + "px";
            
            // Weight Logic
            var weight = 400;
            if (variantSelect) {
                weight = variantSelect.value;
            }
            preview.style.fontWeight = weight;
            
            preview.style.fontStyle = styleSelect.value;
            preview.style.textTransform = transformSelect.value;
            preview.style.textAlign = currentAlign;
            
            // Apply weight to glyphs
            for (var i = 0; i < glyphItems.length; i++) {
                glyphItems[i].style.fontWeight = weight;
            }
        }
        
        function updateLabels() {
            sizeValue.textContent = sizeSlider.value + "px";
            lineValue.textContent = lineSlider.value;
            spacingValue.textContent = spacingSlider.value + "px";
        }
        
        function setAlignment(align, btn) {
            currentAlign = align;
            for (var i = 0; i < alignButtons.length; i++) {
                alignButtons[i].classList.remove("active");
            }
            btn.classList.add("active");
            updatePreview();
        }
        
        // Event bindings
        display.addEventListener("click", function() { preview.focus(); });
        sizeSlider.addEventListener("input", function() { updateLabels(); updatePreview(); });
        lineSlider.addEventListener("input", function() { updateLabels(); updatePreview(); });
        spacingSlider.addEventListener("input", function() { updateLabels(); updatePreview(); });
        
        if (variantSelect) {
            variantSelect.addEventListener("change", updatePreview);
        }
        
        styleSelect.addEventListener("change", updatePreview);
        transformSelect.addEventListener("change", updatePreview);
        
        for (var i = 0; i < alignButtons.length; i++) {
            (function(btn) {
                btn.addEventListener("click", function() {
                    setAlignment(btn.dataset.align, btn);
                });
            })(alignButtons[i]);
        }
        
        // Initialize
        updateLabels();
        loadFont();
    }
    
    function init() {
        var containers = document.querySelectorAll(".efp-preview-container");
        for (var i = 0; i < containers.length; i++) {
            initPreview(containers[i]);
        }
    }
    
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
';
    }
}

new EasyFontPreviewer();

/**
 * Initialize WooCommerce Integration
 */
add_action('plugins_loaded', function () {
    if (class_exists('WooCommerce')) {
        new EFP_WooCommerce_Integration();
    }
});
