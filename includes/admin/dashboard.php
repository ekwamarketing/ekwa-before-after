<?php
/**
 * Admin Dashboard Template
 */

if (!defined('ABSPATH')) {
    exit;
}

$counts = wp_count_posts('ekwa_bag_case');
$total_cases  = isset($counts->publish) ? (int) $counts->publish : 0;
$total_drafts = isset($counts->draft) ? (int) $counts->draft : 0;

$total_categories = wp_count_terms(array(
    'taxonomy'   => 'ekwa_bag_category',
    'hide_empty' => false,
));
if (is_wp_error($total_categories)) {
    $total_categories = 0;
}

// Count image sets and find cases that still have no images
$total_sets = 0;
$empty_cases = 0;
$cases = get_posts(array(
    'post_type'      => 'ekwa_bag_case',
    'posts_per_page' => -1,
    'post_status'    => 'publish',
));

foreach ($cases as $case) {
    $sets = get_post_meta($case->ID, '_ekwa_bag_image_sets', true);
    if (is_array($sets) && !empty($sets)) {
        $total_sets += count($sets);
    } else {
        $empty_cases++;
    }
}

$recent_cases = array_slice($cases, 0, 5);

// Current look, so the dashboard reflects what visitors actually see
$settings = get_option('ekwa_bag_settings', array());
$design_labels = array(
    'stacked'      => __('Stacked', 'ekwa-before-after-gallery'),
    'side-by-side' => __('Side by Side', 'ekwa-before-after-gallery'),
    'slider'       => __('Comparison Slider', 'ekwa-before-after-gallery'),
    'diagonal'     => __('Diagonal Split', 'ekwa-before-after-gallery'),
    'spotlight'    => __('Spotlight', 'ekwa-before-after-gallery'),
    'polaroid'     => __('Polaroid', 'ekwa-before-after-gallery'),
    'overlay'      => __('Overlay', 'ekwa-before-after-gallery'),
    'minimal'      => __('Minimal', 'ekwa-before-after-gallery'),
    'masonry'      => __('Masonry', 'ekwa-before-after-gallery'),
);
$filter_labels = array(
    'tags'     => __('Tag Pills', 'ekwa-before-after-gallery'),
    'dropdown' => __('Select Box', 'ekwa-before-after-gallery'),
    'tabs'     => __('Underlined Tabs', 'ekwa-before-after-gallery'),
    'sidebar'  => __('Sidebar', 'ekwa-before-after-gallery'),
);

$card_design   = $settings['card_design'] ?? 'stacked';
$filter_style  = $settings['filter_style'] ?? 'tags';
$cards_per_row = absint($settings['cards_per_row'] ?? 3);

$settings_url = admin_url('admin.php?page=ekwa-bag-settings');
$import_url   = admin_url('admin.php?page=ekwa-bag-import');

// Performance flags, shown so nobody has to dig through the tabs
$perf_flags = array(
    array(
        'label'  => __('Inline CSS', 'ekwa-before-after-gallery'),
        'active' => !empty($settings['perf_inline_css']),
    ),
    array(
        'label'  => __('Delay JS to interaction', 'ekwa-before-after-gallery'),
        'active' => !empty($settings['perf_defer_js']),
    ),
    array(
        'label'  => !empty($settings['watermark_enabled'])
            ? __('Watermarking on', 'ekwa-before-after-gallery')
            : __('Watermarking off', 'ekwa-before-after-gallery'),
        'active' => !empty($settings['watermark_enabled']),
    ),
);

$lazyload_labels = array(
    'native'    => __('Native lazy loading', 'ekwa-before-after-gallery'),
    'lazysizes' => __('lazysizes markup', 'ekwa-before-after-gallery'),
    'none'      => __('Lazy loading off', 'ekwa-before-after-gallery'),
);
$lazyload = $settings['perf_lazyload'] ?? 'native';
?>

