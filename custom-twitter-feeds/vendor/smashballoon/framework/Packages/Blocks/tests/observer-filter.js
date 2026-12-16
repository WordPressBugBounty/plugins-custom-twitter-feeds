/**
 * Pins the feed block preview's MutationObserver filter: init's own DOM edits deep in the feed
 * must not schedule init again (it looped, re-firing admin-ajax), an SSR swap must.
 * The predicate is read out of the real source and the built bundle, nothing is copied.
 * Plain nodes stand in for the DOM.
 * Run: node Packages/Blocks/tests/observer-filter.js
 */
const fs = require('fs'), path = require('path'), assert = require('assert');
const read = (f) => fs.readFileSync(path.join(__dirname, f), 'utf8');
const src = read('../src/feed-blocks/create-edit.js').match(/mutations\.some\(\((\w+)\) => (.+?)\)\) schedule\(\)/);
const dist = read('../dist/sb-feed-blocks.js').match(/\.some\((\w+)=>(\1\.target===\w+\|\|\1\.target\.parentNode===\w+)\)&&/);
assert(src && dist, 'observer filter not found in source or dist');
const node = (parentNode) => ({ parentNode });
const root = node(null), raw = node(root), feed = node(raw), deep = node(feed);

for (const [name, param, body, rootVar] of [['source', src[1], src[2], 'root'], ['dist', dist[1], dist[2], dist[2].match(/target===(\w+)/)[1]]]) {
  const pred = new Function(rootVar, 'return (' + param + ') => ' + body)(root);
  // The same wiring as create-edit.js: observer callback -> schedule -> init.
  let inits = 0, pending = 0;
  const schedule = () => { pending++; };
  const observe = (mutations) => { if (mutations.some(pred)) schedule(); };
  const init = () => { inits++; observe([{ target: deep }, { target: feed }, { target: feed }]); }; // init edits inside the feed
  schedule();
  while (pending && inits < 50) { pending--; init(); }
  assert.strictEqual(inits, 1, name + ': init ran ' + inits + ' times, its own edits re-scheduled it');
  observe([{ target: root }]); // loading placeholder -> RawHTML
  assert.strictEqual(pending, 1, name + ': a mutation on root must schedule init');
  pending = 0;
  observe([{ target: raw }]); // new response HTML inside RawHTML
  assert.strictEqual(pending, 1, name + ': a mutation on a child of root must schedule init');
}
console.log('observer filter: ok');
