<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

function adminHasCol(mysqli $conn, string $table, string $col): bool {
    $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$conn->real_escape_string($col)}'");
    return $res && $res->num_rows > 0;
}

function safeCount(mysqli $conn, string $sql): int {
    $res = $conn->query($sql);
    if (!$res) {
        return 0;
    }
    $row = $res->fetch_assoc();
    return (int)($row['c'] ?? 0);
}

function safeSum(mysqli $conn, string $sql): float {
    $res = $conn->query($sql);
    if (!$res) {
        return 0.0;
    }
    $row = $res->fetch_assoc();
    return (float)($row['s'] ?? 0);
}

$hasPrepStatus = adminHasCol($conn, 'orders', 'prep_status');
$hasStatus = adminHasCol($conn, 'orders', 'status');
$hasPayStatus = adminHasCol($conn, 'orders', 'payment_status');
$hasTotalAmount = adminHasCol($conn, 'orders', 'total_amount');
$hasFinalTotal = adminHasCol($conn, 'orders', 'final_total');
$hasTotalPrice = adminHasCol($conn, 'orders', 'total_price');
$hasUserId = adminHasCol($conn, 'orders', 'user_id');
$hasTableId = adminHasCol($conn, 'orders', 'table_id');

$statusCol = $hasPrepStatus ? 'prep_status' : ($hasStatus ? 'status' : '');
$moneyCol = $hasTotalAmount ? 'total_amount' : ($hasFinalTotal ? 'final_total' : ($hasTotalPrice ? 'total_price' : '0'));
$allStatuses = ['PENDING', 'CONFIRMED', 'PREPARING', 'READY', 'COMPLETED', 'CANCELLED'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $_SESSION['flash_err'] = "Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng thử lại.";
        header("Location: /cafe_quan_ly/admin/index.php");
        exit;
    }

    $act = $_POST['act'] ?? '';
    if ($act === 'update_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $nextStatus = strtoupper(trim((string)($_POST['status'] ?? 'PENDING')));

        if ($orderId > 0 && in_array($nextStatus, $allStatuses, true) && $statusCol !== '') {
            $curStmt = $conn->prepare("SELECT `{$statusCol}` AS st FROM `orders` WHERE `id` = ? LIMIT 1");
            if ($curStmt) {
                $curStmt->bind_param("i", $orderId);
                $curStmt->execute();
                $curRow = $curStmt->get_result()->fetch_assoc();
                if ($curRow) {
                    $curStatus = strtoupper((string)($curRow['st'] ?? 'PENDING'));
                    if (!canTransitionOrderStatus($curStatus, $nextStatus)) {
                        $_SESSION['flash_err'] = "Không thể chuyển trạng thái từ {$curStatus} sang {$nextStatus}.";
                    } else {
                        $sets = ["`{$statusCol}` = ?"];
                        if ($hasStatus && $statusCol !== 'status') {
                            $sets[] = "`status` = ?";
                        }
                        if ($nextStatus === 'COMPLETED' && $hasPayStatus) {
                            $sets[] = "`payment_status` = 'PAID'";
                        }
                        $sqlUpd = "UPDATE `orders` SET " . implode(', ', $sets) . " WHERE `id` = ?";
                        $upd = $conn->prepare($sqlUpd);
                        if ($upd) {
                            if (count($sets) === 2 && $statusCol !== 'status') {
                                $upd->bind_param("ssi", $nextStatus, $nextStatus, $orderId);
                            } else {
                                $upd->bind_param("si", $nextStatus, $orderId);
                            }
                            $upd->execute();
                            $_SESSION['flash_msg'] = "Đã cập nhật đơn #{$orderId} sang trạng thái {$nextStatus}.";
                        }
                    }
                }
            }
        }
        header("Location: /cafe_quan_ly/admin/index.php");
        exit;
    }

    if ($act === 'mark_paid') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        if ($orderId > 0) {
            $sets = [];
            if ($hasPayStatus) {
                $sets[] = "`payment_status` = 'PAID'";
            }
            if ($statusCol !== '') {
                $sets[] = "`{$statusCol}` = CASE WHEN UPPER(COALESCE(`{$statusCol}`, 'PENDING')) = 'PENDING' THEN 'CONFIRMED' ELSE `{$statusCol}` END";
            }
            if (!empty($sets)) {
                $upd = $conn->prepare("UPDATE `orders` SET " . implode(', ', $sets) . " WHERE `id` = ?");
                if ($upd) {
                    $upd->bind_param("i", $orderId);
                    $upd->execute();
                    $_SESSION['flash_msg'] = "Đã xác nhận thanh toán thành công cho đơn #{$orderId}.";
                }
            }
        }
        header("Location: /cafe_quan_ly/admin/index.php");
        exit;
    }
}

