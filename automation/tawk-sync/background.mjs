import fs from 'node:fs/promises';
import path from 'node:path';
import {execFile} from 'node:child_process';
import {promisify} from 'node:util';
import {fileURLToPath} from 'node:url';
import {createRequire} from 'node:module';

export const ROOT = path.dirname(fileURLToPath(import.meta.url));
const STATE = path.join(ROOT, 'outputs/tawk-auto-sync/state');
const TARGET = 'https://dashboard.tawk.to/#/automation/6ab93e3ca532fa3442d54ef6/agents/07089bc882d43a342d31e3e9/';
const run = promisify(execFile);
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
const read = async (file, fallback = null) => {
  try { return JSON.parse(await fs.readFile(file, 'utf8')); }
  catch (e) { if (e.code === 'ENOENT') return fallback; throw e; }
};
async function save(file, value) {
  await fs.mkdir(path.dirname(file), {recursive: true, mode: 0o700});
  await fs.writeFile(file + '.tmp', JSON.stringify(value, null, 2), {mode: 0o600});
  await fs.rename(file + '.tmp', file);
}
async function crawl(action, extra = []) {
  const config = await read(path.join(ROOT, 'config.json'), {});
  const {stdout} = await run(config.python || '/usr/bin/python3', [path.join(ROOT, 'sync.py'), action, ...extra], {
    env: {...process.env, UGOLINI_SYNC_BASE: ROOT}, timeout: 900000, maxBuffer: 8 * 1024 * 1024,
  });
  return JSON.parse(stdout);
}
export function managed(name) {
  return /^ugolini-sync-\d{8}T\d{6}Z-(?:catalogue\.txt|pages-\d+\.txt|products\.csv)$/.test(name)
    || /^ugolini-current-2026-12-08-(?:pages-\d+\.txt|catalogue-index\.txt|beluga-references\.txt)$/.test(name);
}
export function validateRows(rows, files) {
  for (const {name} of files) {
    const matches = rows.filter(r => r.name === name);
    if (matches.length !== 1 || matches[0].status !== 'UPLOADED' || !matches[0].enabled)
      throw new Error('Document not uniquely uploaded and enabled: ' + name);
  }
}
function exact(page) {
  if (!page.url().startsWith(TARGET)) throw new Error('Wrong property or login required; refusing changes');
}
async function documents(page) {
  if (page.url() === TARGET + 'data-sources') await page.reload();
  else await page.goto(TARGET + 'data-sources');
  await page.getByText('Giulia', {exact: true}).first().waitFor({timeout: 60000});
  exact(page);
  const collapse = page.getByRole('button', {name: '\ue84c', exact: true});
  if (await collapse.isVisible()) await collapse.click();
  await page.getByRole('button', {name: 'Documents', exact: true}).click();
  await page.getByRole('table').waitFor();
}
async function rows(page) {
  exact(page);
  let prior = -1;
  for (let attempt = 0; attempt < 100; attempt++) {
    const result = await page.getByRole('table').getByRole('row').evaluateAll(elements => elements.flatMap(el => {
      const cells = el.querySelectorAll('td');
      if (cells.length < 6) return [];
      const name = cells[1].innerText.trim();
      if (!/\.(txt|csv|pdf)$/i.test(name)) return [];
      return [{name, status: cells[2].innerText.trim().toUpperCase(), enabled: !!el.querySelector('input[role="switch"]')?.checked}];
    }));
    const total = (await page.locator('body').innerText()).match(/\b(\d+) documents\b/i);
    if (total && result.length === Number(total[1])) return result;
    if (result.length === prior && attempt > 8) throw new Error('Incomplete document table; no cutover');
    prior = result.length;
    await page.getByRole('table').getByRole('row').last().scrollIntoViewIfNeeded();
    await page.mouse.wheel(0, 1800);
    await sleep(600);
  }
  throw new Error('Document table exceeds safe loading limit');
}
async function toggle(page, name, enabled) {
  exact(page);
  const row = page.getByRole('table').getByRole('row').filter({has: page.getByRole('cell', {name, exact: true})});
  if (await row.count() !== 1) throw new Error('Missing or duplicate document: ' + name);
  const current = await row.getByRole('switch').isChecked();
  if (current !== enabled) {
    await row.locator('label.tawk-switch').click();
    await page.waitForFunction(({name, enabled}) => {
      const el = [...document.querySelectorAll('tr')].find(el => el.querySelectorAll('td')[1]?.innerText.trim() === name);
      return el?.querySelector('input[role="switch"]')?.checked === enabled;
    }, {name, enabled});
  }
}
async function upload(page, files) {
  exact(page);
  await page.getByRole('button', {name: '\ue897 Add', exact: true}).click();
  await page.getByText('Document', {exact: true}).first().click();
  const chooser = page.waitForEvent('filechooser');
  await page.getByText('Select a document', {exact: true}).click();
  await (await chooser).setFiles(files);
}
async function uploaded(page, files) {
  for (let attempt = 0; attempt < 30; attempt++) {
    await documents(page);
    const table = await rows(page);
    console.log(JSON.stringify({phase: 'UPLOAD_PROCESSING', documents: files.map(f => ({name: f.name,
      status: table.find(r => r.name === f.name)?.status || 'MISSING'}))}));
    if (files.every(f => table.filter(r => r.name === f.name && r.status === 'UPLOADED').length === 1)) return table;
    if (files.some(f => table.some(r => r.name === f.name && /FAIL|ERROR/.test(r.status)))) throw new Error('Upload processing failed');
    await sleep(10000);
  }
  throw new Error('Upload processing did not finish in five minutes');
}
async function rules(page) {
  await page.goto(TARGET + 'prompt');
  const text = await page.locator('[contenteditable]').innerText({timeout: 60000});
  exact(page);
  if (!/SYNC_BATCH/.test(text) || !/CAPTURED_UTC/.test(text) || !/latest|più recente|newest/i.test(text))
    throw new Error('Latest-batch priority rules were changed; review needed');
}
async function ask(page, question) {
  const open = page.getByRole('button', {name: 'Test Agent', exact: true});
  if (await open.isVisible()) await open.click();
  await page.getByRole('button', {name: 'Reset conversation', exact: true}).click();
  const field = page.getByRole('textbox', {name: 'Type a message', exact: true});
  await field.fill(question);
  await field.press('Enter');
  let previous = '', stable = 0;
  for (let attempt = 0; attempt < 45; attempt++) {
    await sleep(2000);
    const text = await page.getByRole('complementary').innerText();
    const answer = text.includes(question) ? text.slice(text.indexOf(question) + question.length) : '';
    if (answer.trim().length > 30 && answer === previous) stable++; else stable = 0;
    previous = answer;
    if (stable >= 3) {
      const links = await page.getByRole('complementary').evaluate((panel, question) => {
        const prompt = [...panel.querySelectorAll('p,div')].filter(el => el.innerText?.trim() === question).at(-1);
        if (!prompt) return [];
        return [...panel.querySelectorAll('a[href]')].filter(a => !prompt.contains(a) &&
          (prompt.compareDocumentPosition(a) & Node.DOCUMENT_POSITION_FOLLOWING)).map(a => a.href);
      }, question);
      return {question, answer, links, observed_at: new Date().toISOString()};
    }
  }
  throw new Error('Agent answer timed out');
}
export function answerChecks(snapshot) {
  const changed = new Set([...(snapshot.changes?.added || []), ...(snapshot.changes?.changed || [])]);
  const card = snapshot.catalogue.find(c => changed.has(c.url) && /\d+[,.]\d{2}/.test(c.price))
    || snapshot.catalogue.find(c => /\d+[,.]\d{2}/.test(c.price));
  if (!card) throw new Error('No price suitable for answer verification');
  const amount = card.price.match(/\d{1,3}(?:[.,\s]\d{3})+[.,]\d{2}|\d+[,.]\d{2}/)[0];
  const contact = snapshot.pages.find(p => p.url === 'https://ugolinigroup.com/contatti/');
  const email = contact?.text.match(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/i)?.[0];
  if (!email) throw new Error('Contact page email could not be verified');
  const checks = [
    {question: `Qual è il prezzo pubblicato di ${card.name}? Usa solo la pagina esatta ${card.url} e riporta il prezzo e il link.`, needles: [card.url.replace(/\/$/, ''), amount]},
    {question: `Qual è l'email di contatto pubblicata da Ugolini Group? Riporta email e link della pagina contatti.`, needles: [email, contact.url.replace(/\/$/, '')]},
  ];
  const content = snapshot.pages.find(p => changed.has(p.url) && !p.url.includes('/products/') && p.url !== contact.url && p.text.length > 150);
  if (content) {
    // shortcut: conservative exact-text verification may reject a correct paraphrase; review the saved transcript if it fails.
    const phrase = content.text.slice(0, 240).trim();
    checks.push({question: `Dalla pagina ${content.url} (${content.title}), cita testualmente l'inizio del testo principale e il link.`, needles: [content.url.replace(/\/$/, ''), phrase.slice(0, 65)]});
  }
  return checks;
}
export function verifyAnswer(result, needles) {
  const normalize = s => s.toLowerCase().replace(/\d{1,3}(?:[.,\s]\d{3})+[.,]\d{2}|\d+[.,]\d{2}/g,
    amount => amount.slice(0, -3).replace(/\D/g, '') + '.' + amount.slice(-2)).replace(/\s+/g, ' ').trim();
  const links = [...(result.links || []), ...(result.answer.match(/https?:\/\/[^\s<>()\]]+/g) || [])];
  const sameUrl = (actual, expected) => {
    try {
      const a = new URL(actual.replace(/[.,;]+$/, '')), b = new URL(expected);
      return a.origin === b.origin && a.pathname.replace(/\/$/, '') === b.pathname.replace(/\/$/, '');
    } catch { return false; }
  };
  if (!needles.every(needle => needle.startsWith('https://') ? links.some(link => sameUrl(link, needle))
    : /^\d+\.\d{2}$/.test(normalize(needle))
      ? (normalize(result.answer).match(/\b\d+\.\d{2}\b/g) || []).includes(normalize(needle))
      : normalize(result.answer).includes(normalize(needle))))
    throw new Error('Answer did not match current public facts; keeping previous knowledge');
}
async function tests(page, snapshot, folder) {
  const transcripts = [];
  for (const check of answerChecks(snapshot)) {
    const result = await ask(page, check.question);
    transcripts.push(result);
    await save(path.join(folder, 'answer-tests.json'), transcripts);
    verifyAnswer(result, check.needles);
  }
}
async function restore(page, journal) {
  await documents(page);
  const current = await rows(page);
  const before = new Map(journal.before.map(r => [r.name, r.enabled]));
  // Restore old working sources first; newly uploaded files remain available but disabled.
  for (const row of current.filter(r => managed(r.name) && before.get(r.name))) await toggle(page, row.name, true);
  for (const row of current.filter(r => managed(r.name) && !before.get(r.name))) await toggle(page, row.name, false);
  await documents(page);
  const restored = await rows(page);
  for (const row of journal.before.filter(r => managed(r.name) && r.enabled)) {
    if (restored.filter(r => r.name === row.name && r.enabled).length !== 1)
      throw new Error('Previous working source missing during rollback: ' + row.name);
  }
  for (const row of restored.filter(r => managed(r.name))) {
    if (row.enabled !== !!before.get(row.name)) throw new Error('Rollback could not be verified: ' + row.name);
  }
}
async function browserTask(mode, snapshot) {
  const require = createRequire(path.join(ROOT, 'package.json'));
  const {chromium} = require('playwright-core');
  const profile = path.join(ROOT, 'chrome-profile');
  await fs.mkdir(profile, {recursive: true, mode: 0o700});
  const context = await chromium.launchPersistentContext(profile, {channel: 'chrome', chromiumSandbox: true,
    headless: mode !== '--login', viewport: {width: 1440, height: 1100}});
  const page = context.pages()[0] || await context.newPage();
  page.setDefaultTimeout(30000);
  const journalFile = path.join(STATE, 'cutover.json');
  const folder = mode === '--run' ? path.dirname(snapshot.files[0].path) : path.join(ROOT, 'verification');
  await fs.mkdir(folder, {recursive: true, mode: 0o700});
  try {
    if (mode === '--login') {
      await page.goto(TARGET + 'data-sources');
      await save(path.join(ROOT, 'status.json'), {status: 'LOGIN_REQUIRED', at: new Date().toISOString()});
      console.log('专用 Chrome 已打开，请登录 tawk；程序会自动检测完成。');
      for (let i = 0; i < 1800; i++) {
        if (page.url().startsWith(TARGET) && await page.getByText('Giulia', {exact: true}).first().isVisible()) {
          await documents(page);
          await rows(page);
          await page.screenshot({path: path.join(folder, 'login-verified.png')});
          return {status: 'LOGIN_VERIFIED'};
        }
        await sleep(2000);
      }
      throw new Error('Login was not completed within one hour');
    }
    await documents(page);
    let journal = await read(journalFile);
    const applied = await read(path.join(STATE, 'applied.json'));
    if (journal && !journal.complete && applied?.batch !== journal.batch) {
      await restore(page, journal);
      journal.complete = true;
      journal.rolled_back = true;
      await save(journalFile, journal);
    }
    if (journal && !journal.complete && applied?.batch === journal.batch) {
      journal.complete = true;
      await save(journalFile, journal);
    }
    await rules(page);
    await documents(page);
    const before = await rows(page);
    if (mode === '--recover') return {status: 'RECOVERED'};
    if (mode === '--probe') {
      const name = 'ugolini-background-upload-check.txt';
      const file = path.join(folder, name);
      await fs.writeFile(file, 'Ugolini Group public contact reference. Website: https://ugolinigroup.com/contatti/ . This is an installation upload check, not a product offer.');
      try {
        if (!before.some(r => r.name === name)) await upload(page, [file]);
        await uploaded(page, [{name}]);
      } finally {
        await documents(page);
        const table = await rows(page);
        if (table.some(r => r.name === name)) await toggle(page, name, false);
      }
      await documents(page);
      const table = await rows(page);
      if (table.filter(r => r.name === name && r.status === 'UPLOADED' && !r.enabled).length !== 1)
        throw new Error('Installation upload check was not verified and disabled');
      await save(path.join(ROOT, 'upload-verified.json'), {at: new Date().toISOString(), name});
      await page.screenshot({path: path.join(folder, 'upload-verified.png')});
      return {status: 'UPLOAD_VERIFIED'};
    }
    if (mode === '--verify') {
      validateRows(before, snapshot.files);
      await tests(page, {...snapshot, changes: {}}, folder);
      await page.screenshot({path: path.join(folder, 'verified.png')});
      await save(path.join(ROOT, 'verification.json'), {at: new Date().toISOString(), batch: snapshot.batch});
      return {status: 'BACKGROUND_VERIFIED', batch: snapshot.batch};
    }
    journal = {batch: snapshot.batch, before, complete: false, started_at: new Date().toISOString()};
    await save(journalFile, journal);
    try {
      const missing = snapshot.files.filter(f => !before.some(r => r.name === f.name));
      if (missing.length) await upload(page, missing.map(f => f.path));
      let table = await uploaded(page, snapshot.files);
      for (const f of snapshot.files) await toggle(page, f.name, true);
      table = await rows(page);
      validateRows(table, snapshot.files);
      const names = new Set(snapshot.files.map(f => f.name));
      for (const row of table.filter(r => managed(r.name) && !names.has(r.name) && r.enabled)) await toggle(page, row.name, false);
      await documents(page);
      table = await rows(page);
      validateRows(table, snapshot.files);
      if (table.some(r => managed(r.name) && !names.has(r.name) && r.enabled)) throw new Error('Stale source still enabled');
      await tests(page, applied ? snapshot : {...snapshot, changes: {}}, folder);
      await page.screenshot({path: path.join(folder, 'verified.png')});
      const receipt = path.join(folder, 'background-receipt.json');
      await save(receipt, {batch: snapshot.batch, documents: table, tests_passed: true, rules_use_latest_batch: true});
      const result = await crawl('commit', ['--receipt', receipt]);
      journal.complete = true;
      await save(journalFile, journal);
      await save(path.join(ROOT, 'verification.json'), {at: new Date().toISOString(), batch: snapshot.batch});
      await save(path.join(ROOT, 'upload-verified.json'), {at: new Date().toISOString(), batch: snapshot.batch});
      return result;
    } catch (error) {
      if ((await read(path.join(STATE, 'applied.json')))?.batch === snapshot.batch) {
        journal.complete = true;
        await save(journalFile, journal);
        return {status: 'SYNCED', batch: snapshot.batch};
      }
      await page.screenshot({path: path.join(folder, 'failure.png')}).catch(() => {});
      await restore(page, journal);
      journal.complete = true;
      journal.rolled_back = true;
      await save(journalFile, journal);
      throw error;
    }
  } catch (error) {
    await page.screenshot({path: path.join(folder, 'attention.png')}).catch(() => {});
    throw error;
  } finally { await context.close(); }
}
async function main(mode) {
  const lock = path.join(ROOT, 'worker.lock');
  let handle;
  try { handle = await fs.open(lock, 'wx', 0o600); }
  catch (e) {
    if (e.code !== 'EEXIST') throw e;
    const pid = Number(await fs.readFile(lock, 'utf8'));
    if (Number.isInteger(pid) && pid > 1) {
      try { process.kill(pid, 0); console.log('Another sync is running'); return; }
      catch (error) { if (error.code !== 'ESRCH') throw error; }
    } else if (Date.now() - (await fs.stat(lock)).mtimeMs < 60000) {
      console.log('Another sync is starting'); return;
    }
    await fs.unlink(lock);
    handle = await fs.open(lock, 'wx', 0o600);
  }
  await handle.writeFile(String(process.pid));
  try {
    await save(path.join(ROOT, 'status.json'), {status: 'RUNNING', mode, at: new Date().toISOString(), codex_required: false});
    let result;
    if (mode === '--login') result = await browserTask(mode);
    else if (['--verify', '--probe'].includes(mode)) result = await browserTask(mode, await read(path.join(STATE, 'applied.json')));
    else {
      const unfinished = await read(path.join(STATE, 'cutover.json'));
      if (unfinished && !unfinished.complete) await browserTask('--recover', await read(path.join(STATE, 'applied.json')));
      result = await crawl('check');
      if (result.status === 'PENDING_UPLOAD') result = await browserTask('--run', await read(path.join(STATE, 'pending.json')));
    }
    await save(path.join(ROOT, 'status.json'), {...result, at: new Date().toISOString(), codex_required: false});
    console.log(JSON.stringify(result));
  } catch (error) {
    await save(path.join(ROOT, 'status.json'), {status: 'NEEDS_ATTENTION', at: new Date().toISOString(), error: error.message, codex_required: false});
    console.error(error.message);
    process.exitCode = 1;
  } finally { await handle.close(); await fs.unlink(lock); }
}
if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  if (!['--run', '--verify', '--probe', '--login'].includes(process.argv[2])) throw new Error('Use --run, --verify, --probe or --login');
  await main(process.argv[2]);
}
