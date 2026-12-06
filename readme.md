# EKWA Before After Gallery

A beautiful, modern, and highly customizable before-and-after gallery plugin for WordPress. Perfect for dental, medical, beauty, fitness, and any business that wants to showcase transformation results.

## Live Demos

- **Full Gallery view**: [ekwa-testbench.info/plugins/ekwa-before-after/](https://ekwa-testbench.info/plugins/ekwa-before-after/)
- **Category Carousel**: [ekwa-testbench.info/plugins/ekwa-before-after/dental-implant/](https://ekwa-testbench.info/plugins/ekwa-before-after/dental-implant/)

---

## Features

- **Two Display Modes**: Full filterable gallery (`[ekwa_gallery]`) and compact category carousel (`[ekwa_category_carousel]`)
- **Nine Card Designs**: Stacked, Side-by-Side, Comparison Slider, Diagonal Split, Spotlight, Polaroid, Overlay, Minimal, and Masonry layouts
- **Four Category Filter Styles**: Tag pills, select boxes, underlined tabs, or a sticky sidebar
- **Multi-Level Filtering**: Hierarchical categories and subcategories with live case counts
- **Multiple Image Sets per Case**: Add multiple before/after angle pairs per case
- **Flexible Image Upload**: Upload before and after as two separate images, or as one combined side-by-side image
- **Modal Lightbox**: Full-screen lightbox with case title, description, thumbnail strip, and prev/next navigation
- **Category Carousel**: Swipeable carousel with responsive breakpoints, autoplay, arrows, and dot indicators
- **Auto-detect Category**: Carousel can automatically match the page slug to a category — no shortcode attribute needed
- **Shortcode Builder**: Visual shortcode builder in the admin settings generates the correct shortcode for you
- **Full Color Control**: Customize background, card, text, accent, hover, and border colors with a live preview
- **Before/After Labels**: Toggle "Before" / "After" overlay labels on images
- **Image Watermarking**: Apply text or image watermarks with configurable position, opacity, size, color, and padding
- **Bulk Watermark Tools**: Apply or remove watermarks across all cases from the Tools tab
- **Bulk Gallery Import**: Upload a ZIP of photos organised by treatment and the plugin builds the categories, numbered cases and media library entries for you — with a bundled browser tool that prepares the ZIP
- **Settings Import/Export**: Export your settings as JSON and import them on another site
- **Auto-Updates**: Pulls plugin updates directly from GitHub — no manual zip uploads needed
- **Responsive Design**: Fully mobile-friendly across all screen sizes
- **Performance Controls**: Assets load only on pages that use a shortcode, no webfont or icon-font requests, plus optional inline CSS, delayed JavaScript and lazy loading (native or lazysizes)
- **Uses Your Theme's Typography**: The gallery inherits the site font and relies on the Font Awesome your theme already loads — no Google Fonts or CDN requests
- **Lightweight & Fast**: No jQuery dependencies on the frontend

---

## Installation

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate the plugin through the **Plugins** menu in WordPress
3. Go to **BA Gallery** in the admin sidebar to add cases and categories
4. Add a shortcode to any page or post (see Shortcode Usage below)

---

## Shortcode Usage

### Full Gallery

Displays all cases in a filterable grid.

```
[ekwa_gallery]
```

| Attribute | Default | Description |
|---|---|---|
| `category` | *(empty)* | Filter by category slug. Leave empty to show all. |
| `limit` | `-1` | Maximum number of cases to display. `-1` = all. |
| `columns` | *(from settings)* | Number of columns in the grid (1–6). Overrides the Cards Per Row setting for this gallery only. |
| `design` | *(from settings)* | Card design for this gallery only: `stacked`, `side-by-side`, `slider`, `diagonal`, `spotlight`, `polaroid`, `overlay`, `minimal`, `masonry`. |
| `filter` | *(from settings)* | Category filter style for this gallery only: `tags`, `dropdown`, `tabs`, `sidebar`. |
| `modal` | *(from settings)* | Case popup layout for this gallery only: `classic`, `split` (image left, details right), `immersive` (full-screen split), `lightbox` (full-screen dark), `studio` (full-screen light), `framed` (white-bordered photo on a dark screen). |
| `show_filter` | `yes` | Show or hide the category filter (`yes` / `no`). |

Multiple `[ekwa_gallery]` shortcodes can be placed on the same page — each keeps its own
filter state, design, and column count.

**Examples:**

```
[ekwa_gallery category="cosmetic" limit="12"]
[ekwa_gallery show_filter="no"]
```

---

### Category Carousel

Displays cases in a horizontal swipeable carousel.

```
[ekwa_category_carousel]
```

| Attribute | Default | Description |
|---|---|---|
| `category` | *(auto-detect)* | Category slug to display. Use `all` to show all cases with filter tabs. Leave empty to auto-detect from the page slug. |
| `limit` | `-1` | Maximum number of cases to load. `-1` = all. |
| `per_page` | *(from settings)* | Number of slides visible on desktop. |
| `per_page_tablet` | *(from settings)* | Number of slides visible on tablet. |
| `per_page_mobile` | *(from settings)* | Number of slides visible on mobile. |
| `show_arrows` | *(from settings)* | Show prev/next arrows (`yes` / `no`). |
| `show_dots` | *(from settings)* | Show dot indicators (`yes` / `no`). |
| `autoplay` | *(from settings)* | Enable autoplay (`yes` / `no`). |
| `title` | *(from settings)* | Override the carousel heading text. |

**Examples:**

```
[ekwa_category_carousel category="dental-implant"]
[ekwa_category_carousel category="all" per_page="3" per_page_tablet="2" per_page_mobile="1" show_arrows="yes" autoplay="yes"]
[ekwa_category_carousel limit="5" title="Our Latest Results"]
```

> **Tip:** Use the **Shortcode Builder** inside **BA Gallery → Settings → Carousel** to visually generate the correct shortcode without typing attributes manually.

---

## Admin Settings

Navigate to **BA Gallery → Settings** to configure the plugin. Settings are organized into five tabs:

### Colors Tab

Customize every color in the gallery using a color picker with a live preview panel.

| Setting | Default | Description |
|---|---|---|
| Background Color | `#f5f3f0` | Main gallery section background |
| Card Background | `#ffffff` | Individual case card background |
| Primary Text | `#1a1a1a` | Case titles and main text |
| Secondary Text | `#777777` | Descriptions and subtle labels |
| Accent Color | `#c9a87c` | Buttons, active filter tabs |
| Accent Hover | `#b08d5b` | Hover state for accent elements |
| Border Color | `#e8e4df` | Card borders and dividers |

A **Reset to Defaults** button restores all colors to the original values.

---

### Gallery Tab

| Setting | Options | Description |
|---|---|---|
| Card Design | 9 visual designs (see below) | Controls how before/after images are shown on cards |
| Category Filter Style | Tag Pills / Select Box / Underlined Tabs / Sidebar | How visitors choose a category on desktop |
| Cards Per Row | 1–6 | Number of cards per row in the gallery grid |
| Upload Mode | Single combined image / Separate images | When enabled, one image containing both before and after (side-by-side) is uploaded per set instead of two separate images |
| Show Before/After Labels | On / Off | Toggles the "Before" and "After" overlay labels on images in cards and the modal |
| Label Position | Overlay corners / Above / Below | Where the Before and After labels sit relative to the image |
| Show Case Title | On / Off | Toggles the case title on cards and in the modal |
| Show Description on Cards | On / Off | Turn off to keep descriptions in the modal only. Cards always size to their own content, so one long description never stretches the cards beside it |
| Transparent Background | On / Off | On by default: the gallery blends into the page and drops its outer gutters. Turn off to restore the tinted panel using the Background Color from the Colors tab |
| Mobile Category Filter | Dropdown / Horizontal Scroll / Compact Pills / Stacked | How the filter collapses at 600px and below |

**Card Design options:**

| Design | Description |
|---|---|
| **Stacked** | Before image on top, After image below (default) |
| **Side by Side** | Before and After shown horizontally next to each other |
| **Comparison Slider** | One frame with a draggable handle that wipes between Before and After. Follows the mouse on hover, supports touch drag, and arrow keys when focused |
| **Diagonal Split** | Before and After joined by an angled seam that opens up on hover |
| **Spotlight** | Full-bleed After shot with the Before as an inset thumbnail and the title over a gradient scrim |
| **Polaroid** | Printed-photo frame with a slight tilt that straightens on hover |
| **Overlay** | Single image card; hovering cross-fades to the After image |
| **Minimal** | Clean single image card with no overlay effect |
| **Masonry** | Variable-height columns. Requires "Upload Before/After as Single Combined Image" |

The Comparison Slider, Diagonal Split and Spotlight designs overlay the two images in one
frame, so before/after pairs should share a similar aspect ratio. Cases uploaded as a single
combined image fall back to the standard combined layout for those three designs.

**Category Filter Style options:**

| Style | Description |
|---|---|
| **Tag Pills** | Rounded category buttons with case counts (default) |
| **Select Box** | Category and Refine dropdowns inside a filter bar — the most compact option and the best fit for long category lists |
| **Underlined Tabs** | Flat tab bar with an accent underline on the active category |
| **Sidebar** | Sticky vertical category list beside the grid; collapses above the grid below 900px |

---

### Carousel Tab

#### Shortcode Builder
A visual builder that lets you pick category, limits, responsive slides per view, arrows, dots, and autoplay — then copies the generated shortcode to your clipboard.

#### Default Carousel Settings

| Setting | Default | Description |
|---|---|---|
| Desktop slides per view | `3` | Applies when viewport ≥ 1025px |
| Tablet slides per view | `2` | Applies when viewport is 601px–1024px |
| Mobile slides per view | `1` | Applies when viewport ≤ 600px |
| Show Arrows | On | Display previous/next navigation arrows |
| Show Dots | On | Display dot pagination indicators |
| Autoplay | Off | Automatically advance slides |
| Autoplay Speed | `5000ms` | Time between auto-advances (1000–15000ms) |
| Show Title | On | Display a heading above the carousel |
| Title Text | `Before & After Results` | The heading text shown above the carousel |
| Custom Card Template | Off | Enable a custom HTML/Twig-style template for carousel cards |

---

### Performance Tab

Everything here is off by default, so nothing changes until you switch it on.

**Always on:**

- The gallery CSS and JavaScript are only queued on pages that contain `[ekwa_gallery]` or `[ekwa_category_carousel]`. Every other page loads nothing from this plugin.
- No webfonts and no icon fonts are requested. The gallery inherits the site's typography, and icons use the Font Awesome your theme already loads.

If a page builder stores content outside `post_content`, force the assets on with the `ekwa_bag_load_assets` filter:

```php
add_filter('ekwa_bag_load_assets', function ($load, $tag) {
    return $load || is_page('smile-gallery');
}, 10, 2);
```

| Setting | Options | Description |
|---|---|---|
| Inline CSS | Off / On | Prints the gallery stylesheet inline instead of loading a file, removing a render-blocking request at the cost of a larger, non-cacheable HTML document |
| Delay JavaScript | Off / On | Loads the gallery script on the first mouse move, scroll, click, tap, key press or wheel event. A gallery already inside the viewport on load starts immediately, so an above-the-fold gallery never sits empty |
| Image Lazy Loading | Native / lazysizes / Off | Native uses `loading="lazy"`. lazysizes outputs `class="lazyload"` + `data-src` so gallery images go through the same loader as the rest of your site. Applies to gallery cards; carousel slides always load normally |
| lazysizes Fallback | On / Off | Inlines a ~1 KB IntersectionObserver loader that reads the same lazysizes markup. It checks for `window.lazySizes` first and does nothing when your theme already provides it |

### Fonts and icons

The gallery sets `font-family: inherit` throughout, so headings and body text pick up the
theme's typography automatically. Icons are Font Awesome classes (`fas fa-…`) and rely on the
theme loading Font Awesome — the plugin never enqueues it. If a page shows the gallery without
Font Awesome present, the icons are simply absent; nothing else is affected.

---

### Watermark Tab

| Setting | Options | Description |
|---|---|---|
| Enable Watermark | On / Off | Activate watermarking on all gallery images |
| Watermark Type | Text / Image | Use text or an uploaded image as the watermark |
| Watermark Text | *(text)* | The text to stamp on images (when type = text) |
| Watermark Image | *(media library)* | Select an image from the media library (when type = image) |
| Position | Top-Left / Top-Center / Top-Right / Center / Bottom-Left / Bottom-Center / Bottom-Right | Where the watermark appears on each image |
| Opacity | 0–100 | Watermark transparency percentage |
| Size | *(pixels)* | Font size (text) or image size (image watermark) |
| Color | `#ffffff` | Watermark text color |
| Padding | *(pixels)* | Distance from the edge of the image |

Requires either the **GD Library** or **Imagick** PHP extension. The settings page shows which library is active on your server.

---

### Tools Tab

| Tool | Description |
|---|---|
| Bulk Apply Watermarks | Apply the configured watermark to all existing gallery images at once |
| Remove All Watermarks | Strip watermarks from all gallery images and restore the originals |
| Test Watermark | Apply watermark to a single test image to preview the result before bulk applying |
| Clear & Re-apply | Remove existing watermarks and re-apply the current settings in one step |
| Export Settings | Download all plugin settings as a `.json` file |
| Import Settings | Upload a previously exported `.json` file to restore settings |

---

## Managing Cases

1. Go to **BA Gallery → Add New Case**
2. Enter a **title** and optional **description** (content area)
3. Assign one or more **categories** from the Category panel
4. In the **Image Sets** meta box, click **Add Another Image Set** to add before/after pairs
   - In **separate image mode**: upload a Before image and an After image per set
   - In **single combined image mode**: upload one image containing both
5. Reorder image sets by dragging the handle
6. Optionally, in the **Case Video** box, paste a YouTube or Vimeo link or pick an MP4 / WebM / MOV from the Media Library
7. Click **Publish** or **Update**

Switching the single-combined-image setting later does not affect existing cases: each image set is edited and saved in the form it was created in, and only new sets follow the setting.

### Case video

A case with a video shows the player inside the case popup, below the photos. Nothing autoplays; visitors press play on the player itself.

| Popup layout | Where the video sits |
|---|---|
| Classic, and the carousel popup | Under the thumbnails. The popup scrolls down to it, and its top edge shows under the photos when the popup opens |
| Split Panel, Immersive | In the side panel, under the thumbnails |
| Lightbox, Studio, Framed | In its own row under the thumbnails; the photo is made smaller to leave room for it |

The video stops when the popup closes or moves to another case. It keeps playing when the visitor switches between that case's photo sets.

---

## Categories

Categories are hierarchical. You can create top-level categories (e.g., *Cosmetic*, *Restorative*) and subcategories under them (e.g., *Veneers*, *Implants*).

Default categories created on activation:
- Cosmetic → Whitening, Veneers
- Restorative → Crowns, Implants, Dentures
- Orthodontic → Clear Aligners, Braces

Manage categories at **BA Gallery → Categories**.

---

## Importing an Existing Gallery

**BA Gallery → Import** takes a ZIP of photos and builds the whole gallery in one pass: it creates the categories, makes a numbered case for each patient, adds every photo to the media library, and wires up the image sets.

### Folder layout

One folder per treatment at the top level of the ZIP. Inside it, a loose photo is its own case; a subfolder is one case holding several angles of the same patient.

```
gallery.zip
├── lip-filler/
│   ├── versa-05cc.jpg        →  Lip Filler Case 01
│   ├── restylane-2cc.jpg     →  Lip Filler Case 02
│   └── rha-filler.jpg        →  Lip Filler Case 03
├── liposuction/
│   ├── case-01/              →  Liposuction Case 01  (3 image sets)
│   │   ├── front.jpg
│   │   ├── oblique.jpg
│   │   └── back.jpg
│   └── case-02/              →  Liposuction Case 02  (2 image sets)
│       ├── front.jpg
│       └── oblique.jpg
└── neurotoxin/
    └── daxxify-chin.jpg      →  Neurotoxin Case 01
```

- Folder names are tidied for display: `lip-filler` becomes **Lip Filler**. Existing categories with a matching slug are reused, never duplicated.
- Cases are numbered in folder order. Prefix names with `01-`, `02-` to control which case gets which number.
- Zipping the parent folder is fine — a single wrapper folder is stepped into automatically.
- Photos sitting loose at the top level, outside any category folder, are skipped and reported.
- JPG, PNG, WebP, GIF and AVIF are accepted; everything else in the archive is discarded on extraction.
- Re-running the same archive is safe — matching case titles are skipped by default.

### Separate before & after files

If your photos are not flattened into a single composite, end each filename with `-before` or `-after`. Files sharing the rest of the name are paired up:

```
veneers/
├── smile-01-before.jpg  ┐
├── smile-01-after.jpg   ┘ →  Veneers Case 01
├── smile-02-before.jpg  ┐
└── smile-02-after.jpg   ┘ →  Veneers Case 02
```

The importer detects which style an archive uses and — with **Match the gallery setting** ticked — flips *Upload Before/After as Single Combined Image* to agree with it. The gallery renders every case the same way, so that setting has to match the photos.

### gallery.json

Folder names can only carry so much. Drop a `gallery.json` at the root of the ZIP to set exact case titles, descriptions, subcategories, per-case label layout and image alt text:

```json
{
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
            { "image": "lip-filler/versa-05cc.jpg", "alt": "Before and after lip filler" }
          ]
        }
      ]
    }
  ]
}
```

Every field except `sets` is optional. Omit `title` and cases are numbered from `case_prefix` (or the category name). For separate files, replace `"image"` with `"before"` and `"after"`. `layout` accepts `auto`, `horizontal` or `vertical` and maps to the per-case Before/After label layout.

### Import Builder

Bundled with the plugin at `tools/import-builder.html`, linked from the top of the Import screen. Drag a folder in and it groups the photos, lets you edit category names and case title prefixes, and hands back a ready ZIP with a `gallery.json` written for you. It runs entirely in the browser — no photo is uploaded anywhere.

### Notes

- Uploads are limited by the server's `upload_max_filesize` / `post_max_size`. The Import screen shows the ceiling; large libraries go in more reliably as one archive per category.
- Cases are imported a few at a time over AJAX so long imports don't hit the PHP time limit. Tune the slice with the `ekwa_bag_import_batch_size` filter.
- Extracted archives live in `uploads/ekwa-bag-imports/` under a random folder name and are deleted when the import finishes, is cancelled, or after 24 hours.

---

## Frequently Asked Questions

**Q: How do I display the gallery on a page?**  
A: Add `[ekwa_gallery]` to the page content using the block editor (Shortcode block) or the classic editor. For a category-specific carousel, use `[ekwa_category_carousel category="your-category-slug"]`.

**Q: What is the difference between `[ekwa_gallery]` and `[ekwa_category_carousel]`?**  
A: `[ekwa_gallery]` displays a full filterable grid with all cases and category tabs. `[ekwa_category_carousel]` displays a compact horizontal carousel, ideal for embedding inside service or treatment pages.

**Q: The carousel shows no results. Why?**  
A: The carousel auto-detects the category from the page slug if no `category` attribute is set. Make sure your page slug matches a category slug exactly, or set the category explicitly: `[ekwa_category_carousel category="dental-implant"]`.

**Q: How do I show all cases in the carousel with category filter tabs?**  
A: Use `category="all"`: `[ekwa_category_carousel category="all"]`.

**Q: Can I have multiple carousels on the same page?**  
A: Yes. Each `[ekwa_category_carousel]` instance is independent with its own data and settings.

**Q: How do I change the accent color to match my brand?**  
A: Go to **BA Gallery → Settings → Colors** and pick your accent color. The live preview updates in real time before you save.

**Q: What card designs are available?**  
A: Four options: **Stacked** (before on top, after below), **Side by Side** (horizontal), **Overlay** (hover to reveal after), and **Minimal** (single image).

**Q: Can I upload one image that already has before and after side by side?**  
A: Yes. Go to **BA Gallery → Settings → Gallery** and enable **Upload Before/After as Single Combined Image**. Image set fields will then show a single upload field.

**Q: How do watermarks work?**  
A: Configure watermark settings under **BA Gallery → Settings → Watermark**, then use the **Tools** tab to apply watermarks to all existing images. New images added after enabling watermarks are watermarked automatically on save.

**Q: Watermarks are not working. What do I check?**  
A: Your server needs either the **GD Library** or **Imagick** PHP extension enabled. The settings page shows which (if any) is available. Contact your host to enable one if neither is shown.

**Q: How do I move settings from one site to another?**  
A: Use **BA Gallery → Settings → Tools → Export Settings** to download a JSON file, then import it on the destination site using **Import Settings**.

**Q: How does the auto-update work?**  
A: The plugin checks for new releases on the [GitHub repository](https://github.com/ekwamarketing/ekwa-before-after) and shows update notifications in the WordPress dashboard just like any other plugin.

**Q: Can I use a custom card template for the carousel?**  
A: Yes. In **BA Gallery → Settings → Carousel**, enable **Custom Card Template** and enter your HTML template. This lets you fully control the carousel card markup.

---

## Screenshots

1. Frontend gallery grid with category filter tabs
2. Modal lightbox with before/after images, thumbnail strip, and navigation
3. Category carousel with arrows and dots
4. Admin case editor with multiple image sets
5. Settings — Colors tab with live preview
6. Settings — Carousel tab with Shortcode Builder
7. Settings — Watermark tab

---

## License

GPLv2 or later

---

## Issues & Suggestions

Submit issues or feature requests: [GitHub Issues](https://github.com/ekwamarketing/ekwa-before-after/issues)

For more information or to contribute, visit the [GitHub repository](https://github.com/ekwamarketing/ekwa-before-after).