$totalOrders = safeCount($conn, "SELECT COUNT(*) AS c FROM orders");
$pendingOrders = $statusCol !== ''
    ? safeCount($conn, "SELECT COUNT(*) AS c FROM orders WHERE UPPER(COALESCE(`{$statusCol}`, 'PENDING')) = 'PENDING'")
    : 0;
$totalProducts = safeCount($conn, "SELECT COUNT(*) AS c FROM products");
$totalCustomers = safeCount($conn, "SELECT COUNT(*) AS c FROM users WHERE UPPER(COALESCE(role, 'USER')) = 'USER'");
if ($totalCustomers === 0) {
    $totalCustomers = safeCount($conn, "SELECT COUNT(*) AS c FROM users");
}

$revenue = 0.0;
if ($moneyCol !== '0') {
    $notCancelled = $statusCol !== '' ? "UPPER(COALESCE(`{$statusCol}`, '')) != 'CANCELLED'" : "1=1";
    if ($hasPayStatus) {
        $revenue = safeSum($conn, "SELECT COALESCE(SUM(`{$moneyCol}`), 0) AS s FROM orders WHERE {$notCancelled} AND UPPER(COALESCE(`payment_status`, 'UNPAID')) IN ('PAID', 'COMPLETED')");
    }
    if ($revenue == 0.0) {
        $revenue = safeSum($conn, "SELECT COALESCE(SUM(`{$moneyCol}`), 0) AS s FROM orders WHERE {$notCancelled}");
    }
}

$joinUser = $hasUserId ? "LEFT JOIN users u ON o.user_id = u.id" : "";
$joinTable = $hasTableId ? "LEFT JOIN tables t ON o.table_id = t.id" : "";
$selUser = $hasUserId ? ", u.full_name AS customer_name" : "";
$selTable = $hasTableId ? ", t.table_code" : "";

