<?php
require __DIR__ . '/auth.php';
require_once __DIR__ . '/shows_lib.php';
require_login_api();
// Spectacles du compte.
//   GET                                     → { active, shows:[…] }
//   POST {action:'create', name, date, venue, from}   nouveau spectacle (vide, ou copie de « from »)
//   POST {action:'update', id, name, date, venue, notes}
//   POST {action:'programme', id, items:[{cat, duree, theme, note}]}
//   POST {action:'activate', id}
//   POST {action:'delete', id}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$db = db();
$aid = account_id();
$active = current_show_id();

function fail($code, $msg) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }
function out($d) { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
$str = fn($v, $max) => is_string($v) ? mb_substr(trim($v), 0, $max) : '';
$date = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';

function count_rows($table, $aid, $sid) {
    $st = db()->prepare("SELECT COUNT(*) FROM $table WHERE account_id = ? AND show_id = ?");
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $st->bindValue(2, $sid, SQLITE3_TEXT);
    return (int)$st->execute()->fetchArray(SQLITE3_NUM)[0];
}

function list_shows($aid) {
    $st = db()->prepare('SELECT * FROM shows WHERE account_id = ? ORDER BY CASE WHEN show_date = \'\' THEN 1 ELSE 0 END, show_date, created_at');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $res = $st->execute();
    $out = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        $out[] = [
            'id' => $r['id'], 'name' => $r['name'], 'date' => $r['show_date'], 'venue' => $r['venue'], 'notes' => $r['notes'],
            'programme' => json_decode($r['programme'], true) ?: [],
            'fixtures' => count_rows('fixtures', $aid, $r['id']),
            'sequences' => count_rows('sequences', $aid, $r['id']),
            'mapped' => account_setting('stage_map:' . $r['id']) !== '',
        ];
    }
    return $out;
}

function need_show($id, $aid) {
    if (!is_string($id) || !show_exists($id, $aid)) fail(404, 'Spectacle introuvable');
    return $id;
}

// Copie projecteurs, séquences, plan de scène et programme d'un spectacle dans un autre.
// Les projecteurs changent d'identifiant : séquences et plan suivent.
function copy_show($aid, $from, $to) {
    $db = db();
    $map = [];
    $st = $db->prepare('SELECT * FROM fixtures WHERE account_id = ? AND show_id = ?');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $st->bindValue(2, $from, SQLITE3_TEXT);
    $res = $st->execute();
    $ins = $db->prepare('INSERT INTO fixtures (id, name, address, type, position, account_id, show_id) VALUES (?,?,?,?,?,?,?)');
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        $map[$r['id']] = $nid = uniqid() . bin2hex(random_bytes(2));
        $ins->reset();
        foreach ([$nid, $r['name'], (int)$r['address'], $r['type'], (int)$r['position'], $aid, $to] as $i => $v) {
            $ins->bindValue($i + 1, $v, is_int($v) ? SQLITE3_INTEGER : SQLITE3_TEXT);
        }
        $ins->execute();
    }
    $st = $db->prepare('SELECT * FROM sequences WHERE account_id = ? AND show_id = ?');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $st->bindValue(2, $from, SQLITE3_TEXT);
    $res = $st->execute();
    $ins = $db->prepare('INSERT INTO sequences (id, name, trigger_on, is_loop, steps, position, account_id, show_id) VALUES (?,?,?,?,?,?,?,?)');
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        $steps = json_decode($r['steps'], true) ?: [];
        foreach ($steps as &$s) if (isset($s['target'], $map[$s['target']])) $s['target'] = $map[$s['target']];
        unset($s);
        $ins->reset();
        foreach ([uniqid() . bin2hex(random_bytes(2)), $r['name'], $r['trigger_on'], (int)$r['is_loop'],
                  json_encode($steps, JSON_UNESCAPED_UNICODE), (int)$r['position'], $aid, $to] as $i => $v) {
            $ins->bindValue($i + 1, $v, is_int($v) ? SQLITE3_INTEGER : SQLITE3_TEXT);
        }
        $ins->execute();
    }
    $sm = json_decode(account_setting('stage_map:' . $from), true);
    if (is_array($sm) && isset($sm['fixtures'])) {
        $nf = [];
        foreach ($sm['fixtures'] as $id => $f) if (isset($map[$id])) $nf[$map[$id]] = $f;
        $sm['fixtures'] = $nf;
        set_account_setting('stage_map:' . $to, json_encode($sm, JSON_UNESCAPED_UNICODE));
        if (is_file(show_photo_file($aid, $from))) copy(show_photo_file($aid, $from), show_photo_file($aid, $to));
    }
    $st = $db->prepare('UPDATE shows SET programme = (SELECT programme FROM shows WHERE id = ? AND account_id = ?) WHERE id = ? AND account_id = ?');
    foreach ([$from, $aid, $to, $aid] as $i => $v) $st->bindValue($i + 1, $v, SQLITE3_TEXT);
    $st->execute();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close();
    out(['active' => $active, 'shows' => list_shows($aid)]);
}

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$action = $input['action'] ?? '';

