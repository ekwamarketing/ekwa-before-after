<?php
/**
 * Meta Box - Image Sets Template
 *
 * Expects (set by EKWA_Before_After_Gallery::render_image_sets_meta_box):
 * $image_sets, $pair_as_one_image, $has_single_sets, $mixed_mode,
 * $combined_layout, $combined_layout_default
 *
 * Every set is rendered in the shape it was saved in (combined image or
 * before/after pair). $pair_as_one_image only decides what "Add Another Image
 * Set" adds, so switching the gallery setting never hides - or, on save,
 * drops - the photos of cases made before the switch.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<?php if ($pair_as_one_image || $has_single_sets) : ?>
<?php
$layout_labels = array(
    'auto'       => __('Detect automatically from the image shape', 'ekwa-before-after-gallery'),
    'horizontal' => __('Side by side — Before left, After right', 'ekwa-before-after-gallery'),
    'vertical'   => __('Stacked — Before top, After bottom', 'ekwa-before-after-gallery'),
);
?>
<div class="ekwa-bag-case-option">
    <label for="ekwa_bag_combined_layout"><strong><?php esc_html_e('Before/After Label Layout', 'ekwa-before-after-gallery'); ?></strong></label>
    <select name="ekwa_bag_combined_layout" id="ekwa_bag_combined_layout">
        <option value=""><?php
            /* translators: %s: the layout chosen on the plugin settings screen */
            printf(esc_html__('Use gallery default (%s)', 'ekwa-before-after-gallery'), esc_html($layout_labels[$combined_layout_default]));
        ?></option>
        <?php foreach ($layout_labels as $value => $label) : ?>
            <option value="<?php echo esc_attr($value); ?>" <?php selected($combined_layout, $value); ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
    </select>
    <p class="description">
        <?php esc_html_e('Where the "Before" and "After" labels sit on this case\'s combined images, in both the gallery card and the popup. Set this when a case does not match the rest of the gallery — for example a stacked pair among side-by-side ones.', 'ekwa-before-after-gallery'); ?>
    </p>
</div>
<?php endif; ?>

<?php if (!empty($mixed_mode)) : ?>
<div class="notice notice-info inline ekwa-bag-mode-notice">
    <p>
        <?php
        if ($pair_as_one_image) {
            esc_html_e('Some image sets in this case use separate Before and After images, while the gallery is set to one combined image per set. They are kept as they are and still show in the gallery. New sets use a combined image.', 'ekwa-before-after-gallery');
        } else {
            esc_html_e('Some image sets in this case use one combined before/after image, while the gallery is set to separate Before and After images. They are kept as they are and still show in the gallery. New sets use separate images.', 'ekwa-before-after-gallery');
        }
        ?>
    </p>
</div>
<?php endif; ?>

