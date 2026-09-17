<?php
/**
 * Gallery Importer
 *
 * Takes a ZIP of before/after photos organised into per-category folders and
 * turns it into categories, cases and media library attachments.
 *
 * The ZIP may carry a `gallery.json` manifest describing every case. When it
 * doesn't, the folder layout itself is the manifest:
 *
 *   gallery/
 *     lip-filler/                 <- a category
 *       versa-05cc.jpg            <- a loose image = its own case
 *       restylane-2cc.jpg
 *     liposuction/
 *       case-01/                  <- a subfolder = one case, many angles
 *         front.jpg
 *         oblique.jpg
 *
 * @package ekwa-before-after-gallery
 */

if (!defined('ABSPATH')) {
    exit;
}

class EKWA_BAG_Importer {

    /**
     * Manifest filenames we look for at the root of an import, in order.
     */
    const MANIFEST_NAMES = array('gallery.json', 'ekwa-gallery.json', 'manifest.json');

    /**
     * Image extensions we accept. Anything else in the ZIP is discarded on
     * extraction - an import archive has no business carrying executables.
     */
    const ALLOWED_EXTENSIONS = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif');

    /**
     * How long a prepared (uploaded, scanned, not yet run) import survives.
     */
    const PLAN_LIFETIME = 3 * HOUR_IN_SECONDS;

    /**
     * Abandoned import folders older than this are swept on the next upload.
     */
    const SWEEP_AGE = DAY_IN_SECONDS;

    /**
     * Files matching "<stem>-before.jpg" / "<stem>_after.png" and friends.
     */
    const PAIR_PATTERN = '/^(.*?)[\s._-]*(before|after)$/i';

    /**
     * Attachments created during the current batch, keyed by file hash, so a
     * photo referenced by two cases is uploaded once.
     *
     * @var array<string,int>
     */
    private $hash_cache = array();

    /* ---------------------------------------------------------------------
     * Paths
     * ------------------------------------------------------------------ */

    /**
     * Base directory that holds one working folder per prepared import.
     */
    public static function get_base_dir() {
        $uploads = wp_upload_dir();

        return trailingslashit($uploads['basedir']) . 'ekwa-bag-imports';
    }

    /**
     * Create (and lock down) the base directory.
     */
    private function ensure_base_dir() {
        $base = self::get_base_dir();

        if (!wp_mkdir_p($base)) {
            return new WP_Error(
                'ekwa_bag_import_mkdir',
                sprintf(
                    /* translators: %s: directory path */
                    __('Could not create the import working folder at %s. Check the uploads directory is writable.', 'ekwa-before-after-gallery'),
                    $base
                )
            );
        }

        // Uploaded archives and their contents are never meant to be served.
        $htaccess = trailingslashit($base) . '.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Deny from all\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions -- guarding our own temp dir
        }

        $index = trailingslashit($base) . 'index.html';
        if (!file_exists($index)) {
            file_put_contents($index, ''); // phpcs:ignore WordPress.WP.AlternativeFunctions -- guarding our own temp dir
        }

