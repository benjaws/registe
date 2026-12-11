<?php
require __DIR__ . '/auth.php';
require_once __DIR__ . '/settings_db.php';
require_once __DIR__ . '/gemini_lib.php';
require_once __DIR__ . '/shows_lib.php';
require_once __DIR__ . '/scene_access.php';
// Connecté, ou téléphone entré par le QR code temporaire (invité : plan de scène seulement)
$guest = null;
if (!current_account()) {
    $guest = scene_guest();
    if (!$guest) require_login_api();
    scene_enter_guest($guest);
}
// Plan de scène du spectacle actif : quel projecteur éclaire quelle zone du plateau.
// Le téléphone filme (scene.php), la régie allume les projecteurs un par un (le DMX ne sort que du PC).
//
//   GET                     → { map, hasPhoto, llm }
//   GET ?photo=1            → photo du plateau (JPEG)
//   GET ?relay=1            → état du relais téléphone ↔ régie { active, cmd, ack }
//   POST {action:'cmd', mode:'all'|'black'|'solo'|'end', id}   (téléphone)
//   POST {action:'ack', seq, ok, err}                           (régie)
//   POST {action:'save', photo, annotated, fixtures}            → zones nommées (Gemini, sinon géométrie)
//   POST {action:'edit', id, side, depth, role, label}           correction à la main
//   POST {action:'clear'}                                        oublie le plan
//   POST {action:'token'}                                        QR code temporaire pour le téléphone

$aid = account_id();
$relayFile = __DIR__ . '/data/calib_state_' . $aid . '.json';
$sid = current_show_id();
$photoFile = show_photo_file($aid, $sid);

const SM_SIDES = ['jardin', 'centre', 'cour', 'tout'];
const SM_DEPTHS = ['avant', 'milieu', 'fond', 'tout'];
const SM_ROLES = ['face', 'contre', 'latéral', 'douche', 'général', 'décor', 'public', 'hors champ', 'inconnu'];

