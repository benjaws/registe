<?php
// Socle d'authentification & sessions (multi-comptes)
if (session_status() === PHP_SESSION_NONE) {
    session_name('REGISTE');
    session_set_cookie_params(['lifetime' => 0, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function db() {
    static $db = null;
    if (!$db) {
        $db = new SQLite3(__DIR__ . '/data/impro.sqlite');
        $db->busyTimeout(4000);
        ensure_account_activity_columns($db);
    }
    return $db;
}

// Colonnes de suivi d'activité (ajoutées à la volée sur les bases existantes)
function ensure_account_activity_columns($db) {
    $cols = [];
    $res = $db->query('PRAGMA table_info(accounts)');
    if (!$res) return;
    while ($c = $res->fetchArray(SQLITE3_ASSOC)) $cols[] = $c['name'];
    if (!$cols) return;   // base pas encore initialisée
    if (!in_array('last_login_at', $cols, true)) $db->exec('ALTER TABLE accounts ADD COLUMN last_login_at TEXT');
    if (!in_array('last_seen_at', $cols, true)) $db->exec('ALTER TABLE accounts ADD COLUMN last_seen_at TEXT');
}

function current_account() {
    if (empty($_SESSION['account_id'])) return null;
    $st = db()->prepare('SELECT * FROM accounts WHERE id = ?');
    $st->bindValue(1, $_SESSION['account_id'], SQLITE3_TEXT);
    $row = $st->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row || $row['status'] !== 'active') return null;
    // Dernière activité, écrite au plus toutes les 5 minutes
    static $touched = false;
    if (!$touched && (empty($row['last_seen_at']) || strtotime($row['last_seen_at']) < time() - 300)) {
        $touched = true;
        $u = db()->prepare('UPDATE accounts SET last_seen_at = ? WHERE id = ?');
        $u->bindValue(1, date('c'), SQLITE3_TEXT); $u->bindValue(2, $row['id'], SQLITE3_TEXT);
        $u->execute();
    }
    return $row;
}

function account_id() {
    // Téléphone entré par QR code (scene_access.php) : compte du QR, seulement sur scene_map.php
    if (!empty($GLOBALS['SCENE_GUEST'])) return $GLOBALS['SCENE_GUEST']['aid'];
    $a = current_account(); return $a ? $a['id'] : null;
}
function is_superadmin() { $a = current_account(); return $a && $a['role'] === 'superadmin'; }

function login_account($email, $password) {
    $st = db()->prepare('SELECT * FROM accounts WHERE email = ?');
    $st->bindValue(1, strtolower(trim($email)), SQLITE3_TEXT);
    $row = $st->execute()->fetchArray(SQLITE3_ASSOC);
    if (!$row) return ['ok' => false, 'error' => 'Identifiants incorrects.'];
    if (!password_verify($password, $row['password_hash'])) return ['ok' => false, 'error' => 'Identifiants incorrects.'];
    if ($row['status'] === 'pending') return ['ok' => false, 'error' => "Compte en attente de validation par l'administrateur."];
    if ($row['status'] === 'suspended') return ['ok' => false, 'error' => 'Compte suspendu.'];
    session_regenerate_id(true);
    $_SESSION['account_id'] = $row['id'];
    $now = date('c');
    $u = db()->prepare('UPDATE accounts SET last_login_at = ?, last_seen_at = ? WHERE id = ?');
    $u->bindValue(1, $now, SQLITE3_TEXT); $u->bindValue(2, $now, SQLITE3_TEXT); $u->bindValue(3, $row['id'], SQLITE3_TEXT);
    $u->execute();
    return ['ok' => true, 'account' => $row];
}

function logout_account() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// --- Garde pour les pages (redirige) ---
function require_login_page() {
    if (!current_account()) { header('Location: login.php'); exit; }
}
function require_superadmin_page() {
    $a = current_account();
    if (!$a) { header('Location: login.php'); exit; }
    if ($a['role'] !== 'superadmin') { http_response_code(403); echo 'Accès refusé.'; exit; }
}

// --- Garde pour les endpoints JSON (401) ---
function require_login_api() {
    if (!current_account()) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Non authentifié']);
        exit;
    }
}

// Jeton CSRF simple
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_check($t) { return !empty($t) && hash_equals($_SESSION['csrf'] ?? '', $t); }

// --- E-mails -------------------------------------------------------------
// Config facultative : créez data/mail_config.php qui renvoie un tableau
//   return ['from' => 'Régiste <no-reply@mon-domaine.ch>', 'admin' => 'moi@domaine.ch'];
// Sinon : expéditeur = no-reply@<hôte>, destinataire d'alerte = les super-admins actifs.
function mail_config() {
    static $cfg = null;
    if ($cfg === null) {
        $f = __DIR__ . '/data/mail_config.php';
        $cfg = (is_file($f) ? require $f : []) ?: [];
    }
    return $cfg;
}

function mail_host() {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return preg_replace('/:\d+$/', '', $host);
}

function base_url() {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? mail_host();
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir . '/';
}

// Lecture du .env (SMTP_*), même logique que env_value() de gemini_lib.php
function mail_env($key, $default = '') { return app_env($key, $default); }
function app_env($key, $default = '') {
    $v = getenv($key);
    if ($v !== false && $v !== '') return $v;
    static $env = null;
    if ($env === null) {
        $env = [];
        $f = __DIR__ . '/.env';
        if (is_file($f)) foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
            if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $l, $m)) $env[$m[1]] = trim($m[2], " \t\"'");
        }
    }
    return $env[$key] ?? $default;
}

