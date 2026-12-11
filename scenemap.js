// Régie : exécute la cartographie demandée par le téléphone (scene.php).
// Le téléphone dépose ses ordres dans scene_map.php (relais) ; la régie, seule reliée au boîtier DMX,
// les applique et répond. Sondage lent au repos, rapide pendant une cartographie.
(function () {
    let lastSeq = null, lastMapTs = null, active = false;

    function banner(on) {
        let b = document.getElementById('sceneMapBanner');
        if (!on) { if (b) b.remove(); return; }
        if (b) return;
        const host = document.getElementById('dmxControls');
        if (!host) return;
        b = document.createElement('div');
        b.id = 'sceneMapBanner';
        b.className = 'alert alert-warning py-2 mb-3';
        b.textContent = '📷 Cartographie de la scène en cours depuis le téléphone : les projecteurs s\'allument un par un.';
        host.parentNode.insertBefore(b, host);
    }

    async function ack(seq, err) {
        try {
            await fetch('scene_map.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'ack', seq, ok: !err, err: err || '' }) });
        } catch (e) { /* le téléphone verra l'absence de réponse */ }
    }

    async function poll() {
        try {
            const r = await fetch('scene_map.php?relay=1&c=' + Date.now(), { cache: 'no-store' }).then(x => x.json());
            const cmd = r.cmd;
            if (lastSeq === null) {
                lastSeq = cmd ? cmd.seq : 0;                 // ordres antérieurs à l'ouverture : ignorés
                lastMapTs = r.mapTs || 0;
            } else if (cmd && cmd.seq > lastSeq) {
                lastSeq = cmd.seq;
                if (r.now - cmd.ts < 10) {                   // ordre périmé : on ne rejoue pas
                    const err = window.DMX ? window.DMX.calib(cmd.mode, cmd.id) : 'Lumières non chargées';
                    await ack(cmd.seq, err);
                }
            }
            if ((r.mapTs || 0) !== lastMapTs) {
                lastMapTs = r.mapTs || 0;
                if (window.DMX) window.DMX.reloadFixtures();
            }
            active = !!r.active;
            // Téléphone parti en pleine cartographie : on rend la main
            if (!active && window.DMX && window.DMX.isCalibrating()) window.DMX.calib('end');
            banner(active && window.DMX && window.DMX.isCalibrating());
        } catch (e) { active = false; }
        setTimeout(poll, active ? 120 : 1500);
    }

    document.addEventListener('DOMContentLoaded', poll);
})();
