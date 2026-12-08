<?php
if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
    @session_start();
}

if (!defined('BASE_URL')) {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $isLocal = stripos($host, 'localhost') !== false || stripos($host, '127.0.0.1') !== false;
    define('BASE_URL', $isLocal ? '/habhab/' : '/');
}

require_once __DIR__ . '/helpers.php';

$baseUrlNormalized = rtrim((string) BASE_URL, '/') . '/';
$baseUrlSafe = htmlspecialchars($baseUrlNormalized, ENT_QUOTES, 'UTF-8');

$isLoggedIn = function_exists('is_logged_in') && is_logged_in();
$role = $_SESSION['role'] ?? '';
$userName = (string) ($_SESSION['name'] ?? 'User');

$cartQtyTotal = 0;
if ($role === 'customer' && isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $cItem) {
        if (is_array($cItem)) {
            $cartQtyTotal += max(1, (int) ($cItem['quantity'] ?? 1));
        }
    }
}
?>

<style>
.hh-navbar {
    position: sticky;
    top: 0;
    left: 0;
    width: 100%;
    z-index: 9999;
    background: rgba(17, 17, 15, 0.94);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid rgba(244, 239, 229, 0.12);
    box-shadow: 0 8px 28px rgba(0, 0, 0, 0.35);
    padding-top: env(safe-area-inset-top);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
}

.hh-navbar-inner {
    width: min(92%, 1240px);
    min-height: 64px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
}

.hh-brand {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: none;
    border: none;
    padding: 0;
    color: #f4efe5;
    font-family: inherit;
    font-weight: 900;
    font-size: clamp(1.05rem, 2vw, 1.25rem);
    letter-spacing: 0.08em;
    cursor: pointer;
    white-space: nowrap;
}

.hh-brand-badge {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(145deg, rgba(210, 173, 123, 0.22), rgba(210, 173, 123, 0.06));
    border: 1px solid rgba(210, 173, 123, 0.45);
    color: #d2ad7b;
    font-size: 0.95rem;
    flex-shrink: 0;
    transition: transform 0.2s ease, border-color 0.2s ease;
}

.hh-icon-svg {
    display: block;
    width: 1em;
    height: 1em;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.8;
    stroke-linecap: round;
    stroke-linejoin: round;
    flex: 0 0 auto;
}

.hh-brand:hover .hh-brand-badge {
    transform: translateY(-1px);
    border-color: #d2ad7b;
}

.hh-brand-dot {
    color: #d2ad7b;
}

.hh-nav-menu {
    display: flex;
    align-items: center;
    gap: 8px;
}

.hh-nav-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: transparent;
    border: none;
    color: #d4d4d8;
    font-family: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    padding: 8px 13px;
    border-radius: 9px;
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.2s ease, color 0.2s ease;
}

.hh-nav-link:hover {
    background: rgba(255, 255, 255, 0.07);
    color: #d2ad7b;
}

.hh-cart-badge {
    background: #d2ad7b;
    color: #171511;
    font-size: 0.7rem;
    font-weight: 800;
    padding: 1px 7px;
    border-radius: 999px;
    line-height: 1.3;
}

.hh-user-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 12px;
    border-radius: 9px;
    background: rgba(210, 173, 123, 0.11);
    border: 1px solid rgba(210, 173, 123, 0.3);
    color: #d2ad7b;
    font-size: 0.8rem;
    font-weight: 600;
    white-space: nowrap;
}

.hh-btn-outline {
    background: transparent;
    border: 1px solid rgba(210, 173, 123, 0.45);
    color: #f4efe5;
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    padding: 8px 16px;
    border-radius: 9px;
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.hh-btn-outline:hover {
    background: rgba(210, 173, 123, 0.14);
    border-color: #d2ad7b;
    color: #d2ad7b;
}

.hh-btn-solid {
    background: #d2ad7b;
    border: 1px solid #d2ad7b;
    color: #171511;
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    padding: 8px 16px;
    border-radius: 9px;
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.2s ease, transform 0.15s ease;
}

.hh-btn-solid:hover {
    background: #e3c49b;
    transform: translateY(-1px);
}

.hh-mobile-toggle {
    display: none;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.12);
    color: #f4efe5;
    font-size: 1rem;
    cursor: pointer;
}

