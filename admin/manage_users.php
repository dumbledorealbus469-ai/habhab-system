<?php
session_start();

require_once '../includes/helpers.php';
require_once '../config/db_connect.php';

require_login();
require_role(['admin']);

$msg = '';
$error = '';

// ✅ HANDLE BLOCK / ACTIVATE / DELETE USER
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['user_action'])) {
    $user_id = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($user_id <= 0) {
        $error = "❌ Invalid user.";
    } elseif ($user_id === (int)$_SESSION['user_id']) {
        $error = "⚠️ You cannot modify your own account.";
    } else {
        try {
            if ($action === 'block') {
                $stmt = $pdo->prepare("UPDATE users SET status = 'blocked' WHERE id = ?");
                $stmt->execute([$user_id]);
                $msg = "🚫 User has been blocked — cannot log in anymore.";
            }
            elseif ($action === 'activate') {
                $stmt = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?");
                $stmt->execute([$user_id]);
                $msg = "✅ User has been activated — can log in again.";
            }
            elseif ($action === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $msg = "🗑️ User has been permanently deleted.";
            }
        } catch (PDOException $e) {
            error_log('User management action failed: ' . $e->getMessage());
            $error = "Unable to complete the user action. Please try again.";
        }
    }
}

// ✅ Handle role update
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_role'])) {
    $user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $new_role = $_POST['new_role'] ?? '';
    $allowed = ['customer', 'franchisee', 'rider', 'admin'];

    if (!$user_id || !in_array($new_role, $allowed, true)) {
        $error = "Invalid user or role selection.";
    } elseif ((int)$user_id === (int)$_SESSION['user_id'] && $new_role !== 'admin') {
        $error = "You cannot remove your own administrator role.";
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->execute([$new_role, $user_id]);
            if ($stmt->rowCount() > 0) {
                $msg = "User role successfully updated!";
            }
        } catch (PDOException $e) {
            $error = "Unable to update user role.";
        }
    }
}

// ✅ Get all users
$stmt = $pdo->query("SELECT id, name, email, role, status, created_at FROM users ORDER BY created_at DESC");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ✅ Calculate user statistics
$totalUsers = count($users);
$customerCount = $franchiseeCount = $riderCount = $adminCount = $blockedCount = 0;
foreach ($users as $u) {
    if (($u['status'] ?? 'active') === 'blocked') { $blockedCount++; continue; }
    switch ($u['role']) {
        case 'customer': $customerCount++; break;
        case 'franchisee': $franchiseeCount++; break;
        case 'rider': $riderCount++; break;
        case 'admin': $adminCount++; break;
    }
}