function fail($code, $msg) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }
function out($d) { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

function load_map() {
    $m = json_decode(account_setting('stage_map:' . current_show_id()), true);
    return is_array($m) ? $m : null;
}

// Lecture-modification-écriture du relais sous verrou
function relay_update($file, callable $fn) {
    $fp = fopen($file, 'c+');
    if (!$fp) fail(500, 'Relais indisponible');
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $st = json_decode($raw, true) ?: ['seq' => 0, 'cmd' => null, 'ack' => null, 'activeUntil' => 0];
    $st = $fn($st);
    ftruncate($fp, 0); rewind($fp);
    fwrite($fp, json_encode($st));
    fflush($fp); flock($fp, LOCK_UN); fclose($fp);
    return $st;
}
// Signale à la régie que le plan a changé (elle recharge ses projecteurs)
function map_changed($file) { relay_update($file, function ($st) { $st['mapTs'] = microtime(true); return $st; }); }
function relay_read($file) {
    $st = is_file($file) ? json_decode(@file_get_contents($file), true) : null;
    return $st ?: ['seq' => 0, 'cmd' => null, 'ack' => null, 'activeUntil' => 0];
}

// Zone déduite de la position dans l'image (photo prise depuis le public : gauche = jardin)
function sm_geometry($f) {
    if (empty($f['seen'])) return ['side' => 'tout', 'depth' => 'tout', 'role' => 'hors champ', 'label' => 'hors champ'];
    [$x0, $y0, $x1, $y1] = $f['bbox'];
    $side = ($x1 - $x0) > 0.6 ? 'tout' : ($f['cx'] < 0.38 ? 'jardin' : ($f['cx'] > 0.62 ? 'cour' : 'centre'));
    $depth = ($y1 - $y0) > 0.6 ? 'tout' : ($f['cy'] > 0.66 ? 'avant' : ($f['cy'] < 0.4 ? 'fond' : 'milieu'));
    // Sans l'IA, la position de la tache ne dit pas d'où vient la lumière : rôle inconnu
    $role = ($side === 'tout' && $depth === 'tout') ? 'général' : 'inconnu';
    return ['side' => $side, 'depth' => $depth, 'role' => $role, 'label' => sm_label($side, $depth, $role)];
}
function sm_label($side, $depth, $role) {
    if ($role === 'hors champ') return 'hors champ';
    $p = [];
    if (($role !== 'face' && $role !== 'inconnu') || $side === 'tout') $p[] = $role === 'inconnu' ? 'plateau' : $role;
    if ($side !== 'tout') $p[] = $side;
    if ($depth === 'avant') $p[] = 'avant-scène'; elseif ($depth === 'fond') $p[] = 'fond'; elseif ($depth === 'milieu' && !$p) $p[] = 'milieu';
    return $p ? implode(' ', $p) : 'plateau';
}

function sm_ask_gemini($photoB64, $annotB64, $fixtures) {
    $lines = [];
    foreach ($fixtures as $f) {
        $lines[] = sprintf('n°%d « %s » : %s', $f['n'], $f['name'], empty($f['seen'])
            ? 'aucune lumière visible dans l\'image (projecteur hors champ ou en panne)'
            : sprintf('tache centrée en x=%.2f y=%.2f (0..1 depuis le coin haut-gauche), %.0f %% de l\'image',
                      $f['cx'], $f['cy'], $f['cov'] * 100));
    }
    $schema = [
        'type' => 'object',
        'properties' => [
            'stage' => ['type' => 'string'],
            'fixtures' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'n' => ['type' => 'integer'],
                'side' => ['type' => 'string', 'enum' => SM_SIDES],
                'depth' => ['type' => 'string', 'enum' => SM_DEPTHS],
                'role' => ['type' => 'string', 'enum' => array_values(array_diff(SM_ROLES, ['inconnu']))],
                'label' => ['type' => 'string'],
            ], 'required' => ['n', 'side', 'depth', 'role', 'label']]],
        ],
        'required' => ['stage', 'fixtures'],
    ];
    $system = "Tu es régisseur lumière d'une petite salle de théâtre d'improvisation.\n"
        . "Image 1 : photo du plateau, tous les projecteurs allumés en blanc, prise avec un téléphone (normalement depuis le public).\n"
        . "Image 2 : la même photo où la zone éclairée par CHAQUE projecteur, mesurée en l'allumant seul, est entourée et numérotée.\n"
        . "Pour chaque projecteur numéroté, dis où il éclaire et quel est son rôle :\n"
        . "- side : jardin = côté gauche du plateau VU DU PUBLIC, cour = côté droit vu du public, centre, ou tout (tout le plateau). Si la photo n'est manifestement pas prise depuis le public, corrige en conséquence.\n"
        . "- depth : avant (avant-scène, près du public), milieu, fond (près du mur ou du rideau du fond), ou tout.\n"
        . "- role : face (éclaire les visages depuis le public), contre (vient de derrière, découpe les silhouettes), latéral, douche (tombe à la verticale), général (couvre tout), décor (fond, rideau, cyclo), public (éclaire la salle), hors champ (rien de visible).\n"
        . "  Indices : une face éclaire le sol de l'avant et les murs du fond de face ; un contre fait une tache au sol avec des ombres portées vers le public ; une douche fait un rond net sous elle.\n"
        . "- label : 2 à 4 mots en français, comme un régisseur l'écrirait sur sa feuille (« face jardin », « contre centre », « douche avant-scène cour »).\n"
        . "- stage : une phrase qui décrit le plateau (taille, décor, fond).\n"
        . "Réponds uniquement en JSON.";
    $parts = [
        ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $photoB64]],
        ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => $annotB64]],
        ['text' => "Projecteurs mesurés :\n" . implode("\n", $lines)],
    ];
    return gemini_generate_json($system, $parts, $schema, (int)env_value('GEMINI_SCENE_TIMEOUT', '40'));
}

function data_url_b64($s) {
    if (!is_string($s) || !preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $s, $m)) return null;
    return $m[1];
}

$num = fn($v, $min, $max) => max($min, min($max, (float)$v));