        return $base;
    }

    /* ---------------------------------------------------------------------
     * Step 1 - upload, extract, scan
     * ------------------------------------------------------------------ */

    /**
     * Validate and unpack an uploaded ZIP, then work out what it would create.
     *
     * Nothing is written to the database here: the return value is a plan the
     * caller previews, then feeds back to process_batch().
     *
     * @param array $file    One entry from $_FILES.
     * @param array $options User choices from the import screen.
     * @return array|WP_Error
     */
    public function prepare($file, $options = array()) {
        $base = $this->ensure_base_dir();

        if (is_wp_error($base)) {
            return $base;
        }

        $this->sweep_stale_dirs();

        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('ekwa_bag_import_no_file', __('No file was uploaded. Please choose a .zip archive and try again.', 'ekwa-before-after-gallery'));
        }

        if (!empty($file['error'])) {
            return new WP_Error('ekwa_bag_import_upload_error', $this->describe_upload_error((int) $file['error']));
        }

        $checked = wp_check_filetype(($file['name'] ?? ''), array('zip' => 'application/zip'));
        if ($checked['ext'] !== 'zip') {
            return new WP_Error('ekwa_bag_import_not_zip', __('That is not a .zip file. Export your gallery folder as a ZIP archive and upload that.', 'ekwa-before-after-gallery'));
        }

        $token   = wp_generate_password(12, false, false);
        $workdir = trailingslashit($base) . $token;

        if (!wp_mkdir_p($workdir)) {
            return new WP_Error('ekwa_bag_import_mkdir', __('Could not create a working folder for this import.', 'ekwa-before-after-gallery'));
        }

        $zip_path = trailingslashit($workdir) . 'import.zip';

        if (!@move_uploaded_file($file['tmp_name'], $zip_path)) {
            $this->delete_dir($workdir);
            return new WP_Error('ekwa_bag_import_move', __('Could not move the uploaded archive into place.', 'ekwa-before-after-gallery'));
        }

        $extracted = trailingslashit($workdir) . 'files';
        $unzipped  = $this->extract($zip_path, $extracted);

        // The archive itself is dead weight once unpacked.
        @unlink($zip_path);

        if (is_wp_error($unzipped)) {
            $this->delete_dir($workdir);
            return $unzipped;
        }

        $removed = $this->prune_disallowed($extracted);
        $root    = $this->find_content_root($extracted);

        $plan = $this->build_plan($root, $options);

        if (is_wp_error($plan)) {
            $this->delete_dir($workdir);
            return $plan;
        }

        if ($removed) {
            $plan['warnings'][] = sprintf(
                /* translators: %d: number of files */
                _n('%d file was ignored because it is not an image.', '%d files were ignored because they are not images.', $removed, 'ekwa-before-after-gallery'),
                $removed
            );
        }

        $plan['token']   = $token;
        $plan['workdir'] = $workdir;
        $plan['root']    = $root;
        $plan['created'] = time();

        set_transient(self::transient_key($token), $plan, self::PLAN_LIFETIME);

        return $plan;
    }

    /**
     * Unpack the archive, preferring WP's own unzip so hosts without
     * ZipArchive still work through PclZip.
     */
    private function extract($zip_path, $destination) {
        if (!wp_mkdir_p($destination)) {
            return new WP_Error('ekwa_bag_import_mkdir', __('Could not create the extraction folder.', 'ekwa-before-after-gallery'));
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        global $wp_filesystem;

        if (WP_Filesystem() && $wp_filesystem) {
            $result = unzip_file($zip_path, $destination);

            if (!is_wp_error($result)) {
                return true;
            }

            $wp_error = $result;
        } else {
            $wp_error = new WP_Error('ekwa_bag_import_filesystem', __('WordPress could not access the filesystem.', 'ekwa-before-after-gallery'));
        }

        // Direct fallback - some hosts refuse WP_Filesystem but have ZipArchive.
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();

            if ($zip->open($zip_path) === true) {
                $zip->extractTo($destination);
                $zip->close();
                return true;
            }
        }

        return new WP_Error(
            'ekwa_bag_import_unzip',
            sprintf(
                /* translators: %s: underlying error message */
                __('The archive could not be unpacked (%s). It may be corrupt, or password protected.', 'ekwa-before-after-gallery'),
                $wp_error->get_error_message()
            )
        );
    }

    /**
     * Delete everything in the extracted tree that isn't an image or a
     * manifest. Also kills the junk Finder and Windows leave behind.
     *
     * @return int Number of files removed.
     */
    private function prune_disallowed($dir) {
        $removed = 0;

        foreach ($this->iterate($dir) as $path => $info) {
            if ($info->isDir()) {
                continue;
            }

            $name = $info->getFilename();
            $ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));

            if (in_array(strtolower($name), self::MANIFEST_NAMES, true)) {
                continue;
            }

            if (in_array($ext, self::ALLOWED_EXTENSIONS, true) && strpos($name, '.') !== 0) {
                continue;
            }

            @unlink($path);

            // __MACOSX sidecars and .DS_Store aren't worth reporting.
            if (strpos($name, '.') !== 0 && strpos($path, '__MACOSX') === false) {
                $removed++;
            }
        }

        // Drop the now-empty scaffolding (__MACOSX and friends).
        $this->remove_empty_dirs($dir);

        return $removed;
    }

    /**
     * Zipping a folder usually nests everything one level down. Step into
     * that wrapper so `gallery/lip-filler/` and `lip-filler/` behave alike.
     */
    private function find_content_root($dir) {
        for ($depth = 0; $depth < 4; $depth++) {
            $entries = array_values(array_diff(scandir($dir) ?: array(), array('.', '..', '__MACOSX')));

            if (count($entries) !== 1) {
                return $dir;
            }

            $child = trailingslashit($dir) . $entries[0];

            if (!is_dir($child)) {
                return $dir;
            }

            $dir = $child;
        }

        return $dir;
    }

    /* ---------------------------------------------------------------------
     * Step 2 - turn a folder tree into a plan
     * ------------------------------------------------------------------ */

    /**
     * @return array|WP_Error
     */
    private function build_plan($root, $options) {
        $options  = $this->sanitize_options($options);
        $manifest = $this->read_manifest($root);

        // A manifest may pin the image mode; an explicit user choice wins.
        if ($manifest && !empty($manifest['image_mode']) && empty($options['image_mode_locked'])) {
            $options['image_mode'] = in_array($manifest['image_mode'], array('combined', 'pair'), true)
                ? $manifest['image_mode']
                : $options['image_mode'];
        }

        $plan = $manifest
            ? $this->plan_from_manifest($root, $manifest, $options)
            : $this->plan_from_folders($root, $options);

        if (is_wp_error($plan)) {
            return $plan;
        }

        if (empty($plan['cases'])) {
            return new WP_Error(
                'ekwa_bag_import_empty',
                __('No cases were found in that archive. Each category needs its own folder of images at the top level - see the folder guide below.', 'ekwa-before-after-gallery')
            );
        }

        // "auto" resolves against what we actually found.
        if ($options['image_mode'] === 'auto') {
            $options['image_mode'] = $plan['detected_mode'];
        }

        $plan = $this->normalize_sets($plan, $options['image_mode']);

        if (empty($plan['cases'])) {
            return new WP_Error(
                'ekwa_bag_import_mode_mismatch',
                __('None of the images in that archive match the chosen upload style. Switch the "How the photos are stored" option, or check the folder guide below.', 'ekwa-before-after-gallery')
            );
        }

        $plan['options'] = $options;
        $plan['stats']   = $this->summarise($plan);

        return $plan;
    }

    /**
     * Force every set into the shape the resolved mode renders.
     *
     * The gallery draws all cases the same way, so a half-combined,
     * half-paired import would break the layout for one of the two halves.
     * Whatever doesn't fit the chosen mode is converted or dropped here, and
     * the reason is surfaced on the preview.
     */
    private function normalize_sets($plan, $mode) {
        $converted = 0;
        $dropped   = 0;
        $cases     = array();

        foreach ($plan['cases'] as $case) {
            $sets = array();

            foreach ($case['sets'] as $set) {
                $is_pair = isset($set['before'], $set['after']);

                if ($mode === 'combined') {
                    if (!$is_pair) {
                        $sets[] = $set;
                        continue;
                    }

                    // Treat each half as a standalone photo rather than
                    // throwing one of them away.
                    $converted++;
                    $sets[] = array('image' => $set['before'], 'alt' => $set['beforeAlt'] ?? '');
                    $sets[] = array('image' => $set['after'], 'alt' => $set['afterAlt'] ?? '');
                    continue;
                }

                if ($is_pair) {
                    $sets[] = $set;
                    continue;
                }

                // A lone file can't fill both halves of a before/after pair.
                $dropped++;
            }

            if (empty($sets)) {
                continue;
            }

            $case['sets'] = $sets;
            $cases[]      = $case;
        }

        if ($converted) {
            $plan['warnings'][] = sprintf(
                /* translators: %d: number of pairs */
                _n(
                    '%d before/after pair was split into two separate images, because this import is set to single combined images.',
                    '%d before/after pairs were split into two separate images, because this import is set to single combined images.',
                    $converted,
                    'ekwa-before-after-gallery'
                ),
                $converted
            );
        }

        if ($dropped) {
            $plan['warnings'][] = sprintf(
                /* translators: %d: number of images */
                _n(
                    '%d image was skipped: this import is set to separate before & after files, and it has no matching partner. Name the files like "smile-before.jpg" and "smile-after.jpg".',
                    '%d images were skipped: this import is set to separate before & after files, and they have no matching partner. Name the files like "smile-before.jpg" and "smile-after.jpg".',
                    $dropped,
                    'ekwa-before-after-gallery'
                ),
                $dropped
            );
        }

        // Categories that lost all of their cases shouldn't be created.
        $used = array();

        foreach ($cases as $case) {
            $used[$case['category']] = true;

            if ($case['subcategory'] !== '') {
                $used[$case['subcategory']] = true;
            }
        }

        foreach (array_keys($plan['categories']) as $slug) {
            if (empty($used[$slug])) {
                unset($plan['categories'][$slug]);
            }
        }

        $plan['cases'] = $cases;

        return $plan;
    }

    private function sanitize_options($options) {
        $defaults = array(
            'image_mode'        => 'auto',   // auto | combined | pair
            'image_mode_locked' => false,    // true when the user picked explicitly
            'duplicates'        => 'skip',   // skip | create
            'post_status'       => 'publish',
            'combined_layout'   => '',       // '' = follow the site-wide default
            'apply_setting'     => true,     // flip pair_as_one_image to match
        );

        $options = wp_parse_args(is_array($options) ? $options : array(), $defaults);

        $options['image_mode']        = EKWA_Before_After_Gallery::sanitize_choice($options['image_mode'], array('auto', 'combined', 'pair'), 'auto');
        $options['image_mode_locked'] = $options['image_mode'] !== 'auto';
        $options['duplicates']        = EKWA_Before_After_Gallery::sanitize_choice($options['duplicates'], array('skip', 'create'), 'skip');
        $options['post_status']       = EKWA_Before_After_Gallery::sanitize_choice($options['post_status'], array('publish', 'draft'), 'publish');
        $options['combined_layout']   = in_array($options['combined_layout'], EKWA_Before_After_Gallery::get_combined_layouts(), true) ? $options['combined_layout'] : '';
        $options['apply_setting']     = !empty($options['apply_setting']);

        return $options;
    }

    /**
     * Read gallery.json from the import root, if one is present.
     *
     * @return array|null
     */
    private function read_manifest($root) {
        foreach (self::MANIFEST_NAMES as $name) {
            $path = trailingslashit($root) . $name;

            if (!is_readable($path)) {
                continue;
            }

            $data = json_decode(file_get_contents($path), true); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading a local extracted file

            if (!is_array($data) || empty($data['categories']) || !is_array($data['categories'])) {
                continue;
            }

            // manifest.json is a name plenty of other tools use. Only treat a
            // file as ours once we can see a category carrying cases -
            // otherwise fall through to reading the folders, which is a far
            // better answer than importing nothing.
            $has_cases = false;

            foreach ($data['categories'] as $category) {
                if (is_array($category) && !empty($category['cases'])) {
                    $has_cases = true;
                    break;
                }
            }

            if ($has_cases) {
                return $data;
            }
        }

        return null;
    }

    /**
     * Plan built from a gallery.json manifest.
     */
    private function plan_from_manifest($root, $manifest, $options) {
        $categories = array();
        $cases      = array();
        $warnings   = array();
        $pair_hits  = 0;
        $combined   = 0;

        foreach ($manifest['categories'] as $raw_cat) {
            if (!is_array($raw_cat)) {
                continue;
            }

            $name = $this->text($raw_cat['name'] ?? $raw_cat['label'] ?? '');
            $slug = sanitize_title($raw_cat['slug'] ?? $name);

            if ($slug === '') {
                continue;
            }

            if ($name === '') {
                $name = $this->prettify($slug);
            }

            $children = array();
            if (!empty($raw_cat['children']) && is_array($raw_cat['children'])) {
                foreach ($raw_cat['children'] as $raw_child) {
                    $child_name = is_array($raw_child) ? $this->text($raw_child['name'] ?? $raw_child['label'] ?? '') : $this->text($raw_child);
                    $child_slug = sanitize_title(is_array($raw_child) ? ($raw_child['slug'] ?? $child_name) : $child_name);

                    if ($child_slug === '') {
                        continue;
                    }

                    $children[$child_slug] = $child_name !== '' ? $child_name : $this->prettify($child_slug);
                }
            }

            $categories[$slug] = array(
                'name'     => $name,
                'children' => $children,
            );

            $prefix = $this->text($raw_cat['case_prefix'] ?? '') ?: $name;
            $number = 0;

            foreach ((array) ($raw_cat['cases'] ?? array()) as $raw_case) {
                if (!is_array($raw_case)) {
                    continue;
                }

                $sets = $this->manifest_sets($root, $raw_case, $warnings);

                if (empty($sets)) {
                    continue;
                }

                $number++;

                foreach ($sets as $set) {
                    if (isset($set['image'])) {
                        $combined++;
                    } else {
                        $pair_hits++;
                    }
                }

                $subcategory = sanitize_title($raw_case['subcategory'] ?? '');
                if ($subcategory !== '' && !isset($children[$subcategory])) {
                    $categories[$slug]['children'][$subcategory] = $this->prettify($subcategory);
                }

                $cases[] = array(
                    'category'    => $slug,
                    'subcategory' => $subcategory,
                    'title'       => $this->text($raw_case['title'] ?? '') ?: $this->case_title($prefix, $number),
                    'description' => $this->text($raw_case['description'] ?? ''),
                    'layout'      => in_array(($raw_case['layout'] ?? ''), EKWA_Before_After_Gallery::get_combined_layouts(), true) ? $raw_case['layout'] : '',
                    'sets'        => $sets,
                );
            }
        }

        return array(
            'source'        => 'manifest',
            'categories'    => $categories,
            'cases'         => $cases,
            'warnings'      => $warnings,
            'detected_mode' => $pair_hits > $combined ? 'pair' : 'combined',
        );
    }

    /**
     * Resolve the image references on one manifest case into sets.
     */
    private function manifest_sets($root, $raw_case, &$warnings) {
        $sets = array();

        foreach ((array) ($raw_case['sets'] ?? array()) as $raw_set) {
            if (is_string($raw_set)) {
                $raw_set = array('image' => $raw_set);
            }

            if (!is_array($raw_set)) {
                continue;
            }

            if (!empty($raw_set['before']) || !empty($raw_set['after'])) {
                $before = $this->resolve_path($root, $raw_set['before'] ?? '', $warnings);
                $after  = $this->resolve_path($root, $raw_set['after'] ?? '', $warnings);

                if ($before && $after) {
                    $sets[] = array(
                        'before'    => $before,
                        'after'     => $after,
                        'beforeAlt' => $this->text($raw_set['beforeAlt'] ?? $raw_set['alt'] ?? ''),
                        'afterAlt'  => $this->text($raw_set['afterAlt'] ?? $raw_set['alt'] ?? ''),
                    );
                }

                continue;
            }

            $image = $this->resolve_path($root, $raw_set['image'] ?? $raw_set['file'] ?? '', $warnings);

            if ($image) {
                $sets[] = array(
                    'image' => $image,
                    'alt'   => $this->text($raw_set['alt'] ?? ''),
                );
            }
        }

        return $sets;
    }

    /**
     * Turn a manifest path into a root-relative path, refusing anything that
     * tries to climb out of the extracted tree.
     */
    private function resolve_path($root, $relative, &$warnings) {
        $relative = is_string($relative) ? trim(str_replace('\\', '/', $relative)) : '';

        if ($relative === '') {
            return '';
        }

        $relative = ltrim($relative, '/');

        if (strpos($relative, '..') !== false) {
            $warnings[] = sprintf(
                /* translators: %s: file path from the manifest */
                __('Skipped "%s" - manifest paths must stay inside the archive.', 'ekwa-before-after-gallery'),
                $relative
            );
            return '';
        }

        if (!is_readable(trailingslashit($root) . $relative)) {
            $warnings[] = sprintf(
                /* translators: %s: file path from the manifest */
                __('Skipped "%s" - the manifest lists it but the file is not in the archive.', 'ekwa-before-after-gallery'),
                $relative
            );
            return '';
        }

        return $relative;
    }

    /**
     * Plan built from the folder layout alone.
     *
     * Top level folder = category. Inside it, a subfolder is one case with
     * many angles; a loose image is a case of its own.
     */
    private function plan_from_folders($root, $options) {
        $categories = array();
        $cases      = array();
        $warnings   = array();
        $pair_hits  = 0;
        $combined   = 0;

        $loose_at_root = $this->images_in($root);

        if (!empty($loose_at_root)) {
            $warnings[] = sprintf(
                /* translators: %d: number of files */
                _n(
                    '%d image sits at the top level of the archive with no category folder around it, so it was skipped.',
                    '%d images sit at the top level of the archive with no category folder around them, so they were skipped.',
                    count($loose_at_root),
                    'ekwa-before-after-gallery'
                ),
                count($loose_at_root)
            );
        }

        foreach ($this->subdirs($root) as $cat_slug => $cat_dir) {
            $name   = $this->prettify($cat_slug);
            $slug   = sanitize_title($cat_slug);
            $number = 0;

            if ($slug === '') {
                continue;
            }

            $category_cases = array();

            // Subfolders first - each is one case, in folder-name order.
            foreach ($this->subdirs($cat_dir) as $case_slug => $case_dir) {
                $images = $this->images_in($case_dir, true);

                if (empty($images)) {
                    continue;
                }

                $sets = $this->sets_from_images($root, $images, $options['image_mode'], $pair_hits, $combined);

                if (empty($sets)) {
                    continue;
                }

                $number++;

                $category_cases[] = array(
                    'category'    => $slug,
                    'subcategory' => '',
                    'title'       => $this->case_title($name, $number),
                    'description' => '',
                    'layout'      => '',
                    'sets'        => $sets,
                );
            }

            // Then loose images - one case each.
            $loose = $this->images_in($cat_dir);

            if ($options['image_mode'] !== 'combined' && $this->looks_paired($loose)) {
                // A flat "before/after" folder: pair the files up, one case
                // per pair, rather than one case per photo.
                $sets = $this->sets_from_images($root, $loose, 'pair', $pair_hits, $combined);

                foreach ($sets as $set) {
                    $number++;
                    $category_cases[] = array(
                        'category'    => $slug,
                        'subcategory' => '',
                        'title'       => $this->case_title($name, $number),
                        'description' => '',
                        'layout'      => '',
                        'sets'        => array($set),
                    );
                }
            } else {
                foreach ($loose as $image) {
                    $number++;
                    $combined++;

                    $category_cases[] = array(
                        'category'    => $slug,
                        'subcategory' => '',
                        'title'       => $this->case_title($name, $number),
                        'description' => '',
                        'layout'      => '',
                        'sets'        => array(array(
                            'image' => $this->relative($root, $image),
                            'alt'   => '',
                        )),
                    );
                }
            }

            if (empty($category_cases)) {
                continue;
            }

            $categories[$slug] = array('name' => $name, 'children' => array());
            $cases             = array_merge($cases, $category_cases);
        }

        return array(
            'source'        => 'folders',
            'categories'    => $categories,
            'cases'         => $cases,
            'warnings'      => $warnings,
            'detected_mode' => $pair_hits > 0 ? 'pair' : 'combined',
        );
    }

    /**
     * Do these filenames carry -before / -after suffixes?
     */
    private function looks_paired($paths) {
        foreach ($paths as $path) {
            $stem = pathinfo($path, PATHINFO_FILENAME);

            if (preg_match(self::PAIR_PATTERN, $stem)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build the image sets for one case out of a list of files.
     *
     * In pair mode files are matched on their shared stem; leftovers fall
     * back to being treated as combined images so nothing is silently lost.
     */
    private function sets_from_images($root, $paths, $mode, &$pair_hits, &$combined) {
        $sets = array();

        if ($mode !== 'combined' && $this->looks_paired($paths)) {
            $pairs     = array();
            $leftovers = array();

            foreach ($paths as $path) {
                $stem = pathinfo($path, PATHINFO_FILENAME);

                if (preg_match(self::PAIR_PATTERN, $stem, $m)) {
                    $key  = strtolower(trim($m[1])) !== '' ? strtolower(trim($m[1])) : '_';
                    $side = strtolower($m[2]);

                    // Two "before" files under one stem: keep the first, the
                    // second becomes its own leftover rather than vanishing.
                    if (isset($pairs[$key][$side])) {
                        $leftovers[] = $path;
                        continue;
                    }

                    $pairs[$key][$side] = $path;
                    continue;
                }

                $leftovers[] = $path;
            }

            ksort($pairs);

            foreach ($pairs as $pair) {
                if (empty($pair['before']) || empty($pair['after'])) {
                    $leftovers = array_merge($leftovers, array_values($pair));
                    continue;
                }

                $pair_hits++;

                $sets[] = array(
                    'before'    => $this->relative($root, $pair['before']),
                    'after'     => $this->relative($root, $pair['after']),
                    'beforeAlt' => '',
                    'afterAlt'  => '',
                );
            }

            $paths = $leftovers;
        }

        foreach ($paths as $path) {
            $combined++;

            $sets[] = array(
                'image' => $this->relative($root, $path),
                'alt'   => '',
            );
        }

        return $sets;
    }

    private function summarise($plan) {
        $images = 0;

        foreach ($plan['cases'] as $case) {
            foreach ($case['sets'] as $set) {
                $images += isset($set['image']) ? 1 : 2;
            }
        }

        return array(
            'categories' => count($plan['categories']),
            'cases'      => count($plan['cases']),
            'images'     => $images,
        );
    }

    /* ---------------------------------------------------------------------
     * Step 3 - run the plan
     * ------------------------------------------------------------------ */

    /**
     * Import one slice of a prepared plan.
     *
     * @param string $token  Plan token from prepare().
     * @param int    $offset Index of the first case in this slice.
     * @param int    $limit  How many cases to import.
     * @return array|WP_Error
     */
    public function process_batch($token, $offset = 0, $limit = 3) {
        $token = preg_replace('/[^A-Za-z0-9]/', '', (string) $token);
        $plan  = get_transient(self::transient_key($token));

        if (!is_array($plan) || empty($plan['cases'])) {
            return new WP_Error(
                'ekwa_bag_import_expired',
                __('This import is no longer available - it either finished, was cancelled, or timed out. Please upload the archive again.', 'ekwa-before-after-gallery')
            );
        }

        $offset  = max(0, (int) $offset);
        $limit   = max(1, min(20, (int) $limit));
        $options = $plan['options'];
        $results = isset($plan['results']) ? $plan['results'] : array(
            'created'   => 0,
            'skipped'   => 0,
            'images'    => 0,
            'log'       => array(),
            'terms'     => array(),
        );

        // Categories are cheap and idempotent - do them on the first pass.
        if ($offset === 0) {
            $results['terms'] = $this->create_terms($plan['categories']);

            if ($options['apply_setting']) {
                $this->apply_image_mode_setting($options['image_mode']);
            }
        }

        $slice = array_slice($plan['cases'], $offset, $limit);

        foreach ($slice as $case) {
            $outcome = $this->import_case($case, $plan, $results['terms']);

            if (is_wp_error($outcome)) {
                $results['log'][] = array(
                    'status' => 'error',
                    'title'  => $case['title'],
                    'note'   => $outcome->get_error_message(),
                );
                continue;
            }

            if ($outcome['skipped']) {
                $results['skipped']++;
                $results['log'][] = array(
                    'status' => 'skipped',
                    'title'  => $case['title'],
                    'note'   => $outcome['note'],
                );
                continue;
            }

            $results['created']++;
            $results['images'] += $outcome['images'];
            $results['log'][]   = array(
                'status'  => 'created',
                'title'   => $case['title'],
                'note'    => $outcome['note'],
                'edit'    => get_edit_post_link($outcome['post_id'], 'raw'),
            );
        }

        $processed = $offset + count($slice);
        $total     = count($plan['cases']);
        $done      = $processed >= $total;

        // Keep only the tail of the log in the transient - a 500 case import
        // shouldn't blow the option out.
        $plan['results'] = $results;
        $plan['results']['log'] = array_slice($results['log'], -200);

        if ($done) {
            $this->cleanup($token);
        } else {
            set_transient(self::transient_key($token), $plan, self::PLAN_LIFETIME);
        }

        return array(
            'done'      => $done,
            'offset'    => $processed,
            'total'     => $total,
            'created'   => $results['created'],
            'skipped'   => $results['skipped'],
            'images'    => $results['images'],
            'batch_log' => $slice ? array_slice($results['log'], -count($slice)) : array(),
        );
    }

    /**
     * Create every category (and subcategory) the plan needs.
     *
     * @return array<string,int> slug => term id
     */
    private function create_terms($categories) {
        $map = array();

        foreach ($categories as $slug => $category) {
            $parent_id = $this->ensure_term($category['name'], $slug, 0);

            if (!$parent_id) {
                continue;
            }

            $map[$slug] = $parent_id;

            foreach ((array) $category['children'] as $child_slug => $child_name) {
                $child_id = $this->ensure_term($child_name, $child_slug, $parent_id);

                if ($child_id) {
                    $map[$child_slug] = $child_id;
                }
            }
        }

        return $map;
    }

    /**
     * Find or create one term, matching on slug first so re-running an import
     * reuses the categories it made last time.
     */
    private function ensure_term($name, $slug, $parent) {
        $existing = get_term_by('slug', $slug, 'ekwa_bag_category');

        if ($existing instanceof WP_Term) {
            return (int) $existing->term_id;
        }

        $existing = get_term_by('name', $name, 'ekwa_bag_category');

        if ($existing instanceof WP_Term && (int) $existing->parent === (int) $parent) {
            return (int) $existing->term_id;
        }

        $created = wp_insert_term($name, 'ekwa_bag_category', array(
            'slug'   => $slug,
            'parent' => $parent,
        ));

        if (is_wp_error($created)) {
            // A term_exists race still gives us the id we want.
            $conflict = $created->get_error_data('term_exists');

            return $conflict ? (int) $conflict : 0;
        }

        return (int) $created['term_id'];
    }

    /**
     * Import one case: sideload its images, create the post, wire up meta.
     *
     * @return array|WP_Error
     */
    private function import_case($case, $plan, $terms) {
        $existing = $this->find_case_by_title($case['title']);

        if ($existing && $plan['options']['duplicates'] === 'skip') {
            return array(
                'skipped' => true,
                'note'    => __('A case with this title already exists.', 'ekwa-before-after-gallery'),
                'images'  => 0,
                'post_id' => $existing,
            );
        }

        $combined    = $plan['options']['image_mode'] === 'combined';
        $image_sets  = array();
        $image_count = 0;
        $notes       = array();

        foreach ($case['sets'] as $index => $set) {
            $label = sprintf('%s - %d', $case['title'], $index + 1);

            // normalize_sets() guarantees every set matches the chosen mode.
            if (!$combined) {
                $before = $this->sideload($plan['root'], $set['before'], $set['beforeAlt'], $label . ' before');
                $after  = $this->sideload($plan['root'], $set['after'], $set['afterAlt'], $label . ' after');

                if (is_wp_error($before) || is_wp_error($after)) {
                    $notes[] = is_wp_error($before) ? $before->get_error_message() : $after->get_error_message();
                    continue;
                }

                $image_sets[] = array('before' => $before, 'after' => $after);
                $image_count += 2;
                continue;
            }

            $attachment = $this->sideload($plan['root'], $set['image'], $set['alt'], $label);

            if (is_wp_error($attachment)) {
                $notes[] = $attachment->get_error_message();
                continue;
            }

            $image_sets[] = array('single_image' => $attachment);
            $image_count++;
        }

        if (empty($image_sets)) {
            return new WP_Error(
                'ekwa_bag_import_no_images',
                $notes ? implode(' ', $notes) : __('None of this case\'s images could be added to the media library.', 'ekwa-before-after-gallery')
            );
        }

        $post_id = wp_insert_post(array(
            'post_type'    => 'ekwa_bag_case',
            'post_title'   => $case['title'],
            'post_content' => $case['description'],
            'post_status'  => $plan['options']['post_status'],
        ), true);

        if (is_wp_error($post_id)) {
            return $post_id;
        }

        update_post_meta($post_id, '_ekwa_bag_image_sets', $image_sets);

        $layout = $case['layout'] ?: $plan['options']['combined_layout'];

        if ($combined && in_array($layout, EKWA_Before_After_Gallery::get_combined_layouts(), true)) {
            update_post_meta($post_id, '_ekwa_bag_combined_layout', $layout);
        }

        $term_ids = array();

        foreach (array($case['category'], $case['subcategory']) as $slug) {
            if ($slug !== '' && isset($terms[$slug])) {
                $term_ids[] = (int) $terms[$slug];
            }
        }

        if ($term_ids) {
            wp_set_object_terms($post_id, $term_ids, 'ekwa_bag_category');
        }

        // Attach the media to the case so the library shows where it's used.
        foreach ($image_sets as $set) {
            foreach ($set as $attachment_id) {
                wp_update_post(array('ID' => $attachment_id, 'post_parent' => $post_id));
            }
        }

        return array(
            'skipped' => false,
            'note'    => $notes
                ? implode(' ', $notes)
                : sprintf(
                    /* translators: %d: number of image sets */
                    _n('%d image set', '%d image sets', count($image_sets), 'ekwa-before-after-gallery'),
                    count($image_sets)
                ),
            'images'  => $image_count,
            'post_id' => $post_id,
        );
    }

    /**
     * Is there already a case with this exact title?
     *
     * @return int Post ID, or 0.
     */
    private function find_case_by_title($title) {
        $found = get_posts(array(
            'post_type'        => 'ekwa_bag_case',
            'post_status'      => array('publish', 'draft', 'pending', 'private'),
            'title'            => $title,
            'posts_per_page'   => 1,
            'fields'           => 'ids',
            'no_found_rows'    => true,
            'suppress_filters' => true,
        ));

        return $found ? (int) $found[0] : 0;
    }

    /**
     * Copy one extracted file into the media library.
     *
     * @return int|WP_Error Attachment ID.
     */
    private function sideload($root, $relative, $alt, $title) {
        $source = trailingslashit($root) . $relative;

        if (!is_readable($source)) {
            return new WP_Error(
                'ekwa_bag_import_missing',
                sprintf(
                    /* translators: %s: file path */
                    __('Missing file: %s.', 'ekwa-before-after-gallery'),
                    $relative
                )
            );
        }

        $hash = md5_file($source);

        // A photo referenced by two cases in the same batch uploads once.
        if ($hash && isset($this->hash_cache[$hash])) {
            return $this->hash_cache[$hash];
        }

        $name  = wp_basename($relative);
        $check = wp_check_filetype($name);

        if (empty($check['type']) || strpos($check['type'], 'image/') !== 0) {
            return new WP_Error(
                'ekwa_bag_import_type',
                sprintf(
                    /* translators: %s: file name */
                    __('Unsupported image type: %s.', 'ekwa-before-after-gallery'),
                    $name
                )
            );
        }

        $uploads = wp_upload_dir();

        if (!empty($uploads['error'])) {
            return new WP_Error('ekwa_bag_import_uploads', $uploads['error']);
        }

        $filename    = wp_unique_filename($uploads['path'], $name);
        $destination = trailingslashit($uploads['path']) . $filename;

        if (!copy($source, $destination)) {
            return new WP_Error(
                'ekwa_bag_import_copy',
                sprintf(
                    /* translators: %s: file name */
                    __('Could not copy %s into the uploads folder.', 'ekwa-before-after-gallery'),
                    $name
                )
            );
        }

        $attachment_id = wp_insert_attachment(array(
            'post_mime_type' => $check['type'],
            'post_title'     => $title !== '' ? $title : preg_replace('/\.[^.]+$/', '', $name),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ), $destination, 0, true);

        if (is_wp_error($attachment_id)) {
            @unlink($destination);
            return $attachment_id;
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';

        $metadata = wp_generate_attachment_metadata($attachment_id, $destination);

        if (!empty($metadata)) {
            wp_update_attachment_metadata($attachment_id, $metadata);
        }

        if ($alt !== '') {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt);
        }

        if ($hash) {
            $this->hash_cache[$hash] = (int) $attachment_id;
        }

        return (int) $attachment_id;
    }

    /**
     * Keep the "Upload Before/After as Single Combined Image" setting in step
     * with what was actually imported, so the gallery renders the new cases
     * the way they were built.
     */
    private function apply_image_mode_setting($mode) {
        $settings = get_option('ekwa_bag_settings', array());
        $wanted   = $mode === 'combined' ? 1 : 0;

        if ((int) ($settings['pair_as_one_image'] ?? 0) === $wanted) {
            return;
        }

        $settings['pair_as_one_image'] = $wanted;

        update_option('ekwa_bag_settings', $settings);
    }

    /* ---------------------------------------------------------------------
     * Housekeeping
     * ------------------------------------------------------------------ */

    /**
     * Drop a prepared import's transient and working folder.
     */
    public function cleanup($token) {
        $token = preg_replace('/[^A-Za-z0-9]/', '', (string) $token);

        if ($token === '') {
            return;
        }

        $plan = get_transient(self::transient_key($token));

        delete_transient(self::transient_key($token));

        $workdir = is_array($plan) && !empty($plan['workdir'])
            ? $plan['workdir']
            : trailingslashit(self::get_base_dir()) . $token;

        $this->delete_dir($workdir);
    }

    /**
     * Remove working folders left behind by abandoned imports.
     */
    private function sweep_stale_dirs() {
        $base = self::get_base_dir();

        if (!is_dir($base)) {
            return;
        }

        foreach ((array) glob(trailingslashit($base) . '*', GLOB_ONLYDIR) as $dir) {
            if (filemtime($dir) < time() - self::SWEEP_AGE) {
                $this->delete_dir($dir);
            }
        }
    }

    /**
     * Recursively delete a folder, refusing to step outside our own base dir.
     */
    private function delete_dir($dir) {
        $base = trailingslashit(wp_normalize_path(self::get_base_dir()));
        $dir  = wp_normalize_path((string) $dir);

        if ($dir === '' || strpos(trailingslashit($dir), $base) !== 0 || !is_dir($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }

    private function remove_empty_dirs($dir) {
        foreach ($this->subdirs($dir) as $child) {
            $this->remove_empty_dirs($child);

            $entries = array_diff(scandir($child) ?: array(), array('.', '..'));

            if (empty($entries)) {
                @rmdir($child);
            }
        }
    }

    /* ---------------------------------------------------------------------
     * Small helpers
     * ------------------------------------------------------------------ */

    public static function transient_key($token) {
        return 'ekwa_bag_import_' . $token;
    }

    private function iterate($dir) {
        if (!is_dir($dir)) {
            return array();
        }

        return new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
    }

    /**
     * Immediate subdirectories, name-sorted, keyed by folder name.
     *
     * @return array<string,string>
     */
    private function subdirs($dir) {
        $out = array();

        if (!is_dir($dir)) {
            return $out;
        }

        $entries = scandir($dir) ?: array();
        natcasesort($entries);

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || strpos($entry, '.') === 0 || $entry === '__MACOSX') {
                continue;
            }

            $path = trailingslashit($dir) . $entry;

            if (is_dir($path)) {
                $out[$entry] = $path;
            }
        }

        return $out;
    }

    /**
     * Images directly inside a folder, in natural filename order.
     *
     * @param bool $recursive Include images in nested folders too.
     * @return string[] Absolute paths.
     */
    private function images_in($dir, $recursive = false) {
        $out = array();

        if (!is_dir($dir)) {
            return $out;
        }

        $entries = scandir($dir) ?: array();
        natcasesort($entries);

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || strpos($entry, '.') === 0) {
                continue;
            }

            $path = trailingslashit($dir) . $entry;

            if (is_dir($path)) {
                if ($recursive && $entry !== '__MACOSX') {
                    $out = array_merge($out, $this->images_in($path, true));
                }
                continue;
            }

            if (in_array(strtolower(pathinfo($entry, PATHINFO_EXTENSION)), self::ALLOWED_EXTENSIONS, true)) {
                $out[] = $path;
            }
        }

        return $out;
    }

    private function relative($root, $path) {
        $root = trailingslashit(wp_normalize_path($root));
        $path = wp_normalize_path($path);

        return strpos($path, $root) === 0 ? substr($path, strlen($root)) : wp_basename($path);
    }

    /**
     * "lip-filler" -> "Lip Filler", "02_mommy makeover" -> "Mommy Makeover".
     */
    private function prettify($slug) {
        $text = str_replace(array('-', '_'), ' ', (string) $slug);
        $text = preg_replace('/^\s*\d+[\s.)]+/', '', $text); // drop "01. " ordering prefixes
        $text = trim(preg_replace('/\s+/', ' ', $text));

        if ($text === '') {
            return (string) $slug;
        }

        // Leave deliberate capitalisation (CO2, PRP) alone.
        return implode(' ', array_map(function ($word) {
            return preg_match('/[A-Z]/', substr($word, 1)) ? $word : ucfirst($word);
        }, explode(' ', $text)));
    }

    private function case_title($prefix, $number) {
        return sprintf('%s Case %02d', $prefix, $number);
    }

    private function text($value) {
        return is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
    }

    private function describe_upload_error($code) {
        switch ($code) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return sprintf(
                    /* translators: %s: formatted file size */
                    __('That archive is larger than this server accepts (%s). Split it into a few smaller ZIPs, or ask your host to raise upload_max_filesize.', 'ekwa-before-after-gallery'),
                    size_format(wp_max_upload_size())
                );
            case UPLOAD_ERR_PARTIAL:
                return __('The upload was interrupted. Please try again.', 'ekwa-before-after-gallery');
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
                return __('The server could not write the uploaded file to disk.', 'ekwa-before-after-gallery');
            default:
                return __('The upload failed. Please try again.', 'ekwa-before-after-gallery');
        }
    }
}
