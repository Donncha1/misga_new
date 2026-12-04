<?php
// Admin: list of contacts (people) with a popup form to add, edit and delete them.
require __DIR__ . '/auth.php';
admin_gate();

$contacts = db()->query(
    'SELECT ct.id, ct.name, ct.phones, ct.email, ct.ghin,
            (SELECT COUNT(*) FROM clubs cl
              WHERE cl.misga_rep_id = ct.id OR cl.assistant_rep_id = ct.id OR cl.general_manager_id = ct.id)
          + (SELECT COUNT(*) FROM club_other_contacts o WHERE o.contact_id = ct.id) AS roles
       FROM contacts ct ORDER BY ct.name'
)->fetchAll();

page_header('Manage contacts');
?>
<div id="admin" data-csrf="<?= h(csrf_token()) ?>">

<?php admin_bar('Manage contacts', 'contacts'); ?>

<div class="admin-tools">
  <input type="search" id="filter" placeholder="Filter contacts…" aria-label="Filter contacts">
  <button type="button" class="btn primary" id="btn-add">+ Add contact</button>
</div>

<table class="admin-table" id="contact-table">
  <thead><tr><th>Name</th><th>Phone(s)</th><th>Email</th><th>GHIN</th><th>Club roles</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($contacts as $c): ?>
    <tr>
      <td><?= h($c['name']) ?></td>
      <td><?= h($c['phones']) ?></td>
      <td><?= h($c['email']) ?></td>
      <td><?= h($c['ghin']) ?></td>
      <td><?= (int)$c['roles'] ?></td>
      <td class="actions">
        <button type="button" class="btn" data-edit="<?= (int)$c['id'] ?>">Edit</button>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="muted"><?= count($contacts) ?> contacts</p>

<dialog id="contact-dialog" class="narrow">
  <form id="contact-form" autocomplete="off">
    <header class="dlg-head">
      <h2 id="dlg-title">Edit contact</h2>
      <button type="button" class="btn" id="btn-close" aria-label="Close">✕</button>
    </header>

    <div class="dlg-body">
      <label>Name * <input name="name" maxlength="200" required></label>
      <label>Phone(s) <input name="phones" maxlength="255" placeholder="410-555-1212; 410-555-3434 (C)">
        <small>Separate several numbers with a semicolon.</small></label>
      <label>Email <input name="email" type="email" maxlength="255"></label>
      <label>GHIN <input name="ghin" inputmode="numeric" maxlength="20" placeholder="digits only"></label>

      <div id="usage" hidden>
        <h4>Used by</h4>
        <ul id="usage-list"></ul>
        <p class="muted">Changes here apply to every club listed.</p>
      </div>
    </div>

    <footer class="dlg-foot">
      <span id="form-msg" class="msg" role="alert"></span>
      <button type="button" class="btn danger" id="btn-delete" hidden>Delete contact</button>
      <button type="button" class="btn" id="btn-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="btn-save">Save</button>
    </footer>
  </form>
</dialog>

</div>
<script src="admin_contacts.js"></script>
<?php page_footer(); ?>