// ---------------------------------------------------------------- GET
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close();
    header('Cache-Control: no-store');
    if (isset($_GET['photo'])) {
        if (!is_file($photoFile)) { http_response_code(404); exit; }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($photoFile));
        readfile($photoFile);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    if (isset($_GET['relay'])) {
        $st = relay_read($relayFile);
        $now = microtime(true);
        out(['active' => $now < ($st['activeUntil'] ?? 0), 'cmd' => $st['cmd'], 'ack' => $st['ack'],
             'mapTs' => $st['mapTs'] ?? 0, 'now' => $now]);
    }
    $st = db()->prepare('SELECT id, name FROM fixtures WHERE account_id = ? AND show_id = ? ORDER BY position, address');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $st->bindValue(2, $sid, SQLITE3_TEXT);
    $res = $st->execute();
    $fx = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) $fx[] = $r;
    $show = db()->prepare('SELECT name FROM shows WHERE id = ? AND account_id = ?');
    $show->bindValue(1, $sid, SQLITE3_TEXT);
    $show->bindValue(2, $aid, SQLITE3_TEXT);
    $sr = $show->execute()->fetchArray(SQLITE3_ASSOC);
    out(['map' => load_map(), 'hasPhoto' => is_file($photoFile), 'llm' => gemini_key() !== '',
         'fixtures' => $fx, 'show' => $sr ? $sr['name'] : '', 'guest' => (bool)$guest]);
}

// ---------------------------------------------------------------- POST
header('Content-Type: application/json; charset=utf-8');
$input = json_decode(file_get_contents('php://input'), true) ?: [];
session_write_close();
$action = $input['action'] ?? '';
// L'invité (QR code) ne fait que cartographier : ni effacer le plan, ni jouer la régie, ni créer d'autres QR
if ($guest && !in_array($action, ['cmd', 'save', 'edit'], true)) fail(403, 'Action réservée à la régie');

if ($action === 'token') {
    [$token, $exp] = scene_token_create($aid, $sid);
    out(['token' => $token, 'expires' => $exp, 'ttl' => SCENE_TOKEN_TTL]);
}

if ($action === 'cmd') {
    $mode = $input['mode'] ?? '';
    if (!in_array($mode, ['all', 'black', 'solo', 'end'], true)) fail(400, 'Commande inconnue');
    $st = relay_update($relayFile, function ($st) use ($mode, $input) {
        $now = microtime(true);
        $st['seq'] = ($st['seq'] ?? 0) + 1;
        $st['cmd'] = ['seq' => $st['seq'], 'mode' => $mode, 'id' => (string)($input['id'] ?? ''), 'ts' => $now];
        $st['activeUntil'] = $mode === 'end' ? $now + 3 : $now + 30;
        return $st;
    });
    out(['seq' => $st['seq']]);
}

if ($action === 'ack') {
    relay_update($relayFile, function ($st) use ($input) {
        $st['ack'] = ['seq' => (int)($input['seq'] ?? 0), 'ok' => !empty($input['ok']),
                      'err' => mb_substr((string)($input['err'] ?? ''), 0, 120), 'ts' => microtime(true)];
        return $st;
    });
    out(['ok' => true]);
}

