<?php
require __DIR__ . '/auth.php';
require_login_api();
// Fonds sonores de l'Ambiance : un vrai enregistrement (boucle) par couche, par compte.
//   GET                                  → { layer: { url, name, size } }
//   POST multipart (layer, file)          → dépose / remplace la boucle de la couche
//   POST JSON { action:'delete', layer }  → la retire (retour à la synthèse ou au silence)
// Fichiers : nappes/<compte>/<couche>.<ext>, servis directement (comme music/).
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SND_LAYERS = ['drone', 'wind', 'rain', 'fire', 'hum', 'heartbeat', 'waves', 'crowd', 'birds', 'bells', 'drip', 'clock'];
const SND_EXT = ['mp3', 'ogg', 'wav', 'm4a'];
const SND_MAX = 20 * 1024 * 1024;

function fail($code, $msg) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }

$aid = preg_replace('/[^A-Za-z0-9_\-]/', '', (string)account_id());
session_write_close();
if ($aid === '') fail(401, 'Non authentifié');
$dir = __DIR__ . '/nappes/' . $aid;

function snd_files($dir) {
    $out = [];
    foreach (is_dir($dir) ? scandir($dir) : [] as $f) {
        if (!preg_match('/^([a-z]+)\.(' . implode('|', SND_EXT) . ')$/', $f, $m) || !in_array($m[1], SND_LAYERS, true)) continue;
        $out[$m[1]] = $f;
    }
    return $out;
}
function snd_remove($dir, $layer) {
    foreach (SND_EXT as $e) { $p = "$dir/$layer.$e"; if (is_file($p)) unlink($p); }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $list = [];
    foreach (snd_files($dir) as $layer => $f) {
        $list[$layer] = ['url' => 'nappes/' . rawurlencode($aid) . '/' . rawurlencode($f) . '?v=' . filemtime("$dir/$f"),
                         'name' => $f, 'size' => filesize("$dir/$f")];
    }
    echo json_encode((object)$list, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!empty($_FILES['file'])) {
    $layer = $_POST['layer'] ?? '';
    if (!in_array($layer, SND_LAYERS, true)) fail(400, 'Couche inconnue');
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) fail(400, 'Envoi échoué (code ' . $f['error'] . ')');
    if ($f['size'] > SND_MAX) fail(400, 'Fichier trop lourd (20 Mo max)');
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, SND_EXT, true)) fail(400, 'Format accepté : mp3, ogg, wav, m4a');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (strpos($mime, 'audio/') !== 0 && $mime !== 'video/mp4' && $mime !== 'application/ogg') fail(400, "Ce n'est pas un fichier audio ($mime)");
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    snd_remove($dir, $layer);
    if (!move_uploaded_file($f['tmp_name'], "$dir/$layer.$ext")) fail(500, 'Enregistrement impossible');
    echo json_encode(['ok' => true]);
    exit;
}

$in = json_decode(file_get_contents('php://input'), true) ?: [];
if (($in['action'] ?? '') === 'delete' && in_array($in['layer'] ?? '', SND_LAYERS, true)) {
    snd_remove($dir, $in['layer']);
    echo json_encode(['ok' => true]);
    exit;
}
fail(400, 'Requête inconnue');
