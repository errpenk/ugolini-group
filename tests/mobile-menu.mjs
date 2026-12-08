import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../assets/js/theme.js', import.meta.url), 'utf8');
const submenu = () => {
	const classes = new Set(['is-open']);
	const button = { expanded: 'true', setAttribute(_, value) { this.expanded = value; } };
	return { previousElementSibling: button, classList: {
		contains: name => name === 'ugolini-page-submenu' || classes.has(name),
		remove: name => classes.delete(name),
		toggle(name, open) { if (open) classes.add(name); else classes.delete(name); },
	} };
};
const menus = [submenu(), submenu()];
let click;
const context = { innerWidth: 393, document: {
	querySelectorAll: () => menus.filter(menu => menu.classList.contains('is-open')),
	addEventListener(_, handler) { click = handler; },
} };
vm.runInNewContext(source.slice(source.indexOf('const ugoliniClosePageSubmenus ='), source.indexOf('const ugoliniShopMenu =')) +
	'\nthis.closeSubmenus = ugoliniClosePageSubmenus;\n' +
	source.slice(source.indexOf("document.addEventListener('click', event => {\n\tconst toggle"), source.indexOf('const ugoliniOpenMobileSubmenuLink =')), context);
const list = { querySelectorAll: selector => selector.includes('aria-expanded')
	? menus.map(menu => menu.previousElementSibling).filter(button => button.expanded === 'true')
	: menus.filter(menu => menu.classList.contains('is-open')) };
const button = menus[0].previousElementSibling;
button.nextElementSibling = menus[0];
button.closest = () => list;
const tap = () => click({ target: { closest: () => button } });
context.closeSubmenus();
assert(menus.every(menu => menu.classList.contains('is-open')), 'Mobile pointer/focus leave must preserve every expanded submenu');
tap();
assert(!menus[0].classList.contains('is-open'));
assert.equal(button.expanded, 'false');
assert(menus[1].classList.contains('is-open'), 'Collapsing one mobile submenu leaves its sibling open');
tap();
assert(menus.every(menu => menu.classList.contains('is-open')), 'Opening a mobile submenu leaves its sibling open');
assert.equal(button.expanded, 'true');
context.innerWidth = 1024;
context.closeSubmenus(menus[0]);
assert(menus[0].classList.contains('is-open'));
assert(!menus[1].classList.contains('is-open'), 'Desktop hover still closes other submenus');
assert.equal(menus[1].previousElementSibling.expanded, 'false');
console.log('Passed: mobile expansion persists, explicit collapse and independent siblings, desktop auto-close.');