function send_mail($to, $subject, $body) {
    if (!$to) return false;
    $smtpUser = app_env('SMTP_USER');
    $from = mail_config()['from'] ?? ($smtpUser ? "Régiste <$smtpUser>" : ('Régiste <no-reply@' . mail_host() . '>'));
    $subjectEnc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    if (app_env('SMTP_HOST') && $smtpUser) {
        $ok = smtp_send($to, $from, $subjectEnc, $body);
        if (!$ok) error_log("Régiste : échec d'envoi SMTP vers $to");
        return $ok;
    }
    $headers = [
        'From: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    return @mail($to, $subjectEnc, $body, implode("\r\n", $headers));
}

// Envoi SMTP minimal (SSL implicite sur 465, sinon STARTTLS), AUTH LOGIN.
function smtp_send($to, $from, $subjectEnc, $body) {
    $host = app_env('SMTP_HOST');
    $port = (int) app_env('SMTP_PORT', '465');
    $user = app_env('SMTP_USER');
    $pass = app_env('SMTP_PASS');
    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$fp) { error_log("Régiste SMTP : connexion impossible ($errstr)"); return false; }
    stream_set_timeout($fp, 20);
    $read = function () use ($fp) {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function ($line, $expect) use ($fp, $read) {
        if ($line !== null) fwrite($fp, $line . "\r\n");
        $resp = $read();
        if ((int) substr($resp, 0, 3) !== $expect) {
            error_log('Régiste SMTP : réponse inattendue « ' . trim($resp) . ' »');
            return false;
        }
        return true;
    };
    $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');
    $ok = $cmd(null, 220) && $cmd($ehlo, 250);
    if ($ok && $port !== 465) {
        $ok = $cmd('STARTTLS', 220)
            && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)
            && $cmd($ehlo, 250);
    }
    preg_match('/<([^>]+)>/', $from, $m);
    $fromAddr = $m[1] ?? $from;
    $ok = $ok
        && $cmd('AUTH LOGIN', 334)
        && $cmd(base64_encode($user), 334)
        && $cmd(base64_encode($pass), 235)
        && $cmd("MAIL FROM:<$fromAddr>", 250)
        && $cmd("RCPT TO:<$to>", 250)
        && $cmd('DATA', 354);
    if ($ok) {
        $fromHeader = preg_match('/^(.*?)\s*<(.+)>$/', $from, $fm)
            ? '=?UTF-8?B?' . base64_encode($fm[1]) . '?= <' . $fm[2] . '>' : $from;
        $domain = substr(strrchr($fromAddr, '@'), 1) ?: 'localhost';
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $fromHeader,
            'To: <' . $to . '>',
            'Subject: ' . $subjectEnc,
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $msg = implode("\r\n", $headers) . "\r\n\r\n"
             . rtrim(chunk_split(base64_encode($body), 76, "\r\n")) . "\r\n.";
        $ok = $cmd($msg, 250);
    }
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

// E-mails des super-admins actifs (destinataires des alertes d'inscription)
function superadmin_emails() {
    $cfg = mail_config();
    if (!empty($cfg['admin'])) return array_map('trim', explode(',', $cfg['admin']));
    $out = [];
    $res = db()->query("SELECT email FROM accounts WHERE role = 'superadmin' AND status = 'active'");
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) $out[] = $r['email'];
    return $out;
}

// Appelé après une inscription : alerte les admins + accuse réception à la compagnie.
function notify_new_signup($company, $email) {
    $url = base_url() . 'superadmin.php';
    $when = date('d/m/Y à H:i');

    foreach (superadmin_emails() as $admin) {
        send_mail(
            $admin,
            "Régiste — nouvelle demande de compte : $company",
            "Une nouvelle compagnie vient de demander un compte sur Régiste.\n\n"
            . "Compagnie : $company\n"
            . "E-mail    : $email\n"
            . "Date      : $when\n\n"
            . "Pour l'activer, rends-toi dans l'interface super-admin :\n$url\n"
        );
    }

    send_mail(
        $email,
        'Régiste — ta demande de compte est bien reçue',
        "Bonjour,\n\n"
        . "Nous avons bien reçu ta demande de compte pour « $company ».\n"
        . "Un administrateur va la valider rapidement : tu recevras un e-mail dès que ton compte sera activé.\n\n"
        . "À très vite,\nL'équipe Régiste\n"
    );
}

// Appelé quand un compte passe à « actif ».
function notify_account_activated($company, $email) {
    send_mail(
        $email,
        'Régiste — ton compte est activé 🎉',
        "Bonjour,\n\n"
        . "Bonne nouvelle : le compte « $company » est maintenant actif.\n"
        . "Tu peux te connecter dès maintenant :\n" . base_url() . "login.php\n\n"
        . "Bon spectacle !\nL'équipe Régiste\n"
    );
}
