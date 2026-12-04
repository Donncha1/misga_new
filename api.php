<?php
// JSON endpoint behind the admin popup:
//   GET  api.php?action=get&id=N          one club with its contacts and directions
//   POST api.php?action=save              add (id = 0) or update a club
//   POST api.php?action=delete            delete a club
//   GET  api.php?action=contact_get&id=N  one contact and the clubs that use them
//   POST api.php?action=contact_save      add (id = 0) or update a contact
//   POST api.php?action=contact_delete    delete a contact
require __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// form key => clubs column that points at contacts.id
const SLOTS = [
    'misga_rep'       => 'misga_rep_id',
    'assistant_rep'   => 'assistant_rep_id',
    'general_manager' => 'general_manager_id',
];

function out(array $data, int $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Trim; an empty value becomes null; cap the length. */
function s($v, int $max = 65535): ?string
{
    if ($v === null || is_array($v)) {
        return null;
    }
    $v = trim((string)$v);
    return $v === '' ? null : mb_substr($v, 0, $max);
}

function url_or_null($v, string $label, int $max = 500): ?string
{
    $v = s($v, $max);
    if ($v !== null && !preg_match('~^https?://~i', $v)) {
        throw new InvalidArgumentException("$label must start with http:// or https://");
    }
    return $v;
}

/** How many OTHER clubs use this contact? */
function shared_count(PDO $pdo, int $contactId, int $clubId): int
{
    $st = $pdo->prepare(
        'SELECT (SELECT COUNT(*) FROM clubs
                  WHERE id <> ? AND (misga_rep_id = ? OR assistant_rep_id = ? OR general_manager_id = ?))
              + (SELECT COUNT(*) FROM club_other_contacts WHERE club_id <> ? AND contact_id = ?)'
    );
    $st->execute([$clubId, $contactId, $contactId, $contactId, $clubId, $contactId]);
    return (int)$st->fetchColumn();
}

/** Validate one person's fields. Returns null when every field is blank. */
function clean_contact(array $c): ?array
{
    $name   = s($c['name'] ?? null, 200);
    $phones = s($c['phones'] ?? null, 255);
    $email  = s($c['email'] ?? null, 255);
    $ghin   = s($c['ghin'] ?? null, 20);

    if ($name === null && $phones === null && $email === null && $ghin === null) {
        return null;
    }
    if ($name === null) {
        throw new InvalidArgumentException('A contact with a phone number, email or GHIN needs a name.');
    }
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException("\"$email\" is not a valid email address.");
    }
    if ($ghin !== null && !preg_match('/^\d{5,10}$/', $ghin)) {
        throw new InvalidArgumentException('GHIN should be digits only (usually 7 or 8 of them).');
    }
    return [$name, $phones, $email, $ghin];
}

/**
 * Create or update one person (from a club form) and return their id, or null when
 * every field is blank. With "detach" set, always creates a new person so other
 * clubs are left alone.
 */
function save_contact(PDO $pdo, array $c): ?int
{
    $clean = clean_contact($c);
    if ($clean === null) {
        return null;
    }
    $id = (int)($c['id'] ?? 0);
    if ($id > 0 && empty($c['detach'])) {
        $st = $pdo->prepare('SELECT 1 FROM contacts WHERE id = ?');
        $st->execute([$id]);
        if ($st->fetchColumn()) {
            $pdo->prepare('UPDATE contacts SET name = ?, phones = ?, email = ?, ghin = ? WHERE id = ?')
                ->execute([...$clean, $id]);
            return $id;
        }
    }
    $pdo->prepare('INSERT INTO contacts (name, phones, email, ghin) VALUES (?, ?, ?, ?)')->execute($clean);
    return (int)$pdo->lastInsertId();
}

