<?php
require_once __DIR__ . '/config/db.php';
if (file_exists(__DIR__ . '/includes/auth.php')) {
    require_once __DIR__ . '/includes/auth.php';
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function bbGetUserColumns(mysqli $conn): array {
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM `users`");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            if (!empty($row['Field'])) {
                $cols[] = (string)$row['Field'];
            }
        }
    }
    return $cols;
}

function bbVerifyPasswordInput(string $plainInput, string $storedHash): bool {
    if ($storedHash === '') {
        return false;
    }
    if (str_starts_with($storedHash, '$2y$') || str_starts_with($storedHash, '$2a$') || str_starts_with($storedHash, '$argon2')) {
        return password_verify($plainInput, $storedHash);
    }
    if (hash_equals($storedHash, $plainInput)) {
        return true;
    }
    if (strlen($storedHash) === 32 && ctype_xdigit($storedHash) && hash_equals(strtolower($storedHash), md5($plainInput))) {
        return true;
    }
    if (strlen($storedHash) === 64 && ctype_xdigit($storedHash) && hash_equals(strtolower($storedHash), hash('sha256', $plainInput))) {
        return true;
    }
    return password_verify($plainInput, $storedHash);
}

$userCols = bbGetUserColumns($conn);
$passCol = in_array('password_hash', $userCols, true)
    ? 'password_hash'
    : (in_array('password', $userCols, true) ? 'password' : '');
$roleCol = in_array('role', $userCols, true)
    ? 'role'
    : (in_array('user_role', $userCols, true) ? 'user_role' : '');

if (!function_exists('isLoggedIn')) {
    function isLoggedIn(): bool {
        return !empty($_SESSION['user']) || !empty($_SESSION['user_id']);
    }
}

if (!function_exists('currentUser')) {
    function currentUser(): array {
        if (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {
            return $_SESSION['user'];
        }
        return [];
    }
}

if (isLoggedIn()) {
    $u = currentUser();
    $role = strtoupper((string)($u['role'] ?? ($_SESSION['role'] ?? 'CUSTOMER')));
    $dest = ($role === 'ADMIN') ? './index.php?page=dashboard' : './index.php';
    header("Location: {$dest}");
    exit;
}

$rawPortal = (string)($_GET['portal'] ?? ($_GET['mode'] ?? ($_POST['portal'] ?? 'CUSTOMER')));
$portal = strtoupper(trim($rawPortal));
if (!in_array($portal, ['CUSTOMER', 'ADMIN'], true)) {
    $portal = 'CUSTOMER';
}

$error = '';
$loginValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginValue = trim((string)($_POST['username'] ?? $_POST['login'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');

    if ($loginValue === '' || $password === '') {
        $error = 'Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.';
    } else {
        $conds = [];
        $types = '';
        $vals = [];

        foreach (['username', 'email', 'phone'] as $lookupCol) {
            if (in_array($lookupCol, $userCols, true)) {
                $conds[] = "LOWER(`{$lookupCol}`) = LOWER(?)";
                $types .= 's';
                $vals[] = $loginValue;
            }
        }

        $user = null;
        if (!empty($conds)) {
            $sql = "SELECT * FROM `users` WHERE " . implode(' OR ', $conds) . " ORDER BY `id` ASC LIMIT 1";
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$vals);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $user = $res->fetch_assoc();
                }
            }
        }

        $storedSecret = ($user && $passCol !== '') ? (string)($user[$passCol] ?? '') : '';
        $isValid = ($user !== null) && bbVerifyPasswordInput($password, $storedSecret);

        if (!$isValid) {
            $error = 'Thông tin đăng nhập hoặc mật khẩu không chính xác.';
        } else {
            $dbRole = ($roleCol !== '') ? strtoupper((string)($user[$roleCol] ?? 'CUSTOMER')) : 'CUSTOMER';
            if ($dbRole === '') {
                $dbRole = 'CUSTOMER';
            }

            if ($portal === 'ADMIN' && $dbRole !== 'ADMIN') {
                $error = 'Tài khoản này không có quyền truy cập cổng quản trị.';
            } elseif ($portal === 'CUSTOMER' && $dbRole === 'ADMIN') {
                $error = 'Tài khoản quản trị vui lòng chuyển sang tab Quản trị viên.';
            } else {
                $displayName = (string)($user['full_name'] ?? ($user['name'] ?? ($user['username'] ?? $loginValue)));
                $userSession = [
                    'id'        => (int)($user['id'] ?? 0),
                    'username'  => (string)($user['username'] ?? $loginValue),
                    'full_name' => $displayName,
                    'role'      => $dbRole,
                    'email'     => (string)($user['email'] ?? ''),
                    'phone'     => (string)($user['phone'] ?? ''),
                ];
                $_SESSION['user']      = $userSession;
                $_SESSION['user_id']   = (int)($user['id'] ?? 0);
                $_SESSION['username']  = $userSession['username'];
                $_SESSION['full_name'] = $displayName;
                $_SESSION['role']      = $dbRole;

                if ($dbRole === 'ADMIN') {
                    $_SESSION['flash_msg'] = 'Đăng nhập quản trị thành công.';
                    header("Location: ./index.php?page=dashboard");
                } else {
                    $_SESSION['flash_msg'] = 'Đăng nhập thành công.';
                    header("Location: ./index.php");
                }
                exit;
            }
        }
    }
}

