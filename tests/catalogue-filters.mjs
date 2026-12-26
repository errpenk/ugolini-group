import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../assets/js/catalogue-parity.js', import.meta.url), 'utf8');
const matching = source.slice(source.indexOf('\tconst priceOf ='), source.indexOf('\tconst renderChips ='));
const context = { search: { value: '' }, collection: 'pesto' };
vm.runInNewContext(`${matching}\nthis.matches = matches; this.suggestedBrands = suggestedBrands;`, context);
const card = (terms, price) => ({ dataset: { name: 'pesto rosso', collections: terms, price } });
const pesto = card('pesto|ugolini-gourmet', '4.95');
const other = card('pesto|truffleat', '6');
const request = card('pesto|ugolini-gourmet', '');
const all = { brands: [], min: '', max: '' };
assert(context.matches(pesto, all));
assert(context.matches(request, all), 'Enquiry products remain visible without a price condition');
assert(!context.matches(card('sughi|ugolini-gourmet', '4'), all), 'Category restricts the result');
const filtered = { brands: ['ugolini-gourmet'], min: '4', max: '5' };
assert(context.matches(pesto, filtered), 'Brand and category intersect, with inclusive prices');
assert(!context.matches(other, filtered));
assert(!context.matches(request, filtered), 'Missing prices must not be treated as zero');
assert(!context.matches(pesto, { ...all, max: '0' }), 'A zero price is an active bound');
assert(context.matches(pesto, { ...filtered, min: '4.95', max: '4.95' }));
assert(context.matches(other, { ...all, brands: ['truffleat', 'ugolini-gourmet'] }), 'Brands within the group are alternatives');
assert(context.matches(pesto, { ...filtered, min: '100' }, false), 'Range hints ignore the draft price condition');
context.search.value = '  ROSSO ';
assert(context.matches(pesto, filtered));
context.search.value = 'caviale';
assert(!context.matches(pesto, all), 'Search still combines with filters');

context.cards = [pesto, other, request, card('sughi|truffleat', '4')];
context.brandNames = new Map([['truffleat', 'First'], ['ugolini-gourmet', 'Second'], ['absent', 'Third']]);
const empty = { ...all, brands: ['absent'] };
const suggestions = filters => Array.from(context.suggestedBrands(filters), ({ slug, name, total }) => [slug, name, total]);
assert.deepEqual(suggestions(empty), [], 'No alternative matches the search');
context.search.value = ' ROSSO ';
assert.deepEqual(suggestions(empty), [['truffleat', 'First', 1], ['ugolini-gourmet', 'Second', 2]],
	'Count only products in the category, including enquiry products, in filter order');
assert.deepEqual(suggestions({ ...empty, max: '5' }), [['ugolini-gourmet', 'Second', 1]], 'Keep price bounds on suggestions');
assert.deepEqual(suggestions({ ...empty, min: '7' }), [], 'Omit brands that would still give zero results');
assert.deepEqual(suggestions(all), [], 'No brand to replace');
assert.deepEqual(empty.brands, ['absent'], 'Suggesting a brand leaves the selection unchanged');
context.collection = '';
assert.deepEqual(suggestions(empty), [], 'Only suggest brands for a selected category');

const routing = source.slice(source.indexOf('\tconst selectedSlug ='), source.indexOf('\tconst heroImages ='));
for (const path of ['/collections/pesto/?brand=ugolini-gourmet&min=4&max=5', '/collections/caviareat/?min=80', '/ugolini-gourmet/', '/products/?brand=caviareat,truffleat', '/products/#pesto']) {
	const route = { location: new URL(path, 'https://example.test'), URL, URLSearchParams,
		categories: ['', 'pesto', 'sughi'].map(slug => ({
			dataset: { shopCollection: slug },
			classList: { toggle(name, on) { if (name === 'is-active') this.active = on; } },
			setAttribute(name, value) { this[name] = value; }, removeAttribute(name) { delete this[name]; }
		})),
		brandInputs: [], syncHero(slug) { route.hero = slug; },
		document: { querySelectorAll: () => [], querySelector: () => null },
		brandNames: new Map(['caviareat', 'ugolini-gourmet', 'truffleat'].map(slug => [slug, slug])),
		collection: '', applied: all, update() {}, history: { pushState(_, __, value) { route.written = value; } } };
	vm.runInNewContext(`${routing}\nthis.readRoute = readRoute; this.writeRoute = writeRoute; this.update = syncSelection;`, route);
	route.readRoute();
	const selected = () => route.categories.filter(link => link.classList.active && link['aria-current'] === 'page').map(link => link.dataset.shopCollection);
	assert.deepEqual(selected(), [route.collection], `One active category, including all products: ${path}`);
	const before = JSON.stringify({ category: route.collection, applied: route.applied });
	route.writeRoute();
	route.location = new URL(route.written, 'https://example.test');
	route.readRoute();
	assert.equal(JSON.stringify({ category: route.collection, applied: route.applied }), before, `Reload/back preserves filters: ${path}`);
	route.collection = '';
	route.update();
	assert.deepEqual(selected(), [''], 'All products remains active with a brand filter');
	if (route.applied.brands.length === 1) assert.equal(route.hero, route.applied.brands[0]);
	route.location = new URL('/collections/pesto/?brand=unknown&min=NaN&max=-1', 'https://example.test');
	route.readRoute();
	assert.equal(JSON.stringify(route.applied), JSON.stringify(all), 'Invalid query parameters are ignored');
}
console.log('Passed: brand/category/price/search combinations, alternative brands, enquiry prices, range hints and route round trips.');
