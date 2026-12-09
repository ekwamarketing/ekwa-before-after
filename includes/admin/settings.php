<?php
/**
 * Settings Page Template
 */

if (!defined('ABSPATH')) {
    exit;
}

// Check for image processing library availability
$has_gd = extension_loaded('gd') && function_exists('gd_info');
$has_imagick = extension_loaded('imagick') && class_exists('Imagick');
$image_library = $has_imagick ? 'imagick' : ($has_gd ? 'gd' : false);

// GitHub token for plugin updates. It lives in its own option - not
// autoloaded, and outside ekwa_bag_settings so a settings export never
// contains it. A wp-config.php constant overrides it entirely.
$github_token_constant = defined('EKWA_BAG_GITHUB_TOKEN');

if (isset($_POST['ekwa_bag_save_settings']) && !$github_token_constant
    && check_admin_referer('ekwa_bag_settings_nonce', 'ekwa_bag_settings_nonce_field')
    && current_user_can('manage_options')) {

    $typed_token   = isset($_POST['ekwa_bag_github_token']) ? trim(sanitize_text_field(wp_unslash($_POST['ekwa_bag_github_token']))) : '';
    $token_changed = false;

    if (!empty($_POST['ekwa_bag_github_token_remove'])) {
        $token_changed = delete_option('ekwa_bag_github_token');
    } elseif ($typed_token !== '') {
        if (EKWA_Before_After_Gallery::is_github_token_format($typed_token)) {
            delete_option('ekwa_bag_github_token');
            $token_changed = add_option('ekwa_bag_github_token', $typed_token, '', false);
        } else {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The GitHub token was not saved: it does not look like a GitHub token. Tokens start with "ghp_" or "github_pat_" and contain only letters, numbers and underscores.', 'ekwa-before-after-gallery') . '</p></div>';
        }
    }

    // Forget the failed check so the next one starts clean with the new token.
    if ($token_changed && isset($GLOBALS['ekwa_bag_update_checker'])) {
        $GLOBALS['ekwa_bag_update_checker']->resetUpdateState();
    }
}

$saved_github_token = $github_token_constant ? '' : (string) get_option('ekwa_bag_github_token', '');

// Handle form submission.
// WordPress slashes $_POST, so free-text fields are unslashed before saving -
// otherwise every save adds another backslash before each apostrophe.
if (isset($_POST['ekwa_bag_save_settings']) && check_admin_referer('ekwa_bag_settings_nonce', 'ekwa_bag_settings_nonce_field')) {
    $settings = array(
        // Color Settings
        'color_bg'          => sanitize_hex_color($_POST['ekwa_bag_color_bg'] ?? '#f5f3f0'),
        'color_card_bg'     => sanitize_hex_color($_POST['ekwa_bag_color_card_bg'] ?? '#ffffff'),
        'color_text'        => sanitize_hex_color($_POST['ekwa_bag_color_text'] ?? '#1a1a1a'),
        'color_text_soft'   => sanitize_hex_color($_POST['ekwa_bag_color_text_soft'] ?? '#777777'),
        'color_accent'      => sanitize_hex_color($_POST['ekwa_bag_color_accent'] ?? '#c9a87c'),
        'color_accent_dark' => sanitize_hex_color($_POST['ekwa_bag_color_accent_dark'] ?? '#b08d5b'),
        'color_border'      => sanitize_hex_color($_POST['ekwa_bag_color_border'] ?? '#e8e4df'),
        
        // Gallery Settings
        'card_design'         => EKWA_Before_After_Gallery::sanitize_choice($_POST['ekwa_bag_card_design'] ?? '', EKWA_Before_After_Gallery::get_card_designs(), 'stacked'),
        'filter_style'        => EKWA_Before_After_Gallery::sanitize_choice($_POST['ekwa_bag_filter_style'] ?? '', EKWA_Before_After_Gallery::get_filter_styles(), 'tags'),
        'modal_layout'        => EKWA_Before_After_Gallery::sanitize_choice($_POST['ekwa_bag_modal_layout'] ?? '', EKWA_Before_After_Gallery::get_modal_layouts(), 'classic'),
        'cards_per_row'       => min(6, max(1, absint($_POST['ekwa_bag_cards_per_row'] ?? 3))),
        'pair_as_one_image'   => isset($_POST['ekwa_bag_pair_as_one_image']) ? 1 : 0,
        'combined_layout'     => EKWA_Before_After_Gallery::sanitize_choice($_POST['ekwa_bag_combined_layout'] ?? '', EKWA_Before_After_Gallery::get_combined_layouts(), 'auto'),
        'show_before_after_labels' => isset($_POST['ekwa_bag_show_before_after_labels']) ? 1 : 0,
        'show_case_title'     => isset($_POST['ekwa_bag_show_case_title']) ? 1 : 0,
        'show_card_description' => isset($_POST['ekwa_bag_show_card_description']) ? 1 : 0,
        'transparent_bg'      => isset($_POST['ekwa_bag_transparent_bg']) ? 1 : 0,
        'mobile_filter_style' => in_array(($_POST['ekwa_bag_mobile_filter_style'] ?? ''), array('dropdown', 'scroll', 'compact', 'wrap'), true) ? sanitize_text_field($_POST['ekwa_bag_mobile_filter_style']) : 'dropdown',

        // Performance Settings
        'perf_inline_css'         => isset($_POST['ekwa_bag_perf_inline_css']) ? 1 : 0,
        'perf_defer_js'           => isset($_POST['ekwa_bag_perf_defer_js']) ? 1 : 0,
        'perf_lazyload'           => EKWA_Before_After_Gallery::sanitize_choice($_POST['ekwa_bag_perf_lazyload'] ?? '', array('none', 'native', 'lazysizes'), 'native'),
        'perf_lazysizes_fallback' => isset($_POST['ekwa_bag_perf_lazysizes_fallback']) ? 1 : 0,
        'label_position'      => in_array(($_POST['ekwa_bag_label_position'] ?? ''), array('top-left', 'top-right', 'bottom-left', 'bottom-right', 'above', 'below'), true) ? sanitize_text_field($_POST['ekwa_bag_label_position']) : 'top-left',
        
        // Watermark Settings
        'watermark_enabled'   => isset($_POST['ekwa_bag_watermark_enabled']) ? 1 : 0,
        'watermark_type'      => sanitize_text_field($_POST['ekwa_bag_watermark_type'] ?? 'text'),
        'watermark_text'      => sanitize_text_field(wp_unslash($_POST['ekwa_bag_watermark_text'] ?? '')),
        'watermark_image'     => absint($_POST['ekwa_bag_watermark_image'] ?? 0),
        'watermark_position'  => sanitize_text_field($_POST['ekwa_bag_watermark_position'] ?? 'bottom-right'),
        'watermark_opacity'   => absint($_POST['ekwa_bag_watermark_opacity'] ?? 50),
        'watermark_size'      => absint($_POST['ekwa_bag_watermark_size'] ?? 20),
        'watermark_color'     => sanitize_hex_color($_POST['ekwa_bag_watermark_color'] ?? '#ffffff'),
        'watermark_padding'   => absint($_POST['ekwa_bag_watermark_padding'] ?? 10),
        
        // Carousel Settings
        'carousel' => array(
            'per_page_desktop' => absint($_POST['ekwa_bag_carousel_per_page_desktop'] ?? 3),
            'per_page_tablet'  => absint($_POST['ekwa_bag_carousel_per_page_tablet'] ?? 2),
            'per_page_mobile'  => absint($_POST['ekwa_bag_carousel_per_page_mobile'] ?? 1),
            'show_arrows'      => isset($_POST['ekwa_bag_carousel_show_arrows']) ? 1 : 0,
            'show_dots'        => isset($_POST['ekwa_bag_carousel_show_dots']) ? 1 : 0,
            'autoplay'         => isset($_POST['ekwa_bag_carousel_autoplay']) ? 1 : 0,
            'autoplay_speed'   => absint($_POST['ekwa_bag_carousel_autoplay_speed'] ?? 5000),
            'show_title'       => isset($_POST['ekwa_bag_carousel_show_title']) ? 1 : 0,
            'title_text'       => sanitize_text_field(wp_unslash($_POST['ekwa_bag_carousel_title_text'] ?? 'Before & After Results')),
            'custom_card_template_enabled' => isset($_POST['ekwa_bag_carousel_custom_card_template_enabled']) ? 1 : 0,
            'custom_card_template' => isset($_POST['ekwa_bag_carousel_custom_card_template']) ? wp_kses_post(wp_unslash($_POST['ekwa_bag_carousel_custom_card_template'])) : '',
        ),
    );
    
    update_option('ekwa_bag_settings', $settings);
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved successfully!', 'ekwa-before-after-gallery') . '</p></div>';
}

