<?php
/**
 * Case popup markup, shared by the gallery and the carousel
 *
 * Both shortcodes print this inside their wrapper; assets/js/modal.js then
 * moves it to <body> and fills it in. Expects:
 *   $modal_layout       one of EKWA_Before_After_Gallery::get_modal_layouts()
 *   $modal_uid          suffix that keeps the element IDs unique on the page
 *   $modal_transparent  the gallery's "Transparent background" setting
 */

if (!defined('ABSPATH')) {
    exit;
}

$modal_uid = isset($modal_uid) ? (string) $modal_uid : '';
?>
<div class="ekwa-bag-modal ekwa-bag-modal-layout-<?php echo esc_attr($modal_layout); ?><?php echo !empty($modal_transparent) ? ' ekwa-bag-bg-transparent' : ''; ?>" data-modal-layout="<?php echo esc_attr($modal_layout); ?>" id="ekwa-bag-modal<?php echo esc_attr($modal_uid); ?>" role="dialog" aria-modal="true" aria-hidden="true" aria-label="<?php esc_attr_e('Case details', 'ekwa-before-after-gallery'); ?>">
    <div class="ekwa-bag-modal-backdrop" id="ekwa-bag-modalBackdrop<?php echo esc_attr($modal_uid); ?>"></div>
    <div class="ekwa-bag-modal-content">
        <div class="ekwa-bag-modal-header">
            <div class="ekwa-bag-modal-header-info">
                <div class="ekwa-bag-modal-breadcrumb" id="ekwa-bag-modalBreadcrumb<?php echo esc_attr($modal_uid); ?>"><?php esc_html_e('Category', 'ekwa-before-after-gallery'); ?></div>
                <h2 class="ekwa-bag-modal-title" id="ekwa-bag-modalTitle<?php echo esc_attr($modal_uid); ?>"><?php esc_html_e('Treatment Title', 'ekwa-before-after-gallery'); ?></h2>
            </div>
            <button class="ekwa-bag-modal-close" id="ekwa-bag-modalClose<?php echo esc_attr($modal_uid); ?>" aria-label="<?php esc_attr_e('Close', 'ekwa-before-after-gallery'); ?>"><i class="fas fa-times" aria-hidden="true"></i></button>
        </div>
        <div class="ekwa-bag-modal-body">
            <div class="ekwa-bag-modal-images" id="ekwa-bag-modalImages<?php echo esc_attr($modal_uid); ?>">
                <div class="ekwa-bag-modal-img-box">
                    <img class="ekwa-bag-modal-before" id="ekwa-bag-modalBefore<?php echo esc_attr($modal_uid); ?>" src="" alt="<?php esc_attr_e('Before', 'ekwa-before-after-gallery'); ?>">
                    <span class="ekwa-bag-modal-img-tag"><?php esc_html_e('Before', 'ekwa-before-after-gallery'); ?></span>
                </div>
                <div class="ekwa-bag-modal-img-box after">
                    <img class="ekwa-bag-modal-after" id="ekwa-bag-modalAfter<?php echo esc_attr($modal_uid); ?>" src="" alt="<?php esc_attr_e('After', 'ekwa-before-after-gallery'); ?>">
                    <span class="ekwa-bag-modal-img-tag"><?php esc_html_e('After', 'ekwa-before-after-gallery'); ?></span>
                </div>
            </div>
            <div class="ekwa-bag-modal-desc" id="ekwa-bag-modalDesc<?php echo esc_attr($modal_uid); ?>">
                <p><?php esc_html_e('Description here...', 'ekwa-before-after-gallery'); ?></p>
            </div>
            <div class="ekwa-bag-modal-thumbs-section">
                <div class="ekwa-bag-modal-thumbs-label"><?php esc_html_e('All Views', 'ekwa-before-after-gallery'); ?> (<span class="ekwa-bag-modal-view-count" id="ekwa-bag-modalViewCount<?php echo esc_attr($modal_uid); ?>">0</span>)</div>
                <div class="ekwa-bag-modal-thumbs" id="ekwa-bag-modalThumbs<?php echo esc_attr($modal_uid); ?>">
                    <!-- Rendered by JS -->
                </div>
            </div>
            <div class="ekwa-bag-modal-video" id="ekwa-bag-modalVideo<?php echo esc_attr($modal_uid); ?>" style="display: none;">
                <div class="ekwa-bag-modal-video-label"><?php esc_html_e('Video', 'ekwa-before-after-gallery'); ?></div>
                <div class="ekwa-bag-modal-video-frame">
                    <!-- Player rendered by JS for cases that have a video -->
                </div>
            </div>
        </div>
        <div class="ekwa-bag-modal-footer">
            <button class="ekwa-bag-modal-nav-btn ekwa-bag-modal-prev" id="ekwa-bag-modalPrev<?php echo esc_attr($modal_uid); ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i> <?php esc_html_e('Previous', 'ekwa-before-after-gallery'); ?></button>
            <div class="ekwa-bag-modal-counter">
                <strong class="ekwa-bag-modal-current-num" id="ekwa-bag-modalCurrentNum<?php echo esc_attr($modal_uid); ?>">1</strong> / <span class="ekwa-bag-modal-total-num" id="ekwa-bag-modalTotalNum<?php echo esc_attr($modal_uid); ?>">0</span>
            </div>
            <button class="ekwa-bag-modal-nav-btn ekwa-bag-modal-next" id="ekwa-bag-modalNext<?php echo esc_attr($modal_uid); ?>"><?php esc_html_e('Next', 'ekwa-before-after-gallery'); ?> <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
        </div>
    </div>
</div>
