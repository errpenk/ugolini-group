import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const code = readFileSync(new URL('../assets/js/seasonal-welcome.js', import.meta.url), 'utf8');
const dataset = { start: '2031-12-05T00:00:00+01:00', end: '2032-01-03T00:00:00+01:00' };
const start = Date.parse(dataset.start), end = Date.parse(dataset.end);
const origin = 'https://example.test';
const visit = ({ now = start, type = 'navigate', referrer = '', session = new Map(), blocked = false } = {}) => {
	const events = {};
	const card = { dataset, querySelector: () => ({}) };
	const dialog = {
		setAttribute() {}, append() {}, remove() { this.removed = true; },
		addEventListener(name, fn) { events[name] = fn; },
		showModal() { this.open = true; },
		focus() { assert.equal(this.open, true); this.focused = true; },
		close() { this.open = false; events.close(); }
	};
	const window = {
		ugoliniSeasonalWelcome: 'fixture', HTMLDialogElement: { prototype: dialog },
		addEventListener(name, fn) { events[name] = fn; }, removeEventListener() {}
	};
	vm.runInNewContext(code, {
		window, document: {
			referrer, body: { append() {} }, querySelector() { return null; },
			createElement(name) {
				if (name === 'template') return { content: {querySelector: () => card} };
				return name === 'dialog' ? dialog : {setAttribute() {}, addEventListener() {}};
			}
		},
		sessionStorage: {
			getItem(key) { if (blocked) throw Error(); return session.get(key); },
			setItem(key,value) { session.set(key, value); }
		},
		location: { origin }, performance: { getEntriesByType: () => [{type}] },
		Date: {parse: Date.parse, now: () => now}, clearTimeout() {},
		setTimeout(fn, delay) { assert.ok(delay > 0 && delay <= 2147483647); events.timeout = () => { now += delay; fn(); }; }
	});
	return {dialog, events};
};
const session = new Map();
const first = visit({session});
assert.equal(first.dialog.open, true);
assert.equal(first.dialog.focused, true);
assert.ok(!visit({session}).dialog.open);
assert.ok(!visit({now: start - 1}).dialog.open);
assert.ok(!visit({now: end}).dialog.open);
const last = visit({ now: end - 1 });
last.events.timeout();
assert.equal(last.dialog.removed, true);
first.events.pagehide();
assert.equal(first.dialog.removed, true);
assert.equal(visit().dialog.open, true);
for (const blocked of [true,false]) {
	for (const type of ['reload','back_forward']) assert.ok(!visit({type,blocked}).dialog.open);
	assert.ok(!visit({referrer: origin + '/shop/',blocked}).dialog.open);
}
console.log('PASS welcome time limits, expiry, fresh tabs, navigation, storage and history');