// Get current settings
$settings = get_option('ekwa_bag_settings', array());
$defaults = array(
    // Color Defaults
    'color_bg'          => '#f5f3f0',
    'color_card_bg'     => '#ffffff',
    'color_text'        => '#1a1a1a',
    'color_text_soft'   => '#777777',
    'color_accent'      => '#c9a87c',
    'color_accent_dark' => '#b08d5b',
    'color_border'      => '#e8e4df',
    
    // Gallery Defaults
    'card_design'         => 'stacked',
    'filter_style'        => 'tags',
    'modal_layout'        => 'classic',
    'cards_per_row'       => 3,
    'pair_as_one_image'   => 0,
    'combined_layout'     => 'auto',
    'show_before_after_labels' => 1,
    'show_case_title'     => 1,
    'show_card_description' => 1,
    'transparent_bg'      => 1,
    'mobile_filter_style' => 'dropdown',
    'label_position'      => 'top-left',

    // Performance Defaults
    'perf_inline_css'         => 0,
    'perf_defer_js'           => 0,
    'perf_lazyload'           => 'native',
    'perf_lazysizes_fallback' => 1,
    
    // Watermark Defaults
    'watermark_enabled'   => 0,
    'watermark_type'      => 'text',
    'watermark_text'      => '',
    'watermark_image'     => 0,
    'watermark_position'  => 'bottom-right',
    'watermark_opacity'   => 50,
    'watermark_size'      => 20,
    'watermark_color'     => '#ffffff',
    'watermark_padding'   => 10,
    
    // Carousel Defaults
    'carousel' => array(
        'per_page_desktop' => 3,
        'per_page_tablet'  => 2,
        'per_page_mobile'  => 1,
        'show_arrows'      => 1,
        'show_dots'        => 1,
        'autoplay'         => 0,
        'autoplay_speed'   => 5000,
        'show_title'       => 1,
        'title_text'       => 'Before & After Results',
        'custom_card_template_enabled' => 0,
        'custom_card_template' => '',
    ),
);
$settings = wp_parse_args($settings, $defaults);

// Get watermark image URL if set
$watermark_image_url = '';
if (!empty($settings['watermark_image'])) {
    $watermark_image_url = wp_get_attachment_image_url($settings['watermark_image'], 'thumbnail');
}

// Check if watermark is enabled but not configured
$watermark_warning = false;
if ($settings['watermark_enabled']) {
    if ($settings['watermark_type'] === 'text' && empty($settings['watermark_text'])) {
        $watermark_warning = __('Watermark is enabled but no text is set. Please enter watermark text below.', 'ekwa-before-after-gallery');
    } elseif ($settings['watermark_type'] === 'image' && empty($settings['watermark_image'])) {
        $watermark_warning = __('Watermark is enabled but no image is selected. Please select a watermark image below.', 'ekwa-before-after-gallery');
    }
}
?>

