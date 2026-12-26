import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../assets/js/catalogue-parity.js', import.meta.url), 'utf8');
const matching = source.slice(source.indexOf('\tconst priceOf ='), source.indexOf('\tconst renderChips ='));
const context = { search: { value: '' }, collection: 'pesto' };
vm.runInNewContext(`${matching}\nthis.matches = matches; this.suggestedOptions = suggestedOptions;`, context);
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
context.brandLabels = new Map(['truffleat', 'ugolini-gourmet', 'absent'].map(slug => [slug, { textContent: slug }]));
const empty = { ...all, brands: ['absent'] };
const suggestions = (filters, categories = false) => Array.from(context.suggestedOptions(filters, categories), ({ slug, total }) => [slug, total]);
assert.deepEqual(suggestions(empty), [], 'No alternative matches the search');
context.search.value = ' ROSSO ';
assert.deepEqual(suggestions(empty), [['truffleat', 1], ['ugolini-gourmet', 2]],
	'Count only products in the category, including enquiry products, in filter order');
assert.deepEqual(suggestions({ ...empty, max: '5' }), [['ugolini-gourmet', 1]], 'Keep price bounds on suggestions');
assert.deepEqual(suggestions({ ...empty, min: '7' }), [], 'Omit brands that would still give zero results');
assert.deepEqual(suggestions(all), [], 'No brand to replace');
assert.deepEqual(empty.brands, ['absent'], 'Suggesting a brand leaves the selection unchanged');
context.categoryLinks = new Map(['', 'sughi', 'unused', 'pesto'].map(slug => [slug, { textContent: slug }]));
context.collection = 'unused';
const multiple = { ...all, brands: ['truffleat', 'ugolini-gourmet'] };
assert.deepEqual(suggestions(multiple, true), [['sughi', 1], ['pesto', 3]], 'Keep all brands and tab order, excluding all products and empty categories');
assert.deepEqual(suggestions(filtered, true), [['pesto', 1]], 'Category suggestions honor the selected brand and price range');
assert.deepEqual(suggestions({ ...multiple, min: '6' }, true), [['pesto', 1]], 'Price filters exclude enquiry products');
assert.equal(context.collection, 'unused', 'Rendering suggestions does not change the active category');
context.search.value = 'missing';
assert.deepEqual(suggestions(multiple, true), [], 'No category would match this search');
context.search.value = '';
context.collection = '';
assert.deepEqual(suggestions(empty), [], 'Only suggest brands for a selected category');
assert.deepEqual(suggestions(multiple, true), [], 'No category to replace on the all-products tab');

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
		brandLabels: new Map(['caviareat', 'ugolini-gourmet', 'truffleat'].map(slug => [slug, { textContent: slug }])),
		collection: '', applied: all, update() {}, history: { pushState(state, _, value) { this.state = state; route.written = value; } } };
	route.categoryLinks = new Map(route.categories.map(link => [link.dataset.shopCollection, link]));
	route.brandLinks = Array.from(route.brandLabels.keys(), catalogueBrand => ({
		...route.categories[0], dataset: { catalogueBrand }, classList: { ...route.categories[0].classList }
	}));
	vm.runInNewContext(`${routing}\nthis.readRoute = readRoute; this.writeRoute = writeRoute; this.update = syncSelection;`, route);
	route.readRoute();
	const highlighted = () => route.brandLinks.filter(link => link.classList.active).map(link => link.dataset.catalogueBrand);
	assert.deepEqual(highlighted(), Array.from(route.applied.brands), 'Panel highlights all selected brands');
	const current = route.brandLinks.filter(link => link['aria-current'] === 'page');
	assert.equal(current.length, !route.collection && route.applied.brands.length === 1 ? 1 : 0, 'Only the current brand archive is marked as a page');
	const selected = () => route.categories.filter(link => link.classList.active && link['aria-current'] === 'page').map(link => link.dataset.shopCollection);
	assert.deepEqual(selected(), [route.collection], `One active category, including all products: ${path}`);
	const before = JSON.stringify({ category: route.collection, applied: route.applied });
	route.writeRoute('brand');
	route.writeRoute();
	assert.equal(route.history.state.ugoliniLastFilter, 'brand', 'Price-only changes keep category suggestions');
	route.location = new URL(route.written, 'https://example.test');
	route.readRoute();
	assert.equal(JSON.stringify({ category: route.collection, applied: route.applied }), before, `Reload/back preserves filters: ${path}`);
	route.writeRoute('category');
	assert.equal(route.history.state.ugoliniLastFilter, 'category', 'Clicking a category restores brand suggestions');
	assert.equal(route.location.href, route.written, 'Selection order does not change public URLs');
	route.collection = '';
	route.update();
	assert.deepEqual(selected(), [''], 'All products remains active with a brand filter');
	if (route.applied.brands.length === 1) assert.equal(route.hero, route.applied.brands[0]);
	route.location = new URL('/collections/pesto/?brand=unknown&min=NaN&max=-1', 'https://example.test');
	route.readRoute();
	assert.deepEqual(highlighted(), [], 'Panel clears stale selections on history navigation');
	assert.equal(JSON.stringify(route.applied), JSON.stringify(all), 'Invalid query parameters are ignored');
}
console.log('Passed: brand/category/price/search combinations, alternative brands and categories, enquiry prices, range hints and route round trips.');
