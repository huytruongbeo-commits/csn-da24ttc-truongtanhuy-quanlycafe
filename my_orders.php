<?php
require_once __DIR__ . '/config/db.php';
if (file_exists(__DIR__ . '/includes/auth.php')) {
    require_once __DIR__ . '/includes/auth.php';
}
if (file_exists(__DIR__ . '/includes/helpers.php')) {
    require_once __DIR__ . '/includes/helpers.php';
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function bbMyOrdersHasColumn(mysqli $conn, string $table, string $col): bool {
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $safeCol   = $conn->real_escape_string($col);
    $res = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeCol}'");
    return $res && $res->num_rows > 0;
}

function bbMyOrderStatusLabel(string $st): array {
    return match (strtoupper(trim($st))) {
        'PENDING'               => ['Chờ xác nhận', 'bg-secondary text-white'],
        'CONFIRMED'             => ['Đã xác nhận', 'bg-info text-dark'],
        'BREWING', 'PROCESSING' => ['Đang pha chế', 'bg-warning text-dark'],
        'READY'                 => ['Sẵn sàng phục vụ', 'bg-primary text-white'],
        'COMPLETED', 'DONE'     => ['Hoàn thành', 'bg-success text-white'],
        'CANCELLED', 'CANCELED' => ['Đã hủy', 'bg-danger text-white'],
        default                 => ['Đang pha chế', 'bg-warning text-dark'],
    };
}

function bbMyOrderTypeLabel(string $type): string {
    $u = strtoupper(trim($type));
    if ($u === 'TAKEAWAY') return 'Mang đi';
    if ($u === 'DINE_IN') return 'Tại quán';
    return $type !== '' ? $type : 'Tại quán';
}

function bbMyOrderAmount(array $row): float {
    foreach (['final_total', 'total_amount', 'total_price', 'subtotal'] as $col) {
        if (isset($row[$col]) && is_numeric($row[$col]) && (float)$row[$col] > 0) {
            return (float)$row[$col];
        }
    }
    foreach (['final_total', 'total_amount', 'total_price', 'subtotal'] as $col) {
        if (isset($row[$col]) && is_numeric($row[$col])) {
            return (float)$row[$col];
        }
    }
    return 0.0;
}

$sessionUser = (isset($_SESSION['user']) && is_array($_SESSION['user'])) ? $_SESSION['user'] : [];
$currentUserId = (int)($sessionUser['id'] ?? ($_SESSION['user_id'] ?? 0));
$currentRole   = strtoupper((string)($sessionUser['role'] ?? ($_SESSION['role'] ?? 'CUSTOMER')));
$currentName   = (string)($sessionUser['full_name'] ?? ($sessionUser['username'] ?? ($_SESSION['full_name'] ?? 'Khách hàng')));

if ($currentUserId <= 0) {
    header("Location: ./login.php?portal=customer");
    exit;
}

$hasUserIdCol = bbMyOrdersHasColumn($conn, 'orders', 'user_id');
$stCol = null;
foreach (['status', 'prep_status', 'order_status', 'state'] as $candidateSt) {
    if (bbMyOrdersHasColumn($conn, 'orders', $candidateSt)) {
        $stCol = $candidateSt;
        break;
    }
}

$myOrders = [];
if ($hasUserIdCol) {
    $stmt = $conn->prepare("SELECT * FROM `orders` WHERE `user_id` = ? ORDER BY `id` DESC");
    if ($stmt) {
        $stmt->bind_param("i", $currentUserId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($res && $row = $res->fetch_assoc()) {
            $myOrders[] = $row;
        }
    }
} else {
    // Nếu bảng orders không có cột user_id, không hiển thị lẫn đơn của người khác
    $myOrders = [];
}

if (file_exists(__DIR__ . '/includes/header.php')) {
    require_once __DIR__ . '/includes/header.php';
} else {
    ?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Đơn Hàng Của Tôi — Brew &amp; Bean</title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>
    <body class="bg-light">
    <div class="container py-4">
    <?php
}
?>

<div class="card border-0 shadow-sm rounded-4 p-4 mb-4" style="background:#FBF6EE;">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h3 class="fw-bold mb-1" style="color:#2B180E;">Đơn Hàng &amp; Trạng Thái Pha Chế</h3>
      <p class="text-muted small mb-0">
        Tài khoản: <strong><?= htmlspecialchars($currentName, ENT_QUOTES, 'UTF-8') ?></strong>
        — Chỉ hiển thị các đơn hàng thuộc tài khoản này.
      </p>
    </div>
    <div class="d-flex gap-2">
      <a href="./my_orders.php" class="btn btn-sm btn-outline-secondary">Làm mới trạng thái</a>
      <a href="./index.php" class="btn btn-sm text-white fw-semibold" style="background:#C68B44;">+ Đặt thêm món</a>
    </div>
  </div>

  <?php if (empty($myOrders)): ?>
    <div class="text-center py-5 bg-white rounded-3 border">
      <div class="fw-semibold fs-6 mb-1" style="color:#2B180E;">Tài khoản của bạn chưa có đơn hàng nào</div>
      <p class="text-muted small mb-3">Khi bạn đặt món trên thực đơn, đơn hàng và trạng thái pha chế sẽ xuất hiện tại đây.</p>
      <a href="./index.php" class="btn btn-sm text-white fw-semibold px-4 py-2" style="background:#C68B44;">Đi tới thực đơn</a>
    </div>
  <?php else: ?>
    <div class="table-responsive bg-white rounded-3 border">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Mã đơn</th>
            <th>Khách hàng</th>
            <th>Hình thức</th>
            <th>Tổng tiền</th>
            <th>Trạng thái pha chế</th>
            <th class="text-end">Chi tiết</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($myOrders as $ord):
            $oid = (int)($ord['id'] ?? 0);
            $ocode = (string)($ord['order_code'] ?? ('ORD' . $oid));
            $otype = bbMyOrderTypeLabel((string)($ord['order_type'] ?? 'DINE_IN'));
            $rawStatus = $stCol ? (string)($ord[$stCol] ?? 'BREWING') : 'BREWING';
            [$stLabel, $stBadge] = bbMyOrderStatusLabel($rawStatus);
            $amount = bbMyOrderAmount($ord);
          ?>
            <tr>
              <td class="fw-bold"><?= htmlspecialchars($ocode, ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($currentName, ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($otype, ENT_QUOTES, 'UTF-8') ?></td>
              <td class="fw-bold" style="color:#B5762B;"><?= number_format($amount, 0, ',', '.') ?>đ</td>
              <td><span class="badge <?= $stBadge ?>"><?= htmlspecialchars($stLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td class="text-end">
                <a href="./bill.php?id=<?= $oid ?>&amp;code=<?= urlencode($ocode) ?>" class="btn btn-sm btn-outline-warning text-dark fw-semibold">Xem phiếu</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if (!file_exists(__DIR__ . '/includes/header.php')): ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php endif; ?>