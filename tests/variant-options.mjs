import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const theme = readFileSync(new URL('../assets/js/theme.js', import.meta.url), 'utf8');
const code = theme.slice(theme.indexOf('function ugoliniVariantOptions'), theme.indexOf('function ugoliniInitOptions'));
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
assert.deepEqual(weights.children.map(p => p.label), ['20 gr', '200 gr', '5 gr', '1 kg']);
assert.equal(weights.selected(), '20 gr');
weights.children[2].disabled = false;
weights.refresh();
assert.equal(weights.children[0].label, '5 gr');
assert.equal(weights.selected(), '20 gr');
assert.equal(render([['2 L'], ['25 ml']], '?size=2-l').selected(), '2 L');
assert.equal(render([['A',true], ['B',true]]).selected(), 'A');
assert.equal(render([['Z',true], ['X'], ['A']]).selected(), 'X');
console.log('Passed: stock, measurements, explicit options and sold-out groups.');
