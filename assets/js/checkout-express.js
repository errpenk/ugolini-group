// Attach a Stripe wallet to the same Elements group SureCart submits. Shipping,
// customer details and discounts stay on the normal SureCart form above it.
let current;

function mountWallets(elements, container, form, orderSubmit) {
	const wallet = elements.create('expressCheckout', {
		buttonHeight: 48,
		buttonType: { applePay: 'buy', googlePay: 'buy' },
		layout: { maxColumns: 1, overflow: 'never' },
		paymentMethods: {
			googlePay: 'always', applePay: 'always',
			// Keep the other methods in the existing Payment Element list.
			amazonPay: 'never', klarna: 'never', paypal: 'never', link: 'never',
		},
	});
	const host = document.createElement('div');
	host.style.cssText = 'height:0;overflow:hidden;margin:0';
	// Keep the purchase button and its secure notice together. SureCart may
	// replace their contents when the shipping choice or order total changes.
	orderSubmit.after(host);
	const state = { elements, host, wallet, orderSubmit, container };
	let pendingQuote;
	const available = () => {
		const button = orderSubmit.querySelector('sc-button');
		return current === state && host.isConnected && host.getClientRects().length > 0 &&
			container.getClientRects().length > 0 &&
			button?.submit && !button.hidden && !button.disabled && !button.loading && !button.busy;
	};
	const dispose = () => {
		if (current !== state) return;
		current = undefined;
		host.remove();
		wallet.destroy();
	};
	state.dispose = dispose;
	wallet.on('ready', ({ availablePaymentMethods }) => {
		if (!availablePaymentMethods?.googlePay && !availablePaymentMethods?.applePay) return dispose();
		host.style.cssText = 'width:100%;margin-top:16px';
	});
	wallet.on('loaderror', dispose);
	wallet.on('cancel', () => { pendingQuote = undefined; });
	wallet.on('click', async event => {
		// A wallet must never bypass required fields, stock or shipping checks.
		const quote = state.quote;
		try {
			if (quote && !pendingQuote && await form.validate() && available() && quote === state.quote && !pendingQuote) {
				pendingQuote = quote;
				return event.resolve();
			}
		} catch { /* Leave the regular checkout available. */ }
		event.reject();
	});
	wallet.on('confirm', async event => {
		const quote = pendingQuote;
		pendingQuote = undefined;
		try {
			if (quote && quote === state.quote && available() && await form.validate() &&
				quote === state.quote && available()) {
				// SureCart validates, calls elements.submit() and confirms the intent.
				return await form.submit();
			}
		} catch { /* Tell Stripe the form could not proceed. */ }
		event.paymentFailed({ reason: 'fail' });
	});
	current = state;
	try {
		wallet.mount(host);
	} catch {
		dispose();
	}
}

export function syncWallets(elements, config, checkoutId) {
	const container = document.querySelector('sc-checkout sc-stripe-payment-element .sc-payment-element-container');
	const form = container?.closest('sc-form');
	const orderSubmit = form?.querySelector('sc-order-submit');
	if (!checkoutId || !orderSubmit || !form.validate || !form.submit || !elements?.getElement('payment') ||
		config.mode !== 'payment' || !(config.amount > 0)) {
		current?.dispose();
		return;
	}
	if (current && (current.elements !== elements || current.container !== container ||
		current.orderSubmit !== orderSubmit || !current.host.isConnected)) current.dispose();
	if (!current) mountWallets(elements, container, form, orderSubmit);
	if (current) current.quote = JSON.stringify([checkoutId, config.currency, config.amount]);
}
