<?php
if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
    @session_start();
}

function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

function require_login(): void {
    if (!is_logged_in()) {
        if (!headers_sent()) {
            header("Location: ../auth/login.php");
        }
        exit;
    }
}

function get_user_name(): string {
    return (string) ($_SESSION['name'] ?? $_SESSION['full_name'] ?? 'Guest');
}

function get_user_role(): string {
    return strtolower(trim((string) ($_SESSION['role'] ?? '')));
}

function csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf_token'];
}

function csrf_token_is_valid($token): bool {
    return is_string($token)
        && isset($_SESSION['_csrf_token'])
        && is_string($_SESSION['_csrf_token'])
        && hash_equals($_SESSION['_csrf_token'], $token);
}

function require_role(array $allowed_roles): void {
    require_login();

    $user_role = get_user_role();
    $normalized_allowed = array_map(
        static fn($r) => strtolower(trim((string) $r)),
        $allowed_roles
    );

    if (!in_array($user_role, $normalized_allowed, true)) {
        if (!headers_sent()) {
            if ($user_role === 'admin') {
                header("Location: ../admin/index.php");
            } elseif ($user_role === 'franchisee') {
                header("Location: ../franchise/index.php");
            } elseif (in_array($user_role, ['driver', 'rider', 'delivery'], true)) {
                header("Location: ../delivery/index.php");
            } elseif ($user_role === 'customer') {
                header("Location: ../customer/index.php");
            } else {
                header("Location: ../index.php");
            }
        }
        exit;
    }
}
?>
