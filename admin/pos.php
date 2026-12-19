<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

function posColumns(mysqli $conn, string $table): array {
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM `{$table}`");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            if (!empty($r['Field'])) {
                $cols[] = $r['Field'];
            }
        }
    }
    return $cols;
}

if (!isset($_SESSION['pos_cart']) || !is_array($_SESSION['pos_cart'])) {
    $_SESSION['pos_cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $_SESSION['flash_err'] = "Phiên gửi biểu mẫu không hợp lệ (CSRF).";
        header("Location: /cafe_quan_ly/admin/pos.php");
        exit;
    }

    $act = (string)($_POST['act'] ?? '');

    if ($act === 'pos_add') {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid > 0) {
            $_SESSION['pos_cart'][$pid] = min(99, (int)($_SESSION['pos_cart'][$pid] ?? 0) + 1);
        }
        header("Location: /cafe_quan_ly/admin/pos.php");
        exit;
    }

    if ($act === 'pos_set_qty') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $qty = (int)($_POST['qty'] ?? 0);
        if ($pid > 0) {
            if ($qty <= 0) {
                unset($_SESSION['pos_cart'][$pid]);
            } else {
                $_SESSION['pos_cart'][$pid] = min(99, $qty);
            }
        }
        header("Location: /cafe_quan_ly/admin/pos.php");
        exit;
    }

    if ($act === 'pos_clear') {
        $_SESSION['pos_cart'] = [];
        $_SESSION['flash_msg'] = "Đã xóa giỏ POS.";
        header("Location: /cafe_quan_ly/admin/pos.php");
        exit;
    }

    if ($act === 'pos_checkout') {
        if (empty($_SESSION['pos_cart'])) {
            $_SESSION['flash_err'] = "Giỏ POS đang trống.";
            header("Location: /cafe_quan_ly/admin/pos.php");
            exit;
        }

        $u = currentUser();
        $uid = (int)($u['id'] ?? 0);
        $orderType = strtoupper((string)($_POST['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY' ? 'TAKEAWAY' : 'DINE_IN';
        $payMethod = strtoupper((string)($_POST['payment_method'] ?? 'CASH')) === 'QR' ? 'QR' : 'CASH';
        $tableId = ($orderType === 'DINE_IN' && !empty($_POST['table_id'])) ? (int)$_POST['table_id'] : null;
        $noteRaw = trim((string)($_POST['note'] ?? ''));
        $payNote = "[POS - " . ($payMethod === 'QR' ? 'Chuyển khoản QR' : 'Tiền mặt') . "]";
        $note = $noteRaw !== '' ? ($payNote . " - " . $noteRaw) : $payNote;

        $ids = array_values(array_filter(array_map('intval', array_keys($_SESSION['pos_cart'])), fn($v) => $v > 0));
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $tp = str_repeat('i', count($ids));
        $stmt = $conn->prepare("SELECT id, name, price FROM products WHERE id IN ($ph)");
        $items = [];
        $subtotal = 0.0;
        if ($stmt) {
            $stmt->bind_param($tp, ...$ids);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $pid = (int)$r['id'];
                $q = (int)($_SESSION['pos_cart'][$pid] ?? 0);
                if ($q > 0) {
                    $price = (float)$r['price'];
                    $lt = $price * $q;
                    $items[] = ['id' => $pid, 'name' => (string)$r['name'], 'price' => $price, 'qty' => $q, 'line_total' => $lt];
                    $subtotal += $lt;
                }
            }
        }

        if (empty($items)) {
            $_SESSION['flash_err'] = "Không có món hợp lệ trong giỏ POS.";
            header("Location: /cafe_quan_ly/admin/pos.php");
            exit;
        }

        $orderCode = "POS" . date("ymdHis") . rand(10, 99);
        $orderCols = posColumns($conn, 'orders');
        $detailCols = posColumns($conn, 'order_details');

        $conn->begin_transaction();
        try {
            $map = [
                'order_code' => ['s', $orderCode],
                'user_id' => ['i', $uid],
                'table_id' => ['i', $tableId],
                'order_type' => ['s', $orderType],
                'payment_method' => ['s', $payMethod],
                'status' => ['s', 'CONFIRMED'],
                'subtotal' => ['d', $subtotal],
                'discount' => ['d', 0.0],
                'final_total' => ['d', $subtotal],
                'total_price' => ['d', $subtotal],
                'total_amount' => ['d', $subtotal],
                'note' => ['s', $note],
            ];
            $cols = [];
            $types = '';
            $vals = [];
            foreach ($map as $c => $m) {
                if (in_array($c, $orderCols, true)) {
                    $cols[] = "`{$c}`";
                    $types .= $m[0];
                    $vals[] = $m[1];
                }
            }
            $marks = implode(',', array_fill(0, count($cols), '?'));
            $ins = $conn->prepare("INSERT INTO `orders` (" . implode(',', $cols) . ") VALUES ({$marks})");
            if (!$ins) {
                throw new Exception("Lỗi tạo đơn POS.");
            }
            $ins->bind_param($types, ...$vals);
            $ins->execute();
            $orderId = (int)$conn->insert_id;

            if (!empty($detailCols) && $orderId > 0) {
                foreach ($items as $it) {
                    $dMap = [
                        'order_id' => ['i', $orderId],
                        'product_id' => ['i', $it['id']],
                        'quantity' => ['i', $it['qty']],
                        'unit_price' => ['d', $it['price']],
                        'price' => ['d', $it['price']],
                        'line_total' => ['d', $it['line_total']],
                    ];
                    $dCols = [];
                    $dTypes = '';
                    $dVals = [];
                    foreach ($dMap as $c => $m) {
                        if (in_array($c, $detailCols, true)) {
                            $dCols[] = "`{$c}`";
                            $dTypes .= $m[0];
                            $dVals[] = $m[1];
                        }
                    }
                    if (!empty($dCols)) {
                        $dMarks = implode(',', array_fill(0, count($dCols), '?'));
                        $insD = $conn->prepare("INSERT INTO `order_details` (" . implode(',', $dCols) . ") VALUES ({$dMarks})");
                        if ($insD) {
                            $insD->bind_param($dTypes, ...$dVals);
                            $insD->execute();
                        }
                    }
                }
            }

            if ($orderType === 'DINE_IN' && $tableId) {
                $tCols = posColumns($conn, 'tables');
                if (in_array('status', $tCols, true)) {
                    $updT = $conn->prepare("UPDATE `tables` SET `status` = 'OCCUPIED' WHERE `id` = ?");
                    if ($updT) {
                        $updT->bind_param("i", $tableId);
                        $updT->execute();
                    }
                }
            }

            $conn->commit();
            $_SESSION['pos_cart'] = [];
            $_SESSION['flash_msg'] = "Lên đơn POS thành công: {$orderCode}.";
            header("Location: /cafe_quan_ly/bill.php?code=" . urlencode($orderCode));
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            $_SESSION['flash_err'] = "Lỗi POS: " . $e->getMessage();
            header("Location: /cafe_quan_ly/admin/pos.php");
            exit;
        }
    }
}

$products = [];
$resP = $conn->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE COALESCE(p.is_available, 1) = 1 ORDER BY p.name ASC");
if ($resP) {
    $products = $resP->fetch_all(MYSQLI_ASSOC);
}

$tables = [];
$resT = $conn->query("SELECT * FROM tables ORDER BY id ASC");
if ($resT) {
    $tables = $resT->fetch_all(MYSQLI_ASSOC);
}

$posRows = [];
$posTotal = 0.0;
if (!empty($_SESSION['pos_cart'])) {
    $cIds = array_values(array_filter(array_map('intval', array_keys($_SESSION['pos_cart'])), fn($v) => $v > 0));
    if (!empty($cIds)) {
        $ph = implode(',', array_fill(0, count($cIds), '?'));
        $tp = str_repeat('i', count($cIds));
        $stC = $conn->prepare("SELECT id, name, price FROM products WHERE id IN ($ph)");
        if ($stC) {
            $stC->bind_param($tp, ...$cIds);
            $stC->execute();
            $rC = $stC->get_result();
            while ($r = $rC->fetch_assoc()) {
                $pid = (int)$r['id'];
                $q = (int)($_SESSION['pos_cart'][$pid] ?? 0);
                if ($q > 0) {
                    $lt = (float)$r['price'] * $q;
                    $posRows[] = ['id' => $pid, 'name' => (string)$r['name'], 'price' => (float)$r['price'], 'qty' => $q, 'line_total' => $lt];
                    $posTotal += $lt;
                }
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-0">Bán Hàng Tại Quầy (POS)</h4>
    <small class="text-muted">Chọn nhanh món, gán bàn/mang đi, thanh toán tiền mặt hoặc QR và xuất bill</small>
  </div>
  <div class="d-flex gap-2">
    <a href="/cafe_quan_ly/admin/index.php" class="btn btn-sm btn-coffee-outline">Dashboard &amp; Đơn</a>
    <a href="/cafe_quan_ly/admin/tables.php" class="btn btn-sm btn-coffee-outline">Quản lý Bàn</a>
    <a href="/cafe_quan_ly/admin/inventory.php" class="btn btn-sm btn-coffee-outline">Kho &amp; Nguyên liệu</a>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="row g-2">
      <?php foreach ($products as $p): ?>
        <div class="col-sm-6 col-md-4">
          <form method="POST" class="h-100">
            <?= csrfField() ?>
            <input type="hidden" name="act" value="pos_add">
            <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
            <button type="submit" class="card card-cafe w-100 h-100 p-3 text-start border-0">
              <div class="small text-muted mb-1"><?= htmlspecialchars((string)($p['category_name'] ?? 'Món')) ?></div>
              <div class="fw-bold mb-1"><?= htmlspecialchars((string)$p['name']) ?></div>
              <div class="price-text"><?= number_format((float)$p['price'], 0, ',', '.') ?>đ</div>
            </button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3 pb-2 border-bottom">Phiếu thanh toán POS</h5>
      <?php if (empty($posRows)): ?>
        <p class="text-muted small mb-0">Bấm vào món bên trái để thêm vào phiếu POS.</p>
      <?php else: ?>
        <table class="table table-sm align-middle">
          <thead><tr><th>Món</th><th>SL</th><th class="text-end">Tiền</th></tr></thead>
          <tbody>
            <?php foreach ($posRows as $pr): ?>
              <tr>
                <td class="small fw-semibold"><?= htmlspecialchars($pr['name']) ?></td>
                <td style="width:76px;">
                  <form method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="act" value="pos_set_qty">
                    <input type="hidden" name="product_id" value="<?= (int)$pr['id'] ?>">
                    <input type="number" name="qty" value="<?= (int)$pr['qty'] ?>" min="0" max="99" class="form-control form-control-sm" onchange="this.form.submit()">
                  </form>
                </td>
                <td class="small text-end fw-bold"><?= number_format($pr['line_total'], 0, ',', '.') ?>đ</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <div class="d-flex justify-content-between fw-bold fs-6 border-top pt-2 mb-3">
          <span>Tổng cộng:</span>
          <span class="price-text fs-5"><?= number_format($posTotal, 0, ',', '.') ?>đ</span>
        </div>

        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="act" value="pos_checkout">
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Hình thức</label>
              <select name="order_type" class="form-select form-select-sm">
                <option value="DINE_IN">Tại quán</option>
                <option value="TAKEAWAY">Mang đi</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Thanh toán</label>
              <select name="payment_method" class="form-select form-select-sm">
                <option value="CASH">Tiền mặt</option>
                <option value="QR">Chuyển khoản QR</option>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Chọn bàn</label>
            <select name="table_id" class="form-select form-select-sm">
              <option value="">-- Không chọn bàn --</option>
              <?php foreach ($tables as $t): ?>
                <?php $tLabel = $t['table_code'] ?? ($t['name'] ?? ('Bàn #' . $t['id'])); ?>
                <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars((string)$tLabel) ?> (<?= htmlspecialchars((string)($t['status'] ?? '')) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Ghi chú</label>
            <input type="text" name="note" class="form-control form-control-sm" placeholder="Ghi chú pha chế...">
          </div>
          <button type="submit" class="btn btn-cafe w-100 mb-2 py-2">Thanh toán &amp; In bill</button>
        </form>

        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="act" value="pos_clear">
          <button type="submit" class="btn btn-sm btn-coffee-outline w-100">Hủy phiếu POS</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>