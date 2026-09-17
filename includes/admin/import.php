<?php
/**
 * Import Gallery - admin screen
 */

if (!defined('ABSPATH')) {
    exit;
}

$settings          = get_option('ekwa_bag_settings', array());
$pair_as_one_image = !empty($settings['pair_as_one_image']);
$max_upload        = wp_max_upload_size();
$builder_url       = EKWA_BAG_PLUGIN_URL . 'tools/import-builder.html';
$can_zip           = class_exists('ZipArchive') || class_exists('PclZip') || file_exists(ABSPATH . 'wp-admin/includes/class-pclzip.php');
$layout_labels     = array(
    ''           => __('Follow the gallery setting', 'ekwa-before-after-gallery'),
    'auto'       => __('Detect from each image\'s shape', 'ekwa-before-after-gallery'),
    'horizontal' => __('Side by side — Before left, After right', 'ekwa-before-after-gallery'),
    'vertical'   => __('Stacked — Before top, After bottom', 'ekwa-before-after-gallery'),
);
?>

<div class="wrap ekwa-bag-import">
    <h1><?php esc_html_e('Import Gallery', 'ekwa-before-after-gallery'); ?></h1>
    <p class="ekwa-bag-import-lede">
        <?php esc_html_e('Upload a ZIP of before/after photos organised into one folder per category. The importer creates the categories, builds a numbered case for each patient, and adds every photo to the media library.', 'ekwa-before-after-gallery'); ?>
    </p>

    <?php if (!$can_zip) : ?>
        <div class="notice notice-error">
            <p><strong><?php esc_html_e('ZIP support is missing.', 'ekwa-before-after-gallery'); ?></strong>
            <?php esc_html_e('This server has neither the ZipArchive PHP extension nor a usable fallback, so archives cannot be unpacked. Ask your host to enable php-zip.', 'ekwa-before-after-gallery'); ?></p>
        </div>
    <?php endif; ?>

    <div class="ekwa-bag-import-layout">

        <!-- ============================ Main column ============================ -->
        <div class="ekwa-bag-import-main">

            <!-- Step 1: choose a file -->
            <div class="ekwa-bag-import-card" id="ekwa-bag-import-step-upload">
                <h2><span class="ekwa-bag-step-num">1</span> <?php esc_html_e('Choose your archive', 'ekwa-before-after-gallery'); ?></h2>

                <div class="ekwa-bag-dropzone" id="ekwa-bag-dropzone" tabindex="0" role="button"
                     aria-label="<?php esc_attr_e('Choose a ZIP archive, or drop one here', 'ekwa-before-after-gallery'); ?>">
                    <span class="dashicons dashicons-upload"></span>
                    <p class="ekwa-bag-dropzone-title"><?php esc_html_e('Drop your .zip here, or click to browse', 'ekwa-before-after-gallery'); ?></p>
                    <p class="ekwa-bag-dropzone-meta">
                        <?php
                        printf(
                            /* translators: %s: formatted file size */
                            esc_html__('Maximum upload size on this server: %s', 'ekwa-before-after-gallery'),
                            esc_html(size_format($max_upload))
                        );
                        ?>
                    </p>
                    <input type="file" id="ekwa-bag-import-file" accept=".zip,application/zip,application/x-zip-compressed" hidden>
                </div>

                <div class="ekwa-bag-chosen-file" id="ekwa-bag-chosen-file" hidden>
                    <span class="dashicons dashicons-media-archive"></span>
                    <span class="ekwa-bag-chosen-name"></span>
                    <span class="ekwa-bag-chosen-size"></span>
                    <button type="button" class="button-link ekwa-bag-clear-file"><?php esc_html_e('Change', 'ekwa-before-after-gallery'); ?></button>
                </div>

                <div class="ekwa-bag-builder-hint">
                    <span class="dashicons dashicons-hammer"></span>
                    <div>
                        <strong><?php esc_html_e('Don\'t have a ZIP yet?', 'ekwa-before-after-gallery'); ?></strong>
                        <p><?php esc_html_e('Open the Import Builder, drag your photos in, and it will sort them into categories and cases and hand you a ready-to-upload archive. It runs entirely in your browser — no photo ever leaves your computer.', 'ekwa-before-after-gallery'); ?></p>
                        <a class="button button-secondary" href="<?php echo esc_url($builder_url); ?>" target="_blank" rel="noopener">
                            <?php esc_html_e('Open Import Builder', 'ekwa-before-after-gallery'); ?>
                            <span class="dashicons dashicons-external"></span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Step 2: options -->
            <div class="ekwa-bag-import-card" id="ekwa-bag-import-step-options">
                <h2><span class="ekwa-bag-step-num">2</span> <?php esc_html_e('How should it be imported?', 'ekwa-before-after-gallery'); ?></h2>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="ekwa-bag-import-mode"><?php esc_html_e('How the photos are stored', 'ekwa-before-after-gallery'); ?></label></th>
                        <td>
                            <select id="ekwa-bag-import-mode" name="image_mode">
                                <option value="auto"><?php esc_html_e('Detect automatically (recommended)', 'ekwa-before-after-gallery'); ?></option>
                                <option value="combined"><?php esc_html_e('One combined image per result — before and after in the same photo', 'ekwa-before-after-gallery'); ?></option>
                                <option value="pair"><?php esc_html_e('Separate files — name-before.jpg and name-after.jpg', 'ekwa-before-after-gallery'); ?></option>
                            </select>
                            <p class="description">
                                <?php esc_html_e('Most practices are sent one flattened photo per result — that is the combined option. Detection looks for “-before” / “-after” in the filenames and falls back to combined when it finds none.', 'ekwa-before-after-gallery'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Match the gallery setting', 'ekwa-before-after-gallery'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" id="ekwa-bag-import-apply-setting" checked>
                                <?php esc_html_e('Switch “Upload Before/After as Single Combined Image” to match what I import', 'ekwa-before-after-gallery'); ?>
                            </label>
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: %s: the current setting, already translated */
                                    esc_html__('The gallery draws every case the same way, so this setting has to agree with your photos. It is currently %s.', 'ekwa-before-after-gallery'),
                                    '<strong>' . esc_html($pair_as_one_image
                                        ? __('on — combined images', 'ekwa-before-after-gallery')
                                        : __('off — separate before & after files', 'ekwa-before-after-gallery')) . '</strong>'
                                );
                                ?>
                            </p>
                        </td>
                    </tr>
                    <tr class="ekwa-bag-import-layout-row">
                        <th scope="row"><label for="ekwa-bag-import-layout"><?php esc_html_e('Before/After label layout', 'ekwa-before-after-gallery'); ?></label></th>
                        <td>
                            <select id="ekwa-bag-import-layout" name="combined_layout">
                                <?php foreach ($layout_labels as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Applied to every imported case. Only used for combined images — you can still override it on an individual case later.', 'ekwa-before-after-gallery'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ekwa-bag-import-status"><?php esc_html_e('Publish imported cases', 'ekwa-before-after-gallery'); ?></label></th>
                        <td>
                            <select id="ekwa-bag-import-status" name="post_status">
                                <option value="publish"><?php esc_html_e('Publish straight away', 'ekwa-before-after-gallery'); ?></option>
                                <option value="draft"><?php esc_html_e('Save as drafts so I can review first', 'ekwa-before-after-gallery'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="ekwa-bag-import-duplicates"><?php esc_html_e('If a case title already exists', 'ekwa-before-after-gallery'); ?></label></th>
                        <td>
                            <select id="ekwa-bag-import-duplicates" name="duplicates">
                                <option value="skip"><?php esc_html_e('Skip it — safe to re-run the same archive', 'ekwa-before-after-gallery'); ?></option>
                                <option value="create"><?php esc_html_e('Import it anyway as a second case', 'ekwa-before-after-gallery'); ?></option>
                            </select>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <button type="button" class="button button-primary button-hero" id="ekwa-bag-import-analyse" disabled>
                        <?php esc_html_e('Preview import', 'ekwa-before-after-gallery'); ?>
                    </button>
                    <span class="spinner" id="ekwa-bag-import-spinner"></span>
                </p>

                <div class="notice notice-error inline" id="ekwa-bag-import-error" hidden><p></p></div>
            </div>

            <!-- Step 3: preview -->
            <div class="ekwa-bag-import-card" id="ekwa-bag-import-step-preview" hidden>
                <h2><span class="ekwa-bag-step-num">3</span> <?php esc_html_e('Check what will be created', 'ekwa-before-after-gallery'); ?></h2>

                <div class="ekwa-bag-import-stats" id="ekwa-bag-import-stats"></div>
                <div class="ekwa-bag-import-warnings" id="ekwa-bag-import-warnings" hidden></div>
                <div class="ekwa-bag-import-preview" id="ekwa-bag-import-preview"></div>

                <p class="submit">
                    <button type="button" class="button button-primary button-hero" id="ekwa-bag-import-start">
                        <?php esc_html_e('Import now', 'ekwa-before-after-gallery'); ?>
                    </button>
                    <button type="button" class="button" id="ekwa-bag-import-cancel">
                        <?php esc_html_e('Cancel', 'ekwa-before-after-gallery'); ?>
                    </button>
                </p>
            </div>

            <!-- Step 4: progress + results -->
            <div class="ekwa-bag-import-card" id="ekwa-bag-import-step-run" hidden>
                <h2><span class="ekwa-bag-step-num">4</span> <?php esc_html_e('Importing', 'ekwa-before-after-gallery'); ?></h2>

                <div class="ekwa-bag-progress-bar">
                    <div class="ekwa-bag-progress-fill" id="ekwa-bag-import-fill"></div>
                </div>
                <div class="ekwa-bag-progress-text">
                    <span class="progress-status" id="ekwa-bag-import-status-text"><?php esc_html_e('Starting…', 'ekwa-before-after-gallery'); ?></span>
                    <span class="progress-count" id="ekwa-bag-import-count">0/0</span>
                </div>

                <ul class="ekwa-bag-import-log" id="ekwa-bag-import-log"></ul>

                <div class="ekwa-bag-import-done" id="ekwa-bag-import-done" hidden>
                    <p class="ekwa-bag-import-done-summary"></p>
                    <a class="button button-primary" href="<?php echo esc_url(admin_url('edit.php?post_type=ekwa_bag_case')); ?>">
                        <?php esc_html_e('View imported cases', 'ekwa-before-after-gallery'); ?>
                    </a>
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=ekwa-bag-settings')); ?>">
                        <?php esc_html_e('Gallery settings', 'ekwa-before-after-gallery'); ?>
                    </a>
                    <button type="button" class="button" id="ekwa-bag-import-again"><?php esc_html_e('Import another archive', 'ekwa-before-after-gallery'); ?></button>
                </div>
            </div>
        </div>

        <!-- ============================ Guidance ============================ -->
        <div class="ekwa-bag-import-side">
            <div class="ekwa-bag-import-card ekwa-bag-import-guide">
                <h2><?php esc_html_e('How to organise your photos', 'ekwa-before-after-gallery'); ?></h2>

                <p><?php esc_html_e('One folder per treatment. Inside it, one photo per result — or one subfolder per patient when you have several angles of the same case.', 'ekwa-before-after-gallery'); ?></p>

                <pre class="ekwa-bag-tree">gallery.zip
├── lip-filler/
│   ├── versa-05cc.jpg
│   ├── restylane-2cc.jpg
│   └── rha-filler.jpg
├── liposuction/
│   ├── case-01/
│   │   ├── front.jpg
│   │   ├── oblique.jpg
│   │   └── back.jpg
│   └── case-02/
│       ├── front.jpg
│       └── oblique.jpg
└── neurotoxin/
    └── daxxify-chin.jpg</pre>

                <h3><?php esc_html_e('What that produces', 'ekwa-before-after-gallery'); ?></h3>
                <ul class="ekwa-bag-guide-list">
                    <li><strong><?php esc_html_e('Folder name → category.', 'ekwa-before-after-gallery'); ?></strong>
                        <?php esc_html_e('“lip-filler” becomes a category called Lip Filler. Existing categories with the same name are reused, not duplicated.', 'ekwa-before-after-gallery'); ?></li>
                    <li><strong><?php esc_html_e('Loose photo → its own case.', 'ekwa-before-after-gallery'); ?></strong>
                        <?php esc_html_e('Three photos in lip-filler give you Lip Filler Case 01, 02 and 03.', 'ekwa-before-after-gallery'); ?></li>
                    <li><strong><?php esc_html_e('Subfolder → one case with several angles.', 'ekwa-before-after-gallery'); ?></strong>
                        <?php esc_html_e('liposuction/case-01 becomes Liposuction Case 01 with three image sets, so the popup scrolls through front, oblique and back.', 'ekwa-before-after-gallery'); ?></li>
                    <li><strong><?php esc_html_e('Numbering follows folder order.', 'ekwa-before-after-gallery'); ?></strong>
                        <?php esc_html_e('Prefix filenames with 01-, 02- to control which case gets which number.', 'ekwa-before-after-gallery'); ?></li>
                </ul>

                <h3><?php esc_html_e('Separate before & after files', 'ekwa-before-after-gallery'); ?></h3>
                <p><?php esc_html_e('If your photos are not flattened into one image, end each filename with -before or -after. Files sharing the same stem are paired up:', 'ekwa-before-after-gallery'); ?></p>
                <pre class="ekwa-bag-tree">veneers/
├── smile-01-before.jpg
├── smile-01-after.jpg
├── smile-02-before.jpg
└── smile-02-after.jpg</pre>

                <h3><?php esc_html_e('Rules worth knowing', 'ekwa-before-after-gallery'); ?></h3>
                <ul class="ekwa-bag-guide-list">
                    <li><?php esc_html_e('JPG, PNG, WebP, GIF and AVIF are accepted. Everything else in the ZIP is ignored.', 'ekwa-before-after-gallery'); ?></li>
                    <li><?php esc_html_e('Photos sitting loose at the top level, outside any category folder, are skipped.', 'ekwa-before-after-gallery'); ?></li>
                    <li><?php esc_html_e('Zipping the parent folder is fine — a single wrapper folder is stepped into automatically.', 'ekwa-before-after-gallery'); ?></li>
                    <li><?php esc_html_e('Re-running the same archive is safe: matching case titles are skipped by default.', 'ekwa-before-after-gallery'); ?></li>
                    <li><?php
                        printf(
                            /* translators: %s: formatted file size */
                            esc_html__('Keep each archive under %s. Large libraries import more reliably as several smaller ZIPs, one category at a time.', 'ekwa-before-after-gallery'),
                            esc_html(size_format($max_upload))
                        );
                    ?></li>
                </ul>

                <h3><?php esc_html_e('Titles, alt text and descriptions', 'ekwa-before-after-gallery'); ?></h3>
                <p>
                    <?php
                    printf(
                        /* translators: %s: <code>gallery.json</code> */
                        esc_html__('Folder names only get you so far. Add a %s file to the root of the ZIP to set exact case titles, descriptions, subcategories and image alt text. The Import Builder writes one for you.', 'ekwa-before-after-gallery'),
                        '<code>gallery.json</code>'
                    );
                    ?>
                </p>

                <details class="ekwa-bag-manifest-details">
                    <summary><?php esc_html_e('gallery.json format', 'ekwa-before-after-gallery'); ?></summary>
<pre class="ekwa-bag-tree">{
  "version": 1,
  "image_mode": "combined",
  "categories": [
    {
      "slug": "lip-filler",
      "name": "Lip Filler",
      "case_prefix": "Lip Filler",
      "cases": [
        {
          "title": "Lip Filler Case 01",
          "description": "Versa 0.5cc, cannula technique.",
          "layout": "horizontal",
          "sets": [
            {
              "image": "lip-filler/versa-05cc.jpg",
              "alt": "Before and after lip filler"
            }
          ]
        }
      ]
    }
  ]
}</pre>
                    <p class="description">
                        <?php esc_html_e('Every field except “sets” is optional. Omit “title” and cases are numbered from the category name. For separate files, replace “image” with “before” and “after”.', 'ekwa-before-after-gallery'); ?>
                    </p>
                </details>
            </div>
        </div>
    </div>
</div>
