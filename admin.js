(() => {
  'use strict';

  const root = document.getElementById('admin');
  const csrf = root.dataset.csrf;
  const dlg = document.getElementById('club-dialog');
  const form = document.getElementById('club-form');
  const msg = document.getElementById('form-msg');
  const slotsEl = document.getElementById('slots');
  const othersEl = document.getElementById('others');
  const dirsEl = document.getElementById('dirs');
  const delBtn = document.getElementById('btn-delete');
  const saveBtn = document.getElementById('btn-save');
  const tplPerson = document.getElementById('tpl-person');
  const tplDir = document.getElementById('tpl-dir');

  const SLOTS = [
    ['misga_rep', 'MISGA Rep'],
    ['assistant_rep', 'Assistant Rep'],
    ['general_manager', 'General Manager'],
  ];
  const CLUB_FIELDS = [
    'name', 'slug', 'street', 'city', 'state', 'zip', 'website_url', 'image_url',
    'map_embed_url', 'pro_shop_phone', 'cost_label', 'cost_amount', 'payment',
    'cost_notes', 'directions_notes', 'notes',
  ];

  let clubId = 0;

  const q = (el, sel) => el.querySelector(sel);

  function setMsg(text, bad = true) {
    msg.textContent = text;
    msg.className = 'msg' + (text && bad ? ' bad' : '');
  }

  async function api(action, body, query = '') {
    const opts = body
      ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(body) }
      : {};
    const res = await fetch('api.php?action=' + action + query, opts);
    let data = {};
    try { data = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok) throw new Error(data.error || 'Request failed (' + res.status + ').');
    return data;
  }

  // ---- people (contacts) ------------------------------------------------
  function personEl({ withRole = false, legend = null, data = null } = {}) {
    const el = tplPerson.content.firstElementChild.cloneNode(true);
    if (withRole) {
      el.querySelectorAll('.role-only').forEach((n) => (n.hidden = false));
      q(el, '.rm').addEventListener('click', () => el.remove());
    } else {
      q(el, '.rm').remove();
      q(el, '.role-only').remove();
    }
    if (legend) {
      const h = document.createElement('h4');
      h.textContent = legend;
      el.prepend(h);
    }
    if (data) {
      q(el, '.c-id').value = data.id || '';
      q(el, '.c-name').value = data.name || '';
      q(el, '.c-phones').value = data.phones || '';
      q(el, '.c-email').value = data.email || '';
      q(el, '.c-ghin').value = data.ghin || '';
      if (withRole) q(el, '.c-role').value = data.role || '';
      if (data.shared > 0) {
        q(el, '.detach-wrap').hidden = false;
        q(el, '.c-shared-text').textContent =
          'Also used by ' + data.shared + ' other club' + (data.shared === 1 ? '' : 's') +
          ' — tick to save as a separate person instead of changing them.';
      }
    }
    return el;
  }

  function readPerson(el) {
    const role = q(el, '.c-role');
    return {
      id: Number(q(el, '.c-id').value) || 0,
      role: role ? role.value : '',
      name: q(el, '.c-name').value,
      phones: q(el, '.c-phones').value,
      email: q(el, '.c-email').value,
      ghin: q(el, '.c-ghin').value,
      detach: q(el, '.c-detach').checked,
    };
  }

  // ---- directions -------------------------------------------------------
  function dirEl(data = {}) {
    const el = tplDir.content.firstElementChild.cloneNode(true);
    q(el, '.d-from').value = data.route_from || '';
    q(el, '.d-text').value = data.directions || '';
    q(el, '.rm').addEventListener('click', () => el.remove());
    return el;
  }

  // ---- open / fill ------------------------------------------------------
  function resetForm() {
    form.reset();
    slotsEl.replaceChildren();
    othersEl.replaceChildren();
    dirsEl.replaceChildren();
    setMsg('');
  }

  function fill(d) {
    CLUB_FIELDS.forEach((f) => {
      let v = d.club[f] ?? '';
      if (f === 'cost_amount' && v !== '') v = String(parseFloat(v)); // 79.00 -> 79
      form.elements[f].value = v;
    });
    SLOTS.forEach(([key, label]) =>
      slotsEl.append(personEl({ legend: label, data: d.contacts[key] })));
    d.others.forEach((o) => othersEl.append(personEl({ withRole: true, data: o })));
    d.directions.forEach((x) => dirsEl.append(dirEl(x)));
  }

  async function openClub(id) {
    resetForm();
    clubId = id;
    delBtn.hidden = !id;
    document.getElementById('dlg-title').textContent = id ? 'Edit club' : 'Add club';
    if (id) {
      try {
        fill(await api('get', null, '&id=' + id));
      } catch (e) {
        alert(e.message);
        return;
      }
    } else {
      fill({ club: {}, contacts: {}, others: [], directions: [] });
    }
    dlg.showModal();
    dlg.querySelector('.dlg-body').scrollTop = 0;
    form.elements.name.focus();
  }

  // ---- save / delete ----------------------------------------------------
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const club = {};
    CLUB_FIELDS.forEach((f) => (club[f] = form.elements[f].value));
    const contacts = {};
    [...slotsEl.children].forEach((el, i) => (contacts[SLOTS[i][0]] = readPerson(el)));
    const payload = {
      id: clubId,
      club,
      contacts,
      others: [...othersEl.children].map(readPerson),
      directions: [...dirsEl.children].map((el) => ({
        route_from: q(el, '.d-from').value,
        directions: q(el, '.d-text').value,
      })),
    };
    saveBtn.disabled = true;
    setMsg('Saving…', false);
    try {
      await api('save', payload);
      location.reload();
    } catch (e) {
      setMsg(e.message);
      saveBtn.disabled = false;
    }
  });

  delBtn.addEventListener('click', async () => {
    const name = form.elements.name.value || 'this club';
    if (!confirm('Delete "' + name + '"?\n\nIts directions and extra contacts are deleted too. This cannot be undone.')) return;
    delBtn.disabled = true;
    try {
      await api('delete', { id: clubId });
      location.reload();
    } catch (e) {
      setMsg(e.message);
      delBtn.disabled = false;
    }
  });

  // ---- wiring -----------------------------------------------------------
  document.getElementById('btn-add').addEventListener('click', () => openClub(0));
  document.getElementById('add-other').addEventListener('click', () =>
    othersEl.append(personEl({ withRole: true })));
  document.getElementById('add-dir').addEventListener('click', () => dirsEl.append(dirEl()));
  document.getElementById('btn-cancel').addEventListener('click', () => dlg.close());
  document.getElementById('btn-close').addEventListener('click', () => dlg.close());
  dlg.addEventListener('close', () => { saveBtn.disabled = false; delBtn.disabled = false; });

  document.getElementById('club-table').addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-edit]');
    if (b) openClub(Number(b.dataset.edit));
  });

  document.getElementById('filter').addEventListener('input', (ev) => {
    const needle = ev.target.value.toLowerCase();
    document.querySelectorAll('#club-table tbody tr').forEach((tr) => {
      tr.hidden = !tr.textContent.toLowerCase().includes(needle);
    });
  });
})();
