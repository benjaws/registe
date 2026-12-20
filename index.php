<?php require __DIR__ . '/auth.php'; $logged = current_account(); ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Régiste — la régie tout-en-un pour vos spectacles d'impro</title>
    <meta name="description" content="Régiste : chrono synchronisé, lumières DMX, musique, ambiances et plan de scène. L'outil de régie des petites compagnies de théâtre d'improvisation.">
    <link rel="icon" type="image/svg+xml" href="favicon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="app.css?v=4" rel="stylesheet">
    <style>
        .nav-bar { display:flex; align-items:center; gap:14px; padding:18px 0; }
        .nav-bar .brand { font-size:1.4rem; }
        .hero { padding:60px 0 40px; text-align:center; }
        .hero h1 { font-size:clamp(2rem,5vw,3.4rem); font-weight:800; letter-spacing:-.03em; line-height:1.05; color:var(--accent-ink); }
        .hero .lead { font-size:1.2rem; color:var(--muted); max-width:640px; margin:18px auto 28px; }
        .hero .cta { display:flex; gap:12px; justify-content:center; flex-wrap:wrap; }
        .pill { display:inline-block; background:#fff7d6; color:#8a6d00; border:1px solid #ecd77a; padding:6px 14px; border-radius:999px; font-weight:600; font-size:.85rem; }
        .features { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:18px; margin:30px 0 60px; }
        .feature { background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:22px; box-shadow:var(--shadow); }
        .feature .ic { font-size:1.9rem; }
        .feature h3 { font-size:1.1rem; font-weight:700; margin:10px 0 6px; }
        .feature p { color:var(--muted); font-size:.95rem; margin:0; }
        .footer { text-align:center; color:var(--muted); padding:30px 0 50px; font-size:.9rem; }
        .usedby { display:flex; flex-direction:column; align-items:center; gap:14px; padding:38px 20px; margin:10px 0 40px; background:#fff; border:1px solid var(--border); border-radius:var(--radius); box-shadow:var(--shadow); }
        .usedby .label { text-transform:uppercase; letter-spacing:.2em; font-size:.75rem; font-weight:700; color:var(--muted); }
        .usedby img { height:64px; width:auto; }
        .usedby a.studio { display:inline-flex; align-items:center; }
        .credit { margin-top:6px; font-size:.95rem; color:var(--accent-ink); }
        .credit a { color:var(--accent-ink); font-weight:600; }
        .mock { max-width:760px; margin:10px auto 0; border-radius:18px; border:1px solid var(--border); box-shadow:var(--shadow-hover); overflow:hidden; background:#0b0d10; color:#eee; }
        .mock .bar { display:flex; gap:6px; padding:10px 14px; background:#15181d; }
        .mock .bar span { width:11px; height:11px; border-radius:50%; background:#3a4049; }
        .mock .bar .url { margin-left:10px; background:#23272e; color:#8b97a3; font-size:.72rem; padding:3px 12px; border-radius:999px; }
        .mock .screen { padding:22px 20px; text-align:left; }
        .mock .screen .big { font-size:2.9rem; font-weight:800; letter-spacing:-.02em; color:#eec41e; font-variant-numeric:tabular-nums; line-height:1; }
        .mock .screen .sub { color:#8b97a3; text-transform:uppercase; letter-spacing:.2em; font-size:.72rem; margin-top:8px; }
        .mock-top { color:#c7d0da; font-size:.92rem; margin-bottom:14px; }
        .mock-top strong { color:#eec41e; }
        .mock-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
        .mock-tile { background:#15181d; border:1px solid #23272e; border-radius:14px; padding:18px; text-align:center; }
        .swatches { display:flex; gap:9px; justify-content:center; margin-bottom:14px; }
        .swatches span { width:32px; height:32px; border-radius:9px; box-shadow:inset 0 0 0 1px rgba(255,255,255,.08); }
        .meter { height:9px; background:#23272e; border-radius:999px; overflow:hidden; margin-bottom:12px; }
        .meter i { display:block; height:100%; background:linear-gradient(90deg,#38424d,#eec41e); }
        .mock-foot { margin-top:14px; color:#8b97a3; font-size:.85rem; display:flex; align-items:center; gap:8px; }
        .mock-foot b { color:#c7d0da; font-weight:600; }
        .mock-foot .spot { margin-left:auto; background:#1db954; color:#04210f; padding:2px 10px; border-radius:999px; font-size:.72rem; font-weight:700; }
        .section-title { text-align:center; margin:70px 0 8px; font-weight:800; letter-spacing:-.02em; color:var(--accent-ink); font-size:clamp(1.5rem,3.2vw,2.1rem); }
        .section-sub { text-align:center; color:var(--muted); max-width:620px; margin:0 auto 26px; }
        .steps { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:18px; counter-reset:step; }
        .step { background:#fff; border:1px solid var(--border); border-radius:var(--radius); padding:22px 22px 20px; box-shadow:var(--shadow); position:relative; }
        .step::before { counter-increment:step; content:counter(step); display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px; border-radius:50%; background:var(--accent); color:var(--accent-ink); font-weight:800; margin-bottom:10px; }
        .step h3 { font-size:1.05rem; font-weight:700; margin:0 0 6px; }
        .step p { color:var(--muted); font-size:.95rem; margin:0; }
        .feature .tag { display:inline-block; margin-left:6px; background:#fff7d6; color:#8a6d00; border:1px solid #ecd77a; border-radius:999px; font-size:.68rem; font-weight:700; padding:1px 8px; vertical-align:middle; text-transform:uppercase; letter-spacing:.05em; }
        .gear { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:14px; }
        .gear div { background:#fff; border:1px solid var(--border); border-radius:var(--radius-sm); padding:16px 18px; }
        .gear b { display:block; color:var(--accent-ink); margin-bottom:4px; }
        .gear span { color:var(--muted); font-size:.92rem; }
        .gear .opt { font-size:.7rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:#8a6d00; }
        .news { max-width:760px; margin:0 auto; list-style:none; padding:0; }
        .news li { display:grid; grid-template-columns:110px 1fr; gap:16px; padding:16px 0; border-bottom:1px solid var(--border); }
        .news li:last-child { border-bottom:0; }
        .news time { font-weight:700; color:var(--accent-ink); font-size:.9rem; padding-top:2px; }
        .news b { color:var(--accent-ink); }
        .news p { margin:2px 0 0; color:var(--muted); font-size:.95rem; }
        .faq { max-width:760px; margin:0 auto; }
        .faq details { background:#fff; border:1px solid var(--border); border-radius:var(--radius-sm); padding:14px 18px; margin-bottom:10px; }
        .faq summary { font-weight:600; color:var(--accent-ink); cursor:pointer; }
        .faq details p { color:var(--muted); margin:10px 0 0; font-size:.95rem; }
        .nav-links { display:flex; gap:18px; margin-left:auto; margin-right:8px; font-size:.92rem; }
        .nav-links a { color:var(--muted); text-decoration:none; font-weight:500; }
        .nav-links a:hover { color:var(--accent-ink); }
        @media (max-width:760px){ .nav-links { display:none; } .news li { grid-template-columns:1fr; gap:4px; } }
        @media (max-width:480px){ .mock-grid { grid-template-columns:1fr; } }
    </style>
</head>
<body>
<div class="container" style="max-width:1080px;">

    <nav class="nav-bar">
        <div class="brand"><img src="logo.svg" class="brand-logo" alt=""> Régiste</div>
        <div class="nav-links">
            <a href="#fonctionnement">Comment ça marche</a>
            <a href="#fonctions">Fonctions</a>
            <a href="#nouveautes">Nouveautés</a>
            <a href="#faq">Questions</a>
        </div>
        <div class="header-actions">
            <?php if ($logged): ?>
                <a href="regie.php" class="btn btn-primary btn-sm">Ouvrir la régie</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline-primary btn-sm">Se connecter</a>
                <a href="signup.php" class="btn btn-primary btn-sm">Créer un compte</a>
            <?php endif; ?>
        </div>
    </nav>

    <section class="hero">
        <span class="pill">Pour les compagnies d'impro</span>
        <h1>La régie de vos spectacles,<br>depuis votre navigateur.</h1>
        <p class="lead">Une seule personne en régie, un ordinateur, et c'est tout le spectacle qui suit&nbsp;: le chrono sur une tablette côté scène, les lumières, la musique, le tirage des catégories et les ambiances. Rien à installer&nbsp;: tout se passe dans le navigateur.</p>
        <div class="cta">
            <?php if ($logged): ?>
                <a href="regie.php" class="btn btn-primary btn-lg">Ouvrir ma régie</a>
            <?php else: ?>
                <a href="signup.php" class="btn btn-primary btn-lg">Créer un compte gratuit</a>
                <a href="login.php" class="btn btn-outline-primary btn-lg">Se connecter</a>
            <?php endif; ?>
        </div>

        <div class="mock">
            <div class="bar"><span></span><span></span><span></span><div class="url">registe.ch</div></div>
            <div class="screen">
                <div class="mock-top">🎲 Catégorie&nbsp;: <strong>Comparée</strong> · 2 impros · durée 2:00</div>
                <div class="mock-grid">
                    <div class="mock-tile">
                        <div class="big">1:30</div>
                        <div class="sub">Chrono en cours</div>
                    </div>
                    <div class="mock-tile">
                        <div class="swatches">
                            <span style="background:#f4e6bd"></span>
                            <span style="background:#ffd24d"></span>
                            <span style="background:#e4405f"></span>
                            <span style="background:#3aa0ff"></span>
                        </div>
                        <div class="meter"><i style="width:68%"></i></div>
                        <div class="sub">Lumières DMX</div>
                    </div>
                </div>
                <div class="mock-foot">▶ <b>Musique de transition</b><span class="spot">Spotify</span></div>
            </div>
        </div>
    </section>

    <h2 class="section-title" id="fonctionnement">Comment ça marche</h2>
    <p class="section-sub">De l'inscription au premier spectacle, en quatre étapes.</p>
    <section class="steps">
        <div class="step"><h3>Créez le compte de votre compagnie</h3><p>Une demande suffit. Elle est validée par l'équipe et vous recevez un e-mail dès que le compte est ouvert.</p></div>
        <div class="step"><h3>Préparez votre spectacle</h3><p>Dans les Paramètres&nbsp;: vos catégories d'impro et leurs durées, vos musiques, vos projecteurs et le programme de la soirée.</p></div>
        <div class="step"><h3>Branchez et cartographiez</h3><p>Reliez l'interface DMX au PC de régie, puis filmez le plateau avec votre téléphone&nbsp;: Régiste repère tout seul ce qu'éclaire chaque projecteur.</p></div>
        <div class="step"><h3>Jouez</h3><p>La régie s'ouvre sur l'ordinateur, le chrono sur une tablette posée côté scène. Tout reste synchronisé pendant le spectacle.</p></div>
    </section>

    <h2 class="section-title" id="fonctions">Tout ce que fait Régiste</h2>
    <p class="section-sub">Prenez seulement ce qui vous sert&nbsp;: chaque fonction marche aussi sans les autres.</p>
    <section class="features">
        <div class="feature"><div class="ic">⏱️</div><h3>Chrono synchronisé</h3><p>Un écran plein écran pour la tablette côté scène, synchronisé avec la régie, qui change de couleur dans les dernières secondes. Depuis la tablette, on peut aussi lancer la fin d'impro ou couper le son.</p></div>
        <div class="feature"><div class="ic">🎲</div><h3>Catégories, thèmes et programme</h3><p>Tirez vos catégories avec leurs durées, générez des thèmes et gardez l'historique de la soirée. Avec un programme préparé, il suffit de passer à l'impro suivante.</p></div>
        <div class="feature"><div class="ic">💡</div><h3>Lumières DMX</h3><p>Couleurs, intensité, noir complet et retour au blanc chaud pilotent vos projecteurs RGB ou RGBW. La fin d'impro déclenche toute seule son effet lumière.</p></div>
        <div class="feature"><div class="ic">🎵</div><h3>Musique et Spotify</h3><p>Vos musiques de transition, avec des fondus et un fond sonore à part. Vous pouvez connecter Spotify pour piloter vos playlists sans quitter la régie.</p></div>
        <div class="feature"><div class="ic">🎭</div><h3>Ambiances <span class="tag">nouveau</span></h3><p>Tapez un lieu («&nbsp;forêt&nbsp;», «&nbsp;sous-marin&nbsp;»…)&nbsp;: Régiste allume les lumières et lance le fond sonore qui vont avec. Une trentaine de lieux sont prêts, et l'IA invente ceux qu'elle ne connaît pas.</p></div>
        <div class="feature"><div class="ic">📱</div><h3>Plan de scène au téléphone <span class="tag">nouveau</span></h3><p>Scannez un QR code et filmez le plateau. Régiste découvre la zone que couvre chaque projecteur (jardin, cour, face, contre…) et répartit les couleurs en conséquence.</p></div>
        <div class="feature"><div class="ic">🎬</div><h3>Séquences</h3><p>Programmez des enchaînements de lumières, de sons, d'attentes et de «&nbsp;GO&nbsp;». Lancez-les d'une touche, en boucle ou automatiquement au début et à la fin d'une impro.</p></div>
        <div class="feature"><div class="ic">🗂️</div><h3>Plusieurs spectacles <span class="tag">nouveau</span></h3><p>Préparez chaque spectacle à l'avance, avec ses projecteurs, son plan, ses séquences et son programme. Au moment de jouer, vous passez de l'un à l'autre en un clic.</p></div>
        <div class="feature"><div class="ic">🎛️</div><h3>Boutons physiques</h3><p>Pas de souris en plein spectacle&nbsp;: des raccourcis clavier pour tout, et la prise en charge d'un boîtier à touches (Mirabox&nbsp;293S) dont les écrans affichent l'état en direct.</p></div>
    </section>

    <h2 class="section-title">Ce qu'il vous faut</h2>
    <p class="section-sub">Le minimum, c'est un ordinateur. Le reste dépend de ce que vous voulez piloter.</p>
    <section class="gear">
        <div><b>💻 Un ordinateur de régie</b><span>Avec Google Chrome ou Microsoft Edge, indispensables pour piloter les lumières et le boîtier à touches.</span></div>
        <div><span class="opt">Pour le chrono</span><b>📟 Une tablette</b><span>Elle sert d'écran côté scène. N'importe quel navigateur fait l'affaire.</span></div>
        <div><span class="opt">Pour les lumières</span><b>🔌 Une interface DMX USB</b><span>Une Enttec DMX USB PRO branchée sur l'ordinateur, puis vos projecteurs RGB ou RGBW.</span></div>
        <div><span class="opt">Pour le plan de scène</span><b>📱 Un téléphone</b><span>Pour filmer le plateau, sans compte ni mot de passe&nbsp;: le QR code suffit.</span></div>
    </section>

    <h2 class="section-title" id="nouveautes">Nouveautés</h2>
    <p class="section-sub">Régiste évolue au fil des spectacles du Studio Sous-Gare.</p>
    <ul class="news">
        <li><time>Décembre 2026</time><div><b>Plan de scène filmé au téléphone</b><p>Régiste repère la zone de chaque projecteur. Il suffit d'un QR code temporaire, et le téléphone n'a besoin d'aucun mot de passe. Les ambiances suivent désormais la scène, de jardin à cour.</p></div></li>
        <li><time>Décembre 2026</time><div><b>Spectacles préparés à l'avance</b><p>Chaque spectacle garde ses projecteurs, son plan, ses séquences et son programme d'impros, et la régie sait où vous en êtes dans la soirée.</p></div></li>
        <li><time>Décembre 2026</time><div><b>Son plus fin</b><p>Les curseurs de volume sont désormais progressifs, pour régler finement les passages à faible volume.</p></div></li>
        <li><time>Novembre 2026</time><div><b>Ambiances</b><p>Un lieu tapé devient un éclairage et un fond sonore. L'IA invente ceux qu'elle ne connaît pas, et Régiste les retient pour la fois suivante.</p></div></li>
        <li><time>Novembre 2026</time><div><b>Boîtier à touches et séquences</b><p>Prise en charge du Mirabox&nbsp;293S, séquences programmables, raccourcis clavier et Spotify intégré à la régie.</p></div></li>
    </ul>

    <h2 class="section-title" id="faq">Questions fréquentes</h2>
    <section class="faq" style="margin-bottom:50px;">
        <details><summary>Combien ça coûte&nbsp;?</summary><p>Rien. Régiste est gratuit pour les compagnies d'impro, et son code est libre (licence MIT).</p></details>
        <details><summary>Pourquoi faut-il attendre une validation&nbsp;?</summary><p>Chaque demande est relue par l'équipe pour éviter les faux comptes. Vous recevez un e-mail dès que le vôtre est activé, en général rapidement.</p></details>
        <details><summary>Je n'ai pas de projecteurs DMX, ça vaut le coup&nbsp;?</summary><p>Oui&nbsp;: le chrono sur tablette, le tirage des catégories, le programme et la musique marchent sans aucun matériel lumière.</p></details>
        <details><summary>Faut-il une connexion Internet pendant le spectacle&nbsp;?</summary><p>Oui. Régiste fonctionne en ligne&nbsp;: si la salle n'a pas de Wi-Fi fiable, le partage de connexion d'un téléphone suffit.</p></details>
        <details><summary>Mes données sont-elles partagées avec d'autres compagnies&nbsp;?</summary><p>Non. Chaque compagnie ne voit que ses propres catégories, musiques, projecteurs et spectacles.</p></details>
    </section>

    <div class="text-center" style="margin-bottom:60px;">
        <?php if (!$logged): ?>
            <a href="signup.php" class="btn btn-primary btn-lg">Démarrer avec ma compagnie</a>
            <p class="text-muted mt-2" style="font-size:.9rem;">Gratuit. La demande est validée par l'équipe et vous êtes prévenu par e-mail.</p>
        <?php else: ?>
            <a href="regie.php" class="btn btn-primary btn-lg">Ouvrir ma régie</a>
        <?php endif; ?>
    </div>

    <div class="usedby">
        <div class="label">Utilisé par</div>
        <a href="https://studio-sous-gare.ch" target="_blank" rel="noopener" class="studio">
            <img src="studio-sous-gare.webp" alt="Studio Sous-Gare">
        </a>
        <p class="credit mb-0">
            Un produit conçu et utilisé par le <a href="https://studio-sous-gare.ch" target="_blank" rel="noopener">Studio Sous-Gare</a>,<br>
            créé par <a href="https://studio-sous-gare.ch/benjamin-boury-jamot.html" target="_blank" rel="noopener">Benjamin Boury-Jamot</a>.
        </p>
    </div>

    <div class="footer">
        Régiste — un outil pour les compagnies de théâtre d'improvisation. ·
        <a href="login.php">Connexion</a>
    </div>
</div>
</body>
</html>
