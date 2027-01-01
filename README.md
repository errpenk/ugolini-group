# Storefront Block Theme

A responsive WordPress block theme for a store with a product catalog, editorial pages and a shared checkout. The theme combines block templates with PHP views and small JavaScript modules for filtering, galleries and purchase controls.

## Where to start

| Task | Files |
| --- | --- |
| Change page structure or shared sections | [Templates](templates/) and [template parts](parts/) |
| Adjust colors, typography or spacing | [Theme settings](theme.json) and [styles](style.css) |
| Follow a product from listing to purchase | [WordPress integration](inc/) and [browser interactions](assets/js/) |
| Check a change | [Tests](tests/) and [selector validation](SURECART-SELECTOR-VALIDATION.md) |

## Content and commerce

WordPress holds pages, posts, events, reusable sections and media. The commerce integration supplies products, variants, stock, prices and checkout. Three standalone product pages retain their own galleries and purchase destinations. Each gallery renders one image directly or a carousel for multiple images.

An installation needs the corresponding WordPress database, media library and store connection. Restore those separately when moving the site. The theme uses attachment IDs for media and includes interface graphics and fonts. See [media sources and licenses](MEDIA-SOURCES.md).

## Local checks

Run these commands from the theme root with PHP and Node.js installed.

```sh
php -l functions.php
php -l inc/wordpress-content.php
php tests/wordpress-content.php
node --check assets/js/theme.js
node tests/product-story.mjs
node tests/catalogue-filters.mjs
```

The optional `node scripts/check-catalogue.mjs` check reads the live catalog. Run it separately when a production check is needed.

## Operations

The [optional macOS synchronization tool](automation/tawk-sync/README.md) has its own setup and sign-in process. Cloning the theme leaves background jobs disabled. Keep login profiles and captured data local.

The WordPress installer tracks the `main` branch through a push webhook. Preserve the active theme directory and package key during a repository rename. The installer reads [this repository](https://github.com/errpenk/storefront-block-theme) directly. [The destination filter](inc/repository-update.php) preserves the active installation directory. Run `php tests/repository.php` to check the mapping.
