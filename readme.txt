=== EKWA Before After Gallery ===
Contributors: ekwa
Tags: before after, gallery, dental, medical, transformations, portfolio
Requires at least: 5.0
Tested up to: 6.8
Stable tag: 1.6.3
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A beautiful before and after gallery with stacked card design for dental and medical practices.

== Description ==

EKWA Before After Gallery is a powerful and elegant plugin for showcasing transformations, results, and case studies. Perfect for dental practices, medical offices, beauty salons, fitness centers, and any business that wants to display before and after results.

= Features =

* **Beautiful Stacked Card Design** - Modern and elegant card layout with vertically stacked before/after images
* **Watermarking & Removal** - Add or remove watermarks on images for branding or privacy
* **Flexible Image Upload** - Add before and after images as a single combined image or separately
* **Bulk Gallery Import** - Upload a ZIP of photos organised by treatment and the plugin builds the categories, numbered cases and media entries for you
* **Gallery Settings** - Customize card design and set cards per row for layout flexibility
* **Multi-Level Filtering** - Filter by main categories and sub-categories
* **Multiple Image Sets** - Add multiple before/after angles for each case
* **Responsive Design** - Looks great on all devices
* **Modal Gallery** - Full-featured lightbox with navigation
* **Easy Management** - Simple admin interface for managing cases
* **Customizable** - Change colors, titles, and more
* **Shortcode Support** - Easy embedding with flexible parameters

= Shortcode Usage =

Basic usage:
`[ekwa_gallery]`

With parameters:
`[ekwa_gallery category="cosmetic" limit="6" columns="3" modal="split" show_filter="yes"]`

= Parameters =

* `category` - Filter by category slug (comma-separate several)
* `limit` - Maximum number of cases to show (-1 for all)
* `columns` - Cards per row for this gallery (1-6); overrides the setting
* `design` - Card design for this gallery: stacked, side-by-side, overlay, minimal, masonry, slider, diagonal, polaroid, spotlight
* `filter` - Category filter style for this gallery: tags, dropdown, tabs, sidebar
* `modal` - Case popup layout for this gallery: classic, split, immersive, lightbox, studio, framed
* `show_filter` - Show/hide category filters ("yes" or "no")

The category carousel, `[ekwa_category_carousel]`, opens cases in the same popup and also takes `modal="split"` and the like to pick its layout.



== Installation ==



1. Upload the plugin folder to `/wp-content/plugins/`

2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to 'BA Gallery' in the admin menu to add cases
4. Add the shortcode `[ekwa_gallery]` to any page or post

== Frequently Asked Questions ==

= How do I add a new case? =

Go to BA Gallery > Add New in your WordPress admin. Enter a title, description, select categories, and add your before/after image sets.

= Can I add multiple before/after images for one case? =

Yes! Each case can have multiple image sets, allowing you to show different angles or stages of the transformation.

= Can I import an existing gallery in bulk? =

Yes. Go to BA Gallery > Import and upload a ZIP with one folder per treatment. Each folder becomes a category, each photo (or each subfolder of photos) becomes a numbered case such as "Lip Filler Case 01". The Import screen explains the folder layout and links to a bundled browser tool that builds the ZIP for you.

= How do I customize the colors? =

Go to BA Gallery > Settings to change the accent color and other appearance options.

== Screenshots ==

1. Frontend gallery view with stacked cards
2. Modal view with side-by-side comparison
3. Admin case editor with image sets
4. Plugin dashboard

== Changelog ==

= 1.6.3 =
* The Category Carousel now opens cases in the same popup as the gallery: the Case Popup Layout setting (Classic, Split Panel, Immersive, Lightbox, Studio, Framed), the "show case title" setting, the label position and the transparent background all apply to it too, and photos are sized to the screen the same way. Its own older popup has been removed.
* New `modal` attribute on `[ekwa_category_carousel]` to pick the popup layout per carousel
* The popup's styles and script are now in their own files (modal.css, modal.js), loaded once even when a page has both a gallery and a carousel. Custom CSS aimed at the old `.ekwa-bag-carousel-modal` classes should now target `.ekwa-bag-modal`.

= 1.6.2 =
* Category Carousel with a single case: the card is no longer stretched across the whole carousel with the photo cropped to a thin strip. It is centred and sized to the photo, so the whole image shows, with the description underneath. A separate before/after pair sits side by side (stacked on phones).
* Category Carousel with fewer cases than slides per view (for example two cases on a three-up carousel): the cards keep their normal width and sit in the middle, and the arrows and dots are hidden since there is nothing to slide

= 1.6.1 =
* A case's video now shows inside the case popup, under the photos, instead of behind a "Watch video" button that opened a second popup. Classic and the carousel popup scroll down to it, Split Panel and Immersive show it in the side panel, and Lightbox, Studio and Framed give it a row under the thumbnails. It never autoplays.
* Fixed: after the "single combined image" setting was switched (the importer switches it by default), saving an older case dropped all of its image sets and took it out of the gallery. Each set is now edited and saved in the form it was created in.
* Fixed: an apostrophe in the watermark text, carousel title or custom card template gained a backslash ("Dr. Smith\'s") and gained another on every save
* Fixed: colours picked in Settings did not apply when the gallery or carousel was placed with a page builder, widget or theme template
* Fixed: a carousel with no cases stopped any other carousel on the same page from loading
* The carousel popup now opens above sticky headers, as the gallery popup does, and works from the keyboard: slides can be tabbed to and opened with Enter, focus stays in the popup and returns to the slide when it closes, and the thumbnails are buttons
* The carousel's close button and arrows are drawn in CSS, so they show even when the theme does not load Font Awesome
* Faster galleries: every image a gallery uses is now loaded from the database in one go instead of a few queries per image
* Deleting an image from the Media Library also deletes its watermarked copy

