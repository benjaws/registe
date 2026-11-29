// Paramètres → Fonds sonores : un vrai enregistrement en boucle par couche de l'Ambiance.
(function () {
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // synth : la couche a une synthèse correcte quand aucun fichier n'est déposé
    const LAYERS = [
        { id: 'crowd',     label: '👥 Foule, brouhaha',     ex: 'café, marché, stade, banquet', synth: false },
        { id: 'birds',     label: '🐦 Oiseaux',             ex: 'forêt, parc, plage',           synth: false },
        { id: 'bells',     label: '🔔 Cloches',             ex: 'église, paradis, cimetière',   synth: false },
        { id: 'wind',      label: '🌬️ Vent',                ex: 'montagne, désert, forêt',      synth: true },
        { id: 'rain',      label: '🌧️ Pluie',               ex: 'orage',                         synth: true },
        { id: 'waves',     label: '🌊 Vagues',              ex: 'plage, sous l\'eau',            synth: true },
        { id: 'fire',      label: '🔥 Feu qui crépite',     ex: 'feu de camp, banquet, enfer',   synth: true },
        { id: 'drone',     label: '🎹 Accord tenu',         ex: 'muet sans fichier (la version synthétique faisait film d’horreur)', synth: false },
        { id: 'hum',       label: '⚡ Bourdonnement électrique', ex: 'hôpital, vaisseau, labo — muet sans fichier (la synthèse faisait nappe grave)', synth: false },
        { id: 'heartbeat', label: '💓 Battement de cœur',   ex: 'tension, boîte de nuit',        synth: true },
        { id: 'drip',      label: '💧 Gouttes',             ex: 'sous-sol, labo, sous l\'eau',   synth: true },
        { id: 'clock',     label: '🕰️ Tic-tac',             ex: 'bureau, tribunal, chambre',     synth: true },
    ];
    let files = {};

    async function load() {
        try { files = await fetch('../ambiance_sounds.php', { cache: 'no-store' }).then(r => r.json()); } catch (e) { files = {}; }
        render();
    }
    function render() {
        const tb = $('sndList'); if (!tb) return;
        tb.innerHTML = LAYERS.map(l => {
            const f = files[l.id];
            const state = f ? `<span class="badge bg-success">Enregistrement</span>`
                : l.synth ? `<span class="badge bg-secondary">Synthèse</span>`
                          : `<span class="badge bg-warning text-dark">Muet sans fichier</span>`;
            return `<tr>
              <td><div class="fw-semibold">${l.label}</div><div class="small text-muted">${esc(l.ex)}</div></td>
              <td>${state}${f ? `<audio controls preload="none" src="../${esc(f.url)}" style="display:block;height:32px;width:220px;margin-top:6px;"></audio>` : ''}</td>
              <td class="text-end text-nowrap">
                <label class="btn btn-sm btn-outline-primary mb-0">${f ? 'Remplacer' : 'Déposer'}
                  <input type="file" accept="audio/*,.mp3,.ogg,.wav,.m4a" data-layer="${l.id}" hidden></label>
                ${f ? `<button type="button" class="btn btn-sm btn-outline-danger" data-del="${l.id}">Retirer</button>` : ''}
              </td></tr>`;
        }).join('');
    }
    function bind() {
        const tb = $('sndList'); if (!tb) return;
        tb.addEventListener('change', async e => {
            const inp = e.target.closest('input[type=file][data-layer]'); if (!inp || !inp.files[0]) return;
            const fd = new FormData(); fd.append('layer', inp.dataset.layer); fd.append('file', inp.files[0]);
            const msg = $('sndMsg'); msg.textContent = 'Envoi…'; msg.className = 'small text-muted';
            try {
                const r = await fetch('../ambiance_sounds.php', { method: 'POST', body: fd }).then(x => x.json());
                if (r.error) throw new Error(r.error);
                msg.textContent = 'Enregistré ✅'; msg.className = 'small text-success';
            } catch (err) { msg.textContent = err.message; msg.className = 'small text-danger'; }
            load();
        });
        tb.addEventListener('click', async e => {
            const b = e.target.closest('[data-del]'); if (!b) return;
            await fetch('../ambiance_sounds.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', layer: b.dataset.del }) });
            load();
        });
    }
    document.addEventListener('DOMContentLoaded', () => { bind(); load(); });
})();
