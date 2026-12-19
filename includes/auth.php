<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function currentUser(): ?array {
    if (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {
        return $_SESSION['user'];
    }
    return null;
}

function normalizeRole(string $role): string {
    $r = strtoupper(trim($role));
    if (in_array($r, ['ADMIN', 'QUAN_TRI', 'QUAN_TRI_VIEN', 'ADMINISTRATOR'], true)) {
        return 'ADMIN';
    }
    if (in_array($r, ['STAFF', 'NHAN_VIEN', 'CASHIER', 'THU_NGAN', 'BARISTA'], true)) {
        return 'STAFF';
    }
    return 'CUSTOMER';
}

function currentUserRole(): string {
    $u = currentUser();
    if (!$u) {
        return 'GUEST';
    }
    return normalizeRole((string)($u['role'] ?? 'CUSTOMER'));
}

function isAdmin(): bool {
    return in_array(currentUserRole(), ['ADMIN', 'STAFF'], true);
}

function isCustomer(): bool {
    return currentUserRole() === 'CUSTOMER';
}

function requireLogin(): void {
    if (!currentUser()) {
        $_SESSION['flash_err'] = "Vui lòng đăng nhập để sử dụng chức năng này.";
        header("Location: ./login.php");
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        $_SESSION['flash_err'] = "Tài khoản khách hàng không có quyền truy cập khu vực quản trị.";
        header("Location: ./index.php");
        exit;
    }
}

function csrfToken(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function verifyCsrf(): bool {
    $token = (string)($_POST['csrf_token'] ?? '');
    $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
    if ($token === '' || $sessionToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $token);
}