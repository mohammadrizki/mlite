(() => {
  const root = document.getElementById('lab-report-builder');
  if (!root) return;
  const find = (id) => document.getElementById(id);
  const decoded = Uint8Array.from(atob(root.dataset.config), character => character.charCodeAt(0));
  const { parameters, configs, treatment, partners, tariffFields, panelTariffFields, examTypes, treatments, categories, payers, classes, filters, suggestedCode } = JSON.parse(new TextDecoder().decode(decoded));
  const resultTypes = {legacy: 'Teks lama', number: 'Kuantitatif', choice: 'Kualitatif', text: 'Deskriptif'};
  const sexes = {all: 'Semua', L: 'Laki-laki', P: 'Perempuan'};
  const units = {days: 'hari', months: 'bulan', years: 'tahun'};
  const form = find('lab-builder-save');

  function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
  }

  function button(text, action) {
    const node = element('button', text, 'btn btn-default btn-sm');
    node.type = 'button';
    node.addEventListener('click', action);
    return node;
  }

  function select(values, selected) {
    const node = element('select', '', 'form-control');
    for (const [value, label] of Object.entries(values)) node.add(new Option(label, value));
    if (selected != null) node.value = selected;
    return node;
  }

  function input(value, kind = 'text') {
    const node = element('input', '', 'form-control');
    node.type = kind;
    node.value = value ?? '';
    if (kind === 'number') node.min = '0';
    return node;
  }

  function labelled(text, control) {
    const node = element('label', text);
    node.append(control);
    return node;
  }

  const scripts = {
    superscript: Object.fromEntries([...'0123456789+-=()in'].map((char, i) => [char, [...'⁰¹²³⁴⁵⁶⁷⁸⁹⁺⁻⁼⁽⁾ⁱⁿ'][i]])),
    subscript: Object.fromEntries([...'0123456789+-=()aeoxhklmnpst'].map((char, i) => [char, [...'₀₁₂₃₄₅₆₇₈₉₊₋₌₍₎ₐₑₒₓₕₖₗₘₙₚₛₜ'][i]])),
  };

  const formatRibbon = find('lab-format-ribbon');
  const formatTarget = find('lab-format-target');
  const formatStatus = find('lab-format-status');
  let formatControl = null;
  const textFormats = new WeakMap();

  function styledText(text, format) {
    const fragment = document.createDocumentFragment();
    const chars = [...(text ?? '')];
    let offset = 0;
    for (const run of (format?.length === chars.length ? format.match(/0+|1+|2+|3+/g) : null) || ['0'.repeat(chars.length)]) {
      const chunk = chars.slice(offset, offset + run.length).join('');
      let node = document.createTextNode(chunk);
      if (Number(run[0]) & 1) {
        const strong = element('strong');
        strong.append(node);
        node = strong;
      }
      if (Number(run[0]) & 2) {
        const em = element('em');
        em.append(node);
        node = em;
      }
      fragment.append(node);
      offset += run.length;
    }
    return fragment;
  }

  function savedFormat(control) {
    syncTextFormat(control);
    const text = control.value;
    const trimmed = text.replace(/^[ \t\r\n\v\0]+|[ \t\r\n\v\0]+$/g, '');
    const start = trimmed ? [...text.slice(0, text.indexOf(trimmed))].length : 0;
    return textFormats.get(control).mask.slice(start, start + [...trimmed].length);
  }

  function updateTextPreview(control) {
    const {mask, preview} = textFormats.get(control);
    preview.hidden = !/[1-3]/.test(mask);
    preview.replaceChildren(styledText(control.value, mask));
  }

  function syncTextFormat(control) {
    const state = textFormats.get(control);
    if (state.value === control.value) return;
    const old = [...state.value];
    const next = [...control.value];
    let start = 0;
    let suffix = 0;
    while (start < Math.min(old.length, next.length) && old[start] === next[start]) start++;
    while (suffix < Math.min(old.length, next.length) - start && old[old.length - suffix - 1] === next[next.length - suffix - 1]) suffix++;
    state.mask = state.mask.slice(0, start) + '0'.repeat(next.length - start - suffix) + (suffix ? state.mask.slice(-suffix) : '');
    state.value = control.value;
  }

  function toggleTextStyle(flag) {
    const control = formatControl;
    if (!control?.isConnected) return;
    const start = [...control.value.slice(0, control.selectionStart)].length;
    const end = [...control.value.slice(0, control.selectionEnd)].length;
    if (start === end) {
      formatStatus.textContent = 'Sorot teks yang ingin diformat.';
      control.focus();
      return;
    }
    const state = textFormats.get(control);
    const selection = [...state.mask.slice(start, end)].map(Number);
    const remove = selection.every(style => style & flag);
    state.mask = state.mask.slice(0, start) +
      selection.map(style => remove ? (style & ~flag) : (style | flag)).join('') + state.mask.slice(end);
    formatStatus.textContent = '';
    updateTextPreview(control);
    control.focus();
  }

  function closeFormatRibbon(container) {
    if (!formatControl || !container.contains(formatControl)) return;
    formatControl = null;
    closeSymbolMenu();
    formatRibbon.hidden = true;
    formatTarget.textContent = '';
    formatStatus.textContent = '';
  }

  function labTextField(control, label, visibleLabel = false, initialFormat = '') {
    const length = [...control.value].length;
    const preview = element('div', '', 'lab-formatted-preview');
    const wrapper = element('div');
    preview.setAttribute('aria-label', 'Pratinjau format ' + label);
    textFormats.set(control, {
      value: control.value,
      mask: /^[0-3]+$/.test(initialFormat) && initialFormat.length === length ? initialFormat : '0'.repeat(length),
      preview,
    });
    wrapper.append(visibleLabel ? labelled(label, control) : control, preview);
    updateTextPreview(control);
    control.setAttribute('aria-label', label);
    control.addEventListener('focus', () => {
      if (formatControl === control) return;
      formatControl = control;
      formatTarget.textContent = label;
      formatStatus.textContent = '';
      formatRibbon.hidden = false;
    });
    control.addEventListener('input', () => {
      syncTextFormat(control);
      updateTextPreview(control);
      if (formatControl === control) formatStatus.textContent = '';
    });
    return wrapper;
  }

  function replaceFormattedText(control, text, start, end) {
    if (control.maxLength >= 0 && control.value.length - (end - start) + text.length > control.maxLength) {
      formatStatus.textContent = 'Maksimal ' + control.maxLength + ' karakter.';
      control.focus();
      return;
    }
    const state = textFormats.get(control);
    const from = [...control.value.slice(0, start)].length;
    const to = [...control.value.slice(0, end)].length;
    const oldFormat = state.mask.slice(from, to);
    const newLength = [...text].length;
    state.mask = state.mask.slice(0, from) + (oldFormat.length === newLength ? oldFormat : '0'.repeat(newLength)) + state.mask.slice(to);
    control.setRangeText(text, start, end, 'end');
    state.value = control.value;
    control.focus();
    control.dispatchEvent(new Event('input', {bubbles: true}));
  }

  function formatSelection(kind) {
    const control = formatControl;
    if (!control?.isConnected) return;
    const start = control.selectionStart;
    const end = control.selectionEnd;
    if (start === end) {
      formatStatus.textContent = 'Sorot karakter yang ingin diubah, lalu pilih x² atau x₂.';
      control.focus();
      return;
    }
    const chars = [...control.value.slice(start, end)];
    const converted = chars.map(char => scripts[kind][char === '−' ? '-' : char]);
    if (converted.includes(undefined)) {
      formatStatus.textContent = 'Pilihan memuat karakter yang tidak punya padanan Unicode. Coba angka atau tanda + dan −.';
      control.focus();
      return;
    }
    replaceFormattedText(control, converted.join(''), start, end);
  }

  const formatTools = find('lab-format-tools');
  function formatButton(text, label, action) {
    const control = button(text, action);
    control.title = label;
    control.setAttribute('aria-label', label);
    control.addEventListener('mousedown', event => event.preventDefault());
    return control;
  }

  const bold = formatButton('B', 'Tebal', () => toggleTextStyle(1));
  bold.classList.add('lab-format-bold');
  const italic = formatButton('I', 'Miring', () => toggleTextStyle(2));
  italic.classList.add('lab-format-italic');
  formatTools.append(bold, italic,
    formatButton('x²', 'Superskrip', () => formatSelection('superscript')),
    formatButton('x₂', 'Subskrip', () => formatSelection('subscript')));

  const symbolPicker = element('div', '', 'lab-symbol-picker');
  const symbolMenu = element('div', '', 'lab-symbol-menu');
  symbolMenu.id = 'lab-symbol-menu';
  symbolMenu.hidden = true;
  symbolMenu.setAttribute('role', 'group');
  symbolMenu.setAttribute('aria-label', 'Daftar simbol');
  const symbolToggle = formatButton('Ω', 'Sisipkan simbol', () => {
    if (!symbolMenu.hidden) {
      closeSymbolMenu();
      return;
    }
    symbolMenu.hidden = false;
    symbolToggle.setAttribute('aria-expanded', 'true');
    symbolMenu.style.removeProperty('--lab-symbol-shift');
    const bounds = symbolMenu.getBoundingClientRect();
    const overflow = Math.max(0, bounds.right - document.documentElement.clientWidth + 8);
    symbolMenu.style.setProperty('--lab-symbol-shift', '-' + overflow + 'px');
    symbolMenu.querySelector('button').focus({preventScroll: true});
  });
  symbolToggle.setAttribute('aria-expanded', 'false');
  symbolToggle.setAttribute('aria-controls', symbolMenu.id);

  function closeSymbolMenu(restoreFocus = false) {
    symbolMenu.hidden = true;
    symbolToggle.setAttribute('aria-expanded', 'false');
    if (restoreFocus) symbolToggle.focus();
  }

  for (const [symbol, label] of Object.entries({
    'α': 'α · Alfa', 'β': 'β · Beta', 'δ': 'δ · Delta', 'γ': 'γ · Gamma',
    'µ': 'µ · Mikro', 'µL': 'µL · Mikroliter', 'µg': 'µg · Mikrogram',
    '×': '× · Kali', '×10³/µL': '×10³/µL', '×10⁶/µL': '×10⁶/µL', '°': '° · Derajat',
    '±': '± · Plus-minus', '≤': '≤ · Kurang atau sama', '≥': '≥ · Lebih atau sama', '−': '− · Minus',
  })) {
    const option = button(label, () => {
      closeSymbolMenu();
      const control = formatControl;
      if (control?.isConnected) replaceFormattedText(control, symbol, control.selectionStart, control.selectionEnd);
    });
    symbolMenu.append(option);
  }
  document.addEventListener('pointerdown', event => {
    if (!symbolMenu.hidden && !symbolPicker.contains(event.target)) closeSymbolMenu();
  });
  symbolPicker.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !symbolMenu.hidden) {
      event.preventDefault();
      closeSymbolMenu(true);
    }
  });
  symbolPicker.append(symbolToggle, symbolMenu);
  formatTools.append(symbolPicker);

  function addRule(rules, rule = {}) {
    const row = element('div', '', 'form-inline well well-sm');
    row.append(
      labelled('Jenis kelamin', select(sexes, rule.sex)),
      labelled('Satuan umur', select(units, rule.unit)),
      labelled('Dari umur', input(rule.min ?? 0, 'number')),
      labelled('Sampai sebelum umur', input(rule.max, 'number')),
      labelled('Rujukan', input(rule.reference)),
      button('Hapus aturan', () => row.remove())
    );
    rules.append(row);
  }

  const actionColors = {plus: 'add', pencil: 'edit', save: 'save', times: 'cancel', eye: 'view', trash: 'delete'};

  function iconButton(icon, label, name, action) {
    const control = button('', action);
    control.className = 'btn lab-action lab-action-' + actionColors[icon];
    control.title = label;
    control.setAttribute('aria-label', name ? label + ' ' + name : label);
    const symbol = element('i', '', 'fa fa-' + icon);
    symbol.setAttribute('aria-hidden', 'true');
    control.append(symbol);
    return control;
  }

  function loincInput(value, display, parameterName, channel, onSelect) {
    const group = element('div', '', 'form-group');
    const control = input(value, 'hidden');
    const search = input('');
    search.type = 'search';
    search.maxLength = 100;
    search.placeholder = 'Cari nama pemeriksaan atau kode';
    search.autocomplete = 'off';
    search.setAttribute('aria-label', 'Cari LOINC ' + channel);
    const selected = element('p', value ? 'Terpilih ' + value + (display ? ' — ' + display : '') : 'Belum dipetakan', 'help-block');
    const status = element('p', '', 'help-block');
    status.setAttribute('role', 'status');
    const list = element('ul', '', 'list-group');
    let timer;
    let pending;

    function queueSearch(delay) {
      clearTimeout(timer);
      if (pending) pending.abort();
      const term = search.value.trim();
      list.replaceChildren();
      if (term.length < 2) {
        status.textContent = 'Masukkan minimal dua karakter.';
        return;
      }
      status.textContent = 'Mencari kandidat…';
      timer = setTimeout(async () => {
        const request = new AbortController();
        pending = request;
        try {
          const url = new URL(root.dataset.loincUrl, window.location.href);
          url.searchParams.set('q', term);
          const response = await fetch(url, {signal: request.signal});
          if (!response.ok) throw new Error('Pencarian gagal');
          const matches = await response.json();
          if (request.signal.aborted) return;
          status.textContent = matches.length ? 'Pilih satu kandidat dari daftar.' : 'Tidak ada kandidat. Coba istilah lain atau masukkan kode LOINC.';
          for (const item of matches) {
            const title = item.Display || item.NamaPemeriksaan || '';
            const candidate = button(item.Code + (title ? ' — ' + title : ''), () => {
              const previous = control.value;
              control.value = item.Code;
              selected.textContent = 'Terpilih ' + candidate.textContent;
              status.textContent = onSelect?.(item, previous) || 'Kode dipilih. Klik Simpan pada baris parameter.';
              list.replaceChildren();
              search.focus();
            });
            candidate.className = 'list-group-item';
            const details = [item.NamaPemeriksaan !== title ? item.NamaPemeriksaan : '', item.Spesimen, item.Method].filter(Boolean).join(' · ');
            const row = element('li');
            row.append(candidate);
            if (details) row.append(element('small', details, 'text-muted'));
            list.append(row);
          }
        } catch {
          if (!request.signal.aborted) status.textContent = 'Pencarian belum berhasil. Ubah kata kunci atau coba lagi.';
        }
      }, delay);
    }

    search.addEventListener('focus', () => {
      if (search.value || status.textContent) return;
      search.value = parameterName().trim().slice(0, search.maxLength);
      queueSearch(0);
    });
    search.addEventListener('input', () => queueSearch(200));
    search.addEventListener('keydown', (event) => {
      if (event.key === 'ArrowDown' && list.querySelector('button')) {
        event.preventDefault();
        list.querySelector('button').focus();
      }
    });
    group.append(element('strong', channel), search, selected, status, list);
    return {control, group};
  }

  const formatTariff = new Intl.NumberFormat('id-ID', {style: 'currency', currency: 'IDR'});
  const defaultPerformer = treatment.mode_pelaksana === 'external' ? 'partner:' + treatment.kode_lab_mitra : 'internal';
  const performerLabels = {internal: 'Internal', external: 'Rujuk Eksternal'};

  function performerEditor(cell, saved, editing) {
    const effective = saved === 'default' ? defaultPerformer : saved;
    const mode = effective.startsWith('partner:') ? 'external' : 'internal';
    const partner = partners.find(item => 'partner:' + item.kode === effective);
    if (!editing) {
      cell.textContent = performerLabels[mode];
      if (partner) cell.append(element('div', partner.nama, 'text-muted'));
      return () => saved;
    }

    const modeControl = select({default: 'Ikuti default tindakan', ...performerLabels}, saved === 'default' ? 'default' : mode);
    const choices = {'': 'Pilih laboratorium mitra'};
    for (const item of partners) {
      const key = 'partner:' + item.kode;
      if (Number(item.aktif) || key === saved) choices[key] = item.nama + (Number(item.aktif) ? '' : ' (tidak aktif)');
    }
    const partnerControl = select(choices, saved.startsWith('partner:') ? saved : '');
    const partnerField = labelled('Laboratorium mitra', partnerControl);
    const toggle = () => { partnerField.hidden = modeControl.value !== 'external'; };
    modeControl.setAttribute('aria-label', 'Pengerjaan parameter');
    modeControl.addEventListener('change', toggle);
    toggle();
    cell.append(modeControl, partnerField);
    return () => modeControl.value === 'external' ? (partnerControl.value || 'partner:') : modeControl.value;
  }

  function editTariff(entry, trigger, panel = false) {
    const fieldsToEdit = panel ? panelTariffFields : tariffFields;
    const modal = $('#lab-tariff-modal');
    const form = find('lab-tariff-form');
    const fields = find('lab-tariff-fields');
    find('lab-tariff-title').textContent = 'Rincian tarif — ' + (panel ? entry.nm_perawatan : entry.Pemeriksaan);
    find('lab-tariff-feedback').replaceChildren();
    fields.replaceChildren();
    for (const [field, label] of Object.entries(fieldsToEdit)) {
      const control = input(entry[field] ?? '0');
      control.name = field;
      control.inputMode = 'decimal';
      control.required = true;
      const group = element('div', '', 'form-group');
      group.append(labelled(label + ' (Rp)', control));
      fields.append(group);
    }
    form.onsubmit = async (event) => {
      event.preventDefault();
      const button = form.querySelector('[type=submit]');
      const values = Object.fromEntries(new FormData(form));
      const response = await save(panel ? 'panel-tariff' : 'parameter-tariff', values, button, entry.id_template ?? '', 'lab-tariff-feedback');
      if (!response) return;
      Object.assign(entry, panel ? response.treatment : response.parameter);
      modal.modal('hide');
    };
    modal.one('hidden.bs.modal', () => {
      renderTableDetails();
      const key = panel ? 'treatment' : String(entry.id_template);
      (root.querySelector('[data-tariff-entry="' + key + '"]') || trigger).focus();
    }).modal('show');
  }

  function tariffButton(entry, panel = false) {
    const amount = formatTariff.format(Number((panel ? entry.total_byr : entry.biaya_item) || 0));
    const edit = button(amount, () => editTariff(entry, edit, panel));
    edit.className = 'btn btn-link btn-sm';
    edit.dataset.tariffEntry = panel ? 'treatment' : String(entry.id_template);
    edit.setAttribute('aria-label', 'Sunting rincian tarif ' + (panel ? entry.nm_perawatan : entry.Pemeriksaan) + ', ' + amount);
    return edit;
  }

  const body = find('lab-parameter-rows');
  const table = body.closest('table');
  const groups = new Map([[root.dataset.code, body]]);
  body.dataset.treatmentCode = root.dataset.code;
  const positionOf = value => value == null ? Infinity : Number(value);
  const isPanel = () => ['panel', 'panel_item'].includes(treatment.tipe_pemeriksaan);

  function positionInput(value, label) {
    const control = input(value, 'number');
    control.max = '2147483647';
    control.setAttribute('aria-label', label);
    return control;
  }

  function handle(kind, id, label) {
    const control = element('span', '⋮⋮', 'lab-drag-handle');
    control.draggable = true;
    control.dataset.dragKind = kind;
    control.dataset.dragId = id;
    control.title = 'Seret untuk memindahkan ' + label;
    control.setAttribute('aria-hidden', 'true');
    return control;
  }

  const filterForm = find('lab-treatment-filters');
  const matchesFilters = item => (!filters.kategori || item.kategori === filters.kategori) &&
    (!filters.kelas || item.kelas === filters.kelas);

  function treatmentUrl(code, edit = false, item = null) {
    const url = new URL(filterForm.action, location.href);
    url.searchParams.set('t', filterForm.elements.t.value);
    for (const [name, value] of Object.entries(filters)) {
      if (value && (!item || item[name] === value)) url.searchParams.set(name, value);
    }
    url.searchParams.set('tindakan', code);
    if (edit) url.searchParams.set('sunting', '1');
    return url.href;
  }

  function syncParentGroups() {
    const current = treatments.find(item => item.kd_jenis_prw === root.dataset.code);
    if (current) Object.assign(current, treatment);
    treatments.sort((a, b) => positionOf(a.urutan_laporan) - positionOf(b.urutan_laporan) ||
      (a.kd_jenis_prw < b.kd_jenis_prw ? -1 : a.kd_jenis_prw > b.kd_jenis_prw ? 1 : 0));
    for (const item of treatments.filter(matchesFilters)) {
      let group = groups.get(item.kd_jenis_prw);
      if (!group) {
        group = element('tbody');
        group.dataset.treatmentCode = item.kd_jenis_prw;
        groups.set(item.kd_jenis_prw, group);
      }
      if (group !== body) {
        group.replaceChildren();
        const row = group.insertRow();
        row.className = 'lab-main-row';
        row.insertCell().append(handle('parent', item.kd_jenis_prw, item.nm_perawatan), document.createTextNode(item.urutan_laporan ?? '—'));
        row.insertCell().append(styledText(item.nm_perawatan, item.format_nama));
        row.insertCell().textContent = examTypes[item.tipe_pemeriksaan] || 'Jenis belum ditetapkan';
        row.insertCell().colSpan = 8;
        const open = element('a', 'Buka', 'btn btn-default btn-sm');
        open.href = treatmentUrl(item.kd_jenis_prw);
        open.setAttribute('aria-label', 'Buka ' + item.nm_perawatan);
        row.insertCell().append(open);
      }
      table.append(group);
    }
  }

  const classLabel = value => value === '-' ? 'Tanpa kelas khusus' : value;

  function classificationInputs(categoryValue, classValue, inactiveLabel = '') {
    const options = Object.fromEntries(categories.map(item => [item.kode, item.nama]));
    if (categoryValue && !Object.hasOwn(options, categoryValue)) {
      options[categoryValue] = inactiveLabel + ' (' + categoryValue + ')';
    }
    return {
      category: select({'': 'Pilih kategori', ...options}, categoryValue),
      examClass: select(Object.fromEntries(classes.map(item => [item, classLabel(item)])), classValue),
    };
  }

  function payerInput(value, currentLabel = '') {
    const options = Object.fromEntries(payers.map(item => [item.kd_pj, item.png_jawab]));
    if (value && !Object.hasOwn(options, value)) options[value] = currentLabel || value;
    return select({'': 'Pilih penjamin', ...options}, value);
  }

  function statusInput(value) {
    return select({'1': 'Aktif', '0': 'Tidak Aktif'}, value);
  }

  function showNewTreatment() {
    if (table.querySelector('.lab-new-treatment')) return;
    const group = element('tbody', '', 'lab-new-treatment');
    table.tHead.after(group);
    const row = group.insertRow();
    row.className = 'lab-main-row lab-row-editing';
    const max = treatments.reduce((highest, item) => Math.max(highest, Number(item.urutan_laporan || 0)), 0);
    const order = positionInput(max < 2147483647 ? max + 1 : '', 'Urutan laporan tindakan baru');
    const name = input('');
    name.maxLength = 80;
    name.setAttribute('aria-label', 'Nama Tindakan baru');
    const type = select({'': 'Pilih tipe', ...examTypes}, '');
    type.setAttribute('aria-label', 'Tipe tindakan baru');
    row.insertCell().append(order);
    row.insertCell().append(labTextField(name, 'Nama Tindakan baru'));
    row.insertCell().append(type);
    const details = row.insertCell();
    details.colSpan = 8;
    const code = input(suggestedCode);
    code.maxLength = 15;
    const payer = payerInput('');
    const status = statusInput('1');
    const activeCategory = categories.some(item => item.kode === filters.kategori) ? filters.kategori : '';
    const {category, examClass} = classificationInputs(activeCategory, filters.kelas || '-');
    const identity = element('div', '', 'lab-new-treatment-fields');
    identity.append(labelled('Kode tindakan', code), labelled('Kategori Layanan', category),
      labelled('Penjamin', payer), labelled('Kelas', examClass), labelled('Status', status));

    const breakdown = element('fieldset');
    breakdown.append(element('legend', 'Rincian tarif tindakan'));
    const tariffGrid = element('div', '', 'lab-new-treatment-fields');
    const total = input(formatTariff.format(0));
    total.readOnly = true;
    const amounts = {};
    for (const [field, label] of Object.entries(panelTariffFields)) {
      if (field === 'total_byr') continue;
      const control = input('0');
      control.inputMode = 'decimal';
      amounts[field] = control;
      tariffGrid.append(labelled(label + ' (Rp)', control));
    }
    tariffGrid.addEventListener('input', () => {
      const cents = Object.values(amounts).reduce((sum, control) =>
        sum + Math.round(Number(control.value.trim().replace(',', '.')) * 100), 0);
      total.value = Number.isFinite(cents) ? formatTariff.format(cents / 100) : '—';
    });
    tariffGrid.append(labelled('Tarif', total));
    breakdown.append(tariffGrid);
    details.append(identity, breakdown);
    const submit = iconButton('save', 'Simpan tindakan', '', async () => {
      const response = await save('exam-add', {
        name: name.value, name_format: savedFormat(name), type: type.value, code: code.value, report_order: order.value,
        category: category.value, payer: payer.value, class: examClass.value, status: status.value,
        tariff_components: Object.fromEntries(Object.entries(amounts).map(([field, control]) => [field, control.value])),
      }, submit);
      if (response) {
        closeFormatRibbon(row);
        location.assign(treatmentUrl(response.code, type.value === 'single', {kategori: category.value, kelas: examClass.value}));
      }
    });
    const actions = element('div', '', 'lab-action-group');
    actions.append(submit, iconButton('times', 'Batal', '', () => {
      closeFormatRibbon(row);
      group.remove();
      find('lab-add-treatment').focus();
    }));
    row.insertCell().append(actions);
    code.focus();
    code.select();
  }
  const mainRow = element('tr', '', 'lab-main-row');
  const isSingle = () => treatment.tipe_pemeriksaan === 'single';

  function renderTableDetails() {
    const type = treatment.tipe_pemeriksaan;
    const status = find('lab-pricing-status');
    const notes = [];
    if (!type) notes.push('Jenis belum ditetapkan. Tagihan mengikuti tarif tindakan yang berlaku.');
    if (type === 'panel_item') notes.push('Tarif per parameter disimpan di master. Tagihan saat ini mengikuti tarif tindakan.');
    if (type && type !== 'single' && parameters.length < 2) notes.push('Tambahkan minimal dua parameter untuk melengkapi panel.');
    status.textContent = notes.join(' ');
    const add = find('lab-add-parameter');
    if (add) add.disabled = Boolean(body.querySelector('[data-new-parameter]'));
    for (const row of body.rows) {
      const cell = row.querySelector('.lab-row-tariff');
      if (!cell) continue;
      cell.replaceChildren();
      if (row === mainRow) {
        if (type === 'panel_item') {
          const total = parameters.reduce((sum, item) => sum + Math.round(Number(item.biaya_item || 0) * 100), 0);
          cell.append(element('div', 'Total jika semua parameter dipilih', 'small'), element('strong', formatTariff.format(total / 100)),
            element('div', 'Tarif tindakan', 'small'), tariffButton(treatment, true));
        } else {
          cell.append(tariffButton(treatment, true));
        }
      } else if (type === 'panel_item') {
        const parameter = parameters.find(item => String(item.id_template) === row.dataset.parameterId);
        if (parameter) cell.append(tariffButton(parameter));
      } else if (type === 'panel') {
        cell.textContent = 'Termasuk tarif panel';
      }
    }
  }

  function treatmentInputs(nameCell, typeCell, orderCell) {
    const name = input(treatment.nm_perawatan);
    name.maxLength = 80;
    name.required = true;
    name.setAttribute('aria-label', 'Nama Tindakan');
    const type = select({'': 'Jenis belum ditetapkan', ...examTypes}, treatment.tipe_pemeriksaan || '');
    type.setAttribute('aria-label', 'Tipe pemeriksaan');
    nameCell.append(labTextField(name, 'Nama Tindakan', false, treatment.format_nama));
    typeCell.append(type);
    const order = positionInput(treatment.urutan_laporan, 'Urutan laporan tindakan');
    orderCell.append(order);
    const {category, examClass} = classificationInputs(treatment.kategori, treatment.kelas, treatment.kategori_nama);
    const classification = element('div', '', 'lab-treatment-classification');
    const payer = payerInput(treatment.kd_pj, treatment.png_jawab);
    const status = statusInput(treatment.status);
    classification.append(labelled('Kategori Layanan', category), labelled('Kelas', examClass),
      labelled('Penjamin', payer), labelled('Status', status));
    typeCell.append(classification);
    return {name, type, order, category, examClass, payer, status};
  }

  function showTreatment(editing = false) {
    closeFormatRibbon(mainRow);
    mainRow.classList.toggle('lab-row-editing', editing);
    if (isSingle() && parameters.length) {
      showParameter(mainRow, parameters[0], editing);
      return;
    }
    mainRow.replaceChildren();
    const orderCell = mainRow.insertCell();
    const nameCell = mainRow.insertCell();
    const typeCell = mainRow.insertCell();
    const details = mainRow.insertCell();
    details.colSpan = 7;
    details.textContent = parameters.length ? '' : 'Belum ada parameter.';
    mainRow.insertCell().className = 'lab-row-tariff';
    const actions = element('div', '', 'lab-action-group');
    mainRow.insertCell().append(actions);
    if (!editing) {
      orderCell.append(handle('parent', root.dataset.code, treatment.nm_perawatan),
        document.createTextNode(treatment.urutan_laporan ?? '—'));
      nameCell.append(styledText(treatment.nm_perawatan, treatment.format_nama));
      typeCell.textContent = examTypes[treatment.tipe_pemeriksaan] || 'Jenis belum ditetapkan';
      actions.append(iconButton('pencil', 'Sunting tindakan', treatment.nm_perawatan, () => {
        showTreatment(true);
        renderTableDetails();
        nameCellFocus();
      }));
      if (treatment.tipe_pemeriksaan && !isSingle()) {
        const add = iconButton('plus', 'Tambah parameter', treatment.nm_perawatan, () => {
          const row = body.insertRow();
          row.dataset.newParameter = 'true';
          const max = parameters.reduce((highest, parameter) => Math.max(highest, Number(parameter.urut || 0)), 0);
          showParameter(row, {Pemeriksaan: '', satuan: '', urut: max < 2147483647 ? max + 1 : ''}, true);
          renderTableDetails();
          row.querySelector('th input').focus();
        });
        add.id = 'lab-add-parameter';
        actions.append(add);
      }
      return;
    }

    const {name, type, order, category, examClass, payer, status} = treatmentInputs(nameCell, typeCell, orderCell);
    const submit = iconButton('save', 'Simpan tindakan', treatment.nm_perawatan, async () => {
      const previousType = treatment.tipe_pemeriksaan || '';
      const result = await save('exam-type', {name: name.value, name_format: savedFormat(name), type: type.value, report_order: order.value, kategori: category.value, kelas: examClass.value, payer: payer.value, status: status.value}, submit);
      if (!result) return;
      treatment.nm_perawatan = result.name;
      treatment.tipe_pemeriksaan = result.type;
      treatment.urutan_laporan = result.report_order;
      Object.assign(treatment, result.treatment);
      if (result.parameter) {
        parameters.splice(0, parameters.length, result.parameter);
        configs[result.parameter.id_template] = result.configuration;
      }
      if (previousType === result.type) showTreatment();
      else renderRows();
      syncParentGroups();
      renderTableDetails();
      updateTreatmentLocation();
    });
    const cancel = iconButton('times', 'Batal sunting tindakan', treatment.nm_perawatan, () => {
      showTreatment();
      renderTableDetails();
    });
    actions.append(submit, cancel);
  }

  function nameCellFocus() {
    mainRow.querySelector('input[aria-label="Nama Tindakan"]')?.focus();
  }

  function renderRows(editSingle = false) {
    closeFormatRibbon(body);
    body.replaceChildren(mainRow);
    delete mainRow.dataset.parameterId;
    showTreatment(editSingle);
    if (!isSingle()) {
      for (const parameter of parameters) showParameter(body.insertRow(), parameter);
    }
    renderTableDetails();
    if (editSingle) nameCellFocus();
  }

  function sortParameters() {
    const position = (item) => item.urut == null ? Infinity : Number(item.urut);
    parameters.sort((left, right) => position(left) - position(right) || Number(left.id_template) - Number(right.id_template));
    const body = find('lab-parameter-rows');
    const rows = new Map([...body.rows].map(row => [row.dataset.parameterId, row]));
    const draft = body.querySelector('[data-new-parameter]');
    for (const item of parameters) {
      const row = rows.get(String(item.id_template));
      if (!row) continue;
      const preview = row.nextElementSibling?.classList.contains('lab-parameter-preview') ? row.nextElementSibling : null;
      body.insertBefore(row, draft);
      if (preview) row.after(preview);
    }
  }

  function treatmentFields() {
    const summary = find('lab-treatment-summary');
    summary.replaceChildren(element('p', [treatment.kategori_nama, classLabel(treatment.kelas), treatment.png_jawab].filter(Boolean).join(' · ')));
  }

  function updateTreatmentLocation() {
    treatmentFields();
    if (matchesFilters(treatment)) return;

    body.remove();
    find('lab-treatment-summary').replaceChildren();
    find('lab-pricing-status').textContent = '';
    find('lab-builder-empty').hidden = Boolean(table.querySelector('tbody[data-treatment-code]'));
    const classChanged = filters.kelas && filters.kelas !== treatment.kelas;
    const categoryChanged = filters.kategori && filters.kategori !== treatment.kategori;
    const className = classLabel(treatment.kelas);
    const destination = (classChanged ? [className] : []).concat(categoryChanged ? [treatment.kategori_nama] : []).join(' · ');
    message(treatment.nm_perawatan + ' dipindahkan ke ' + destination + '.', true, 'lab-builder-feedback');
    const url = new URL(treatmentUrl(root.dataset.code));
    if (classChanged) url.searchParams.set('kelas', treatment.kelas);
    if (categoryChanged) url.searchParams.set('kategori', treatment.kategori);
    const link = element('a', 'Lihat di ' + destination, 'btn btn-default btn-sm');
    link.href = url.href;
    find('lab-builder-feedback').firstElementChild.append(document.createTextNode(' '), link);
  }

  function showParameter(row, parameter, editing = false) {
    closeFormatRibbon(row);
    row.classList.toggle('lab-row-editing', editing);
    const id = parameter.id_template;
    const creating = id == null;
    const single = row === mainRow;
    const config = configs[id] || {type: 'legacy', options: [], rules: [], description: ''};
    if (row.nextElementSibling?.classList.contains("lab-parameter-preview")) row.nextElementSibling.remove();
    row.replaceChildren();
    if (!creating) row.dataset.parameterId = id;
    const label = element('th');
    label.append(styledText(single ? treatment.nm_perawatan : parameter.Pemeriksaan, single ? treatment.format_nama : config.name_format));
    label.scope = 'row';
    if (single ? treatment.format_nama : config.name_format) label.classList.add('lab-styled-name');
    const name = input(parameter.Pemeriksaan);
    name.maxLength = 200;
    const unit = input(parameter.satuan);
    unit.maxLength = 20;
    const position = positionInput(parameter.urut, 'Urutan ' + (parameter.Pemeriksaan || 'parameter baru'));
    const orderCell = element('td');
    const unitCell = element('td');
    if (editing) {
      if (!single) label.replaceChildren(labTextField(name, 'Nama parameter', true, config.name_format));
      unitCell.append(labTextField(unit, 'Satuan ' + (parameter.Pemeriksaan || 'parameter baru'), false, config.unit_format));
    } else {
      unitCell.append(styledText(parameter.satuan || '—', config.unit_format));
    }
    if (!single && editing) orderCell.append(position);
    if (!editing) {
      if (single || isPanel()) orderCell.append(handle(single ? 'parent' : 'child', single ? root.dataset.code : id, parameter.Pemeriksaan));
      orderCell.append(document.createTextNode((single ? treatment.urutan_laporan : parameter.urut) ?? '—'));
    }

    const method = input(config.method);
    method.maxLength = 200;
    method.setAttribute('aria-label', 'Metode pemeriksaan ' + (parameter.Pemeriksaan || 'parameter baru'));
    const methodCell = element('td', editing ? '' : (config.method || '—'));
    if (editing) methodCell.append(method);
    const typeCell = element('td');
    const rulesCell = element('td');
    const performerCell = element('td');
    const selectedPerformer = performerEditor(performerCell, config.performer || 'default', editing);
    const loincCell = element('td');
    const actions = element('td');
    const treatmentNameCell = element('td');
    if (single && !editing) treatmentNameCell.append(styledText(treatment.nm_perawatan, treatment.format_nama));
    const treatmentTypeCell = element('td', single && !editing ? examTypes.single : '');
    const treatmentEditor = single && editing ? treatmentInputs(treatmentNameCell, treatmentTypeCell, orderCell) : null;
    if (treatmentEditor) {
      treatmentEditor.name.addEventListener('input', () => {
        label.textContent = treatmentEditor.name.value;
      });
    }
    if (!single) {
      row.classList.add('lab-child-row');
      label.classList.add('lab-child-name');
    }
    row.append(orderCell, treatmentNameCell, treatmentTypeCell, label, unitCell, methodCell, typeCell, rulesCell,
      performerCell, loincCell, element('td', '', 'lab-row-tariff'), actions);

    const type = select(resultTypes, config.type);
    type.setAttribute('aria-label', 'Jenis hasil ' + parameter.Pemeriksaan);
    const choices = element('textarea', '', 'form-control');
    choices.rows = 4;
    choices.value = config.options.join('\n');
    const choicesLabel = labelled('Pilihan (satu per baris)', choices);
    const rules = element('div');
    const ss = parameter.mappings?.ss || {};
    const bpjs = parameter.mappings?.bpjs || {};
    const parameterName = () => treatmentEditor ? treatmentEditor.name.value : (editing ? name.value : parameter.Pemeriksaan);
    const sampleCode = input(ss.sampel_code);
    const sampleSystem = input(ss.sampel_system);
    const sampleDisplay = input(ss.sampel_display);
    const specimenOptions = element('div', '', 'form-group');
    function pickSpecimen(specimen) {
      sampleCode.value = specimen?.sampel_code || '';
      sampleSystem.value = specimen?.sampel_system || '';
      sampleDisplay.value = specimen?.sampel_display || '';
    }
    const methodNotes = element('div');
    methodNotes.setAttribute('aria-live', 'polite');
    let ssMethod = ss.method || '';
    let bpjsMethod = bpjs.method || '';
    function showLoincMethods() {
      methodNotes.replaceChildren();
      for (const [channel, catalogMethod] of [['SATUSEHAT', ssMethod], ['BPJS EMR', bpjsMethod]]) {
        if (!catalogMethod) continue;
        const label = 'Metode LOINC ' + channel + ' — ' + catalogMethod;
        const differs = method.value.trim() && method.value.trim().toLowerCase() !== catalogMethod.trim().toLowerCase();
        methodNotes.append(element('div', differs ? label + '. Tinjau kesesuaian metode.' : label, differs ? 'text-warning' : 'text-muted'));
      }
    }
    method.addEventListener('input', showLoincMethods);
    showLoincMethods();
    const ssInput = loincInput(ss.code, ss.display, parameterName, 'SATUSEHAT', (item, previous) => {
      ssMethod = item.Method || '';
      showLoincMethods();
      specimenOptions.replaceChildren();
      const candidates = item.specimen_options || [];
      if (candidates.length > 1) {
        specimenOptions.append(element('p', 'Pilihan spesimen'));
        for (const candidate of candidates) {
          const suggestion = button(candidate.sampel_display + ' (' + candidate.sampel_code + ')', () => {
            pickSpecimen(candidate);
            for (const option of specimenOptions.querySelectorAll('button')) option.setAttribute('aria-pressed', String(option === suggestion));
          });
          suggestion.setAttribute('aria-pressed', 'false');
          specimenOptions.append(suggestion);
        }
      }
      if (item.Code === previous && sampleCode.value && sampleSystem.value && sampleDisplay.value) {
        return 'Kode dipilih. Spesimen yang sudah tersimpan tetap dipakai.';
      }
      pickSpecimen(item.specimen);
      if (item.specimen) return 'Kolom spesimen sudah terisi. Periksa isian, lalu klik Simpan.';
      return candidates.length
        ? 'Pilih spesimen yang benar dari daftar.'
        : 'Spesimen belum dapat dipastikan. Lengkapi kode, sistem, dan nama spesimen sebelum menyimpan.';
    });
    const bpjsInput = loincInput(bpjs.loinc_code, bpjs.loinc_display, parameterName, 'BPJS EMR', item => {
      bpjsMethod = item.Method || '';
      showLoincMethods();
    });
    sampleCode.maxLength = 15;
    sampleSystem.maxLength = 100;
    sampleDisplay.maxLength = 80;
    const draft = () => ({
      type: type.value, options: choices.value,
      ...(!single ? {position: position.value} : {}), method: method.value, performer: selectedPerformer(),
      ss: {code: ssInput.control.value, sampel_code: sampleCode.value, sampel_system: sampleSystem.value, sampel_display: sampleDisplay.value},
      bpjs: {code: bpjsInput.control.value},
      unit: unit.value, unit_format: editing ? savedFormat(unit) : config.unit_format,
      ...(treatmentEditor ? {treatment_name: treatmentEditor.name.value, name_format: savedFormat(treatmentEditor.name), exam_type: treatmentEditor.type.value, report_order: treatmentEditor.order.value, kategori: treatmentEditor.category.value, kelas: treatmentEditor.examClass.value, payer: treatmentEditor.payer.value, status: treatmentEditor.status.value} : {name: name.value, name_format: editing ? savedFormat(name) : config.name_format}),
      rules: [...rules.children].map(rule => {
        const [sex, unit, min, max, reference] = [...rule.querySelectorAll('input, select')].map(control => control.value);
        return {sex, unit, min, max, reference};
      })
    });
    const displayRules = (items) => {
      if (!items.length) return element('span', '—');
      const list = element('ul');
      for (const rule of items) {
        const age = rule.max != null && rule.max !== ''
          ? rule.min + ' hingga sebelum ' + rule.max + ' ' + units[rule.unit]
          : 'Mulai ' + rule.min + ' ' + units[rule.unit];
        list.append(element('li', sexes[rule.sex] + ' · ' + age + ' · ' + rule.reference));
      }
      return list;
    };

    if (editing) {
      typeCell.append(type, choicesLabel);
      const toggleChoices = () => { choicesLabel.hidden = type.value !== 'choice'; };
      type.addEventListener('change', toggleChoices);
      toggleChoices();
      rulesCell.append(rules, button('Tambah rujukan', () => addRule(rules)));
      config.rules.forEach(rule => addRule(rules, rule));
      const ssGroup = element('div', '', 'form-group');
      ssGroup.append(ssInput.group, specimenOptions, labelled('Kode spesimen', sampleCode),
        labelled('Sistem spesimen', sampleSystem), labelled('Nama spesimen', sampleDisplay));
      loincCell.append(ssGroup, bpjsInput.group, methodNotes);
    } else {
      typeCell.textContent = resultTypes[config.type];
      if (config.options.length) typeCell.append(element('p', config.options.join(', '), 'text-muted'));
      rulesCell.append(displayRules(config.rules));
      const ssLabel = element('div', 'SATUSEHAT ' + (ss.code || '—'));
      const bpjsLabel = element('div', 'BPJS EMR ' + (bpjs.loinc_code || '—'));
      if (ss.display) ssLabel.title = ss.display;
      if (bpjs.loinc_display) bpjsLabel.title = bpjs.loinc_display;
      loincCell.append(ssLabel, bpjsLabel, methodNotes);
    }

    const edit = iconButton(editing ? 'times' : 'pencil', editing ? 'Batal sunting' : 'Sunting', parameter.Pemeriksaan, () => {
      showParameter(row, parameter, !editing);
      renderTableDetails();
      row.querySelector(editing ? '[aria-label^=Sunting]' : (single ? 'input[aria-label="Nama Tindakan"]' : 'th input'))?.focus();
    });
    const saveButton = iconButton('save', 'Simpan', parameter.Pemeriksaan, async () => {
      const result = await save(creating ? 'parameter-add' : 'parameter', draft(), saveButton, id ?? '');
      if (!result) return;
      const saved = result.parameter || parameter;
      configs[saved.id_template] = result.configuration;
      if (!creating) Object.assign(parameter, saved);
      if (creating) {
        parameters.push(saved);
        delete row.dataset.newParameter;
      }
      if (result.treatment) {
        Object.assign(treatment, result.treatment);
        syncParentGroups();
        if (!isSingle()) {
          renderRows();
          updateTreatmentLocation();
          return;
        }
      }
      showParameter(row, creating ? saved : parameter);
      if (!single) sortParameters();
      renderTableDetails();
      if (result.treatment) updateTreatmentLocation();
    });
    saveButton.disabled = !editing;
    const previewButton = iconButton('eye', 'Pratinjau', parameter.Pemeriksaan || 'parameter baru', () => {
      const current = editing ? draft() : config;
      const preview = element('div', '', 'well well-sm');
      preview.append(element('strong', (creating && current.name ? current.name + ' · ' : '') + resultTypes[current.type]));
      const samples = Array.isArray(current.options) ? current.options : current.options.split(/\r?\n/).filter(Boolean);
      if (current.type === 'choice' && samples.length) preview.append(element('p', samples.join(', ')));
      const currentUnit = editing ? current.unit : parameter.satuan;
      if (current.type === 'number' && currentUnit) preview.append(element('p', 'Satuan ' + currentUnit));
      if (current.method) preview.append(element('p', 'Metode ' + current.method));
      preview.append(displayRules(current.rules));
      if (row.nextElementSibling?.classList.contains('lab-parameter-preview')) row.nextElementSibling.remove();
      const previewRow = element('tr', '', 'lab-parameter-preview');
      const cell = previewRow.insertCell();
      cell.colSpan = 12;
      cell.append(preview);
      preview.append(button('Tutup pratinjau', () => { previewRow.remove(); renderTableDetails(); previewButton.focus(); }));
      row.after(previewRow);
      renderTableDetails();
      preview.tabIndex = -1;
      preview.focus();
    });
    const deleteButton = iconButton('trash', 'Hapus parameter', parameter.Pemeriksaan, async () => {
      if (!window.confirm('Hapus parameter ini dari tindakan?')) return;
      if (await save('parameter-remove', {}, deleteButton, id)) {
        parameters.splice(parameters.indexOf(parameter), 1);
        delete configs[id];
        if (row.nextElementSibling?.matches('.lab-parameter-preview')) row.nextElementSibling.remove();
        closeFormatRibbon(row);
        row.remove();
        renderTableDetails();
      }
    });
    const group = element('div', '', 'lab-action-group');
    if (creating) {
      const cancel = iconButton('times', 'Batal', 'parameter baru', () => {
        if (saveButton.disabled) return;
        if (row.nextElementSibling?.classList.contains('lab-parameter-preview')) row.nextElementSibling.remove();
        closeFormatRibbon(row);
        row.remove();
        const add = find('lab-add-parameter');
        renderTableDetails();
        add?.focus();
      });
      group.append(saveButton, previewButton, cancel);
    } else {
      group.append(edit, saveButton, previewButton);
      if (!single) group.append(deleteButton);
    }
    actions.append(group);
  }

  function message(text, success, target) {
    const feedback = find(target);
    feedback.replaceChildren(element('div', text, 'alert alert-' + (success ? 'success' : 'danger')));
    if (!success || target === 'lab-builder-feedback') {
      feedback.tabIndex = -1;
      feedback.focus();
    }
  }

  async function save(mode, config, button, id = '', target = 'lab-builder-feedback') {
    button.disabled = true;
    try {
      const data = new URLSearchParams({mode, id, code: root.dataset.code, configuration: JSON.stringify(config), csrf: form.elements.csrf.value});
      const request = await fetch(form.action, {method: 'POST', body: data});
      const response = await request.json();
      message(response.message, response.status === 'success', target);
      return response.status === 'success' ? response : null;
    } catch {
      message('Pengaturan belum dapat dikonfirmasi. Periksa koneksi atau masuk kembali.', false, target);
      return false;
    } finally {
      button.disabled = false;
    }
  }

  let drag = null;
  let savingOrder = false;
  table.addEventListener('dragstart', event => {
    const grip = event.target.closest('[data-drag-kind]');
    if (!grip || savingOrder) {
      event.preventDefault();
      return;
    }
    drag = {kind: grip.dataset.dragKind, id: grip.dataset.dragId, grip};
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', drag.id);
  });
  function dropTarget(event) {
    const row = event.target.closest('tr');
    if (!row || !drag) return null;
    const id = drag.kind === 'parent' ? row.closest('tbody').dataset.treatmentCode
      : (row.closest('tbody') === body && row.classList.contains('lab-child-row') ? row.dataset.parameterId : null);
    return id && id !== drag.id ? row : null;
  }
  table.addEventListener('dragover', event => {
    if (!dropTarget(event)) return;
    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
  });
  table.addEventListener('dragend', () => { drag = null; });
  table.addEventListener('drop', async event => {
    const row = dropTarget(event);
    if (!row || savingOrder) return;
    event.preventDefault();
    const {kind, id, grip} = drag;
    drag = null;
    const parent = kind === 'parent';
    const targetGroup = row.closest('tbody');
    const target = parent ? targetGroup.dataset.treatmentCode : row.dataset.parameterId;
    const list = parent ? treatments : parameters;
    const key = parent ? 'kd_jenis_prw' : 'id_template';
    const ids = list.map(item => String(item[key]));
    const bounds = (parent ? targetGroup : row).getBoundingClientRect();
    ids.splice(ids.indexOf(id), 1);
    ids.splice(ids.indexOf(target) + Number(event.clientY > bounds.top + bounds.height / 2), 0, id);
    savingOrder = true;
    try {
      if (!await save(parent ? 'exam-reorder' : 'parameter-reorder', {ids}, grip)) return;
      const items = new Map(list.map(item => [String(item[key]), item]));
      const order = parent ? 'urutan_laporan' : 'urut';
      list.splice(0, list.length, ...ids.map((value, index) => Object.assign(items.get(value), {[order]: index + 1})));
      if (parent) {
        treatment.urutan_laporan = items.get(root.dataset.code)?.urutan_laporan;
        syncParentGroups();
        if (body.isConnected) {
          const input = mainRow.querySelector('[aria-label="Urutan laporan tindakan"]');
          if (input) input.value = treatment.urutan_laporan;
          else mainRow.cells[0].lastChild.textContent = treatment.urutan_laporan;
        }
      } else {
        for (const parameter of parameters) {
          const parameterRow = [...body.rows].find(item => item.dataset.parameterId === String(parameter.id_template));
          const orderCell = parameterRow.cells[0];
          if (orderCell.querySelector('input')) orderCell.querySelector('input').value = parameter.urut;
          else orderCell.lastChild.textContent = parameter.urut;
        }
        sortParameters();
      }
    } finally {
      savingOrder = false;
    }
  });

  filterForm.addEventListener('change', event => {
    if (event.target.matches('select')) filterForm.requestSubmit();
  });
  find('lab-builder-editor').hidden = false;
  if (location.hash === '#lab-partner-settings') {
    const partnersSection = find('lab-partner-settings');
    partnersSection.open = true;
    partnersSection.querySelector('summary').focus();
  }
  find('lab-add-treatment')?.addEventListener('click', showNewTreatment);
  syncParentGroups();
  if (!root.dataset.code) {
    find('lab-builder-empty').hidden = false;
    return;
  }
  treatmentFields();
  renderRows(new URLSearchParams(location.search).get('sunting') === '1' && isSingle());
})();
