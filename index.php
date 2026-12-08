<?php
require_once __DIR__ . '/includes/helpers.php';

if (file_exists(__DIR__ . '/config/db_connect.php')) {
    require_once __DIR__ . '/config/db_connect.php';
} elseif (file_exists(__DIR__ . '/config/database.php')) {
    require_once __DIR__ . '/config/database.php';
} else {
    http_response_code(500);
    exit('Database configuration file not found.');
}

// Get all ACTIVE franchises
$stmt = $pdo->prepare("
    SELECT * FROM franchises
    WHERE status = 'active'
    ORDER BY name ASC
");
$stmt->execute();
$franchises = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_franchises = count($franchises);
?>
<!DOCTYPE html>
<html lang="tl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>HABHAB | Discover Your Next Favorite</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
*, *::before, *::after {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html, body {
    overflow-x: hidden;
    max-width: 100%;
}

body {
    background: #0b0b0b;
    color: #f5f5f5;
    font-family: 'Inter', sans-serif;
    -webkit-text-size-adjust: 100%;
}

a {
    text-decoration: none;
    color: inherit;
}

.container {
    width: 92%;
    max-width: 1250px;
    margin: auto;
}

/* HERO */
.hero {
    position: relative;
    min-height: 480px;
    overflow: hidden;
    display: flex;
    align-items: center;
    background:
        radial-gradient(circle at 85% 40%, rgba(255,255,255,.10), transparent 27%),
        linear-gradient(120deg, #1c1c1c, #090909 75%);
    border-bottom: 1px solid #292929;
}

.hero::before {
    content: "";
    position: absolute;
    width: 400px;
    height: 400px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 50%;
    right: 5%;
    top: 40px;
    box-shadow:
        0 0 0 35px rgba(255,255,255,.015),
        0 0 0 75px rgba(255,255,255,.012);
    pointer-events: none;
}

.hero::after {
    content: "H";
    position: absolute;
    right: 10%;
    top: 30px;
    font-size: 350px;
    line-height: 1;
    font-weight: 900;
    color: rgba(255,255,255,.035);
    pointer-events: none;
}

.hero-content {
    position: relative;
    z-index: 2;
    width: 92%;
    max-width: 1250px;
    margin: auto;
    padding: 70px 0;
}

.hero-tag {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 9px 15px;
    border: 1px solid #484848;
    border-radius: 30px;
    color: #ccc;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 700;
    margin-bottom: 25px;
    background: rgba(255,255,255,.04);
}

.hero-tag i {
    color: #fff;
}

.hero h1 {
    max-width: 700px;
    font-size: clamp(38px, 6vw, 70px);
    line-height: 1.08;
    letter-spacing: -3px;
    font-weight: 900;
    margin-bottom: 22px;
}

.hero h1 span {
    color: #888;
}

.hero p {
    color: #aaa;
    max-width: 540px;
    font-size: 15px;
    line-height: 1.9;
    margin-bottom: 30px;
}

.hero-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    min-height: 46px;
    padding: 15px 23px;
    border-radius: 10px;
    background: #f2f2f2;
    color: #111;
    font-size: 13px;
    font-weight: 800;
    transition: .25s;
}

.hero-button:hover {
    background: #c9c9c9;
    transform: translateY(-3px);
}

.hero-note {
    margin-top: 25px;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #777;
    font-size: 11px;
}

.hero-note i {
    color: #bbb;
}

/* MARKETPLACE INTRO */
.marketplace {
    padding: 65px 0 25px;
}

.section-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 30px;
}

.section-label {
    color: #888;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 3px;
    margin-bottom: 12px;
}

.section-top h2 {
    font-size: clamp(25px, 4vw, 35px);
    font-weight: 800;
    letter-spacing: -1.3px;
}

.section-top h2 span {
    color: #777;
}

.store-count {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #999;
    background: #1a1a1a;
    border: 1px solid #333;
    padding: 11px 15px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

/* SEARCH */
.search-area {
    background: #151515;
    border: 1px solid #292929;
    border-radius: 15px;
    padding: 15px;
    margin-bottom: 28px;
}

.search-box {
    position: relative;
}

.search-box i {
    position: absolute;
    left: 17px;
    top: 50%;
    transform: translateY(-50%);
    color: #777;
    pointer-events: none;
}

.search-box input {
    width: 100%;
    height: 48px;
    background: #202020;
    border: 1px solid #333;
    border-radius: 10px;
    color: #fff;
    padding: 0 15px 0 45px;
    outline: none;
    font-family: inherit;
    font-size: 13px;
}

.search-box input:focus {
    border-color: #888;
}

.search-box input::placeholder {
    color: #777;
}

/* FRANCHISE CARDS */
.franchises-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
    padding-bottom: 60px;
}

.franchise-card {
    display: block;
    overflow: hidden;
    border: 1px solid #2c2c2c;
    border-radius: 17px;
    background: #151515;
    transition: .3s ease;
    -webkit-tap-highlight-color: transparent;
}

.franchise-card:hover {
    transform: translateY(-7px);
    border-color: #777;
    background: #1b1b1b;
    box-shadow: 0 18px 35px rgba(0,0,0,.35);
}

.franchise-image {
    height: 205px;
    position: relative;
    overflow: hidden;
    background: radial-gradient(circle at center, #373737, #171717 70%);
    display: flex;
    align-items: center;
    justify-content: center;
}

.franchise-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: .4s;
}

.franchise-card:hover .franchise-image img {
    transform: scale(1.06);
}

.image-placeholder {
    color: #777;
    font-size: 55px;
}

.store-badge {
    position: absolute;
    top: 15px;
    left: 15px;
    background: rgba(10,10,10,.85);
    border: 1px solid #555;
    border-radius: 30px;
    padding: 7px 11px;
    color: #ddd;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1px;
    backdrop-filter: blur(8px);
}

.store-badge i {
    color: #aaa;
    margin-right: 5px;
}

.franchise-card-body {
    padding: 21px;
}

.franchise-card-body h3 {
    font-size: 18px;
    font-weight: 800;
    margin-bottom: 10px;
}

.franchise-card-body p {
    color: #929292;
    font-size: 12px;
    line-height: 1.8;
    min-height: 43px;
    margin-bottom: 20px;
}

.store-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 36px;
    border-top: 1px solid #303030;
    padding-top: 16px;
    color: #ddd;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .7px;
}

