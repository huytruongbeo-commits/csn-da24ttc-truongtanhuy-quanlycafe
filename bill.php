<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

$orderId   = (int)($_GET['id'] ?? 0);
$orderCode = trim((string)($_GET['code'] ?? ''));

$order = null;
if ($orderId > 0) {
    $stmt = $conn->prepare("SELECT * FROM `orders` WHERE `id` = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $orderId);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
    }
} elseif ($orderCode !== '') {
    $stmt = $conn->prepare("SELECT * FROM `orders` WHERE `order_code` = ? OR `note` LIKE ? LIMIT 1");
    if ($stmt) {
        $like = '%' . $orderCode . '%';
        $stmt->bind_param("ss", $orderCode, $like);
        $stmt->execute();
        $order = $stmt->get_result()->fetch_assoc();
    }
}

if (!$order) {
    $res = $conn->query("SELECT * FROM `orders` ORDER BY `id` DESC LIMIT 1");
    $order = $res ? $res->fetch_assoc() : null;
}
if (!$order) {
    die("Không tìm thấy đơn hàng.");
}

$oid = (int)$order['id'];
$isAdminUser = isAdmin();
$curUser = currentUser();

if (!$isAdminUser && $curUser && !empty($order['user_id']) && (int)$order['user_id'] !== (int)($curUser['id'] ?? 0)) {
    die("Bạn không có quyền xem đơn hàng này.");
}

$flashMsg = (string)($_SESSION['flash_msg'] ?? '');
unset($_SESSION['flash_msg']);
if ($flashMsg === '' || stripos($flashMsg, 'in bill') !== false) {
    $flashMsg = "Đặt hàng thành công! Đơn hàng đã được gửi xuống quầy và đang bắt đầu pha chế.";
}