$roleLabels = ['customer' => 'Customer', 'franchisee' => 'Franchise', 'rider' => 'Rider', 'admin' => 'Admin'];
$roleIcons = ['customer' => 'fa-user', 'franchisee' => 'fa-store', 'rider' => 'fa-motorcycle', 'admin' => 'fa-shield-halved'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | HABHAB Admin</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #0b0b0b;
            color: #f5f5f5;
            font-family: 'Inter', sans-serif;
        }
        .users-container {
            max-width: 1300px;
            margin: auto;
            padding: 40px 22px 70px;
        }
        .users-hero {
            position: relative;
            overflow: hidden;
            padding: 40px;
            border: 1px solid #353535;
            border-radius: 23px;
            background: linear-gradient(120deg, #252525, #111 65%, #303030);
            margin-bottom: 30px;
        }
        .users-hero::before {
            content: "";
            position: absolute;
            width: 270px;
            height: 270px;
            border: 1px solid rgba(255,255,255,.08);
            border-radius: 50%;
            right: -65px;
            top: -105px;
        }
        .hero-content { position: relative; z-index: 1; }
        .hero-tag {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 8px 14px;
            border-radius: 30px;
            background: #383838;
            color: #ddd;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
        }
        .users-hero h1 {
            font-size: clamp(30px, 5vw, 43px);
            font-weight: 900;
            letter-spacing: -1.5px;
            margin: 20px 0 10px;
        }
        .users-hero h1 span { color: #aaa; }
        .users-hero p {
            color: #aaa;
            max-width: 550px;
            font-size: 13px;
            line-height: 1.8;
            margin: 0;
        }
        .hero-decoration {
            position: absolute;
            right: 45px;
            bottom: 20px;
            font-size: 100px;
            color: rgba(255,255,255,.07);
            transform: rotate(-10deg);
        }
        .alert-message {
            padding: 15px 18px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        .alert-success {
            background: #1d3024;
            border: 1px solid #466b53;
            color: #b6e5c0;
        }
        .alert-error {
            background: #351f1f;
            border: 1px solid #754444;
            color: #e6aaaa;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 14px;
            margin-bottom: 35px;
        }
        .stat-card {
            padding: 20px;
            border-radius: 17px;
            background: #171717;
            border: 1px solid #303030;
            transition: .25s ease;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            background: #202020;
            border-color: #777;
        }
        .stat-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 13px;
            background: #292929;
            color: #ddd;
            font-size: 16px;
            margin-bottom: 16px;
        }
        .stat-card strong {
            display: block;
            font-size: 27px;
            font-weight: 900;
            margin-bottom: 5px;
        }
        .stat-card small {
            color: #888;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .7px;
        }
        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }
        .section-heading h2 {
            font-size: 19px;
            font-weight: 800;
            margin: 0;
        }
        .section-heading span { color: #888; font-size: 11px; }
        .users-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 13px;
            padding: 17px;
            background: #171717;
            border: 1px solid #303030;
            border-radius: 15px 15px 0 0;
        }
        .search-box { position: relative; flex: 1; min-width: 220px; }
        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #777;
            font-size: 13px;
        }
        .search-box input {
            width: 100%;
            padding: 12px 14px 12px 40px;
            background: #222;
            border: 1px solid #383838;
            border-radius: 9px;
            color: white;
            font-family: inherit;
            font-size: 12px;
            outline: none;
        }
        .filter-select {
            padding: 12px 15px;
            min-width: 160px;
            background: #222;
            border: 1px solid #383838;
            border-radius: 9px;
            color: #ddd;
            font-family: inherit;
            font-size: 12px;
            outline: none;
            cursor: pointer;
        }
        .table-wrapper {
            overflow-x: auto;
            background: #171717;
            border: 1px solid #303030;
            border-top: none;
            border-radius: 0 0 15px 15px;
        }
        .users-table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
            text-align: left;
        }
        .users-table th {
            padding: 16px 18px;
            color: #999;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            border-bottom: 1px solid #383838;
        }
        .users-table td {
            padding: 17px 18px;
            border-bottom: 1px solid #292929;
            color: #ddd;
            font-size: 12px;
        }
        .users-table tbody tr:hover { background: #222; }
        .user-profile { display: flex; align-items: center; gap: 12px; }
        .user-avatar {
            width: 39px;
            height: 39px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: linear-gradient(145deg, #494949, #252525);
            border: 1px solid #555;
            border-radius: 12px;
            color: #eee;
            font-size: 14px;
            font-weight: 900;
        }
        .user-name { font-weight: 800; color: #eee; font-size: 12px; }
        .user-id { color: #777; font-size: 10px; margin-top: 4px; }
        .user-email { color: #aaa; overflow-wrap: anywhere; }
        .date-text { color: #888; font-size: 11px; }
        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 11px;
            border-radius: 30px;
            font-size: 10px;
            font-weight: 800;
            border: 1px solid #444;
            background: #292929;
            color: #ddd;
        }
        .role-customer { background: #252525; color: #ccc; }
        .role-franchisee { background: #302b22; color: #dfc99d; border-color: #62543a; }
        .role-rider { background: #252b30; color: #b4c9dc; border-color: #455667; }
        .role-admin { background: #30252f; color: #d7b5d5; border-color: #654d62; }
        .status-blocked {
            background: #3b2e1f;
            color: #fcd38d;
            border: 1px solid #856438;
        }
        .role-form { display: flex; align-items: center; gap: 6px; }
        .role-form select {
            padding: 8px 6px;
            background: #242424;
            border: 1px solid #444;
            border-radius: 7px;
            color: #eee;
            font-family: inherit;
            font-size: 11px;
            outline: none;
        }
        .save-btn {
            border: none;
            border-radius: 7px;
            padding: 8px 10px;
            background: linear-gradient(135deg, #eee, #aaa);
            color: #111;
            cursor: pointer;
        }
        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        .btn-block {
            background: #2e2618;
            border: 1px solid #6b5430;
            color: #f8c569;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 10px;
            cursor: pointer;
        }
        .btn-activate {
            background: #1a2e1f;
            border: 1px solid #3f6b4c;
            color: #86efac;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 10px;
            cursor: pointer;
        }
        .btn-delete {
            background: #3b1f1f;
            border: 1px solid #7a3838;
            color: #f8a8a8;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 10px;
            cursor: pointer;
        }
        .self-label { color: #888; font-size: 10px; font-weight: 700; }
        .empty-state {
            text-align: center;
            padding: 65px 20px;
            background: #171717;
            border: 1px solid #303030;
            border-radius: 18px;
        }
        .empty-icon {
            width: 85px;
            height: 85px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 24px;
            background: #252525;
            color: #aaa;
            font-size: 34px;
            margin: 0 auto 20px;
        }
        .back-link {
            display: flex;
            justify-content: center;
            margin-top: 30px;
        }
        .back-link a {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 13px 21px;
            border: 1px solid #454545;
            border-radius: 10px;
            color: #ddd;
            font-size: 12px;
            font-weight: 800;
            text-decoration: none;
        }
        .back-link a:hover { background: #252525; border-color: #888; color: #fff; }
        @media(max-width: 1000px) {
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
        }
        @media(max-width: 650px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>

<body>
<?php include '../includes/navbar.php'; ?>

<main class="users-container">
    <section class="users-hero">
        <div class="hero-content">
            <div class="hero-tag"><i class="fa-solid fa
-shield-halved"></i> HABHAB ADMIN CONTROL</div>
            <h1>User <span>Management.</span></h1>
            <p>Manage all registered accounts in your HABHAB platform.
            Review user information, monitor account roles,
            and control access levels.</p>
        </div>
        <div class="hero-decoration"><i class="fa-solid fa-users-gear"></i></div>
    </section>

    <?php if ($msg): ?>
        <div class="alert-message alert-success">
            <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert-message alert-error">
            <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="section-heading">
        <h2><i class="fa-solid fa-chart-pie"></i> User Overview</h2>
        <span>ACCOUNT SUMMARY</span>
    </div>

    <section class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-users"></i></div>
            <strong><?= number_format($totalUsers) ?></strong>
            <small>Total Users</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-user"></i></div>
            <strong><?= number_format($customerCount) ?></strong>
            <small>Customers</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-store"></i></div>
            <strong><?= number_format($franchiseeCount) ?></strong>
            <small>Franchise Owners</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-motorcycle"></i></div>
            <strong><?= number_format($riderCount) ?></strong>
            <small>Riders</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-shield-halved"></i></div>
            <strong><?= number_format($adminCount) ?></strong>
            <small>Admins</small>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fa-solid fa-ban"></i></div>
            <strong><?= number_format($blockedCount) ?></strong>
            <small>Blocked</small>
        </div>
    </section>

    <div class="section-heading">
        <h2><i class="fa-solid fa-address-book"></i> Registered Accounts</h2>
        <span><?= number_format($totalUsers) ?> ACCOUNT(S)</span>
    </div>

    <?php if (empty($users)): ?>
        <section class="empty-state">
            <div class="empty-icon"><i class="fa-solid fa-user-slash"></i></div>
            <h3>No Registered Users</h3>
            <p>There are currently no user accounts in the HABHAB platform.</p>
        </section>
    <?php else: ?>
        <section class="users-section">
            <div class="users-toolbar">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="userSearch" placeholder="Search by name, email, or ID...">
                </div>
                <select id="roleFilter" class="filter-select">
                    <option value="all">All User Roles</option>
                    <option value="customer">Customers</option>
                    <option value="franchisee">Franchise Owners</option>
                    <option value="rider">Riders</option>
                    <option value="admin">Administrators</option>
                    <option value="blocked">Blocked Only</option>
                </select>
            </div>

            <div class="table-wrapper">
                <table class="users-table">
                    <thead>
                        <tr>
                            <th>User Information</th>
                            <th>Email Address</th>
                            <th>Account Role</th>
                            <th>Status</th>
                            <th>Date Registered</th>
                            <th style="text-align:center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="usersTableBody">
                        <?php foreach ($users as $u): ?>
                            <?php
                                $role = $u['role'] ?? 'customer';
                                $status = $u['status'] ?? 'active';
                                $roleLabel = $roleLabels[$role] ?? ucfirst($role);
                                $roleIcon = $roleIcons[$role] ?? 'fa-user';
                            ?>
                            <tr
                                class="user-row"
                                data-name="<?= htmlspecialchars(strtolower($u['name'] ?? ''), ENT_QUOTES) ?>"
                                data-email="<?= htmlspecialchars(strtolower($u['email'] ?? ''), ENT_QUOTES) ?>"
                                data-id="<?= (int)$u['id'] ?>"
                                data-role="<?= htmlspecialchars($role, ENT_QUOTES) ?>"
                                data-status="<?= htmlspecialchars($status, ENT_QUOTES) ?>"
                            >
                                <td>
                                    <div class="user-profile">
                                        <div class="user-avatar">
                                            <?= htmlspecialchars(strtoupper(substr($u['name'] ?? 'U', 0, 1))) ?>
                                        </div>
                                        <div>
                                            <div class="user-name">
                                                <?= htmlspecialchars($u['name'] ?? 'Unknown User') ?>
                                            </div>
                                            <span class="user-id">ID: #<?= (int)$u['id'] ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="user-email"><?= htmlspecialchars($u['email'] ?? '') ?></span></td>
                                <td>
                                    <span class="role-badge role-<?= htmlspecialchars($role) ?>">
                                        <i class="fa-solid <?= htmlspecialchars($roleIcon) ?>"></i>
                                        <?= htmlspecialchars($roleLabel) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($status === 'blocked'): ?>
                                        <span class="role-badge status-blocked">
                                            <i class="fa-solid fa-ban"></i> BLOCKED
                                        </span>
                                    <?php else: ?>
                                        <span style="color:#86efac; font-size:11px;">
                                            <i class="fa-solid fa-circle-check"></i> Active
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="date-text">
                                        <?= !empty($u['created_at'])
                                            ? date('M j, Y', strtotime($u['created_at']))
                                            : 'N/A' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ((int)$u['id'] === (int)$_SESSION['user_id']): ?>
                                        <div class="self-label"><i class="fa-solid fa-lock"></i> Your Account</div>
                                    <?php else: ?>
                                        <div class="action-buttons">
                                            <!-- Role Update -->
                                            <form method="POST" class="role-form" style="display:inline;">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <select name="new_role" required onchange="this.form.submit()">
                                                    <option value="customer" <?= $role === 'customer' ? 'selected' : '' ?>>Customer</option>
                                                    <option value="franchisee" <?= $role === 'franchisee' ? 'selected' : '' ?>>Franchise</option>
                                                    <option value="rider" <?= $role === 'rider' ? 'selected' : '' ?>>Rider</option>
                                                    <option value="admin" <?= $role === 'admin' ? 'selected' : '' ?>>Admin</option>
                                                </select>
                                                <input type="hidden" name="update_role" value="1">
                                            </form>

                                            <?php if ($status === 'active'): ?>
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('🚫 Block this user? They will no longer be able to log in.');">
                                                    <input type="hidden" name="user_action" value="1">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <input type="hidden" name="action" value="block">
                                                    <button type="submit" class="btn-block" title="Block User">🚫</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST" style="display:inline;" onsubmit="return confirm('✅ Activate this user? They will be able to log in again.');">
                                                    <input type="hidden" name="user_action" value="1">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <input type="hidden" name="action" value="activate">
                                                    <button type="submit" class="btn-activate" title="Activate User">✅</button>
                                                </form>
                                            <?php endif; ?>

                                            <form method="POST" style="display:inline;" onsubmit="return confirm('⚠️ WARNING: This will PERMANENTLY delete this user. Cannot be undone! Continue?');">
                                                <input type="hidden" name="user_action" value="1">
                                                <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button type="submit" class="btn-delete" title="Delete User">🗑️</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <div class="back-link">
        <a href="index.php"><i class="fa-solid fa-arrow-left"></i> Back to Admin Dashboard</a>
    </div>
</main>

<script>
    const searchInput = document.getElementById('userSearch');
    const roleFilter = document.getElementById('roleFilter');
    const userRows = document.querySelectorAll('.user-row');

    function filterUsers() {
        const searchValue = searchInput.value.toLowerCase().trim();
        const selectedRole = roleFilter.value;

        userRows.forEach(row => {
            const name = row.dataset.name || '';
            const email = row.dataset.email || '';
            const id = row.dataset.id || '';
            const role = row.dataset.role || '';
            const status = row.dataset.status || 'active';

            const matchesSearch = name.includes(searchValue) || email.includes(searchValue) || id.includes(searchValue);
            let matchesRole = selectedRole === 'all';
            if (selectedRole === 'blocked') {
                matchesRole = status === 'blocked';
            } else {
                matchesRole = selectedRole === 'all' || role === selectedRole;
            }

            row.style.display = (matchesSearch && matchesRole) ? '' : 'none';
        });
    }

    searchInput.addEventListener('input', filterUsers);
    roleFilter.addEventListener('change', filterUsers);
</script>

</body>
</html>
