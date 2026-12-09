import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../assets/js/theme.js', import.meta.url), 'utf8');
const start = source.indexOf("(() => {\n\tconst header = document.querySelector('body > header, header.wp-block-template-part');\n\tif (!header) return;\n\tconst update = () => {");
const vars = new Map();
let bottom = 138, resize, observed;
const header = { getBoundingClientRect: () => ({ bottom: bottom + 48 }), querySelector: () => ({ getBoundingClientRect: () => ({ bottom }) }) };
vm.runInNewContext(source.slice(start, source.indexOf('\n})();', start) + 6), {
	document: { querySelector: () => header, documentElement: { style: { setProperty: (key, value) => vars.set(key, value) } } },
	addEventListener() {},
	ResizeObserver: class { constructor(callback) { resize = callback; } observe(element) { observed = element; } },
});
assert.equal(observed, header);
assert.equal(vars.get('--ugolini-site-header-bottom'), '138px');
bottom = 172;
resize();
assert.equal(vars.get('--ugolini-site-header-bottom'), '172px', 'Font/layout changes update the navigation edge without including breadcrumbs');
assert.equal(vars.get('--ugolini-header-bottom'), '220px');
console.log('Passed: header resize updates navigation position independently of breadcrumbs.');
