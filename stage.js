// Plan de scène : dessin de la photo du plateau avec la zone de chaque projecteur.
// Partagé par scene.php (téléphone) et les Paramètres.
(function () {
    const COLORS = ['#ff4d4d', '#2ec4ff', '#ffd23f', '#5ee36a', '#c77dff', '#ff9f1c', '#00e5c0', '#ff5fa2',
                    '#9bff3c', '#6c8bff', '#ffb3a7', '#b8f2e6'];
    const color = n => COLORS[(n - 1) % COLORS.length];

    // Masque basse résolution : mw × mh bits, 4 bits par caractère hexadécimal
    function encodeMask(bits) {
        let s = '';
        for (let i = 0; i < bits.length; i += 4) {
            s += ((bits[i] << 3) | ((bits[i + 1] || 0) << 2) | ((bits[i + 2] || 0) << 1) | (bits[i + 3] || 0)).toString(16);
        }
        return s;
    }
    function decodeMask(hex, mw, mh) {
        const out = new Uint8Array(mw * mh);
        for (let i = 0; i < out.length; i++) {
            const c = parseInt(hex[i >> 2] || '0', 16);
            out[i] = (c >> (3 - (i & 3))) & 1;
        }
        return out;
    }

    // Dessine la photo + les zones. opts : { only: id, strong: bool (image pour l'IA), labels: bool }
    function draw(canvas, img, fixtures, opts = {}) {
        const W = canvas.width = img.naturalWidth || img.videoWidth || img.width;
        const H = canvas.height = img.naturalHeight || img.videoHeight || img.height;
        const g = canvas.getContext('2d');
        g.drawImage(img, 0, 0, W, H);
        if (!opts.strong) { g.fillStyle = 'rgba(0,0,0,.25)'; g.fillRect(0, 0, W, H); }
        const lw = Math.max(2, Math.round(W / (opts.strong ? 260 : 400)));
        const list = Object.entries(fixtures || {}).filter(([id, f]) => f.seen && f.mask && (!opts.only || opts.only === id));
        list.forEach(([, f]) => {
            const m = decodeMask(f.mask, f.mw, f.mh), cw = W / f.mw, ch = H / f.mh, c = color(f.n);
            g.fillStyle = c; g.globalAlpha = opts.strong ? 0.12 : 0.28;
            g.beginPath();                                   // un seul remplissage : pas de liseré entre les cases
            for (let y = 0; y < f.mh; y++) for (let x = 0; x < f.mw; x++) {
                if (m[y * f.mw + x]) g.rect(x * cw, y * ch, cw, ch);
            }
            g.fill();
            // Contour : bords entre une case allumée et une case éteinte
            g.globalAlpha = 1; g.strokeStyle = c; g.lineWidth = lw; g.beginPath();
            const on = (x, y) => x >= 0 && y >= 0 && x < f.mw && y < f.mh && m[y * f.mw + x];
            for (let y = 0; y < f.mh; y++) for (let x = 0; x < f.mw; x++) {
                if (!on(x, y)) continue;
                if (!on(x - 1, y)) { g.moveTo(x * cw, y * ch); g.lineTo(x * cw, (y + 1) * ch); }
                if (!on(x + 1, y)) { g.moveTo((x + 1) * cw, y * ch); g.lineTo((x + 1) * cw, (y + 1) * ch); }
                if (!on(x, y - 1)) { g.moveTo(x * cw, y * ch); g.lineTo((x + 1) * cw, y * ch); }
                if (!on(x, y + 1)) { g.moveTo(x * cw, (y + 1) * ch); g.lineTo((x + 1) * cw, (y + 1) * ch); }
            }
            g.stroke();
        });
        g.globalAlpha = 1;
        // Numéros (et étiquettes) au centre de chaque tache
        const r = Math.max(14, Math.round(W / 45));
        list.forEach(([, f]) => {
            const x = f.cx * W, y = f.cy * H;
            g.beginPath(); g.arc(x, y, r, 0, Math.PI * 2);
            g.fillStyle = color(f.n); g.fill(); g.lineWidth = Math.max(2, r / 6); g.strokeStyle = '#000'; g.stroke();
            g.fillStyle = '#000'; g.font = `800 ${Math.round(r * 1.1)}px system-ui, sans-serif`;
            g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(String(f.n), x, y + 1);
            if (opts.labels && f.label) {
                g.font = `700 ${Math.round(r * 0.8)}px system-ui, sans-serif`;
                const t = f.label, tw = g.measureText(t).width + r * 0.8;
                g.fillStyle = 'rgba(0,0,0,.75)'; g.fillRect(x - tw / 2, y + r * 1.25, tw, r * 1.25);
                g.fillStyle = '#fff'; g.fillText(t, x, y + r * 1.9);
            }
        });
    }

    window.Stage = { color, encodeMask, decodeMask, draw };
})();
