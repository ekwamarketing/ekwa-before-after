<?php
/**
 * Frontend Gallery Template
 *
 * Expects (set by EKWA_Before_After_Gallery::render_shortcode):
 * $atts, $cases, $categories, $card_design, $filter_style, $cards_per_row,
 * $show_labels, $show_case_title, $modal_layout, $gallery_instance
 */

if (!defined('ABSPATH')) {
    exit;
}

$show_filter = $atts['show_filter'] === 'yes';
$label_position = EKWA_Before_After_Gallery::sanitize_choice(
    $settings['label_position'] ?? '',
    array('top-left', 'top-right', 'bottom-left', 'bottom-right', 'above', 'below'),
    'top-left'
);

// Only the first gallery on a page keeps the original element IDs so existing
// custom CSS keeps working; further instances get suffixed IDs to stay valid.
$uid = $gallery_instance > 1 ? '-' . $gallery_instance : '';

// The colours picked in the settings screen are attached to the stylesheet
// by enqueue_frontend_assets().
?>

<div class="ekwa-bag-wrapper ekwa-bag-filter-style-<?php echo esc_attr($filter_style); ?> ekwa-bag-design-<?php echo esc_attr($card_design); ?><?php echo !empty($transparent_bg) ? ' ekwa-bag-bg-transparent' : ''; ?>"
     data-instance="<?php echo esc_attr($gallery_instance); ?>"
     data-show-labels="<?php echo esc_attr($show_labels); ?>"
     data-label-position="<?php echo esc_attr($label_position); ?>"
     data-card-design="<?php echo esc_attr($card_design); ?>"
     data-filter-style="<?php echo esc_attr($filter_style); ?>"
     style="--ekwa-bag-cards-per-row: <?php echo absint($cards_per_row); ?>;">

    <div class="ekwa-bag-layout">
        <?php if ($show_filter) : ?>
        <!-- Filter Section -->
        <div class="ekwa-bag-filter-section">
            <div class="ekwa-bag-filter-row">
                <span class="ekwa-bag-filter-label"><?php esc_html_e('Category', 'ekwa-before-after-gallery'); ?></span>
                <div class="ekwa-bag-tag-group ekwa-bag-main-tags" id="ekwa-bag-mainTags<?php echo esc_attr($uid); ?>">
                    <!-- Rendered by JS -->
                </div>
            </div>
            <div class="ekwa-bag-filter-row ekwa-bag-sub-tags" id="ekwa-bag-subTags<?php echo esc_attr($uid); ?>">
                <!-- Rendered by JS -->
            </div>
        </div>
        <?php endif; ?>

        <div class="ekwa-bag-main">
            <?php if ($show_filter) : ?>
            <!-- Results Info -->
            <div class="ekwa-bag-results-info">
                <span class="ekwa-bag-results-text">
                    <?php esc_html_e('Showing', 'ekwa-before-after-gallery'); ?>
                    <strong class="ekwa-bag-results-count" id="ekwa-bag-resultsCount<?php echo esc_attr($uid); ?>"><?php echo count($cases); ?></strong>
                    <?php esc_html_e('transformations', 'ekwa-before-after-gallery'); ?>
                </span>
                <button type="button" class="ekwa-bag-clear-btn" id="ekwa-bag-clearBtn<?php echo esc_attr($uid); ?>">
                    <i class="fas fa-times" aria-hidden="true"></i> <?php esc_html_e('Clear', 'ekwa-before-after-gallery'); ?>
                </button>
            </div>
            <?php endif; ?>

            <!-- Card Grid -->
            <div class="ekwa-bag-card-grid" id="ekwa-bag-cardGrid<?php echo esc_attr($uid); ?>">
                <?php if (empty($cases)) : ?>
                    <div class="ekwa-bag-empty-state">
                        <i class="fas fa-images" aria-hidden="true"></i>
                        <h3><?php esc_html_e('No Cases Found', 'ekwa-before-after-gallery'); ?></h3>
                        <p><?php esc_html_e('Add your first before/after case from the admin panel.', 'ekwa-before-after-gallery'); ?></p>
                    </div>
                <?php else : ?>
                    <!-- Cards will be rendered by JavaScript -->
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Modal -->
    <?php
    $modal_uid = $uid;
    $modal_transparent = !empty($transparent_bg);
    include EKWA_BAG_PLUGIN_DIR . 'includes/frontend/modal-template.php';
    ?>
</div>
