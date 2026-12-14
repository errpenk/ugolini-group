import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const theme = readFileSync(new URL('../assets/js/theme.js', import.meta.url), 'utf8');
const start = theme.indexOf("(() => {\n\tconst page = document.querySelector('.ugolini-product-page');");
const script = theme.slice(start, theme.indexOf('\nfor (const testimonials of', start));

function render(native, href = '') {
	const events = {}, observers = new Map(), nodes = {};
	let clicks = 0;
	const first = { src: 'first-photo.jpg' }, main = { src: 'second-photo.jpg' };
	const title = { textContent: 'Product title' };
	const price = { textContent: '12,34 €' };
	const source = { href, target: '_blank', textContent: native ? 'CONTATTACI VIA EMAIL' : 'AGGIUNGI AL CARRELLO', disabled: false,
		classList: { contains: () => false }, querySelector: () => null, click() { clicks++; } };
	const gallery = { querySelector(selector) {
		if (native && selector.includes('[data-gallery-index="0"]') || !native && selector.includes('.swiper-slide:first-child')) return first;
		return main;
	} };
	const page = { querySelector(selector) {
		if (selector.includes('state.selectedDisplayAmount')) return native ? null : price;
		if (selector.includes('h1')) return !native || selector.includes('.preview-product-summary h1') ? title : null;
		if (selector.includes('ugolini-amazon-buy')) return native && selector.includes('.ugolini-native-buy') ? source : null;
		if (selector.includes('product-buy-button')) return native ? null : source;
		if (selector.includes('ugolini-product-gallery')) return !native || selector.includes('ugolini-independent-gallery') ? gallery : null;
		return null;
	} };
	const bar = { visible: false, setAttribute() {}, classList: { toggle(_, visible) { bar.visible = visible; } },
		querySelector(selector) { return nodes[selector] ||= { addEventListener(name, callback) { this[name] = callback; } }; } };
	const context = { scrollY: 0, document: { querySelector: () => page, createElement: () => bar, body: { append() {} } },
		addEventListener(name, callback) { events[name] = callback; },
		MutationObserver: class { constructor(callback) { this.callback = callback; } observe(element) { observers.set(element, this.callback); } } };
	vm.runInNewContext(script, context);
	assert.equal(nodes['img'].src, 'first-photo.jpg', 'Thumbnail uses the first photo, even when the main gallery shows the second');
	main.src = 'third-photo.jpg'; observers.get(gallery)();
	assert.equal(nodes['img'].src, 'first-photo.jpg', 'Changing the gallery cannot replace the first-photo thumbnail');
	assert.equal(nodes['.ugolini-sticky-product__title'].textContent, title.textContent);
	assert.equal(nodes['.ugolini-sticky-product__button'].textContent, source.textContent);
	assert.equal(bar.visible, false, 'The same initial visibility rule applies');
	context.scrollY = 100; events.scroll(); assert(bar.visible);
	context.scrollY = 0; events.scroll(); assert(!bar.visible);
	if (native) {
		assert.equal(nodes['.ugolini-sticky-product__button'].href, href, 'Copy the existing purchase/contact destination');
		assert.equal(nodes['.ugolini-sticky-product__button'].target, source.target);
		assert(bar.innerHTML.includes('<a class="ugolini-sticky-product__button"'));
	} else {
		assert.match(bar.innerHTML, /class="ugolini-sticky-product__price notranslate" translate="no"/);
		const stickyPrice = nodes['.ugolini-sticky-product__price'];
		assert.equal(stickyPrice.textContent, price.textContent);
		for (const amount of ['5,25 €', '102 €', '', '12,34 €']) {
			price.textContent = amount;
			observers.get(price)();
			assert.equal(stickyPrice.textContent, amount, 'Mirror SureCart, including a cleared amount');
		}
		nodes['.ugolini-sticky-product__button'].click(); assert.equal(clicks, 1, 'Regular products still invoke their native add-to-cart button');
		source.disabled = true; observers.get(source)();
		assert(nodes['.ugolini-sticky-product__button'].disabled, 'Native disabled state remains synchronized');
	}
}
render(false);
for (const href of ['https://www.amazon.it/dp/B0BHF58598', 'mailto:info@ugolinigroup.com?subject=Blue%20Tin', 'mailto:info@ugolinigroup.com?subject=Beluga%20100%25']) render(true, href);
console.log('Passed: three independent purchase/contact links, fixed first photo, scroll visibility and native cart/disabled behavior.');
