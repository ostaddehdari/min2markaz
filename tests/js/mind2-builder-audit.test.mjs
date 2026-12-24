import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
const manifest=JSON.parse(readFileSync(new URL('../../docs/mind2-builder/wordpress-parity.json',import.meta.url)));
const routes=readFileSync(new URL('../../routes/api.php',import.meta.url),'utf8');
const web=readFileSync(new URL('../../routes/web.php',import.meta.url),'utf8');
test('all 16 Ensha pages have unique native routes and scope',()=>{
  assert.equal(manifest.pages.length,16);
  for(const key of ['id','relativeRoute','shortcode']) assert.equal(new Set(manifest.pages.map(p=>p[key])).size,16);
  assert.ok(manifest.pages.every(p=>p.access&&p.existingBackend.length));
  assert.equal(manifest.extraShortcodes.length,24);
});
test('mapped API families actually exist and remain bridge protected',()=>{
  assert.match(routes,/wordpress\.bridge/);
  let count=0;
  for(const p of manifest.pages)for(const endpoint of p.existingBackend){
    const m=endpoint.match(/^(GET|POST|PUT|PATCH|DELETE) (\/\S+)$/);
    if(!m)continue;
    const literal=m[2].replace(/^\/api\/v1\/centres\/\{centre\}/,'');
    assert.ok(routes.includes("Route::"+m[1].toLowerCase()+"('"+literal+"'"), endpoint);
    count++;
  }
  assert.ok(count>=30);
  assert.match(web,/Route::get\('\/dashboard'.*->name\('dashboard'\)/);
});
test('uploaded Ensha plugin has exactly the mapped page definitions', {skip:!process.env.ENSHA_PLUGIN},()=>{
  const suite=readFileSync(join(process.env.ENSHA_PLUGIN,'ensha-suite.php'),'utf8');
  const block=suite.slice(suite.indexOf('function ensha_page_definitions'),suite.indexOf('function ensha_install_pages'));
  const keys=[...block.matchAll(/^\s*'([a-z_]+)'\s*=>\[/gm)].map(m=>m[1]);
  assert.deepEqual([...keys].sort(),manifest.pages.map(p=>p.id).sort());
  assert.match(suite,/0\.45\.8/);
});