$recentOrders = [];
$resOrders = $conn->query("SELECT o.* {$selUser} {$selTable} FROM orders o {$joinUser} {$joinTable} ORDER BY o.id DESC LIMIT 25");
if ($resOrders) {
    $recentOrders = $resOrders->fetch_all(MYSQLI_ASSOC);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-0">Dashboard &amp; Quản Lý Đơn Hàng</h4>
    <small class="text-muted">Theo dõi doanh thu, đối soát thanh toán và luồng trạng thái đơn hàng</small>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="/cafe_quan_ly/admin/pos.php" class="btn btn-sm btn-cafe">Bán hàng POS</a>
    <a href="/cafe_quan_ly/admin/reports.php" class="btn btn-sm btn-coffee-outline">Báo cáo doanh thu</a>
    <a href="/cafe_quan_ly/admin/products.php" class="btn btn-sm btn-coffee-outline">Sản phẩm</a>
    <a href="/cafe_quan_ly/admin/tables.php" class="btn btn-sm btn-coffee-outline">Bàn</a>
    <a href="/cafe_quan_ly/admin/categories.php" class="btn btn-sm btn-coffee-outline">Danh mục</a>
    <a href="/cafe_quan_ly/admin/inventory.php" class="btn btn-sm btn-coffee-outline">Kho</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl">
    <div class="card card-cafe p-3 h-100">
      <div class="text-muted small">Tổng doanh thu</div>
      <div class="fs-4 fw-bold price-text"><?= number_format($revenue, 0, ',', '.') ?>đ</div>
    </div>
  </div>
  <div class="col-sm-6 col-xl">
    <div class="card card-cafe p-3 h-100">
      <div class="text-muted small">Tổng số đơn hàng</div>
      <div class="fs-4 fw-bold"><?= $totalOrders ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl">
    <div class="card card-cafe p-3 h-100">
      <div class="text-muted small">Đơn đang chờ (PENDING)</div>
      <div class="fs-4 fw-bold price-text"><?= $pendingOrders ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl">
    <div class="card card-cafe p-3 h-100">
      <div class="text-muted small">Tổng sản phẩm</div>
      <div class="fs-4 fw-bold"><?= $totalProducts ?></div>
    </div>
  </div>
  <div class="col-sm-6 col-xl">
    <div class="card card-cafe p-3 h-100">
      <div class="text-muted small">Tổng khách hàng</div>
      <div class="fs-4 fw-bold"><?= $totalCustomers ?></div>
    </div>
  </div>
</div>

<div class="card card-cafe p-3">
  <h5 class="fw-bold mb-3">Danh sách đơn hàng gần đây</h5>
  <div class="table-responsive">
    <table class="table table-bordered align-middle mb-0">
      <thead>
        <tr>
          <th>Mã đơn</th>
          <th>Khách đặt</th>
          <th>Hình thức / Bàn</th>
          <th>Tổng tiền</th>
          <th>Thanh toán</th>
          <th>Trạng thái</th>
          <th>Bill &amp; QR</th>
          <th>Cập nhật</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentOrders)): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">Chưa có đơn hàng nào.</td></tr>
        <?php endif; ?>
        <?php foreach ($recentOrders as $ro): ?>
          <?php
            $oid = (int)($ro['id'] ?? 0);
            $onote = (string)($ro['note'] ?? '');
            $foundC = '';
            if (preg_match('/\b(ORD[A-Za-z0-9]+|POS[A-Za-z0-9]+)\b/', $onote, $mc)) {
                $foundC = $mc[1];
            }
            $code = (string)($ro['order_code'] ?? ($foundC !== '' ? $foundC : ('#' . $oid)));
            $type = strtoupper((string)($ro['order_type'] ?? 'DINE_IN'));
            $money = (float)($ro['total_amount'] ?? ($ro['final_total'] ?? ($ro['total_price'] ?? 0)));
            $curStatus = strtoupper((string)($ro['prep_status'] ?? ($ro['status'] ?? 'PENDING')));
            $paySt = strtoupper((string)($ro['payment_status'] ?? 'UNPAID'));
            $isPaidRow = in_array($paySt, ['PAID', 'COMPLETED'], true);
          ?>
          <tr>
            <td class="fw-bold"><?= htmlspecialchars($code) ?> <span class="text-muted small">(#<?= $oid ?>)</span></td>
            <td><?= htmlspecialchars((string)($ro['customer_name'] ?? 'Khách')) ?></td>
            <td>
              <?= $type === 'TAKEAWAY' ? 'Mang đi' : 'Tại quán' . (!empty($ro['table_code']) ? ' (' . htmlspecialchars((string)$ro['table_code']) . ')' : '') ?>
            </td>
            <td class="price-text fw-bold"><?= number_format($money, 0, ',', '.') ?>đ</td>
            <td>
              <?php if ($isPaidRow): ?>
                <span class="badge text-bg-success">Đã thanh toán</span>
              <?php else: ?>
                <span class="badge text-bg-secondary mb-1 d-inline-block">Chờ thanh toán</span><br>
                <form method="POST" class="d-inline mt-1">
                  <?= csrfField() ?>
                  <input type="hidden" name="act" value="mark_paid">
                  <input type="hidden" name="order_id" value="<?= $oid ?>">
                  <button type="submit" class="btn btn-sm btn-success py-0 px-2">Thanh toán thành công</button>
                </form>
              <?php endif; ?>
            </td>
            <td><span class="badge badge-caramel"><?= htmlspecialchars($curStatus) ?></span></td>
            <td>
              <a href="/cafe_quan_ly/bill.php?id=<?= $oid ?>&code=<?= urlencode($code) ?>" class="btn btn-sm btn-coffee-outline">Bill</a>
            </td>
            <td>
              <form method="POST" class="d-flex gap-1">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="update_status">
                <input type="hidden" name="order_id" value="<?= $oid ?>">
                <select name="status" class="form-select form-select-sm" style="width:140px;">
                  <?php foreach ($allStatuses as $st): ?>
                    <?php $validOpt = canTransitionOrderStatus($curStatus, $st); ?>
                    <option value="<?= $st ?>" <?= $curStatus === $st ? 'selected' : '' ?> <?= !$validOpt ? 'disabled' : '' ?>>
                      <?= $st ?><?= !$validOpt ? ' (không hợp lệ)' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-cafe">Lưu</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>