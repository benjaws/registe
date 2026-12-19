// Curseur vertical de volume de la carte Musique : pilote la source active (lecteur local ou Spotify).
(function () {
    'use strict';
    const $ = id => document.getElementById(id);
    document.addEventListener('DOMContentLoaded', () => {
        const fader = $('musicVol'), label = $('musicVolLevel'), local = $('musicPlayer'), sp = $('spVol');
        if (!fader || !local) return;
        const isSpotify = () => { const m = $('spMini'); return !!m && m.style.display !== 'none'; };
        const current = () => isSpotify() && sp ? +sp.value : RegisteVol.pos(local.volume);
        const show = v => { fader.value = String(v); label.textContent = v + '%'; };
        const refresh = () => show(current());

        fader.addEventListener('input', () => {
            const v = +fader.value;
            label.textContent = v + '%';
            if (isSpotify() && sp) { sp.value = String(v); sp.dispatchEvent(new Event('input')); }
            else local.volume = RegisteVol.gain(v);
        });
        // Volume changé ailleurs (flèches ↑ ↓, fondu, commandes natives du lecteur)
        local.addEventListener('volumechange', () => { if (!isSpotify()) refresh(); });
        if (sp) sp.addEventListener('input', () => { if (isSpotify()) refresh(); });
        document.addEventListener('registe:musictab', refresh);
        refresh();

        // Fond sonore (le gain est appliqué par ambiance.js) : on affiche juste le pourcentage
        const amb = $('ambVol'), ambLabel = $('ambVolLevel');
        if (amb && ambLabel) {
            const showAmb = () => { ambLabel.textContent = amb.value + '%'; };
            amb.addEventListener('input', showAmb);
            showAmb();
        }
    });
})();
