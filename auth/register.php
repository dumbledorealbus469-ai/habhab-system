<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../includes/helpers.php';

if (file_exists(__DIR__ . '/../config/db_connect.php')) {
    require_once __DIR__ . '/../config/db_connect.php';
} elseif (file_exists(__DIR__ . '/../config/database.php')) {
    require_once __DIR__ . '/../config/database.php';
} else {
    http_response_code(500);
    exit('Database configuration file not found.');
}

$error = '';
$success = '';

$name = '';
$email = '';
$phone = '';
$allowed_roles = ['customer', 'franchisee', 'driver'];

$requestedRole = strtolower(trim((string) ($_GET['role'] ?? 'customer')));
if ($requestedRole === 'rider' || $requestedRole === 'delivery') {
    $requestedRole = 'driver';
}
if ($requestedRole === 'franchise') {
    $requestedRole = 'franchisee';
}
$role = in_array($requestedRole, $allowed_roles, true) ? $requestedRole : 'customer';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');
    $role = strtolower(trim((string) ($_POST['role'] ?? 'customer')));

    if ($name === '' || $email === '' || $password === '' || $confirm_password === '') {
        $error = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $error = "Password must contain at least 6 characters.";
    } elseif ($password !== $confirm_password) {
        $error = "Your passwords do not match.";
    } elseif (!in_array($role, $allowed_roles, true)) {
        $error = "Invalid account type selected.";
    } else {
        try {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $check->execute([$email]);

            if ($check->fetch()) {
                $error = "This email address is already registered.";
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                $colsStmt = $pdo->query("SHOW COLUMNS FROM users");
                $userCols = array_column($colsStmt->fetchAll(PDO::FETCH_ASSOC), 'Field');

                if (in_array('status', $userCols, true)) {
                    $stmt = $pdo->prepare("
                        INSERT INTO users (name, email, phone, password, role, status)
                        VALUES (?, ?, ?, ?, ?, 'active')
                    ");
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO users (name, email, phone, password, role)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                }

                $stmt->execute([
                    $name,
                    $email,
                    $phone,
                    $hashed_password,
                    $role
                ]);

                $success = "Your account has been created successfully! You can now sign in.";
                $name = '';
                $email = '';
                $phone = '';
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $error = "Something went wrong. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | HABHAB</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html, body {
            overflow-x: hidden;
            max-width: 100%;
        }

        body {
            min-height: 100vh;
            font-family: 'Inter', sans-serif;
            background:
                radial-gradient(circle at 10% 15%, rgba(200,183,142,.08), transparent 30%),
                radial-gradient(circle at 90% 85%, rgba(200,183,142,.06), transparent 30%),
                #151515;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            -webkit-text-size-adjust: 100%;
        }

        .register-wrapper {
            width: 100%;
            max-width: 1050px;
            min-height: 680px;
            display: grid;
            grid-template-columns: .9fr 1.1fr;
            background: #1b1b1a;
            border: 1px solid #3b3934;
            border-radius: 25px;
            overflow: hidden;
            box-shadow: 0 30px 90px rgba(0,0,0,.55);
        }

        .brand-panel {
            position: relative;
            padding: 50px 42px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background:
                linear-gradient(145deg, rgba(200,183,142,.09), transparent 55%),
                #242321;
            border-right: 1px solid #454137;
            overflow: hidden;
        }

        .brand-panel::before {
            content: "";
            position: absolute;
            width: 350px;
            height: 350px;
            border: 1px solid rgba(200,183,142,.12);
            border-radius: 50%;
            right: -160px;
            bottom: -110px;
            box-shadow:
                0 0 0 35px rgba(200,183,142,.025),
                0 0 0 75px rgba(200,183,142,.018);
            pointer-events: none;
        }

        .brand-logo {
            display: inline-flex;
            align-items: center;
            gap: 13px;
            position: relative;
            z-index: 1;
            text-decoration: none;
            color: inherit;
        }

        .logo-icon {
            width: 44px;
            height: 44px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            background: linear-gradient(145deg, rgba(210, 173, 123, 0.22), rgba(210, 173, 123, 0.06));
            border: 1px solid rgba(210, 173, 123, 0.45);
            color: #d2ad7b;
            font-size: 17px;
            box-shadow: 0 8px 25px rgba(200,183,142,.12);
            transition: transform 0.2s ease, border-color 0.2s ease;
        }

        .brand-logo:hover .logo-icon {
            transform: translateY(-1px);
            border-color: #d2ad7b;
        }

        .brand-logo h1 {
            font-size: 22px;
            font-weight: 900;
            letter-spacing: 0.08em;
            color: #f4efe5;
        }

        .brand-logo h1 span {
            display: inline;
            color: #d2ad7b;
            font-size: inherit;
            letter-spacing: inherit;
            margin-top: 0;
        }

        .brand-subtitle {
            display: block;
            font-size: 10px;
            color: #b9b1a2;
            letter-spacing: 3px;
            margin-top: 4px;
            font-weight: 600;
        }

        .brand-message {
            position: relative;
            z-index: 1;
            margin: 60px 0;
        }

        .brand-tag {
            display: inline-block;
            padding: 8px 13px;
            border: 1px solid rgba(200,183,142,.5);
            border-radius: 30px;
            color: #e8dfce;
            background: rgba(200,183,142,.04);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 2px;
            margin-bottom: 23px;
        }

        .brand-message h2 {
            font-size: clamp(34px, 4vw, 47px);
            line-height: 1.13;
            font-weight: 900;
            letter-spacing: -2px;
            margin-bottom: 20px;
        }

        .brand-message h2 span {
            color: #c8b78e;
        }

        .brand-message p {
            max-width: 330px;
            color: #c3beb4;
            font-size: 13px;
            line-height: 1.9;
        }

        .brand-features {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 15px;
            margin-top: 30px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #c3beb4;
            font-size: 12px;
        }

        .feature-item i {
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #575144;
            border-radius: 9px;
            color: #d6c9a8;
            flex-shrink: 0;
        }

        .brand-footer {
            position: relative;
            z-index: 1;
            color: #999287;
            font-size: 10px;
            letter-spacing: .5px;
            margin-top: 35px;
        }

        .form-panel {
            padding: 42px 50px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: #1b1b1a;
        }

        .form-heading {
            margin-bottom: 25px;
        }

        .small-label {
            color: #c8b78e;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 3px;
            margin-bottom: 11px;
        }

        .form-heading h2 {
            color: #eee8dc;
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -1px;
            margin-bottom: 9px;
        }

        .form-heading p {
            color: #aaa69e;
            font-size: 12px;
            line-height: 1.7;
        }

        .error-box,
        .success-box {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 13px;
            border-radius: 11px;
            font-size: 12px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .error-box {
            background: rgba(120,45,38,.15);
            border: 1px solid #69413b;
            color: #f0b8b2;
        }

        .success-box {
            background: rgba(65,100,65,.15);
            border: 1px solid #4b654b;
            color: #c4dfc5;
        }

        .success-box a {
            color: #fff;
            font-weight: 800;
            text-decoration: underline;
            margin-left: 4px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0 15px;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            color: #ded8cc;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper > i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #b9aa87;
            font-size: 13px;
            pointer-events: none;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            height: 47px;
            padding: 0 40px;
            border: 1px solid #45433d;
            border-radius: 10px;
            background: #252523;
            color: #eee8dc;
            font-family: inherit;
            font-size: 12px;
            outline: none;
            transition: .25s ease;
        }

        .form-group input::placeholder {
            color: #858078;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #c8b78e;
            background: #292824;
            box-shadow: 0 0 0 4px rgba(200,183,142,.10);
        }

        .form-group select {
            appearance: none;
            cursor: pointer;
        }

        .form-group select option {
            background: #252523;
            color: #eee8dc;
        }

        .select-arrow {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #b9aa87;
            pointer-events: none;
            font-size: 12px;
        }

        .password-toggle {
            position: absolute;
            right: 6px;
            top: 50%;
            transform: translateY(-50%);
            width: 38px;
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            border-radius: 8px;
            background: transparent;
            color: #b9aa87;
            cursor: pointer;
            font-size: 13px;
        }

        .password-toggle:hover {
            color: #eee8dc;
        }

        .btn-register {
            width: 100%;
            height: 52px;
            margin-top: 5px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #eee8dc, #c8b78e);
            color: #242321;
            font-family: inherit;
            font-size: 12px;
            font-weight: 900;
            letter-spacing: 1px;
            cursor: pointer;
            transition: .25s ease;
        }

        .btn-register:hover {
            transform: translateY(-3px);
            background: linear-gradient(135deg, #f8f2e6, #d6c9a8);
            box-shadow: 0 12px 28px rgba(200,183,142,.13);
        }

        .btn-register i {
            margin-left: 8px;
        }

        .login-link {
            text-align: center;
            margin-top: 23px;
            padding-top: 20px;
            border-top: 1px solid #3a3832;
            color: #aaa69e;
            font-size: 11px;
        }

        .login-link a {
            color: #d6c9a8;
            font-weight: 800;
            text-decoration: none;
            margin-left: 4px;
        }

        .login-link a:hover {
            color: #fff;
            text-decoration: underline;
        }

        .secure-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            color: #888276;
            font-size: 10px;
            margin-top: 18px;
        }

        .secure-note i {
            color: #c8b78e;
        }

        @media (max-width: 800px) {
            body {
                padding: 12px 12px calc(18px + env(safe-area-inset-bottom));
                align-items: flex-start;
            }

            .register-wrapper {
                max-width: 520px;
                min-height: auto;
                grid-template-columns: 1fr;
                border-radius: 18px;
            }

            .brand-panel {
                min-height: auto;
                padding: 20px 18px;
                border-right: none;
                border-bottom: 1px solid #454137;
            }

            .brand-panel::before {
                display: none;
            }

            .logo-icon {
                width: 38px;
                height: 38px;
                font-size: 15px;
                border-radius: 9px;
            }

            .brand-logo h1 {
                font-size: 19px;
                letter-spacing: 0.06em;
            }

            .brand-subtitle {
                font-size: 9px;
                letter-spacing: 2px;
                margin-top: 2px;
            }

            .brand-message {
                margin: 16px 0 4px;
            }

            .brand-tag {
                padding: 6px 11px;
                font-size: 9px;
                letter-spacing: 1.5px;
                margin-bottom: 10px;
            }

            .brand-message h2 {
                font-size: clamp(26px, 7vw, 32px);
                line-height: 1.12;
                letter-spacing: -1px;
                margin-bottom: 8px;
            }

            .brand-message p {
                max-width: 100%;
                font-size: 12px;
                line-height: 1.65;
            }

            .brand-features,
            .brand-footer {
                display: none;
            }

            .form-panel {
                padding: 24px 18px 26px;
            }

            .form-heading {
                margin-bottom: 18px;
            }

            .form-heading h2 {
                font-size: 26px;
            }

            .form-group {
                margin-bottom: 14px;
            }

            .form-group input,
            .form-group select,
            .btn-register {
                height: 48px;
                font-size: 15px;
            }

            .login-link {
                font-size: 12px;
                margin-top: 18px;
                padding-top: 16px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 10px 10px calc(16px + env(safe-area-inset-bottom));
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full-width {
                grid-column: auto;
            }

            .form-panel {
                padding: 20px 15px 22px;
            }

            .brand-panel {
                padding: 18px 15px;
            }
        }
    </style>
</head>

<body>

<div class="register-wrapper">

    <section class="brand-panel">

        <a href="../index.php" class="brand-logo" aria-label="HABHAB Home">
            <span class="logo-icon" aria-hidden="true">
                <i class="fa-solid fa-utensils"></i>
            </span>

            <div>
                <h1>HAB<span>HAB</span></h1>
                <span class="brand-subtitle">FOOD • FRANCHISE • DELIVERY</span>
            </div>
        </a>

        <div>
            <div class="brand-message">
                <div class="brand-tag">
                    <i class="fa-solid fa-star"></i>
                    &nbsp; JOIN THE HABHAB NETWORK
                </div>

                <h2>
                    BE PART OF<br>
                    <span>SOMETHING BIG.</span>
                </h2>

                <p>
                    Create your HABHAB account and become part of
                    a connected food platform built for customers,
                    franchise owners, and delivery drivers.
                </p>
            </div>

            <div class="brand-features">
                <div class="feature-item">
                    <i class="fa-solid fa-user-check"></i>
                    Easy account registration
                </div>

                <div class="feature-item">
                    <i class="fa-solid fa-store"></i>
                    Connected franchise platform
                </div>

                <div class="feature-item">
                    <i class="fa-solid fa-truck-fast"></i>
                    Convenient food delivery
                </div>
            </div>
        </div>

        <div class="brand-footer">
            &copy; <?php echo date('Y'); ?> HABHAB PLATFORM. ALL RIGHTS RESERVED.
        </div>

    </section>

    <section class="form-panel">

        <div class="form-heading">
            <div class="small-label">GET STARTED TODAY</div>
            <h2>Create Account</h2>
            <p>Fill in your details to become part of HABHAB.</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="error-box">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="success-box">
                <i class="fa-solid fa-circle-check"></i>
                <span>
                    <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
                    <a href="login.php">Sign In Now</a>
                </span>
            </div>
        <?php endif; ?>

        <?php if (empty($success)): ?>

        <form method="POST" action="register.php?role=<?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?>">

            <div class="form-grid">

                <div class="form-group full-width">
                    <label for="name">FULL NAME *</label>
                    <div class="input-wrapper">
                        <i class="fa-regular fa-user"></i>
                        <input
                            type="text"
                            id="name"
                            name="name"
                            placeholder="Enter your full name"
                            value="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>"
                            maxlength="100"
                            autocomplete="name"
                            required
                        >
                    </div>
                </div>

                <div class="form-group full-width">
                    <label for="email">EMAIL ADDRESS *</label>
                    <div class="input-wrapper">
                        <i class="fa-regular fa-envelope"></i>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="example@email.com"
                            value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                            maxlength="100"
                            autocomplete="email"
                            required
                        >
                    </div>
                </div>

                <div class="form-group full-width">
                    <label for="phone">PHONE NUMBER</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-phone"></i>
                        <input
                            type="tel"
                            id="phone"
                            name="phone"
                            placeholder="09XX-XXX-XXXX"
                            value="<?php echo htmlspecialchars($phone, ENT_QUOTES, 'UTF-8'); ?>"
                            maxlength="20"
                            autocomplete="tel"
                        >
                    </div>
                </div>

                <div class="form-group full-width">
                    <label for="role">ACCOUNT TYPE *</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-user-tag"></i>
                        <select id="role" name="role" required>
                            <option value="customer" <?php echo $role === 'customer' ? 'selected' : ''; ?>>
                                🛒 Customer / Buyer
                            </option>
                            <option value="franchisee" <?php echo $role === 'franchisee' ? 'selected' : ''; ?>>
                                🏪 Franchise Owner
                            </option>
                            <option value="driver" <?php echo $role === 'driver' ? 'selected' : ''; ?>>
                                🚚 Delivery Driver
                            </option>
                        </select>
                        <i class="fa-solid fa-chevron-down select-arrow"></i>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">PASSWORD *</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-lock"></i>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Minimum 6 characters"
                            minlength="6"
                            autocomplete="new-password"
                            required
                        >
                        <button type="button" class="password-toggle" data-target="password" aria-label="Show password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">CONFIRM PASSWORD *</label>
                    <div class="input-wrapper">
                        <i class="fa-solid fa-lock"></i>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Repeat password"
                            minlength="6"
                            autocomplete="new-password"
                            required
                        >
                        <button type="button" class="password-toggle" data-target="confirm_password" aria-label="Show password">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

            </div>

            <button type="submit" class="btn-register">
                CREATE MY ACCOUNT
                <i class="fa-solid fa-arrow-right"></i>
            </button>

        </form>

        <?php endif; ?>

        <div class="login-link">
            Already have an account?
            <a href="login.php">Sign In Here</a>
        </div>

        <div class="secure-note">
            <i class="fa-solid fa-shield-halved"></i>
            Your account information is securely stored.
        </div>

    </section>

</div>

<script>
    document.querySelectorAll('.password-toggle').forEach(function(button) {
        button.addEventListener('click', function() {
            const target = document.getElementById(this.getAttribute('data-target'));
            const isPassword = target.type === 'password';
            target.type = isPassword ? 'text' : 'password';
            this.innerHTML = isPassword
                ? '<i class="fa-regular fa-eye-slash"></i>'
                : '<i class="fa-regular fa-eye"></i>';
            this.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
        });
    });

    const password = document.getElementById('password');
    const confirmPassword = document.getElementById('confirm_password');

    if (password && confirmPassword) {
        confirmPassword.addEventListener('input', function() {
            if (this.value && this.value !== password.value) {
                this.setCustomValidity('Passwords do not match.');
            } else {
                this.setCustomValidity('');
            }
        });

        password.addEventListener('input', function() {
            if (confirmPassword.value) {
                confirmPassword.setCustomValidity(
                    confirmPassword.value !== this.value ? 'Passwords do not match.' : ''
                );
            }
        });
    }
</script>

<script src="../assets/js/icon-fallback.js" defer></script>
</body>
</html>
<?php ob_end_flush(); ?>
