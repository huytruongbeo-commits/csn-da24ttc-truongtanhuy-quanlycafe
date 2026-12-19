<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
if (file_exists(__DIR__ . '/includes/helpers.php')) {
    require_once __DIR__ . '/includes/helpers.php';
}

requireLogin();

$orderId = (int)($_GET['id'] ?? 0);
$orderCode = trim((string)($_GET['code'] ?? ''));

$snap = $_SESSION['pending_qr_order'] ?? null;
if (!is_array($snap) || empty($snap)) {
    if ($orderId > 0) {
        $st = $conn->prepare("SELECT * FROM `orders` WHERE `id` = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $orderId);
            $st->execute();
            $rs = $st->get_result();
            if ($rs && $row = $rs->fetch_assoc()) {
                $amt = 0.0;
                foreach (['final_total', 'total_amount', 'total_price', 'subtotal'] as $c) {
                    if (isset($row[$c]) && is_numeric($row[$c]) && (float)$row[$c] > 0) {
                        $amt = (float)$row[$c];
                        break;
                    }
                }
                $snap = [
                    'id'           => (int)$row['id'],
                    'order_code'   => (string)($row['order_code'] ?? ('ORD' . $row['id'])),
                    'order_type'   => (string)($row['order_type'] ?? 'DINE_IN'),
                    'total_amount' => $amt,
                ];
            }
        }
    }
}

if (!is_array($snap) || empty($snap)) {
    header("Location: ./index.php");
    exit;
}

