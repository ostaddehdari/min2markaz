/* Public and standalone runtime for the centre's saved global identity and custom code. */
(() => {
  'use strict';
  const settings = window.__MIND2_SITE_SETTINGS__;
  if (!settings) return;
  const css = typeof settings.customCss === 'string' ? settings.customCss : '';
  if (css) { const style = document.createElement('style'); style.id = 'mind2-centre-custom-css'; style.textContent = css; document.head.append(style); }
  if (settings.fontData && settings.fontName) {
    const fontStyle = document.createElement('style');
    const safeName = String(settings.fontName).replace(/[^A-Za-z0-9_-]/g, '');
    const mime = ['font/woff2', 'font/woff', 'font/ttf', 'application/font-sfnt'].includes(settings.fontMime) ? settings.fontMime : 'font/woff2';
    fontStyle.textContent = `@font-face{font-family:"${safeName}";src:url("${settings.fontData}") format("${mime === 'font/woff2' ? 'woff2' : mime === 'font/woff' ? 'woff' : 'truetype'}");font-display:swap}:root{--m2-site-font:"${safeName}",Tahoma,sans-serif}`;
    document.head.append(fontStyle);
  }
  const name = String(settings.name || settings.title || '').trim();
  const logoUrl = typeof settings.logoUrl === 'string' ? settings.logoUrl : '';
  // Identity is rendered by React. Never mutate its subtree from MutationObserver.
  if (name) document.title = name;
  if (settings.allowCustomJs === true && settings.preview !== true && typeof settings.customJs === 'string' && settings.customJs.trim()) {
    const run = () => {
      try { const fn = new Function('Mind2Site', settings.customJs); fn(Object.freeze({ title: name, description: settings.description || '', base: settings.base || location.pathname })); }
      catch (error) { console.error('Mind2 custom JavaScript failed:', error); }
    };
    if (document.readyState === 'complete') run(); else window.addEventListener('load', run, { once: true });
  }
})();
