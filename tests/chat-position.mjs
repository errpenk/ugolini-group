import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const script = readFileSync(new URL('../assets/js/tawk-chat.js', import.meta.url), 'utf8');
const start = script.indexOf('\tconst positionChat =');
const source = script.slice(start, script.indexOf('\n\tnew MutationObserver(schedulePosition)', start));
let pan = 0, bottom = 20, expanded = false, hidden = false;
const picker = { getBoundingClientRect: () => ({ top: 732 - pan, bottom: 780 - pan }), querySelector: selector => selector === '.gt-selected' ? { getBoundingClientRect: () => ({ top: 732 - pan }) } : options };
const options = { getBoundingClientRect: () => ({ top: 500 - pan }) };
const positions = {};
const context = { innerHeight: 800, positionFrame: 0, observedPicker: picker,
	getComputedStyle(element) { return element === picker ? { bottom: `${bottom}px`, display: hidden ? 'none' : 'block' } : { display: expanded ? 'block' : 'none' }; },
	document: { querySelector: selector => selector === '#gt_float_wrapper' ? picker : null },
	root: { style: { setProperty(name, value) { positions[name] = value; } } }, placeFrame() {} };
vm.runInNewContext(`${source}\nthis.positionChat = positionChat;`, context);
context.positionChat();
assert.equal(positions['--ugolini-chat-bottom'], '80.00px', 'Keep the existing 12px gap above the 48px picker');
pan = 220; context.positionChat();
assert.equal(positions['--ugolini-chat-bottom'], '80.00px', 'Keyboard panning must not add its offset to the chat position');
context.innerHeight = 500; context.positionChat();
assert.equal(positions['--ugolini-chat-bottom'], '80.00px', 'Resizing the viewport must not move chat independently of the picker');
expanded = true; context.positionChat();
assert.equal(positions['--ugolini-chat-bottom'], '312.00px', 'Keep chat above expanded language choices');
pan = 0; context.positionChat();
assert.equal(positions['--ugolini-chat-bottom'], '312.00px', 'Language choices remain stable when the viewport pans back');
expanded = false; bottom = 120; context.positionChat();
assert.equal(positions['--ugolini-chat-bottom'], '180.00px', 'Still respect space reserved for the sticky purchase bar');
hidden = true; context.positionChat();
assert.equal(positions['--ugolini-chat-bottom'], '180.00px', 'A hidden picker must not overwrite the last valid position');
console.log('Passed: keyboard pan/resize, expanded languages, sticky purchase offset and hidden controls.');
