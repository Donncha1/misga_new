(() => {
  'use strict';

  const csrf = document.getElementById('admin').dataset.csrf;
  const dlg = document.getElementById('contact-dialog');
  const form = document.getElementById('contact-form');
  const msg = document.getElementById('form-msg');
  const delBtn = document.getElementById('btn-delete');
  const saveBtn = document.getElementById('btn-save');
  const usageBox = document.getElementById('usage');
  const usageList = document.getElementById('usage-list');

  const FIELDS = ['name', 'phones', 'email', 'ghin'];
  let contactId = 0;
  let usage = [];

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

  const describe = (u) => u.club + ' (' + u.role + ')';

  async function openContact(id) {
    form.reset();
    setMsg('');
    contactId = id;
    usage = [];
    usageList.replaceChildren();
    usageBox.hidden = true;
    delBtn.hidden = !id;
    document.getElementById('dlg-title').textContent = id ? 'Edit contact' : 'Add contact';

    if (id) {
      try {
        const d = await api('contact_get', null, '&id=' + id);
        FIELDS.forEach((f) => (form.elements[f].value = d.contact[f] ?? ''));
        usage = d.usage;
        usage.forEach((u) => {
          const li = document.createElement('li');
          li.textContent = describe(u);
          usageList.append(li);
        });
        usageBox.hidden = usage.length === 0;
      } catch (e) {
        alert(e.message);
        return;
      }
    }
    dlg.showModal();
    form.elements.name.focus();
  }

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const payload = { id: contactId };
    FIELDS.forEach((f) => (payload[f] = form.elements[f].value));
    saveBtn.disabled = true;
    setMsg('Saving…', false);
    try {
      await api('contact_save', payload);
      location.reload();
    } catch (e) {
      setMsg(e.message);
      saveBtn.disabled = false;
    }
  });

  delBtn.addEventListener('click', async () => {
    const name = form.elements.name.value || 'this contact';
    let text = 'Delete "' + name + '"?';
    if (usage.length) {
      text += '\n\nThey will be removed from: ' + usage.map(describe).join(', ') +
        '.\nThose clubs keep their other details.';
    }
    text += '\n\nThis cannot be undone.';
    if (!confirm(text)) return;
    delBtn.disabled = true;
    try {
      await api('contact_delete', { id: contactId });
      location.reload();
    } catch (e) {
      setMsg(e.message);
      delBtn.disabled = false;
    }
  });

  document.getElementById('btn-add').addEventListener('click', () => openContact(0));
  document.getElementById('btn-cancel').addEventListener('click', () => dlg.close());
  document.getElementById('btn-close').addEventListener('click', () => dlg.close());
  dlg.addEventListener('close', () => { saveBtn.disabled = false; delBtn.disabled = false; });

  document.getElementById('contact-table').addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-edit]');
    if (b) openContact(Number(b.dataset.edit));
  });

  document.getElementById('filter').addEventListener('input', (ev) => {
    const needle = ev.target.value.toLowerCase();
    document.querySelectorAll('#contact-table tbody tr').forEach((tr) => {
      tr.hidden = !tr.textContent.toLowerCase().includes(needle);
    });
  });
})();