<div class="ekwa-bag-image-sets" data-mode="<?php echo $pair_as_one_image ? 'single' : 'pair'; ?>">
    <?php if (!empty($image_sets)) : ?>
        <?php foreach ($image_sets as $index => $set) : ?>
            <?php $is_single = EKWA_Before_After_Gallery::is_single_image_set($set); ?>
            <div class="ekwa-bag-image-set">
                <div class="ekwa-bag-image-set-header">
                    <span class="ekwa-bag-image-set-title">
                        <span class="dashicons dashicons-move"></span>
                        <?php esc_html_e('Image Set #', 'ekwa-before-after-gallery'); ?><span class="ekwa-bag-set-number"><?php echo esc_html($index + 1); ?></span>
                    </span>
                    <?php if (count($image_sets) > 1) : ?>
                        <button type="button" class="ekwa-bag-remove-set">
                            <span class="dashicons dashicons-trash"></span> <?php esc_html_e('Remove', 'ekwa-before-after-gallery'); ?>
                        </button>
                    <?php endif; ?>
                </div>
                <div class="ekwa-bag-image-set-content <?php echo $is_single ? 'single-image-mode' : ''; ?>">
                    <?php if ($is_single) : ?>
                        <!-- Single Combined Image -->
                        <div class="ekwa-bag-image-field ekwa-bag-single-image-field" data-type="single">
                            <label><?php esc_html_e('Before/After Combined Image', 'ekwa-before-after-gallery'); ?></label>
                            <div class="ekwa-bag-image-preview">
                                <?php if (!empty($set['single_image'])) : ?>
                                    <?php echo wp_get_attachment_image($set['single_image'], 'medium'); ?>
                                <?php else : ?>
                                    <span class="ekwa-bag-no-image"><?php esc_html_e('No image selected', 'ekwa-before-after-gallery'); ?></span>
                                <?php endif; ?>
                            </div>
                            <input type="hidden" name="ekwa_bag_image_sets[<?php echo esc_attr($index); ?>][single_image]" value="<?php echo esc_attr($set['single_image'] ?? ''); ?>">
                            <div class="ekwa-bag-image-buttons">
                                <button type="button" class="ekwa-bag-select-image"><?php esc_html_e('Select Image', 'ekwa-before-after-gallery'); ?></button>
                                <button type="button" class="ekwa-bag-remove-image"><?php esc_html_e('Remove', 'ekwa-before-after-gallery'); ?></button>
                            </div>
                            <p class="description"><?php esc_html_e('Upload one image containing both before and after photos side-by-side.', 'ekwa-before-after-gallery'); ?></p>
                        </div>
                    <?php else : ?>
                        <!-- Before Image -->
                        <div class="ekwa-bag-image-field" data-type="before">
                            <label><?php esc_html_e('Before Image', 'ekwa-before-after-gallery'); ?></label>
                            <div class="ekwa-bag-image-preview">
                                <?php if (!empty($set['before'])) : ?>
                                    <?php echo wp_get_attachment_image($set['before'], 'medium'); ?>
                                <?php else : ?>
                                    <span class="ekwa-bag-no-image"><?php esc_html_e('No image selected', 'ekwa-before-after-gallery'); ?></span>
                                <?php endif; ?>
                            </div>
                            <input type="hidden" name="ekwa_bag_image_sets[<?php echo esc_attr($index); ?>][before]" value="<?php echo esc_attr($set['before'] ?? ''); ?>">
                            <div class="ekwa-bag-image-buttons">
                                <button type="button" class="ekwa-bag-select-image"><?php esc_html_e('Select Image', 'ekwa-before-after-gallery'); ?></button>
                                <button type="button" class="ekwa-bag-remove-image"><?php esc_html_e('Remove', 'ekwa-before-after-gallery'); ?></button>
                            </div>
                        </div>

                        <!-- After Image -->
                        <div class="ekwa-bag-image-field" data-type="after">
                            <label><?php esc_html_e('After Image', 'ekwa-before-after-gallery'); ?></label>
                            <div class="ekwa-bag-image-preview">
                                <?php if (!empty($set['after'])) : ?>
                                    <?php echo wp_get_attachment_image($set['after'], 'medium'); ?>
                                <?php else : ?>
                                    <span class="ekwa-bag-no-image"><?php esc_html_e('No image selected', 'ekwa-before-after-gallery'); ?></span>
                                <?php endif; ?>
                            </div>
                            <input type="hidden" name="ekwa_bag_image_sets[<?php echo esc_attr($index); ?>][after]" value="<?php echo esc_attr($set['after'] ?? ''); ?>">
                            <div class="ekwa-bag-image-buttons">
                                <button type="button" class="ekwa-bag-select-image"><?php esc_html_e('Select Image', 'ekwa-before-after-gallery'); ?></button>
                                <button type="button" class="ekwa-bag-remove-image"><?php esc_html_e('Remove', 'ekwa-before-after-gallery'); ?></button>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <button type="button" class="ekwa-bag-add-set">
        <span class="dashicons dashicons-plus-alt2"></span>
        <?php esc_html_e('Add Another Image Set', 'ekwa-before-after-gallery'); ?>
    </button>
</div>

<p class="description" style="margin-top: 15px;">
    <?php if ($pair_as_one_image) : ?>
        <?php esc_html_e('Add multiple combined before/after images to showcase different angles or stages of the treatment.', 'ekwa-before-after-gallery'); ?>
    <?php else : ?>
        <?php esc_html_e('Add multiple before/after image pairs to showcase different angles or stages of the treatment.', 'ekwa-before-after-gallery'); ?>
    <?php endif; ?>
</p>
