<?php
// Admin: list of clubs with a popup form to add, edit and delete them.
require __DIR__ . '/auth.php';

admin_gate();

$clubs = db()->query('SELECT id, slug, name, city, state FROM clubs ORDER BY name')->fetchAll();

page_header('Manage clubs');
?>
<div id="admin" data-csrf="<?= h(csrf_token()) ?>">

<?php admin_bar('Manage clubs', 'clubs'); ?>

<div class="admin-tools">
  <input type="search" id="filter" placeholder="Filter clubs…" aria-label="Filter clubs">
  <button type="button" class="btn primary" id="btn-add">+ Add club</button>
</div>

<table class="admin-table" id="club-table">
  <thead><tr><th>Club</th><th>Location</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($clubs as $c): ?>
    <tr>
      <td><?= h($c['name']) ?></td>
      <td><?= h(trim($c['city'] . ', ' . $c['state'], ', ')) ?></td>
      <td class="actions">
        <a class="btn" href="club.php?slug=<?= urlencode($c['slug']) ?>">View</a>
        <button type="button" class="btn" data-edit="<?= (int)$c['id'] ?>">Edit</button>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="muted"><?= count($clubs) ?> clubs</p>

<dialog id="club-dialog">
  <form id="club-form" autocomplete="off">
    <header class="dlg-head">
      <h2 id="dlg-title">Edit club</h2>
      <button type="button" class="btn" id="btn-close" aria-label="Close">✕</button>
    </header>

    <div class="dlg-body">
      <fieldset>
        <legend>Club</legend>
        <label>Name * <input name="name" maxlength="200" required></label>
        <label>Page slug <input name="slug" maxlength="100" placeholder="auto from name, e.g. bayhills">
          <small>Used in the page address: club.php?slug=…</small></label>
        <label>Street <input name="street" maxlength="200"></label>
        <div class="grid3">
          <label>City <input name="city" maxlength="100"></label>
          <label>State <input name="state" maxlength="2" placeholder="MD"></label>
          <label>Zip <input name="zip" maxlength="10"></label>
        </div>
      </fieldset>

      <fieldset>
        <legend>Links</legend>
        <label>Club website <input name="website_url" type="url" maxlength="500" placeholder="https://"></label>
        <label>Photo URL <input name="image_url" type="url" maxlength="500" placeholder="https://"></label>
        <label>Google Maps embed URL <input name="map_embed_url" type="url" maxlength="2000" placeholder="https://www.google.com/maps/embed?…"></label>
      </fieldset>

      <fieldset>
        <legend>Cost &amp; pro shop</legend>
        <div class="grid3">
          <label>Cost label <input name="cost_label" maxlength="100" placeholder="MISGA Mixer"></label>
          <label>Amount ($) <input name="cost_amount" inputmode="decimal" maxlength="12" placeholder="79"></label>
          <label>Pro shop phone <input name="pro_shop_phone" maxlength="100"></label>
        </div>
        <label>Payment <input name="payment" maxlength="255" placeholder="Cash or Credit Card"></label>
        <label>Cost notes <textarea name="cost_notes" rows="2"></textarea></label>
      </fieldset>

      <fieldset>
        <legend>Contacts</legend>
        <div id="slots"></div>
        <h4>Other roles</h4>
        <div id="others"></div>
        <button type="button" class="btn" id="add-other">+ Add another contact</button>
      </fieldset>

      <fieldset>
        <legend>Directions</legend>
        <div id="dirs"></div>
        <button type="button" class="btn" id="add-dir">+ Add directions</button>
        <label>Notes after the directions <textarea name="directions_notes" rows="2"></textarea></label>
      </fieldset>

      <fieldset>
        <legend>Club notes</legend>
        <label>One note per line <textarea name="notes" rows="3"></textarea></label>
      </fieldset>
    </div>

    <footer class="dlg-foot">
      <span id="form-msg" class="msg" role="alert"></span>
      <button type="button" class="btn danger" id="btn-delete" hidden>Delete club</button>
      <button type="button" class="btn" id="btn-cancel">Cancel</button>
      <button type="submit" class="btn primary" id="btn-save">Save</button>
    </footer>
  </form>
</dialog>

<template id="tpl-person">
  <div class="person">
    <input type="hidden" class="c-id">
    <label class="role-only" hidden>Role <input class="c-role" maxlength="100" placeholder="Head Pro"></label>
    <div class="grid4">
      <label>Name <input class="c-name" maxlength="200"></label>
      <label>Phone(s) <input class="c-phones" maxlength="255" placeholder="410-555-1212; 410-555-3434 (C)"></label>
      <label>Email <input class="c-email" type="email" maxlength="255"></label>
      <label>GHIN <input class="c-ghin" inputmode="numeric" maxlength="20"></label>
    </div>
    <label class="detach-wrap" hidden><input type="checkbox" class="c-detach"> <span class="c-shared-text"></span></label>
    <button type="button" class="btn rm role-only" hidden>Remove</button>
  </div>
</template>

<template id="tpl-dir">
  <div class="dir">
    <label>From <input class="d-from" maxlength="200" placeholder="From Baltimore, MD"></label>
    <label>Directions (one step per line) <textarea class="d-text" rows="4"></textarea></label>
    <button type="button" class="btn rm">Remove</button>
  </div>
</template>

</div>
<script src="admin.js"></script>
<?php page_footer(); ?>