/** Ids of everyone currently linked to a club (set roles + extra roles). */
function club_contact_ids(PDO $pdo, int $clubId): array
{
    $st = $pdo->prepare('SELECT misga_rep_id, assistant_rep_id, general_manager_id FROM clubs WHERE id = ?');
    $st->execute([$clubId]);
    $ids = array_filter(array_values($st->fetch() ?: []));
    $st = $pdo->prepare('SELECT contact_id FROM club_other_contacts WHERE club_id = ?');
    $st->execute([$clubId]);
    return array_map('intval', array_merge($ids, $st->fetchAll(PDO::FETCH_COLUMN)));
}

/**
 * Delete those of $ids that no club refers to any more. Only people who just lost
 * a link are considered, so contacts created on the Contacts page survive.
 */
function delete_orphan_contacts(PDO $pdo, array $ids): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return;
    }
    $marks = implode(', ', array_fill(0, count($ids), '?'));
    $pdo->prepare(
        "DELETE FROM contacts WHERE id IN ($marks)
           AND NOT EXISTS (SELECT 1 FROM clubs cl WHERE cl.misga_rep_id = contacts.id
                              OR cl.assistant_rep_id = contacts.id OR cl.general_manager_id = contacts.id)
           AND NOT EXISTS (SELECT 1 FROM club_other_contacts o WHERE o.contact_id = contacts.id)"
    )->execute($ids);
}

function do_get(PDO $pdo): void
{
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM clubs WHERE id = ?');
    $st->execute([$id]);
    $club = $st->fetch();
    if (!$club) {
        out(['error' => 'Club not found.'], 404);
    }
    unset($club['extras']); // not editable here; left untouched on save

    $person = $pdo->prepare('SELECT id, name, phones, email, ghin FROM contacts WHERE id = ?');
    $contacts = [];
    foreach (SLOTS as $key => $col) {
        $contacts[$key] = null;
        if ($club[$col]) {
            $person->execute([$club[$col]]);
            if ($p = $person->fetch()) {
                $p['shared'] = shared_count($pdo, (int)$p['id'], $id);
                $contacts[$key] = $p;
            }
        }
    }

    $st = $pdo->prepare(
        'SELECT o.role, c.id, c.name, c.phones, c.email, c.ghin
           FROM club_other_contacts o JOIN contacts c ON c.id = o.contact_id
          WHERE o.club_id = ? ORDER BY o.id'
    );
    $st->execute([$id]);
    $others = $st->fetchAll();
    foreach ($others as &$o) {
        $o['shared'] = shared_count($pdo, (int)$o['id'], $id);
    }
    unset($o);

    $st = $pdo->prepare('SELECT route_from, directions FROM club_directions WHERE club_id = ? ORDER BY sort_order');
    $st->execute([$id]);

    out(['club' => $club, 'contacts' => $contacts, 'others' => $others, 'directions' => $st->fetchAll()]);
}

