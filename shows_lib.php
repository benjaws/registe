<?php
// Spectacles : chaque spectacle a ses projecteurs, son plan de scène, ses séquences et son programme
// (ordre des catégories). Catégories, musiques et ambiances restent communes au compte.
// Le spectacle « actif » est celui que la régie et les Paramètres utilisent.
// À inclure après auth.php. Migration à la volée : les données existantes vont dans un premier spectacle.

require_once __DIR__ . '/settings_db.php';
require_once __DIR__ . '/sequences_db.php';

function ensure_shows() {
    static $done = false;
    if ($done) return;
    $done = true;
    $db = db();
    $db->exec('CREATE TABLE IF NOT EXISTS shows (
        id TEXT PRIMARY KEY,
        account_id TEXT NOT NULL,
        name TEXT NOT NULL,
        show_date TEXT NOT NULL DEFAULT \'\',
        venue TEXT NOT NULL DEFAULT \'\',
        notes TEXT NOT NULL DEFAULT \'\',
        programme TEXT NOT NULL DEFAULT \'[]\',   -- JSON [{cat, duree, theme, note}]
        created_at TEXT NOT NULL
    )');
    ensure_sequences_table();
    foreach (['fixtures', 'sequences'] as $t) {
        $cols = [];
        $res = $db->query("PRAGMA table_info($t)");
        while ($r = $res->fetchArray(SQLITE3_ASSOC)) $cols[] = $r['name'];
        if (!in_array('show_id', $cols, true)) $db->exec("ALTER TABLE $t ADD COLUMN show_id TEXT");
    }
}

function show_exists($id, $aid) {
    $st = db()->prepare('SELECT 1 FROM shows WHERE id = ? AND account_id = ?');
    $st->bindValue(1, $id, SQLITE3_TEXT);
    $st->bindValue(2, $aid, SQLITE3_TEXT);
    return (bool)$st->execute()->fetchArray();
}

function create_show($aid, $name, $date = '', $venue = '') {
    ensure_shows();
    $id = 'sh_' . bin2hex(random_bytes(6));
    $st = db()->prepare('INSERT INTO shows (id, account_id, name, show_date, venue, notes, programme, created_at) VALUES (?,?,?,?,?,\'\',\'[]\',?)');
    $st->bindValue(1, $id, SQLITE3_TEXT);
    $st->bindValue(2, $aid, SQLITE3_TEXT);
    $st->bindValue(3, $name, SQLITE3_TEXT);
    $st->bindValue(4, $date, SQLITE3_TEXT);
    $st->bindValue(5, $venue, SQLITE3_TEXT);
    $st->bindValue(6, date('c'), SQLITE3_TEXT);
    $st->execute();
    return $id;
}

// Spectacle actif du compte (créé au besoin, avec reprise des données d'avant les spectacles)
function current_show_id() {
    static $cache = null;
    if ($cache !== null) return $cache;
    ensure_shows();
    if (!empty($GLOBALS['SCENE_GUEST'])) return $cache = $GLOBALS['SCENE_GUEST']['sid'];   // spectacle du QR code
    $aid = account_id();
    $id = account_setting('active_show');
    if ($id && show_exists($id, $aid)) return $cache = $id;
    $st = db()->prepare('SELECT id FROM shows WHERE account_id = ? ORDER BY show_date DESC, created_at DESC LIMIT 1');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $row = $st->execute()->fetchArray(SQLITE3_ASSOC);
    if ($row) {
        $id = $row['id'];
    } else {
        $id = create_show($aid, 'Mon spectacle');
        foreach (['fixtures', 'sequences'] as $t) {
            $u = db()->prepare("UPDATE $t SET show_id = ? WHERE account_id = ? AND (show_id IS NULL OR show_id = '')");
            $u->bindValue(1, $id, SQLITE3_TEXT);
            $u->bindValue(2, $aid, SQLITE3_TEXT);
            $u->execute();
        }
        // Plan de scène d'avant les spectacles
        $old = account_setting('stage_map');
        if ($old !== '') {
            set_account_setting('stage_map:' . $id, $old);
            set_account_setting('stage_map', '');
            $p = __DIR__ . '/data/scene_' . $aid . '.jpg';
            if (is_file($p)) rename($p, show_photo_file($aid, $id));
        }
    }
    set_account_setting('active_show', $id);
    return $cache = $id;
}

function show_photo_file($aid, $showId) {
    return __DIR__ . '/data/scene_' . $aid . '_' . preg_replace('/[^a-zA-Z0-9_]/', '', $showId) . '.jpg';
}
