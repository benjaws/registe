// Paramètres → Spectacles : liste, création (vide ou copie), spectacle actif, programme (ordre des catégories)
(function () {
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let shows = [], active = null, cats = [], editId = null, items = [], saveTimer = null;

    const api = body => fetch('../shows.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
        .then(async r => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.error || 'HTTP ' + r.status); return d; });
    const fmtDate = d => d ? new Date(d + 'T12:00').toLocaleDateString('fr-CH', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) : '';
    const label = s => s.name + (s.date ? ' — ' + fmtDate(s.date) : '');
    const mmss = sec => sec ? Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0') : '';
    function parseDur(v) {
        v = String(v || '').trim();
        if (!v) return 0;
        const m = /^(\d{1,2})(?::(\d{1,2}))?$/.exec(v);
        if (!m) return null;
        return m[2] === undefined ? +m[1] * 60 : +m[1] * 60 + +m[2];
    }
    const catName = id => (cats.find(c => c.id === id) || {}).name || '(catégorie supprimée)';

    function set(d) { shows = d.shows; active = d.active; render(); }

    function render() {
        const bar = $('showBarSelect');
        bar.innerHTML = shows.map(s => `<option value="${esc(s.id)}"${s.id === active ? ' selected' : ''}>${esc(label(s))}</option>`).join('');
        $('showNewForm').elements.from.innerHTML = '<option value="">Vide</option>' +
            shows.map(s => `<option value="${esc(s.id)}"${s.id === active ? ' selected' : ''}>Copie de « ${esc(s.name)} »</option>`).join('');
        $('showList').innerHTML = shows.map(s => `
            <div class="list-group-item d-flex flex-wrap align-items-center gap-2${s.id === editId ? ' list-group-item-light' : ''}" data-id="${esc(s.id)}">
                <div class="flex-grow-1">
                    <div class="fw-bold">${esc(s.name)} ${s.id === active ? '<span class="badge bg-success ms-1">actif</span>' : ''}</div>
                    <div class="small text-muted">${esc([fmtDate(s.date), s.venue].filter(Boolean).join(' · ') || 'sans date')} ·
                        ${s.fixtures} projecteur(s) · ${s.mapped ? 'plan de scène ✓' : 'pas de plan'} · ${s.sequences} séquence(s) ·
                        ${s.programme.length} impro(s) au programme</div>
                </div>
                <div class="btn-group btn-group-sm">
                    ${s.id === active ? '' : '<button class="btn btn-success" data-act="activate">Activer</button>'}
                    <button class="btn btn-outline-primary" data-act="prog">📋 Programme</button>
                    <button class="btn btn-outline-secondary" data-act="edit" title="Renommer, date, lieu">✏️</button>
                    ${shows.length > 1 ? '<button class="btn btn-outline-danger" data-act="delete" title="Supprimer">🗑</button>' : ''}
                </div>
            </div>`).join('');
        if (!editId || !shows.some(s => s.id === editId)) editId = active;
        const s = shows.find(x => x.id === editId);
        if (s && !saveTimer) { items = s.programme.map(x => ({ ...x })); $('progShowName').textContent = s.name; renderItems(); }
    }

    function renderItems() {
        const opts = sel => cats.map(c => `<option value="${esc(c.id)}"${c.id === sel ? ' selected' : ''}>${esc(c.name)}</option>`).join('')
            + (cats.some(c => c.id === sel) ? '' : `<option value="${esc(sel)}" selected>(catégorie supprimée)</option>`);
        $('progItems').innerHTML = items.length ? items.map((it, i) => `
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2 p-2 bg-white rounded-3 border" data-i="${i}">
                <span class="fw-bold text-muted" style="width:1.8em;text-align:right">${i + 1}.</span>
                <select class="form-select form-select-sm" data-k="cat" style="width:auto;min-width:180px;flex:1 1 180px">${opts(it.cat)}</select>
                <input class="form-control form-control-sm" data-k="duree" value="${esc(mmss(it.duree))}" placeholder="durée" title="m:ss — vide : tirée au sort" style="width:110px">
                <input class="form-control form-control-sm" data-k="theme" value="${esc(it.theme)}" placeholder="thème (généré)" style="flex:2 1 160px;width:auto">
                <input class="form-control form-control-sm" data-k="note" value="${esc(it.note)}" placeholder="note (joueurs, consigne…)" style="flex:2 1 160px;width:auto">
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-secondary" data-mv="-1" ${i ? '' : 'disabled'} title="Monter">↑</button>
                    <button type="button" class="btn btn-outline-secondary" data-mv="1" ${i < items.length - 1 ? '' : 'disabled'} title="Descendre">↓</button>
                    <button type="button" class="btn btn-outline-danger" data-del title="Retirer">×</button>
                </div>
            </div>`).join('') : '<div class="text-muted small">Programme vide : ajoute la première catégorie ci-dessous.</div>';
    }

    function save() {
        clearTimeout(saveTimer);
        $('progSaved').textContent = 'Enregistrement…';
        saveTimer = setTimeout(async () => {
            try {
                const d = await api({ action: 'programme', id: editId, items });
                saveTimer = null; set(d);
                $('progSaved').textContent = '✓ Enregistré';
            } catch (e) { saveTimer = null; $('progSaved').textContent = '⚠ ' + e.message; }
        }, 400);
    }

    $('progItems').addEventListener('change', e => {
        const row = e.target.closest('[data-i]'), k = e.target.dataset.k;
        if (!row || !k) return;
        const it = items[+row.dataset.i];
        if (k === 'duree') {
            const d = parseDur(e.target.value);
            if (d === null) { e.target.classList.add('is-invalid'); $('progSaved').textContent = '⚠ Durée : m:ss (ex. 3:30) ou minutes'; return; }
            e.target.classList.remove('is-invalid');
            it.duree = d; e.target.value = mmss(d);
        } else it[k] = e.target.value;
        save();
    });
    $('progItems').addEventListener('click', e => {
        const row = e.target.closest('[data-i]'); if (!row) return;
        const i = +row.dataset.i;
        if (e.target.dataset.mv) {
            const j = i + +e.target.dataset.mv;
            [items[i], items[j]] = [items[j], items[i]];
        } else if ('del' in e.target.dataset) items.splice(i, 1);
        else return;
        renderItems(); save();
    });
    $('progAddBtn').addEventListener('click', () => {
        const cat = $('progAddCat').value; if (!cat) return;
        items.push({ cat, duree: 0, theme: '', note: '' });
        renderItems(); save();
    });

    $('showList').addEventListener('click', async e => {
        const b = e.target.closest('[data-act]'); if (!b) return;
        const id = b.closest('[data-id]').dataset.id, s = shows.find(x => x.id === id);
        try {
            if (b.dataset.act === 'activate') return activate(id);
            if (b.dataset.act === 'prog') { editId = id; render(); $('progEditor').scrollIntoView({ behavior: 'smooth' }); return; }
            if (b.dataset.act === 'edit') {
                const name = prompt('Nom du spectacle', s.name); if (name === null) return;
                const date = prompt('Date (AAAA-MM-JJ, vide = sans date)', s.date); if (date === null) return;
                const venue = prompt('Lieu', s.venue); if (venue === null) return;
                set(await api({ action: 'update', id, name, date: date.trim(), venue, notes: s.notes }));
            }
            if (b.dataset.act === 'delete') {
                if (!confirm(`Supprimer « ${s.name} » avec ses ${s.fixtures} projecteur(s), son plan de scène, ses ${s.sequences} séquence(s) et son programme ?`)) return;
                const wasActive = id === active;
                set(await api({ action: 'delete', id }));
                if (wasActive) location.reload();
            }
        } catch (err) { alert(err.message); }
    });

    // Changer de spectacle actif : toute la page (projecteurs, séquences, plan) suit
    async function activate(id) {
        try { await api({ action: 'activate', id }); } catch (e) { return alert(e.message); }
        const tab = document.querySelector('#adminTab .nav-link.active');
        const hash = { 'shows-tab': '#spectacles', 'fixture-tab': '#plan', 'dock-tab': '#dock' }[tab && tab.id] || '';
        history.replaceState(null, '', location.pathname + hash);
        location.reload();
    }
    $('showBarSelect').addEventListener('change', e => activate(e.target.value));

    $('showNewForm').addEventListener('submit', async e => {
        e.preventDefault();
        const f = e.target;
        try {
            const d = await api({ action: 'create', name: f.elements.name.value, date: f.elements.date.value,
                                  venue: f.elements.venue.value, from: f.elements.from.value });
            f.reset(); editId = d.id; set(d);
        } catch (err) { alert(err.message); }
    });

    async function load() {
        try {
            const [d, c] = await Promise.all([
                fetch('../shows.php?c=' + Date.now(), { cache: 'no-store' }).then(r => r.json()),
                fetch('../data/categories.json.php?' + Date.now(), { cache: 'no-store' }).then(r => r.json()),
            ]);
            cats = c.slice().sort((a, b) => a.name.localeCompare(b.name, 'fr'));
            $('progAddCat').innerHTML = cats.map(x => `<option value="${esc(x.id)}">${esc(x.name)}${x.active === false ? ' (inactive)' : ''}</option>`).join('');
            set(d);
        } catch (e) { console.error('Spectacles', e); }
    }
    load();
    // Nouvelles catégories ajoutées dans l'autre onglet
    document.getElementById('shows-tab').addEventListener('shown.bs.tab', load);
})();
