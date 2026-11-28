<?php
// Réglages par compte (clé → valeur), p. ex. la clé Gemini de l'Ambiance.
// Table créée à la volée pour les installations existantes.

function ensure_settings_table() {
    db()->exec('CREATE TABLE IF NOT EXISTS account_settings (
        account_id TEXT NOT NULL,
        name TEXT NOT NULL,
        value TEXT NOT NULL,
        updated_at TEXT,
        PRIMARY KEY (account_id, name)
    )');
}
function account_setting($name, $aid = null) {
    ensure_settings_table();
    $st = db()->prepare('SELECT value FROM account_settings WHERE account_id = ? AND name = ?');
    $st->bindValue(1, $aid ?? account_id(), SQLITE3_TEXT);
    $st->bindValue(2, $name, SQLITE3_TEXT);
    $row = $st->execute()->fetchArray(SQLITE3_ASSOC);
    return $row ? $row['value'] : '';
}
function set_account_setting($name, $value, $aid = null) {
    ensure_settings_table();
    if ($value === '' || $value === null) {
        $st = db()->prepare('DELETE FROM account_settings WHERE account_id = ? AND name = ?');
    } else {
        $st = db()->prepare('INSERT INTO account_settings (account_id, name, value, updated_at) VALUES (?, ?, ?, ?)
            ON CONFLICT(account_id, name) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at');
        $st->bindValue(3, $value, SQLITE3_TEXT);
        $st->bindValue(4, date('c'), SQLITE3_TEXT);
    }
    $st->bindValue(1, $aid ?? account_id(), SQLITE3_TEXT);
    $st->bindValue(2, $name, SQLITE3_TEXT);
    $st->execute();
}
