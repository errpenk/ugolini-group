import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const theme = readFileSync(new URL('../assets/js/theme.js', import.meta.url), 'utf8');
const code = theme.slice(theme.indexOf('function ugoliniSizeOrder'), theme.indexOf('function ugoliniInitOptions'));
function render(values, search = '') {
	let refresh;
	const children = values.map(([label, disabled], index) => ({
		label, disabled, checked: !index, removeAttribute() {}, setAttribute() {},
		get classList() { return {contains: () => !!this.disabled}; },
		dataset: {wpContext: JSON.stringify({option_value: label, option_name_slug: 'size'})},
		getAttribute(key) { return String(key === 'aria-disabled' ? this.disabled : this.checked); },
		click() { assert(!this.disabled); children.forEach(p => p.checked = this === p); }
	}));
	const wrapper = {
		children, closest: () => null, querySelectorAll: () => children, addEventListener() {},
		insertBefore(pill, ref) {
			children.splice(children.indexOf(pill), 1);
			children.splice(children.indexOf(ref), 0, pill);
		}
	};
	vm.runInNewContext(code + '\nugoliniVariantOptions(wrapper);', {
		wrapper, URLSearchParams, location: {search},
		MutationObserver: class { constructor(cb) {refresh = cb;} observe() {} }
	});
	return {children, refresh, selected: () => children.find(p => p.checked).label};
}
const weights = render([['1 kg', true], ['200 gr'], ['20 gr'], ['5 gr', true]]);
assert.deepEqual(weights.children.map(p => p.label), ['5 gr', '20 gr', '200 gr', '1 kg']);
assert.equal(weights.selected(), '20 gr');
weights.children[0].disabled = false;
weights.children[2].disabled = true;
weights.refresh();
assert.deepEqual(weights.children.map(p => p.label), ['5 gr', '20 gr', '200 gr', '1 kg']);
assert.equal(weights.selected(), '20 gr');
assert.equal(render([['2 L'], ['25 ml']], '?size=2-l').selected(), '2 L');
assert.equal(render([['A',true], ['B',true]]).selected(), 'A');
assert.equal(render([['Z',true], ['X'], ['A']]).selected(), 'X');
const allSold = render([['2 L',true], ['120 ml',true], ['10 cl',true]]);
assert.deepEqual(allSold.children.map(p => p.label), ['10 cl', '120 ml', '2 L']);
const labels = render([['Medium', true], ['Small'], ['Large']]);
assert.deepEqual(labels.children.map(p => p.label), ['Medium', 'Small', 'Large']);
assert.equal(labels.selected(), 'Small');
const mixed = render([['1 kg'], ['100 grammi', true], ['0,25 kg'], ['10 g', true]]);
assert.deepEqual(mixed.children.map(p => p.label), ['10 g', '100 grammi', '0,25 kg', '1 kg']);
assert.equal(mixed.selected(), '0,25 kg');
console.log('Passed: ascending sizes regardless of stock, available defaults, explicit options and sold-out groups.');
