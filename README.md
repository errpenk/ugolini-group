# Ugolini WordPress theme

This repository contains presentation code, styles, scripts, fonts and structural templates.
Articles, pages, shared sections, event records, product editorial sections and media
are stored in the existing WordPress database and Media Library. SureCart supplies
product records, prices, variants, stock and purchasing.

The completed import datasets, PHP page patterns, duplicate photos, videos, PDFs,
product snapshots and historical import scripts have been removed from the current
branch. Existing Git history and local migration backups retain the earlier source.
Do not reinstall this theme on an empty database without restoring WordPress content.

Use Pages → Ugolini Content Blocks for the 558 editable shared/product sections.
Use Articles, News and Events for their respective content and Media for files.
Tools → Ugolini WordPress Content verifies preserved records without reimporting anything.
The three independent products (page IDs 651, 653 and 655) keep their existing content,
URLs and purchase destinations. Their page output now ends with the shared
WordPress testimonials (pattern 944) and CaviarEat closing panel (pattern 2947).
The closing panel reuses each page's WordPress product gallery and the shared carousel;
single-image products display one static image.

CSS keeps stable resource keys that resolve through WordPress attachment IDs.
It does not require the removed theme media files. Fonts and UI SVG markup remain
presentation assets. Media source and license notices are retained in MEDIA-SOURCES.md.

Validation:
- `php tests/wordpress-content.php`
- `php -l functions.php`
- `php -l inc/wordpress-content.php`
- `node --check assets/js/theme.js`
- `node tests/product-story.mjs`
- `node tests/catalogue-filters.mjs`
- `node scripts/check-catalogue.mjs` (read-only checks against production)

The obsolete source-snapshot regression suite depended on the removed import datasets
and already failed against the pre-migration live theme; it was retired with those inputs.

## Local tawk synchronization

The Mac background updater and migration installer are in [automation/tawk-sync](automation/tawk-sync/README.md).
On a new Mac, install the prerequisites, run `automation/tawk-sync/安装并开启自动同步.command`,
and sign in to the existing tawk account once. The installer verifies synchronization and enables launchd.
Cloning this repository alone does not start a background job. Login profiles and captured website data stay local.
