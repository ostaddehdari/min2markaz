(() => {
  'use strict';
  const root = document.querySelector('#centre-topic-manager');
  if (!root) return;
  const categories = JSON.parse(document.querySelector('#ct-categories-json')?.textContent || '[]');
  const topics = JSON.parse(document.querySelector('#ct-topics-json')?.textContent || '[]');
  const byId = (items, id) => items.find(item => Number(item.id) === Number(id));
  const categoryEndpoint = root.dataset.categoryUrl;
  const topicEndpoint = root.dataset.topicUrl;
  const paneButtons = [...root.querySelectorAll('[data-topic-tab]')];
  const panes = [...root.querySelectorAll('[data-topic-pane]')];
  function tab(name, updateHash = true) {
    if (!['topics', 'assignments', 'assessment-assignments'].includes(name)) name = 'topics';
    paneButtons.forEach(button => {
      const selected = button.dataset.topicTab === name;
      button.classList.toggle('active', selected);
      button.setAttribute('aria-selected', String(selected));
    });
    panes.forEach(pane => { pane.hidden = pane.dataset.topicPane !== name; });
    if (updateHash && window.history.replaceState) window.history.replaceState(null, '', `#${name}`);
  }
  paneButtons.forEach(button => button.addEventListener('click', () => tab(button.dataset.topicTab)));
  tab(window.location.hash.slice(1) || 'topics', false);
  window.addEventListener('hashchange', () => tab(window.location.hash.slice(1), false));

  function open(dialog) { if (dialog?.showModal) dialog.showModal(); }
  root.querySelectorAll('[data-close-dialog]').forEach(button => button.addEventListener('click', () => button.closest('dialog')?.close()));
  root.querySelectorAll('dialog').forEach(dialog => dialog.addEventListener('click', event => {
    if (event.target === dialog) dialog.close();
  }));
  root.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
  }));
  const categoryDialog = root.querySelector('#ct-category-dialog');
  const categoryForm = root.querySelector('#ct-category-form');
  function categoryModal(record, parentId = '') {
    if (!categoryForm) return;
    categoryForm.reset();
    const editing = Boolean(record);
    categoryForm.action = editing ? `${categoryEndpoint}/${record.id}` : categoryEndpoint;
    categoryForm.querySelector('[name=_method]').disabled = !editing;
    categoryForm.querySelector('[name=_method]').value = editing ? 'PUT' : 'POST';
    categoryForm.elements.name.value = record?.name || '';
    categoryForm.elements.parent_id.value = editing ? (record.parent_id ?? '') : (parentId || '');
    [...categoryForm.elements.parent_id.options].forEach(option => {
      // Disable the edited category and all its descendants as possible parents.
      let parent = option.value ? byId(categories, option.value) : null;
      let invalid = false, hops = 0;
      while (parent && hops++ < categories.length + 1) {
        if (record && Number(parent.id) === Number(record.id)) { invalid = true; break; }
        parent = parent.parent_id ? byId(categories, parent.parent_id) : null;
      }
      option.disabled = invalid;
    });
    root.querySelector('#ct-category-title').textContent = editing ? 'ویرایش دسته' : 'دسته جدید';
    open(categoryDialog);
  }
  root.querySelectorAll('[data-new-category]').forEach(button => button.addEventListener('click', () => categoryModal(null, button.dataset.parent)));
  root.querySelectorAll('[data-edit-category]').forEach(button => button.addEventListener('click', () => categoryModal(byId(categories, button.dataset.editCategory))));
  const topicDialog = root.querySelector('#ct-topic-dialog');
  const topicForm = root.querySelector('#ct-topic-form');
  function topicModal(record, parentId = '') {
    if (!topicForm) return;
    topicForm.reset();
    const editing = Boolean(record);
    topicForm.action = editing ? `${topicEndpoint}/${record.id}` : topicEndpoint;
    topicForm.querySelector('[name=_method]').disabled = !editing;
    topicForm.querySelector('[name=_method]').value = editing ? 'PUT' : 'POST';
    for (const key of ['category_id', 'name', 'minimum_minutes', 'session_minutes', 'break_minutes', 'capacity', 'price', 'color']) {
      if (record && topicForm.elements[key]) topicForm.elements[key].value = record[key] ?? '';
    }
    if (!record) {
      topicForm.elements.category_id.value = parentId || categories.find(c => c.is_general)?.id || categories[0]?.id || '';
    }
    const modes = record ? (typeof record.allowed_modes === 'string' ? JSON.parse(record.allowed_modes || '[]') : (record.allowed_modes || [])) : ['in_person'];
    topicForm.querySelectorAll('[name="allowed_modes[]"]').forEach(input => { input.checked = modes.includes(input.value); });
    topicForm.querySelector('[name="requires_room"][type="checkbox"]').checked = record ? Boolean(Number(record.requires_room)) : true;
    topicForm.querySelector('[name="is_active"][type="checkbox"]').checked = record ? Boolean(Number(record.is_active)) : true;
    root.querySelector('#ct-topic-title').textContent = editing ? 'ویرایش موضوع و تعرفه' : 'موضوع جدید';
    open(topicDialog);
  }
  root.querySelectorAll('[data-new-topic]').forEach(button => button.addEventListener('click', () => topicModal(null, button.dataset.parent)));
  root.querySelectorAll('[data-edit-topic]').forEach(button => button.addEventListener('click', () => topicModal(byId(topics, button.dataset.editTopic))));
  topicForm?.addEventListener('submit', event => {
    if (!topicForm.querySelector('[name="allowed_modes[]"]:checked')) {
      event.preventDefault(); window.alert('حداقل یک شیوه ارائه انتخاب کنید.');
    }
  });

  const search = root.querySelector('#ct-search');
  const showInactive = root.querySelector('#ct-show-inactive');
  const filter = () => {
    const query = (search?.value || '').trim().toLocaleLowerCase('fa');
    root.querySelectorAll('[data-topic-id]').forEach(row => {
      row.hidden = (row.dataset.inactive === '1' && !showInactive.checked) || Boolean(query && !row.dataset.search.includes(query));
    });
    // Keep categories visible when searching by category name or when a matching topic belongs to them.
    const matchingCategoryIds = new Set();
    const includeAncestors = id => {
      let record = byId(categories, id), hops = 0;
      while (record && hops++ <= categories.length) {
        matchingCategoryIds.add(Number(record.id));
        record = record.parent_id ? byId(categories, record.parent_id) : null;
      }
    };
    root.querySelectorAll('[data-category-id]').forEach(row => {
      if (query && row.dataset.search.includes(query)) includeAncestors(row.dataset.categoryId);
    });
    root.querySelectorAll('[data-topic-id]').forEach(row => {
      if (!row.hidden) includeAncestors(row.dataset.topicCategory);
    });
    root.querySelectorAll('[data-category-id]').forEach(row => {
      row.hidden = Boolean(query && !matchingCategoryIds.has(Number(row.dataset.categoryId)));
    });
  };
  search?.addEventListener('input', filter);
  showInactive?.addEventListener('change', filter);
  filter();

  let movingId = null;
  root.querySelectorAll('[data-topic-id][draggable]').forEach(row => {
    row.addEventListener('dragstart', event => { movingId = row.dataset.topicId; event.dataTransfer.effectAllowed = 'move'; event.dataTransfer.setData('text/plain', movingId); row.classList.add('dragging'); });
    row.addEventListener('dragend', () => { movingId = null; row.classList.remove('dragging'); root.querySelectorAll('.drag-over').forEach(el => el.classList.remove('drag-over')); });
  });
  root.querySelectorAll('[data-category-id]').forEach(row => {
    row.addEventListener('dragover', event => { if (!movingId) return; event.preventDefault(); event.dataTransfer.dropEffect = 'move'; row.classList.add('drag-over'); });
    row.addEventListener('dragleave', event => { if (!row.contains(event.relatedTarget)) row.classList.remove('drag-over'); });
    row.addEventListener('drop', async event => {
      if (!movingId) return;
      event.preventDefault(); row.classList.remove('drag-over');
      const topicId = Number(movingId), categoryId = Number(row.dataset.categoryId);
      const t = byId(topics, topicId);
      if (!t || Number(t.category_id) === categoryId) return;
      try {
        const response = await fetch(`${topicEndpoint}/${topicId}/move`, {
          method: 'POST', credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf },
          body: JSON.stringify({ category_id: categoryId }),
        });
        const data = await response.json();
        if (!response.ok || !data.ok) throw new Error(data.message || Object.values(data.errors || {}).flat().join('؛ ') || 'انتقال ناموفق بود.');
        window.location.reload();
      } catch (error) { window.alert(error.message || 'انتقال موضوع انجام نشد.'); }
    });
  });

  const mappingForm = root.querySelector('#ct-mapping-form');
  const counselorBoxes = [...(mappingForm?.querySelectorAll('[name="counselor_ids[]"]') || [])];
  function showMappingForm(button = null) {
    if (!mappingForm) return;
    mappingForm.reset();
    mappingForm.querySelectorAll('[data-counselor-name]').forEach(label => { label.hidden = false; });
    const editing = Boolean(button);
    mappingForm.action = editing ? `${mappingForm.dataset.updateBase}/${button.dataset.counselorId}/${button.dataset.topicId}` : mappingForm.dataset.createAction;
    mappingForm.elements._method.disabled = !editing;
    mappingForm.elements.counselor_id.disabled = !editing;
    counselorBoxes.forEach(box => { box.checked = editing && box.value === button.dataset.counselorId; });
    mappingForm.elements.counselor_id.value = editing ? button.dataset.counselorId : '';
    mappingForm.elements.topic_id.value = editing ? button.dataset.topicId : (mappingForm.elements.topic_id.options[0]?.value || '');
    mappingForm.elements.price_override.value = editing ? (button.dataset.price || '') : '';
    mappingForm.elements.duration_override.value = editing ? (button.dataset.duration || '') : '';
    mappingForm.elements.valid_from.value = editing ? (button.dataset.from || '') : '';
    mappingForm.elements.valid_until.value = editing ? (button.dataset.until || '') : '';
    mappingForm.querySelector('[name=is_active][type=checkbox]').checked = editing ? button.dataset.active === '1' : true;
    mappingForm.querySelector('[data-mapping-form-title]').textContent = editing ? 'ویرایش تخصص مشاور' : 'تخصیص موضوع به چند مشاور';
    mappingForm.querySelector('[data-mapping-help]').hidden = editing;
    mappingForm.querySelector('[data-select-all-counselors]').hidden = editing;
    mappingForm.querySelector('[data-mapping-submit]').textContent = editing ? 'ذخیره ویرایش' : 'ثبت تخصیص‌ها';
    mappingForm.hidden = false;
    mappingForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  root.querySelector('[data-new-mapping]')?.addEventListener('click', () => showMappingForm());
  root.querySelector('[data-cancel-mapping]')?.addEventListener('click', () => { mappingForm.hidden = true; });
  root.querySelectorAll('[data-edit-mapping]').forEach(button => button.addEventListener('click', () => showMappingForm(button)));
  counselorBoxes.forEach(box => box.addEventListener('change', () => {
    if (mappingForm.elements.counselor_id.disabled || !box.checked) return;
    counselorBoxes.forEach(other => { if (other !== box) other.checked = false; });
    mappingForm.elements.counselor_id.value = box.value;
  }));
  const counselorSearch = mappingForm?.querySelector('[data-counselor-search]');
  counselorSearch?.addEventListener('input', () => {
    const query = counselorSearch.value.trim().toLocaleLowerCase('fa');
    counselorBoxes.forEach(box => { box.closest('label').hidden = Boolean(query && !box.closest('label').dataset.counselorName.includes(query)); });
  });
  mappingForm?.querySelector('[data-select-all-counselors]')?.addEventListener('click', () => {
    counselorBoxes.forEach(box => { if (!box.closest('label').hidden) box.checked = true; });
  });
  mappingForm?.addEventListener('submit', event => {
    if (counselorBoxes.some(box => box.checked)) return;
    event.preventDefault(); window.alert('حداقل یک مشاور انتخاب کنید.');
  });

  const bundleForm = root.querySelector('#ct-bundle-form');
  function syncAssignmentKind() {
    const isTest = bundleForm.querySelector('[data-assignment-kind]').value === 'test';
    bundleForm.querySelector('[data-bundle-choice]').hidden = isTest;
    bundleForm.querySelector('[data-test-choice]').hidden = !isTest;
    bundleForm.querySelector('[data-bundle-delivery]').hidden = isTest;
    bundleForm.elements.assessment_bundle_id.disabled = isTest;
    bundleForm.elements.assessment_bundle_id.required = !isTest;
    bundleForm.elements.assessment_id.disabled = !isTest;
    bundleForm.elements.assessment_id.required = isTest;
    if (isTest) bundleForm.elements.delivery_mode.value = 'all';
  }
  function showBundleForm(button = null) {
    if (!bundleForm) return;
    bundleForm.reset();
    bundleForm.elements.old_topic_id.value = button?.dataset.topicId || '';
    bundleForm.elements.topic_id.value = button?.dataset.topicId || bundleForm.elements.topic_id.options[0]?.value || '';
    const hasTests = bundleForm.elements.assessment_id.options.length > 1;
    bundleForm.querySelector('[data-assignment-kind]').value = button ? (button.dataset.assessmentId ? 'test' : 'bundle') : (hasTests ? 'test' : 'bundle');
    bundleForm.elements.assessment_bundle_id.value = button?.dataset.bundleId || '';
    bundleForm.elements.assessment_id.value = button?.dataset.assessmentId || '';
    bundleForm.elements.delivery_mode.value = button?.dataset.deliveryMode || 'all';
    bundleForm.elements.auto_assign.checked = button ? button.dataset.auto === '1' : true;
    bundleForm.elements.include_second_client.checked = button ? button.dataset.second === '1' : true;
    bundleForm.querySelector('[data-bundle-form-title]').textContent = button ? 'ویرایش تخصیص آزمون' : 'تخصیص آزمون جدید';
    syncAssignmentKind();
    bundleForm.hidden = false;
    bundleForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  root.querySelector('[data-new-bundle]')?.addEventListener('click', () => showBundleForm());
  bundleForm?.querySelector('[data-assignment-kind]')?.addEventListener('change', syncAssignmentKind);
  root.querySelector('[data-cancel-bundle]')?.addEventListener('click', () => { bundleForm.hidden = true; });
  root.querySelectorAll('[data-edit-bundle]').forEach(button => button.addEventListener('click', () => showBundleForm(button)));

  const collator = new Intl.Collator('fa', { numeric: true, sensitivity: 'base' });
  const compare = (a, b) => {
    const first = a.dataset.sortValue ?? a.textContent.trim();
    const second = b.dataset.sortValue ?? b.textContent.trim();
    return /^-?\d+$/.test(first) && /^-?\d+$/.test(second) ? Number(first) - Number(second) : collator.compare(first, second);
  };
  root.querySelectorAll('[data-sortable-table]').forEach(table => {
    const body = table.tBodies[0], rows = [...body.querySelectorAll('[data-table-row]')];
    const searchInput = root.querySelector(`[data-table-search="${table.dataset.sortableTable}"]`);
    searchInput?.addEventListener('input', () => {
      const query = searchInput.value.trim().toLocaleLowerCase('fa');
      rows.forEach(row => { row.hidden = Boolean(query && !row.textContent.toLocaleLowerCase('fa').includes(query)); });
    });
    table.querySelectorAll('[data-sort-col]').forEach(button => button.addEventListener('click', () => {
      const column = Number(button.dataset.sortCol), ascending = button.dataset.direction !== 'asc';
      table.querySelectorAll('th').forEach(th => th.removeAttribute('aria-sort'));
      button.closest('th').setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
      button.dataset.direction = ascending ? 'asc' : 'desc';
      rows.sort((a, b) => (ascending ? 1 : -1) * compare(a.cells[column], b.cells[column]));
      body.append(...rows);
    }));
  });

  const treeTable = root.querySelector('[data-tree-table]');
  treeTable?.querySelectorAll('[data-tree-sort]').forEach(button => button.addEventListener('click', () => {
    const key = button.dataset.treeSort, ascending = button.dataset.direction !== 'asc';
    button.dataset.direction = ascending ? 'asc' : 'desc';
    treeTable.querySelectorAll('th').forEach(th => th.removeAttribute('aria-sort'));
    button.closest('th').setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
    const body = treeTable.tBodies[0];
    const categoryRows = new Map([...body.querySelectorAll('[data-category-id]')].map(row => [Number(row.dataset.categoryId), row]));
    const topicRows = [...body.querySelectorAll('[data-topic-id]')];
    const categoryValue = item => item.name || '';
    const topicValue = item => key === 'price' ? Number(item.price) : key === 'duration' ? Number(item.session_minutes) : key === 'status' ? Number(item.is_active) : item.name;
    const sortItems = (a, b, value) => (ascending ? 1 : -1) * collator.compare(String(value(a)), String(value(b)));
    const seen = new Set();
    const emit = category => {
      if (seen.has(Number(category.id))) return;
      seen.add(Number(category.id));
      const row = categoryRows.get(Number(category.id)); if (row) body.append(row);
      topics.filter(t => Number(t.category_id) === Number(category.id)).sort((a,b) => sortItems(a,b,topicValue))
        .forEach(item => { const topicRow = topicRows.find(r => Number(r.dataset.topicId) === Number(item.id)); if (topicRow) body.append(topicRow); });
      categories.filter(c => Number(c.parent_id) === Number(category.id)).sort((a,b) => sortItems(a,b,categoryValue)).forEach(emit);
    };
    categories.filter(c => !c.parent_id || !byId(categories,c.parent_id)).sort((a,b) => sortItems(a,b,categoryValue)).forEach(emit);
  }));
})();
