<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (file_exists(__DIR__ . "/../config/db_connect.php")) {
    require_once __DIR__ . "/../config/db_connect.php";
} elseif (file_exists(__DIR__ . "/../config/database.php")) {
    require_once __DIR__ . "/../config/database.php";
} else {
    http_response_code(500);
    exit("Database configuration file not found.");
}

function redirectByRole(?string $role): void {
    switch (strtolower(trim((string) $role))) {
        case 'driver':
        case 'rider':
        case 'delivery':
            header("Location: /delivery/index.php");
            exit;
        case 'franchisee':
            header("Location: /franchise/index.php");
            exit;
        case 'customer':
            header("Location: /customer/index.php");
            exit;
        case 'admin':
            header("Location: /admin/index.php");
            exit;
        default:
            header("Location: /index.php");
            exit;
    }
}

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    redirectByRole($_SESSION['role'] ?? '');
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = "Please enter your email and password.";
    } elseif (!isset($pdo) || !($pdo instanceof PDO)) {
        $error = "Database connection is not available.";
    } else {
        try {
            $colsStmt = $pdo->query("SHOW COLUMNS FROM users");
            $userCols = array_column($colsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

            $selectFields = ["id", "name", "email", "password", "role"];
            if (in_array('status', $userCols, true)) {
                $selectFields[] = "status";
            }

            $stmt = $pdo->prepare(
                "SELECT " . implode(", ", $selectFields) . "
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user || !password_verify($password, (string) $user['password'])) {
                $error = "Incorrect email or password.";
            } elseif (isset($user['status']) && strtolower(trim((string) $user['status'])) !== 'active') {
                $error = "Your account is not currently active.";
            } else {
                session_regenerate_id(true);

                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['name'] = (string) $user['name'];
                $_SESSION['email'] = (string) $user['email'];
                $_SESSION['role'] = (string) $user['role'];

                redirectByRole($user['role'] ?? '');
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = "Login failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login | HABHAB</title>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
*, *::before, *::after {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --habhab-charcoal: #222222;
    --habhab-deep: #151515;
    --habhab-panel: #1c1c1c;
    --habhab-cream: #eee8dc;
    --habhab-gold: #c8b78e;
    --habhab-muted: #aaa294;
}

body {
    font-family: 'DM Sans', sans-serif;
    min-height: 100vh;
    color: #f5f5f5;
    overflow-x: hidden;
    background:
        radial-gradient(ellipse at 15% 15%, #30302e 0%, transparent 42%),
        radial-gradient(ellipse at 90% 90%, #252522 0%, transparent 42%),
        var(--habhab-deep);
}

/* NAVBAR - MATCHED TO INDEX */
.navbar {
    position: sticky;
    top: 0;
    z-index: 20;
    min-height: 66px;
    padding: 10px 8%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    background: rgba(17, 17, 15, 0.95);
    border-bottom: 1px solid rgba(244, 239, 229, 0.10);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
}

.logo {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    line-height: 1;
    flex-shrink: 0;
    font-family: 'DM Sans', sans-serif;
    font-size: 18px;
    font-weight: 900;
    letter-spacing: 0.06em;
    color: #f4efe5;
}

.logo span {
    color: #d2ad7b;
}

.habhab-brand-icon {
    width: 30px;
    height: 30px;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(210, 173, 123, 0.14);
    border: 1px solid rgba(210, 173, 123, 0.35);
    color: #d2ad7b;
    font-size: 13px;
    flex-shrink: 0;
    transition: transform 0.2s ease, border-color 0.2s ease;
}

.logo:hover .habhab-brand-icon {
    transform: translateY(-1px);
    border-color: #d2ad7b;
}

.nav-actions {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.nav-login {
    text-decoration: none;
    color: #f4efe5;
    border: 1px solid rgba(244, 239, 229, 0.22);
    background: transparent;
    padding: 7px 14px;
    border-radius: 7px;
    font-size: 12.5px;
    font-weight: 700;
    white-space: nowrap;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.nav-login:hover,
.nav-login.is-active {
    border-color: rgba(210, 173, 123, 0.65);
    background: rgba(210, 173, 123, 0.10);
    color: #e3c49b;
}

.nav-register {
    text-decoration: none;
    color: #171511;
    background: #d2ad7b;
    border: 1px solid #d2ad7b;
    padding: 7px 15px;
    border-radius: 7px;
    font-size: 12.5px;
    font-weight: 800;
    white-space: nowrap;
    transition: background 0.2s ease, transform 0.15s ease;
}

.nav-register:hover {
    background: #e3c49b;
    border-color: #e3c49b;
    transform: translateY(-1px);
}

/* MAIN */
.auth-container {
    min-height: calc(100vh - 66px);
    display: flex;
    justify-content: center;
    align-items: center;
    padding: 48px 20px;
}

.auth-layout {
    width: 100%;
    max-width: 1050px;
    min-height: 610px;
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: #1b1b1a;
    border: 1px solid #3b3934;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 28px 75px rgba(0, 0, 0, 0.55);
}

/* LEFT PANEL */
.visual-panel {
    position: relative;
    overflow: hidden;
    padding: 55px 45px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background:
        radial-gradient(circle at 72% 35%, rgba(200, 183, 142, 0.16), transparent 37%),
        linear-gradient(145deg, #343330, #171716 78%);
}

.visual-panel::before {
    content: "";
    position: absolute;
    width: 350px;
    height: 350px;
    border: 1px solid rgba(200, 183, 142, 0.16);
    border-radius: 50%;
    top: 120px;
    left: 15%;
    pointer-events: none;
}

.visual-panel::after {
    content: "";
    position: absolute;
    width: 270px;
    height: 270px;
    border: 1px solid rgba(200, 183, 142, 0.11);
    border-radius: 50%;
    top: 160px;
    left: 25%;
    pointer-events: none;
}

.visual-content {
    position: relative;
    z-index: 2;
}

.tagline {
    display: inline-block;
    padding: 8px 14px;
    border: 1px solid rgba(200, 183, 142, 0.48);
    background: rgba(200, 183, 142, 0.05);
    border-radius: 30px;
    color: #e8dfce;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
}

.visual-panel h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(35px, 4vw, 52px);
    line-height: 1.1;
    margin-top: 30px;
    letter-spacing: -2px;
}

.visual-panel h1 span {
    color: var(--habhab-gold);
}

.visual-description {
    color: #c3beb4;
    line-height: 1.8;
    font-size: 14px;
    max-width: 330px;
    margin-top: 20px;
}

.food-symbol {
    position: relative;
    z-index: 2;
    text-align: center;
    font-size: 125px;
    margin: 10px 0;
    filter: grayscale(100%);
    animation: float 4s ease-in-out infinite;
    pointer-events: none;
}

@keyframes float {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-12px); }
}

.panel-footer {
    position: relative;
    z-index: 2;
    color: #999287;
    font-size: 11px;
    letter-spacing: 1px;
}

/* RIGHT PANEL */
.form-panel {
    position: relative;
    z-index: 2;
    padding: 65px 55px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    background: #1b1b1a;
}

.form-label {
    color: var(--habhab-gold);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 3px;
    margin-bottom: 13px;
}

.form-panel h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 36px;
    letter-spacing: -1.5px;
    margin-bottom: 10px;
    color: var(--habhab-cream);
}

.subtitle {
    color: #aaa69e;
    font-size: 14px;
    margin-bottom: 35px;
    line-height: 1.6;
}

.form-group {
    margin-bottom: 23px;
}

.form-group label {
    display: block;
    font-size: 12px;
    font-weight: 700;
    color: #ded8cc;
    margin-bottom: 10px;
}

.form-group input {
    width: 100%;
    height: 53px;
    padding: 0 17px;
    border: 1px solid #45433d;
    border-radius: 10px;
    outline: none;
    background: #252523;
    color: var(--habhab-cream);
    font-family: inherit;
    font-size: 14px;
    transition: 0.3s;
}

.form-group input::placeholder {
    color: #858078;
}

.form-group input:focus {
    border-color: var(--habhab-gold);
    background: #292824;
    box-shadow: 0 0 0 3px rgba(200, 183, 142, 0.10);
}

/* BUTTON */
.login-btn {
    position: relative;
    z-index: 5;
    width: 100%;
    height: 54px;
    margin-top: 7px;
    border: none;
    border-radius: 8px;
    background: linear-gradient(135deg, #eee8dc, #c8b78e);
    color: #242321;
    font-family: inherit;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    transition: 0.3s;
}

.login-btn:hover {
    background: #f5efe3;
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(200, 183, 142, 0.13);
}

/* ALERTS */
.alert {
    padding: 13px 15px;
    border-radius: 9px;
    margin-bottom: 22px;
    font-size: 13px;
}

.alert-error {
    background: #382323;
    color: #f0b8b2;
    border: 1px solid #69413b;
}

.alert-success {
    background: #293329;
    color: #c4dfc5;
    border: 1px solid #4b654b;
}

.auth-link {
    text-align: center;
    margin-top: 27px;
    color: #aaa69e;
    font-size: 13px;
}

.auth-link a {
    color: var(--habhab-gold);
    font-weight: 800;
    text-decoration: none;
}

.auth-link a:hover {
    color: #eee8dc;
    text-decoration: underline;
}

.security-note {
    text-align: center;
    margin-top: 38px;
    color: #888276;
    font-size: 11px;
}

/* MOBILE & TABLET */
@media (max-width: 800px) {
    .navbar {
        min-height: 60px;
        padding: 10px 4.5%;
        gap: 10px;
        background: rgba(17, 17, 15, 0.98);
    }

    .logo {
        font-size: 16.5px;
        gap: 8px;
    }

    .habhab-brand-icon {
        width: 28px;
        height: 28px;
        font-size: 12px;
        border-radius: 7px;
    }

    .nav-actions {
        gap: 7px;
    }

    .nav-login,
    .nav-register {
        padding: 6.5px 11px;
        font-size: 12px;
        border-radius: 7px;
    }

    .auth-container {
        min-height: calc(100vh - 60px);
        padding: 18px 14px 32px;
        align-items: flex-start;
    }

    .auth-layout {
        max-width: 480px;
        min-height: auto;
        grid-template-columns: 1fr;
        border-radius: 18px;
    }

    .visual-panel {
        min-height: auto;
        padding: 22px 20px;
        gap: 14px;
    }

    .visual-panel::before,
    .visual-panel::after {
        display: none;
    }

    .tagline {
        padding: 6px 12px;
        font-size: 9.5px;
        letter-spacing: 1.5px;
    }

    .visual-panel h1 {
        font-size: clamp(28px, 7.5vw, 34px);
        line-height: 1.12;
        letter-spacing: -1px;
        margin-top: 12px;
    }

    .visual-description {
        font-size: 12.5px;
        line-height: 1.6;
        margin-top: 8px;
        max-width: 100%;
    }

    .food-symbol {
        font-size: 46px;
        margin: 4px 0;
        text-align: left;
        animation: none;
    }

    .panel-footer {
        margin-top: 4px;
        font-size: 10px;
    }

    .form-panel {
        padding: 26px 20px 28px;
    }

    .form-label {
        margin-bottom: 8px;
        font-size: 10px;
        letter-spacing: 2px;
    }

    .form-panel h2 {
        font-size: 28px;
        letter-spacing: -0.8px;
        margin-bottom: 6px;
    }

    .subtitle {
        font-size: 13px;
        margin-bottom: 22px;
    }

    .form-group {
        margin-bottom: 16px;
    }

    .form-group label {
        margin-bottom: 7px;
    }

    .form-group input,
    .login-btn {
        height: 48px;
        font-size: 15px;
    }

    .auth-link {
        margin-top: 20px;
    }

    .security-note {
        margin-top: 22px;
    }
}

@media (max-width: 380px) {
    .logo {
        font-size: 15.5px;
        gap: 7px;
    }

    .nav-login,
    .nav-register {
        padding: 6px 9px;
        font-size: 11.5px;
    }

    .visual-panel,
    .form-panel {
        padding: 20px 16px;
    }
}
</style>
</head>

<body>

<nav class="navbar" aria-label="Primary Navigation">
    <a href="/index.php" class="logo" aria-label="HABHAB Home">
        <span class="habhab-brand-icon" aria-hidden="true">
            <i class="fa-solid fa-utensils"></i>
        </span>
        <span>HAB<span>HAB</span></span>
    </a>
    <div class="nav-actions">
        <a href="/auth/login.php" class="nav-login is-active">Login</a>
        <a href="/auth/register.php" class="nav-register">Register</a>
    </div>
</nav>

<main class="auth-container">

    <div class="auth-layout">

        <!-- LEFT DESIGN PANEL -->
        <section class="visual-panel">

            <div class="visual-content">
                <span class="tagline">YOUR FOOD. YOUR MOMENT.</span>

                <h1>
                    Good Food.<br>
                    Great Mood.<br>
                    <span>Every Time.</span>
                </h1>

                <p class="visual-description">
                    Discover your favorite meals, explore food brands,
                    and enjoy convenient ordering with HABHAB.
                </p>
            </div>

            <div class="food-symbol">🍔</div>

            <div class="panel-footer">
                © HABHAB MULTI-FRANCHISE PLATFORM
            </div>

        </section>

        <!-- RIGHT LOGIN PANEL -->
        <section class="form-panel">

            <div class="form-label">MEMBER ACCESS</div>

            <h2>Welcome back.</h2>

            <p class="subtitle">
                Sign in to continue your food journey.
            </p>

            <?php if (isset($_GET['registered'])): ?>
                <div class="alert alert-success">
                    Registration successful! You can now login.
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="/auth/login.php">

                <div class="form-group">
                    <label for="email">EMAIL ADDRESS</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="you@example.com"
                        autocomplete="email"
                        value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password">PASSWORD</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="login-btn">
                    Sign In to HABHAB →
                </button>

            </form>

            <div class="auth-link">
                Don't have an account?
                <a href="/auth/register.php">Create one</a>
            </div>

            <div class="security-note">
                🔒 &nbsp; Your account is protected and secure.
            </div>

        </section>

    </div>

</main>

<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
<?php ob_end_flush(); 

?>
