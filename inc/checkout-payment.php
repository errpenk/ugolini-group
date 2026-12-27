<?php
/** Stripe display options for the SureCart checkout page. */
defined( 'ABSPATH' ) || exit;

/** Keep SureCart in charge of eligibility, billing fields and submission. */
function ugolini_group_checkout_payment_display() {
	wp_add_inline_script(
		'wp-hooks',
		"wp.hooks.addFilter('surecart_stripe_payment_element_elements_config', 'ugolini-group/payment-language', config => ({ ...config, locale: 'it' }));"
	);

	// SureCart 5.0.1 filters the Elements group, but has no layout hook for the
	// individual Payment Element. Resolve its own lazy module from the installed
	// loader. If SureCart changes its bundle or helper, keep the native layout.
	if ( ! defined( 'SURECART_DIST_DIR' ) || ! defined( 'SURECART_PLUGIN_FILE' ) ) return;
	$loader = SURECART_DIST_DIR . '/components/surecart/surecart.esm.js';
	if ( ! is_readable( $loader ) ) return;
	if ( ! preg_match( '/\["(p-[a-z0-9]+)",\[\[\d+,"sc-stripe-payment-element",/', file_get_contents( $loader ), $match ) ) return;
	$entry = wp_json_encode( plugins_url( 'dist/components/surecart/' . $match[1] . '.entry.js', SURECART_PLUGIN_FILE ) );
	wp_add_inline_script( 'wp-hooks', <<<JS
customElements.whenDefined('sc-stripe-payment-element').then(async () => {
	const { sc_stripe_payment_element: Component } = await import($entry);
	const original = Component?.prototype?.maybeApplyFilters;
	if (typeof original !== 'function') return;
	Component.prototype.maybeApplyFilters = function (...args) {
		const options = original.apply(this, args);
		// Supply layout only at creation. Do not reset the selection on checkout updates.
		if (this.element || !options) return options;
		return { ...options, layout: { type: 'accordion', visibleAccordionItemsCount: 0, defaultCollapsed: false } };
	};
}).catch(() => console.warn('Ugolini: using the default SureCart payment layout.'));
JS
	);
}
