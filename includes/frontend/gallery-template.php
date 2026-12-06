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
    <div class="ekwa-bag-modal ekwa-bag-modal-layout-<?php echo esc_attr($modal_layout); ?>" data-modal-layout="<?php echo esc_attr($modal_layout); ?>" id="ekwa-bag-modal<?php echo esc_attr($uid); ?>" role="dialog" aria-modal="true" aria-hidden="true" aria-label="<?php esc_attr_e('Case details', 'ekwa-before-after-gallery'); ?>">
        <div class="ekwa-bag-modal-backdrop" id="ekwa-bag-modalBackdrop<?php echo esc_attr($uid); ?>"></div>
        <div class="ekwa-bag-modal-content">
            <div class="ekwa-bag-modal-header">
                <div class="ekwa-bag-modal-header-info">
                    <div class="ekwa-bag-modal-breadcrumb" id="ekwa-bag-modalBreadcrumb<?php echo esc_attr($uid); ?>"><?php esc_html_e('Category', 'ekwa-before-after-gallery'); ?></div>
                    <h2 class="ekwa-bag-modal-title" id="ekwa-bag-modalTitle<?php echo esc_attr($uid); ?>"><?php esc_html_e('Treatment Title', 'ekwa-before-after-gallery'); ?></h2>
                </div>
                <button class="ekwa-bag-modal-close" id="ekwa-bag-modalClose<?php echo esc_attr($uid); ?>" aria-label="<?php esc_attr_e('Close', 'ekwa-before-after-gallery'); ?>"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="ekwa-bag-modal-body">
                <div class="ekwa-bag-modal-images" id="ekwa-bag-modalImages<?php echo esc_attr($uid); ?>">
                    <div class="ekwa-bag-modal-img-box">
                        <img class="ekwa-bag-modal-before" id="ekwa-bag-modalBefore<?php echo esc_attr($uid); ?>" src="" alt="<?php esc_attr_e('Before', 'ekwa-before-after-gallery'); ?>">
                        <span class="ekwa-bag-modal-img-tag"><?php esc_html_e('Before', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                    <div class="ekwa-bag-modal-img-box after">
                        <img class="ekwa-bag-modal-after" id="ekwa-bag-modalAfter<?php echo esc_attr($uid); ?>" src="" alt="<?php esc_attr_e('After', 'ekwa-before-after-gallery'); ?>">
                        <span class="ekwa-bag-modal-img-tag"><?php esc_html_e('After', 'ekwa-before-after-gallery'); ?></span>
                    </div>
                </div>
                <div class="ekwa-bag-modal-desc" id="ekwa-bag-modalDesc<?php echo esc_attr($uid); ?>">
                    <p><?php esc_html_e('Description here...', 'ekwa-before-after-gallery'); ?></p>
                </div>
                <div class="ekwa-bag-modal-thumbs-section">
                    <div class="ekwa-bag-modal-thumbs-label"><?php esc_html_e('All Views', 'ekwa-before-after-gallery'); ?> (<span class="ekwa-bag-modal-view-count" id="ekwa-bag-modalViewCount<?php echo esc_attr($uid); ?>">0</span>)</div>
                    <div class="ekwa-bag-modal-thumbs" id="ekwa-bag-modalThumbs<?php echo esc_attr($uid); ?>">
                        <!-- Rendered by JS -->
                    </div>
                </div>
                <div class="ekwa-bag-modal-video" id="ekwa-bag-modalVideo<?php echo esc_attr($uid); ?>" style="display: none;">
                    <div class="ekwa-bag-modal-video-label"><?php esc_html_e('Video', 'ekwa-before-after-gallery'); ?></div>
                    <div class="ekwa-bag-modal-video-frame">
                        <!-- Player rendered by JS for cases that have a video -->
                    </div>
                </div>
            </div>
            <div class="ekwa-bag-modal-footer">
                <button class="ekwa-bag-modal-nav-btn ekwa-bag-modal-prev" id="ekwa-bag-modalPrev<?php echo esc_attr($uid); ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i> <?php esc_html_e('Previous', 'ekwa-before-after-gallery'); ?></button>
                <div class="ekwa-bag-modal-counter">
                    <strong class="ekwa-bag-modal-current-num" id="ekwa-bag-modalCurrentNum<?php echo esc_attr($uid); ?>">1</strong> / <span class="ekwa-bag-modal-total-num" id="ekwa-bag-modalTotalNum<?php echo esc_attr($uid); ?>">0</span>
                </div>
                <button class="ekwa-bag-modal-nav-btn ekwa-bag-modal-next" id="ekwa-bag-modalNext<?php echo esc_attr($uid); ?>"><?php esc_html_e('Next', 'ekwa-before-after-gallery'); ?> <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
            </div>
        </div>
    </div>
</div>
