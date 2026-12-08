import test from 'node:test';
import assert from 'node:assert/strict';
import {managed, validateRows, verifyAnswer, answerChecks} from './background.mjs';

test('only exact managed Ugolini files may be retired', () => {
  assert.ok(managed('ugolini-sync-20261208T123102Z-pages-01.txt'));
  assert.ok(managed('ugolini-current-2026-12-08-catalogue-index.txt'));
  for (const name of ['external-reference-luxureat-cn-pages-01.txt', 'ugolini-current-2026-12-08-media.txt', 'ugolini-sync-my-notes.txt'])
    assert.equal(managed(name), false);
});
test('pending, disabled and duplicate files never pass', () => {
  const file = {name: 'new.txt'};
  validateRows([{...file, status: 'UPLOADED', enabled: true}], [file]);
  for (const rows of [[{...file, status: 'PENDING', enabled: true}], [{...file, status: 'UPLOADED', enabled: false}],
    [{...file, status: 'UPLOADED', enabled: true}, {...file, status: 'UPLOADED', enabled: true}]])
    assert.throws(() => validateRows(rows, [file]));
});
test('answer requires observed price and exact product source', () => {
  const required = ['https://ugolinigroup.com/products/ragu', '4.26'];
  verifyAnswer({answer: '4,26 € https://ugolinigroup.com/products/ragu/'}, required);
  assert.throws(() => verifyAnswer({answer: '4,50 € https://ugolinigroup.com/products/ragu/'}, required));
  assert.throws(() => verifyAnswer({answer: '4,26 € https://example.com/products/ragu/'}, required));
  verifyAnswer({answer: '4,26 € Consulta il prodotto', links: ['https://ugolinigroup.com/products/ragu/']}, required);
  assert.throws(() => verifyAnswer({answer: '4,26 €', links: ['https://ugolinigroup.com/products/ragu-other/']}, required));
  verifyAnswer({answer: '1.650,00 €'}, ['1,650.00']);
  assert.throws(() => verifyAnswer({answer: '650,00 €'}, ['1.650,00']));
  assert.throws(() => verifyAnswer({answer: '1.650,00 €'}, ['650,00']));
});
test('checks derive current price and email from the snapshot', () => {
  const checks = answerChecks({catalogue: [{url: 'https://ugolinigroup.com/products/x/', name: 'X', price: '7,99 €'}],
    pages: [{url: 'https://ugolinigroup.com/contatti/', text: 'Contatti: new@ugolinigroup.com'}]});
  assert.deepEqual(checks[0].needles, ['https://ugolinigroup.com/products/x', '7,99']);
  assert.ok(checks[1].needles.includes('new@ugolinigroup.com'));
});
