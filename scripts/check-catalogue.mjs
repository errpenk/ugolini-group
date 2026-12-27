import assert from 'node:assert/strict';

const origin = 'https://ugolinigroup.com';
const mobile = { 'User-Agent': 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile Safari/604.1' };
const get = async path => {
	const response = await fetch(new URL(path, origin), { headers: mobile, signal: AbortSignal.timeout(20000) });
	assert.equal(response.status, 200, path);
	return response.text();
};
const fresh = `?verify=${Date.now()}`;
const [shop, caviar, schrenkii, oscietra, freshShop, about, sughi, home, b2b, sitemap] = await Promise.all([
	get('/shop/'),
	get('/collections/caviareat/'),
	get('/products/caviale-schrenkii-imperial/'),
	get('/products/caviale-royal-oscietra/'),
	get(`/shop/${fresh}`),
	get(`/chi-siamo/${fresh}`),
	get(`/collections/sughi/${fresh}`),
	get(`/${fresh}`),
	get(`/b2b/${fresh}`),
	get(`/wp-sitemap.xml${fresh}`),
]);

// Use the published URL sets, including the independent products stored as pages.
const locations = xml => [...xml.matchAll(/<loc>([^<]+)<\/loc>/g)].map(([, value]) => {
	const url = new URL(value);
	assert.equal(url.origin, origin, value);
	return url.pathname;
});
async function sitemapPaths(type) {
	const files = locations(sitemap).filter(path => path.startsWith(`/wp-sitemap-posts-${type}-`));
	assert.ok(files.length, `Missing ${type} sitemap`);
	const paths = (await Promise.all(files.map(path => get(path + fresh)))).flatMap(locations);
	assert.ok(paths.length, `Empty ${type} sitemap`);
	assert.equal(new Set(paths).size, paths.length, `Duplicate URLs in ${type} sitemap`);
	return paths;
}
const [pages, products] = await Promise.all([sitemapPaths('page'), sitemapPaths('sc_product')]);
for (const path of ['/', '/products/', '/chi-siamo/', '/b2b/', '/blog/', '/events/', '/galleria/', '/faq/', '/contatti/', '/supporto/', '/recensioni-verificate/']) {
	assert.ok(pages.includes(path), `Missing public page: ${path}`);
}
for (const path of pages) assert.doesNotMatch(path, /^\/(catalogo|editoriale|checkout|customer-dashboard)\//);
const independent = pages.filter(path => path.startsWith('/products/') && path !== '/products/');
const expected = new Set([...products, ...independent]);
assert.equal(expected.size, products.length + independent.length, 'Product URL shared by a page and a SureCart product');

// The server sends the full grid. catalogue-parity.js sets hidden only after reading the route.
const members = (cards, slug) => new Set([...cards.keys()].filter(url => !slug || cards.get(url).includes(slug)));
function catalogue(html, path) {
	assert.ok(html.includes('data-catalogue-complete'), `${path}: incomplete catalogue`);
	assert.ok(html.includes('catalogue-parity.js'), `${path}: missing filter script`);
	const brands = [...html.matchAll(/<input\b[^>]*data-filter-brand[^>]*data-shop-collection="([^"]+)"/g)].map(match => match[1]);
	const panel = html.match(/<nav class="ugolini-brand-panel"[^>]*>([\s\S]*?)<\/nav>/)?.[1];
	assert.ok(panel && brands.length, `${path}: missing brand navigation`);
	assert.match(panel, /<button\b[^>]*aria-expanded="false"[^>]*aria-controls="ugolini-brand-links"/, `${path}: missing collapsed mobile toggle`);
	assert.match(panel, /<div id="ugolini-brand-links">/, `${path}: missing mobile toggle target`);
	const links = [...panel.matchAll(/<a\b[^>]*data-catalogue-brand="([^"]+)"[^>]*href="([^"]+)"[^>]*>\s*<img\b[^>]*\bsrc="([^"]+)"[^>]*\balt="[^"]+"/g)];
	assert.deepEqual(links.map(match => match[1]), brands, `${path}: logo links differ from filter brands`);
	for (const [, brand, href, image] of links) {
		assert.ok(new URL(href, origin).pathname.endsWith(`/${brand}/`), `${path}: wrong link for ${brand}`);
		assert.match(image, /\/wp-content\/uploads\//, `${path}: expected a Media Library logo for ${brand}`);
	}
	const cards = new Map();
	for (const [, attrs, link] of html.matchAll(/<article\b([^>]*\bdata-product-card\b[^>]*)>\s*<a\b[^>]*\bhref="([^"]+)"/g)) {
		const url = new URL(link, origin);
		assert.equal(url.origin, origin, link);
		assert.ok(!cards.has(url.pathname), `${path}: duplicate ${link}`);
		const terms = attrs.match(/\bdata-collections="([^"]*)"/);
		assert.ok(terms, `${path}: missing collection metadata on ${link}`);
		cards.set(url.pathname, terms[1].split('|'));
	}
	assert.deepEqual(new Set(cards.keys()), expected, `${path}: product URLs differ from WordPress sitemaps`);
	const slug = path.match(/^\/collections\/([^/]+)\//)?.[1];
	if (slug) assert.ok(html.includes(`data-shop-collection="${slug}"`), `${path}: missing filter control`);
	const matching = members(cards, slug);
	const count = html.match(/\bdata-shop-count\b[^>]*>\s*(\d+)/)?.[1];
	assert.ok(matching.size, `${path}: no matching products`);
	assert.equal(matching.size, Number(count), `${path}: collection membership differs from displayed count`);
	return { cards, matching };
}
const all = catalogue(shop, '/products/').cards;
const live = catalogue(freshShop, '/products/').cards;
const categories = new Set([...freshShop.matchAll(/<a\b[^>]*\bdata-shop-collection="([^"]+)"/g)].map(match => match[1]));
assert.ok(categories.size, 'Missing category tabs');
for (const [path, terms] of live) {
	assert.ok(terms.some(term => categories.has(term)), `No category tab covers ${path}`);
}
for (const slug of categories) {
	const path = `/collections/${slug}/`;
	const { matching } = catalogue(await get(path + fresh), path);
	assert.deepEqual(matching, members(live, slug), `${slug}: filtered URLs differ from shop`);
}
for (const [slug, html] of [['caviareat', caviar], ['sughi', sughi]]) {
	const { matching } = catalogue(html, `/collections/${slug}/`);
	assert.deepEqual(matching, members(all, slug), `${slug}: filtered URLs differ from shop`);
	console.log(`${slug}: ${matching.size} of ${all.size} products`);
}

// Match each live SureCart variant by ID, independent of JSON field order or price changes.
function checkVariants(html, path) {
	assert.ok(!html.includes('data-catalogue-brand='), `${path}: brand panel on a product detail page`);
	const raw = html.match(/<form\b[^>]*data-sc-block-id="product-page"[^>]*data-wp-context='([^']+)'/);
	assert.ok(raw, `${path}: missing SureCart product context`);
	const { variants, selectedPrice } = JSON.parse(raw[1].replaceAll('&#039;', "'").replaceAll('&amp;', '&'));
	const group = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)]
		.map(([, json]) => JSON.parse(json)).find(item => item['@type'] === 'ProductGroup');
	assert.ok(variants?.length > 1 && group?.hasVariant?.length, `${path}: missing product variants`);
	assert.equal(group.hasVariant.length, variants.length, `${path}: variation count`);
	const controls = [...html.matchAll(/<[^<>]*\bwp-block-surecart-product-variant-pill\b[^<>]*data-wp-context='([^']+)'/g)]
		.map(([, json]) => JSON.parse(json).option_value);
	assert.deepEqual(new Set(controls), new Set(variants.map(v => v.option_1)), `${path}: size controls differ from SureCart`);
	for (const variant of variants) {
		const label = `${path}: ${variant.option_1}`;
		const item = group.hasVariant.find(row => row['@id']?.endsWith(`#variant-${variant.id}`));
		const offer = item?.offers?.[0];
		assert.ok(item?.name.endsWith(variant.option_1) && offer, `${label}: missing matching offer`);
		const cents = variant.amount ?? selectedPrice.amount;
		assert.ok(Number.isInteger(cents) && cents > 0, `${label}: invalid amount`);
		assert.equal(offer.priceCurrency, selectedPrice.currency.toUpperCase(), `${label}: currency`);
		assert.equal(Math.round(Number(offer.price) * 100), cents, `${label}: price differs from SureCart`);
	}
	return variants.length;
}
const checked = checkVariants(schrenkii, 'Schrenkii') + checkVariants(oscietra, 'Oscietra');

