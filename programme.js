// Régie : programme du spectacle actif (ordre des catégories préparé dans Paramètres → Spectacles).
// « Suivante » (ou touche P) charge la prochaine impro : catégorie choisie, durée et thème imposés s'il y en a.
// La progression est gardée sur ce PC (localStorage), par spectacle.
(function () {
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const mmss = sec => Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0');
    let show = null, cats = [], pos = 0, loadedShowId = null, changed = null;

    const key = () => 'registe_prog_' + show.id;
    const prog = () => (show && show.programme) || [];
    const catOf = it => cats.find(c => c.id === it.cat);
    const catName = it => (catOf(it) || {}).name || '(catégorie supprimée)';
    function detail(it) {
        const d = [];
        if (it.duree) d.push('⏱ ' + mmss(it.duree));
        if (it.theme) d.push('« ' + it.theme + ' »');
        return d.join(' · ');
    }

    function render() {
        const box = $('progBox');
        if (!box || !show) return;
        const date = show.date ? new Date(show.date + 'T12:00').toLocaleDateString('fr-CH', { day: 'numeric', month: 'short' }) : '';
        let html = `<div class="d-flex justify-content-between align-items-center gap-2 mb-1">
            <div class="fw-bold text-truncate" title="Spectacle actif">🎭 ${esc(show.name)}${date ? ' <span class="text-muted fw-normal small">· ' + esc(date) + '</span>' : ''}</div>
            <a href="admin/#spectacles" target="registe-reglages" class="small text-nowrap">Préparer</a></div>`;
        if (changed) {
            html += `<div class="alert alert-warning py-2 small mb-0">Le spectacle actif est maintenant « ${esc(changed)} ».
                <button type="button" class="btn btn-sm btn-warning ms-1" data-prog="reload">Recharger la régie</button></div>`;
        } else if (!prog().length) {
            html += '<div class="small text-muted">Pas de programme : choisis les catégories une par une, ou prépare l\'ordre dans <a href="admin/#spectacles" target="registe-reglages">Paramètres → Spectacles</a>.</div>';
        } else {
            const p = prog(), cur = p[pos - 1], next = p[pos];
            if (cur) html += `<div class="small mb-1"><span class="text-muted">En cours (${pos}/${p.length}) :</span> <b>${esc(catName(cur))}</b>
                ${cur.note ? '<div class="text-primary">📝 ' + esc(cur.note) + '</div>' : ''}</div>`;
            html += next
                ? `<button type="button" class="btn btn-warning w-100 text-start fw-bold" data-prog="next" title="Raccourci : P">
                     ▶ Suivante : ${esc(catName(next))}<span class="fw-normal small d-block">${esc(detail(next) || 'durée tirée, thème généré')}${next.note ? ' · 📝 ' + esc(next.note) : ''}</span></button>`
                : '<div class="alert alert-success py-2 small mb-0">🎉 Programme terminé.</div>';
            html += `<details class="mt-2 small"><summary class="text-muted">Programme complet (${p.length})</summary>
                <ol class="mb-1 ps-3 mt-1">${p.map((it, i) => `<li class="${i < pos - 1 ? 'text-muted text-decoration-line-through' : i === pos - 1 ? 'fw-bold' : ''}">
                    <a href="#" data-prog-i="${i}" class="link-dark text-decoration-none" title="Charger cette impro">${esc(catName(it))}</a>
                    ${detail(it) ? '<span class="text-muted">' + esc(detail(it)) + '</span>' : ''}</li>`).join('')}</ol>
                <button type="button" class="btn btn-link btn-sm p-0" data-prog="restart">↺ Recommencer au début</button></details>`;
        }
        box.innerHTML = html;
    }

    async function loadItem(i) {
        const it = prog()[i];
        if (!it) return;
        // Même liste (et même ordre) que le tirage de main.js : la valeur du select est l'index
        let list;
        try { list = await fetch('data/categories.json.php?' + Date.now(), { cache: 'no-store' }).then(r => r.json()); }
        catch (e) { return alert('Serveur injoignable'); }
        const idx = list.findIndex(c => c.id === it.cat);
        if (idx < 0) return alert('Cette catégorie n\'existe plus : corrige le programme dans Paramètres → Spectacles.');
        const sel = $('catSelect');
        if (!sel.querySelector(`option[value="${idx}"]`)) {           // catégorie désactivée : ajoutée pour l'occasion
            const o = document.createElement('option'); o.value = idx; o.textContent = list[idx].name; sel.appendChild(o);
        }
        sel.value = String(idx);
        window.__progOverride = { duree: it.duree || 0, theme: it.theme || '' };
        $('selectCatForm').requestSubmit();
        pos = i + 1;
        localStorage.setItem(key(), String(pos));
        render();
        if (window.RegisteKeys) window.RegisteKeys.toast(`📋 ${pos}/${prog().length} · ${catName(it)}`);
    }

    async function load() {
        try {
            const [d, c] = await Promise.all([
                fetch('shows.php?c=' + Date.now(), { cache: 'no-store' }).then(r => r.json()),
                fetch('data/categories.json.php?' + Date.now(), { cache: 'no-store' }).then(r => r.json()),
            ]);
            cats = c;
            const s = d.shows.find(x => x.id === d.active);
            if (loadedShowId === null) loadedShowId = d.active;
            if (d.active !== loadedShowId) { changed = s ? s.name : '?'; render(); return; }
            show = s;
            pos = Math.min(prog().length, +(localStorage.getItem(key()) || 0));
            render();
        } catch (e) { console.error('Programme', e); }
    }

    document.addEventListener('click', e => {
        const b = e.target.closest('[data-prog], [data-prog-i]');
        if (!b || !b.closest('#progBox')) return;
        e.preventDefault();
        if (b.dataset.progI !== undefined) return loadItem(+b.dataset.progI);
        const a = b.dataset.prog;
        if (a === 'next') loadItem(pos);
        if (a === 'reload') location.reload();
        if (a === 'restart' && confirm('Repartir de la première impro du programme ?')) { pos = 0; localStorage.setItem(key(), '0'); render(); }
    });

    window.Programme = { next: () => { if (show && !changed && pos < prog().length) loadItem(pos); }, reload: load };

    document.addEventListener('DOMContentLoaded', () => {
        load();
        if (window.RegisteKeys) window.RegisteKeys.KEYS['p'] = () => window.Programme.next();
    });
    // Retour depuis l'onglet Paramètres : programme modifié, ou autre spectacle activé
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') load(); });
})();