$isAdminPortal = ($portal === 'ADMIN');
$badgeText     = $isAdminPortal ? 'CỔNG QUẢN TRỊ' : 'CỔNG KHÁCH HÀNG';
$headingText   = $isAdminPortal ? 'Đăng Nhập Quản Trị' : 'Đăng Nhập Khách Hàng';
$subText       = $isAdminPortal
    ? 'Quản lý đơn hàng, thực đơn, bàn, kho và báo cáo doanh thu'
    : 'Đặt món tại bàn/mang đi & theo dõi đơn hàng';
$userLabel     = $isAdminPortal ? 'Tên đăng nhập quản trị' : 'Tên đăng nhập / Email / SĐT';
$userHolder    = $isAdminPortal ? 'Nhập tài khoản quản trị...' : 'Nhập tài khoản khách...';
$submitText    = $isAdminPortal ? 'Đăng nhập quản trị' : 'Đăng nhập đặt món';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($headingText, ENT_QUOTES, 'UTF-8') ?> — Brew &amp; Bean</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    :root {
      --bb-bg: #3B2012;
      --bb-card: #FBF6EE;
      --bb-caramel: #C68B44;
      --bb-caramel-dark: #A97232;
      --bb-text: #2B180E;
      --bb-muted: #7C6A5E;
      --bb-border: #E6D8C5;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100vh;
      background-color: var(--bb-bg);
      color: var(--bb-text);
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
    }
    .auth-card {
      width: 100%;
      max-width: 440px;
      background-color: var(--bb-card);
      border-radius: 22px;
      padding: 34px 32px 28px;
      box-shadow: 0 22px 48px rgba(0, 0, 0, 0.35), 4px 0 0 var(--bb-caramel);
    }
    .brand-box {
      width: 52px;
      height: 52px;
      border-radius: 14px;
      background-color: var(--bb-caramel);
      color: #FFFFFF;
      font-weight: 800;
      font-size: 1.05rem;
      letter-spacing: 0.5px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      margin: 0 auto 14px;
    }
    .portal-pill {
      display: inline-block;
      background-color: var(--bb-caramel);
      color: #FFFFFF;
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.6px;
      text-transform: uppercase;
      padding: 5px 14px;
      border-radius: 999px;
      margin-bottom: 10px;
    }
    .auth-title {
      font-weight: 800;
      font-size: 1.65rem;
      color: var(--bb-text);
      margin-bottom: 4px;
    }
    .auth-sub {
      color: var(--bb-muted);
      font-size: 0.9rem;
      margin-bottom: 20px;
    }
    .portal-switch {
      background-color: #EFE5D6;
      border-radius: 14px;
      padding: 5px;
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      margin-bottom: 22px;
    }
    .portal-tab {
      text-decoration: none;
      text-align: center;
      padding: 9px 12px;
      border-radius: 10px;
      font-weight: 700;
      font-size: 0.92rem;
      color: #4A372B;
      transition: all 0.15s ease;
    }
    .portal-tab.active {
      background-color: var(--bb-caramel);
      color: #FFFFFF;
      box-shadow: 0 4px 10px rgba(198, 139, 68, 0.35);
    }
    .portal-tab:not(.active):hover {
      background-color: rgba(198, 139, 68, 0.14);
    }
    .form-label {
      font-weight: 700;
      font-size: 0.88rem;
      color: var(--bb-text);
      margin-bottom: 6px;
    }
    .form-control {
      background-color: #FFFFFF;
      border: 1px solid var(--bb-border);
      border-radius: 10px;
      padding: 11px 14px;
      font-size: 0.94rem;
      color: var(--bb-text);
    }
    .form-control::placeholder {
      color: #A89A8E;
    }
    .form-control:focus {
      border-color: var(--bb-caramel);
      box-shadow: 0 0 0 3px rgba(198, 139, 68, 0.2);
    }
    .btn-submit {
      width: 100%;
      background-color: var(--bb-caramel);
      border: none;
      border-radius: 11px;
      padding: 12px 16px;
      font-weight: 700;
      font-size: 0.98rem;
      color: #FFFFFF;
      margin-top: 6px;
      transition: background-color 0.15s ease;
    }
    .btn-submit:hover {
      background-color: var(--bb-caramel-dark);
      color: #FFFFFF;
    }
    .auth-footer {
      margin-top: 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 0.9rem;
    }
    .link-muted {
      color: var(--bb-muted);
      text-decoration: none;
      font-weight: 500;
    }
    .link-muted:hover {
      color: var(--bb-text);
    }
    .link-caramel {
      color: var(--bb-caramel-dark);
      text-decoration: none;
      font-weight: 700;
    }
    .link-caramel:hover {
      text-decoration: underline;
    }
  </style>
