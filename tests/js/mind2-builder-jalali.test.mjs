import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const read=path=>readFile(new URL('../../'+path,import.meta.url),'utf8');
test('public Mind2 site loads the shared Jalali date picker',async()=>{const view=await read('resources/views/mind2/site.blade.php');assert.match(view,/jalali-datepicker\.css/);assert.match(view,/jalali-datepicker\.js/);});
test('public booking and portal date labels explicitly use Persian calendar',async()=>{const booking=await read('resources/mind2-builder/frontend/public-pages.jsx');const portal=await read('resources/mind2-builder/frontend/portal.jsx');for(const source of [booking,portal]){assert.match(source,/calendar:'persian'/);assert.ok(source.includes("timeZone:'Asia/Tehran'"));}});
test('Tarannom demo uses the requested blue palette and transparent footer',async()=>{const demo=JSON.parse(await read('resources/mind2-builder/demo/tarannom.json'));assert.equal(demo.options.theme.primary,'#08679d');assert.equal(demo.options.theme.text,'#1e2a5a');const footer=demo.documents.find(x=>x.kind==='footer');assert.equal(footer.document.settings.background,'');});
test('Jalali picker dispatches native input events through the browser setter',async()=>{const js=await read('public/js/jalali-datepicker.js');assert.match(js,/setNativeValue/);assert.match(js,/new Event\('input'/);assert.match(js,/new Event\('change'/);});

test('Tarannom existing saved documents are recolored at runtime without overwriting their database documents',async()=>{const main=await read('resources/mind2-builder/frontend/main.jsx');const runtime=await read('resources/mind2-builder/frontend/runtime.jsx');assert.ok(main.includes("endsWith('/sites/tarannom-behesht')"));assert.match(main,/paletteMap/);assert.match(runtime,/palette\[value\.toLowerCase\(\)\]/);});