if ($action === 'save') {
    $photo = data_url_b64($input['photo'] ?? null);
    $annot = data_url_b64($input['annotated'] ?? null);
    if (!$photo) fail(400, 'Photo manquante');
    $bin = base64_decode($photo);
    if (strlen($bin) > 6 * 1024 * 1024) fail(413, 'Photo trop lourde');

    // Projecteurs du compte (on ne garde que les mesures de projecteurs existants)
    $st = db()->prepare('SELECT id, name FROM fixtures WHERE account_id = ? AND show_id = ? ORDER BY position, address');
    $st->bindValue(1, $aid, SQLITE3_TEXT);
    $st->bindValue(2, $sid, SQLITE3_TEXT);
    $res = $st->execute();
    $names = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) $names[$r['id']] = $r['name'];

    $fixtures = [];
    $n = 0;
    foreach ((array)($input['fixtures'] ?? []) as $id => $f) {
        if (!isset($names[$id]) || !is_array($f)) continue;
        $seen = !empty($f['seen']);
        $bbox = array_map(fn($v) => round($num($v, 0, 1), 3), array_slice(array_pad((array)($f['bbox'] ?? []), 4, 0), 0, 4));
        $mask = preg_match('/^[0-9a-f]{1,4000}$/', (string)($f['mask'] ?? '')) ? $f['mask'] : '';
        $fx = [
            'n' => ++$n, 'name' => $names[$id], 'seen' => $seen,
            'cx' => round($num($f['cx'] ?? 0.5, 0, 1), 3), 'cy' => round($num($f['cy'] ?? 0.5, 0, 1), 3),
            'bbox' => $bbox, 'cov' => round($num($f['cov'] ?? 0, 0, 1), 3), 'peak' => (int)$num($f['peak'] ?? 0, 0, 255),
            'mask' => $mask, 'mw' => (int)$num($f['mw'] ?? 0, 0, 200), 'mh' => (int)$num($f['mh'] ?? 0, 0, 200),
        ];
        $fixtures[$id] = $fx + sm_geometry($fx);
    }
    if (!$fixtures) fail(400, 'Aucun projecteur mesuré');

    $map = ['updated' => date('c'), 'w' => (int)($input['w'] ?? 0), 'h' => (int)($input['h'] ?? 0),
            'stage' => '', 'source' => 'géométrie', 'fixtures' => $fixtures];
    $warning = null;
    if (gemini_key() !== '' && $annot) {
        try {
            $g = sm_ask_gemini($photo, $annot, $fixtures);
            $byN = [];
            foreach ($fixtures as $id => $f) $byN[$f['n']] = $id;
            foreach ((array)($g['fixtures'] ?? []) as $gf) {
                $id = $byN[(int)($gf['n'] ?? 0)] ?? null;
                if (!$id) continue;
                $f = &$map['fixtures'][$id];
                if (in_array($gf['side'] ?? '', SM_SIDES, true)) $f['side'] = $gf['side'];
                if (in_array($gf['depth'] ?? '', SM_DEPTHS, true)) $f['depth'] = $gf['depth'];
                if (in_array($gf['role'] ?? '', SM_ROLES, true)) $f['role'] = $gf['role'];
                $lab = trim((string)($gf['label'] ?? ''));
                $f['label'] = $lab !== '' ? mb_substr($lab, 0, 40) : sm_label($f['side'], $f['depth'], $f['role']);
                unset($f);
            }
            $map['stage'] = mb_substr(trim((string)($g['stage'] ?? '')), 0, 300);
            $map['source'] = 'gemini';
        } catch (Exception $e) {
            $warning = 'Gemini indisponible (' . $e->getMessage() . ') : zones déduites de la position dans l\'image';
        }
    } elseif (gemini_key() === '') {
        $warning = 'Pas de clé Gemini (👤 Mon compte) : zones déduites de la position dans l\'image';
    }

    file_put_contents($photoFile, $bin);
    set_account_setting('stage_map:' . $sid, json_encode($map, JSON_UNESCAPED_UNICODE));
    map_changed($relayFile);
    out(['map' => $map, 'warning' => $warning]);
}

if ($action === 'edit') {
    $map = load_map();
    $id = (string)($input['id'] ?? '');
    if (!$map || !isset($map['fixtures'][$id])) fail(404, 'Projecteur absent du plan');
    $f = &$map['fixtures'][$id];
    foreach (['side' => SM_SIDES, 'depth' => SM_DEPTHS, 'role' => SM_ROLES] as $k => $allowed) {
        if (isset($input[$k]) && in_array($input[$k], $allowed, true)) $f[$k] = $input[$k];
    }
    $lab = trim((string)($input['label'] ?? ''));
    $f['label'] = $lab !== '' ? mb_substr($lab, 0, 40) : sm_label($f['side'], $f['depth'], $f['role']);
    unset($f);
    set_account_setting('stage_map:' . $sid, json_encode($map, JSON_UNESCAPED_UNICODE));
    map_changed($relayFile);
    out(['map' => $map]);
}

if ($action === 'clear') {
    set_account_setting('stage_map:' . $sid, '');
    if (is_file($photoFile)) unlink($photoFile);
    map_changed($relayFile);
    out(['ok' => true]);
}

fail(400, 'Action inconnue');