if ($action === 'create') {
    $name = $str($input['name'] ?? '', 80);
    if ($name === '') fail(400, 'Nom manquant');
    $from = (string)($input['from'] ?? '');
    if ($from !== '') need_show($from, $aid);
    $db->exec('BEGIN');
    $id = create_show($aid, $name, $date($input['date'] ?? ''), $str($input['venue'] ?? '', 80));
    if ($from !== '') copy_show($aid, $from, $id);
    $db->exec('COMMIT');
    out(['id' => $id, 'active' => $active, 'shows' => list_shows($aid)]);
}

if ($action === 'update') {
    $id = need_show($input['id'] ?? '', $aid);
    $name = $str($input['name'] ?? '', 80);
    if ($name === '') fail(400, 'Nom manquant');
    $st = $db->prepare('UPDATE shows SET name = ?, show_date = ?, venue = ?, notes = ? WHERE id = ? AND account_id = ?');
    foreach ([$name, $date($input['date'] ?? ''), $str($input['venue'] ?? '', 80), $str($input['notes'] ?? '', 2000), $id, $aid] as $i => $v) {
        $st->bindValue($i + 1, $v, SQLITE3_TEXT);
    }
    $st->execute();
    out(['active' => $active, 'shows' => list_shows($aid)]);
}

if ($action === 'programme') {
    $id = need_show($input['id'] ?? '', $aid);
    // Catégories du compte (le programme ne peut citer qu'elles)
    $st = $db->prepare('SELECT id FROM categories WHERE account_id = ?');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $res = $st->execute();
    $cats = [];
    while ($r = $res->fetchArray(SQLITE3_NUM)) $cats[$r[0]] = true;
    $items = [];
    foreach (array_slice((array)($input['items'] ?? []), 0, 80) as $it) {
        if (!is_array($it) || !isset($cats[(string)($it['cat'] ?? '')])) continue;
        $d = (int)($it['duree'] ?? 0);
        $items[] = ['cat' => (string)$it['cat'], 'duree' => max(0, min(3600, $d)),
                    'theme' => $str($it['theme'] ?? '', 160), 'note' => $str($it['note'] ?? '', 200)];
    }
    $st = $db->prepare('UPDATE shows SET programme = ? WHERE id = ? AND account_id = ?');
    $st->bindValue(1, json_encode($items, JSON_UNESCAPED_UNICODE), SQLITE3_TEXT);
    $st->bindValue(2, $id, SQLITE3_TEXT);
    $st->bindValue(3, $aid, SQLITE3_TEXT);
    $st->execute();
    out(['active' => $active, 'shows' => list_shows($aid)]);
}

if ($action === 'activate') {
    $id = need_show($input['id'] ?? '', $aid);
    set_account_setting('active_show', $id);
    out(['active' => $id, 'shows' => list_shows($aid)]);
}

if ($action === 'delete') {
    $id = need_show($input['id'] ?? '', $aid);
    $all = list_shows($aid);
    if (count($all) < 2) fail(400, 'Impossible de supprimer le seul spectacle');
    $db->exec('BEGIN');
    foreach (['fixtures', 'sequences'] as $t) {
        $st = $db->prepare("DELETE FROM $t WHERE account_id = ? AND show_id = ?");
        $st->bindValue(1, $aid, SQLITE3_TEXT);
        $st->bindValue(2, $id, SQLITE3_TEXT);
        $st->execute();
    }
    $st = $db->prepare('DELETE FROM shows WHERE id = ? AND account_id = ?');
    $st->bindValue(1, $id, SQLITE3_TEXT);
    $st->bindValue(2, $aid, SQLITE3_TEXT);
    $st->execute();
    $db->exec('COMMIT');
    set_account_setting('stage_map:' . $id, '');
    if (is_file(show_photo_file($aid, $id))) unlink(show_photo_file($aid, $id));
    if ($id === $active) {
        foreach ($all as $s) if ($s['id'] !== $id) { set_account_setting('active_show', $s['id']); $active = $s['id']; break; }
    }
    out(['active' => $active, 'shows' => list_shows($aid)]);
}

fail(400, 'Action inconnue');
