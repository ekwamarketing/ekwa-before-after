<?php
/**
 * Plugin Name: EKWA Before After Gallery
 * Plugin URI: https://ekwa.com
 * Description: A beautiful before and after gallery with stacked card design for dental and medical practices.
 * Version: 1.6.3
 * Author: EKWA
 * Author URI: https://ekwa.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ekwa-before-after-gallery
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}


require 'includes/plugin-update-checker/plugin-update-checker.php';
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$myUpdateChecker = PucFactory::buildUpdateChecker(
	'https://github.com/ekwamarketing/ekwa-before-after/',
	__FILE__,
	'ekwa-before-after-gallery'
);

$myUpdateChecker->setBranch('main');

// Read the version straight from the main branch. On "main" the checker would
// otherwise ask for the latest release and the newest tag first - this repo
// has neither, so both calls fail and still count against GitHub's rate
// limit. Remove this filter if versions are ever published as releases.
add_filter($myUpdateChecker->getUniqueName('vcs_update_detection_strategies'), function ($strategies) {
	return isset($strategies['branch']) ? array('branch' => $strategies['branch']) : $strategies;
});

// GitHub allows 60 anonymous API calls an hour per server IP, shared by every
// site on that server. A personal access token raises it to 5,000. The
// EKWA_BAG_GITHUB_TOKEN constant in wp-config.php wins over the token saved
// under BA Gallery > Settings > Tools.
$ekwa_bag_github_token = defined('EKWA_BAG_GITHUB_TOKEN') ? EKWA_BAG_GITHUB_TOKEN : get_option('ekwa_bag_github_token', '');
if (is_string($ekwa_bag_github_token) && trim($ekwa_bag_github_token) !== '') {
	$myUpdateChecker->setAuthentication(trim($ekwa_bag_github_token));
}
unset($ekwa_bag_github_token);

$GLOBALS['ekwa_bag_update_checker'] = $myUpdateChecker;


//  plugin constants
define('EKWA_BAG_VERSION', '1.6.3');
define('EKWA_BAG_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('EKWA_BAG_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include required files
require_once EKWA_BAG_PLUGIN_DIR . 'includes/class-watermark.php';
require_once EKWA_BAG_PLUGIN_DIR . 'includes/class-importer.php';

/**
 * Main Plugin Class
 */
class EKWA_Before_After_Gallery {
    
    private static $instance = null;
    
    /**
     * Watermark handler
     */
    private $watermark = null;

    /**
     * Gallery importer
     */
    private $importer = null;

    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->watermark = new EKWA_BAG_Watermark();
        $this->importer  = new EKWA_BAG_Importer();
        $this->init_hooks();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Activation/Deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        // Init hooks
        add_action('init', array($this, 'register_post_type'));
        add_action('init', array($this, 'register_taxonomies'));
        add_action('init', array($this, 'register_shortcode'));
        
        // Admin hooks
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_meta_boxes'));
        
        // Media library watermark status
        add_filter('manage_media_columns', array($this, 'add_watermark_column'));
        add_action('manage_media_custom_column', array($this, 'show_watermark_column'), 10, 2);

        // All Cases list: thumbnail of each case's first image set
        add_filter('manage_ekwa_bag_case_posts_columns', array($this, 'add_case_thumb_column'));
        add_action('manage_ekwa_bag_case_posts_custom_column', array($this, 'render_case_thumb_column'), 10, 2);
        
        // Frontend hooks
        add_action('wp_enqueue_scripts', array($this, 'frontend_enqueue_scripts'));

        // A deleted image takes its watermarked copy with it
        add_action('delete_attachment', array($this, 'delete_watermarked_copy'));
        
        // AJAX hooks
        add_action('wp_ajax_ekwa_bag_get_cases', array($this, 'ajax_get_cases'));
        add_action('wp_ajax_nopriv_ekwa_bag_get_cases', array($this, 'ajax_get_cases'));
        
        // Watermark AJAX hooks
        add_action('wp_ajax_ekwa_bag_bulk_watermark', array($this, 'ajax_bulk_watermark'));
        add_action('wp_ajax_ekwa_bag_remove_watermarks', array($this, 'ajax_remove_watermarks'));
        add_action('wp_ajax_ekwa_bag_export_settings', array($this, 'ajax_export_settings'));
        add_action('wp_ajax_ekwa_bag_test_github_token', array($this, 'ajax_test_github_token'));
        add_action('wp_ajax_ekwa_bag_import_settings', array($this, 'ajax_import_settings'));
        add_action('wp_ajax_ekwa_bag_test_watermark', array($this, 'ajax_test_watermark'));
        add_action('wp_ajax_ekwa_bag_clear_and_reapply', array($this, 'ajax_clear_and_reapply'));

        // Gallery import AJAX hooks
        add_action('wp_ajax_ekwa_bag_import_prepare', array($this, 'ajax_import_prepare'));
        add_action('wp_ajax_ekwa_bag_import_run', array($this, 'ajax_import_run'));
        add_action('wp_ajax_ekwa_bag_import_cancel', array($this, 'ajax_import_cancel'));

