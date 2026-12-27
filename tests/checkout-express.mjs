import assert from 'node:assert/strict';
import { syncWallets } from '../assets/js/checkout-express.js';

// Only simulated events. No browser, Stripe client, network or actual order.
let created = 0, destroyed = 0, handoffs = 0, valid = true;
const submit = { submit: true, disabled: false };
let host, stripeVisible = true;
const orderSubmit = {
	querySelector: selector => selector === 'sc-button' ? submit : null,
	after(node) { assert.ok(!host); host = node; },
};
const form = {
	validate: async () => valid, submit: async () => { handoffs++; },
	querySelector: selector => selector === 'sc-order-submit' ? orderSubmit : null,
};
const container = { closest: () => form, getClientRects: () => stripeVisible ? [{}] : [] };
globalThis.document = {
	querySelector: () => container,
	createElement: () => ({ style: {}, isConnected: true, getClientRects: () => [{}], remove() { host = undefined; } }),
};
const events = {};
const elements = {
	getElement: type => type === 'payment',
	create(type, options) {
		assert.equal(type, 'expressCheckout');
		assert.equal(options.paymentMethods.googlePay, 'always');
		assert.equal(options.paymentMethods.applePay, 'always');
		assert.deepEqual(options.layout, { maxColumns: 1, overflow: 'never' });
		assert.deepEqual(options.buttonType, { applePay: 'buy', googlePay: 'buy' });
		assert.equal(options.paymentMethods.amazonPay, 'never');
		assert.equal(options.paymentMethods.klarna, 'never');
		created++;
		return { mount(node) { assert.equal(node, host); }, on: (key, fn) => { events[key] = fn; }, destroy: () => destroyed++ };
	},
};
const sync = amount => syncWallets(elements, Object.freeze({ amount, currency: 'eur', mode: 'payment' }), 'mock');
const click = async () => {
	let accepted;
	await events.click({ resolve: () => { accepted = true; }, reject: () => { accepted = false; } });
	return accepted;
};
let failed = 0;
const confirm = () => events.confirm({ paymentFailed: () => { failed++; } });
sync(0);
assert.equal(created, 0);
sync(1200);
events.ready({ availablePaymentMethods: { googlePay: true } });
sync(1200);
assert.equal(created, 1);
valid = false;
assert.equal(await click(), false);
valid = true;
submit.disabled = true;
assert.equal(await click(), false);
submit.disabled = false;
stripeVisible = false;
assert.equal(await click(), false);
stripeVisible = true;
assert.equal(await click(), true);
events.cancel();
await confirm();
assert.equal(handoffs, 0);
assert.equal(await click(), true);
sync(3200);
await confirm();
assert.equal(handoffs, 0);
assert.equal(await click(), true);
await confirm();
await confirm();
assert.equal(handoffs, 1);
assert.equal(failed, 3);
sync(0);
assert.equal(destroyed, 1);
sync(1000);
events.ready({ availablePaymentMethods: undefined });
assert.equal(destroyed, 2);
for (const methods of [{ applePay: true }, { applePay: true, googlePay: true }]) {
	sync(1000);
	events.ready({ availablePaymentMethods: methods });
	assert.match(host.style.cssText, /width:100%/);
	assert.equal(await click(), true);
	events.cancel();
	sync(0);
	assert.equal(host, undefined);
}
assert.equal(handoffs, 1);
console.log('Passed: placement, both wallets, validation, locked checkout, cancel, repricing, duplicate events and cleanup.');