= 1.6.0 =
* New Case Video box on the case editor: paste a YouTube or Vimeo link, or pick an MP4 (or WebM/MOV) from the Media Library
* Cases with a video get a "Watch video" button under the description in the gallery and carousel popups; the video plays full screen over the popup and stops when it is closed
* All Cases list now shows each case's first image (both halves of a before/after pair) so cases can be recognised at a glance, with a badge for extra image sets and for cases that have a video
* Fixed: titles, descriptions and category names showed HTML entity codes such as "&#038;", "&amp;" and "&#8211;" instead of "&" and "–"
* Fixed: the carousel printed case titles, descriptions and image alt text without escaping them

= 1.5.0 =
* New Case Popup Layout setting (Gallery tab) with six designs: Classic, Split Panel, Immersive, Full-Screen Lightbox, Studio and Framed
* Split Panel puts the photo in its own full-height column with the title, description, views and navigation in a side panel
* Immersive, Lightbox, Studio and Framed open the case full screen so the photo gets as much of the screen as possible
* New `modal` shortcode attribute to pick the popup layout per gallery, e.g. [ekwa_gallery modal="split"]
* A separate before/after pair is stacked automatically when that shows the photos larger than side by side
* The popup no longer stretches wider than a small photo needs
* Close and Previous/Next icons are drawn in CSS, so they show even when the theme does not load Font Awesome

= 1.4.0 =
* New Import screen (BA Gallery > Import): upload a ZIP of photos organised into per-treatment folders and the plugin creates the categories, numbered cases, image sets and media library entries in one pass
* A loose photo in a category folder becomes its own case; a subfolder becomes one case holding every angle inside it
* Supports both combined before/after composites and separate "-before" / "-after" files, detected automatically, with an option to switch the matching gallery setting to agree
* Optional gallery.json manifest in the archive sets exact case titles, descriptions, subcategories, per-case label layout and image alt text
* Preview step lists every category and case the archive will create, plus any warnings, before anything is written
* Imports run in batches over AJAX with a live progress log, so large archives don't hit the PHP time limit
* Bundled Import Builder (tools/import-builder.html, linked from the Import screen): drag a folder in, edit the category names and case title prefixes, and download a ready import ZIP - entirely in the browser, nothing is uploaded

= 1.3.0 =
* New Performance tab: inline CSS, delay JavaScript until user interaction, lazy loading (native or lazysizes markup), and a built-in lazysizes-compatible fallback loader
* Google Fonts and the Font Awesome CDN are no longer loaded at all: the gallery inherits the site font and uses the Font Awesome the theme already provides
* Gallery assets are queued only on pages that use a shortcode, with a new ekwa_bag_load_assets filter for page builders
* Redesigned plugin dashboard with stats, shortcode cards, recent cases and a delivery summary
* Gallery background is now transparent by default and drops its outer gutters; untick "Transparent background" in the Gallery tab to restore the tinted panel
* Cards now size to their own content, so a case with a long description no longer stretches the cases beside it into blank space
* New "Show Description on Cards" option to keep descriptions in the modal only
* Removed the accent divider line between the two images in the Side by Side design
* New card designs: Comparison Slider (draggable wipe), Diagonal Split, Spotlight, and Polaroid
* New Category Filter Style setting: Tag Pills, Select Box, Underlined Tabs, or Sidebar
* Visual design pickers in the Gallery settings tab replace the plain dropdowns
* New `design`, `filter` and `columns` shortcode attributes for per-gallery overrides
* Several galleries can now be used on one page, each with its own filter state
* Sub-category filters now show case counts and hide empty categories
* Fixed: case data and unpublished posts were being dumped into the page source
* Fixed: `show_filter="no"` left the gallery grid empty
* Fixed: card hover lift never applied because the entrance animation overrode it
* Fixed: gallery rendering wrote several log lines per image on every page view
* Fixed: plugin header version did not match the internal version constant
* Fixed: importing settings wiped carousel and gallery settings not present in the file
* Added keyboard support and focus handling for cards and the modal lightbox

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.6.1 =
Shows case videos inside the popup instead of behind a button, and fixes a bug where saving an older case after switching the combined-image setting removed its photos.

= 1.6.0 =
Fixes "&amp;"-style codes showing in case titles, descriptions and category names, adds an optional video per case, and shows case thumbnails in the All Cases list.

= 1.5.0 =
Adds a Case Popup Layout setting with five new popup designs that give the photo far more of the screen. Existing galleries keep the Classic popup until you choose another.

= 1.4.0 =
Adds a bulk gallery importer: upload a ZIP of photos organised by treatment and the plugin builds the categories, cases and media entries for you.

= 1.3.0 =
Adds four new card designs and a category filter style setting, and fixes a debug dump that exposed case data in the page source.

= 1.0.0 =
Initial release of EKWA Before After Gallery.