<div class="ekwa-bag-dashboard">

    <div class="ekwa-bag-dashboard-header">
        <div class="ekwa-bag-dashboard-header-text">
            <span class="ekwa-bag-version-pill"><?php echo esc_html('v' . EKWA_BAG_VERSION); ?></span>
            <h1><?php esc_html_e('Before After Gallery', 'ekwa-before-after-gallery'); ?></h1>
            <p><?php esc_html_e('Create beautiful before and after galleries for your dental or medical practice.', 'ekwa-before-after-gallery'); ?></p>
        </div>
        <div class="ekwa-bag-dashboard-header-actions">
            <a href="<?php echo esc_url(admin_url('post-new.php?post_type=ekwa_bag_case')); ?>" class="ekwa-bag-btn ekwa-bag-btn-light">
                <span class="dashicons dashicons-plus-alt2"></span>
                <?php esc_html_e('Add New Case', 'ekwa-before-after-gallery'); ?>
            </a>
            <a href="<?php echo esc_url($import_url); ?>" class="ekwa-bag-btn ekwa-bag-btn-ghost">
                <span class="dashicons dashicons-upload"></span>
                <?php esc_html_e('Import', 'ekwa-before-after-gallery'); ?>
            </a>
            <a href="<?php echo esc_url($settings_url); ?>" class="ekwa-bag-btn ekwa-bag-btn-ghost">
                <span class="dashicons dashicons-admin-settings"></span>
                <?php esc_html_e('Settings', 'ekwa-before-after-gallery'); ?>
            </a>
        </div>
    </div>

    <?php if ($empty_cases > 0) : ?>
    <div class="ekwa-bag-dashboard-alert">
        <span class="dashicons dashicons-warning"></span>
        <div>
            <strong><?php
                printf(
                    esc_html(_n('%d published case has no images yet', '%d published cases have no images yet', $empty_cases, 'ekwa-before-after-gallery')),
                    (int) $empty_cases
                );
            ?></strong>
            <span><?php esc_html_e('Cases without at least one complete image set are skipped on the frontend.', 'ekwa-before-after-gallery'); ?></span>
        </div>
        <a href="<?php echo esc_url(admin_url('edit.php?post_type=ekwa_bag_case')); ?>" class="ekwa-bag-btn ekwa-bag-btn-small"><?php esc_html_e('Review cases', 'ekwa-before-after-gallery'); ?></a>
    </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="ekwa-bag-stat-grid">
        <div class="ekwa-bag-stat-card">
            <span class="ekwa-bag-stat-icon"><span class="dashicons dashicons-images-alt2"></span></span>
            <div class="ekwa-bag-stat-value"><?php echo esc_html($total_cases); ?></div>
            <div class="ekwa-bag-stat-label"><?php esc_html_e('Published Cases', 'ekwa-before-after-gallery'); ?></div>
            <?php if ($total_drafts > 0) : ?>
            <div class="ekwa-bag-stat-meta"><?php
                printf(
                    esc_html(_n('%d draft', '%d drafts', $total_drafts, 'ekwa-before-after-gallery')),
                    (int) $total_drafts
                );
            ?></div>
            <?php endif; ?>
        </div>

        <div class="ekwa-bag-stat-card">
            <span class="ekwa-bag-stat-icon"><span class="dashicons dashicons-category"></span></span>
            <div class="ekwa-bag-stat-value"><?php echo esc_html($total_categories); ?></div>
            <div class="ekwa-bag-stat-label"><?php esc_html_e('Treatment Categories', 'ekwa-before-after-gallery'); ?></div>
        </div>

        <div class="ekwa-bag-stat-card">
            <span class="ekwa-bag-stat-icon"><span class="dashicons dashicons-format-gallery"></span></span>
            <div class="ekwa-bag-stat-value"><?php echo esc_html($total_sets); ?></div>
            <div class="ekwa-bag-stat-label"><?php esc_html_e('Before / After Sets', 'ekwa-before-after-gallery'); ?></div>
        </div>

        <div class="ekwa-bag-stat-card">
            <span class="ekwa-bag-stat-icon"><span class="dashicons dashicons-art"></span></span>
            <div class="ekwa-bag-stat-value ekwa-bag-stat-value-text"><?php echo esc_html($design_labels[$card_design] ?? $card_design); ?></div>
            <div class="ekwa-bag-stat-label"><?php esc_html_e('Active Card Design', 'ekwa-before-after-gallery'); ?></div>
            <div class="ekwa-bag-stat-meta">
                <?php echo esc_html($filter_labels[$filter_style] ?? $filter_style); ?> &middot;
                <?php
                    printf(
                        esc_html(_n('%d per row', '%d per row', $cards_per_row, 'ekwa-before-after-gallery')),
                        (int) $cards_per_row
                    );
                ?>
            </div>
        </div>
    </div>

    <div class="ekwa-bag-dashboard-columns">

        <!-- Shortcodes -->
        <div class="ekwa-bag-panel">
            <div class="ekwa-bag-panel-head">
                <h2><?php esc_html_e('Shortcodes', 'ekwa-before-after-gallery'); ?></h2>
                <p><?php esc_html_e('Paste one of these into any page, post or builder text block.', 'ekwa-before-after-gallery'); ?></p>
            </div>

            <div class="ekwa-bag-shortcode-item">
                <div class="ekwa-bag-shortcode-meta">
                    <strong><?php esc_html_e('Full Gallery', 'ekwa-before-after-gallery'); ?></strong>
                    <span><?php esc_html_e('Filterable grid of every case', 'ekwa-before-after-gallery'); ?></span>
                </div>
                <div class="ekwa-bag-shortcode-box">
                    <code>[ekwa_gallery]</code>
                    <button type="button" class="ekwa-bag-copy-btn"><?php esc_html_e('Copy', 'ekwa-before-after-gallery'); ?></button>
                </div>
                <p class="ekwa-bag-shortcode-hint">
                    <?php esc_html_e('Optional:', 'ekwa-before-after-gallery'); ?>
                    <code>category</code> <code>limit</code> <code>columns</code> <code>design</code> <code>filter</code> <code>show_filter</code>
                </p>
            </div>

            <div class="ekwa-bag-shortcode-item">
                <div class="ekwa-bag-shortcode-meta">
                    <strong><?php esc_html_e('Category Carousel', 'ekwa-before-after-gallery'); ?></strong>
                    <span><?php esc_html_e('Compact slider, auto-matches the page slug', 'ekwa-before-after-gallery'); ?></span>
                </div>
                <div class="ekwa-bag-shortcode-box">
                    <code>[ekwa_category_carousel]</code>
                    <button type="button" class="ekwa-bag-copy-btn"><?php esc_html_e('Copy', 'ekwa-before-after-gallery'); ?></button>
                </div>
                <p class="ekwa-bag-shortcode-hint">
                    <?php esc_html_e('Build one with every option in the', 'ekwa-before-after-gallery'); ?>
                    <a href="<?php echo esc_url($settings_url . '#carousel'); ?>"><?php esc_html_e('Shortcode Builder', 'ekwa-before-after-gallery'); ?></a>.
                </p>
            </div>
        </div>

        <!-- Recent cases -->
        <div class="ekwa-bag-panel">
            <div class="ekwa-bag-panel-head">
                <h2><?php esc_html_e('Recent Cases', 'ekwa-before-after-gallery'); ?></h2>
                <a href="<?php echo esc_url(admin_url('edit.php?post_type=ekwa_bag_case')); ?>"><?php esc_html_e('View all', 'ekwa-before-after-gallery'); ?></a>
            </div>

            <?php if (empty($recent_cases)) : ?>
                <div class="ekwa-bag-empty-panel">
                    <span class="dashicons dashicons-images-alt2"></span>
                    <p><?php esc_html_e('No cases yet. Add your first before and after set to get started.', 'ekwa-before-after-gallery'); ?></p>
                    <a href="<?php echo esc_url(admin_url('post-new.php?post_type=ekwa_bag_case')); ?>" class="ekwa-bag-btn ekwa-bag-btn-small"><?php esc_html_e('Add New Case', 'ekwa-before-after-gallery'); ?></a>
                </div>
            <?php else : ?>
                <ul class="ekwa-bag-recent-list">
                    <?php foreach ($recent_cases as $case) :
                        $sets = get_post_meta($case->ID, '_ekwa_bag_image_sets', true);
                        $set_count = is_array($sets) ? count($sets) : 0;
                        $thumb_id = 0;

                        if (is_array($sets) && !empty($sets[0])) {
                            $first = $sets[0];
                            $thumb_id = absint($first['single_image'] ?? ($first['before'] ?? 0));
                        }

                        $terms = get_the_terms($case->ID, 'ekwa_bag_category');
                        $term_names = (is_array($terms) && !is_wp_error($terms))
                            ? wp_list_pluck($terms, 'name')
                            : array();
                        ?>
                        <li>
                            <span class="ekwa-bag-recent-thumb">
                                <?php if ($thumb_id) : ?>
                                    <?php echo wp_get_attachment_image($thumb_id, array(64, 64)); ?>
                                <?php else : ?>
                                    <span class="dashicons dashicons-format-image"></span>
                                <?php endif; ?>
                            </span>
                            <span class="ekwa-bag-recent-info">
                                <a href="<?php echo esc_url(get_edit_post_link($case->ID)); ?>"><?php echo esc_html(get_the_title($case) ?: __('(no title)', 'ekwa-before-after-gallery')); ?></a>
                                <span class="ekwa-bag-recent-meta">
                                    <?php if (!empty($term_names)) : ?>
                                        <?php echo esc_html(implode(', ', $term_names)); ?> &middot;
                                    <?php endif; ?>
                                    <?php
                                        printf(
                                            esc_html(_n('%d set', '%d sets', $set_count, 'ekwa-before-after-gallery')),
                                            (int) $set_count
                                        );
                                    ?>
                                </span>
                            </span>
                            <?php if ($set_count === 0) : ?>
                                <span class="ekwa-bag-recent-flag"><?php esc_html_e('No images', 'ekwa-before-after-gallery'); ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status strip -->
    <div class="ekwa-bag-panel ekwa-bag-status-panel">
        <div class="ekwa-bag-panel-head">
            <h2><?php esc_html_e('Delivery & Performance', 'ekwa-before-after-gallery'); ?></h2>
            <a href="<?php echo esc_url($settings_url . '#performance'); ?>"><?php esc_html_e('Performance settings', 'ekwa-before-after-gallery'); ?></a>
        </div>
        <div class="ekwa-bag-status-flags">
            <span class="ekwa-bag-flag is-on">
                <span class="dashicons dashicons-yes"></span>
                <?php esc_html_e('Assets load only on gallery pages', 'ekwa-before-after-gallery'); ?>
            </span>
            <span class="ekwa-bag-flag is-on">
                <span class="dashicons dashicons-yes"></span>
                <?php esc_html_e('No webfont or icon-font requests', 'ekwa-before-after-gallery'); ?>
            </span>
            <span class="ekwa-bag-flag is-on">
                <span class="dashicons dashicons-yes"></span>
                <?php echo esc_html($lazyload_labels[$lazyload] ?? $lazyload); ?>
            </span>
            <?php foreach ($perf_flags as $flag) : ?>
            <span class="ekwa-bag-flag<?php echo $flag['active'] ? ' is-on' : ''; ?>">
                <span class="dashicons <?php echo $flag['active'] ? 'dashicons-yes' : 'dashicons-minus'; ?>"></span>
                <?php echo esc_html(wp_strip_all_tags($flag['label'])); ?>
            </span>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="ekwa-bag-quick-links">
        <a href="<?php echo esc_url(admin_url('post-new.php?post_type=ekwa_bag_case')); ?>" class="ekwa-bag-quick-link">
            <span class="dashicons dashicons-plus-alt"></span>
            <?php esc_html_e('Add New Case', 'ekwa-before-after-gallery'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('edit.php?post_type=ekwa_bag_case')); ?>" class="ekwa-bag-quick-link">
            <span class="dashicons dashicons-grid-view"></span>
            <?php esc_html_e('View All Cases', 'ekwa-before-after-gallery'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('edit-tags.php?taxonomy=ekwa_bag_category&post_type=ekwa_bag_case')); ?>" class="ekwa-bag-quick-link">
            <span class="dashicons dashicons-category"></span>
            <?php esc_html_e('Manage Categories', 'ekwa-before-after-gallery'); ?>
        </a>
        <a href="<?php echo esc_url($settings_url); ?>" class="ekwa-bag-quick-link">
            <span class="dashicons dashicons-admin-appearance"></span>
            <?php esc_html_e('Designs & Colors', 'ekwa-before-after-gallery'); ?>
        </a>
        <a href="<?php echo esc_url($settings_url . '#tools'); ?>" class="ekwa-bag-quick-link">
            <span class="dashicons dashicons-shield"></span>
            <?php esc_html_e('Watermark Tools', 'ekwa-before-after-gallery'); ?>
        </a>
        <a href="<?php echo esc_url($import_url); ?>" class="ekwa-bag-quick-link">
            <span class="dashicons dashicons-upload"></span>
            <?php esc_html_e('Import Gallery', 'ekwa-before-after-gallery'); ?>
        </a>
    </div>
</div>
