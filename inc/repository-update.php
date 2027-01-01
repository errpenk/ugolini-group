<?php
/** Keep the active WordPress directory when Deployer for Git derives a folder from the repository name. */
defined('ABSPATH') || exit;

if (!defined('DFG_SLUG') || get_template() !== 'ugolini-group') return;

add_filter('upgrader_package_options', static function ($options) {
    $root = WP_CONTENT_DIR . '/themes/';
    if (($options['hook_extra']['type'] ?? '') === 'theme'
        && ($options['hook_extra']['action'] ?? '') === 'install'
        && ($options['package'] ?? '') === 'https://github.com/errpenk/storefront-block-theme/archive/refs/heads/main.zip'
        && untrailingslashit($options['destination'] ?? '') === $root . 'storefront-block-theme'
        && untrailingslashit(get_template_directory()) === $root . 'ugolini-group') {
        $options['destination'] = get_template_directory();
    }
    return $options;
}, 5);