function do_save(PDO $pdo, array $d): void
{
    $id = (int)($d['id'] ?? 0);
    $c  = is_array($d['club'] ?? null) ? $d['club'] : [];

    $name = s($c['name'] ?? null, 200);
    if ($name === null) {
        throw new InvalidArgumentException('Club name is required.');
    }
    $slug = strtolower((string)s($c['slug'] ?? null, 100));
    if ($slug === '') {
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '', $name));
    }
    if (!preg_match('/^[a-z0-9_-]{1,100}$/', $slug)) {
        throw new InvalidArgumentException('Slug may only contain letters, numbers, - and _.');
    }
    $state = s($c['state'] ?? null, 2);
    if ($state !== null) {
        $state = strtoupper($state);
        if (!preg_match('/^[A-Z]{2}$/', $state)) {
            throw new InvalidArgumentException('State must be a two-letter code, e.g. MD.');
        }
    }
    $zip = s($c['zip'] ?? null, 10);
    if ($zip !== null && !preg_match('/^\d{5}(-\d{4})?$/', $zip)) {
        throw new InvalidArgumentException('Zip must look like 21773 or 21773-1234.');
    }
    $amount = s($c['cost_amount'] ?? null, 12);
    if ($amount !== null) {
        $amount = str_replace([',', '$'], '', $amount);
        if (!is_numeric($amount) || $amount < 0 || $amount > 999999.99) {
            throw new InvalidArgumentException('Cost must be a number, e.g. 79 or 79.50.');
        }
        $amount = number_format((float)$amount, 2, '.', '');
    }

    $contacts = is_array($d['contacts'] ?? null) ? $d['contacts'] : [];
    $others   = is_array($d['others'] ?? null) ? $d['others'] : [];
    $dirs     = is_array($d['directions'] ?? null) ? $d['directions'] : [];

    $before = [];
    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $st = $pdo->prepare('SELECT 1 FROM clubs WHERE id = ?');
            $st->execute([$id]);
            if (!$st->fetchColumn()) {
                throw new InvalidArgumentException('That club no longer exists.');
            }
        }
        $before = $id > 0 ? club_contact_ids($pdo, $id) : [];

        $vals = [
            'slug'               => $slug,
            'name'               => $name,
            'street'             => s($c['street'] ?? null, 200),
            'city'               => s($c['city'] ?? null, 100),
            'state'              => $state,
            'zip'                => $zip,
            'website_url'        => url_or_null($c['website_url'] ?? null, 'Website'),
            'image_url'          => url_or_null($c['image_url'] ?? null, 'Image URL'),
            'map_embed_url'      => url_or_null($c['map_embed_url'] ?? null, 'Map URL', 2000),
            'pro_shop_phone'     => s($c['pro_shop_phone'] ?? null, 100),
            'cost_label'         => s($c['cost_label'] ?? null, 100),
            'cost_amount'        => $amount,
            'payment'            => s($c['payment'] ?? null, 255),
            'cost_notes'         => s($c['cost_notes'] ?? null),
            'directions_notes'   => s($c['directions_notes'] ?? null),
            'notes'              => s($c['notes'] ?? null),
        ];
        foreach (SLOTS as $key => $col) {
            $p = $contacts[$key] ?? [];
            $vals[$col] = save_contact($pdo, is_array($p) ? $p : []);
        }

        $cols = array_keys($vals);
        if ($id > 0) {
            $set = implode(', ', array_map(fn($col) => "$col = ?", $cols));
            $pdo->prepare("UPDATE clubs SET $set WHERE id = ?")->execute([...array_values($vals), $id]);
        } else {
            $marks = implode(', ', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO clubs (' . implode(', ', $cols) . ") VALUES ($marks)")
                ->execute(array_values($vals));
            $id = (int)$pdo->lastInsertId();
        }

        // extra roles (Head Pro, ...)
        $pdo->prepare('DELETE FROM club_other_contacts WHERE club_id = ?')->execute([$id]);
        $ins = $pdo->prepare('INSERT INTO club_other_contacts (club_id, contact_id, role) VALUES (?, ?, ?)');
        foreach ($others as $o) {
            if (!is_array($o)) {
                continue;
            }
            $cid = save_contact($pdo, $o);
            if ($cid !== null) {
                $ins->execute([$id, $cid, s($o['role'] ?? null, 100) ?? 'Contact']);
            }
        }

        // directions, in the order shown
        $pdo->prepare('DELETE FROM club_directions WHERE club_id = ?')->execute([$id]);
        $ins = $pdo->prepare(
            'INSERT INTO club_directions (club_id, sort_order, route_from, directions) VALUES (?, ?, ?, ?)'
        );
        $n = 0;
        foreach ($dirs as $dr) {
            if (!is_array($dr)) {
                continue;
            }
            $from = s($dr['route_from'] ?? null, 200);
            $text = s($dr['directions'] ?? null);
            if ($from === null && $text === null) {
                continue;
            }
            $ins->execute([$id, min(++$n, 255), $from, $text]);
        }

        delete_orphan_contacts($pdo, $before);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    out(['ok' => true, 'id' => $id]);
}

function do_delete(PDO $pdo, array $d): void
{
    $id = (int)($d['id'] ?? 0);
    $pdo->beginTransaction();
    try {
        $before = club_contact_ids($pdo, $id);
        $pdo->prepare('DELETE FROM clubs WHERE id = ?')->execute([$id]); // directions + extra roles cascade
        delete_orphan_contacts($pdo, $before);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    out(['ok' => true]);
}

/** Every club role a person holds: [['club_id' =>, 'club' =>, 'role' =>], ...]. */
function contact_usage(PDO $pdo, int $id): array
{
    $st = $pdo->prepare(
        "SELECT id AS club_id, name AS club, 'MISGA Rep' AS role FROM clubs WHERE misga_rep_id = ?
         UNION ALL SELECT id, name, 'Assistant Rep' FROM clubs WHERE assistant_rep_id = ?
         UNION ALL SELECT id, name, 'General Manager' FROM clubs WHERE general_manager_id = ?
         UNION ALL SELECT cl.id, cl.name, o.role FROM club_other_contacts o
                     JOIN clubs cl ON cl.id = o.club_id WHERE o.contact_id = ?
         ORDER BY club, role"
    );
    $st->execute([$id, $id, $id, $id]);
    return $st->fetchAll();
}

function do_contact_get(PDO $pdo): void
{
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare('SELECT id, name, phones, email, ghin FROM contacts WHERE id = ?');
    $st->execute([$id]);
    $contact = $st->fetch();
    if (!$contact) {
        out(['error' => 'Contact not found.'], 404);
    }
    out(['contact' => $contact, 'usage' => contact_usage($pdo, $id)]);
}

function do_contact_save(PDO $pdo, array $d): void
{
    $clean = clean_contact($d);
    if ($clean === null || $clean[0] === null) {
        throw new InvalidArgumentException('Name is required.');
    }
    $id = (int)($d['id'] ?? 0);
    if ($id > 0) {
        $st = $pdo->prepare('SELECT 1 FROM contacts WHERE id = ?');
        $st->execute([$id]);
        if (!$st->fetchColumn()) {
            throw new InvalidArgumentException('That contact no longer exists.');
        }
        $pdo->prepare('UPDATE contacts SET name = ?, phones = ?, email = ?, ghin = ? WHERE id = ?')
            ->execute([...$clean, $id]);
    } else {
        $pdo->prepare('INSERT INTO contacts (name, phones, email, ghin) VALUES (?, ?, ?, ?)')->execute($clean);
        $id = (int)$pdo->lastInsertId();
    }
    out(['ok' => true, 'id' => $id]);
}

/** Clubs that used this person lose the link (set roles become empty, extra roles are removed). */
function do_contact_delete(PDO $pdo, array $d): void
{
    $pdo->prepare('DELETE FROM contacts WHERE id = ?')->execute([(int)($d['id'] ?? 0)]);
    out(['ok' => true]);
}

// ---------------------------------------------------------------------------
if (!is_admin()) {
    out(['error' => 'Your session has ended. Reload the page and sign in again.'], 401);
}

$action = $_GET['action'] ?? '';
try {
    $pdo = db();
    if ($action === 'get') {
        do_get($pdo);
    } elseif ($action === 'contact_get') {
        do_contact_get($pdo);
    } elseif (in_array($action, ['save', 'delete', 'contact_save', 'contact_delete'], true)) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            out(['error' => 'POST required.'], 405);
        }
        if (!csrf_ok()) {
            out(['error' => 'Security token expired. Reload the page and try again.'], 403);
        }
        $data = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($data)) {
            out(['error' => 'Bad request.'], 400);
        }
        match ($action) {
            'save'           => do_save($pdo, $data),
            'delete'         => do_delete($pdo, $data),
            'contact_save'   => do_contact_save($pdo, $data),
            'contact_delete' => do_contact_delete($pdo, $data),
        };
    } else {
        out(['error' => 'Unknown action.'], 400);
    }
} catch (InvalidArgumentException $e) {
    out(['error' => $e->getMessage()], 422);
} catch (PDOException $e) {
    if ((int)($e->errorInfo[1] ?? 0) === 1062) {
        out(['error' => 'That slug is already used by another club.'], 409);
    }
    error_log($e->getMessage());
    out(['error' => 'Database error. See the server log for details.'], 500);
}