$oid = (int)($snap['id'] ?? $orderId);
$ocode = (string)($snap['order_code'] ?? ($orderCode !== '' ? $orderCode : ('ORD' . $oid)));
$otypeLabel = strtoupper((string)($snap['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY' ? 'Mang đi' : 'Tại quán';
$amount = (float)($snap['total_amount'] ?? 0);

function getQrAssetSrc(): string {
    $dir = __DIR__ . '/assets';
    $names = [
        'qr-sacombank.jpg', 'qr-sacombank.jpeg', 'qr-sacombank.png', 'qr-sacombank.webp',
        'qr.jpg', 'qr.jpeg', 'qr.png', 'qr.webp',
        'vietqr.jpg', 'vietqr.png', 'sacombank.jpg', 'sacombank.png',
    ];
    foreach ($names as $n) {
        if (is_file($dir . '/' . $n)) {
            return './assets/' . rawurlencode($n);
        }
    }
    return './assets/qr-sacombank.jpg';
}

$qrImg = getQrAssetSrc();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $_SESSION['flash_err'] = "Phiên xác nhận không hợp lệ (CSRF).";
        header("Location: ./qr_pay.php?id={$oid}&code=" . urlencode($ocode));
        exit;
    }

    if (($_POST['act'] ?? '') === 'confirm_paid' && $oid > 0) {
        $oCols = [];
        if ($rCols = $conn->query("SHOW COLUMNS FROM `orders`")) {
            while ($c = $rCols->fetch_assoc()) {
                if (!empty($c['Field'])) $oCols[] = (string)$c['Field'];
            }
        }

        $sets = [];
        $types = '';
        $vals = [];
        foreach (['status', 'prep_status', 'order_status', 'state'] as $stCol) {
            if (in_array($stCol, $oCols, true)) {
                $sets[] = "`{$stCol}` = ?";
                $types .= 's';
                $vals[] = 'BREWING';
            }
        }
        if (in_array('payment_status', $oCols, true)) {
            $sets[] = "`payment_status` = ?";
            $types .= 's';
            $vals[] = 'PAID';
        }
        if (in_array('paid_at', $oCols, true)) {
            $sets[] = "`paid_at` = NOW()";
        }

        if (!empty($sets)) {
            $types .= 'i';
            $vals[] = $oid;
            $uSt = $conn->prepare("UPDATE `orders` SET " . implode(', ', $sets) . " WHERE `id` = ?");
            if ($uSt) {
                $uSt->bind_param($types, ...$vals);
                $uSt->execute();
            }
        }

        if (function_exists('deductInventoryForOrder')) {
            try {
                deductInventoryForOrder($conn, $oid, (int)(currentUser()['id'] ?? 0));
            } catch (Throwable $e) {
                // Bỏ qua nếu chưa cấu hình định mức kho
            }
        }

        if (isset($_SESSION['last_bill_snapshot'])) {
            $_SESSION['last_bill_snapshot']['payment_status'] = 'PAID';
            $_SESSION['last_bill_snapshot']['prep_status'] = 'BREWING';
        }
        unset($_SESSION['pending_qr_order']);

        $_SESSION['flash_msg'] = "Đã xác nhận thanh toán QR! Đơn #{$ocode} đang được pha chế.";
        header("Location: ./bill.php?id={$oid}&code=" . urlencode($ocode) . "&paid=1");
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-xl-9 col-lg-10">
    <div class="card card-cafe p-4 p-md-5">
      <div class="text-center mb-4">
        <span class="badge bg-warning text-dark mb-2">Thanh toán chuyển khoản QR</span>
        <h4 class="fw-bold mb-1">Thanh Toán Đơn Hàng <?= htmlspecialchars($ocode) ?></h4>
        <p class="text-muted small mb-0">
          Quét mã QR bên cạnh để chuyển khoản. Sau khi chuyển xong, bấm <strong>Thanh toán thành công</strong> để đơn chuyển sang <strong>Đang pha chế</strong> và báo <strong>Đã thanh toán</strong> bên quản trị.
        </p>
      </div>

      <div class="row g-4 align-items-center">
        <div class="col-md-5 text-center">
          <div class="p-2 bg-white border rounded-3 d-inline-block shadow-sm">
            <img src="<?= htmlspecialchars($qrImg, ENT_QUOTES, 'UTF-8') ?>"
                 alt="QR Sacombank Trương Tấn Huy"
                 style="width:220px;max-height:330px;object-fit:contain;border-radius:8px;">
          </div>
          <div class="small text-muted mt-2">
            Sacombank &bull; <strong>TRUONG TAN HUY</strong> &bull; <strong>070148451018</strong>
          </div>
        </div>

        <div class="col-md-7">
          <div class="bg-light rounded-3 p-3 mb-4 small">
            <div class="d-flex justify-content-between gap-3 py-1 border-bottom">
              <span class="text-muted text-nowrap">Ngân hàng / STK:</span>
              <strong class="text-dark text-end">SACOMBANK &mdash; 070148451018</strong>
            </div>
            <div class="d-flex justify-content-between gap-3 py-1 border-bottom">
              <span class="text-muted text-nowrap">Chủ tài khoản:</span>
              <strong class="text-dark text-end">TRUONG TAN HUY</strong>
            </div>
            <div class="d-flex justify-content-between gap-3 py-1 border-bottom">
              <span class="text-muted text-nowrap">Hình thức:</span>
              <strong class="text-dark text-end"><?= htmlspecialchars($otypeLabel) ?></strong>
            </div>
            <div class="d-flex justify-content-between gap-3 py-1 border-bottom">
              <span class="text-muted text-nowrap">Mã đơn / Nội dung CK:</span>
              <strong class="text-dark text-end text-break"><?= htmlspecialchars($ocode) ?></strong>
            </div>
            <div class="d-flex justify-content-between gap-3 pt-2 fs-6">
              <span class="fw-semibold text-nowrap">Số tiền thanh toán:</span>
              <strong class="price-text text-end"><?= number_format($amount, 0, ',', '.') ?>đ</strong>
            </div>
          </div>

          <form method="POST" class="d-flex flex-wrap gap-2">
            <?= csrfField() ?>
            <input type="hidden" name="act" value="confirm_paid">
            <button type="submit" class="btn btn-success px-4 py-2 fw-semibold">
              Thanh toán thành công &amp; Xem đơn đang pha chế
            </button>
            <a href="./bill.php?id=<?= $oid ?>&code=<?= urlencode($ocode) ?>" class="btn btn-coffee-outline px-3 py-2">
              Xem phiếu đơn
            </a>
            <a href="./index.php" class="btn btn-outline-secondary px-3 py-2">
              Về thực đơn
            </a>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>