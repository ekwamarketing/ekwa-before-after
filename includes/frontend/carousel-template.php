<?php
/**
 * Frontend Category Carousel Template
 */

if (!defined('ABSPATH')) {
    exit;
}

$settings = get_option('ekwa_bag_settings', array());
$show_labels = isset($settings['show_before_after_labels']) ? $settings['show_before_after_labels'] : 1;

// Carousel settings
$carousel_settings = isset($settings['carousel']) ? $settings['carousel'] : array();
$show_arrows = isset($carousel_settings['show_arrows']) ? $carousel_settings['show_arrows'] : 1;
$show_dots = isset($carousel_settings['show_dots']) ? $carousel_settings['show_dots'] : 1;
$show_title = isset($carousel_settings['show_title']) ? $carousel_settings['show_title'] : 1;
$carousel_title_text = isset($carousel_settings['title_text']) ? $carousel_settings['title_text'] : __('Before & After Results', 'ekwa-before-after-gallery');
?>

<?php
$custom_tpl_enabled = isset($carousel_settings['custom_card_template_enabled']) ? $carousel_settings['custom_card_template_enabled'] : 0;
$wrapper_class = 'ekwa-bag-carousel-wrapper' . ($custom_tpl_enabled ? ' ekwa-bag-custom-tpl' : '');

// The colours picked in the settings screen are attached to the stylesheet
// by enqueue_frontend_assets().
?>
<div class="<?php echo esc_attr($wrapper_class); ?>" data-instance-id="<?php echo esc_attr($carousel_instance_id); ?>" data-show-labels="<?php echo esc_attr($show_labels); ?>">
    
    <?php if ($show_title && !empty($carousel_title_text)) : ?>
    <h2 class="ekwa-bag-carousel-title"><?php echo esc_html($carousel_title_text); ?></h2>
    <?php endif; ?>

    <!-- Category Filter Tabs (rendered by JS when category=all) -->
    <div class="ekwa-bag-carousel-filter-tabs" style="display:none;"></div>

    <?php if (empty($carousel_cases)) : ?>
        <div class="ekwa-bag-carousel-empty">
            <i class="fas fa-images" aria-hidden="true"></i>
            <p><?php esc_html_e('No before & after cases found for this category.', 'ekwa-before-after-gallery'); ?></p>
        </div>
    <?php else : ?>

    <div class="ekwa-bag-carousel-container<?php echo !$show_arrows ? ' no-arrows' : ''; ?>">
        <?php if ($show_arrows) : ?>
        <button type="button" class="ekwa-bag-carousel-arrow prev" aria-label="<?php esc_attr_e('Previous slide', 'ekwa-before-after-gallery'); ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
        <?php endif; ?>

        <div class="ekwa-bag-carousel-viewport">
            <div class="ekwa-bag-carousel-track">
                <!-- Slides rendered by JS -->
            </div>
        </div>

        <?php if ($show_arrows) : ?>
        <button type="button" class="ekwa-bag-carousel-arrow next" aria-label="<?php esc_attr_e('Next slide', 'ekwa-before-after-gallery'); ?>"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
        <?php endif; ?>
    </div>

    <?php if ($show_dots) : ?>
    <div class="ekwa-bag-carousel-dots">
        <!-- Dots rendered by JS -->
    </div>
    <?php endif; ?>

    <!-- Case popup: the same one the gallery uses -->
    <?php
    $modal_uid = '-carousel-' . $carousel_instance_id;
    $modal_transparent = isset($settings['transparent_bg']) ? $settings['transparent_bg'] : 1;
    include EKWA_BAG_PLUGIN_DIR . 'includes/frontend/modal-template.php';
    ?>

    <?php endif; ?>
</div>