@media (max-width: 768px) {
    .hh-navbar-inner {
        width: 92%;
        min-height: 58px;
        flex-wrap: wrap;
        padding: 8px 0;
    }

    .hh-brand-badge {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        font-size: 0.85rem;
    }

    .hh-mobile-toggle {
        display: inline-flex;
    }

    .hh-nav-menu {
        display: none;
        width: 100%;
        flex-direction: column;
        align-items: stretch;
        gap: 6px;
        padding: 12px 0 6px;
        border-top: 1px solid rgba(244, 239, 229, 0.10);
    }

    .hh-nav-menu.is-open {
        display: flex;
    }

    .hh-nav-link,
    .hh-user-pill,
    .hh-btn-outline,
    .hh-btn-solid {
        width: 100%;
        justify-content: center;
        text-align: center;
        padding: 10px 14px;
    }
}
</style>

<nav class="hh-navbar" aria-label="Main Navigation">
    <div class="hh-navbar-inner">
        <button type="button"
            class="hh-brand"
            aria-label="HABHAB Home"
            onclick="window.location.href='<?= $baseUrlSafe ?>index.php';">
            <span class="hh-brand-badge" aria-hidden="true">
                <svg class="hh-icon-svg" viewBox="0 0 24 24"><path d="M6 3v7M9 3v7M6 7h3M7.5 10v11M16 3v18M16 3c2 2 3 5 3 8v1h-3"/></svg>
            </span>
            <span>HAB<span class="hh-brand-dot">HAB</span></span>
        </button>

        <button type="button"
            class="hh-mobile-toggle"
            id="hhNavToggle"
            aria-label="Toggle Menu"
            aria-expanded="false">
            <i class="fa-solid fa-bars"></i>
        </button>

        <div class="hh-nav-menu" id="hhNavMenu">
            <?php if ($isLoggedIn): ?>

                <?php if ($role === 'customer'): ?>
                    <button type="button"
                        class="hh-nav-link"
                        onclick="window.location.href='<?= $baseUrlSafe ?>customer/index.php';">
                        Mga Tindahan
                    </button>

                    <button type="button"
                        class="hh-nav-link"
                        onclick="window.location.href='<?= $baseUrlSafe ?>customer/my_orders.php';">
                        Aking Order
                    </button>

                    <button type="button"
                        class="hh-nav-link"
                        onclick="window.location.href='<?= $baseUrlSafe ?>customer/cart.php';">
                        <i class="fa-solid fa-cart-shopping"></i>
                        Cart
                        <?php if ($cartQtyTotal > 0): ?>
                            <span class="hh-cart-badge"><?= (int) $cartQtyTotal ?></span>
                        <?php endif; ?>
                    </button>
                <?php endif; ?>

                <?php if ($role === 'franchisee'): ?>
                    <button type="button"
                        class="hh-nav-link"
                        onclick="window.location.href='<?= $baseUrlSafe ?>franchise/index.php';">
                        Dashboard
                    </button>
                <?php endif; ?>

                <?php if ($role === 'rider' || $role === 'driver'): ?>
                    <button type="button"
                        class="hh-nav-link"
                        onclick="window.location.href='<?= $baseUrlSafe ?>delivery/index.php';">
                        Delivery
                    </button>
                <?php endif; ?>

                <?php if ($role === 'admin'): ?>
                    <button type="button"
                        class="hh-nav-link"
                        onclick="window.location.href='<?= $baseUrlSafe ?>admin/index.php';">
                        Admin
                    </button>
                <?php endif; ?>

                <span class="hh-user-pill">
                    <svg class="hh-icon-svg" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 21v-1.5a7.5 7.5 0 0 1 15 0V21Z"/></svg>
                    <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                </span>

                <button type="button"
                    class="hh-btn-solid"
                    onclick="window.location.href='<?= $baseUrlSafe ?>auth/logout.php';">
                    Logout
                </button>

            <?php else: ?>

                <button type="button"
                    class="hh-btn-outline"
                    onclick="window.location.href='<?= $baseUrlSafe ?>auth/login.php';">
                    Login
                </button>

                <button type="button"
                    class="hh-btn-solid"
                    onclick="window.location.href='<?= $baseUrlSafe ?>auth/register.php';">
                    Register
                </button>

            <?php endif; ?>
        </div>
    </div>
</nav>

<script>
(function () {
    const toggleBtn = document.getElementById('hhNavToggle');
    const navMenu = document.getElementById('hhNavMenu');

    if (toggleBtn && navMenu) {
        toggleBtn.addEventListener('click', function () {
            const isOpen = navMenu.classList.toggle('is-open');
            toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const icon = toggleBtn.querySelector('i');
            if (icon) {
                icon.className = isOpen ? 'fa-solid fa-xmark' : 'fa-solid fa-bars';
            }
        });
    }
})();
</script>
<script src="<?= $baseUrlSafe ?>assets/js/icon-fallback.js" defer></script>