<div class="wrap ekwa-bag-settings">
    <h1><?php esc_html_e('Gallery Settings', 'ekwa-before-after-gallery'); ?></h1>
    
    <?php if ($watermark_warning): ?>
    <div class="notice notice-warning">
        <p><strong><?php esc_html_e('Watermark Configuration:', 'ekwa-before-after-gallery'); ?></strong> 
        <?php echo esc_html($watermark_warning); ?></p>
    </div>
    <?php endif; ?>
    
    <?php if (!$image_library): ?>
    <div class="notice notice-error">
        <p><strong><?php esc_html_e('Warning:', 'ekwa-before-after-gallery'); ?></strong> 
        <?php esc_html_e('Neither GD Library nor Imagick extension is available. Watermark functionality will not work. Please contact your hosting provider to enable one of these PHP extensions.', 'ekwa-before-after-gallery'); ?></p>
    </div>
    <?php else: ?>
    <div class="notice notice-info">
        <p><strong><?php esc_html_e('Image Library:', 'ekwa-before-after-gallery'); ?></strong> 
        <?php echo $has_imagick ? 'Imagick' : 'GD Library'; ?> <?php esc_html_e('is available for image processing.', 'ekwa-before-after-gallery'); ?></p>
    </div>
    <?php endif; ?>

    <!-- Settings Tabs -->
    <nav class="nav-tab-wrapper ekwa-bag-tabs">
        <a href="#colors" class="nav-tab nav-tab-active" data-tab="colors"><?php esc_html_e('Colors', 'ekwa-before-after-gallery'); ?></a>
        <a href="#gallery" class="nav-tab" data-tab="gallery"><?php esc_html_e('Gallery', 'ekwa-before-after-gallery'); ?></a>
        <a href="#carousel" class="nav-tab" data-tab="carousel"><?php esc_html_e('Carousel', 'ekwa-before-after-gallery'); ?></a>
        <a href="#performance" class="nav-tab" data-tab="performance"><?php esc_html_e('Performance', 'ekwa-before-after-gallery'); ?></a>
        <a href="#watermark" class="nav-tab" data-tab="watermark"><?php esc_html_e('Watermark', 'ekwa-before-after-gallery'); ?></a>
        <a href="#tools" class="nav-tab" data-tab="tools"><?php esc_html_e('Tools', 'ekwa-before-after-gallery'); ?></a>
    </nav>

    <form method="post" action="" id="ekwa-bag-settings-form">
        <?php wp_nonce_field('ekwa_bag_settings_nonce', 'ekwa_bag_settings_nonce_field'); ?>

        <!-- Colors Tab -->
        <div class="ekwa-bag-tab-content active" data-tab="colors">
            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('Gallery Colors', 'ekwa-before-after-gallery'); ?></h2>
                <p class="description"><?php esc_html_e('Customize the color scheme of your before/after gallery.', 'ekwa-before-after-gallery'); ?></p>

                <div class="ekwa-bag-color-grid">
                    <div class="ekwa-bag-color-field">
                        <label for="ekwa_bag_color_bg"><?php esc_html_e('Background Color', 'ekwa-before-after-gallery'); ?></label>
                        <input type="text" name="ekwa_bag_color_bg" id="ekwa_bag_color_bg" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['color_bg']); ?>" data-default-color="#f5f3f0">
                        <span class="description"><?php esc_html_e('Main gallery background', 'ekwa-before-after-gallery'); ?></span>
                    </div>

                    <div class="ekwa-bag-color-field">
                        <label for="ekwa_bag_color_card_bg"><?php esc_html_e('Card Background', 'ekwa-before-after-gallery'); ?></label>
                        <input type="text" name="ekwa_bag_color_card_bg" id="ekwa_bag_color_card_bg" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['color_card_bg']); ?>" data-default-color="#ffffff">
                        <span class="description"><?php esc_html_e('Case card background', 'ekwa-before-after-gallery'); ?></span>
                    </div>

                    <div class="ekwa-bag-color-field">
                        <label for="ekwa_bag_color_text"><?php esc_html_e('Primary Text', 'ekwa-before-after-gallery'); ?></label>
                        <input type="text" name="ekwa_bag_color_text" id="ekwa_bag_color_text" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['color_text']); ?>" data-default-color="#1a1a1a">
                        <span class="description"><?php esc_html_e('Main text color', 'ekwa-before-after-gallery'); ?></span>
                    </div>

                    <div class="ekwa-bag-color-field">
                        <label for="ekwa_bag_color_text_soft"><?php esc_html_e('Secondary Text', 'ekwa-before-after-gallery'); ?></label>
                        <input type="text" name="ekwa_bag_color_text_soft" id="ekwa_bag_color_text_soft" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['color_text_soft']); ?>" data-default-color="#777777">
                        <span class="description"><?php esc_html_e('Subtle text, descriptions', 'ekwa-before-after-gallery'); ?></span>
                    </div>

                    <div class="ekwa-bag-color-field">
                        <label for="ekwa_bag_color_accent"><?php esc_html_e('Accent Color', 'ekwa-before-after-gallery'); ?></label>
                        <input type="text" name="ekwa_bag_color_accent" id="ekwa_bag_color_accent" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['color_accent']); ?>" data-default-color="#c9a87c">
                        <span class="description"><?php esc_html_e('Buttons, active states', 'ekwa-before-after-gallery'); ?></span>
                    </div>

                    <div class="ekwa-bag-color-field">
                        <label for="ekwa_bag_color_accent_dark"><?php esc_html_e('Accent Hover', 'ekwa-before-after-gallery'); ?></label>
                        <input type="text" name="ekwa_bag_color_accent_dark" id="ekwa_bag_color_accent_dark" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['color_accent_dark']); ?>" data-default-color="#b08d5b">
                        <span class="description"><?php esc_html_e('Hover state for accent', 'ekwa-before-after-gallery'); ?></span>
                    </div>

                    <div class="ekwa-bag-color-field">
                        <label for="ekwa_bag_color_border"><?php esc_html_e('Border Color', 'ekwa-before-after-gallery'); ?></label>
                        <input type="text" name="ekwa_bag_color_border" id="ekwa_bag_color_border" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['color_border']); ?>" data-default-color="#e8e4df">
                        <span class="description"><?php esc_html_e('Card borders, dividers', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-color-actions">
                    <button type="button" class="button" id="ekwa-bag-reset-colors"><?php esc_html_e('Reset to Defaults', 'ekwa-before-after-gallery'); ?></button>
                </div>

                <!-- Color Preview -->
                <div class="ekwa-bag-color-preview-section">
                    <h3><?php esc_html_e('Preview', 'ekwa-before-after-gallery'); ?></h3>
                    <div class="ekwa-bag-preview-box" id="ekwa-bag-color-preview">
                        <div class="preview-header">
                            <h4><?php esc_html_e('Gallery Title', 'ekwa-before-after-gallery'); ?></h4>
                            <p><?php esc_html_e('Browse our treatment results', 'ekwa-before-after-gallery'); ?></p>
                        </div>
                        <div class="preview-tags">
                            <span class="preview-tag"><?php esc_html_e('All', 'ekwa-before-after-gallery'); ?></span>
                            <span class="preview-tag active"><?php esc_html_e('Cosmetic', 'ekwa-before-after-gallery'); ?></span>
                            <span class="preview-tag"><?php esc_html_e('Restorative', 'ekwa-before-after-gallery'); ?></span>
                        </div>
                        <div class="preview-card">
                            <div class="preview-image"></div>
                            <div class="preview-content">
                                <h5><?php esc_html_e('Case Title', 'ekwa-before-after-gallery'); ?></h5>
                                <p><?php esc_html_e('Sample description text...', 'ekwa-before-after-gallery'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Gallery Tab -->
        <div class="ekwa-bag-tab-content" data-tab="gallery">
            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('Gallery Settings', 'ekwa-before-after-gallery'); ?></h2>

                <?php
                $card_design_options = array(
                    'stacked' => array(
                        'name' => __('Stacked', 'ekwa-before-after-gallery'),
                        'desc' => __('Before above, after below', 'ekwa-before-after-gallery'),
                    ),
                    'side-by-side' => array(
                        'name' => __('Side by Side', 'ekwa-before-after-gallery'),
                        'desc' => __('Before and after next to each other', 'ekwa-before-after-gallery'),
                    ),
                    'slider' => array(
                        'name' => __('Comparison Slider', 'ekwa-before-after-gallery'),
                        'desc' => __('Drag the handle to wipe between the two', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'diagonal' => array(
                        'name' => __('Diagonal Split', 'ekwa-before-after-gallery'),
                        'desc' => __('Angled seam that opens up on hover', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'spotlight' => array(
                        'name' => __('Spotlight', 'ekwa-before-after-gallery'),
                        'desc' => __('Full-bleed after shot with an inset before', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'polaroid' => array(
                        'name' => __('Polaroid', 'ekwa-before-after-gallery'),
                        'desc' => __('Printed photo frame with a tilted stack', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'overlay' => array(
                        'name' => __('Overlay', 'ekwa-before-after-gallery'),
                        'desc' => __('Hover to cross-fade to the after image', 'ekwa-before-after-gallery'),
                    ),
                    'minimal' => array(
                        'name' => __('Minimal', 'ekwa-before-after-gallery'),
                        'desc' => __('Clean single image card', 'ekwa-before-after-gallery'),
                    ),
                    'masonry' => array(
                        'name' => __('Masonry', 'ekwa-before-after-gallery'),
                        'desc' => __('Variable-height layout (combined images only)', 'ekwa-before-after-gallery'),
                        'requires' => 'combined',
                    ),
                );
                ?>
                <div class="ekwa-bag-settings-row ekwa-bag-settings-row-stack">
                    <label><?php esc_html_e('Card Design', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <span class="description" style="margin-top:0;margin-bottom:14px;"><?php esc_html_e('Choose how each case is presented in the gallery grid. Masonry needs "Upload Before/After as Single Combined Image" turned on.', 'ekwa-before-after-gallery'); ?></span>
                        <div class="ekwa-bag-design-grid" id="ekwa-bag-design-grid">
                            <?php foreach ($card_design_options as $key => $option) : ?>
                            <label class="ekwa-bag-design-option<?php echo isset($option['requires']) ? ' requires-combined' : ''; ?>" data-design="<?php echo esc_attr($key); ?>"<?php echo isset($option['requires']) ? ' data-requires="' . esc_attr($option['requires']) . '"' : ''; ?>>
                                <input type="radio" name="ekwa_bag_card_design" value="<?php echo esc_attr($key); ?>" <?php checked($settings['card_design'], $key); ?>>
                                <span class="ekwa-bag-design-preview ekwa-bag-dp-<?php echo esc_attr($key); ?>" aria-hidden="true"><i></i><i></i><i></i></span>
                                <span class="ekwa-bag-design-name">
                                    <?php echo esc_html($option['name']); ?>
                                    <?php if (!empty($option['badge'])) : ?><em class="ekwa-bag-design-badge"><?php echo esc_html($option['badge']); ?></em><?php endif; ?>
                                </span>
                                <span class="ekwa-bag-design-desc"><?php echo esc_html($option['desc']); ?></span>
                                <span class="ekwa-bag-design-check dashicons dashicons-yes"></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <?php
                $filter_style_options = array(
                    'tags' => array(
                        'name' => __('Tag Pills', 'ekwa-before-after-gallery'),
                        'desc' => __('Rounded category buttons with counts', 'ekwa-before-after-gallery'),
                    ),
                    'dropdown' => array(
                        'name' => __('Select Box', 'ekwa-before-after-gallery'),
                        'desc' => __('Category and refine dropdowns in a filter bar', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'tabs' => array(
                        'name' => __('Underlined Tabs', 'ekwa-before-after-gallery'),
                        'desc' => __('Flat tab bar with an accent underline', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'sidebar' => array(
                        'name' => __('Sidebar', 'ekwa-before-after-gallery'),
                        'desc' => __('Sticky vertical list beside the grid', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                );
                ?>
                <div class="ekwa-bag-settings-row ekwa-bag-settings-row-stack">
                    <label><?php esc_html_e('Category Filter Style', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <span class="description" style="margin-top:0;margin-bottom:14px;"><?php esc_html_e('How visitors pick a category on desktop. The mobile setting below still applies on small screens.', 'ekwa-before-after-gallery'); ?></span>
                        <div class="ekwa-bag-design-grid ekwa-bag-design-grid-filters">
                            <?php foreach ($filter_style_options as $key => $option) : ?>
                            <label class="ekwa-bag-design-option" data-filter="<?php echo esc_attr($key); ?>">
                                <input type="radio" name="ekwa_bag_filter_style" value="<?php echo esc_attr($key); ?>" <?php checked($settings['filter_style'], $key); ?>>
                                <span class="ekwa-bag-design-preview ekwa-bag-fp-<?php echo esc_attr($key); ?>" aria-hidden="true"><i></i><i></i><i></i></span>
                                <span class="ekwa-bag-design-name">
                                    <?php echo esc_html($option['name']); ?>
                                    <?php if (!empty($option['badge'])) : ?><em class="ekwa-bag-design-badge"><?php echo esc_html($option['badge']); ?></em><?php endif; ?>
                                </span>
                                <span class="ekwa-bag-design-desc"><?php echo esc_html($option['desc']); ?></span>
                                <span class="ekwa-bag-design-check dashicons dashicons-yes"></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <?php
                $modal_layout_options = array(
                    'classic' => array(
                        'name' => __('Classic', 'ekwa-before-after-gallery'),
                        'desc' => __('Header, image, description and footer in one column', 'ekwa-before-after-gallery'),
                    ),
                    'split' => array(
                        'name' => __('Split Panel', 'ekwa-before-after-gallery'),
                        'desc' => __('Image fills the left, details and navigation on the right', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'immersive' => array(
                        'name' => __('Immersive', 'ekwa-before-after-gallery'),
                        'desc' => __('Full screen: photo on a dark stage, details panel on the right', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'lightbox' => array(
                        'name' => __('Full-Screen Lightbox', 'ekwa-before-after-gallery'),
                        'desc' => __('Edge-to-edge image on a dark screen, arrows at the sides', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'studio' => array(
                        'name' => __('Studio', 'ekwa-before-after-gallery'),
                        'desc' => __('Full-screen lightbox on your light background colour', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                    'framed' => array(
                        'name' => __('Framed', 'ekwa-before-after-gallery'),
                        'desc' => __('Photo in a white print border, caption underneath', 'ekwa-before-after-gallery'),
                        'badge' => __('New', 'ekwa-before-after-gallery'),
                    ),
                );
                ?>
                <div class="ekwa-bag-settings-row ekwa-bag-settings-row-stack">
                    <label><?php esc_html_e('Case Popup Layout', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <span class="description" style="margin-top:0;margin-bottom:14px;"><?php esc_html_e('How a case opens when a visitor clicks a card, in the gallery and in the category carousel. Every layout except Classic gives the photo most of the screen. On phones, Split Panel and Immersive fall back to the Classic stack.', 'ekwa-before-after-gallery'); ?></span>
                        <div class="ekwa-bag-design-grid ekwa-bag-design-grid-filters">
                            <?php foreach ($modal_layout_options as $key => $option) : ?>
                            <label class="ekwa-bag-design-option" data-modal-layout="<?php echo esc_attr($key); ?>">
                                <input type="radio" name="ekwa_bag_modal_layout" value="<?php echo esc_attr($key); ?>" <?php checked($settings['modal_layout'], $key); ?>>
                                <span class="ekwa-bag-design-preview ekwa-bag-mp-<?php echo esc_attr($key); ?>" aria-hidden="true"><i></i><i></i><i></i></span>
                                <span class="ekwa-bag-design-name">
                                    <?php echo esc_html($option['name']); ?>
                                    <?php if (!empty($option['badge'])) : ?><em class="ekwa-bag-design-badge"><?php echo esc_html($option['badge']); ?></em><?php endif; ?>
                                </span>
                                <span class="ekwa-bag-design-desc"><?php echo esc_html($option['desc']); ?></span>
                                <span class="ekwa-bag-design-check dashicons dashicons-yes"></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label for="ekwa_bag_cards_per_row"><?php esc_html_e('Cards Per Row', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <input type="number" name="ekwa_bag_cards_per_row" id="ekwa_bag_cards_per_row" value="<?php echo esc_attr($settings['cards_per_row']); ?>" min="1" max="6">
                        <span class="description"><?php esc_html_e('Number of cards to display per row (1-6)', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Before/After Image Upload', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_pair_as_one_image" id="ekwa_bag_pair_as_one_image" value="1" <?php checked($settings['pair_as_one_image'], 1); ?>>
                            <?php esc_html_e('Upload Before/After as Single Combined Image', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('When enabled, you can upload one image containing both before and after photos side-by-side, instead of uploading them separately.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row ekwa-bag-combined-layout-row">
                    <label for="ekwa_bag_combined_layout"><?php esc_html_e('Combined Image Layout', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <select name="ekwa_bag_combined_layout" id="ekwa_bag_combined_layout" class="ekwa-bag-select">
                            <option value="auto" <?php selected($settings['combined_layout'], 'auto'); ?>><?php esc_html_e('Detect automatically from the image shape (default)', 'ekwa-before-after-gallery'); ?></option>
                            <option value="horizontal" <?php selected($settings['combined_layout'], 'horizontal'); ?>><?php esc_html_e('Side by side — Before left, After right', 'ekwa-before-after-gallery'); ?></option>
                            <option value="vertical" <?php selected($settings['combined_layout'], 'vertical'); ?>><?php esc_html_e('Stacked — Before top, After bottom', 'ekwa-before-after-gallery'); ?></option>
                        </select>
                        <span class="description"><?php esc_html_e('Where the Before/After labels sit on a combined image. "Automatically" reads each image: a wide image is treated as side by side, a tall one as stacked. Any case can override this on its own edit screen.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Image Labels', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_show_before_after_labels" value="1" <?php checked($settings['show_before_after_labels'], 1); ?>>
                            <?php esc_html_e('Show Before/After Labels', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('Display "Before" and "After" labels on images in both gallery cards and modal view.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label for="ekwa_bag_label_position"><?php esc_html_e('Label Position', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <select name="ekwa_bag_label_position" id="ekwa_bag_label_position" class="ekwa-bag-select">
                            <option value="top-left" <?php selected($settings['label_position'], 'top-left'); ?>><?php esc_html_e('Overlay - Top Left (default)', 'ekwa-before-after-gallery'); ?></option>
                            <option value="top-right" <?php selected($settings['label_position'], 'top-right'); ?>><?php esc_html_e('Overlay - Top Right', 'ekwa-before-after-gallery'); ?></option>
                            <option value="bottom-left" <?php selected($settings['label_position'], 'bottom-left'); ?>><?php esc_html_e('Overlay - Bottom Left', 'ekwa-before-after-gallery'); ?></option>
                            <option value="bottom-right" <?php selected($settings['label_position'], 'bottom-right'); ?>><?php esc_html_e('Overlay - Bottom Right', 'ekwa-before-after-gallery'); ?></option>
                            <option value="above" <?php selected($settings['label_position'], 'above'); ?>><?php esc_html_e('Above Image (outside)', 'ekwa-before-after-gallery'); ?></option>
                            <option value="below" <?php selected($settings['label_position'], 'below'); ?>><?php esc_html_e('Below Image (outside)', 'ekwa-before-after-gallery'); ?></option>
                        </select>
                        <span class="description"><?php esc_html_e('Where to display "Before" and "After" labels on gallery cards. Choose "Above" or "Below" to move them outside the image.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Case Title', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_show_case_title" value="1" <?php checked($settings['show_case_title'], 1); ?>>
                            <?php esc_html_e('Show Case Title', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('Display the case title on gallery cards and in the modal view.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Case Description', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_show_card_description" value="1" <?php checked($settings['show_card_description'], 1); ?>>
                            <?php esc_html_e('Show Description on Cards', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('Turn this off to keep descriptions out of the cards and show them only in the modal, so cases without a description stay compact. Cards always size to their own content, so one long description no longer stretches the cards beside it.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Gallery Background', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_transparent_bg" value="1" <?php checked($settings['transparent_bg'], 1); ?>>
                            <?php esc_html_e('Transparent background', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('The gallery blends into the page instead of sitting on a tinted panel, and the outer gutters are dropped so it lines up with your theme content. Untick to bring back the Background Color set in the Colors tab.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label for="ekwa_bag_mobile_filter_style"><?php esc_html_e('Mobile Category Filter', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <select name="ekwa_bag_mobile_filter_style" id="ekwa_bag_mobile_filter_style" class="ekwa-bag-select">
                            <option value="dropdown" <?php selected($settings['mobile_filter_style'], 'dropdown'); ?>><?php esc_html_e('Dropdown - Native select on mobile (recommended)', 'ekwa-before-after-gallery'); ?></option>
                            <option value="scroll" <?php selected($settings['mobile_filter_style'], 'scroll'); ?>><?php esc_html_e('Horizontal Scroll - Single row, swipe to scroll', 'ekwa-before-after-gallery'); ?></option>
                            <option value="compact" <?php selected($settings['mobile_filter_style'], 'compact'); ?>><?php esc_html_e('Compact Pills - 2 per row, smaller buttons', 'ekwa-before-after-gallery'); ?></option>
                            <option value="wrap" <?php selected($settings['mobile_filter_style'], 'wrap'); ?>><?php esc_html_e('Stacked - Each tag on its own line (current)', 'ekwa-before-after-gallery'); ?></option>
                        </select>
                        <span class="description"><?php esc_html_e('How the category filter appears on mobile devices. Applies at screen widths of 600px or less.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Carousel Tab -->
        <div class="ekwa-bag-tab-content" data-tab="carousel">
            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('Category Carousel Settings', 'ekwa-before-after-gallery'); ?></h2>
                <p class="description"><?php esc_html_e('Configure the category carousel defaults and build your shortcode.', 'ekwa-before-after-gallery'); ?></p>

                <!-- Shortcode Builder -->
                <?php
                $all_categories = get_terms(array(
                    'taxonomy'   => 'ekwa_bag_category',
                    'hide_empty' => false,
                ));
                if (is_wp_error($all_categories)) {
                    $all_categories = array();
                }
                ?>
                <div class="ekwa-bag-shortcode-builder-section">
                    <h3 style="margin-top: 0; margin-bottom: 5px;"><?php esc_html_e('Shortcode Builder', 'ekwa-before-after-gallery'); ?></h3>
                    <p class="description" style="margin-bottom: 15px;"><?php esc_html_e('Build your carousel shortcode. If no category is selected, it auto-detects from the page slug.', 'ekwa-before-after-gallery'); ?></p>

                    <div class="ekwa-bag-shortcode-builder">
                        <!-- Row 1: Category + Limits -->
                        <div class="ekwa-bag-builder-group">
                            <h4 class="ekwa-bag-builder-group-title"><span class="dashicons dashicons-category"></span> <?php esc_html_e('Content', 'ekwa-before-after-gallery'); ?></h4>
                            <div class="ekwa-bag-builder-row">
                                <div class="ekwa-bag-builder-field ekwa-bag-builder-field-wide">
                                    <label for="ekwa-sc-category"><?php esc_html_e('Category', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-category">
                                        <option value=""><?php esc_html_e('Auto-detect from page slug', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="all"><?php esc_html_e('All (show category filter tabs)', 'ekwa-before-after-gallery'); ?></option>
                                        <?php foreach ($all_categories as $cat) : ?>
                                            <option value="<?php echo esc_attr($cat->slug); ?>">
                                                <?php echo esc_html($cat->name); ?>
                                                <?php if ($cat->parent) : ?>
                                                    <?php
                                                    $parent = get_term($cat->parent, 'ekwa_bag_category');
                                                    if ($parent && !is_wp_error($parent)) {
                                                        echo ' (' . esc_html($parent->name) . ')';
                                                    }
                                                    ?>
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="ekwa-bag-builder-field">
                                    <label for="ekwa-sc-limit"><?php esc_html_e('Max Items', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-limit">
                                        <option value=""><?php esc_html_e('All', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="3">3</option>
                                        <option value="5">5</option>
                                        <option value="8">8</option>
                                        <option value="10">10</option>
                                        <option value="15">15</option>
                                        <option value="20">20</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Responsive slides per view -->
                        <div class="ekwa-bag-builder-group">
                            <h4 class="ekwa-bag-builder-group-title"><span class="dashicons dashicons-desktop"></span> <?php esc_html_e('Slides Per View', 'ekwa-before-after-gallery'); ?></h4>
                            <div class="ekwa-bag-builder-row ekwa-bag-builder-row-3">
                                <div class="ekwa-bag-builder-field">
                                    <label for="ekwa-sc-perpage"><?php esc_html_e('Desktop', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-perpage">
                                        <option value=""><?php esc_html_e('Default', 'ekwa-before-after-gallery'); ?></option>
                                        <?php for ($i = 1; $i <= 6; $i++) : ?>
                                            <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="ekwa-bag-builder-field">
                                    <label for="ekwa-sc-perpage-tablet"><?php esc_html_e('Tablet', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-perpage-tablet">
                                        <option value=""><?php esc_html_e('Default', 'ekwa-before-after-gallery'); ?></option>
                                        <?php for ($i = 1; $i <= 4; $i++) : ?>
                                            <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="ekwa-bag-builder-field">
                                    <label for="ekwa-sc-perpage-mobile"><?php esc_html_e('Mobile', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-perpage-mobile">
                                        <option value=""><?php esc_html_e('Default', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="1">1</option>
                                        <option value="2">2</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Row 3: Controls -->
                        <div class="ekwa-bag-builder-group">
                            <h4 class="ekwa-bag-builder-group-title"><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e('Controls', 'ekwa-before-after-gallery'); ?></h4>
                            <div class="ekwa-bag-builder-row ekwa-bag-builder-row-3">
                                <div class="ekwa-bag-builder-field">
                                    <label for="ekwa-sc-arrows"><?php esc_html_e('Arrows', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-arrows">
                                        <option value=""><?php esc_html_e('Default', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="yes"><?php esc_html_e('Yes', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="no"><?php esc_html_e('No', 'ekwa-before-after-gallery'); ?></option>
                                    </select>
                                </div>
                                <div class="ekwa-bag-builder-field">
                                    <label for="ekwa-sc-dots"><?php esc_html_e('Dots', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-dots">
                                        <option value=""><?php esc_html_e('Default', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="yes"><?php esc_html_e('Yes', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="no"><?php esc_html_e('No', 'ekwa-before-after-gallery'); ?></option>
                                    </select>
                                </div>
                                <div class="ekwa-bag-builder-field">
                                    <label for="ekwa-sc-autoplay"><?php esc_html_e('Autoplay', 'ekwa-before-after-gallery'); ?></label>
                                    <select id="ekwa-sc-autoplay">
                                        <option value=""><?php esc_html_e('Default', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="yes"><?php esc_html_e('Yes', 'ekwa-before-after-gallery'); ?></option>
                                        <option value="no"><?php esc_html_e('No', 'ekwa-before-after-gallery'); ?></option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="ekwa-bag-shortcode-box" style="margin-top: 15px;">
                            <code id="ekwa-sc-output">[ekwa_category_carousel]</code>
                            <button type="button" class="ekwa-bag-copy-btn"><?php esc_html_e('Copy', 'ekwa-before-after-gallery'); ?></button>
                        </div>
                    </div>
                </div>

                <hr style="margin: 30px 0;">

                <?php
                $carousel = isset($settings['carousel']) ? $settings['carousel'] : array();
                $carousel = wp_parse_args($carousel, array(
                    'per_page_desktop' => 3,
                    'per_page_tablet'  => 2,
                    'per_page_mobile'  => 1,
                    'show_arrows'      => 1,
                    'show_dots'        => 1,
                    'autoplay'         => 0,
                    'autoplay_speed'   => 5000,
                    'show_title'       => 1,
                    'title_text'       => 'Before & After Results',
                    'custom_card_template_enabled' => 0,
                    'custom_card_template' => '',
                ));
                ?>

                <h3 style="margin-top: 10px; margin-bottom: 5px;"><?php esc_html_e('Responsive Slides Per View', 'ekwa-before-after-gallery'); ?></h3>
                <p class="description" style="margin-bottom: 15px;"><?php esc_html_e('Set how many slides to show at each breakpoint, similar to Owl Carousel responsive options.', 'ekwa-before-after-gallery'); ?></p>

                <div class="ekwa-bag-responsive-grid">
                    <div class="ekwa-bag-responsive-col">
                        <div class="ekwa-bag-responsive-icon"><span class="dashicons dashicons-desktop"></span></div>
                        <label for="ekwa_bag_carousel_per_page_desktop"><?php esc_html_e('Desktop', 'ekwa-before-after-gallery'); ?></label>
                        <span class="description"><?php esc_html_e('≥ 1025px', 'ekwa-before-after-gallery'); ?></span>
                        <input type="number" name="ekwa_bag_carousel_per_page_desktop" id="ekwa_bag_carousel_per_page_desktop" value="<?php echo esc_attr($carousel['per_page_desktop']); ?>" min="1" max="6">
                    </div>
                    <div class="ekwa-bag-responsive-col">
                        <div class="ekwa-bag-responsive-icon"><span class="dashicons dashicons-tablet"></span></div>
                        <label for="ekwa_bag_carousel_per_page_tablet"><?php esc_html_e('Tablet', 'ekwa-before-after-gallery'); ?></label>
                        <span class="description"><?php esc_html_e('601px – 1024px', 'ekwa-before-after-gallery'); ?></span>
                        <input type="number" name="ekwa_bag_carousel_per_page_tablet" id="ekwa_bag_carousel_per_page_tablet" value="<?php echo esc_attr($carousel['per_page_tablet']); ?>" min="1" max="4">
                    </div>
                    <div class="ekwa-bag-responsive-col">
                        <div class="ekwa-bag-responsive-icon"><span class="dashicons dashicons-smartphone"></span></div>
                        <label for="ekwa_bag_carousel_per_page_mobile"><?php esc_html_e('Mobile', 'ekwa-before-after-gallery'); ?></label>
                        <span class="description"><?php esc_html_e('≤ 600px', 'ekwa-before-after-gallery'); ?></span>
                        <input type="number" name="ekwa_bag_carousel_per_page_mobile" id="ekwa_bag_carousel_per_page_mobile" value="<?php echo esc_attr($carousel['per_page_mobile']); ?>" min="1" max="2">
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Show Arrows', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_carousel_show_arrows" value="1" <?php checked($carousel['show_arrows'], 1); ?>>
                            <?php esc_html_e('Show navigation arrows', 'ekwa-before-after-gallery'); ?>
                        </label>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Show Dots', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_carousel_show_dots" value="1" <?php checked($carousel['show_dots'], 1); ?>>
                            <?php esc_html_e('Show dot indicators', 'ekwa-before-after-gallery'); ?>
                        </label>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Autoplay', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_carousel_autoplay" value="1" <?php checked($carousel['autoplay'], 1); ?>>
                            <?php esc_html_e('Automatically advance slides', 'ekwa-before-after-gallery'); ?>
                        </label>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label for="ekwa_bag_carousel_autoplay_speed"><?php esc_html_e('Autoplay Speed', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <input type="number" name="ekwa_bag_carousel_autoplay_speed" id="ekwa_bag_carousel_autoplay_speed" value="<?php echo esc_attr($carousel['autoplay_speed']); ?>" min="1000" max="15000" step="500">
                        <span class="description"><?php esc_html_e('Time between slides in milliseconds (e.g., 5000 = 5 seconds)', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Show Title', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_carousel_show_title" value="1" <?php checked($carousel['show_title'], 1); ?>>
                            <?php esc_html_e('Display a heading above the carousel', 'ekwa-before-after-gallery'); ?>
                        </label>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label for="ekwa_bag_carousel_title_text"><?php esc_html_e('Carousel Title Text', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <input type="text" name="ekwa_bag_carousel_title_text" id="ekwa_bag_carousel_title_text" value="<?php echo esc_attr($carousel['title_text']); ?>" class="regular-text">
                        <span class="description"><?php esc_html_e('The heading text shown above the carousel.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <hr style="margin: 30px 0;">

                <h3 style="margin-top: 0; margin-bottom: 5px;"><?php esc_html_e('Custom Card Template', 'ekwa-before-after-gallery'); ?></h3>
                <p class="description" style="margin-bottom: 15px;"><?php esc_html_e('Use a custom HTML template for carousel cards. When disabled, the default card design is used.', 'ekwa-before-after-gallery'); ?></p>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Enable Custom Template', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_carousel_custom_card_template_enabled" id="ekwa_bag_carousel_custom_card_template_enabled" value="1" <?php checked(isset($carousel['custom_card_template_enabled']) ? $carousel['custom_card_template_enabled'] : 0, 1); ?>>
                            <?php esc_html_e('Use custom HTML for carousel cards', 'ekwa-before-after-gallery'); ?>
                        </label>
                    </div>
                </div>

                <div class="ekwa-bag-custom-template-section" id="ekwa-bag-custom-template-section">
                    <div class="ekwa-bag-settings-row">
                        <label for="ekwa_bag_carousel_custom_card_template"><?php esc_html_e('Card HTML Template', 'ekwa-before-after-gallery'); ?></label>
                        <div class="ekwa-bag-field">
                            <div class="ekwa-bag-template-editor-wrap" id="ekwa-bag-template-editor-wrap">
                                <textarea name="ekwa_bag_carousel_custom_card_template" id="ekwa_bag_carousel_custom_card_template" rows="12" class="large-text code"><?php echo esc_textarea(isset($carousel['custom_card_template']) ? $carousel['custom_card_template'] : ''); ?></textarea>
                            </div>
                            <div id="ekwa-bag-template-errors" class="ekwa-bag-template-errors" style="display:none;"></div>
                            <span class="description"><?php esc_html_e('The outer wrapper .ekwa-bag-carousel-slide is added automatically. Write only the inner HTML.', 'ekwa-before-after-gallery'); ?></span>
                        </div>
                    </div>

                    <div class="ekwa-bag-template-tags-ref">
                        <h4><?php esc_html_e('Available Template Tags', 'ekwa-before-after-gallery'); ?></h4>
                        <table class="ekwa-bag-template-tags-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Tag', 'ekwa-before-after-gallery'); ?></th>
                                    <th><?php esc_html_e('Description', 'ekwa-before-after-gallery'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><code>{{before_image}}</code></td>
                                    <td><?php esc_html_e('Before image <img> tag (separate mode)', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{after_image}}</code></td>
                                    <td><?php esc_html_e('After image <img> tag (separate mode)', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{combined_image}}</code></td>
                                    <td><?php esc_html_e('Combined before/after <img> tag (single image mode)', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{before_image_url}}</code></td>
                                    <td><?php esc_html_e('Before image URL only', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{after_image_url}}</code></td>
                                    <td><?php esc_html_e('After image URL only', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{combined_image_url}}</code></td>
                                    <td><?php esc_html_e('Combined image URL only', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{title}}</code></td>
                                    <td><?php esc_html_e('Case title', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{description}}</code></td>
                                    <td><?php esc_html_e('Case description', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{view_count}}</code></td>
                                    <td><?php esc_html_e('Number of before/after sets (views)', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{category}}</code></td>
                                    <td><?php esc_html_e('Main category name', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                                <tr>
                                    <td><code>{{subcategory}}</code></td>
                                    <td><?php esc_html_e('Subcategory name', 'ekwa-before-after-gallery'); ?></td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="ekwa-bag-template-examples">
                            <h4><?php esc_html_e('Examples', 'ekwa-before-after-gallery'); ?></h4>
                            <p class="description"><?php esc_html_e('Combined image mode:', 'ekwa-before-after-gallery'); ?></p>
                            <pre class="ekwa-bag-template-example-code">&lt;div class="my-card"&gt;
  {{combined_image}}
  &lt;h3&gt;{{title}}&lt;/h3&gt;
  &lt;span&gt;{{view_count}} views&lt;/span&gt;
&lt;/div&gt;</pre>
                            <p class="description"><?php esc_html_e('Separate before/after:', 'ekwa-before-after-gallery'); ?></p>
                            <pre class="ekwa-bag-template-example-code">&lt;div class="my-card"&gt;
  &lt;div class="images"&gt;
    {{before_image}}
    {{after_image}}
  &lt;/div&gt;
  &lt;h3&gt;{{title}}&lt;/h3&gt;
  &lt;span&gt;{{view_count}} views&lt;/span&gt;
&lt;/div&gt;</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Performance Tab -->
        <div class="ekwa-bag-tab-content" data-tab="performance">
            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('Performance', 'ekwa-before-after-gallery'); ?></h2>
                <p class="description"><?php esc_html_e('Controls how the gallery assets reach the browser. Every option here is off by default, so nothing changes until you switch it on.', 'ekwa-before-after-gallery'); ?></p>

                <div class="ekwa-bag-perf-note">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <div>
                        <strong><?php esc_html_e('Already handled for you', 'ekwa-before-after-gallery'); ?></strong>
                        <p><?php esc_html_e('The gallery CSS and JavaScript are only queued on pages that actually contain [ekwa_gallery] or [ekwa_category_carousel]. Every other page on the site loads nothing from this plugin.', 'ekwa-before-after-gallery'); ?></p>
                        <p><?php esc_html_e('No webfonts or icon fonts are requested either: the gallery inherits your theme typography and uses the Font Awesome your theme already loads.', 'ekwa-before-after-gallery'); ?></p>
                        <p><?php
                            printf(
                                /* translators: %s: filter name */
                                esc_html__('If a page builder stores your content outside post_content, hook the %s filter to force the assets on.', 'ekwa-before-after-gallery'),
                                '<code>ekwa_bag_load_assets</code>'
                            );
                        ?></p>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Inline CSS', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_perf_inline_css" value="1" <?php checked($settings['perf_inline_css'], 1); ?>>
                            <?php esc_html_e('Print the gallery stylesheet inline instead of loading a file', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('Removes a render-blocking request, at the cost of a larger HTML document that browsers cannot cache separately. Worth it when the gallery page is not one of your most repeat-visited pages. The script is handled by the option below.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Delay JavaScript', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_perf_defer_js" value="1" <?php checked($settings['perf_defer_js'], 1); ?>>
                            <?php esc_html_e('Load the gallery script on the first user interaction', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('The script is fetched after the first mouse move, scroll, click, tap, key press or wheel event, keeping it out of the initial page load entirely. A gallery that is already inside the viewport when the page loads starts immediately, so an above-the-fold gallery never sits empty waiting for input.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row">
                    <label for="ekwa_bag_perf_lazyload"><?php esc_html_e('Image Lazy Loading', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <select name="ekwa_bag_perf_lazyload" id="ekwa_bag_perf_lazyload" class="ekwa-bag-select">
                            <option value="native" <?php selected($settings['perf_lazyload'], 'native'); ?>><?php esc_html_e('Native browser lazy loading (default)', 'ekwa-before-after-gallery'); ?></option>
                            <option value="lazysizes" <?php selected($settings['perf_lazyload'], 'lazysizes'); ?>><?php esc_html_e('lazysizes markup (class="lazyload" + data-src)', 'ekwa-before-after-gallery'); ?></option>
                            <option value="none" <?php selected($settings['perf_lazyload'], 'none'); ?>><?php esc_html_e('Off - load every image immediately', 'ekwa-before-after-gallery'); ?></option>
                        </select>
                        <span class="description"><?php esc_html_e('Choose lazysizes if your theme already ships the lazysizes library, so gallery images go through the same loader as the rest of the site. Applies to gallery cards; carousel slides always load normally.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-settings-row ekwa-bag-lazysizes-row">
                    <label><?php esc_html_e('lazysizes Fallback', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-checkbox">
                            <input type="checkbox" name="ekwa_bag_perf_lazysizes_fallback" value="1" <?php checked($settings['perf_lazysizes_fallback'], 1); ?>>
                            <?php esc_html_e('Load a loader when the theme has no lazysizes', 'ekwa-before-after-gallery'); ?>
                        </label>
                        <span class="description"><?php esc_html_e('Adds a small IntersectionObserver loader (about 1 KB, inlined) that reads the same class="lazyload" + data-src markup. It checks for window.lazySizes first and does nothing when your theme already provides it, so the two never run twice over the same image.', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

            </div>
        </div>

        <!-- Watermark Tab -->
        <div class="ekwa-bag-tab-content" data-tab="watermark">
            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('Watermark Settings', 'ekwa-before-after-gallery'); ?></h2>
                
                <?php if (!$image_library): ?>
                <div class="ekwa-bag-warning-box">
                    <span class="dashicons dashicons-warning"></span>
                    <p><?php esc_html_e('Watermark functionality requires either GD Library or Imagick PHP extension. Please contact your hosting provider to enable one of these extensions.', 'ekwa-before-after-gallery'); ?></p>
                </div>
                <?php endif; ?>

                <div class="ekwa-bag-settings-row">
                    <label><?php esc_html_e('Enable Watermark', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <label class="ekwa-bag-toggle">
                            <input type="checkbox" name="ekwa_bag_watermark_enabled" id="ekwa_bag_watermark_enabled" value="1" <?php checked($settings['watermark_enabled'], 1); ?> <?php disabled(!$image_library); ?>>
                            <span class="ekwa-bag-toggle-slider"></span>
                        </label>
                        <span class="description"><?php esc_html_e('Apply watermark to gallery images', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>

                <div class="ekwa-bag-watermark-options" id="ekwa-bag-watermark-options">
                    <div class="ekwa-bag-settings-row">
                        <label><?php esc_html_e('Watermark Type', 'ekwa-before-after-gallery'); ?></label>
                        <div class="ekwa-bag-field">
                            <div class="ekwa-bag-radio-group">
                                <label class="ekwa-bag-radio">
                                    <input type="radio" name="ekwa_bag_watermark_type" value="text" <?php checked($settings['watermark_type'], 'text'); ?>>
                                    <span><?php esc_html_e('Text Watermark', 'ekwa-before-after-gallery'); ?></span>
                                </label>
                                <label class="ekwa-bag-radio">
                                    <input type="radio" name="ekwa_bag_watermark_type" value="image" <?php checked($settings['watermark_type'], 'image'); ?>>
                                    <span><?php esc_html_e('Image/Logo Watermark', 'ekwa-before-after-gallery'); ?></span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Text Watermark Options -->
                    <div class="ekwa-bag-watermark-type-options" id="ekwa-bag-text-options">
                        <div class="ekwa-bag-settings-row">
                            <label for="ekwa_bag_watermark_text"><?php esc_html_e('Watermark Text', 'ekwa-before-after-gallery'); ?></label>
                            <div class="ekwa-bag-field">
                                <input type="text" name="ekwa_bag_watermark_text" id="ekwa_bag_watermark_text" value="<?php echo esc_attr($settings['watermark_text']); ?>" placeholder="<?php esc_attr_e('© Your Practice Name', 'ekwa-before-after-gallery'); ?>">
                            </div>
                        </div>

                        <div class="ekwa-bag-settings-row">
                            <label for="ekwa_bag_watermark_color"><?php esc_html_e('Text Color', 'ekwa-before-after-gallery'); ?></label>
                            <div class="ekwa-bag-field">
                                <input type="text" name="ekwa_bag_watermark_color" id="ekwa_bag_watermark_color" class="ekwa-bag-color-picker" value="<?php echo esc_attr($settings['watermark_color']); ?>" data-default-color="#ffffff">
                            </div>
                        </div>

                        <div class="ekwa-bag-settings-row">
                            <label for="ekwa_bag_watermark_size"><?php esc_html_e('Font Size', 'ekwa-before-after-gallery'); ?></label>
                            <div class="ekwa-bag-field">
                                <input type="number" name="ekwa_bag_watermark_size" id="ekwa_bag_watermark_size" value="<?php echo esc_attr($settings['watermark_size']); ?>" min="8" max="72">
                                <span class="description"><?php esc_html_e('Size in pixels', 'ekwa-before-after-gallery'); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Image Watermark Options -->
                    <div class="ekwa-bag-watermark-type-options" id="ekwa-bag-image-options" style="display: none;">
                        <div class="ekwa-bag-settings-row">
                            <label><?php esc_html_e('Watermark Image', 'ekwa-before-after-gallery'); ?></label>
                            <div class="ekwa-bag-field">
                                <div class="ekwa-bag-watermark-image-field">
                                    <div class="ekwa-bag-watermark-preview" id="ekwa-bag-watermark-preview">
                                        <?php if ($watermark_image_url): ?>
                                            <img src="<?php echo esc_url($watermark_image_url); ?>" alt="Watermark">
                                        <?php else: ?>
                                            <span class="no-image"><?php esc_html_e('No image selected', 'ekwa-before-after-gallery'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <input type="hidden" name="ekwa_bag_watermark_image" id="ekwa_bag_watermark_image" value="<?php echo esc_attr($settings['watermark_image']); ?>">
                                    <div class="ekwa-bag-watermark-buttons">
                                        <button type="button" class="button" id="ekwa-bag-select-watermark"><?php esc_html_e('Select Image', 'ekwa-before-after-gallery'); ?></button>
                                        <button type="button" class="button" id="ekwa-bag-remove-watermark"><?php esc_html_e('Remove', 'ekwa-before-after-gallery'); ?></button>
                                    </div>
                                </div>
                                <span class="description"><?php esc_html_e('Use a PNG with transparent background for best results.', 'ekwa-before-after-gallery'); ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Common Watermark Options -->
                    <div class="ekwa-bag-settings-row">
                        <label><?php esc_html_e('Position', 'ekwa-before-after-gallery'); ?></label>
                        <div class="ekwa-bag-field">
                            <div class="ekwa-bag-position-grid">
                                <?php
                                $positions = array(
                                    'top-left'     => __('Top Left', 'ekwa-before-after-gallery'),
                                    'top-center'   => __('Top Center', 'ekwa-before-after-gallery'),
                                    'top-right'    => __('Top Right', 'ekwa-before-after-gallery'),
                                    'middle-left'  => __('Middle Left', 'ekwa-before-after-gallery'),
                                    'middle-center'=> __('Center', 'ekwa-before-after-gallery'),
                                    'middle-right' => __('Middle Right', 'ekwa-before-after-gallery'),
                                    'bottom-left'  => __('Bottom Left', 'ekwa-before-after-gallery'),
                                    'bottom-center'=> __('Bottom Center', 'ekwa-before-after-gallery'),
                                    'bottom-right' => __('Bottom Right', 'ekwa-before-after-gallery'),
                                );
                                foreach ($positions as $value => $label):
                                ?>
                                <label class="ekwa-bag-position-option <?php echo $settings['watermark_position'] === $value ? 'active' : ''; ?>">
                                    <input type="radio" name="ekwa_bag_watermark_position" value="<?php echo esc_attr($value); ?>" <?php checked($settings['watermark_position'], $value); ?>>
                                    <span class="position-dot"></span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="ekwa-bag-settings-row">
                        <label for="ekwa_bag_watermark_opacity"><?php esc_html_e('Opacity', 'ekwa-before-after-gallery'); ?></label>
                        <div class="ekwa-bag-field">
                            <div class="ekwa-bag-range-field">
                                <input type="range" name="ekwa_bag_watermark_opacity" id="ekwa_bag_watermark_opacity" value="<?php echo esc_attr($settings['watermark_opacity']); ?>" min="10" max="100">
                                <span class="range-value"><?php echo esc_html($settings['watermark_opacity']); ?>%</span>
                            </div>
                        </div>
                    </div>

                    <div class="ekwa-bag-settings-row">
                        <label for="ekwa_bag_watermark_padding"><?php esc_html_e('Padding', 'ekwa-before-after-gallery'); ?></label>
                        <div class="ekwa-bag-field">
                            <input type="number" name="ekwa_bag_watermark_padding" id="ekwa_bag_watermark_padding" value="<?php echo esc_attr($settings['watermark_padding']); ?>" min="0" max="100">
                            <span class="description"><?php esc_html_e('Distance from edge in pixels', 'ekwa-before-after-gallery'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tools Tab -->
        <div class="ekwa-bag-tab-content" data-tab="tools">
            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('Bulk Watermark Tool', 'ekwa-before-after-gallery'); ?></h2>
                <p class="description"><?php esc_html_e('Apply or remove watermarks from all gallery images at once. Original images are preserved and can be restored.', 'ekwa-before-after-gallery'); ?></p>

                <?php if (!$image_library): ?>
                <div class="ekwa-bag-warning-box">
                    <span class="dashicons dashicons-warning"></span>
                    <p><?php esc_html_e('Watermark tools require GD Library or Imagick PHP extension.', 'ekwa-before-after-gallery'); ?></p>
                </div>
                <?php else: ?>
                
                <div class="ekwa-bag-tool-box">
                    <div class="ekwa-bag-tool-info">
                        <h4><?php esc_html_e('Test Configuration', 'ekwa-before-after-gallery'); ?></h4>
                        <p><?php esc_html_e('Check if watermark settings are correctly configured.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                    <button type="button" class="button" id="ekwa-bag-test-watermark">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <?php esc_html_e('Test Config', 'ekwa-before-after-gallery'); ?>
                    </button>
                </div>
                <div id="ekwa-bag-test-result" class="ekwa-bag-test-result" style="display:none;"></div>
                
                <div class="ekwa-bag-tool-box">
                    <div class="ekwa-bag-tool-info">
                        <h4><?php esc_html_e('Apply Watermark to All Images', 'ekwa-before-after-gallery'); ?></h4>
                        <p><?php esc_html_e('This will create watermarked copies of all gallery images. Original images are preserved. Already watermarked images will be skipped.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                    <button type="button" class="button button-primary" id="ekwa-bag-bulk-watermark" <?php disabled(!$settings['watermark_enabled']); ?>>
                        <span class="dashicons dashicons-images-alt2"></span>
                        <?php esc_html_e('Apply Watermarks', 'ekwa-before-after-gallery'); ?>
                    </button>
                </div>
                
                <div class="ekwa-bag-tool-box">
                    <div class="ekwa-bag-tool-info">
                        <h4><?php esc_html_e('Clear & Reapply All Watermarks', 'ekwa-before-after-gallery'); ?></h4>
                        <p><?php esc_html_e('Remove all existing watermarks and reapply fresh. Use this if watermarks are not showing correctly.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                    <button type="button" class="button button-secondary" id="ekwa-bag-clear-reapply" <?php disabled(!$settings['watermark_enabled']); ?>>
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e('Clear & Reapply', 'ekwa-before-after-gallery'); ?>
                    </button>
                </div>

                <div class="ekwa-bag-tool-box">
                    <div class="ekwa-bag-tool-info">
                        <h4><?php esc_html_e('Remove All Watermarks', 'ekwa-before-after-gallery'); ?></h4>
                        <p><?php esc_html_e('Restore original images by removing watermarked versions.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                    <button type="button" class="button" id="ekwa-bag-remove-watermarks">
                        <span class="dashicons dashicons-undo"></span>
                        <?php esc_html_e('Remove Watermarks', 'ekwa-before-after-gallery'); ?>
                    </button>
                </div>

                <div class="ekwa-bag-progress-section" id="ekwa-bag-progress" style="display: none;">
                    <div class="ekwa-bag-progress-bar">
                        <div class="ekwa-bag-progress-fill"></div>
                    </div>
                    <div class="ekwa-bag-progress-text">
                        <span class="progress-status"><?php esc_html_e('Processing...', 'ekwa-before-after-gallery'); ?></span>
                        <span class="progress-count">0/0</span>
                    </div>
                </div>

                <?php endif; ?>
            </div>

            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('Import / Export', 'ekwa-before-after-gallery'); ?></h2>
                <p class="description"><?php esc_html_e('Export your gallery settings or import from another installation.', 'ekwa-before-after-gallery'); ?></p>

                <div class="ekwa-bag-tool-box">
                    <div class="ekwa-bag-tool-info">
                        <h4><?php esc_html_e('Export Settings', 'ekwa-before-after-gallery'); ?></h4>
                        <p><?php esc_html_e('Download your current settings as a JSON file.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                    <button type="button" class="button" id="ekwa-bag-export-settings">
                        <span class="dashicons dashicons-download"></span>
                        <?php esc_html_e('Export', 'ekwa-before-after-gallery'); ?>
                    </button>
                </div>

                <div class="ekwa-bag-tool-box">
                    <div class="ekwa-bag-tool-info">
                        <h4><?php esc_html_e('Import Settings', 'ekwa-before-after-gallery'); ?></h4>
                        <p><?php esc_html_e('Upload a previously exported settings file.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                    <input type="file" id="ekwa-bag-import-file" accept=".json" style="display: none;">
                    <button type="button" class="button" id="ekwa-bag-import-settings">
                        <span class="dashicons dashicons-upload"></span>
                        <?php esc_html_e('Import', 'ekwa-before-after-gallery'); ?>
                    </button>
                </div>
            </div>

            <div class="ekwa-bag-settings-section" id="ekwa-bag-updates">
                <h2><?php esc_html_e('Plugin Updates', 'ekwa-before-after-gallery'); ?></h2>
                <p class="description"><?php esc_html_e('Updates are fetched from GitHub. Without a token, GitHub allows only 60 requests an hour per server IP address, shared by every site on that server, which shows up as "GitHub API error ... HTTP status code: 403". A personal access token raises the limit to 5,000 an hour.', 'ekwa-before-after-gallery'); ?></p>

                <div class="ekwa-bag-settings-row">
                    <label for="ekwa_bag_github_token"><?php esc_html_e('GitHub Token', 'ekwa-before-after-gallery'); ?></label>
                    <div class="ekwa-bag-field">
                        <?php if ($github_token_constant) : ?>
                            <p class="ekwa-bag-token-status ekwa-bag-token-status-ok">
                                <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                                <?php
                                printf(
                                    /* translators: %s: constant name */
                                    esc_html__('Using the token defined in wp-config.php (%s). Remove the constant there to manage the token here instead.', 'ekwa-before-after-gallery'),
                                    '<code>EKWA_BAG_GITHUB_TOKEN</code>'
                                );
                                ?>
                            </p>
                        <?php else : ?>
                            <?php if ($saved_github_token !== '') : ?>
                                <p class="ekwa-bag-token-status ekwa-bag-token-status-ok">
                                    <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                                    <?php
                                    printf(
                                        /* translators: %s: last four characters of the token */
                                        esc_html__('A token is saved (ending in %s). Paste a new one below to replace it.', 'ekwa-before-after-gallery'),
                                        '<code>&hellip;' . esc_html(substr($saved_github_token, -4)) . '</code>'
                                    );
                                    ?>
                                </p>
                            <?php else : ?>
                                <p class="ekwa-bag-token-status">
                                    <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                                    <?php esc_html_e('No token saved - update checks use the anonymous limit.', 'ekwa-before-after-gallery'); ?>
                                </p>
                            <?php endif; ?>

                            <input type="password" name="ekwa_bag_github_token" id="ekwa_bag_github_token" class="regular-text" value="" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr($saved_github_token !== '' ? __('Leave empty to keep the saved token', 'ekwa-before-after-gallery') : 'github_pat_...'); ?>">

                            <?php if ($saved_github_token !== '') : ?>
                                <label class="ekwa-bag-checkbox" style="margin-top:8px;">
                                    <input type="checkbox" name="ekwa_bag_github_token_remove" value="1">
                                    <?php esc_html_e('Remove the saved token', 'ekwa-before-after-gallery'); ?>
                                </label>
                            <?php endif; ?>

                            <span class="description">
                                <?php
                                printf(
                                    /* translators: %s: link to GitHub's token page */
                                    esc_html__('Create one at %s: choose "Public repositories (read-only)" - no extra permissions are needed. Saved with the Save Settings button below. To set one token for many sites, add define(\'EKWA_BAG_GITHUB_TOKEN\', \'github_pat_...\'); to wp-config.php instead.', 'ekwa-before-after-gallery'),
                                    '<a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener noreferrer">github.com/settings/personal-access-tokens</a>'
                                );
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="ekwa-bag-tool-box">
                    <div class="ekwa-bag-tool-info">
                        <h4><?php esc_html_e('Test Connection', 'ekwa-before-after-gallery'); ?></h4>
                        <p><?php esc_html_e('Checks the token (the one typed above, or the active one) and shows how many GitHub requests this server has left.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                    <button type="button" class="button" id="ekwa-bag-test-github-token">
                        <span class="dashicons dashicons-cloud" aria-hidden="true"></span>
                        <?php esc_html_e('Test', 'ekwa-before-after-gallery'); ?>
                    </button>
                </div>
                <div id="ekwa-bag-github-test-result" class="ekwa-bag-test-result" style="display:none;" role="status"></div>

                <p class="description">
                    <?php
                    printf(
                        /* translators: %s: link to the Plugins screen */
                        esc_html__('After adding a token, use "Check for updates" under this plugin on the %s screen to retry straight away.', 'ekwa-before-after-gallery'),
                        '<a href="' . esc_url(admin_url('plugins.php')) . '">' . esc_html__('Plugins', 'ekwa-before-after-gallery') . '</a>'
                    );
                    ?>
                </p>
            </div>

            <div class="ekwa-bag-settings-section">
                <h2><?php esc_html_e('System Information', 'ekwa-before-after-gallery'); ?></h2>
                
                <table class="ekwa-bag-system-info">
                    <tr>
                        <th><?php esc_html_e('Plugin Version', 'ekwa-before-after-gallery'); ?></th>
                        <td><?php echo esc_html(EKWA_BAG_VERSION); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('WordPress Version', 'ekwa-before-after-gallery'); ?></th>
                        <td><?php echo esc_html(get_bloginfo('version')); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('PHP Version', 'ekwa-before-after-gallery'); ?></th>
                        <td><?php echo esc_html(PHP_VERSION); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('GD Library', 'ekwa-before-after-gallery'); ?></th>
                        <td>
                            <?php if ($has_gd): ?>
                                <span class="status-ok"><?php esc_html_e('Available', 'ekwa-before-after-gallery'); ?></span>
                                <?php
                                $gd_info = gd_info();
                                echo ' (' . esc_html($gd_info['GD Version'] ?? 'Unknown version') . ')';
                                ?>
                            <?php else: ?>
                                <span class="status-error"><?php esc_html_e('Not Available', 'ekwa-before-after-gallery'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Imagick', 'ekwa-before-after-gallery'); ?></th>
                        <td>
                            <?php if ($has_imagick): ?>
                                <span class="status-ok"><?php esc_html_e('Available', 'ekwa-before-after-gallery'); ?></span>
                                <?php
                                $imagick = new Imagick();
                                $version = $imagick->getVersion();
                                echo ' (' . esc_html($version['versionString'] ?? 'Unknown version') . ')';
                                ?>
                            <?php else: ?>
                                <span class="status-error"><?php esc_html_e('Not Available', 'ekwa-before-after-gallery'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Max Upload Size', 'ekwa-before-after-gallery'); ?></th>
                        <td><?php echo esc_html(size_format(wp_max_upload_size())); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Memory Limit', 'ekwa-before-after-gallery'); ?></th>
                        <td><?php echo esc_html(ini_get('memory_limit')); ?></td>
                    </tr>
                </table>
            </div>
        </div>

        <p class="submit">
            <input type="submit" name="ekwa_bag_save_settings" class="button button-primary" value="<?php esc_attr_e('Save Settings', 'ekwa-before-after-gallery'); ?>">
        </p>
    </form>
</div>

<script>
// Design pickers: keep an is-checked class in sync (fallback for browsers
// without :has() support) and gate the combined-image-only designs.
(function() {
    var options = document.querySelectorAll('.ekwa-bag-design-option');
    if (!options.length) return;

    function syncChecked() {
        Array.prototype.forEach.call(options, function(option) {
            var input = option.querySelector('input[type="radio"]');
            option.classList.toggle('is-checked', !!(input && input.checked));
        });
    }

    Array.prototype.forEach.call(options, function(option) {
        var input = option.querySelector('input[type="radio"]');
        if (input) {
            input.addEventListener('change', syncChecked);
        }
    });

    syncChecked();
    document.addEventListener('ekwa-bag-design-sync', syncChecked);
})();

// The lazysizes fallback only matters when lazysizes markup is selected.
(function() {
    var mode = document.getElementById('ekwa_bag_perf_lazyload');
    var row = document.querySelector('.ekwa-bag-lazysizes-row');
    if (!mode || !row) return;

    function sync() {
        row.style.display = mode.value === 'lazysizes' ? '' : 'none';
    }

    mode.addEventListener('change', sync);
    sync();
})();

// The combined-image layout only applies while combined uploads are on.
(function() {
    var combinedCb = document.getElementById('ekwa_bag_pair_as_one_image');
    var row = document.querySelector('.ekwa-bag-combined-layout-row');
    if (!combinedCb || !row) return;

    function sync() {
        row.style.display = combinedCb.checked ? '' : 'none';
    }

    combinedCb.addEventListener('change', sync);
    sync();
})();

(function() {
    var combinedCb = document.getElementById('ekwa_bag_pair_as_one_image');
    var designGrid = document.getElementById('ekwa-bag-design-grid');
    if (!combinedCb || !designGrid) return;

    var combinedOnly = designGrid.querySelectorAll('.ekwa-bag-design-option[data-requires="combined"]');
    if (!combinedOnly.length) return;

    function toggleCombinedOnly() {
        var combined = combinedCb.checked;
        var fallback = designGrid.querySelector('.ekwa-bag-design-option[data-design="stacked"] input');

        Array.prototype.forEach.call(combinedOnly, function(option) {
            var input = option.querySelector('input');
            option.classList.toggle('is-disabled', !combined);
            if (!input) return;
            input.disabled = !combined;
            if (!combined && input.checked && fallback) {
                fallback.checked = true;
            }
        });

        document.dispatchEvent(new Event('ekwa-bag-design-sync'));
    }

    combinedCb.addEventListener('change', toggleCombinedOnly);
    toggleCombinedOnly();
})();
</script>
