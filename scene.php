<?php
require __DIR__ . '/auth.php';
require_once __DIR__ . '/scene_access.php';
// Connecté, ou entré par le QR code temporaire des Paramètres (sans mot de passe)
$guest = false;
if (!current_account()) {
    if (isset($_GET['t'])) {
        if (scene_token_redeem($_GET['t'])) { header('Location: scene.php'); exit; }   // jeton retiré de l'adresse
    }
    if (!scene_guest()) { ?>
<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Régiste — Plan de scène</title><style>body{margin:0;background:#0b0b0f;color:#eee;font:16px/1.5 system-ui,sans-serif;padding:24px}a{color:#eec41e}</style></head>
<body><h2>⏱ QR code expiré</h2><p>Ce lien n'est plus valable. Sur le PC : <b>Paramètres → Projecteurs → Plan de scène</b>, scanne le nouveau QR code.</p>
<p>Ou <a href="login.php">connecte-toi</a>.</p></body></html>
<?php exit; }
    $guest = true;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Régiste — Plan de scène</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <style>
        :root { color-scheme: dark; --acc: #eec41e; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #0b0b0f; color: #eee; font: 15px/1.45 system-ui, -apple-system, sans-serif; }
        main { max-width: 760px; margin: 0 auto; padding: 14px 14px 40px; }
        h1 { font-size: 1.25rem; margin: 4px 0 2px; }
        .sub { color: #9aa3ad; font-size: .9rem; margin-bottom: 12px; }
        .stage { position: relative; background: #000; border-radius: 12px; overflow: hidden; aspect-ratio: 16/9; max-height: 78vh; }
        .rotate { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; gap: 6px;
                  background: rgba(0,0,0,.78); color: #ffe39a; font-weight: 700; padding: 12px; }
        .rotate b { font-size: 2.4rem; }
        .lens { text-align: center; margin-top: 6px; }
        .stage video, .stage canvas { width: 100%; height: 100%; object-fit: contain; display: block; }
        .stage canvas { position: absolute; inset: 0; }
        .status { margin: 12px 0; padding: 10px 12px; border-radius: 10px; background: #1a1d24; min-height: 44px; }
        .status.err { background: #3a1517; color: #ffb4b4; }
        .status.warn { background: #3a3115; color: #ffe39a; }
        .status.ok { background: #13321c; color: #a8f0b8; }
        .bar { height: 6px; background: #222; border-radius: 3px; overflow: hidden; margin-top: 8px; }
        .bar i { display: block; height: 100%; width: 0; background: var(--acc); transition: width .3s; }
        button { font: inherit; font-weight: 700; border: 0; border-radius: 12px; padding: 14px 16px; cursor: pointer; }
        .go { width: 100%; background: var(--acc); color: #111; font-size: 1.05rem; }
        .go:disabled { opacity: .45; }
        .sec { background: #262a33; color: #ddd; }
        .row { display: flex; gap: 8px; margin-top: 8px; }
        .row > * { flex: 1; }
        ol.steps { padding-left: 20px; color: #c3c9d1; margin: 10px 0; }
        ol.steps li { margin: 3px 0; }
        .fx { display: grid; grid-template-columns: 34px 1fr; gap: 6px 10px; align-items: center;
              background: #15181e; border-radius: 10px; padding: 10px; margin-top: 8px; }
        .fx .num { width: 30px; height: 30px; border-radius: 50%; color: #000; font-weight: 800; display: grid; place-items: center; }
        .fx .name { font-weight: 700; }
        .fx .lab { color: #9aa3ad; font-size: .88rem; }
        .fx .ed { grid-column: 1 / -1; display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 6px; }
        .fx select, .fx input { width: 100%; background: #0f1116; color: #eee; border: 1px solid #333; border-radius: 8px; padding: 7px; font: inherit; font-size: .88rem; }
        .fx input { grid-column: 1 / -1; }
        .muted { color: #8a929c; font-size: .85rem; }
        a { color: var(--acc); }
    </style>
</head>
<body>
<main>
    <h1>📷 Plan de scène</h1>
    <div class="sub">Le téléphone filme le plateau, la régie allume les projecteurs un par un : Régiste apprend quelle zone chacun éclaire.</div>

    <div class="stage" id="stage">
        <video id="video" playsinline muted autoplay></video>
        <canvas id="overlay"></canvas>
        <div class="rotate" id="rotate" hidden><b>📱↻</b>Tourne le téléphone à l'horizontale<br>pour avoir tout le plateau.</div>
    </div>
    <div class="row" id="lensRow" hidden><button class="sec" id="lensBtn">🔄 Changer d'objectif</button></div>
    <div class="muted lens" id="lensInfo"></div>

    <div class="status" id="status">Chargement…</div>

    <div id="setup">
        <ol class="steps">
            <li>Sur le PC de la régie : Régiste ouvert, lumières <b>connectées</b>.</li>
            <li>Pose le téléphone <b>à l'horizontale</b> dans le public, bien calé, tout le plateau dans l'image.</li>
            <li>Régiste prend l'objectif <b>grand-angle</b> s'il le trouve, dézoomé au maximum ; sinon « Changer d'objectif ».</li>
            <li>Salle dans le noir si possible (les lumières de service faussent la mesure).</li>
        </ol>
        <div class="row" id="camRow"><button class="sec" id="camBtn">📷 Ouvrir la caméra</button></div>
        <div class="row"><button class="go" id="goBtn" disabled>▶ Cartographier les projecteurs</button></div>
    </div>

    <div id="result" hidden>
        <div class="muted" id="stageDesc"></div>
        <div id="fxList"></div>
        <div class="row"><button class="sec" id="againBtn">↻ Refaire la cartographie</button></div>
    </div>
    <?php if (!$guest): ?><p class="muted" style="margin-top:18px"><a href="regie.php">← Régie</a></p><?php endif; ?>
</main>

<script src="stage.js?v=1"></script>
<script>
(function () {
    const $ = id => document.getElementById(id);
    const sleep = ms => new Promise(r => setTimeout(r, ms));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const SIDES = { jardin: 'Jardin', centre: 'Centre', cour: 'Cour', tout: 'Tout le plateau' };
    const DEPTHS = { avant: 'Avant-scène', milieu: 'Milieu', fond: 'Fond', tout: 'Toute la profondeur' };
    const ROLES = { face: 'Face', contre: 'Contre', 'latéral': 'Latéral', douche: 'Douche', 'général': 'Général',
                    'décor': 'Décor', public: 'Public', 'hors champ': 'Hors champ', inconnu: 'Rôle ?' };
    const AW = 192;              // largeur d'analyse
    const MW = 48;               // largeur du masque enregistré
    const SETTLE = 650;          // ms entre l'ordre DMX confirmé et la mesure
    let stream = null, track = null, fixtures = [], map = null, running = false, locked = false;

    function status(html, kind, pct) {
        const s = $('status');
        s.className = 'status' + (kind ? ' ' + kind : '');
        s.innerHTML = html + (pct != null ? `<div class="bar"><i style="width:${pct}%"></i></div>` : '');
    }
    const post = body => fetch('scene_map.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
        .then(async r => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.error || 'HTTP ' + r.status); return d; });

    // ---------- Relais vers la régie (c'est elle qui pilote le DMX) ----------
    async function relay(mode, id) {
        const { seq } = await post({ action: 'cmd', mode, id: id || '' });
        const t0 = Date.now();
        while (Date.now() - t0 < 7000) {
            await sleep(120);
            const r = await fetch('scene_map.php?relay=1&c=' + Date.now(), { cache: 'no-store' }).then(x => x.json());
            if (r.ack && r.ack.seq >= seq) {
                if (!r.ack.ok) throw new Error('Régie : ' + (r.ack.err || 'échec'));
                return;
            }
        }
        throw new Error('La régie ne répond pas. Ouvre Régiste sur le PC relié au boîtier DMX (onglet de la régie) et connecte les lumières.');
    }
    function endRelay() {
        fetch('scene_map.php', { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'cmd', mode: 'end' }) }).catch(() => {});
    }

    // ---------- Caméra ----------
    async function openCamera() {
        if (!window.isSecureContext || !navigator.mediaDevices) {
            status('La caméra ne marche qu\'en <b>HTTPS</b>. Ouvre Régiste avec une adresse en https:// sur le téléphone.', 'err');
            return;
        }
        try {
            await startStream(localStorage.getItem('registe-scene-cam') || null);
            // Les noms des caméras ne sont lisibles qu'après l'autorisation : on cherche alors le grand-angle
            await listBackCams();
            if (!localStorage.getItem('registe-scene-cam')) {
                const wide = backCams.find(d => WIDE_RE.test(d.label));
                if (wide && wide.deviceId !== track.getSettings().deviceId) await startStream(wide.deviceId);
            }
        } catch (e) {
            status('Caméra refusée ou indisponible (' + esc(e.message) + ').', 'err');
            return;
        }
        clearOverlay();
        $('camRow').hidden = true;
        cameraReady();
    }

    // Objectif le plus large : caméra « ultra grand-angle » si le téléphone l'annonce, puis zoom au minimum
    const WIDE_RE = /ultra|grand[\s-]?angle|wide.?angle|0[.,]5/i;
    const FRONT_RE = /front|avant|user|selfie|facetime|facing front/i;
    let backCams = [];
    async function listBackCams() {
        try {
            const all = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput');
            backCams = all.filter(d => !FRONT_RE.test(d.label));
            if (!backCams.length) backCams = all;
        } catch (e) { backCams = []; }
        $('lensRow').hidden = backCams.length < 2;
    }
    async function startStream(deviceId) {
        if (stream) stream.getTracks().forEach(t => t.stop());
        const size = { width: { ideal: 1920 }, height: { ideal: 1080 }, aspectRatio: { ideal: 16 / 9 } };
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: false,
                video: deviceId ? { deviceId: { exact: deviceId }, ...size } : { facingMode: { ideal: 'environment' }, ...size } });
        } catch (e) {
            if (!deviceId) throw e;
            localStorage.removeItem('registe-scene-cam');          // caméra mémorisée disparue
            return startStream(null);
        }
        track = stream.getVideoTracks()[0];
        $('video').srcObject = stream;
        await new Promise(r => $('video').readyState >= 2 ? r() : $('video').addEventListener('loadeddata', r, { once: true }));
        await zoomOut();
        $('lensInfo').textContent = '📷 ' + (track.label || 'Caméra') + zoomInfo();
    }
    async function zoomOut() {
        const caps = track.getCapabilities ? track.getCapabilities() : {};
        if (caps.zoom && caps.zoom.min != null) {
            try { await track.applyConstraints({ advanced: [{ zoom: caps.zoom.min }] }); } catch (e) {}
        }
    }
    function zoomInfo() {
        const z = track.getSettings ? track.getSettings().zoom : null;
        return z ? ` — zoom ×${Math.round(z * 100) / 100}` : '';
    }
    async function nextLens() {
        if (running || backCams.length < 2) return;
        const cur = track.getSettings().deviceId;
        const i = backCams.findIndex(d => d.deviceId === cur);
        const next = backCams[(i + 1) % backCams.length];
        try {
            await startStream(next.deviceId);
            localStorage.setItem('registe-scene-cam', next.deviceId);
            cameraReady();
        } catch (e) { status('Objectif indisponible (' + esc(e.message) + ').', 'err'); }
    }

    // Le plateau se filme à l'horizontale : en portrait, on bloque la cartographie
    const landscape = () => { const v = video(); return v.videoWidth >= v.videoHeight; };
    function cameraReady() {
        if (!stream || running || !$('result').hidden) return;
        const ok = landscape();
        $('rotate').hidden = ok;
        $('goBtn').disabled = !ok || !fixtures.length;
        if (!ok) status('Tourne le téléphone <b>à l\'horizontale</b> pour filmer tout le plateau.', 'warn');
        else status(fixtures.length ? `Caméra prête. ${fixtures.length} projecteur(s) à cartographier.`
                                    : 'Aucun projecteur configuré (Paramètres → Projecteurs).', fixtures.length ? '' : 'err');
    }

    // Bloque exposition / balance des blancs / mise au point pour que toutes les mesures soient comparables
    async function lockCamera() {
        if (!track || !track.getCapabilities) return false;
        const caps = track.getCapabilities(), set = track.getSettings(), adv = {};
        if ((caps.exposureMode || []).includes('manual')) {
            adv.exposureMode = 'manual';
            if (caps.exposureTime && set.exposureTime) adv.exposureTime = set.exposureTime;
            if (caps.iso && set.iso) adv.iso = set.iso;
        }
        if ((caps.whiteBalanceMode || []).includes('manual')) {
            adv.whiteBalanceMode = 'manual';
            if (caps.colorTemperature && set.colorTemperature) adv.colorTemperature = set.colorTemperature;
        }
        if ((caps.focusMode || []).includes('manual')) adv.focusMode = 'manual';
        if (!adv.exposureMode) return false;
        try { await track.applyConstraints({ advanced: [adv] }); return true; } catch (e) { return false; }
    }
    async function unlockCamera() {
        if (!track || !track.getCapabilities) return;
        const caps = track.getCapabilities(), adv = {};
        if ((caps.exposureMode || []).includes('continuous')) adv.exposureMode = 'continuous';
        if ((caps.whiteBalanceMode || []).includes('continuous')) adv.whiteBalanceMode = 'continuous';
        if ((caps.focusMode || []).includes('continuous')) adv.focusMode = 'continuous';
        try { await track.applyConstraints({ advanced: [adv] }); } catch (e) {}
    }

    // ---------- Mesure ----------
    const video = () => $('video');
    function dims() { const v = video(); return { w: AW, h: Math.round(AW * v.videoHeight / v.videoWidth) }; }
    const work = document.createElement('canvas');
    // Luminance moyenne de n images successives, en AW × AH
    let runDims = null;
    async function grab(n = 3) {
        const { w, h } = dims();
        if (runDims && (runDims.w !== w || runDims.h !== h || !landscape()))
            throw new Error('Le téléphone a tourné pendant la mesure. Remets-le à l\'horizontale, bien calé, et relance.');
        work.width = w; work.height = h;
        const g = work.getContext('2d', { willReadFrequently: true });
        const acc = new Float32Array(w * h);
        for (let k = 0; k < n; k++) {
            if (k) await sleep(70);
            g.drawImage(video(), 0, 0, w, h);
            const px = g.getImageData(0, 0, w, h).data;
            for (let i = 0, j = 0; i < acc.length; i++, j += 4) acc[i] += 0.299 * px[j] + 0.587 * px[j + 1] + 0.114 * px[j + 2];
        }
        for (let i = 0; i < acc.length; i++) acc[i] /= n;
        return acc;
    }
    // Zone éclairée = ce qui a gagné en lumière par rapport au noir
    function analyse(L, B) {
        const { w, h } = dims(), N = w * h;
        const d = new Float32Array(N);
        for (let i = 0; i < N; i++) d[i] = Math.max(0, L[i] - B[i]);
        const s = new Float32Array(N);                       // flou 3×3 contre le bruit du capteur
        for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
            let t = 0, c = 0;
            for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) {
                const xx = x + dx, yy = y + dy;
                if (xx >= 0 && yy >= 0 && xx < w && yy < h) { t += d[yy * w + xx]; c++; }
            }
            s[y * w + x] = t / c;
        }
        const sorted = Float32Array.from(s).sort();
        const peak = sorted[Math.floor(N * 0.995)];
        const res = { seen: false, peak: Math.round(peak) };
        if (peak < 14) return res;
        const thr = Math.max(10, peak * 0.4);
        let cnt = 0, sw = 0, sx = 0, sy = 0, x0 = w, y0 = h, x1 = 0, y1 = 0;
        const mask = new Uint8Array(N);
        for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
            const v = s[y * w + x] - thr;
            if (v <= 0) continue;
            mask[y * w + x] = 1; cnt++; sw += v; sx += v * x; sy += v * y;
            if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y;
        }
        if (cnt < N * 0.002) return res;
        const mh = Math.round(MW * h / w), bits = new Uint8Array(MW * mh);
        for (let my = 0; my < mh; my++) for (let mx = 0; mx < MW; mx++) {
            const ax0 = Math.floor(mx * w / MW), ax1 = Math.floor((mx + 1) * w / MW);
            const ay0 = Math.floor(my * h / mh), ay1 = Math.floor((my + 1) * h / mh);
            let on = 0, tot = 0;
            for (let y = ay0; y < ay1; y++) for (let x = ax0; x < ax1; x++) { on += mask[y * w + x]; tot++; }
            bits[my * MW + mx] = tot && on / tot >= 0.3 ? 1 : 0;
        }
        return Object.assign(res, {
            seen: true, cx: sx / sw / w, cy: sy / sw / h, cov: cnt / N,
            bbox: [x0 / w, y0 / h, (x1 + 1) / w, (y1 + 1) / h],
            mask: Stage.encodeMask(bits), mw: MW, mh,
        });
    }
    // Photo du plateau (max 1280 px de large)
    function snapshot() {
        const v = video(), k = Math.min(1, 1280 / v.videoWidth);
        const c = document.createElement('canvas');
        c.width = Math.round(v.videoWidth * k); c.height = Math.round(v.videoHeight * k);
        c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
        return c;
    }
    function clearOverlay() { const c = $('overlay'); c.width = c.width; }
    function showMap(img, fx, labels) { Stage.draw($('overlay'), img, fx, { labels }); }

    async function run() {
        if (running) return;
        running = true;
        $('goBtn').disabled = true; $('result').hidden = true;
        let wake = null;
        try { wake = await navigator.wakeLock?.request('screen'); } catch (e) {}
        const total = fixtures.length + 3;
        const measured = {};
        let photo = null;
        try {
            if (!landscape()) throw new Error('Tourne le téléphone à l\'horizontale avant de lancer.');
            runDims = dims();
            await unlockCamera();
            await zoomOut();
            clearOverlay();
            status('Tous les projecteurs en blanc… la caméra s\'adapte.', '', 4);
            await relay('all');
            await sleep(1800);
            locked = await lockCamera();
            await sleep(400);
            photo = snapshot();
            const img = new Image(); img.src = photo.toDataURL('image/jpeg', 0.85);
            await img.decode();

            status('Noir complet : mesure de référence.', '', 100 / total);
            await relay('black');
            await sleep(SETTLE + 300);
            const B = await grab(5);

            for (let i = 0; i < fixtures.length; i++) {
                const f = fixtures[i];
                status(`Projecteur ${i + 1}/${fixtures.length} : <b>${esc(f.name)}</b>`, '', (i + 2) * 100 / total);
                await relay('solo', f.id);
                await sleep(SETTLE);
                const r = analyse(await grab(3), B);
                r.n = i + 1;
                measured[f.id] = r;
                showMap(img, measured, false);
            }
            await relay('end');
            await unlockCamera();

            status('Analyse des zones' + (map?.llm === false ? '' : ' (Gemini)') + '…', '', 96);
            const annotated = document.createElement('canvas');
            Stage.draw(annotated, img, measured, { strong: true });
            const res = await post({
                action: 'save', w: photo.width, h: photo.height,
                photo: photo.toDataURL('image/jpeg', 0.85),
                annotated: annotated.toDataURL('image/jpeg', 0.85),
                fixtures: Object.fromEntries(Object.entries(measured).map(([id, m]) => [id, m])),
            });
            map = res.map;
            const unseen = Object.values(map.fixtures).filter(f => !f.seen).length;
            const notes = [];
            if (!locked) notes.push('exposition de la caméra non bloquée (fréquent sur iPhone) : zones moins précises');
            if (unseen) notes.push(`${unseen} projecteur(s) sans tache visible (hors champ ?)`);
            if (res.warning) notes.push(res.warning);
            status('✅ Plan enregistré. La régie s\'en sert pour les zones et les ambiances.'
                   + (notes.length ? '<br><span class="muted">' + notes.map(esc).join('<br>') + '</span>' : ''),
                   notes.length ? 'warn' : 'ok');
            await renderResult();
        } catch (e) {
            endRelay();
            unlockCamera();
            status(esc(e.message), 'err');
        } finally {
            running = false;
            runDims = null;
            $('goBtn').disabled = !landscape();
            try { wake && wake.release(); } catch (e) {}
        }
    }

    // ---------- Résultat + corrections ----------
    async function renderResult() {
        if (!map) return;
        const img = new Image();
        img.src = 'scene_map.php?photo=1&c=' + Date.now();
        try { await img.decode(); showMap(img, map.fixtures, true); $('video').style.visibility = 'hidden'; } catch (e) {}
        $('stageDesc').textContent = map.stage || '';
        const opt = (dict, v) => Object.entries(dict).map(([k, l]) => `<option value="${esc(k)}"${k === v ? ' selected' : ''}>${esc(l)}</option>`).join('');
        $('fxList').innerHTML = Object.entries(map.fixtures).sort((a, b) => a[1].n - b[1].n).map(([id, f]) => `
            <div class="fx" data-id="${esc(id)}">
                <div class="num" style="background:${Stage.color(f.n)}">${f.n}</div>
                <div><div class="name">${esc(f.name)}</div><div class="lab">${esc(f.label)}</div></div>
                <div class="ed">
                    <select data-k="side">${opt(SIDES, f.side)}</select>
                    <select data-k="depth">${opt(DEPTHS, f.depth)}</select>
                    <select data-k="role">${opt(ROLES, f.role)}</select>
                    <input data-k="label" value="${esc(f.label)}" placeholder="Étiquette">
                </div>
            </div>`).join('');
        $('result').hidden = false;
        $('setup').hidden = true;
    }
    async function edit(row, labelEdited) {
        const id = row.dataset.id, body = { action: 'edit', id };
        row.querySelectorAll('[data-k]').forEach(el => { body[el.dataset.k] = el.value; });
        if (!labelEdited) body.label = '';               // étiquette recalculée depuis zone / rôle
        try { map = (await post(body)).map; await renderResult(); status('Correction enregistrée.', 'ok'); }
        catch (e) { status(esc(e.message), 'err'); }
    }
    $('fxList').addEventListener('change', e => { const row = e.target.closest('.fx'); if (row) edit(row, e.target.dataset.k === 'label'); });

    $('camBtn').addEventListener('click', openCamera);
    $('lensBtn').addEventListener('click', nextLens);
    $('video').addEventListener('resize', cameraReady);        // rotation du téléphone
    $('goBtn').addEventListener('click', run);
    $('againBtn').addEventListener('click', async () => {
        $('result').hidden = true; $('setup').hidden = false; clearOverlay();
        $('video').style.visibility = '';
        if (!stream) await openCamera(); else cameraReady();
    });
    window.addEventListener('pagehide', () => { if (running) endRelay(); });

    (async function init() {
        try {
            const r = await fetch('scene_map.php?c=' + Date.now(), { cache: 'no-store' }).then(r => r.json());
            if (r.error) throw new Error(r.error);
            fixtures = r.fixtures || [];
            if (r.show) document.querySelector('h1').textContent = '📷 Plan de scène — ' + r.show;
            map = r.map ? Object.assign(r.map, { llm: r.llm }) : { llm: r.llm };
            if (r.map) { await renderResult(); status('Plan actuel. Corrige une zone ci-dessous ou refais la cartographie.'); }
            else status('Ouvre la caméra pour commencer.');
        } catch (e) { status(esc(/fetch/i.test(e.message) ? 'Serveur injoignable.' : e.message), 'err'); }
    })();
})();
</script>
</body>
</html>
