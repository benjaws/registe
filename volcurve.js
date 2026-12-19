// Courbe de volume : la position d'un curseur (0–100 %) n'est pas le volume réel.
// Gain = position³ : réglage fin en bas, le volume monte de plus en plus vite vers le haut.
// (50 % ≈ un huitième du volume maximal, 80 % ≈ la moitié.)
window.RegisteVol = {
    gain: p => Math.pow(Math.max(0, Math.min(100, +p || 0)) / 100, 3),
    pos: g => Math.round(Math.cbrt(Math.max(0, Math.min(1, +g || 0))) * 100),
};
