<?php
// Accès temporaire à la cartographie (scene.php) par QR code, sans mot de passe.
// Les Paramètres créent un jeton (valable SCENE_TOKEN_TTL pour être scanné). Le scan ouvre sur le téléphone
// une session « invité » limitée au plan de scène de ce compte et de ce spectacle (SCENE_GUEST_TTL).
// Seul le hash du jeton est stocké. À inclure après auth.php.

const SCENE_TOKEN_TTL = 1800;      // 30 min pour scanner
const SCENE_GUEST_TTL = 10800;     // 3 h de cartographie ensuite

function ensure_scene_tokens() {
    db()->exec('CREATE TABLE IF NOT EXISTS scene_tokens (
        hash TEXT PRIMARY KEY,
        account_id TEXT NOT NULL,
        show_id TEXT NOT NULL,
        expires INTEGER NOT NULL
    )');
}

function scene_token_create($aid, $sid) {
    ensure_scene_tokens();
    $st = db()->prepare('DELETE FROM scene_tokens WHERE expires < ?');
    $st->bindValue(1, time(), SQLITE3_INTEGER);
    $st->execute();
    $token = bin2hex(random_bytes(16));
    $exp = time() + SCENE_TOKEN_TTL;
    $st = db()->prepare('INSERT INTO scene_tokens (hash, account_id, show_id, expires) VALUES (?,?,?,?)');
    $st->bindValue(1, hash('sha256', $token), SQLITE3_TEXT);
    $st->bindValue(2, $aid, SQLITE3_TEXT);
    $st->bindValue(3, $sid, SQLITE3_TEXT);
    $st->bindValue(4, $exp, SQLITE3_INTEGER);
    $st->execute();
    return [$token, $exp];
}

function scene_account_active($aid) {
    $st = db()->prepare('SELECT status FROM accounts WHERE id = ?');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $r = $st->execute()->fetchArray(SQLITE3_ASSOC);
    return $r && $r['status'] === 'active';
}

// Jeton scanné → session invité. Faux si inconnu, expiré ou compte inactif.
function scene_token_redeem($token) {
    if (!is_string($token) || !preg_match('/^[0-9a-f]{32}$/', $token)) return false;
    ensure_scene_tokens();
    $st = db()->prepare('SELECT account_id, show_id FROM scene_tokens WHERE hash = ? AND expires >= ?');
    $st->bindValue(1, hash('sha256', $token), SQLITE3_TEXT);
    $st->bindValue(2, time(), SQLITE3_INTEGER);
    $r = $st->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$r || !scene_account_active($r['account_id'])) return false;
    session_regenerate_id(true);
    $_SESSION['scene_guest'] = ['aid' => $r['account_id'], 'sid' => $r['show_id'], 'until' => time() + SCENE_GUEST_TTL];
    return true;
}

// Session invité valide (ou null)
function scene_guest() {
    $g = $_SESSION['scene_guest'] ?? null;
    if (!is_array($g) || ($g['until'] ?? 0) < time() || !scene_account_active($g['aid'])) return null;
    return $g;
}

// Mode invité pour la requête en cours : account_id() et current_show_id() suivent le QR code
function scene_enter_guest($g) { $GLOBALS['SCENE_GUEST'] = $g; }