        // Auto-watermark scheduled event
        add_action('ekwa_bag_auto_watermark', array($this, 'auto_watermark_case'));
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        $this->register_post_type();
        $this->register_taxonomies();
        $this->create_default_categories();
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        flush_rewrite_rules();
    }
    
    /**
     * Register custom post type
     */
    public function register_post_type() {
        $labels = array(
            'name'               => __('Gallery Cases', 'ekwa-before-after-gallery'),
            'singular_name'      => __('Gallery Case', 'ekwa-before-after-gallery'),
            'menu_name'          => __('BA Gallery', 'ekwa-before-after-gallery'),
            'add_new'            => __('Add New Case', 'ekwa-before-after-gallery'),
            'add_new_item'       => __('Add New Case', 'ekwa-before-after-gallery'),
            'edit_item'          => __('Edit Case', 'ekwa-before-after-gallery'),
            'new_item'           => __('New Case', 'ekwa-before-after-gallery'),
            'view_item'          => __('View Case', 'ekwa-before-after-gallery'),
            'search_items'       => __('Search Cases', 'ekwa-before-after-gallery'),
            'not_found'          => __('No cases found', 'ekwa-before-after-gallery'),
            'not_found_in_trash' => __('No cases found in trash', 'ekwa-before-after-gallery'),
        );
        
        $args = array(
            'labels'              => $labels,
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => false,
            'capability_type'     => 'post',
            'hierarchical'        => false,
                'supports'            => array('title', 'editor'),
            'has_archive'         => false,
            'rewrite'             => false,
        );
        
        register_post_type('ekwa_bag_case', $args);
    }
    
    /**
     * Register taxonomies
     */
    public function register_taxonomies() {
        // Main Category
        register_taxonomy('ekwa_bag_category', 'ekwa_bag_case', array(
            'labels' => array(
                'name'          => __('Categories', 'ekwa-before-after-gallery'),
                'singular_name' => __('Category', 'ekwa-before-after-gallery'),
                'add_new_item'  => __('Add New Category', 'ekwa-before-after-gallery'),
            ),
            'hierarchical' => true,
            'public'       => false,
            'publicly_queryable' => false,
            'show_ui'      => true,
            'show_admin_column' => true,
            'rewrite'      => false,
        ));
    }
    
    /**
     * Create default categories
     */
    private function create_default_categories() {
        $categories = array(
            'cosmetic' => array(
                'name' => 'Cosmetic',
                'children' => array('Whitening', 'Veneers')
            ),
            'restorative' => array(
                'name' => 'Restorative',
                'children' => array('Crowns', 'Implants', 'Dentures')
            ),
            'orthodontic' => array(
                'name' => 'Orthodontic',
                'children' => array('Clear Aligners', 'Braces')
            )
        );
        
        foreach ($categories as $slug => $cat) {
            $parent = term_exists($cat['name'], 'ekwa_bag_category');
            if (!$parent) {
                $parent = wp_insert_term($cat['name'], 'ekwa_bag_category', array('slug' => $slug));
            }
            
            if (!is_wp_error($parent)) {
                $parent_id = is_array($parent) ? $parent['term_id'] : $parent;
                foreach ($cat['children'] as $child) {
                    if (!term_exists($child, 'ekwa_bag_category')) {
                        wp_insert_term($child, 'ekwa_bag_category', array(
                            'parent' => $parent_id
                        ));
                    }
                }
            }
        }
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Before After Gallery', 'ekwa-before-after-gallery'),
            __('BA Gallery', 'ekwa-before-after-gallery'),
            'manage_options',
            'ekwa-bag',
            array($this, 'render_admin_page'),
            'dashicons-images-alt2',
            30
        );
        
        add_submenu_page(
            'ekwa-bag',
            __('All Cases', 'ekwa-before-after-gallery'),
            __('All Cases', 'ekwa-before-after-gallery'),
            'manage_options',
            'edit.php?post_type=ekwa_bag_case'
        );
        
        add_submenu_page(
            'ekwa-bag',
            __('Add New Case', 'ekwa-before-after-gallery'),
            __('Add New', 'ekwa-before-after-gallery'),
            'manage_options',
            'post-new.php?post_type=ekwa_bag_case'
        );
        
        add_submenu_page(
            'ekwa-bag',
            __('Categories', 'ekwa-before-after-gallery'),
            __('Categories', 'ekwa-before-after-gallery'),
            'manage_options',
            'edit-tags.php?taxonomy=ekwa_bag_category&post_type=ekwa_bag_case'
        );
        
        add_submenu_page(
            'ekwa-bag',
            __('Import Gallery', 'ekwa-before-after-gallery'),
            __('Import', 'ekwa-before-after-gallery'),
            'manage_options',
            'ekwa-bag-import',
            array($this, 'render_import_page')
        );

        add_submenu_page(
            'ekwa-bag',
            __('Settings', 'ekwa-before-after-gallery'),
            __('Settings', 'ekwa-before-after-gallery'),
            'manage_options',
            'ekwa-bag-settings',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Render admin dashboard page
     */
    public function render_admin_page() {
        include EKWA_BAG_PLUGIN_DIR . 'includes/admin/dashboard.php';
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        include EKWA_BAG_PLUGIN_DIR . 'includes/admin/settings.php';
    }

    /**
     * Render the gallery import page
     */
    public function render_import_page() {
        include EKWA_BAG_PLUGIN_DIR . 'includes/admin/import.php';
    }
    
    /**
     * Admin enqueue scripts
     */
    public function admin_enqueue_scripts($hook) {
        global $post_type;
        
        if ($post_type === 'ekwa_bag_case' || strpos($hook, 'ekwa-bag') !== false) {
            wp_enqueue_media();
            
            // Enqueue color picker for settings page
            if (strpos($hook, 'ekwa-bag-settings') !== false) {
                wp_enqueue_style('wp-color-picker');
                wp_enqueue_script('wp-color-picker');
                
                // Enqueue CodeMirror for custom template editor
                $cm_settings = wp_enqueue_code_editor(array('type' => 'text/html'));
                if ($cm_settings !== false) {
                    wp_add_inline_script('ekwa-bag-admin', sprintf(
                        'window.ekwaCmSettings = %s;',
                        wp_json_encode($cm_settings)
                    ), 'before');
                }
            }
            
            wp_enqueue_style('ekwa-bag-admin', EKWA_BAG_PLUGIN_URL . 'assets/css/admin.css', array(), EKWA_BAG_VERSION);
            wp_enqueue_script('ekwa-bag-admin', EKWA_BAG_PLUGIN_URL . 'assets/js/admin.js', array('jquery', 'jquery-ui-sortable', 'wp-color-picker'), EKWA_BAG_VERSION, true);
            
            wp_localize_script('ekwa-bag-admin', 'ekwaBagAdmin', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce'   => wp_create_nonce('ekwa_bag_admin_nonce'),
                'strings' => array(
                    'selectImage' => __('Select Image', 'ekwa-before-after-gallery'),
                    'useImage'    => __('Use This Image', 'ekwa-before-after-gallery'),
                    'removeSet'   => __('Remove this image set?', 'ekwa-before-after-gallery'),
                    'selectVideo' => __('Select Video', 'ekwa-before-after-gallery'),
                    'useVideo'    => __('Use This Video', 'ekwa-before-after-gallery'),
                    'videoYoutube' => __('YouTube video - plays in the case popup.', 'ekwa-before-after-gallery'),
                    'videoVimeo'  => __('Vimeo video - plays in the case popup.', 'ekwa-before-after-gallery'),
                    'videoFile'   => __('Video file - plays in the case popup.', 'ekwa-before-after-gallery'),
                    'videoUnknown' => __('Not a YouTube, Vimeo or video file link (.mp4, .webm, .mov) - no video will be shown.', 'ekwa-before-after-gallery'),
                )
            ));

            // The import screen carries its own uploader and progress runner.
            if (strpos($hook, 'ekwa-bag-import') !== false) {
                wp_enqueue_script(
                    'ekwa-bag-import',
                    EKWA_BAG_PLUGIN_URL . 'assets/js/import.js',
                    array('jquery', 'ekwa-bag-admin'),
                    EKWA_BAG_VERSION,
                    true
                );

                wp_localize_script('ekwa-bag-import', 'ekwaBagImport', array(
                    'ajaxUrl'    => admin_url('admin-ajax.php'),
                    'nonce'      => wp_create_nonce('ekwa_bag_admin_nonce'),
                    'casesUrl'   => admin_url('edit.php?post_type=ekwa_bag_case'),
                    'batchSize'  => (int) apply_filters('ekwa_bag_import_batch_size', 3),
                    'maxUpload'  => wp_max_upload_size(),
                    'strings'    => array(
                        'analysing'   => __('Reading the archive…', 'ekwa-before-after-gallery'),
                        'importing'   => __('Importing…', 'ekwa-before-after-gallery'),
                        'chooseFile'  => __('Choose a .zip archive first.', 'ekwa-before-after-gallery'),
                        'notZip'      => __('That file is not a .zip archive.', 'ekwa-before-after-gallery'),
                        'tooBig'      => __('That archive is larger than this server accepts. Split it into a few smaller ZIPs.', 'ekwa-before-after-gallery'),
                        'networkFail' => __('The server did not respond. If the archive is large, try splitting it up.', 'ekwa-before-after-gallery'),
                        'confirmLeave' => __('An import is still running. Leaving now will stop it part way through.', 'ekwa-before-after-gallery'),
                        'newLabel'    => __('new', 'ekwa-before-after-gallery'),
                        'existsLabel' => __('exists', 'ekwa-before-after-gallery'),
                        'andMore'     => __('and %d more', 'ekwa-before-after-gallery'),
                        'setsSuffix'  => __('%d sets', 'ekwa-before-after-gallery'),
                        'headsUp'     => __('Heads up', 'ekwa-before-after-gallery'),
                        'finished'    => __('Finished', 'ekwa-before-after-gallery'),
                        'colCategory' => __('Category', 'ekwa-before-after-gallery'),
                        'colCases'    => __('Cases', 'ekwa-before-after-gallery'),
                        'colTitles'   => __('Titles', 'ekwa-before-after-gallery'),
                        'statImages'  => __('Images', 'ekwa-before-after-gallery'),
                        'statStyle'   => __('Photo style', 'ekwa-before-after-gallery'),
                        'styleCombined' => __('Combined', 'ekwa-before-after-gallery'),
                        'stylePair'   => __('Before + After', 'ekwa-before-after-gallery'),
                        /* translators: 1: cases created, 2: images added */
                        'summary'     => __('%1$d cases created, %2$d images added', 'ekwa-before-after-gallery'),
                        /* translators: %d: cases skipped */
                        'summarySkipped' => __(', %d skipped', 'ekwa-before-after-gallery'),
                    ),
                ));
            }
        }
    }
    
    /**
     * Frontend enqueue scripts
     *
     * Gallery assets are only ever queued on pages that actually use one of
     * the shortcodes. Galleries rendered outside post_content (page builders,
     * widgets, theme templates) are covered by the shortcode callbacks, which
     * call enqueue_frontend_assets() themselves.
     */
    public function frontend_enqueue_scripts() {
        if ($this->page_has_shortcode('ekwa_gallery')) {
            $this->enqueue_frontend_assets('gallery');
        }

        if ($this->page_has_shortcode('ekwa_category_carousel')) {
            $this->enqueue_frontend_assets('carousel');
        }
    }

    /**
     * Does the current page use the given shortcode?
     *
     * Filterable via ekwa_bag_load_assets so page builders that store content
     * elsewhere can opt in.
     */
    private function page_has_shortcode($tag) {
        global $post;

        $found = is_a($post, 'WP_Post') && has_shortcode($post->post_content, $tag);

        return (bool) apply_filters('ekwa_bag_load_assets', $found, $tag);
    }

    /**
     * Resolved performance settings
     */
    public function get_perf_settings() {
        static $perf = null;

        if ($perf !== null) {
            return $perf;
        }

        $settings = get_option('ekwa_bag_settings', array());

        $perf = array(
            'inline_css'         => !empty($settings['perf_inline_css']),
            'defer_js'           => !empty($settings['perf_defer_js']),
            'lazyload'           => self::sanitize_choice($settings['perf_lazyload'] ?? '', array('none', 'native', 'lazysizes'), 'native'),
            'lazysizes_fallback' => !isset($settings['perf_lazysizes_fallback']) || !empty($settings['perf_lazysizes_fallback']),
        );

        return $perf;
    }

    /**
     * Read a plugin asset from disk (for the inline-assets option)
     */
    private function get_asset_contents($relative_path) {
        $path = EKWA_BAG_PLUGIN_DIR . $relative_path;

        if (!is_readable($path)) {
            return '';
        }

        $contents = file_get_contents($path); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reading a bundled asset

        return $contents === false ? '' : $contents;
    }

    /**
     * Tiny loader that pulls the gallery script in on the first user
     * interaction. Galleries already inside the viewport on load are started
     * straight away, so an above-the-fold gallery never sits empty.
     */
    private function get_interaction_loader($srcs, $selector) {
        // async=false keeps dynamically added scripts in insertion order, so
        // the shared popup script always runs before the one that uses it.
        return sprintf(
            '(function(){var s=%s,sel=%s,done=false,' .
            'ev=["mousemove","scroll","click","touchstart","keydown","wheel"];' .
            'function go(){if(done){return;}done=true;' .
            'ev.forEach(function(n){window.removeEventListener(n,go);});' .
            's.forEach(function(src){var el=document.createElement("script");el.src=src;el.async=false;' .
            '(document.body||document.head).appendChild(el);});}' .
            'ev.forEach(function(n){window.addEventListener(n,go,{passive:true});});' .
            'function inView(){var w=document.querySelector(sel);if(!w){return;}' .
            'var h=window.innerHeight||document.documentElement.clientHeight;' .
            'if(w.getBoundingClientRect().top<h){go();}}' .
            'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",inView);}else{inView();}' .
            '})();',
            wp_json_encode(array_values((array) $srcs)),
            wp_json_encode($selector)
        );
    }

    /**
     * Queue the shared case popup's stylesheet and script.
     *
     * With "Delay JavaScript" on, the script is not queued here: the
     * interaction loader of each display mode fetches it first.
     */
    private function enqueue_modal_assets() {
        static $done = false;

        if ($done) {
            return;
        }
        $done = true;

        $perf = $this->get_perf_settings();

        if ($perf['inline_css']) {
            wp_register_style('ekwa-bag-modal', false, array(), EKWA_BAG_VERSION);
            wp_enqueue_style('ekwa-bag-modal');
            wp_add_inline_style('ekwa-bag-modal', $this->get_asset_contents('assets/css/modal.css'));
        } else {
            wp_enqueue_style('ekwa-bag-modal', EKWA_BAG_PLUGIN_URL . 'assets/css/modal.css', array(), EKWA_BAG_VERSION);
        }

        if (!$perf['defer_js']) {
            wp_register_script('ekwa-bag-modal', EKWA_BAG_PLUGIN_URL . 'assets/js/modal.js', array(), EKWA_BAG_VERSION, true);
        }
    }

    /**
     * Queue the frontend assets for one of the two display modes.
     *
     * Safe to call more than once - the second call is a no-op.
     */
    public function enqueue_frontend_assets($type = 'gallery') {
        static $done = array();

        if (isset($done[$type])) {
            return;
        }
        $done[$type] = true;

        $perf = $this->get_perf_settings();
        $is_carousel = ($type === 'carousel');

        $handle   = $is_carousel ? 'ekwa-bag-carousel' : 'ekwa-bag-gallery';
        $css_file = $is_carousel ? 'assets/css/carousel.css' : 'assets/css/gallery.css';
        $js_file  = $is_carousel ? 'assets/js/carousel.js' : 'assets/js/gallery.js';
        $selector = $is_carousel ? '.ekwa-bag-carousel-wrapper' : '.ekwa-bag-wrapper';

        // No webfont or icon-font requests: the gallery inherits the site's
        // typography and uses the Font Awesome the theme already loads.

        // The case popup is shared by both shortcodes: its stylesheet and
        // script are queued once and each display mode depends on them.
        $this->enqueue_modal_assets();

        // Stylesheet - inlined or linked
        if ($perf['inline_css']) {
            wp_register_style($handle, false, array('ekwa-bag-modal'), EKWA_BAG_VERSION);
            wp_enqueue_style($handle);
            wp_add_inline_style($handle, $this->get_asset_contents($css_file));
        } else {
            wp_enqueue_style($handle, EKWA_BAG_PLUGIN_URL . $css_file, array('ekwa-bag-modal'), EKWA_BAG_VERSION);
        }

        // Script - deferred until interaction, or linked as usual.
        // Note: the data object is attached by the shortcode callbacks as a
        // "before" inline script, so it is always defined first.
        if ($perf['defer_js']) {
            wp_register_script($handle, '', array(), EKWA_BAG_VERSION, true);
            wp_enqueue_script($handle);
            wp_add_inline_script(
                $handle,
                $this->get_interaction_loader(array(
                    EKWA_BAG_PLUGIN_URL . 'assets/js/modal.js?ver=' . EKWA_BAG_VERSION,
                    EKWA_BAG_PLUGIN_URL . $js_file . '?ver=' . EKWA_BAG_VERSION,
                ), $selector),
                'after'
            );
        } else {
            wp_enqueue_script($handle, EKWA_BAG_PLUGIN_URL . $js_file, array('ekwa-bag-modal'), EKWA_BAG_VERSION, true);
        }

        // Colours from the settings screen ride on the stylesheet's handle, so
        // they always print straight after it. When a page builder renders
        // the shortcode the stylesheet is only printed in the footer; a
        // separate <style> tag earlier in the page then lost to the
        // stylesheet's default colours.
        wp_add_inline_style($handle, $this->get_dynamic_css());

        // lazysizes-compatible fallback, only when the theme has no lazysizes
        if ($perf['lazyload'] === 'lazysizes' && $perf['lazysizes_fallback']) {
            wp_add_inline_script($handle, $this->get_asset_contents('assets/js/lazyload-fallback.js'), 'before');
        }
    }
    
    /**
     * Register shortcodes
     */
    public function register_shortcode() {
        add_shortcode('ekwa_gallery', array($this, 'render_shortcode'));
        add_shortcode('ekwa_category_carousel', array($this, 'render_carousel_shortcode'));
    }
    
    /**
     * Render shortcode
     */
    public function render_shortcode($atts) {
        static $gallery_instance = 0;
        $gallery_instance++;

        $atts = shortcode_atts(array(
            'category'    => '',
            'limit'       => -1,
            'columns'     => '',      // Override "cards per row" from settings
            'design'      => '',      // Override card design from settings
            'filter'      => '',      // Override category filter style from settings
            'modal'       => '',      // Override case popup layout from settings
            'show_filter' => 'yes',
        ), $atts, 'ekwa_gallery');

        // Get cases data
        $cases = $this->get_cases_data($atts);
        $categories = $this->get_categories_tree();

        // Ensure assets are loaded (no-op if wp_enqueue_scripts already did it)
        $this->enqueue_frontend_assets('gallery');

        // Get settings for card design
        $settings = get_option('ekwa_bag_settings', array());
        $perf = $this->get_perf_settings();
        $card_design = self::sanitize_choice(
            $atts['design'] !== '' ? $atts['design'] : ($settings['card_design'] ?? ''),
            self::get_card_designs(),
            'stacked'
        );
        $filter_style = self::sanitize_choice(
            $atts['filter'] !== '' ? $atts['filter'] : ($settings['filter_style'] ?? ''),
            self::get_filter_styles(),
            'tags'
        );
        $modal_layout = self::sanitize_choice(
            $atts['modal'] !== '' ? $atts['modal'] : ($settings['modal_layout'] ?? ''),
            self::get_modal_layouts(),
            'classic'
        );
        $show_labels = isset($settings['show_before_after_labels']) ? $settings['show_before_after_labels'] : 1;
        $show_case_title = isset($settings['show_case_title']) ? $settings['show_case_title'] : 1;
        $show_card_description = isset($settings['show_card_description']) ? $settings['show_card_description'] : 1;
        $transparent_bg = isset($settings['transparent_bg']) ? $settings['transparent_bg'] : 1;
        $mobile_filter_style = self::sanitize_choice(
            $settings['mobile_filter_style'] ?? '',
            array('dropdown', 'scroll', 'compact', 'wrap'),
            'dropdown'
        );

        // Cards per row: shortcode attribute wins over the saved setting
        $cards_per_row = $atts['columns'] !== '' ? absint($atts['columns']) : absint($settings['cards_per_row'] ?? 3);
        $cards_per_row = min(6, max(1, $cards_per_row));

        // Use inline script to pass data reliably
        $json_data = wp_json_encode(array(
            'ajaxUrl'           => admin_url('admin-ajax.php'),
            'nonce'             => wp_create_nonce('ekwa_bag_frontend_nonce'),
            'cases'             => $cases,
            'categories'        => $categories,
            'cardDesign'        => $card_design,
            'filterStyle'       => $filter_style,
            'modalLayout'       => $modal_layout,
            'showLabels'        => $show_labels,
            'showCaseTitle'     => $show_case_title,
            'showCardDescription' => $show_card_description,
            'mobileFilterStyle' => $mobile_filter_style,
            'lazyLoad'          => $perf['lazyload'],
        ));

        // Each shortcode instance gets its own bucket so several galleries can
        // live on the same page; ekwaBagFrontend stays as the first instance
        // for backwards compatibility.
        $inline = 'window.ekwaBagData = window.ekwaBagData || {}; window.ekwaBagData[' . $gallery_instance . '] = ' . $json_data . ';';
        if ($gallery_instance === 1) {
            $inline .= ' var ekwaBagFrontend = window.ekwaBagData[1];';
        }
        wp_add_inline_script('ekwa-bag-gallery', $inline, 'before');

        ob_start();
        include EKWA_BAG_PLUGIN_DIR . 'includes/frontend/gallery-template.php';
        return ob_get_clean();
    }

    /**
     * Available gallery card designs
     */
    public static function get_card_designs() {
        return array('stacked', 'side-by-side', 'overlay', 'minimal', 'masonry', 'slider', 'diagonal', 'polaroid', 'spotlight');
    }

    /**
     * Available category filter styles
     */
    public static function get_filter_styles() {
        return array('tags', 'dropdown', 'tabs', 'sidebar');
    }

    /**
     * Available case popup (modal) layouts
     */
    public static function get_modal_layouts() {
        return array('classic', 'split', 'immersive', 'lightbox', 'studio', 'framed');
    }

    /**
     * How the two photos sit inside a single combined image
     */
    public static function get_combined_layouts() {
        return array('auto', 'horizontal', 'vertical');
    }

    /**
     * Resolve a combined image to 'horizontal' or 'vertical'.
     *
     * On 'auto' the aspect ratio decides: two photos placed side by side
     * always make a wide image, two stacked always make a tall one.
     */
    public static function resolve_combined_layout($preference, $width, $height) {
        if ($preference === 'horizontal' || $preference === 'vertical') {
            return $preference;
        }

        $width  = (int) $width;
        $height = (int) $height;

        return ($width && $height && $height > $width) ? 'vertical' : 'horizontal';
    }

    /**
     * The combined-image layout chosen for one case, falling back to the
     * site-wide default when the case is left on "inherit".
     */
    private function get_case_combined_layout($post_id, $settings) {
        $layout = get_post_meta($post_id, '_ekwa_bag_combined_layout', true);

        if (in_array($layout, self::get_combined_layouts(), true)) {
            return $layout;
        }

        return self::sanitize_choice($settings['combined_layout'] ?? '', self::get_combined_layouts(), 'auto');
    }

    /**
     * Return $value when it is one of $allowed, otherwise $default
     */
    public static function sanitize_choice($value, $allowed, $default) {
        $value = is_string($value) ? sanitize_text_field($value) : '';
        return in_array($value, $allowed, true) ? $value : $default;
    }
    
    /**
     * Render category carousel shortcode
     */
    public function render_carousel_shortcode($atts) {
        static $carousel_instance = 0;
        $carousel_instance++;
        
        $atts = shortcode_atts(array(
            'category'         => '',    // Category slug - if empty, auto-detect from page slug
            'limit'            => -1,
            'per_page'         => '',    // Override slides to show (desktop)
            'per_page_tablet'  => '',    // Override tablet slides
            'per_page_mobile'  => '',    // Override mobile slides
            'show_arrows'      => '',    // Override arrows setting
            'show_dots'        => '',    // Override dots setting
            'autoplay'         => '',    // Override autoplay setting
            'title'            => '',    // Override carousel title
            'modal'            => '',    // Override case popup layout from settings
        ), $atts, 'ekwa_category_carousel');
        
        // Auto-detect category from page slug if not set
        $category_slug = $atts['category'];
        $show_category_filter = false;
        if ($category_slug === 'all') {
            $category_slug = ''; // Fetch all cases
            $show_category_filter = true;
        } elseif (empty($category_slug)) {
            $category_slug = $this->detect_category_from_page_slug();
        }
        
        // Get cases filtered by category
        $carousel_atts = array(
            'category' => $category_slug,
            'limit'    => $atts['limit'],
        );
        $carousel_cases = $this->get_cases_data($carousel_atts);
        $categories = $this->get_categories_tree();
        
        // Settings
        $settings = get_option('ekwa_bag_settings', array());
        $carousel_settings = isset($settings['carousel']) ? $settings['carousel'] : array();
        $show_labels = isset($settings['show_before_after_labels']) ? $settings['show_before_after_labels'] : 1;

        // The case popup is the gallery's, in the same layout and with the
        // same title setting, so a case looks the same wherever it opens.
        $modal_layout = self::sanitize_choice(
            $atts['modal'] !== '' ? $atts['modal'] : ($settings['modal_layout'] ?? ''),
            self::get_modal_layouts(),
            'classic'
        );
        $show_case_title = isset($settings['show_case_title']) ? $settings['show_case_title'] : 1;
        
        // Resolve responsive per_page (shortcode attr > admin setting > default)
        $per_page_desktop = !empty($atts['per_page']) ? absint($atts['per_page']) : (isset($carousel_settings['per_page_desktop']) ? absint($carousel_settings['per_page_desktop']) : 3);
        $per_page_tablet = !empty($atts['per_page_tablet']) ? absint($atts['per_page_tablet']) : (isset($carousel_settings['per_page_tablet']) ? absint($carousel_settings['per_page_tablet']) : 2);
        $per_page_mobile = !empty($atts['per_page_mobile']) ? absint($atts['per_page_mobile']) : (isset($carousel_settings['per_page_mobile']) ? absint($carousel_settings['per_page_mobile']) : 1);
        $show_arrows = $atts['show_arrows'] !== '' ? ($atts['show_arrows'] === 'yes' ? 1 : 0) : (isset($carousel_settings['show_arrows']) ? $carousel_settings['show_arrows'] : 1);
        $show_dots = $atts['show_dots'] !== '' ? ($atts['show_dots'] === 'yes' ? 1 : 0) : (isset($carousel_settings['show_dots']) ? $carousel_settings['show_dots'] : 1);
        $autoplay = $atts['autoplay'] !== '' ? ($atts['autoplay'] === 'yes' ? 1 : 0) : (isset($carousel_settings['autoplay']) ? $carousel_settings['autoplay'] : 0);
        $autoplay_speed = isset($carousel_settings['autoplay_speed']) ? absint($carousel_settings['autoplay_speed']) : 5000;
        
        // Override title if set in shortcode
        if (!empty($atts['title'])) {
            $settings['carousel']['title_text'] = $atts['title'];
        }
        
        // Enqueue assets (no-op if wp_enqueue_scripts already did it)
        $this->enqueue_frontend_assets('carousel');
        
        // Pass data via inline script for this instance
        $carousel_instance_id = $carousel_instance;
        
        // Custom card template
        $custom_template_enabled = isset($carousel_settings['custom_card_template_enabled']) ? $carousel_settings['custom_card_template_enabled'] : 0;
        $custom_card_template = isset($carousel_settings['custom_card_template']) ? $carousel_settings['custom_card_template'] : '';
        
        // wp_json_encode() copes with stray invalid UTF-8 in a title or
        // description, where json_encode() returns false and the carousel
        // script would fail on "var ... = ;".
        $json_data = wp_json_encode(array(
            'cases'           => $carousel_cases,
            'categories'      => $categories,
            'slidesToShow'    => $per_page_desktop,
            'slidesTablet'    => $per_page_tablet,
            'slidesMobile'    => $per_page_mobile,
            'showArrows'      => $show_arrows ? '1' : '0',
            'showDots'        => $show_dots ? '1' : '0',
            'autoplay'        => $autoplay ? '1' : '0',
            'autoplaySpeed'   => $autoplay_speed,
            'showLabels'      => $show_labels,
            'modalLayout'     => $modal_layout,
            'showCaseTitle'   => $show_case_title,
            'showCategoryFilter' => $show_category_filter ? '1' : '0',
            'customTemplateEnabled' => $custom_template_enabled ? '1' : '0',
            'customCardTemplate'    => $custom_card_template,
        ));
        
        wp_add_inline_script('ekwa-bag-carousel', 'var ekwaBagCarousel_' . $carousel_instance_id . ' = ' . $json_data . ';', 'before');
        
        ob_start();
        include EKWA_BAG_PLUGIN_DIR . 'includes/frontend/carousel-template.php';
        return ob_get_clean();
    }
    
    /**
     * Detect category slug from the current page slug
     */
    private function detect_category_from_page_slug() {
        global $post;
        
        if (!is_a($post, 'WP_Post')) {
            return '';
        }
        
        $page_slug = $post->post_name;
        
        if (empty($page_slug)) {
            return '';
        }
        
        // Check if there's a taxonomy term matching this page slug
        $term = get_term_by('slug', $page_slug, 'ekwa_bag_category');
        if ($term && !is_wp_error($term)) {
            return $term->slug;
        }
        
        // Also try matching partial slugs (e.g., page "teeth-whitening-results" -> term "teeth-whitening")
        $all_terms = get_terms(array(
            'taxonomy'   => 'ekwa_bag_category',
            'hide_empty' => false,
        ));
        
        if (!is_wp_error($all_terms)) {
            foreach ($all_terms as $term) {
                // Check if page slug contains the term slug
                if (strpos($page_slug, $term->slug) !== false) {
                    return $term->slug;
                }
            }
        }
        
        return '';
    }
    
    /**
     * Get cases data for frontend
     */
    private function get_cases_data($atts = array()) {
        $settings = get_option('ekwa_bag_settings', array());
        $args = array(
            'post_type'      => 'ekwa_bag_case',
            'post_status'    => 'publish',
            'posts_per_page' => isset($atts['limit']) ? intval($atts['limit']) : -1,
            'orderby'        => 'menu_order date',
            'order'          => 'ASC',
        );
        
        if (!empty($atts['category'])) {
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'ekwa_bag_category',
                    'field'    => 'slug',
                    'terms'    => explode(',', $atts['category']),
                )
            );
        }
        
        $query = new WP_Query($args);
        $cases = array();

        $this->prime_case_attachments($query->posts);

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $post_id = get_the_ID();
                
                // Get categories
                $terms = get_the_terms($post_id, 'ekwa_bag_category');
                $mainCat = '';
                $subCat = '';
                
                if ($terms && !is_wp_error($terms)) {
                    foreach ($terms as $term) {
                        if ($term->parent == 0) {
                            $mainCat = $term->slug;
                        } else {
                            $subCat = $term->slug;
                            // If only subcategory is assigned, get the parent as mainCat
                            if (empty($mainCat)) {
                                $parent_term = get_term($term->parent, 'ekwa_bag_category');
                                if ($parent_term && !is_wp_error($parent_term)) {
                                    $mainCat = $parent_term->slug;
                                }
                            }
                        }
                    }
                }
                
                // Get image sets
                $image_sets = get_post_meta($post_id, '_ekwa_bag_image_sets', true);
                $sets = array();
                $combined_layout_pref = $this->get_case_combined_layout($post_id, $settings);
                
                if (!empty($image_sets) && is_array($image_sets)) {
                    foreach ($image_sets as $set) {
                        // Check if this is a single combined image or separate before/after
                        if (isset($set['single_image'])) {
                            // Single combined image mode - use same image for both before and after
                            $single_id = absint($set['single_image']);
                            
                            if ($single_id) {
                                // Use watermarked URL if available
                                $image_url = $this->watermark ? $this->watermark->get_display_url($single_id, 'large') : null;
                                if (!$image_url) {
                                    $image_url = wp_get_attachment_image_url($single_id, 'large');
                                    if (!$image_url) $image_url = wp_get_attachment_image_url($single_id, 'full');
                                }
                                
                                if ($image_url) {
                                    $image_alt = get_post_meta($single_id, '_wp_attachment_image_alt', true);
                                    $image_meta = wp_get_attachment_metadata($single_id);
                                    
                                    $image_width = $image_height = '';
                                    if (!empty($image_meta['sizes']['large'])) {
                                        $image_width = $image_meta['sizes']['large']['width'];
                                        $image_height = $image_meta['sizes']['large']['height'];
                                    } elseif (!empty($image_meta['width']) && !empty($image_meta['height'])) {
                                        $image_width = $image_meta['width'];
                                        $image_height = $image_meta['height'];
                                    }
                                    
                                    // Use the single combined image
                                    $sets[] = array(
                                        'before' => $image_url,
                                        'after'  => $image_url,
                                        'beforeAlt' => self::plain_text($image_alt ?: get_the_title($single_id)),
                                        'afterAlt' => self::plain_text($image_alt ?: get_the_title($single_id)),
                                        'beforeWidth' => $image_width,
                                        'beforeHeight' => $image_height,
                                        'afterWidth' => $image_width,
                                        'afterHeight' => $image_height,
                                        'isCombined' => true,
                                        'combinedLayout' => self::resolve_combined_layout($combined_layout_pref, $image_width, $image_height),
                                    );
                                }
                            }
                        } else {
                            // Separate before/after images mode
                            $before_id = isset($set['before']) ? absint($set['before']) : 0;
                            $after_id = isset($set['after']) ? absint($set['after']) : 0;
                        
                        if ($before_id && $after_id) {
                            // Use watermarked URLs if available (with cache busting)
                            $before_url = $this->watermark ? $this->watermark->get_display_url($before_id, 'large') : null;
                            if (!$before_url) {
                                $before_url = wp_get_attachment_image_url($before_id, 'large');
                                if (!$before_url) $before_url = wp_get_attachment_image_url($before_id, 'full');
                            }

                            $after_url = $this->watermark ? $this->watermark->get_display_url($after_id, 'large') : null;
                            if (!$after_url) {
                                $after_url = wp_get_attachment_image_url($after_id, 'large');
                                if (!$after_url) $after_url = wp_get_attachment_image_url($after_id, 'full');
                            }

                            if ($before_url && $after_url) {
                                // Get image metadata for alt text and dimensions
                                $before_alt = get_post_meta($before_id, '_wp_attachment_image_alt', true);
                                $after_alt = get_post_meta($after_id, '_wp_attachment_image_alt', true);
                                $before_meta = wp_get_attachment_metadata($before_id);
                                $after_meta = wp_get_attachment_metadata($after_id);
                                
                                // Get dimensions for the 'large' size (or fall back to full size)
                                $before_width = $before_height = $after_width = $after_height = '';
                                
                                if (!empty($before_meta['sizes']['large'])) {
                                    $before_width = $before_meta['sizes']['large']['width'];
                                    $before_height = $before_meta['sizes']['large']['height'];
                                } elseif (!empty($before_meta['width']) && !empty($before_meta['height'])) {
                                    $before_width = $before_meta['width'];
                                    $before_height = $before_meta['height'];
                                }
                                
                                if (!empty($after_meta['sizes']['large'])) {
                                    $after_width = $after_meta['sizes']['large']['width'];
                                    $after_height = $after_meta['sizes']['large']['height'];
                                } elseif (!empty($after_meta['width']) && !empty($after_meta['height'])) {
                                    $after_width = $after_meta['width'];
                                    $after_height = $after_meta['height'];
                                }
                                
                                $sets[] = array(
                                    'before' => $before_url,
                                    'after'  => $after_url,
                                    'beforeAlt' => self::plain_text($before_alt ?: get_the_title($before_id)),
                                    'afterAlt' => self::plain_text($after_alt ?: get_the_title($after_id)),
                                    'beforeWidth' => $before_width,
                                    'beforeHeight' => $before_height,
                                    'afterWidth' => $after_width,
                                    'afterHeight' => $after_height,
                                );
                            }
                        }
                        } // End of else block for separate before/after images
                    }
                }
                
                // Only include cases that have at least one valid image set
                if (!empty($sets)) {
                    $cases[] = array(
                        'id'      => $post_id,
                        'title'   => self::plain_text(get_the_title()),
                        'mainCat' => $mainCat ?: 'uncategorized',
                        'subCat'  => $subCat,
                        'desc'    => self::plain_text(get_the_content()),
                        'sets'    => $sets,
                        'video'   => self::parse_video_url(get_post_meta($post_id, '_ekwa_bag_video_url', true)),
                    );
                }
            }
            wp_reset_postdata();
        }
        
        return $cases;
    }
    
    /**
     * Load every attachment the cases use, and its meta, in two queries.
     *
     * Building the front-end data reads each image's URL, title, alt text,
     * metadata and watermark status. Without this, every image costs a few
     * database queries of its own - hundreds on a large gallery.
     */
    private function prime_case_attachments($posts) {
        if (empty($posts) || !function_exists('_prime_post_caches')) {
            return;
        }

        $ids = array();
        foreach ($posts as $post) {
            $sets = get_post_meta($post->ID, '_ekwa_bag_image_sets', true);
            if (!is_array($sets)) {
                continue;
            }
            foreach ($sets as $set) {
                if (!is_array($set)) {
                    continue;
                }
                foreach (array('single_image', 'before', 'after') as $key) {
                    if (!empty($set[$key])) {
                        $ids[] = absint($set[$key]);
                    }
                }
            }
        }

        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids) {
            _prime_post_caches($ids, false, true);
        }
    }

    /**
     * Plain text for the front-end JSON.
     *
     * Titles come out of get_the_title() texturized (& -> &#038;, - -> &#8211;)
     * and post content and term names are stored with &amp;. The scripts escape
     * every value they print, so anything still encoded here shows up on the
     * page as a literal entity code. Tags are stripped before and after
     * decoding so an encoded "&lt;b&gt;" cannot come back as markup either.
     */
    public static function plain_text($value) {
        $value = html_entity_decode(wp_strip_all_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return wp_strip_all_tags($value);
    }

    /**
     * Turn a case's video link into something the popup can play.
     *
     * Accepts YouTube links (watch, youtu.be, shorts, live, embed), Vimeo
     * links (including unlisted ones with a privacy hash) and direct links to
     * a video file such as an MP4 from the media library. Returns null for
     * anything else, so an unrecognised link simply shows no video.
     *
     * The player sits in the popup under the photos, so it never autoplays:
     * the visitor presses play on the player itself.
     *
     * @return array|null { type: youtube|vimeo|file, src: string }
     */
    public static function parse_video_url($url) {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (preg_match('~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/|v/)|youtu\.be/)([A-Za-z0-9_-]{11})~i', $url, $m)) {
            return array(
                'type' => 'youtube',
                'src'  => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0&playsinline=1',
            );
        }

        if (preg_match('~vimeo\.com/(?:[^?#]*?/)?(\d+)(?:/([0-9a-f]{6,}))?(?=[/?#]|$)~i', $url, $m)) {
            $hash = isset($m[2]) ? $m[2] : '';
            if ($hash === '' && preg_match('~[?&]h=([0-9a-f]+)~i', $url, $h)) {
                $hash = $h[1];
            }

            return array(
                'type' => 'vimeo',
                'src'  => 'https://player.vimeo.com/video/' . $m[1] . '?dnt=1' . ($hash !== '' ? '&h=' . $hash : ''),
            );
        }

        $scheme = strtolower((string) wp_parse_url($url, PHP_URL_SCHEME));
        $path   = (string) wp_parse_url($url, PHP_URL_PATH);

        if (in_array($scheme, array('http', 'https'), true) && preg_match('~\.(mp4|m4v|webm|ogv|mov)$~i', $path)) {
            return array(
                'type' => 'file',
                'src'  => esc_url_raw($url),
            );
        }

        return null;
    }

    /**
     * Get categories tree for frontend
     */
    private function get_categories_tree() {
        $tree = array(
            'all' => array(
                'label'   => __('All', 'ekwa-before-after-gallery'),
                'subCats' => array()
            )
        );
        
        $parent_terms = get_terms(array(
            'taxonomy'   => 'ekwa_bag_category',
            'hide_empty' => false,
            'parent'     => 0,
        ));
        
        if (!is_wp_error($parent_terms)) {
            foreach ($parent_terms as $parent) {
                $children = get_terms(array(
                    'taxonomy'   => 'ekwa_bag_category',
                    'hide_empty' => false,
                    'parent'     => $parent->term_id,
                ));
                
                $subCats = array();
                if (!is_wp_error($children)) {
                    foreach ($children as $child) {
                        $subCats[] = array(
                            'key'   => $child->slug,
                            'label' => self::plain_text($child->name),
                        );
                    }
                }
                
                $tree[$parent->slug] = array(
                    'label'   => self::plain_text($parent->name),
                    'subCats' => $subCats,
                );
            }
        }
        
        return $tree;
    }
    
    /**
     * Add meta boxes
     */
    public function add_meta_boxes() {
        add_meta_box(
            'ekwa_bag_image_sets',
            __('Before & After Image Sets', 'ekwa-before-after-gallery'),
            array($this, 'render_image_sets_meta_box'),
            'ekwa_bag_case',
            'normal',
            'high'
        );

        add_meta_box(
            'ekwa_bag_case_video',
            __('Case Video', 'ekwa-before-after-gallery'),
            array($this, 'render_video_meta_box'),
            'ekwa_bag_case',
            'normal',
            'default'
        );
    }

    /**
     * Render the case video meta box
     *
     * The nonce printed by the image sets box covers this field too.
     */
    public function render_video_meta_box($post) {
        $video_url = (string) get_post_meta($post->ID, '_ekwa_bag_video_url', true);
        ?>
        <div class="ekwa-bag-video-field">
            <label for="ekwa_bag_video_url" class="screen-reader-text"><?php esc_html_e('Video link', 'ekwa-before-after-gallery'); ?></label>
            <div class="ekwa-bag-video-input-row">
                <input type="url" name="ekwa_bag_video_url" id="ekwa_bag_video_url" class="large-text" value="<?php echo esc_attr($video_url); ?>" placeholder="https://www.youtube.com/watch?v=..." spellcheck="false">
                <button type="button" class="button ekwa-bag-video-select"><?php esc_html_e('Media Library', 'ekwa-before-after-gallery'); ?></button>
                <button type="button" class="button-link ekwa-bag-video-clear"><?php esc_html_e('Clear', 'ekwa-before-after-gallery'); ?></button>
            </div>
            <p class="ekwa-bag-video-status" aria-live="polite"></p>
            <p class="description"><?php esc_html_e('Paste a YouTube or Vimeo link, or pick an MP4 from the Media Library. The video is shown in the case popup, under the photos.', 'ekwa-before-after-gallery'); ?></p>
        </div>
        <?php
    }
    
    /**
     * Render image sets meta box
     */
    public function render_image_sets_meta_box($post) {
        wp_nonce_field('ekwa_bag_save_meta', 'ekwa_bag_meta_nonce');
        $image_sets = get_post_meta($post->ID, '_ekwa_bag_image_sets', true);
        
        // Get the pair_as_one_image setting
        $settings = get_option('ekwa_bag_settings', array());
        $pair_as_one_image = isset($settings['pair_as_one_image']) ? $settings['pair_as_one_image'] : 0;

        // Per-case combined layout ('' = follow the site-wide default)
        $combined_layout = get_post_meta($post->ID, '_ekwa_bag_combined_layout', true);
        if (!in_array($combined_layout, self::get_combined_layouts(), true)) {
            $combined_layout = '';
        }
        $combined_layout_default = self::sanitize_choice(
            $settings['combined_layout'] ?? '',
            self::get_combined_layouts(),
            'auto'
        );

        if (empty($image_sets) || !is_array($image_sets)) {
            if ($pair_as_one_image) {
                $image_sets = array(array('single_image' => ''));
            } else {
                $image_sets = array(array('before' => '', 'after' => ''));
            }
        }
        $image_sets = array_values(array_filter($image_sets, 'is_array'));

        // Each set is edited in the shape it was saved in. The gallery
        // setting only decides the shape of new sets - a case imported or
        // created before the setting was switched keeps its photos.
        $has_single_sets = false;
        $has_pair_sets   = false;
        foreach ($image_sets as $set) {
            if (self::is_single_image_set($set)) {
                $has_single_sets = true;
            } else {
                $has_pair_sets = true;
            }
        }
        $mixed_mode = $pair_as_one_image ? $has_pair_sets : $has_single_sets;

        include EKWA_BAG_PLUGIN_DIR . 'includes/admin/meta-box-image-sets.php';
    }

    /**
     * Is this stored image set a single combined image (as opposed to a
     * separate before/after pair)? Matches how get_cases_data() reads it.
     */
    public static function is_single_image_set($set) {
        return is_array($set) && array_key_exists('single_image', $set);
    }
    
    /**
     * Save meta boxes
     */
    public function save_meta_boxes($post_id) {
        // Verify nonce
        if (!isset($_POST['ekwa_bag_meta_nonce']) || !wp_verify_nonce($_POST['ekwa_bag_meta_nonce'], 'ekwa_bag_save_meta')) {
            return;
        }
        
        // Check autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Check permissions
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // Save the per-case combined image layout ('' = site-wide default)
        if (isset($_POST['ekwa_bag_combined_layout'])) {
            $layout = sanitize_text_field(wp_unslash($_POST['ekwa_bag_combined_layout']));

            if (in_array($layout, self::get_combined_layouts(), true)) {
                update_post_meta($post_id, '_ekwa_bag_combined_layout', $layout);
            } else {
                delete_post_meta($post_id, '_ekwa_bag_combined_layout');
            }
        }

        // Save the case video link
        if (isset($_POST['ekwa_bag_video_url'])) {
            $video_url = esc_url_raw(trim(wp_unslash($_POST['ekwa_bag_video_url'])));

            if ($video_url !== '') {
                update_post_meta($post_id, '_ekwa_bag_video_url', $video_url);
            } else {
                delete_post_meta($post_id, '_ekwa_bag_video_url');
            }
        }

        // Save image sets
        if (isset($_POST['ekwa_bag_image_sets']) && is_array($_POST['ekwa_bag_image_sets'])) {
            $image_sets = array();
            foreach (wp_unslash($_POST['ekwa_bag_image_sets']) as $set) {
                if (!is_array($set)) {
                    continue;
                }

                // Each set keeps the shape its fields were posted in, whatever
                // the gallery setting says now. Reading the setting here used
                // to drop every set of a case saved in the other mode.
                if (self::is_single_image_set($set)) {
                    $single_id = absint($set['single_image']);
                    if ($single_id) {
                        $image_sets[] = array(
                            'single_image' => $single_id,
                        );
                    }
                } else {
                    $before_id = absint($set['before'] ?? 0);
                    $after_id  = absint($set['after'] ?? 0);
                    if ($before_id || $after_id) {
                        $image_sets[] = array(
                            'before' => $before_id,
                            'after'  => $after_id,
                        );
                    }
                }
            }
            update_post_meta($post_id, '_ekwa_bag_image_sets', $image_sets);
            
            // Auto-apply watermarks if enabled - run directly
            if ($this->watermark && $this->watermark->is_enabled()) {
                $this->watermark->apply_watermarks_to_case($post_id);
            }
        }
    }
    
    /**
     * AJAX: unpack an uploaded gallery ZIP and return what it would create.
     *
     * Nothing is written to the database here - the response is a preview the
     * user confirms before ajax_import_run() does the work.
     */
    public function ajax_import_prepare() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');

        if (!current_user_can('manage_options') || !current_user_can('upload_files')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }

        if (empty($_FILES['import_file'])) {
            wp_send_json_error(array('message' => __('No archive was received. The file may be larger than this server accepts.', 'ekwa-before-after-gallery')));
        }

        $options = array(
            'image_mode'      => sanitize_text_field(wp_unslash($_POST['image_mode'] ?? 'auto')),
            'duplicates'      => sanitize_text_field(wp_unslash($_POST['duplicates'] ?? 'skip')),
            'post_status'     => sanitize_text_field(wp_unslash($_POST['post_status'] ?? 'publish')),
            'combined_layout' => sanitize_text_field(wp_unslash($_POST['combined_layout'] ?? '')),
            'apply_setting'   => !empty($_POST['apply_setting']),
        );

        $plan = $this->importer->prepare($_FILES['import_file'], $options);

        if (is_wp_error($plan)) {
            wp_send_json_error(array('message' => $plan->get_error_message()));
        }

        wp_send_json_success(array(
            'token'      => $plan['token'],
            'source'     => $plan['source'],
            'imageMode'  => $plan['options']['image_mode'],
            'stats'      => $plan['stats'],
            'warnings'   => $plan['warnings'],
            'categories' => $this->summarise_import_categories($plan),
        ));
    }

    /**
     * Group a prepared plan's cases by category for the preview table.
     */
    private function summarise_import_categories($plan) {
        $rows = array();

        foreach ($plan['categories'] as $slug => $category) {
            $existing = get_term_by('slug', $slug, 'ekwa_bag_category');

            $rows[$slug] = array(
                'name'     => $category['name'],
                'slug'     => $slug,
                'isNew'    => !($existing instanceof WP_Term),
                'cases'    => array(),
                'caseCount' => 0,
            );
        }

        foreach ($plan['cases'] as $case) {
            if (!isset($rows[$case['category']])) {
                continue;
            }

            $rows[$case['category']]['caseCount']++;

            // Only the first few titles are shown; the rest are counted.
            if (count($rows[$case['category']]['cases']) < 4) {
                $rows[$case['category']]['cases'][] = array(
                    'title' => $case['title'],
                    'sets'  => count($case['sets']),
                );
            }
        }

        return array_values($rows);
    }

    /**
     * AJAX: import one slice of a prepared plan.
     */
    public function ajax_import_run() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');

        if (!current_user_can('manage_options') || !current_user_can('upload_files')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }

        $token  = sanitize_text_field(wp_unslash($_POST['token'] ?? ''));
        $offset = absint($_POST['offset'] ?? 0);
        $limit  = absint($_POST['limit'] ?? 3);

        $result = $this->importer->process_batch($token, $offset, $limit);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success($result);
    }

    /**
     * AJAX: throw away a prepared import the user backed out of.
     */
    public function ajax_import_cancel() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }

        $this->importer->cleanup(sanitize_text_field(wp_unslash($_POST['token'] ?? '')));

        wp_send_json_success();
    }

    /**
     * Remove the watermarked copy of an image that is being deleted from the
     * media library, so it is not left behind in the uploads folder.
     */
    public function delete_watermarked_copy($attachment_id) {
        if ($this->watermark && $this->watermark->is_watermarked($attachment_id)) {
            $this->watermark->remove_watermark($attachment_id);
        }
    }

    /**
     * Auto-apply watermarks to case images
     */
    public function auto_watermark_case($post_id) {
        if ($this->watermark && $this->watermark->is_enabled()) {
            $this->watermark->apply_watermarks_to_case($post_id);
        }
    }
    
    /**
     * AJAX handler to get cases
     */
    public function ajax_get_cases() {
        check_ajax_referer('ekwa_bag_frontend_nonce', 'nonce');
        
        $cases = $this->get_cases_data();
        $categories = $this->get_categories_tree();
        
        wp_send_json_success(array(
            'cases'      => $cases,
            'categories' => $categories,
        ));
    }
    
    /**
     * Kept for backwards compatibility - the colours are now attached to the
     * stylesheet by enqueue_frontend_assets(), so nothing is printed here.
     */
    public function output_dynamic_css() {
    }

    /**
     * The colour rules wrapped in a <style> tag, at most once per request.
     *
     * Kept for backwards compatibility; the plugin itself no longer prints
     * this tag (see enqueue_frontend_assets()).
     */
    public function get_dynamic_css_tag() {
        static $printed = false;

        if ($printed) {
            return '';
        }
        $printed = true;

        return '<style id="ekwa-bag-dynamic-css">' . $this->get_dynamic_css() . '</style>';
    }

    /**
     * Colour variables picked in the settings screen.
     *
     * The two portal classes are listed too: the gallery and carousel
     * scripts move their dialogs out to <body>, where they no longer inherit
     * the wrapper's variables.
     */
    public function get_dynamic_css() {
        static $css = null;

        if ($css !== null) {
            return $css;
        }

        $defaults = array(
            'color_bg'          => '#f5f3f0',
            'color_card_bg'     => '#ffffff',
            'color_text'        => '#1a1a1a',
            'color_text_soft'   => '#777777',
            'color_accent'      => '#c9a87c',
            'color_accent_dark' => '#b08d5b',
            'color_border'      => '#e8e4df',
        );
        $settings = wp_parse_args(get_option('ekwa_bag_settings', array()), $defaults);

        $vars = '';
        foreach ($defaults as $key => $fallback) {
            $color = sanitize_hex_color($settings[$key]);
            $name  = '--ekwa-' . str_replace(array('color_', '_'), array('', '-'), $key);
            $vars .= sprintf('%s: %s;', $name, esc_attr($color ? $color : $fallback));
        }

        $css = sprintf(
            '.ekwa-bag-wrapper,.ekwa-bag-carousel-wrapper,.ekwa-bag-modal-portal{%s}',
            $vars
        );

        return $css;
    }
    
    /**
     * AJAX handler for bulk watermark
     */
    public function ajax_bulk_watermark() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }
        
        // Reload settings before bulk operation
        $this->watermark->reload_settings();
        
        // Check if watermark is properly configured
        if (!$this->watermark->is_enabled()) {
            wp_send_json_error(array('message' => __('Watermark is not enabled. Please enable it in settings first.', 'ekwa-before-after-gallery')));
        }
        
        $results = $this->watermark->bulk_apply_watermarks();
        
        // Include detailed error info
        if (!empty($results['errors'])) {
            $results['error_details'] = $results['errors'][0]['error'] ?? 'Unknown error';
        }
        
        wp_send_json_success($results);
    }
    
    /**
     * AJAX handler for removing watermarks
     */
    public function ajax_remove_watermarks() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }
        
        $results = $this->watermark->bulk_remove_watermarks();
        
        wp_send_json_success($results);
    }
    
    /**
     * Token used for update checks: the wp-config.php constant, else the
     * saved option. Empty string when neither is set.
     */
    public static function get_github_token() {
        if (defined('EKWA_BAG_GITHUB_TOKEN')) {
            return trim((string) EKWA_BAG_GITHUB_TOKEN);
        }
        return trim((string) get_option('ekwa_bag_github_token', ''));
    }

    /**
     * Shape of a GitHub personal access token (classic "ghp_..." or
     * fine-grained "github_pat_..."), used to catch paste mistakes.
     */
    public static function is_github_token_format($token) {
        return (bool) preg_match('/^[A-Za-z0-9_]{20,255}$/', (string) $token);
    }

    /**
     * AJAX: report GitHub API quota for a token (the one typed into the
     * field, else the active one) or for this server's anonymous calls.
     * The /rate_limit endpoint itself does not use up any quota.
     */
    public function ajax_test_github_token() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }

        $typed = isset($_POST['token']) ? trim(sanitize_text_field(wp_unslash($_POST['token']))) : '';
        $token = $typed !== '' ? $typed : self::get_github_token();

        if ($token !== '' && !self::is_github_token_format($token)) {
            wp_send_json_error(array('message' => __('That does not look like a GitHub token. Tokens start with "ghp_" or "github_pat_" and contain only letters, numbers and underscores.', 'ekwa-before-after-gallery')));
        }

        $headers = array(
            'Accept'     => 'application/vnd.github+json',
            'User-Agent' => 'EKWA-Before-After-Gallery/' . EKWA_BAG_VERSION,
        );
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $response = wp_remote_get('https://api.github.com/rate_limit', array(
            'timeout' => 15,
            'headers' => $headers,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array(
                /* translators: %s: error message */
                'message' => sprintf(__('Could not reach GitHub: %s', 'ekwa-before-after-gallery'), $response->get_error_message()),
            ));
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code === 401) {
            wp_send_json_error(array('message' => __('GitHub rejected this token (401). It may be mistyped, expired or revoked.', 'ekwa-before-after-gallery')));
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $core = isset($body['resources']['core']) ? $body['resources']['core'] : null;

        if ($code !== 200 || !is_array($core)) {
            wp_send_json_error(array(
                /* translators: %d: HTTP status code */
                'message' => sprintf(__('GitHub answered with HTTP %d.', 'ekwa-before-after-gallery'), $code),
            ));
        }

        $reset = isset($core['reset']) ? (int) $core['reset'] : 0;

        wp_send_json_success(array(
            'authenticated' => $token !== '',
            'source'        => $typed !== '' ? 'typed' : (defined('EKWA_BAG_GITHUB_TOKEN') ? 'constant' : ($token !== '' ? 'saved' : 'none')),
            'limit'         => (int) ($core['limit'] ?? 0),
            'remaining'     => (int) ($core['remaining'] ?? 0),
            'resetIn'       => $reset ? human_time_diff(time(), $reset) : '',
        ));
    }

    /**
     * AJAX handler for exporting settings
     */
    public function ajax_export_settings() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }
        
        $settings = get_option('ekwa_bag_settings', array());
        
        wp_send_json_success(array(
            'settings' => $settings,
            'version'  => EKWA_BAG_VERSION,
            'exported' => current_time('mysql'),
        ));
    }
    
    /**
     * AJAX handler for importing settings
     */
    public function ajax_import_settings() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }
        
        $import_data = isset($_POST['import_data']) ? json_decode(stripslashes($_POST['import_data']), true) : null;
        
        if (!$import_data || !isset($import_data['settings'])) {
            wp_send_json_error(array('message' => __('Invalid import file.', 'ekwa-before-after-gallery')));
        }
        
        $imported = $import_data['settings'];

        // Colour keys are validated as hex, integer keys as absolute integers,
        // "choice" keys against their own whitelist, everything else as text.
        $integer_keys = array(
            'cards_per_row', 'pair_as_one_image', 'show_before_after_labels', 'show_case_title',
            'watermark_enabled', 'watermark_image', 'watermark_opacity', 'watermark_size', 'watermark_padding',
        );
        $choice_keys = array(
            'card_design'         => self::get_card_designs(),
            'filter_style'        => self::get_filter_styles(),
            'modal_layout'        => self::get_modal_layouts(),
            'mobile_filter_style' => array('dropdown', 'scroll', 'compact', 'wrap'),
            'label_position'      => array('top-left', 'top-right', 'bottom-left', 'bottom-right', 'above', 'below'),
            'combined_layout'     => self::get_combined_layouts(),
            'watermark_type'      => array('text', 'image'),
            'watermark_position'  => array('top-left', 'top-right', 'bottom-left', 'bottom-right', 'center'),
        );

        $settings = array();
        foreach ($imported as $key => $value) {
            if (!is_scalar($value)) {
                continue; // Nested groups handled separately below.
            }
            if (strpos($key, 'color') !== false) {
                $color = sanitize_hex_color($value);
                if ($color) {
                    $settings[$key] = $color;
                }
            } elseif (isset($choice_keys[$key])) {
                $settings[$key] = self::sanitize_choice($value, $choice_keys[$key], $choice_keys[$key][0]);
            } elseif (in_array($key, $integer_keys, true)) {
                $settings[$key] = absint($value);
            } else {
                $settings[$key] = sanitize_text_field($value);
            }
        }

        // Carousel group
        if (isset($imported['carousel']) && is_array($imported['carousel'])) {
            $carousel = array();
            foreach ($imported['carousel'] as $key => $value) {
                if (!is_scalar($value)) {
                    continue;
                }
                if ($key === 'custom_card_template') {
                    $carousel[$key] = wp_kses_post($value);
                } elseif ($key === 'title_text') {
                    $carousel[$key] = sanitize_text_field($value);
                } else {
                    $carousel[$key] = absint($value);
                }
            }
            $settings['carousel'] = $carousel;
        }

        // Merge onto the current settings so keys missing from the file survive.
        $settings = array_merge(get_option('ekwa_bag_settings', array()), $settings);

        update_option('ekwa_bag_settings', $settings);
        
        wp_send_json_success(array('message' => __('Settings imported successfully.', 'ekwa-before-after-gallery')));
    }
    
    /**
     * AJAX handler for testing watermark configuration
     */
    public function ajax_test_watermark() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }
        
        $this->watermark->reload_settings();
        $settings = $this->watermark->get_settings();
        
        $status = array(
            'library'     => $this->watermark->get_library() ?: 'none',
            'is_available' => $this->watermark->is_available(),
            'is_enabled'  => $this->watermark->is_enabled(),
            'is_configured' => $this->watermark->is_configured(),
            'type'        => $settings['watermark_type'],
            'has_text'    => !empty($settings['watermark_text']),
            'has_image'   => !empty($settings['watermark_image']),
            'text'        => $settings['watermark_text'],
            'image_id'    => $settings['watermark_image'],
        );
        
        wp_send_json_success($status);
    }
    
    /**
     * AJAX handler for clearing and reapplying watermarks
     */
    public function ajax_clear_and_reapply() {
        check_ajax_referer('ekwa_bag_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'ekwa-before-after-gallery')));
        }
        
        // Get all gallery images
        $image_ids = $this->watermark->get_gallery_image_ids();
        
        // Clear all watermark metadata first
        foreach ($image_ids as $id) {
            $this->watermark->remove_watermark($id);
        }
        
        // Now apply watermarks fresh
        $this->watermark->reload_settings();
        $results = $this->watermark->bulk_apply_watermarks($image_ids);
        
        // Include detailed error info
        if (!empty($results['errors'])) {
            $results['error_details'] = $results['errors'][0]['error'] ?? 'Unknown error';
        }
        
        wp_send_json_success($results);
    }
    
    /**
     * All Cases list: add an image column right after the checkbox
     */
    public function add_case_thumb_column($columns) {
        $new = array();

        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'cb') {
                $new['ekwa_bag_thumb'] = __('Image', 'ekwa-before-after-gallery');
            }
        }

        if (!isset($new['ekwa_bag_thumb'])) {
            $new = array('ekwa_bag_thumb' => __('Image', 'ekwa-before-after-gallery')) + $new;
        }

        return $new;
    }

    /**
     * All Cases list: the case's first image set, so a case can be found by
     * its photo. A before/after pair shows both halves; a combined image
     * shows as is. A badge counts any further sets.
     */
    public function render_case_thumb_column($column, $post_id) {
        if ($column !== 'ekwa_bag_thumb') {
            return;
        }

        $sets  = get_post_meta($post_id, '_ekwa_bag_image_sets', true);
        $sets  = is_array($sets) ? array_values(array_filter($sets, 'is_array')) : array();
        $first = $sets ? $sets[0] : array();
        $ids   = array();

        if (!empty($first['single_image'])) {
            $ids[] = absint($first['single_image']);
        } else {
            foreach (array('before', 'after') as $which) {
                if (!empty($first[$which])) {
                    $ids[] = absint($first[$which]);
                }
            }
        }

        $images = '';
        foreach ($ids as $id) {
            $images .= wp_get_attachment_image($id, 'medium', false, array(
                'class'   => 'ekwa-bag-list-thumb-img',
                'alt'     => '',
                'loading' => 'lazy',
            ));
        }

        $classes = 'ekwa-bag-list-thumb' . (count($ids) > 1 ? ' is-pair' : '');
        $link    = get_edit_post_link($post_id);

        printf('<a href="%s" class="%s" aria-hidden="true" tabindex="-1">', esc_url($link ? $link : '#'), esc_attr($classes));

        if ($images !== '') {
            echo $images; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_get_attachment_image() output
        } else {
            echo '<span class="ekwa-bag-list-thumb-empty dashicons dashicons-format-image"></span>';
        }

        if (count($sets) > 1) {
            echo '<span class="ekwa-bag-list-thumb-count">+' . absint(count($sets) - 1) . '</span>';
        }

        if (self::parse_video_url(get_post_meta($post_id, '_ekwa_bag_video_url', true))) {
            echo '<span class="ekwa-bag-list-thumb-video dashicons dashicons-video-alt3" title="' . esc_attr__('Has a video', 'ekwa-before-after-gallery') . '"></span>';
        }

        echo '</a>';
    }

    /**
     * Add watermark column to media library
     */
    public function add_watermark_column($columns) {
        $columns['watermark'] = __('Watermark', 'ekwa-before-after-gallery');
        return $columns;
    }
    
    /**
     * Show watermark status in media library
     */
    public function show_watermark_column($column_name, $attachment_id) {
        if ($column_name === 'watermark') {
            if ($this->watermark->is_watermarked($attachment_id)) {
                $info = $this->watermark->get_watermark_info($attachment_id);
                if ($info['watermarked_exists']) {
                    echo '<span style="color: #46b450;">✓ Watermarked</span><br>';
                    echo '<small><a href="' . esc_url(wp_get_attachment_url($attachment_id)) . '" target="_blank">Original</a> | ';
                    $wm_url = str_replace(wp_upload_dir()['basedir'], wp_upload_dir()['baseurl'], $info['watermarked_path']);
                    echo '<a href="' . esc_url($wm_url) . '" target="_blank">Watermarked</a></small>';
                } else {
                    echo '<span style="color: #dc3232;">✗ Missing file</span>';
                }
            } else {
                echo '<span style="color: #999;">—</span>';
            }
        }
    }
}

// Initialize plugin
function ekwa_before_after_gallery_init() {
    return EKWA_Before_After_Gallery::get_instance();
}
add_action('plugins_loaded', 'ekwa_before_after_gallery_init');
