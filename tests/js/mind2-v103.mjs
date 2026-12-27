import assert from 'node:assert/strict';
import { defaultOptions, menuTree } from '../../resources/mind2-builder/core/site-design.mjs';

const defaults = defaultOptions();
assert.equal(defaults.primaryMenu, null);
assert.deepEqual(Object.keys(defaults.site).sort(), ['customCss','customJs','description','fontData','fontMime','fontName','logoMediaId','name','libraries'].sort());

const tree = menuTree([
  { id: 'home', parent: null, label: 'خانه', url: '/' },
  { id: 'services', parent: null, label: 'خدمات', url: '/services' },
  { id: 'family', parent: 'services', label: 'خانواده', url: '/services/11' },
  { id: 'marriage', parent: 'family', label: 'ازدواج', url: '/services/12' },
]);
assert.equal(tree.length, 2);
assert.equal(tree[1].children[0].children[0].label, 'ازدواج');
assert.throws(() => menuTree([
  { id: 'a', parent: 'b', label: 'الف', url: '/' },
  { id: 'b', parent: 'a', label: 'ب', url: '/' },
]), /hierarchy/);
assert.throws(() => menuTree([{ id: 'a', parent: null, label: 'نامعتبر', url: 'javascript:alert(1)' }]), /menu item/);
console.log('Mind2 v1.0.3 schema/menu tests passed.');