assert.ok(!freshShop.includes('ugolini-home-collections'), 'Shop returned the homepage');
assert.ok(/<img\b[^>]*src="[^"]*\/wp-content\/uploads\/[^"]*ugolini-family[^"]*"/.test(about), 'Missing family image');
assert.ok(about.includes('ugolini-timeline--about'), 'Missing company timeline');
assert.ok(/ugolini-collection-editorial-section[\s\S]*ugolini-professional-assurances[\s\S]*ugolini-newsletter/.test(sughi), 'Missing collection sections');
const footer = home.match(/<footer\b[\s\S]*?<\/footer>/)?.[0] || '';
const payments = footer.split('class="ugolini-footer-payments"')[1];
assert.ok(footer.includes('ugolini-footer-layout') && payments, 'Missing footer or payment group');
for (const method of ['Cards', 'Alipay']) assert.ok(payments.includes(`aria-label="${method}"`), `Missing payment label: ${method}`);
const main = home.match(/<main\b[\s\S]*?<\/main>/)?.[0] || '';
const business = [...main.matchAll(/<a\b[^>]*href="([^"]+)"/g)].map(([, href]) => new URL(href, origin))
	.filter(url => url.origin === origin && url.pathname === '/b2b/');
assert.ok(business.length, 'Missing B2B link in homepage content');
for (const url of business) {
	if (url.hash) assert.ok(b2b.includes(`id="${url.hash.slice(1)}"`), `Missing B2B target: ${url.hash}`);
}
assert.ok(b2b.includes('id="dalla-selezione-al-riordino"'), 'Missing B2B ordering section');
console.log(`Verified ${products.length} SureCart products, ${independent.length} independent products, ${checked} variant prices and ${pages.length} page URLs.`);