.store-link i {
    color: #999;
    transition: .2s;
}

.franchise-card:hover .store-link i {
    transform: translateX(5px);
    color: #fff;
}

/* EMPTY STATE */
.empty-state {
    text-align: center;
    background: #151515;
    border: 1px dashed #444;
    border-radius: 17px;
    padding: 65px 20px;
    margin-bottom: 60px;
}

.empty-icon {
    width: 70px;
    height: 70px;
    border-radius: 20px;
    background: #252525;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #aaa;
    font-size: 28px;
    margin: 0 auto 18px;
}

.empty-state h3 {
    font-size: 19px;
    margin-bottom: 9px;
}

.empty-state p {
    color: #888;
    font-size: 13px;
}

.no-results {
    display: none;
}

/* BOTTOM PROMO */
.bottom-promo {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    flex-wrap: wrap;
    background: linear-gradient(120deg, #202020, #121212);
    border: 1px solid #353535;
    border-radius: 18px;
    padding: 28px;
    margin-bottom: 60px;
}

.bottom-promo h3 {
    font-size: 18px;
    margin-bottom: 8px;
}

.bottom-promo p {
    font-size: 12px;
    color: #999;
    line-height: 1.7;
}

.promo-icon {
    width: 58px;
    height: 58px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: #aaa;
    flex-shrink: 0;
}

/* FOOTER */
.footer {
    background: #101010;
    border-top: 1px solid #292929;
    padding: 28px 0 calc(28px + env(safe-area-inset-bottom));
}

.footer-content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.footer-logo {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    font-size: 17px;
    font-weight: 900;
    letter-spacing: 2px;
}

.footer-logo span {
    color: #888;
}

.footer p {
    color: #777;
    font-size: 11px;
}

/* =========================================================
   HABHAB DESIGN-ONLY REFRESH + LOGO MARK & MOBILE POLISH
   ========================================================= */
:root {
    --habhab-bg: #11110f;
    --habhab-panel: #1c1b18;
    --habhab-panel-soft: #24221e;
    --habhab-cream: #f4efe5;
    --habhab-muted: #aaa49a;
    --habhab-accent: #d2ad7b;
    --habhab-line: rgba(244,239,229,.12);
}

body {
    background: var(--habhab-bg);
    color: var(--habhab-cream);
    font-family: 'Inter', sans-serif;
}

a { color: inherit; }

.container,
.hero-content {
    width: 92%;
    max-width: 1250px;
}

/* Minimalist "H" Concentric Logo Mark */
.habhab-mark {
    width: 48px;
    height: 48px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: radial-gradient(circle at 35% 30%, rgba(210, 173, 123, 0.22), #181714 75%);
    border: 1px solid rgba(210, 173, 123, 0.48);
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35);
    flex-shrink: 0;
}

.habhab-mark svg {
    width: 100%;
    height: 100%;
    display: block;
}

.habhab-mark--sm {
    width: 36px;
    height: 36px;
}

.navbar img.habhab-broken-img,
.navbar img[alt*="HABHAB" i],
.navbar img[alt*="Logo" i] {
    display: none !important;
}

.hero {
    min-height: 510px;
    background:
        radial-gradient(circle at 82% 42%, rgba(210,173,123,.16), transparent 29%),
        linear-gradient(120deg, #24211c, #11110f 76%);
    border-bottom: 1px solid var(--habhab-line);
}

.hero::before {
    border-color: rgba(210,173,123,.20);
    box-shadow:
        0 0 0 35px rgba(210,173,123,.025),
        0 0 0 75px rgba(210,173,123,.018);
}

.hero::after {
    color: rgba(244,239,229,.045);
}

.hero-tag {
    border-color: rgba(210,173,123,.38);
    color: #e2d2bc;
    background: rgba(210,173,123,.08);
}

.hero-tag i,
.hero-note i {
    color: var(--habhab-accent);
}

.hero h1 span,
.section-top h2 span {
    color: var(--habhab-accent);
}

.hero p,
.franchise-card-body p,
.bottom-promo p {
    color: var(--habhab-muted);
}

.hero-button {
    color: #171511;
    background: var(--habhab-accent);
    border: 1px solid var(--habhab-accent);
    border-radius: 9px;
    box-shadow: 0 8px 22px rgba(210,173,123,.12);
}

.hero-button:hover {
    color: #171511;
    background: #e3c49b;
}

.hero-note { color: #a49d91; }

.marketplace { padding-top: 70px; }

.section-label { color: var(--habhab-accent); }

.store-count {
    color: #e0d6c7;
    background: var(--habhab-panel);
    border-color: var(--habhab-line);
}

.search-area {
    background: var(--habhab-panel);
    border-color: var(--habhab-line);
    border-radius: 13px;
}

.search-box input {
    background: var(--habhab-panel-soft);
    border-color: rgba(244,239,229,.08);
    border-radius: 9px;
}

.search-box input:focus { border-color: var(--habhab-accent); }

.franchise-card {
    background: var(--habhab-panel);
    border-color: var(--habhab-line);
    border-radius: 15px;
}

.franchise-card:hover {
    background: #24221e;
    border-color: rgba(210,173,123,.55);
    box-shadow: 0 18px 38px rgba(0,0,0,.34);
}

.franchise-image {
    background: radial-gradient(circle at center, #40382d, #211f1a 72%);
}

.image-placeholder { color: var(--habhab-accent); }

.store-badge {
    color: #f4efe5;
    background: rgba(17,17,15,.86);
    border-color: rgba(244,239,229,.2);
}

.store-badge i { color: var(--habhab-accent); }

.store-link {
    color: #e7d9c5;
    border-top-color: var(--habhab-line);
}

.store-link i { color: var(--habhab-accent); }

.empty-state {
    background: var(--habhab-panel);
    border-color: rgba(244,239,229,.22);
}

.empty-icon {
    color: var(--habhab-accent);
    background: #30291f;
}

.bottom-promo {
    background: linear-gradient(120deg, #29251f, #191815);
    border-color: rgba(210,173,123,.25);
    border-radius: 15px;
}

.promo-icon {
    color: #171511;
    background: var(--habhab-accent);
    border-radius: 16px;
}

.footer {
    background: #0c0c0b;
    border-top-color: var(--habhab-line);
}

.footer-logo span { color: var(--habhab-accent); }

/* TABLET & MOBILE RESPONSIVE */
@media (max-width: 900px) {
    .franchises-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 768px) {
    .container,
    .hero-content {
        width: 92% !important;
        padding-left: 0;
        padding-right: 0;
    }

    .navbar {
        padding-left: 4% !important;
        padding-right: 4% !important;
        gap: 8px !important;
    }

    .habhab-mark {
        width: 40px;
        height: 40px;
    }

    .hero {
        min-height: auto;
    }

    .hero::before,
    .hero::after {
        display: none;
    }

    .hero-content {
        padding: 36px 0 38px;
    }

    .hero-tag {
        padding: 7px 12px;
        font-size: 9px;
        letter-spacing: 1.4px;
        margin-bottom: 16px;
        max-width: 100%;
    }

    .hero h1 {
        font-size: clamp(32px, 8.8vw, 42px);
        line-height: 1.08;
        letter-spacing: -1.4px;
        margin-bottom: 14px;
    }

    .hero p {
        font-size: 13.5px;
        line-height: 1.72;
        margin-bottom: 22px;
    }

    .hero-button {
        width: 100%;
        min-height: 48px;
        justify-content: center;
        padding: 14px 20px;
        font-size: 14px;
    }

    .hero-note {
        margin-top: 16px;
        font-size: 11px;
    }

    .marketplace {
        padding: 42px 0 18px;
    }

    .section-top {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 20px;
    }

    .section-label {
        font-size: 9.5px;
        letter-spacing: 2px;
        margin-bottom: 8px;
    }

    .section-top h2 {
        font-size: clamp(24px, 6.8vw, 30px);
        letter-spacing: -0.8px;
    }

    .store-count {
        padding: 8px 12px;
        font-size: 10.5px;
        border-radius: 8px;
    }

    .search-area {
        padding: 12px;
        border-radius: 12px;
        margin-bottom: 20px;
    }

    .search-box input {
        height: 46px;
        font-size: 15px;
        padding: 0 14px 0 42px;
    }

    .franchises-grid {
        grid-template-columns: 1fr;
        gap: 16px;
        padding-bottom: 38px;
    }

    .franchise-card {
        border-radius: 13px;
    }

    .franchise-card:hover {
        transform: none;
    }

    .franchise-image {
        height: 185px;
    }

    .franchise-card-body {
        padding: 18px;
    }

    .franchise-card-body h3 {
        font-size: 17px;
        margin-bottom: 8px;
    }

    .franchise-card-body p {
        min-height: 0;
        margin-bottom: 16px;
        line-height: 1.65;
    }

    .store-link {
        min-height: 40px;
        padding-top: 14px;
    }

    .empty-state {
        padding: 46px 18px;
        margin-bottom: 38px;
    }

    .bottom-promo {
        flex-direction: column;
        align-items: flex-start;
        padding: 20px 18px;
        gap: 14px;
        margin-bottom: 38px;
        border-radius: 14px;
    }

    .bottom-promo h3 {
        font-size: 16.5px;
    }

    .promo-icon {
        width: 48px;
        height: 48px;
        font-size: 20px;
        border-radius: 12px;
    }

    .footer {
        padding: 24px 0 calc(24px + env(safe-area-inset-bottom));
    }

    .footer-content {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
}

@media (max-width: 380px) {
    .container,
    .hero-content {
        width: 94% !important;
    }

    .hero-content {
        padding: 28px 0 32px;
    }

    .franchise-image {
        height: 168px;
    }
}
</style>
</head>

<body>

<?php include __DIR__ . '/includes/navbar.php'; ?>

<!-- HERO SECTION -->
<section class="hero">
    <div class="hero-content">
        <div class="hero-tag">
            <i class="fa-solid fa-circle"></i>
            YOUR MULTI-FRANCHISE FOOD MARKETPLACE
        </div>

        <h1>
            Cravings Have a
            <span>New Address.</span>
        </h1>

        <p>
            Discover your favorite food spots, explore different franchises,
            and enjoy delicious meals delivered right to your doorstep.
            Your next favorite meal is just one click away.
        </p>

        <a href="#stores" class="hero-button">
            Explore Stores
            <i class="fa-solid fa-arrow-right"></i>
        </a>

        <div class="hero-note">
            <i class="fa-solid fa-store"></i>
            &nbsp;<?= (int) $total_franchises ?> active store(s) available on HABHAB
        </div>
    </div>
</section>

<!-- MARKETPLACE -->
<main class="container" id="stores">
    <section class="marketplace">
        <div class="section-top">
            <div>
                <div class="section-label">THE HABHAB COLLECTION</div>
                <h2>Find Your Next <span>Favorite.</span></h2>
            </div>

            <div class="store-count">
                <i class="fa-solid fa-store"></i>
                &nbsp;<?= (int) $total_franchises ?> ACTIVE STORES
            </div>
        </div>

        <!-- SEARCH -->
        <div class="search-area">
            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input
                    type="text"
                    id="storeSearch"
                    placeholder="Search for a store or food franchise..."
                >
            </div>
        </div>

        <!-- FRANCHISE GRID -->
        <?php if (empty($franchises)): ?>
            <div class="empty-state">
                <div class="empty-icon">
                    <i class="fa-solid fa-store-slash"></i>
                </div>
                <h3>No Active Stores Yet</h3>
                <p>
                    Wala pang aktibong tindahan sa ngayon.
                    Bumalik muli sa susunod!
                </p>
            </div>
        <?php else: ?>
            <div class="franchises-grid" id="franchiseGrid">
                <?php foreach ($franchises as $f): ?>
                    <?php
                    $logoPath = 'uploads/logos/' . ($f['logo'] ?? '');
                    $hasLogo = !empty($f['logo']) && file_exists(__DIR__ . '/' . $logoPath);
                    ?>
                    <a
                        href="customer/menu.php?franchise_id=<?= (int) $f['id'] ?>"
                        class="franchise-card"
                        data-name="<?= htmlspecialchars(strtolower((string) $f['name']), ENT_QUOTES, 'UTF-8') ?>"
                        data-description="<?= htmlspecialchars(strtolower((string) ($f['description'] ?? '')), ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <div class="franchise-image">
                            <?php if ($hasLogo): ?>
                                <img
                                    src="<?= htmlspecialchars($logoPath, ENT_QUOTES, 'UTF-8') ?>"
                                    alt="<?= htmlspecialchars((string) $f['name'], ENT_QUOTES, 'UTF-8') ?>"
                                >
                            <?php else: ?>
                                <div class="image-placeholder">
                                    <i class="fa-solid fa-shop"></i>
                                </div>
                            <?php endif; ?>

                            <div class="store-badge">
                                <i class="fa-solid fa-circle"></i>
                                ACTIVE STORE
                            </div>
                        </div>

                        <div class="franchise-card-body">
                            <h3>
                                <?= htmlspecialchars((string) $f['name'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>

                            <p>
                                <?= htmlspecialchars((string) ($f['description'] ?? 'Discover delicious food and more from this store.'), ENT_QUOTES, 'UTF-8') ?>
                            </p>

                            <div class="store-link">
                                EXPLORE MENU
                                <i class="fa-solid fa-arrow-right"></i>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="empty-state no-results" id="noResults">
                <div class="empty-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </div>
                <h3>No Stores Found</h3>
                <p>Try searching for another franchise name.</p>
            </div>
        <?php endif; ?>
    </section>

    <!-- BOTTOM PROMO -->
    <section class="bottom-promo">
        <div>
            <h3>One Marketplace. Multiple Food Experiences.</h3>
            <p>
                Explore different franchises and discover something
                delicious every time you visit HABHAB.
            </p>
        </div>

        <div class="promo-icon">
            <i class="fa-solid fa-utensils"></i>
        </div>
    </section>
</main>

<!-- FOOTER -->
<footer class="footer">
    <div class="container footer-content">
        <div class="footer-logo">
            <span class="habhab-mark habhab-mark--sm" aria-hidden="true">
                <svg viewBox="0 0 64 64" fill="none">
                    <circle cx="32" cy="32" r="28" stroke="#d2ad7b" stroke-opacity="0.34" stroke-width="1.4"/>
                    <circle cx="32" cy="32" r="22" stroke="#f4efe5" stroke-opacity="0.18" stroke-width="1"/>
                    <path d="M21 18H27V29H37V18H43V46H37V34.5H27V46H21V18Z" fill="#d2ad7b"/>
                </svg>
            </span>
            <span>HAB<span>HAB.</span></span>
        </div>

        <p>
            &copy; <?= date('Y') ?> HABHAB Multi-Franchise Platform.
            All rights reserved.
        </p>
    </div>
</footer>

<script>
(function () {
    const markMarkup = `
        <span class="habhab-mark" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <circle cx="32" cy="32" r="28" stroke="#d2ad7b" stroke-opacity="0.36" stroke-width="1.5"/>
                <circle cx="32" cy="32" r="22" stroke="#f4efe5" stroke-opacity="0.20" stroke-width="1"/>
                <path d="M21 18H27V29H37V18H43V46H37V34.5H27V46H21V18Z" fill="#d2ad7b"/>
            </svg>
        </span>
    `;

    function replaceNavbarBrokenImages() {
        document.querySelectorAll('.navbar img').forEach(function (img) {
            const parentLink = img.closest('a');
            const isBrandLink = parentLink && (
                parentLink.classList.contains('logo') ||
                (parentLink.getAttribute('href') || '').includes('index.php')
            );
            const isBroken = img.complete && img.naturalWidth === 0;

            if (isBrandLink || isBroken) {
                img.classList.add('habhab-broken-img');
                img.style.display = 'none';
                if (parentLink && !parentLink.querySelector('.habhab-mark')) {
                    parentLink.insertAdjacentHTML('afterbegin', markMarkup);
                }
            }
        });
    }

    replaceNavbarBrokenImages();
    window.addEventListener('load', replaceNavbarBrokenImages);
    document.querySelectorAll('.navbar img').forEach(function (img) {
        img.addEventListener('error', replaceNavbarBrokenImages);
    });

    const storeSearch = document.getElementById('storeSearch');
    const storeCards = document.querySelectorAll('.franchise-card');
    const noResults = document.getElementById('noResults');

    if (storeSearch) {
        storeSearch.addEventListener('input', function () {
            const keyword = this.value.toLowerCase().trim();
            let visibleCount = 0;

            storeCards.forEach(card => {
                const name = card.dataset.name || '';
                const description = card.dataset.description || '';
                const matches = name.includes(keyword) || description.includes(keyword);

                card.style.display = matches ? '' : 'none';
                if (matches) {
                    visibleCount++;
                }
            });

            if (noResults) {
                noResults.style.display = visibleCount === 0 ? 'block' : 'none';
            }
        });
    }
})();
</script>

</body>
</html>