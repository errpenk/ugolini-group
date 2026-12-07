import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const theme = readFileSync(new URL('../assets/js/theme.js', import.meta.url), 'utf8');
const start = theme.indexOf('\t\tlet pending = false;', theme.indexOf('const productStory ='));
const source = theme.slice(start, theme.indexOf('\n\t\t(carousel.classList.contains', start));
const classes = () => ({ values: new Set(), toggle(name, enabled) {
	if (enabled) this.values.add(name); else this.values.delete(name);
} });

for (const kind of ['image', 'lazy image', 'figure']) {
	let resolve, reject;
	const image = { dataset: kind === 'lazy image' ? { src: 'next.jpg' } : {},
		decode: () => new Promise((ok, fail) => { resolve = ok; reject = fail; }) };
	const slide = { ...image, classList: classes(), matches: () => kind !== 'figure', querySelector: () => image };
	const slides = [{ dataset: {}, classList: classes() }, slide];
	const buttons = slides.map(() => ({ classList: classes() }));
	slides[0].classList.toggle('is-active', true);
	buttons[0].classList.toggle('is-active', true);
	const context = { slides, buttons, active: 0 };
	vm.runInNewContext(`${source}\nthis.show = show;`, context);
	const loading = context.show(1);
	assert.equal(context.active, 0, `${kind}: retain the current photo while the next decodes`);
	if (kind === 'lazy image') assert.equal(slide.src, 'next.jpg');
	reject(new Error('Image failed'));
	await loading;
	assert.equal(context.active, 0, `${kind}: a failed image must not replace the visible photo`);
	assert(slides[0].classList.values.has('is-active'));
	assert(buttons[0].classList.values.has('is-active'));
	const retry = context.show(1);
	resolve();
	await retry;
	assert.equal(context.active, 1, `${kind}: a successful retry switches the photo and pagination`);
	assert(!slides[0].classList.values.has('is-active'));
	assert(slide.classList.values.has('is-active'));
	assert(buttons[1].classList.values.has('is-active'));
}
console.log('Passed: slow/failed images keep the visible slide; image and figure slides can retry successfully.');
