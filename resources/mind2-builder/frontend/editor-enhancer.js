/* Mind2Markaz 1.0.3 editor UX layer. Uses the existing authenticated React editor/API. */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const text = (el) => (el?.textContent || '').trim();
  const csrf = () => $('meta[name="csrf-token"]')?.content || '';
  const uid = () => (crypto.randomUUID ? crypto.randomUUID() : 'n' + Date.now() + Math.random().toString(16).slice(2)).replace(/[^A-Za-z0-9_-]/g, '-');
  const apiFactory = (base) => async (path, method = 'GET', body = undefined) => {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' };
    let payload = body;
    if (body !== undefined && !(body instanceof FormData)) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }
    const response = await fetch(base.replace(/\/$/, '') + path, { method, headers, body: payload, credentials: 'same-origin', cache: 'no-store' });
    if (response.status === 204) return null;
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || data.errors && Object.values(data.errors).flat().join('، ') || `خطای سرور ${response.status}`);
    return data;
  };
  const button = (label, className = '') => { const b = document.createElement('button'); b.type = 'button'; b.textContent = label; if (className) b.className = className; return b; };
  const field = (label, input) => { const wrap = document.createElement('label'); wrap.className = 'm2-ux-field'; const caption = document.createElement('span'); caption.textContent = label; wrap.append(caption, input); return wrap; };
  const input = (value = '', type = 'text') => { const el = document.createElement('input'); el.type = type; el.value = value ?? ''; return el; };
  const textarea = (value = '', rows = 5) => { const el = document.createElement('textarea'); el.rows = rows; el.value = value ?? ''; return el; };
  const setControlled = (el, value) => {
    const proto = el instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : el instanceof HTMLSelectElement ? HTMLSelectElement.prototype : HTMLInputElement.prototype;
    const setter = Object.getOwnPropertyDescriptor(proto, 'value')?.set;
    if (setter) setter.call(el, value); else el.value = value;
    el.dispatchEvent(new Event(el instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }));
    if (!(el instanceof HTMLSelectElement)) el.dispatchEvent(new Event('change', { bubbles: true }));
  };

  function initEditor(root) {
    const api = apiFactory(root.dataset.api);
    const workspace = $('.m2-workspace', root);
    const toolbar = $('.m2-toolbar', root);
    if (!workspace || !toolbar || workspace.dataset.m2Enhanced === '1') return;
    workspace.dataset.m2Enhanced = '1';
    workspace.dataset.activePanel = 'elements';
    const sidebar = $('.m2-sidebar', workspace), inspector = $('.m2-inspector', workspace), canvas = $('.m2-canvas', workspace);
    if (!sidebar || !inspector || !canvas) return;

    const tabs = document.createElement('div');
    tabs.className = 'm2-ux-panel-tabs';
    const elementsTab = button('عناصر', 'active');
    const settingsTab = button('تنظیمات');
    tabs.append(elementsTab, settingsTab); workspace.append(tabs);
    const activatePanel = (name) => {
      workspace.dataset.activePanel = name;
      elementsTab.classList.toggle('active', name === 'elements');
      settingsTab.classList.toggle('active', name === 'settings');
    };
    elementsTab.addEventListener('click', () => activatePanel('elements'));
    settingsTab.addEventListener('click', () => activatePanel('settings'));

    // Keep the document table out of the design surface; document management remains in the workspace page.
    sidebar.classList.add('m2-ux-elements');
    inspector.classList.add('m2-ux-settings');

    const groups = Array.from(toolbar.children);
    const firstGroup = groups[0] || toolbar;
    const lastGroup = groups[groups.length - 1] || toolbar;
    const importInput = $('input[type="file"][accept*="json"]', sidebar);
    const settingsButton = $$('button', firstGroup).find(b => text(b).includes('منو و طراحی سراسری'));
    if (settingsButton) {
      settingsButton.textContent = 'تنظیمات سایت';
      settingsButton.addEventListener('click', (event) => {
        event.preventDefault(); event.stopImmediatePropagation(); openSettings();
      }, true);
    }
    const topImport = button('ورود JSON', 'm2-ux-toolbar-button');
    topImport.addEventListener('click', () => importInput?.click());
    const topExport = button('خروج JSON', 'm2-ux-toolbar-button');
    topExport.addEventListener('click', () => {
      const exportButton = $$('button', inspector).find(b => text(b).includes('خروجی JSON نسخه‌دار'));
      if (exportButton) exportButton.click(); else showNotice('ابتدا یک سند را باز کنید.');
    });
    const navButton = button('لایه‌ها', 'm2-ux-toolbar-button');
    navButton.addEventListener('click', openNavigator);
    firstGroup.append(topImport, topExport, navButton);
    if (settingsButton) firstGroup.append(settingsButton);

    const notice = document.createElement('div'); notice.className = 'm2-ux-notice'; notice.setAttribute('role', 'status'); root.append(notice);
    let noticeTimer;
    function showNotice(message, bad = false) {
      notice.textContent = message; notice.dataset.error = bad ? 'yes' : 'no'; notice.classList.add('show');
      clearTimeout(noticeTimer); noticeTimer = setTimeout(() => notice.classList.remove('show'), 3600);
    }

    function makeModal(title) {
      const overlay = document.createElement('div'); overlay.className = 'm2-ux-overlay';
      const panel = document.createElement('section'); panel.className = 'm2-ux-modal'; panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-modal', 'true');
      const head = document.createElement('header'); head.className = 'm2-ux-modal-head';
      const h = document.createElement('h2'); h.textContent = title;
      const close = button('×', 'm2-ux-close'); close.setAttribute('aria-label', 'بستن');
      head.append(h, close); panel.append(head); overlay.append(panel); document.body.append(overlay);
      const dismiss = () => overlay.remove(); close.addEventListener('click', dismiss);
      overlay.addEventListener('mousedown', e => { if (e.target === overlay) dismiss(); });
      const esc = e => { if (e.key === 'Escape') { dismiss(); document.removeEventListener('keydown', esc); } };
      document.addEventListener('keydown', esc);
      return { overlay, panel, dismiss };
    }

    async function openSettings() {
      try {
        const record = await api('/options');
        const options = record.options || {};
        const site = { name: '', description: '', logoMediaId: null, fontName: 'Tahoma', fontData: null, fontMime: null, customCss: '', customJs: '', ...(options.site || {}) };
        const modal = makeModal('تنظیمات کلی وب‌سایت مرکز');
        const tabsBar = document.createElement('div'); tabsBar.className = 'm2-ux-modal-tabs';
        const identityTab = button('هویت و ظاهر', 'active'), codeTab = button('CSS و JavaScript'); tabsBar.append(identityTab, codeTab);
        const identity = document.createElement('div'); identity.className = 'm2-ux-settings-pane';
        const code = document.createElement('div'); code.className = 'm2-ux-settings-pane'; code.hidden = true;
        identityTab.addEventListener('click', () => { identity.hidden = false; code.hidden = true; identityTab.classList.add('active'); codeTab.classList.remove('active'); });
        codeTab.addEventListener('click', () => { identity.hidden = true; code.hidden = false; codeTab.classList.add('active'); identityTab.classList.remove('active'); });
        const name = input(site.name); name.maxLength = 140;
        const description = textarea(site.description, 3); description.maxLength = 500;
        const logo = input('', 'file'); logo.accept = 'image/png,image/jpeg,image/webp,image/gif';
        const logoState = document.createElement('p'); logoState.className = 'm2-ux-muted'; logoState.textContent = site.logoMediaId ? 'لوگوی فعلی ثبت شده است.' : 'لوگویی انتخاب نشده است.';
        const fontName = input(site.fontName || 'Tahoma'); fontName.maxLength = 40;
        const font = input('', 'file'); font.accept = '.woff2,.woff,.ttf,font/woff2,font/woff,font/ttf';
        const fontState = document.createElement('p'); fontState.className = 'm2-ux-muted'; fontState.textContent = site.fontData ? `فونت ${site.fontName} ذخیره شده است.` : 'فونت سفارشی اختیاری است.';
        identity.append(field('نام نمایشی مرکز', name), field('توضیحات مرکز', description), field('لوگوی مرکز', logo), logoState, field('نام فونت سفارشی', fontName), field('فایل فونت (WOFF2 / WOFF / TTF، حداکثر ۱ مگابایت)', font), fontState);
        const css = textarea(site.customCss, 10); css.spellcheck = false;
        const cssFile = input('', 'file'); cssFile.accept = '.css,text/css';
        const js = textarea(site.customJs, 10); js.spellcheck = false;
        const jsFile = input('', 'file'); jsFile.accept = '.js,text/javascript,application/javascript';
        const warning = document.createElement('p'); warning.className = 'm2-ux-warning'; warning.textContent = 'کد JavaScript سفارشی با دسترسی صفحه در سایت عمومی اجرا می‌شود. فقط کد مطمئن و بررسی‌شده وارد کنید.';
        code.append(field('بارگذاری فایل CSS', cssFile), field('کد CSS سفارشی', css), field('بارگذاری فایل JavaScript', jsFile), field('کد JavaScript سفارشی', js), warning);
        cssFile.addEventListener('change', async () => { const f = cssFile.files?.[0]; if (f) { if (f.size > 40000) return showNotice('فایل CSS بیش از ۴۰ کیلوبایت است.', true); css.value = await f.text(); } });
        jsFile.addEventListener('change', async () => { const f = jsFile.files?.[0]; if (f) { if (f.size > 30000) return showNotice('فایل JavaScript بیش از ۳۰ کیلوبایت است.', true); js.value = await f.text(); } });
        let logoId = site.logoMediaId;
        logo.addEventListener('change', async () => {
          const f = logo.files?.[0]; if (!f) return;
          if (f.size > 5 * 1024 * 1024) return showNotice('تصویر لوگو باید کمتر از ۵ مگابایت باشد.', true);
          const form = new FormData(); form.append('file', f);
          try { const saved = await api('/media', 'POST', form); logoId = saved.id; logoState.textContent = 'لوگو بارگذاری شد؛ پس از ذخیره تنظیمات اعمال می‌شود.'; }
          catch (e) { showNotice(e.message, true); }
        });
        let fontData = site.fontData, fontMime = site.fontMime;
        font.addEventListener('change', async () => {
          const f = font.files?.[0]; if (!f) return;
          if (f.size > 1024 * 1024) return showNotice('حجم فونت باید حداکثر ۱ مگابایت باشد.', true);
          const ext = f.name.split('.').pop().toLowerCase();
          const types = { woff2: 'font/woff2', woff: 'font/woff', ttf: 'font/ttf' };
          if (!types[ext]) return showNotice('فرمت فونت پشتیبانی نمی‌شود.', true);
          fontData = await new Promise((resolve, reject) => { const reader = new FileReader(); reader.onload = () => resolve(reader.result); reader.onerror = reject; reader.readAsDataURL(f); });
          fontMime = types[ext]; fontState.textContent = `فایل ${f.name} آماده ذخیره است.`;
        });
        modal.panel.append(tabsBar, identity, code);
        const actions = document.createElement('footer'); actions.className = 'm2-ux-modal-actions';
        const save = button('ذخیره تنظیمات سایت', 'primary'), cancel = button('انصراف'); actions.append(cancel, save); modal.panel.append(actions);
        cancel.addEventListener('click', modal.dismiss);
        save.addEventListener('click', async () => {
          save.disabled = true; save.textContent = 'در حال ذخیره…';
          try {
            const next = { ...options, site: { name: name.value.trim(), description: description.value, logoMediaId: logoId, fontName: fontName.value.trim() || 'Tahoma', fontData, fontMime, customCss: css.value, customJs: js.value } };
            await api('/options', 'PUT', { version: record.version, options: next });
            modal.dismiss(); showNotice('تنظیمات سایت ذخیره شد؛ صفحه برای بارگذاری فونت و هویت جدید بازخوانی می‌شود.');
            setTimeout(() => location.reload(), 700);
          } catch (e) { showNotice(e.message, true); save.disabled = false; save.textContent = 'ذخیره تنظیمات سایت'; }
        });
      } catch (e) { showNotice(e.message, true); }
    }

    async function getDocument() {
      const id = new URLSearchParams(location.search).get('document') || root.dataset.document;
      if (!id || !/^\d+$/.test(id)) throw new Error('شناسه برگه در نشانی صفحه پیدا نشد.');
      return api('/documents/' + id);
    }
    const countNodes = (nodes) => nodes.reduce((n, x) => n + 1 + countNodes(x.children || []), 0);
    function findLocation(nodes, id, parent = null) {
      for (let i = 0; i < nodes.length; i++) {
        if (nodes[i].id === id) return { list: nodes, index: i, node: nodes[i], parent };
        const found = findLocation(nodes[i].children || [], id, nodes[i]); if (found) return found;
      }
      return null;
    }
    function reId(node) { const copy = structuredClone(node); const walk = n => { n.id = uid(); (n.children || []).forEach(walk); }; walk(copy); return copy; }
    async function updateDocument(mutator, success) {
      const status = $('.m2-status', root);
      if (status && text(status).includes('ذخیره‌نشده') && !confirm('تغییرات ذخیره‌نشده در بوم وجود دارد. برای انجام این عملیات، تغییرات ذخیره‌نشده کنار گذاشته شوند؟')) return;
      try {
        const current = await getDocument(); const doc = structuredClone(current.draft);
        mutator(doc);
        const updated = await api('/documents/' + current.id, 'PUT', { version: current.version, title: current.title, document: doc });
        showNotice(success || 'تغییر در ساختار برگه ذخیره شد.');
        location.reload(); return updated;
      } catch (e) { showNotice(e.message, true); }
    }

    let navigatorModal = null;
    async function openNavigator() {
      try {
        const record = await getDocument();
        navigatorModal?.overlay.remove();
        navigatorModal = makeModal('Navigator — ساختار و لایه‌های برگه');
        const help = document.createElement('p'); help.className = 'm2-ux-muted'; help.textContent = 'برای انتخاب هر لایه روی نام آن کلیک کنید؛ برای تغییر ترتیب، آن را بکشید و روی هم‌سطح خود رها کنید.';
        const list = document.createElement('div'); list.className = 'm2-ux-navigator';
        const render = (nodes, parentList, depth = 0) => nodes.forEach((node, index) => {
          const item = document.createElement('div'); item.className = 'm2-ux-nav-item'; item.style.setProperty('--depth', depth); item.draggable = true; item.dataset.id = node.id; item.dataset.parent = parentList;
          const label = document.createElement('button'); label.className = 'm2-ux-nav-label'; label.textContent = `${nodeLabel(node.type)} · ${String(node.id).slice(0, 6)}`;
          label.addEventListener('click', () => { const target = $$('[data-node]', $('.m2-preview', root) || root).find(el => el.dataset.node === node.id); if (target) { target.click(); target.scrollIntoView({ behavior: 'smooth', block: 'center' }); activatePanel('settings'); navigatorModal.overlay.remove(); } else showNotice('این لایه در پیش‌نمایش فعلی قابل انتخاب نیست.', true); });
          const up = button('↑', 'mini'), down = button('↓', 'mini'), clone = button('⧉', 'mini'), del = button('×', 'mini danger');
          up.title = 'انتقال به بالا'; down.title = 'انتقال به پایین'; clone.title = 'تکثیر'; del.title = 'حذف';
          up.disabled = index === 0; down.disabled = index === nodes.length - 1;
          up.addEventListener('click', () => updateDocument(doc => { const loc = findLocation(doc.nodes, node.id); if (loc && loc.index > 0) [loc.list[loc.index - 1], loc.list[loc.index]] = [loc.list[loc.index], loc.list[loc.index - 1]]; }, 'ترتیب لایه تغییر کرد.'));
          down.addEventListener('click', () => updateDocument(doc => { const loc = findLocation(doc.nodes, node.id); if (loc && loc.index < loc.list.length - 1) [loc.list[loc.index + 1], loc.list[loc.index]] = [loc.list[loc.index], loc.list[loc.index + 1]]; }, 'ترتیب لایه تغییر کرد.'));
          clone.addEventListener('click', () => updateDocument(doc => { const loc = findLocation(doc.nodes, node.id); if (!loc) throw new Error('لایه پیدا نشد.'); if (countNodes(doc.nodes) + countNodes([node]) > 500) throw new Error('محدودیت تعداد عناصر برگه پر شده است.'); loc.list.splice(loc.index + 1, 0, reId(loc.node)); }, 'عنصر تکثیر شد.'));
          del.addEventListener('click', () => { if (!confirm('این عنصر و زیرمجموعه‌های آن حذف شوند؟')) return; updateDocument(doc => { const loc = findLocation(doc.nodes, node.id); if (!loc) throw new Error('لایه پیدا نشد.'); if (loc.parent === null && loc.list.length <= 1) throw new Error('آخرین بخش اصلی برگه را نمی‌توان حذف کرد.'); loc.list.splice(loc.index, 1); }, 'عنصر حذف شد.'); });
          const actions = document.createElement('div'); actions.className = 'm2-ux-nav-actions'; actions.append(up, down, clone, del); item.append(label, actions);
          item.addEventListener('dragstart', e => { e.dataTransfer.setData('text/m2-node-id', node.id); e.dataTransfer.effectAllowed = 'move'; });
          item.addEventListener('dragover', e => { e.preventDefault(); item.classList.add('drop-target'); });
          item.addEventListener('dragleave', () => item.classList.remove('drop-target'));
          item.addEventListener('drop', e => {
            e.preventDefault(); item.classList.remove('drop-target'); const fromId = e.dataTransfer.getData('text/m2-node-id'); if (!fromId || fromId === node.id) return;
            updateDocument(doc => { const from = findLocation(doc.nodes, fromId), to = findLocation(doc.nodes, node.id); if (!from || !to || from.list !== to.list) throw new Error('در این مرحله جابه‌جایی فقط بین لایه‌های هم‌سطح انجام می‌شود.'); const moved = from.list.splice(from.index, 1)[0]; const target = findLocation(doc.nodes, node.id); target.list.splice(target.index + (from.index < to.index ? 1 : 0), 0, moved); }, 'ترتیب لایه‌ها به‌روزرسانی شد.');
          });
          parentList.append(item);
          if (node.children?.length) { const children = document.createElement('div'); children.className = 'm2-ux-nav-children'; render(node.children, children, depth + 1); parentList.append(children); }
        });
        render(record.draft.nodes, list);
        modalContent(navigatorModal.panel, help, list);
      } catch (e) { showNotice(e.message, true); }
    }
    function modalContent(panel, ...children) { const actions = $('.m2-ux-modal-actions', panel); children.forEach(child => panel.insertBefore(child, actions || null)); }
    function nodeLabel(type) {
      const labels = { section: 'بخش', row: 'ردیف', column: 'ستون', heading: 'عنوان', text: 'متن', hero: 'قهرمان صفحه', services: 'خدمات', counselors: 'مشاوران', assessments: 'آزمون‌ها', booking: 'رزرو نوبت', image: 'تصویر', logo: 'لوگو', menu: 'منو', button: 'دکمه', faq: 'سوالات متداول', contact_cta: 'دعوت به تماس' };
      return labels[type] || type;
    }

    // Right-click opens the same Navigator and element actions as a visual builder.
    let contextMenu;
    function hideContext() { contextMenu?.remove(); contextMenu = null; }
    function showContext(event, target) {
      hideContext(); contextMenu = document.createElement('div'); contextMenu.className = 'm2-ux-context';
      const actions = [
        ['ویرایش تنظیمات عنصر', () => { target?.click(); activatePanel('settings'); }],
        ['نمایش لایه‌ها', openNavigator],
        ['تکثیر عنصر', () => target && updateDocument(doc => { const loc = findLocation(doc.nodes, target.dataset.node); if (!loc) throw new Error('عنصر پیدا نشد.'); loc.list.splice(loc.index + 1, 0, reId(loc.node)); }, 'عنصر تکثیر شد.')],
        ['حذف عنصر', () => target && updateDocument(doc => { const loc = findLocation(doc.nodes, target.dataset.node); if (!loc) throw new Error('عنصر پیدا نشد.'); if (loc.parent === null && loc.list.length <= 1) throw new Error('آخرین بخش اصلی برگه قابل حذف نیست.'); loc.list.splice(loc.index, 1); }, 'عنصر حذف شد.')],
        ['افزودن بخش', () => { const item = $$('button', sidebar).find(b => text(b) === 'بخش'); item?.click(); activatePanel('elements'); }],
      ];
      actions.forEach(([label, action]) => { const b = button(label); b.addEventListener('click', () => { hideContext(); action(); }); contextMenu.append(b); });
      document.body.append(contextMenu);
      contextMenu.style.left = Math.min(event.clientX, innerWidth - 230) + 'px'; contextMenu.style.top = Math.min(event.clientY, innerHeight - 230) + 'px';
    }
    canvas.addEventListener('contextmenu', event => {
      const target = event.target.closest('[data-node]'); event.preventDefault();
      if (target) { target.click(); target.scrollIntoView({ block: 'nearest' }); }
      showContext(event, target);
    });
    document.addEventListener('click', event => { if (contextMenu && !contextMenu.contains(event.target)) hideContext(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') hideContext(); });
    // Double-click a node to go straight to its inspector.
    canvas.addEventListener('dblclick', event => { if (event.target.closest('[data-node]')) activatePanel('settings'); });
    api('/options').then(record => {
      const site = record.options?.site || {}; if (!site.name && !site.logoMediaId) return;
      const applyBrandPreview = () => {
        const preview = $('.m2-preview', root); if (!preview || preview.querySelector('.m2-ux-brand-preview')) return;
        if (site.logoMediaId && preview.querySelector('[data-widget="logo"]')) return;
        const brand = document.createElement('div'); brand.className = 'm2-ux-brand-preview';
        if (site.logoMediaId) { const img = document.createElement('img'); img.src = root.dataset.api.replace(/\/$/, '') + '/media/' + site.logoMediaId; img.alt = site.name || 'لوگوی مرکز'; brand.append(img); }
        if (site.name) { const name = document.createElement('strong'); name.textContent = site.name; brand.append(name); }
        preview.prepend(brand);
      };
      applyBrandPreview(); const observer = new MutationObserver(applyBrandPreview); observer.observe(canvas, { childList: true, subtree: true });
    }).catch(() => {});
    activatePanel('elements');
  }

  function initMenuManager(root) {
    const api = apiFactory(root.dataset.api);
    const design = $('.m2-design-options', root);
    if (!design || design.dataset.m2MenuEnhanced === '1') return;
    design.dataset.m2MenuEnhanced = '1';
    const loadCatalog = async () => api('/menu-catalog');
    const labels = () => $$('label', design);
    const menuSelect = labels().find(l => text($('span', l) || l).includes('منوی منتخب'))?.querySelector('select') || $$('select', design).find(s => Array.from(s.options).some(o => o.textContent.includes('انتخاب کنید')));
    const menuHeading = $$('h3', design).find(h => text(h).includes('منوساز مستقل'));
    if (!menuHeading || !menuSelect) return;
    const enhancerHost = document.createElement('div'); enhancerHost.className = 'm2-ux-menu-enhancer';
    const listPanel = document.createElement('section'); listPanel.className = 'm2-ux-menu-list';
    const listTitle = document.createElement('h4'); listTitle.textContent = 'فهرست منوها'; listPanel.append(listTitle);
    const table = document.createElement('div'); table.className = 'm2-ux-menu-cards'; listPanel.append(table);
    enhancerHost.append(listPanel); design.after(enhancerHost);
    const refreshMenuCards = () => {
      table.replaceChildren();
      const options = Array.from(menuSelect.options).filter(o => o.value);
      const primary = labels().find(l => text(l).includes('منوی اصلی سایت'))?.querySelector('select')?.value || '';
      if (!options.length) { const p = document.createElement('p'); p.textContent = 'هنوز منویی ساخته نشده است.'; table.append(p); return; }
      options.forEach(o => {
        const card = document.createElement('div'); card.className = 'm2-ux-menu-card';
        const name = document.createElement('strong'); name.textContent = o.textContent;
        const badge = document.createElement('small'); badge.textContent = o.value === primary ? 'منوی اصلی' : 'منوی مستقل';
        const edit = button('ویرایش', 'mini'); edit.addEventListener('click', () => { setControlled(menuSelect, o.value); });
        card.append(name, badge, edit); table.append(card);
      });
    };
    menuSelect.addEventListener('change', refreshMenuCards);
    const catalogPanel = document.createElement('section'); catalogPanel.className = 'm2-ux-menu-catalog';
    const catalogTitle = document.createElement('h4'); catalogTitle.textContent = 'افزودن به منو';
    const catalogSelect = document.createElement('select'); catalogSelect.setAttribute('aria-label', 'انتخاب برگه، مشاور یا خدمت برای افزودن به منو');
    const parentSelect = document.createElement('select'); parentSelect.setAttribute('aria-label', 'والد زیرمنو');
    const addButton = button('افزودن به منو', 'primary');
    const status = document.createElement('p'); status.className = 'm2-ux-muted'; status.textContent = 'برگه‌ها، مشاوران و خدمات منتشرشده از همین مرکز دریافت می‌شوند.';
    catalogPanel.append(catalogTitle, field('مقصد', catalogSelect), field('قرارگیری زیرمنوی', parentSelect), addButton, status);
    enhancerHost.append(catalogPanel);
    let catalogData = null;
    loadCatalog().then(data => {
      catalogData = data; catalogSelect.replaceChildren();
      const empty = document.createElement('option'); empty.value = ''; empty.textContent = 'انتخاب مقصد…'; catalogSelect.append(empty);
      const addGroup = (label, rows) => { if (!rows?.length) return; const group = document.createElement('optgroup'); group.label = label; rows.forEach(row => { const o = document.createElement('option'); o.value = JSON.stringify({ label: row.label, url: row.url }); o.textContent = row.label; group.append(o); }); catalogSelect.append(group); };
      addGroup('برگه‌های منتشرشده', data.pages);
      addGroup('مشاوران', data.counselors);
      addGroup('دسته‌های مشاوره', data.categories);
      const topics = (data.categories || []).flatMap(c => (c.topics || []).map(t => ({ ...t, label: c.label + ' / ' + t.label })));
      addGroup('موضوع‌های مشاوره', topics);
      status.textContent = 'فهرست مقصدهای قابل استفاده بارگذاری شد.';
    }).catch(e => { status.textContent = e.message; status.dataset.error = 'yes'; });
    const refreshParents = () => {
      parentSelect.replaceChildren(); const none = document.createElement('option'); none.value = ''; none.textContent = 'سطح اول (بدون والد)'; parentSelect.append(none);
      const fieldsets = $$('fieldset', design);
      const ids = new Set();
      fieldsets.forEach(fs => $$('select', fs).forEach(sel => Array.from(sel.options).forEach(o => { if (o.value) ids.add(o.value); })));
      fieldsets.forEach(fs => {
        const own = new Set(Array.from($$('select', fs)[0]?.options || []).map(o => o.value));
        const id = Array.from(ids).find(x => !own.has(x));
        const label = text($('legend', fs)).replace(/^.*?:\s*/, '').split(' · ')[0];
        if (id) { const o = document.createElement('option'); o.value = id; o.textContent = label || id; parentSelect.append(o); }
      });
    };
    addButton.addEventListener('click', async () => {
      if (!menuSelect.value) { status.textContent = 'ابتدا یک منو را از فهرست منوها انتخاب کنید.'; status.dataset.error = 'yes'; return; }
      if (!catalogSelect.value) { status.textContent = 'یک مقصد انتخاب کنید.'; status.dataset.error = 'yes'; return; }
      const value = JSON.parse(catalogSelect.value);
      const before = $$('fieldset', design).length;
      const addItem = $$('button', design).find(b => text(b) === 'افزودن آیتم');
      if (!addItem) return;
      addItem.click();
      await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      const fieldsets = $$('fieldset', design), target = fieldsets[fieldsets.length - 1];
      if (!target || fieldsets.length <= before) { status.textContent = 'ابتدا یک منو را انتخاب کنید.'; status.dataset.error = 'yes'; return; }
      const inputs = $$('input', target); if (inputs[0]) setControlled(inputs[0], value.label); if (inputs[1]) setControlled(inputs[1], value.url);
      const parent = $('select', target); if (parent && parentSelect.value) setControlled(parent, parentSelect.value);
      catalogSelect.value = ''; status.textContent = 'آیتم به پیش‌نویس منو اضافه شد؛ برای ثبت نهایی «ذخیره تنظیمات و منوها» را بزنید.'; status.dataset.error = 'no'; refreshParents();
    });
    const save = $$('button', design).find(b => text(b).includes('ذخیره تنظیمات و منوها'));
    save?.addEventListener('click', () => setTimeout(refreshMenuCards, 250));
    const addMenu = $$('button', design).find(b => text(b) === 'افزودن منو');
    addMenu?.addEventListener('click', () => setTimeout(() => { refreshMenuCards(); refreshParents(); }, 100));
    const addItem = $$('button', design).find(b => text(b) === 'افزودن آیتم');
    addItem?.addEventListener('click', () => setTimeout(refreshParents, 100));
    const deleteMenu = $$('button', design).find(b => text(b).includes('حذف منو'));
    deleteMenu?.addEventListener('click', () => setTimeout(refreshMenuCards, 100));
    refreshMenuCards(); refreshParents();
  }

  const bodyObserver = new MutationObserver(() => {
    const editorRoot = $('#mind2-editor'); if (editorRoot && $('.m2-workspace', editorRoot) && !$('.m2-workspace', editorRoot).dataset.m2Enhanced) initEditor(editorRoot);
    const managementRoot = $('#mind2-management'); if (managementRoot?.dataset.section === 'menus') initMenuManager(managementRoot);
  });
  if (document.body) bodyObserver.observe(document.body, { childList: true, subtree: true });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => bodyObserver.takeRecords());
  setTimeout(() => { const r = $('#mind2-editor'); if (r) initEditor(r); const m = $('#mind2-management'); if (m?.dataset.section === 'menus') initMenuManager(m); }, 50);
})();
