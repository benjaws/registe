// Pages ouvertes depuis la régie dans l'onglet « registe-reglages » :
// « Retour à la régie » ferme cet onglet au lieu d'ouvrir une deuxième régie (qui jouerait en double).
(function () {
    'use strict';
    document.addEventListener('click', e => {
        const a = e.target.closest && e.target.closest('a[data-back-regie]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        let opener = null;
        try { opener = window.opener && !window.opener.closed && window.opener.location.pathname ? window.opener : null; } catch (err) { opener = null; }
        if (!opener) return;                       // ouverte directement : lien normal
        e.preventDefault();
        try { opener.focus(); } catch (err) {}
        window.close();
        setTimeout(() => { location.href = a.href; }, 200);   // si le navigateur refuse de fermer
    });
})();