$items = [];
if (tableExists($conn, 'order_details')) {
    $qItems = $conn->prepare("
        SELECT od.*, p.name AS product_name, p.price AS catalog_price
        FROM `order_details` od
        LEFT JOIN `products` p ON p.id = od.product_id
        WHERE od.`order_id` = ?
    ");
    if ($qItems) {
        $qItems->bind_param("i", $oid);
        $qItems->execute();
        $rItems = $qItems->get_result();
        while ($row = $rItems->fetch_assoc()) {
            $items[] = $row;
        }
    }
}

$displayCode  = (string)($order['order_code'] ?? ('ORD' . $oid));
$customerName = (string)($order['customer_name'] ?? ($curUser['full_name'] ?? 'Khách hàng'));
$orderType    = strtoupper((string)($order['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY' ? 'Mang đi' : 'Tại quán';
$payMethod    = (string)($order['payment_method'] ?? 'CASH');
$rawStatus    = (string)($order['status'] ?? 'PENDING');
$rawPay       = (string)($order['payment_status'] ?? 'UNPAID');
$noteText     = (string)($order['note'] ?? '');
$totalAmount  = (float)($order['total_amount'] ?? ($order['total'] ?? 0));

[$statusLabel, $statusBadge] = orderStatusMeta($rawStatus);
[$payLabel, $payBadge]       = paymentStatusMeta($rawPay);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isAdminUser ? 'Chi Tiết Hóa Đơn' : 'Phiếu Đặt Món' ?> — Brew &amp; Bean</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { background: #F4ECE1; font-family: 'Segoe UI', system-ui, sans-serif; color: #3E2418; }
    .sidebar { width: 240px; min-height: 100vh; background: #2C1810; color: #F5E9DA; padding: 20px 14px; flex-shrink: 0; }
    .sidebar a { color: #E5D3BE; text-decoration: none; display: block; padding: 9px 12px; border-radius: 8px; margin-bottom: 4px; font-size: 0.92rem; }
    .sidebar a:hover { background: rgba(255,255,255,0.08); color: #fff; }
    .bill-card { background: #FAF4EC; border-radius: 18px; padding: 28px 32px; max-width: 740px; margin: 0 auto; box-shadow: 0 10px 28px rgba(44,24,16,0.08); }
    .btn-brew { background: #C58B45; color: #fff; font-weight: 600; border: none; }
    .btn-brew:hover { background: #70452A; color: #fff; }
    @media print {
      .sidebar, .topbar, .no-print { display: none !important; }
      body { background: #fff; }
      .bill-card { box-shadow: none; max-width: 100%; }
    }
    @media (max-width: 991.98px) {
      .d-flex { flex-direction: column; }
      .sidebar { width: 100%; min-height: auto; }
    }
  </style>
</head>
<body>
  <div class="d-flex">
    <aside class="sidebar">
      <div class="d-flex align-items-center gap-2 mb-4 px-2">
        <div class="rounded-3 fw-bold text-white d-flex align-items-center justify-content-center" style="width:38px;height:38px;background:#C58B45;">BB</div>
        <div>
          <div class="fw-bold lh-1">Brew &amp; Bean</div>
          <small class="text-white-50" style="font-size:0.75rem;">Coffee Management</small>
        </div>
      </div>

      <div class="text-uppercase small text-white-50 px-2 mb-2" style="font-size:0.7rem;letter-spacing:0.06em;">
        <?= $isAdminUser ? 'Quản trị viên' : 'Khách hàng' ?>
      </div>
      <?php if ($isAdminUser): ?>
        <a href="./index.php?page=dashboard">Dashboard</a>
        <a href="./index.php?page=pos">Bán hàng tại quầy (POS)</a>
        <a href="./index.php?page=reports">Báo cáo doanh thu</a>
        <a href="./index.php?page=orders">Quản lý đơn hàng</a>
        <a href="./index.php?page=products">Quản lý sản phẩm</a>
        <a href="./index.php?page=categories">Quản lý danh mục</a>
        <a href="./index.php?page=tables">Quản lý bàn</a>
        <a href="./index.php?page=inventory">Kho &amp; nguyên liệu</a>
      <?php else: ?>
        <a href="./index.php">Trang chủ &amp; Thực đơn</a>
        <a href="./my_orders.php">Đơn hàng của tôi</a>
        <a href="./index.php?view=profile">Tài khoản cá nhân</a>
      <?php endif; ?>

      <div class="mt-4 pt-3 border-top border-secondary small px-2 text-white-50">
        Xin chào, <strong class="text-white"><?= htmlspecialchars($curUser['full_name'] ?? 'Khách hàng') ?></strong>
      </div>
    </aside>

    <div class="flex-grow-1">
      <div class="topbar bg-white border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
        <div class="fw-semibold">Brew &amp; Bean &bull; <?= $isAdminUser ? 'Quản trị viên' : 'Khách hàng' ?></div>
        <a href="<?= $isAdminUser ? './index.php?page=orders' : './my_orders.php' ?>" class="btn btn-sm btn-brew rounded-pill px-3">
          <?= $isAdminUser ? 'Danh sách đơn hàng' : 'Xem đơn pha chế' ?>
        </a>
      </div>

      <div class="p-4">
        <?php if (!$isAdminUser): ?>
          <div class="alert alert-success border-0 shadow-sm mb-3" style="max-width:740px;margin:0 auto;">
            <strong><?= htmlspecialchars($flashMsg) ?></strong>
          </div>
        <?php endif; ?>

        <div class="bill-card mt-3">
          <div class="text-center mb-4">
            <h4 class="fw-bold mb-1">BREW &amp; BEAN COFFEE</h4>
            <div class="text-muted small mb-2">
              <?= $isAdminUser ? 'Hóa Đơn Thanh Toán &amp; Chi Tiết Đơn' : 'Phiếu Đặt Món &amp; Theo Dõi Pha Chế' ?>
            </div>
            <span class="badge bg-dark px-3 py-2">Mã đơn: <?= htmlspecialchars($displayCode) ?></span>
          </div>

          <div class="row g-2 small mb-3 pb-3 border-bottom">
            <div class="col-sm-6"><strong>Khách hàng:</strong> <?= htmlspecialchars($customerName) ?></div>
            <div class="col-sm-6 text-sm-end"><strong>Hình thức:</strong> <?= htmlspecialchars($orderType) ?></div>
            <div class="col-sm-6">
              <strong>Trạng thái đơn:</strong>
              <span class="badge <?= $statusBadge ?>"><?= htmlspecialchars($statusLabel) ?></span>
            </div>
            <div class="col-sm-6 text-sm-end">
              <strong>Thanh toán:</strong>
              <span class="badge <?= $payBadge ?>"><?= htmlspecialchars($payLabel) ?></span>
              <span class="text-muted">(<?= htmlspecialchars($payMethod) ?>)</span>
            </div>
            <?php if ($noteText !== ''): ?>
              <div class="col-12 mt-2"><strong>Ghi chú:</strong> <?= htmlspecialchars($noteText) ?></div>
            <?php endif; ?>
          </div>

          <table class="table table-sm align-middle mb-3">
            <thead>
              <tr>
                <th>Món</th>
                <th class="text-center">SL</th>
                <th class="text-end">Thành tiền</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $it): ?>
                <?php
                  $qty   = max(1, (int)($it['quantity'] ?? ($it['qty'] ?? 1)));
                  $price = (float)($it['unit_price'] ?? ($it['price'] ?? ($it['catalog_price'] ?? 0)));
                  $sub   = (float)($it['subtotal'] ?? ($it['total_price'] ?? 0));
                  if ($sub <= 0) {
                      $sub = ($price > 0) ? ($price * $qty) : ($totalAmount / max(1, count($items)));
                  }
                ?>
                <tr>
                  <td><?= htmlspecialchars($it['product_name'] ?? ('Món #' . ($it['product_id'] ?? ''))) ?></td>
                  <td class="text-center"><?= $qty ?></td>
                  <td class="text-end"><?= number_format($sub, 0, ',', '.') ?>đ</td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <div class="d-flex justify-content-between align-items-center pt-2 border-top mb-4">
            <strong class="fs-5">Tổng cộng:</strong>
            <strong class="fs-4" style="color:#A66A28;"><?= number_format($totalAmount, 0, ',', '.') ?>đ</strong>
          </div>

          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 no-print">
            <a href="<?= $isAdminUser ? './index.php?page=orders' : './index.php' ?>" class="btn btn-outline-secondary">
              &larr; <?= $isAdminUser ? 'Quay lại Quản lý đơn' : 'Tiếp tục đặt món' ?>
            </a>
            <?php if ($isAdminUser): ?>
              <button type="button" onclick="window.print()" class="btn btn-brew px-4">In hóa đơn</button>
            <?php else: ?>
              <a href="./my_orders.php" class="btn btn-brew px-4">Xem đơn hàng của tôi</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</body>
</html>