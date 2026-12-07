import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const theme = readFileSync(new URL('../assets/js/theme.js', import.meta.url), 'utf8');
const source = theme.slice(theme.indexOf('\tconst productStory ='), theme.indexOf('\n\tfor (const carousel of', theme.indexOf('\tconst productStory =')));
function render(kind, images) {
	const story = { slides: ['saved fallback'], replaceChildren(...slides) { this.slides = slides; } };
	const gallery = { querySelectorAll(selector) {
		assert.ok(selector.includes(kind === 'native' ? '[data-gallery-main]' : '.swiper-slide img[src]'));
		return images;
	} };
	vm.runInNewContext(source, { document: {
		querySelector(selector) {
			if (selector === '[data-product-gallery-story]') return story;
			return selector.includes(kind === 'native' ? '.ugolini-independent-gallery' : '.swiper-wrapper') ? gallery : null;
		},
		createElement() { return {}; },
	} });
	return story.slides;
}
const images = Array.from({ length: 8 }, (_, index) => ({ src: `https://example.test/wp-content/uploads/product-${index}.jpg` }));
for (const kind of ['native', 'surecart']) {
	const slides = render(kind, [...images, images[0]]);
	assert.deepEqual(Array.from(slides, slide => slide.src), images.map(image => image.src), `${kind}: use all current product images once, in order`);
	assert.equal(slides[0].className, 'ugolini-carousel__slide is-active');
	assert.ok(slides.slice(1).every(slide => slide.className === 'ugolini-carousel__slide'));
	assert.ok(slides.every(slide => slide.loading === 'lazy'));
}
assert.equal(render('native', [images[0]]).length, 1, 'Single-image products keep one static slide');
assert.equal(render('native', [{ src: 'fallback.jpg', currentSrc: 'responsive.jpg' }])[0].src, 'responsive.jpg');
assert.deepEqual(render('native', []), ['saved fallback'], 'Empty galleries keep the saved WordPress background');
console.log('Passed: native/SureCart product story images, deduplication, single image and empty gallery.');
