/**
 * Structural compatibility gate for importing Woact reference documents.
 * Not a renderer/sanitizer: props/styles are untrusted, and legacy widgets
 * must be mapped to native, server-authorized components before publishing.
 */
const pageTypes = new Set(['section','heading','hero','services','product_grid','faq','contact_cta','text','image','button','spacer','divider','container','flex_container','grid_container','logo','menu','contact','social','copyright','cart','newsletter','counselors','assessments','booking','account']);
const layoutTypes = new Set(['contact','social','logo','menu','account','cart','text','newsletter','copyright','button','image']);
const forbidden = new Set(['__proto__','prototype','constructor']);
const own = (o,k) => Object.prototype.hasOwnProperty.call(o,k);
const plain = x => x !== null && typeof x === 'object' && !Array.isArray(x) && (Object.getPrototypeOf(x) === Object.prototype || Object.getPrototypeOf(x) === null);
const check = (condition, message) => { if (!condition) throw new TypeError(message); };
function scan(root) {
  let count = 0;
  const seen = new WeakSet();
  function visit(x, depth) {
    check(depth <= 48 && ++count <= 100000,'Document complexity limit exceeded');
    if (x === null || typeof x === 'boolean') return;
    if (typeof x === 'string') { check(x.length <= 200000,'String too large'); return; }
    if (typeof x === 'number') { check(Number.isFinite(x),'Non-finite number'); return; }
    check(Array.isArray(x) || plain(x),'Only JSON values allowed');
    check(!seen.has(x),'Shared or cyclic object reference'); seen.add(x);
    for (const k of Object.keys(x)) { check(!forbidden.has(k) && !/^on[a-z]/i.test(k),'Unsafe document key'); visit(x[k],depth+1); }
  }
  visit(root,0);
}
function ids() {
  const seen = new Set(); let count = 0;
  return x => {
    check(plain(x) && typeof x.id === 'string' && /^[A-Za-z0-9_-]{1,128}$/.test(x.id),'Invalid element id');
    check(++count <= 1500 && !seen.has(x.id),'Duplicate id or node limit'); seen.add(x.id);
  };
}
function nodes(list, remember, depth=0) {
  check(Array.isArray(list) && depth <= 16,'Invalid page nodes or nesting depth');
  for (const node of list) {
    remember(node); check(pageTypes.has(node.type),'Unknown page widget');
    check(plain(node.props) && plain(node.style),'Widget props and style required');
    nodes(node.children,remember,depth+1);
  }
}
function layout(doc,type) {
  check(plain(doc) && doc.schemaVersion === 2 && doc.type === type && Array.isArray(doc.rows),'Invalid layout document');
  const remember = ids();
  for (const row of doc.rows) {
    remember(row); check(Array.isArray(row.columns),'Invalid columns');
    for (const col of row.columns) {
      remember(col); check(Number.isInteger(col.width) && col.width >= 1 && col.width <= 12 && Array.isArray(col.elements),'Invalid column width or elements');
      for (const element of col.elements) {
        remember(element); check(layoutTypes.has(element.type) && plain(element.props) && plain(element.style),'Unknown layout widget or invalid settings');
      }
    }
  }
}
export function validateWoactDocument(input) {
  scan(input);
  check(plain(input),'Document envelope required');
  if (input.product === 'woact-page') {
    check(input.schemaVersion === 1 && plain(input.document) && input.document.schemaVersion === 1 && plain(input.document.settings),'Unsupported page schema');
    nodes(input.document.nodes,ids());
    return {kind:'page', schemaVersion:1, requiresNativeMapping:true};
  }
  if (input.product === 'woact-layout-bundle') {
    check(input.schemaVersion === 2 && Array.isArray(input.templates) && input.templates.length > 0 && input.templates.length <= 32,'Unsupported layout schema');
    for (const template of input.templates) {
      check(plain(template) && ['header','footer'].includes(template.type) && own(template,'document'),'Invalid layout type');
      layout(template.document,template.type);
    }
    return {kind:'layout-bundle', schemaVersion:2, requiresNativeMapping:true};
  }
  throw new TypeError('Unknown document product');
}
