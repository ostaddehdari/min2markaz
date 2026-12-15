(() => {
  'use strict';
  const tabs = [...document.querySelectorAll('[data-profile-tab]')];
  if (!tabs.length) return;
  const panes = [...document.querySelectorAll('[data-profile-pane]')];
  const key = 'ensha.profile.tab.' + location.pathname;
  function select(name, updateHash = true) {
    if (!tabs.some(tab => tab.dataset.profileTab === name)) name = 'profile';
    tabs.forEach(tab => { const active = tab.dataset.profileTab === name;
      tab.setAttribute('aria-selected', String(active)); tab.tabIndex = active ? 0 : -1;
    });
    panes.forEach(pane => { pane.hidden = pane.dataset.profilePane !== name; });
    sessionStorage.setItem(key, name);
    if (updateHash) history.replaceState(null, '', '#' + name);
  }
  tabs.forEach(tab => tab.addEventListener('click', () => select(tab.dataset.profileTab)));
  select(location.hash.slice(1) || (document.querySelector('[data-profile-initial]').dataset.profileInitial === 'introduction' ? 'introduction' : sessionStorage.getItem(key)) || 'profile', false);
  window.addEventListener('hashchange', () => select(location.hash.slice(1), false));

  document.querySelectorAll('[data-rich-editor]').forEach(field => {
    const editor = field.querySelector('[contenteditable]');
    const input = field.querySelector('textarea[name]');
    field.querySelectorAll('[data-rich-command]').forEach(button => {
      button.addEventListener('mousedown', event => event.preventDefault());
      button.addEventListener('click', () => {
        editor.focus(); document.execCommand(button.dataset.richCommand, false, button.dataset.richValue || null);
      });
    });
    const link = field.querySelector('[data-rich-link]');
    link.addEventListener('mousedown', event => event.preventDefault());
    link.addEventListener('click', () => {
      const url = window.prompt('نشانی پیوند HTTPS را وارد کنید:');
      if (!url) return;
      if (!/^https:\/\/\S+$/i.test(url)) { window.alert('نشانی باید با https:// شروع شود.'); return; }
      editor.focus(); document.execCommand('createLink', false, url);
    });
    editor.closest('form').addEventListener('submit', () => { input.value = editor.innerHTML; });
  });
})();