</head>
<body>
  <div class="auth-card">
    <div class="text-center">
      <div class="brand-box">BB</div>
      <div class="portal-pill"><?= htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8') ?></div>
      <h1 class="auth-title"><?= htmlspecialchars($headingText, ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="auth-sub"><?= htmlspecialchars($subText, ENT_QUOTES, 'UTF-8') ?></p>
    </div>

    <div class="portal-switch">
      <a href="./login.php?portal=customer" class="portal-tab <?= !$isAdminPortal ? 'active' : '' ?>">Khách hàng</a>
      <a href="./login.php?portal=admin" class="portal-tab <?= $isAdminPortal ? 'active' : '' ?>">Quản trị viên</a>
    </div>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3">
        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="./login.php?portal=<?= $isAdminPortal ? 'admin' : 'customer' ?>">
      <input type="hidden" name="portal" value="<?= $isAdminPortal ? 'ADMIN' : 'CUSTOMER' ?>">

      <div class="mb-3">
        <label class="form-label" for="usernameInput"><?= htmlspecialchars($userLabel, ENT_QUOTES, 'UTF-8') ?></label>
        <input type="text"
               id="usernameInput"
               name="username"
               class="form-control"
               value="<?= htmlspecialchars($loginValue, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="<?= htmlspecialchars($userHolder, ENT_QUOTES, 'UTF-8') ?>"
               required
               autofocus>
      </div>

      <div class="mb-3">
        <label class="form-label" for="passwordInput">Mật khẩu</label>
        <input type="password"
               id="passwordInput"
               name="password"
               class="form-control"
               placeholder="Nhập mật khẩu..."
               required>
      </div>

      <button type="submit" class="btn-submit"><?= htmlspecialchars($submitText, ENT_QUOTES, 'UTF-8') ?></button>
    </form>

    <div class="auth-footer">
      <a href="./index.php" class="link-muted">&larr; Xem thực đơn</a>
      <?php if (!$isAdminPortal): ?>
        <a href="./register.php" class="link-caramel">Đăng ký khách hàng</a>
      <?php else: ?>
        <a href="./login.php?portal=customer" class="link-caramel">Cổng khách hàng</a>
      <?php endif; ?>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>