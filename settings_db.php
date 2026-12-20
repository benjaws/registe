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
// Réglages secrets : chiffrés en base (libsodium) avec REGISTE_SECRET_KEY du .env
// (64 caractères hexadécimaux, gérée dans Infisical). Jamais renvoyés au navigateur.
const SECRET_SETTINGS = ['gemini_api_key'];

function settings_master_key() {
    $hex = app_env('REGISTE_SECRET_KEY');
    return (strlen($hex) === 64 && ctype_xdigit($hex)) ? hex2bin($hex) : null;
}
function secret_encrypt($plain) {
    $k = settings_master_key();
    if (!$k) return null;
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return 'enc:v1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $k));
}
function secret_decrypt($stored) {
    if (strncmp($stored, 'enc:v1:', 7) !== 0) return $stored;   // ancienne valeur en clair
    $k = settings_master_key();
    $raw = base64_decode(substr($stored, 7), true);
    if (!$k || $raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
        substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $k);
    return $plain === false ? '' : $plain;
}

function account_setting($name, $aid = null) {
    ensure_settings_table();
    $st = db()->prepare('SELECT value FROM account_settings WHERE account_id = ? AND name = ?');
    $st->bindValue(1, $aid ?? account_id(), SQLITE3_TEXT);
    $st->bindValue(2, $name, SQLITE3_TEXT);
    $row = $st->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row) return '';
    if (!in_array($name, SECRET_SETTINGS, true)) return $row['value'];
    $plain = secret_decrypt($row['value']);
    // Valeur encore en clair et clé maître disponible : on la chiffre au passage
    if ($plain !== '' && strncmp($row['value'], 'enc:v1:', 7) !== 0 && settings_master_key()) {
        set_account_setting($name, $plain, $aid);
    }
    return $plain;
}
function set_account_setting($name, $value, $aid = null) {
    ensure_settings_table();
    if ($value === '' || $value === null) {
        $st = db()->prepare('DELETE FROM account_settings WHERE account_id = ? AND name = ?');
    } else {
        $st = db()->prepare('INSERT INTO account_settings (account_id, name, value, updated_at) VALUES (?, ?, ?, ?)
            ON CONFLICT(account_id, name) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at');
        if (in_array($name, SECRET_SETTINGS, true)) {
            $enc = secret_encrypt($value);
            if ($enc === null) error_log("Régiste : REGISTE_SECRET_KEY absente, $name stocké en clair");
            else $value = $enc;
        }
        $st->bindValue(3, $value, SQLITE3_TEXT);
        $st->bindValue(4, date('c'), SQLITE3_TEXT);
    }
    $st->bindValue(1, $aid ?? account_id(), SQLITE3_TEXT);
    $st->bindValue(2, $name, SQLITE3_TEXT);
    $st->execute();
}
