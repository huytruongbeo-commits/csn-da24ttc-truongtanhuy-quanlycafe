<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$curUser = function_exists('currentUser') ? currentUser() : ($_SESSION['user'] ?? []);
$loggedIn = function_exists('isLoggedIn') ? isLoggedIn() : (!empty($curUser) || !empty($_SESSION['user_id']));
$userRole = strtoupper((string)($curUser['role'] ?? ($_SESSION['role'] ?? 'CUSTOMER')));
$isAdminUser = ($loggedIn && $userRole === 'ADMIN');
$displayUserName = (string)($curUser['full_name'] ?? ($curUser['username'] ?? ($_SESSION['full_name'] ?? 'Khách hàng')));

$currentPageParam = (string)($_GET['page'] ?? '');
$scriptName = basename((string)($_SERVER['PHP_SELF'] ?? 'index.php'));

$cartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $q) {
        $cartCount += max(0, (int)$q);
    }
}

$flashMsg = $_SESSION['flash_msg'] ?? '';
$flashErr = $_SESSION['flash_err'] ?? '';
unset($_SESSION['flash_msg'], $_SESSION['flash_err']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Brew &amp; Bean — Quản Lý Quán Cà Phê</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    :root {
      --bb-sidebar: #2B160C;
      --bb-sidebar-hover: #3D2113;
      --bb-caramel: #C68B44;
      --bb-caramel-dark: #A97232;
      --bb-bg: #F6EFE4;
      --bb-card: #FBF6EE;
      --bb-text: #2B180E;
      --bb-muted: #7C6A5E;
      --bb-border: #E6D8C5;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      background-color: var(--bb-bg);
      color: var(--bb-text);
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    .bb-layout {
      display: flex;
      min-height: 100vh;
    }
    .bb-sidebar {
      width: 245px;
      flex-shrink: 0;
      background-color: var(--bb-sidebar);
      color: #F7EFE4;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      padding: 20px 14px;
    }
    .bb-brand {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 4px 8px 18px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.08);
      margin-bottom: 16px;
      text-decoration: none;
      color: #FFFFFF;
    }
    .bb-brand-badge {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      background-color: var(--bb-caramel);
      color: #FFFFFF;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.95rem;
    }
    .bb-nav-section {
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.8px;
      text-transform: uppercase;
      color: #C9B7A6;
      padding: 6px 10px 8px;
    }
    .bb-sidebar .nav-link {
      color: #EFE5D8;
      border-radius: 10px;
      padding: 9px 12px;
      margin-bottom: 4px;
      font-size: 0.92rem;
      font-weight: 500;
      display: flex;
      align-items: center;
      justify-content: space-between;
    }
    .bb-sidebar .nav-link:hover {
      background-color: var(--bb-sidebar-hover);
      color: #FFFFFF;
    }
    .bb-sidebar .nav-link.active {
      background-color: var(--bb-caramel);
      color: #FFFFFF;
      font-weight: 700;
    }
    .bb-main {
      flex-grow: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
    }
    .bb-topbar {
      background-color: #FFFFFF;
      border-bottom: 1px solid var(--bb-border);
      padding: 12px 24px;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      position: sticky;
      top: 0;
      z-index: 1020;
    }
    .bb-content {
      padding: 24px;
      flex-grow: 1;
    }
    .hero-banner {
      background: linear-gradient(120deg, #3B2012 0%, #5B331C 100%);
      color: #FFFFFF;
      border-radius: 16px;
      padding: 22px 24px;
      box-shadow: 0 10px 24px rgba(43, 24, 14, 0.12);
    }
    .card-cafe {
      background-color: var(--bb-card);
      border: 1px solid var(--bb-border);
      border-radius: 14px;
      box-shadow: 0 4px 14px rgba(43, 24, 14, 0.05);
    }
    .price-text {
      color: var(--bb-caramel-dark);
    }
    .badge-caramel {
      background-color: var(--bb-caramel);
      color: #FFFFFF;
    }
    .btn-cafe {
      background-color: var(--bb-caramel);
      border-color: var(--bb-caramel);
      color: #FFFFFF;
      font-weight: 600;
    }
    .btn-cafe:hover {
      background-color: var(--bb-caramel-dark);
      border-color: var(--bb-caramel-dark);
      color: #FFFFFF;
    }
    .btn-coffee-outline {
      border: 1px solid var(--bb-caramel);
      color: var(--bb-caramel-dark);
      background-color: transparent;
      font-weight: 600;
    }
    .btn-coffee-outline:hover {
      background-color: var(--bb-caramel);
      color: #FFFFFF;
    }
    @media (max-width: 991.98px) {
      .bb-layout {
        flex-direction: column;
      }
      .bb-sidebar {
        width: 100%;
      }
    }
  </style>
</head>
<body>
<div class="bb-layout">
  <aside class="bb-sidebar">
    <div>
      <a href="./index.php" class="bb-brand">
        <span class="bb-brand-badge">BB</span>
        <div>
          <div class="fw-bold lh-sm">Brew &amp; Bean</div>
          <div class="small text-white-50" style="font-size:0.75rem;">Coffee Management</div>
        </div>
      </a>

      <?php if ($isAdminUser): ?>
        <div class="bb-nav-section">Quản trị viên</div>
        <nav class="nav flex-column">
          <a href="./index.php?page=dashboard" class="nav-link <?= $currentPageParam === 'dashboard' ? 'active' : '' ?>">Tổng quan quán</a>
          <a href="./index.php?page=pos" class="nav-link <?= $currentPageParam === 'pos' ? 'active' : '' ?>">Bán hàng tại quầy</a>
          <a href="./index.php?page=reports" class="nav-link <?= $currentPageParam === 'reports' ? 'active' : '' ?>">Báo cáo doanh thu</a>
          <a href="./index.php?page=orders" class="nav-link <?= $currentPageParam === 'orders' ? 'active' : '' ?>">Quản lý đơn hàng</a>
          <a href="./index.php?page=products" class="nav-link <?= $currentPageParam === 'products' ? 'active' : '' ?>">Quản lý sản phẩm</a>
          <a href="./index.php?page=categories" class="nav-link <?= $currentPageParam === 'categories' ? 'active' : '' ?>">Quản lý danh mục</a>
          <a href="./index.php?page=tables" class="nav-link <?= $currentPageParam === 'tables' ? 'active' : '' ?>">Quản lý bàn</a>
          <a href="./index.php?page=inventory" class="nav-link <?= $currentPageParam === 'inventory' ? 'active' : '' ?>">Kho &amp; nguyên liệu</a>
          <a href="./index.php" class="nav-link <?= ($scriptName === 'index.php' && $currentPageParam === '') ? 'active' : '' ?>">Xem trang thực đơn</a>
        </nav>
      <?php else: ?>
        <div class="bb-nav-section">Khách hàng</div>
        <nav class="nav flex-column">
          <a href="./index.php" class="nav-link <?= $scriptName === 'index.php' ? 'active' : '' ?>">Trang chủ &amp; Thực đơn</a>
          <a href="./index.php#cart-box" class="nav-link">
            <span>Giỏ hàng</span>
            <?php if ($cartCount > 0): ?>
              <span class="badge bg-warning text-dark rounded-pill"><?= $cartCount ?></span>
            <?php endif; ?>
          </a>
          <a href="./my_orders.php" class="nav-link <?= $scriptName === 'my_orders.php' ? 'active' : '' ?>">Đơn hàng của tôi</a>
        </nav>
      <?php endif; ?>
    </div>

    <div class="pt-3 mt-3 border-top border-secondary border-opacity-25 small">
      <?php if ($loggedIn): ?>
        <div class="text-white-50">Xin chào, <strong class="text-white"><?= htmlspecialchars($displayUserName, ENT_QUOTES, 'UTF-8') ?></strong></div>
      <?php else: ?>
        <div class="text-white-50">Chế độ khách vãng lai</div>
      <?php endif; ?>
    </div>
  </aside>

  <div class="bb-main">
    <header class="bb-topbar">
      <div class="fw-semibold">
        Brew &amp; Bean <span class="text-muted mx-1">&bull;</span>
        <span><?= $isAdminUser ? 'Quản trị viên' : 'Khách hàng' ?></span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <?php if ($loggedIn): ?>
          <?php if ($isAdminUser): ?>
            <a href="./index.php?page=dashboard" class="btn btn-sm btn-cafe">Quản trị</a>
          <?php endif; ?>
          <a href="./logout.php" class="btn btn-sm btn-outline-secondary">Đăng xuất</a>
        <?php else: ?>
          <a href="./login.php?portal=customer" class="btn btn-sm btn-cafe">Đăng nhập</a>
          <a href="./register.php" class="btn btn-sm btn-coffee-outline">Đăng ký</a>
        <?php endif; ?>
      </div>
    </header>

    <main class="bb-content">
      <?php if ($flashMsg !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
          <?= htmlspecialchars($flashMsg, ENT_QUOTES, 'UTF-8') ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>
      <?php if ($flashErr !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
          <?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endif; ?>