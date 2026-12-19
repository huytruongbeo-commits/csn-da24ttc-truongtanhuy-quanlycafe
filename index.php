<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
if (file_exists(__DIR__ . '/includes/helpers.php')) {
    require_once __DIR__ . '/includes/helpers.php';
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if (!isset($_SESSION['pos_cart']) || !is_array($_SESSION['pos_cart'])) {
    $_SESSION['pos_cart'] = [];
}

function redirectToUrl(string $url): never {
    if (!headers_sent()) {
        header("Location: {$url}");
    }
    $safeJs = json_encode($url, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $safeHtml = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    echo "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><meta http-equiv=\"refresh\" content=\"0;url={$safeHtml}\"></head><body><script>window.location.replace({$safeJs});</script><a href=\"{$safeHtml}\">Tiếp tục</a></body></html>";
    exit;
}

function getTableColumns(mysqli $conn, string $table): array {
    $cols = [];
    $res = $conn->query("SHOW COLUMNS FROM `{$table}`");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            if (!empty($r['Field'])) {
                $cols[] = (string)$r['Field'];
            }
        }
    }
    return $cols;
}

function getTableColumnDetails(mysqli $conn, string $table): array {
    $info = [];
    $res = $conn->query("SHOW COLUMNS FROM `{$table}`");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            if (!empty($r['Field'])) {
                $info[(string)$r['Field']] = $r;
            }
        }
    }
    return $info;
}

function getDefaultAreaId(mysqli $conn): ?int {
    if ($conn->query("SHOW TABLES LIKE 'areas'")->num_rows === 0) {
        return null;
    }
    $res = $conn->query("SELECT `id` FROM `areas` ORDER BY `id` ASC LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        return (int)$row['id'];
    }

    $aInfo = getTableColumnDetails($conn, 'areas');
    $cols = [];
    $types = '';
    $vals = [];
    if (isset($aInfo['name'])) {
        $cols[] = '`name`';
        $types .= 's';
        $vals[] = 'Khu vực chính';
    }
    if (isset($aInfo['status'])) {
        $cols[] = '`status`';
        $types .= 's';
        $vals[] = 'ACTIVE';
    }
    if (!empty($cols)) {
        $marks = implode(',', array_fill(0, count($cols), '?'));
        $st = $conn->prepare("INSERT INTO `areas` (" . implode(',', $cols) . ") VALUES ({$marks})");
        if ($st && $st->bind_param($types, ...$vals) && $st->execute()) {
            return (int)$conn->insert_id;
        }
    }
    return null;
}

function extractTableNumber(array $t): int {
    $candidates = [
        (string)($t['name'] ?? ''),
        (string)($t['table_code'] ?? ''),
        (string)($t['id'] ?? ''),
    ];
    foreach ($candidates as $raw) {
        $trim = trim($raw);
        if ($trim !== '' && preg_match('/(\d+)/', $trim, $m)) {
            $num = (int)$m[1];
            if ($num > 0) {
                return $num;
            }
        }
    }
    return max(1, (int)($t['id'] ?? 1));
}

function formatTableDisplayName(array $t): string {
    return 'Bàn ' . extractTableNumber($t);
}

if (!function_exists('orderStatusMeta')) {
    function orderStatusMeta(string $status): array {
        return match (strtoupper(trim($status))) {
            'PENDING'                   => ['Chờ xác nhận', 'bg-secondary text-white'],
            'CONFIRMED'                 => ['Đã xác nhận', 'bg-info text-dark'],
            'BREWING', 'PROCESSING'     => ['Đang pha chế', 'bg-warning text-dark'],
            'READY'                     => ['Sẵn sàng phục vụ', 'bg-primary text-white'],
            'COMPLETED', 'DONE', 'PAID' => ['Hoàn thành', 'bg-success text-white'],
            'CANCELLED', 'CANCELED'     => ['Đã hủy', 'bg-danger text-white'],
            default                     => ['Đang pha chế', 'bg-warning text-dark'],
        };
    }
}

if (!function_exists('paymentStatusMeta')) {
    function paymentStatusMeta(string $status): array {
        return match (strtoupper(trim($status))) {
            'PAID'     => ['Đã thanh toán', 'bg-success text-white'],
            'REFUNDED' => ['Đã hoàn tiền', 'bg-info text-dark'],
            default    => ['Chưa thanh toán', 'bg-secondary text-white'],
        };
    }
}

if (!function_exists('tableStatusMeta')) {
    function tableStatusMeta(string $status): array {
        return match (strtoupper(trim($status))) {
            'OCCUPIED', 'IN_USE' => ['Đang sử dụng', 'bg-danger text-white'],
            'RESERVED'           => ['Đã đặt trước', 'bg-warning text-dark'],
            'CLEANING'           => ['Đang dọn dẹp', 'bg-info text-dark'],
            default              => ['Trống', 'bg-success text-white'],
        };
    }
}

if (!function_exists('convertUnitQty')) {
    function convertUnitQty(float $qty, string $fromUnit, string $toUnit): float {
        $f = mb_strtolower(trim($fromUnit), 'UTF-8');
        $t = mb_strtolower(trim($toUnit), 'UTF-8');
        if ($f === $t || $f === '' || $t === '') {
            return $qty;
        }
        $massToGram = ['kg' => 1000.0, 'g' => 1.0, 'gram' => 1.0];
        $volToMl    = ['l' => 1000.0, 'lit' => 1000.0, 'lít' => 1000.0, 'ml' => 1.0];
        if (isset($massToGram[$f], $massToGram[$t])) {
            return ($qty * $massToGram[$f]) / $massToGram[$t];
        }
        if (isset($volToMl[$f], $volToMl[$t])) {
            return ($qty * $volToMl[$f]) / $volToMl[$t];
        }
        return $qty;
    }
}

function getOrderRowAmount(array $o): float {
    foreach (['final_total', 'total_amount', 'total_price', 'subtotal'] as $col) {
        if (isset($o[$col]) && is_numeric($o[$col]) && (float)$o[$col] > 0) {
            return (float)$o[$col];
        }
    }
    foreach (['final_total', 'total_amount', 'total_price', 'subtotal'] as $col) {
        if (isset($o[$col]) && is_numeric($o[$col])) {
            return (float)$o[$col];
        }
    }
    return 0.0;
}

function releaseTableIfNoActiveOrder(mysqli $conn, ?int $tableId): void {
    if (!$tableId || $tableId <= 0) return;
    $tCols = getTableColumns($conn, 'tables');
    if (!in_array('status', $tCols, true)) return;

    $oCols = getTableColumns($conn, 'orders');
    if (!in_array('table_id', $oCols, true)) return;

    $stCol = in_array('status', $oCols, true)
        ? 'status'
        : (in_array('prep_status', $oCols, true) ? 'prep_status' : (in_array('order_status', $oCols, true) ? 'order_status' : ''));

    if ($stCol !== '') {
        $sql = "SELECT COUNT(*) AS cnt FROM `orders` WHERE `table_id` = ? AND UPPER(COALESCE(`{$stCol}`, '')) IN ('PENDING','CONFIRMED','BREWING','PROCESSING','READY')";
        $chk = $conn->prepare($sql);
        if ($chk) {
            $chk->bind_param("i", $tableId);
            $chk->execute();
            $cnt = (int)($chk->get_result()->fetch_assoc()['cnt'] ?? 0);
            if ($cnt > 0) return;
        }
    }

    $upd = $conn->prepare("UPDATE `tables` SET `status` = 'AVAILABLE' WHERE `id` = ?");
    if ($upd) {
        $upd->bind_param("i", $tableId);
        $upd->execute();
    }
}

function updateOrderStatusAndPayment(mysqli $conn, int $oid, ?string $newOrderStatus, ?string $newPayStatus): void {
    if ($oid <= 0) return;
    $oCols = getTableColumns($conn, 'orders');
    $sets = [];
    $types = '';
    $vals = [];

    if ($newOrderStatus !== null && $newOrderStatus !== '') {
        foreach (['status', 'prep_status', 'order_status', 'state'] as $stCol) {
            if (in_array($stCol, $oCols, true)) {
                $sets[] = "`{$stCol}` = ?";
                $types .= 's';
                $vals[] = $newOrderStatus;
            }
        }
    }

    if ($newPayStatus !== null && $newPayStatus !== '') {
        if (in_array('payment_status', $oCols, true)) {
            $sets[] = "`payment_status` = ?";
            $types .= 's';
            $vals[] = $newPayStatus;
        }
        if ($newPayStatus === 'PAID' && in_array('paid_at', $oCols, true)) {
            $sets[] = "`paid_at` = NOW()";
        }
    }

    if (!empty($sets)) {
        $types .= 'i';
        $vals[] = $oid;
        $st = $conn->prepare("UPDATE `orders` SET " . implode(', ', $sets) . " WHERE `id` = ?");
        if ($st) {
            $st->bind_param($types, ...$vals);
            $st->execute();
        }
    }
}

function createOrderRecord(mysqli $conn, int $uid, string $orderType, string $payMethod, ?int $tableId, string $note, array $items, string $payStatus = 'UNPAID', string $prepStatus = 'BREWING'): array {
    $subtotal = 0.0;
    foreach ($items as $it) {
        $subtotal += (float)$it['line_total'];
    }
    $finalTotal = max(0.0, $subtotal);
    $orderCode = "ORD" . date("ymdHis") . rand(10, 99);
    $payLabel = $payMethod === 'QR' ? 'Chuyển khoản QR' : 'Tiền mặt';
    $metaNote = "[{$orderCode} | TT: {$payLabel}]";
    $fullNote = $note !== '' ? ($metaNote . " - " . $note) : $metaNote;

    $orderCols = getTableColumns($conn, 'orders');
    $detailCols = getTableColumns($conn, 'order_details');
    $orderId = 0;

    $conn->begin_transaction();
    try {
        $dataMap = [
            'order_code'     => ['s', $orderCode],
            'user_id'        => ['i', $uid],
            'table_id'       => ['i', $tableId],
            'order_type'     => ['s', $orderType],
            'payment_method' => ['s', $payMethod],
            'payment_status' => ['s', $payStatus],
            'prep_status'    => ['s', $prepStatus],
            'order_status'   => ['s', $prepStatus],
            'status'         => ['s', $prepStatus],
            'subtotal'       => ['d', $subtotal],
            'discount'       => ['d', 0.0],
            'final_total'    => ['d', $finalTotal],
            'total_price'    => ['d', $finalTotal],
            'total_amount'   => ['d', $finalTotal],
            'note'           => ['s', $fullNote],
        ];

        $insertCols = [];
        $insertTypes = '';
        $insertVals = [];
        foreach ($dataMap as $col => $meta) {
            if (in_array($col, $orderCols, true)) {
                $insertCols[] = "`{$col}`";
                $insertTypes .= $meta[0];
                $insertVals[] = $meta[1];
            }
        }

        if (!empty($insertCols)) {
            $qMarks = implode(',', array_fill(0, count($insertCols), '?'));
            $insOrder = $conn->prepare("INSERT INTO `orders` (" . implode(',', $insertCols) . ") VALUES ({$qMarks})");
            if ($insOrder) {
                $insOrder->bind_param($insertTypes, ...$insertVals);
                if ($insOrder->execute()) {
                    $orderId = (int)$conn->insert_id;
                }
            }
        }

        if (!empty($detailCols) && $orderId > 0) {
            foreach ($items as $it) {
                $dMap = [
                    'order_id'   => ['i', $orderId],
                    'product_id' => ['i', (int)$it['id']],
                    'quantity'   => ['i', (int)$it['qty']],
                    'unit_price' => ['d', (float)$it['price']],
                    'price'      => ['d', (float)$it['price']],
                    'line_total' => ['d', (float)$it['line_total']],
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
                    $insDetail = $conn->prepare("INSERT INTO `order_details` (" . implode(',', $dCols) . ") VALUES ({$dMarks})");
                    if ($insDetail) {
                        $insDetail->bind_param($dTypes, ...$dVals);
                        $insDetail->execute();
                    }
                }
            }
        }

        if ($orderType === 'DINE_IN' && $tableId) {
            $tCols = getTableColumns($conn, 'tables');
            if (in_array('status', $tCols, true)) {
                $updTable = $conn->prepare("UPDATE `tables` SET `status` = 'OCCUPIED' WHERE `id` = ?");
                if ($updTable) {
                    $updTable->bind_param("i", $tableId);
                    $updTable->execute();
                }
            }
        }

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
    }

    return [
        'order_id'       => $orderId,
        'order_code'     => $orderCode,
        'total_amount'   => $finalTotal,
        'note'           => $fullNote,
        'payment_status' => $payStatus,
        'payment_method' => $payMethod,
        'prep_status'    => $prepStatus,
    ];
}

// Xuất báo cáo CSV nếu yêu cầu
if (($_GET['page'] ?? '') === 'reports' && ($_GET['export'] ?? '') === 'csv' && isAdmin()) {
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-01');
    $to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : date('Y-m-d');
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=bao_cao_doanh_thu_{$from}_{$to}.csv");
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
    fputcsv($out, ['Ma don', 'Hinh thuc', 'Thanh toan', 'Trang thai don', 'Tong tien']);
    $st = $conn->prepare("SELECT * FROM `orders` WHERE DATE(`created_at`) BETWEEN ? AND ? ORDER BY `id` DESC");
    if ($st) {
        $st->bind_param("ss", $from, $to);
        $st->execute();
        $rs = $st->get_result();
        while ($r = $rs->fetch_assoc()) {
            $stVal = $r['status'] ?? ($r['prep_status'] ?? ($r['order_status'] ?? 'BREWING'));
            fputcsv($out, [
                $r['order_code'] ?? ('ORD' . $r['id']),
                $r['order_type'] ?? 'DINE_IN',
                $r['payment_status'] ?? 'UNPAID',
                $stVal,
                getOrderRowAmount($r),
            ]);
        }
    }
    fclose($out);
    exit;
}

$prodCols = getTableColumns($conn, 'products');
$availSql = "1=1";
if (in_array('is_available', $prodCols, true)) {
    $availSql = "COALESCE(p.is_available, 1) = 1";
} elseif (in_array('available', $prodCols, true)) {
    $availSql = "COALESCE(p.available, 1) = 1";
} elseif (in_array('status', $prodCols, true)) {
    $availSql = "UPPER(COALESCE(p.status, 'AVAILABLE')) NOT IN ('HIDDEN', 'UNAVAILABLE', 'OUT_OF_STOCK', 'STOPPED', 'INACTIVE', '0')";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $_SESSION['flash_err'] = "Phiên gửi biểu mẫu không hợp lệ (CSRF). Vui lòng tải lại trang.";
        redirectToUrl("./index.php#cart-box");
    }

    $act = (string)($_POST['act'] ?? '');

    if ($act === 'add') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $qty = max(1, min(50, (int)($_POST['qty'] ?? 1)));
        if ($pid > 0) {
            $stmt = $conn->prepare("SELECT id FROM products p WHERE p.id = ? AND ({$availSql}) LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $pid);
                $stmt->execute();
                if ($stmt->get_result()->num_rows > 0) {
                    $_SESSION['cart'][$pid] = min(99, (int)($_SESSION['cart'][$pid] ?? 0) + $qty);
                    $_SESSION['flash_msg'] = "Đã thêm món vào giỏ hàng.";
                } else {
                    $_SESSION['flash_err'] = "Món này hiện không khả dụng.";
                }
            }
        }
        redirectToUrl("./index.php");
    }

    if ($act === 'update_qty') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $qty = (int)($_POST['qty'] ?? 0);
        if ($pid > 0) {
            if ($qty <= 0) {
                unset($_SESSION['cart'][$pid]);
                $_SESSION['flash_msg'] = "Đã xóa món khỏi giỏ hàng.";
            } else {
                $_SESSION['cart'][$pid] = min(99, $qty);
                $_SESSION['flash_msg'] = "Đã cập nhật số lượng.";
            }
        }
        redirectToUrl("./index.php#cart-box");
    }

    if ($act === 'clear_cart') {
        $_SESSION['cart'] = [];
        $_SESSION['flash_msg'] = "Đã xóa toàn bộ giỏ hàng.";
        redirectToUrl("./index.php#cart-box");
    }

    if ($act === 'checkout') {
        requireLogin();
        if (empty($_SESSION['cart'])) {
            $_SESSION['flash_err'] = "Giỏ hàng đang trống, vui lòng chọn món trước.";
            redirectToUrl("./index.php");
        }

        $u = currentUser();
        $uid = (int)($u['id'] ?? 0);
        $orderType = strtoupper((string)($_POST['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY' ? 'TAKEAWAY' : 'DINE_IN';
        $payMethod = strtoupper((string)($_POST['payment_method'] ?? 'QR')) === 'CASH' ? 'CASH' : 'QR';
        $tableId = ($orderType === 'DINE_IN' && !empty($_POST['table_id'])) ? (int)$_POST['table_id'] : null;
        $noteRaw = trim((string)($_POST['note'] ?? ''));

        $ids = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), fn($v) => $v > 0));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $stmt = $conn->prepare("SELECT id, name, price FROM products WHERE id IN ($placeholders)");
        $items = [];
        if ($stmt) {
            $stmt->bind_param($types, ...$ids);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $pid = (int)$row['id'];
                $q = (int)($_SESSION['cart'][$pid] ?? 0);
                if ($q > 0) {
                    $price = (float)$row['price'];
                    $items[] = [
                        'id'         => $pid,
                        'name'       => (string)$row['name'],
                        'price'      => $price,
                        'qty'        => $q,
                        'line_total' => $price * $q,
                    ];
                }
            }
        }

        if (empty($items)) {
            $_SESSION['flash_err'] = "Không có món hợp lệ để đặt.";
            redirectToUrl("./index.php");
        }

        $initPayStatus = 'UNPAID';
        $initPrepStatus = ($payMethod === 'QR') ? 'PENDING' : 'BREWING';
        $created = createOrderRecord($conn, $uid, $orderType, $payMethod, $tableId, $noteRaw, $items, $initPayStatus, $initPrepStatus);

        $_SESSION['last_bill_snapshot'] = [
            'id'             => $created['order_id'],
            'order_code'     => $created['order_code'],
            'customer_name'  => (string)($u['full_name'] ?? 'Khách hàng'),
            'order_type'     => $orderType,
            'payment_method' => $payMethod,
            'total_amount'   => $created['total_amount'],
            'prep_status'    => $initPrepStatus,
            'payment_status' => $initPayStatus,
            'note'           => $created['note'],
            'items'          => $items,
        ];

        $_SESSION['cart'] = [];

        if ($payMethod === 'QR') {
            $_SESSION['pending_qr_order'] = $_SESSION['last_bill_snapshot'];
            redirectToUrl("./qr_pay.php?id=" . $created['order_id'] . "&code=" . urlencode($created['order_code']));
        } else {
            $_SESSION['flash_msg'] = "Đặt hàng thành công (Tiền mặt)! Đơn hàng đang được pha chế và chờ quầy hoàn tất.";
            redirectToUrl("./bill.php?id=" . $created['order_id'] . "&code=" . urlencode($created['order_code']));
        }
    }

    if ($act === 'pos_add_item' && isAdmin()) {
        $pid = (int)($_POST['product_id'] ?? 0);
        $qty = max(1, min(50, (int)($_POST['qty'] ?? 1)));
        if ($pid > 0) {
            $stmt = $conn->prepare("SELECT id FROM products WHERE id = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param("i", $pid);
                $stmt->execute();
                if ($stmt->get_result()->num_rows > 0) {
                    $_SESSION['pos_cart'][$pid] = min(99, (int)($_SESSION['pos_cart'][$pid] ?? 0) + $qty);
                    $_SESSION['flash_msg'] = "Đã thêm món vào phiếu bán tại quầy.";
                }
            }
        }
        redirectToUrl("./index.php?page=pos");
    }

    if ($act === 'pos_remove_item' && isAdmin()) {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid > 0 && isset($_SESSION['pos_cart'][$pid])) {
            unset($_SESSION['pos_cart'][$pid]);
            $_SESSION['flash_msg'] = "Đã xóa món khỏi phiếu bán tại quầy.";
        }
        redirectToUrl("./index.php?page=pos");
    }

    if ($act === 'pos_clear_items' && isAdmin()) {
        $_SESSION['pos_cart'] = [];
        $_SESSION['flash_msg'] = "Đã làm mới phiếu bán tại quầy.";
        redirectToUrl("./index.php?page=pos");
    }

    if ($act === 'pos_checkout' && isAdmin()) {
        $u = currentUser();
        $uid = (int)($u['id'] ?? 0);
        $orderType = strtoupper((string)($_POST['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY' ? 'TAKEAWAY' : 'DINE_IN';
        $payMethod = strtoupper((string)($_POST['payment_method'] ?? 'CASH')) === 'QR' ? 'QR' : 'CASH';
        $tableId = ($orderType === 'DINE_IN' && !empty($_POST['table_id'])) ? (int)$_POST['table_id'] : null;

        $pids = array_values(array_filter(array_map('intval', array_keys($_SESSION['pos_cart'])), fn($v) => $v > 0));
        $items = [];
        if (!empty($pids)) {
            $ph = implode(',', array_fill(0, count($pids), '?'));
            $tp = str_repeat('i', count($pids));
            $st = $conn->prepare("SELECT id, name, price FROM products WHERE id IN ($ph)");
            if ($st) {
                $st->bind_param($tp, ...$pids);
                $st->execute();
                $rs = $st->get_result();
                while ($row = $rs->fetch_assoc()) {
                    $id = (int)$row['id'];
                    $q = (int)($_SESSION['pos_cart'][$id] ?? 0);
                    if ($q > 0) {
                        $pr = (float)$row['price'];
                        $items[] = [
                            'id'         => $id,
                            'name'       => (string)$row['name'],
                            'price'      => $pr,
                            'qty'        => $q,
                            'line_total' => $pr * $q,
                        ];
                    }
                }
            }
        }

        if (empty($items)) {
            $_SESSION['flash_err'] = "Vui lòng thêm ít nhất 1 món vào phiếu trước khi lập đơn.";
            redirectToUrl("./index.php?page=pos");
        }

        $created = createOrderRecord($conn, $uid, $orderType, $payMethod, $tableId, 'Đơn bán tại quầy', $items, 'PAID', 'COMPLETED');
        $_SESSION['pos_cart'] = [];
        $_SESSION['last_bill_snapshot'] = [
            'id'             => $created['order_id'],
            'order_code'     => $created['order_code'],
            'customer_name'  => (string)($u['full_name'] ?? 'Thu ngân'),
            'order_type'     => $orderType,
            'payment_method' => $payMethod,
            'total_amount'   => $created['total_amount'],
            'prep_status'    => 'COMPLETED',
            'payment_status' => 'PAID',
            'note'           => $created['note'],
            'items'          => $items,
        ];
        redirectToUrl("./bill.php?id=" . $created['order_id'] . "&code=" . urlencode($created['order_code']));
    }

    if ($act === 'admin_update_order' && isAdmin()) {
        $oid = (int)($_POST['order_id'] ?? 0);
        $newSt = strtoupper(trim((string)($_POST['status'] ?? 'BREWING')));
        $newPy = strtoupper(trim((string)($_POST['payment_status'] ?? '')));
        $validSt = ['PENDING', 'CONFIRMED', 'BREWING', 'READY', 'COMPLETED', 'CANCELLED'];
        $validPy = ['UNPAID', 'PAID', 'REFUNDED'];

        if ($oid > 0 && in_array($newSt, $validSt, true)) {
            $payToSet = in_array($newPy, $validPy, true) ? $newPy : null;
            updateOrderStatusAndPayment($conn, $oid, $newSt, $payToSet);
            if (function_exists('deductInventoryForOrder') && in_array($newSt, ['CONFIRMED', 'BREWING', 'READY', 'COMPLETED'], true)) {
                deductInventoryForOrder($conn, $oid, (int)(currentUser()['id'] ?? 0));
            }
            if (function_exists('restoreInventoryForOrder') && $newSt === 'CANCELLED') {
                restoreInventoryForOrder($conn, $oid, (int)(currentUser()['id'] ?? 0));
            }
            if (in_array($newSt, ['COMPLETED', 'CANCELLED'], true)) {
                $rOrd = $conn->prepare("SELECT `table_id` FROM `orders` WHERE `id` = ? LIMIT 1");
                if ($rOrd) {
                    $rOrd->bind_param("i", $oid);
                    $rOrd->execute();
                    $ordRow = $rOrd->get_result()->fetch_assoc();
                    releaseTableIfNoActiveOrder($conn, isset($ordRow['table_id']) ? (int)$ordRow['table_id'] : null);
                }
            }
            $_SESSION['flash_msg'] = "Đã xác nhận trạng thái đơn hàng #{$oid}.";
        }
        redirectToUrl("./index.php?page=orders");
    }

    if ($act === 'admin_quick_complete_order' && isAdmin()) {
        $oid = (int)($_POST['order_id'] ?? 0);
        $returnPage = (($_POST['return_page'] ?? 'reports') === 'orders') ? 'orders' : 'reports';
        $fromParam = preg_replace('/[^0-9\-]/', '', (string)($_POST['from'] ?? ''));
        $toParam   = preg_replace('/[^0-9\-]/', '', (string)($_POST['to'] ?? ''));

        if ($oid > 0) {
            try {
                $oCols = getTableColumns($conn, 'orders');
                $sets = [];
                foreach (['status', 'prep_status', 'order_status', 'state'] as $stCol) {
                    if (in_array($stCol, $oCols, true)) {
                        $sets[] = "`{$stCol}` = 'COMPLETED'";
                    }
                }

                if (empty($sets)) {
                    throw new RuntimeException("Không tìm thấy cột trạng thái (status / prep_status / order_status) trong bảng orders.");
                }

                $st = $conn->prepare("UPDATE `orders` SET " . implode(', ', $sets) . " WHERE `id` = ?");
                if (!$st) {
                    throw new RuntimeException("Lỗi chuẩn bị câu lệnh UPDATE orders: " . $conn->error);
                }
                $st->bind_param("i", $oid);
                if (!$st->execute()) {
                    throw new RuntimeException("Không thể cập nhật trạng thái đơn #{$oid}: " . $st->error);
                }

                if (function_exists('deductInventoryForOrder')) {
                    try {
                        deductInventoryForOrder($conn, $oid, (int)(currentUser()['id'] ?? 0));
                    } catch (Throwable $invErr) {
                        $_SESSION['flash_err'] = "Đơn #{$oid} đã cập nhật hoàn thành, nhưng trừ kho gặp lỗi: " . $invErr->getMessage();
                    }
                }

                if (in_array('table_id', $oCols, true)) {
                    $rOrd = $conn->prepare("SELECT `table_id` FROM `orders` WHERE `id` = ? LIMIT 1");
                    if ($rOrd) {
                        $rOrd->bind_param("i", $oid);
                        $rOrd->execute();
                        $ordRow = $rOrd->get_result()->fetch_assoc();
                        releaseTableIfNoActiveOrder($conn, isset($ordRow['table_id']) ? (int)$ordRow['table_id'] : null);
                    }
                }

                if (empty($_SESSION['flash_err'])) {
                    $_SESSION['flash_msg'] = "Đã xác nhận hoàn thành đơn #{$oid}.";
                }
            } catch (Throwable $e) {
                $_SESSION['flash_err'] = "Không thể hoàn thành đơn #{$oid}: " . $e->getMessage();
            }
        } else {
            $_SESSION['flash_err'] = "Mã đơn hàng không hợp lệ.";
        }

        $loc = "./index.php?page={$returnPage}";
        if ($returnPage === 'reports' && $fromParam !== '' && $toParam !== '') {
            $loc .= "&from=" . urlencode($fromParam) . "&to=" . urlencode($toParam);
        }
        redirectToUrl($loc);
    }

    if ($act === 'admin_quick_pay_order' && isAdmin()) {
        $oid = (int)($_POST['order_id'] ?? 0);
        $returnPage = (($_POST['return_page'] ?? 'reports') === 'orders') ? 'orders' : 'reports';
        $fromParam = preg_replace('/[^0-9\-]/', '', (string)($_POST['from'] ?? ''));
        $toParam   = preg_replace('/[^0-9\-]/', '', (string)($_POST['to'] ?? ''));

        if ($oid > 0) {
            try {
                updateOrderStatusAndPayment($conn, $oid, null, 'PAID');
                $_SESSION['flash_msg'] = "Đã xác nhận thanh toán cho đơn #{$oid}.";
            } catch (Throwable $e) {
                $_SESSION['flash_err'] = "Không thể thanh toán đơn #{$oid}: " . $e->getMessage();
            }
        } else {
            $_SESSION['flash_err'] = "Mã đơn hàng không hợp lệ.";
        }

        $loc = "./index.php?page={$returnPage}";
        if ($returnPage === 'reports' && $fromParam !== '' && $toParam !== '') {
            $loc .= "&from=" . urlencode($fromParam) . "&to=" . urlencode($toParam);
        }
        redirectToUrl($loc);
    }

    if ($act === 'admin_add_category' && isAdmin()) {
        $cname = trim((string)($_POST['cat_name'] ?? ''));
        if ($cname !== '') {
            $stmt = $conn->prepare("INSERT INTO `categories` (`name`) VALUES (?)");
            if ($stmt) {
                $stmt->bind_param("s", $cname);
                if ($stmt->execute()) {
                    $_SESSION['flash_msg'] = "Đã thêm danh mục: " . $cname;
                } else {
                    $_SESSION['flash_err'] = "Không thể thêm danh mục: " . $conn->error;
                }
            }
        }
        redirectToUrl("./index.php?page=categories");
    }

    if ($act === 'admin_add_product' && isAdmin()) {
        $pname = trim((string)($_POST['prod_name'] ?? ''));
        $price = max(0.0, (float)($_POST['prod_price'] ?? 0));
        $catId = !empty($_POST['cat_id']) ? (int)$_POST['cat_id'] : null;
        $desc  = trim((string)($_POST['prod_desc'] ?? ''));
        if ($pname !== '' && $price > 0) {
            $fields = []; $types = ''; $vals = [];
            if (in_array('name', $prodCols, true)) { $fields[] = '`name`'; $types .= 's'; $vals[] = $pname; }
            if (in_array('price', $prodCols, true)) { $fields[] = '`price`'; $types .= 'd'; $vals[] = $price; }
            if (in_array('category_id', $prodCols, true)) { $fields[] = '`category_id`'; $types .= 'i'; $vals[] = $catId; }
            if (in_array('description', $prodCols, true)) { $fields[] = '`description`'; $types .= 's'; $vals[] = $desc; }
            if (in_array('is_available', $prodCols, true)) { $fields[] = '`is_available`'; $types .= 'i'; $vals[] = 1; }
            elseif (in_array('available', $prodCols, true)) { $fields[] = '`available`'; $types .= 'i'; $vals[] = 1; }
            elseif (in_array('status', $prodCols, true)) { $fields[] = '`status`'; $types .= 's'; $vals[] = 'AVAILABLE'; }
            if (!empty($fields)) {
                $marks = implode(',', array_fill(0, count($fields), '?'));
                $stmt = $conn->prepare("INSERT INTO `products` (" . implode(',', $fields) . ") VALUES ({$marks})");
                if ($stmt) {
                    $stmt->bind_param($types, ...$vals);
                    if ($stmt->execute()) {
                        $_SESSION['flash_msg'] = "Đã thêm món: " . $pname;
                    } else {
                        $_SESSION['flash_err'] = "Không thể thêm món: " . $conn->error;
                    }
                }
            }
        }
        redirectToUrl("./index.php?page=products");
    }

    if ($act === 'admin_toggle_product' && isAdmin()) {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid > 0 && in_array('status', $prodCols, true)) {
            $newSt = strtoupper((string)($_POST['status'] ?? 'STOPPED')) === 'AVAILABLE' ? 'AVAILABLE' : 'STOPPED';
            $st = $conn->prepare("UPDATE `products` SET `status` = ? WHERE `id` = ?");
            $st->bind_param("si", $newSt, $pid);
            $st->execute();
            $_SESSION['flash_msg'] = "Đã cập nhật trạng thái kinh doanh món.";
        }
        redirectToUrl("./index.php?page=products");
    }

    if ($act === 'admin_delete_product' && isAdmin()) {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid > 0) {
            $usedInOrder = false;
            if ($conn->query("SHOW TABLES LIKE 'order_details'")->num_rows > 0) {
                $chk = $conn->prepare("SELECT COUNT(*) AS cnt FROM `order_details` WHERE `product_id` = ?");
                if ($chk) {
                    $chk->bind_param("i", $pid);
                    $chk->execute();
                    $usedInOrder = ((int)($chk->get_result()->fetch_assoc()['cnt'] ?? 0)) > 0;
                }
            }

            if ($usedInOrder) {
                if (in_array('status', $prodCols, true)) {
                    $stStop = $conn->prepare("UPDATE `products` SET `status` = 'STOPPED' WHERE `id` = ?");
                    if ($stStop) {
                        $stStop->bind_param("i", $pid);
                        $stStop->execute();
                    }
                }
                $_SESSION['flash_err'] = "Món này đã có trong đơn hàng nên đã chuyển sang Tạm ngừng để giữ lịch sử hóa đơn.";
            } else {
                $del = $conn->prepare("DELETE FROM `products` WHERE `id` = ?");
                if ($del) {
                    $del->bind_param("i", $pid);
                    if ($del->execute()) {
                        unset($_SESSION['cart'][$pid], $_SESSION['pos_cart'][$pid]);
                        $_SESSION['flash_msg'] = "Đã xóa món khỏi thực đơn.";
                    } else {
                        $_SESSION['flash_err'] = "Không thể xóa món: " . $del->error;
                    }
                }
            }
        }
        redirectToUrl("./index.php?page=products");
    }

    if ($act === 'admin_save_table' && isAdmin()) {
        $rawTable = trim((string)($_POST['table_name'] ?? ''));
        $cap      = max(1, (int)($_POST['capacity'] ?? 4));
        $tst      = in_array(strtoupper((string)($_POST['status'] ?? 'AVAILABLE')), ['AVAILABLE', 'OCCUPIED', 'RESERVED', 'CLEANING'], true)
                    ? strtoupper((string)$_POST['status']) : 'AVAILABLE';

        $nextNum = 1;
        $rMax = $conn->query("SELECT `name`, `table_code`, `id` FROM `tables`");
        if ($rMax) {
            while ($rowT = $rMax->fetch_assoc()) {
                $n = extractTableNumber($rowT);
                if ($n >= $nextNum) {
                    $nextNum = $n + 1;
                }
            }
        }
        $tableNum = (preg_match('/^\d+$/', $rawTable) && (int)$rawTable > 0) ? (int)$rawTable : $nextNum;
        $tableDisplay = 'Bàn ' . $tableNum;

        $tInfo = getTableColumnDetails($conn, 'tables');
        $cols = [];
        $types = '';
        $vals = [];

        if (isset($tInfo['area_id'])) {
            $areaId = getDefaultAreaId($conn);
            if ($areaId !== null) {
                $cols[] = '`area_id`';
                $types .= 'i';
                $vals[] = $areaId;
            }
        }
        if (isset($tInfo['name'])) {
            $cols[] = '`name`';
            $types .= 's';
            $vals[] = $tableDisplay;
        }
        if (isset($tInfo['table_code'])) {
            $cols[] = '`table_code`';
            $types .= 's';
            $vals[] = (string)$tableNum;
        }
        if (isset($tInfo['capacity'])) {
            $cols[] = '`capacity`';
            $types .= 'i';
            $vals[] = $cap;
        }
        if (isset($tInfo['status'])) {
            $cols[] = '`status`';
            $types .= 's';
            $vals[] = $tst;
        }

        if (!empty($cols)) {
            $marks = implode(',', array_fill(0, count($cols), '?'));
            $st = $conn->prepare("INSERT INTO `tables` (" . implode(',', $cols) . ") VALUES ({$marks})");
            if ($st && $st->bind_param($types, ...$vals) && $st->execute()) {
                $_SESSION['flash_msg'] = "Đã thêm {$tableDisplay}.";
            } else {
                $errMsg = $st ? $st->error : $conn->error;
                if (isset($tInfo['table_code']) && str_contains(strtolower($errMsg), 'duplicate')) {
                    $fallbackCode = $tableNum . '-' . rand(10, 99);
                    $vals2 = [];
                    foreach ($cols as $c) {
                        if ($c === '`area_id`') $vals2[] = $areaId ?? 1;
                        elseif ($c === '`name`') $vals2[] = $tableDisplay;
                        elseif ($c === '`table_code`') $vals2[] = $fallbackCode;
                        elseif ($c === '`capacity`') $vals2[] = $cap;
                        elseif ($c === '`status`') $vals2[] = $tst;
                    }
                    $st2 = $conn->prepare("INSERT INTO `tables` (" . implode(',', $cols) . ") VALUES ({$marks})");
                    if ($st2 && $st2->bind_param($types, ...$vals2) && $st2->execute()) {
                        $_SESSION['flash_msg'] = "Đã thêm {$tableDisplay}.";
                    } else {
                        $_SESSION['flash_err'] = "Không thể thêm bàn: " . ($st2 ? $st2->error : $conn->error);
                    }
                } else {
                    $_SESSION['flash_err'] = "Không thể thêm bàn: " . $errMsg;
                }
            }
        }
        redirectToUrl("./index.php?page=tables");
    }

    if ($act === 'admin_toggle_table' && isAdmin()) {
        $tid = (int)($_POST['table_id'] ?? 0);
        $newStatus = strtoupper(trim((string)($_POST['status'] ?? 'AVAILABLE')));
        $allowedTableSt = ['AVAILABLE', 'OCCUPIED', 'RESERVED', 'CLEANING'];
        $tCols = getTableColumns($conn, 'tables');

        if ($tid <= 0 || !in_array($newStatus, $allowedTableSt, true)) {
            $_SESSION['flash_err'] = "Trạng thái bàn hoặc mã bàn không hợp lệ.";
            redirectToUrl("./index.php?page=tables");
        }

        if (!in_array('status', $tCols, true)) {
            $_SESSION['flash_err'] = "Bảng tables hiện chưa có cột status.";
            redirectToUrl("./index.php?page=tables");
        }

        $stmt = $conn->prepare("UPDATE `tables` SET `status` = ? WHERE `id` = ?");
        if ($stmt) {
            $stmt->bind_param("si", $newStatus, $tid);
            if ($stmt->execute()) {
                [$lbl] = tableStatusMeta($newStatus);
                $_SESSION['flash_msg'] = "Đã cập nhật trạng thái bàn #{$tid} thành: {$lbl}.";
            } else {
                $_SESSION['flash_err'] = "Không thể cập nhật trạng thái bàn: " . $stmt->error;
            }
        } else {
            $_SESSION['flash_err'] = "Lỗi truy vấn cập nhật bàn: " . $conn->error;
        }
        redirectToUrl("./index.php?page=tables");
    }

    if ($act === 'admin_stock_move' && isAdmin()) {
        $ingId   = (int)($_POST['ingredient_id'] ?? 0);
        $moveTyp = ($_POST['move_type'] ?? 'IMPORT') === 'EXPORT' ? 'EXPORT' : 'IMPORT';
        $qty     = (float)($_POST['quantity'] ?? 0);
        $inUnit  = trim((string)($_POST['unit'] ?? 'g'));
        $note    = trim((string)($_POST['note'] ?? ''));

        if ($ingId > 0 && $qty > 0) {
            $ingCols = getTableColumns($conn, 'ingredients');
            $stockCol = in_array('stock_quantity', $ingCols, true)
                ? 'stock_quantity'
                : (in_array('stock_qty', $ingCols, true) ? 'stock_qty' : 'quantity');
            $q = $conn->prepare("SELECT * FROM `ingredients` WHERE `id` = ? LIMIT 1");
            $q->bind_param("i", $ingId);
            $q->execute();
            $ing = $q->get_result()->fetch_assoc();
            if ($ing) {
                $baseUnit = (string)($ing['unit'] ?? 'g');
                $convQty = convertUnitQty($qty, $inUnit, $baseUnit);
                $curStock = (float)($ing[$stockCol] ?? 0);
                if ($moveTyp === 'EXPORT' && $convQty > $curStock) {
                    $_SESSION['flash_err'] = "Số lượng xuất vượt quá tồn kho hiện tại ({$curStock} {$baseUnit}).";
                } else {
                    $newStock = ($moveTyp === 'IMPORT') ? ($curStock + $convQty) : ($curStock - $convQty);
                    $u = $conn->prepare("UPDATE `ingredients` SET `{$stockCol}` = ? WHERE `id` = ?");
                    $u->bind_param("di", $newStock, $ingId);
                    $u->execute();
                    if ($conn->query("SHOW TABLES LIKE 'inventory_transactions'")->num_rows > 0) {
                        $txCols = getTableColumns($conn, 'inventory_transactions');
                        $logNote = $note !== '' ? $note : ($moveTyp === 'IMPORT' ? 'Nhập kho' : 'Xuất kho');
                        if (in_array('unit', $txCols, true)) {
                            $ins = $conn->prepare("INSERT INTO `inventory_transactions` (`ingredient_id`, `type`, `quantity`, `unit`, `note`) VALUES (?, ?, ?, ?, ?)");
                            $ins->bind_param("isdss", $ingId, $moveTyp, $convQty, $baseUnit, $logNote);
                            $ins->execute();
                        }
                    }
                    $_SESSION['flash_msg'] = ($moveTyp === 'IMPORT' ? "Đã nhập " : "Đã xuất ") . number_format($convQty, 2) . " {$baseUnit}.";
                }
            }
        }
        redirectToUrl("./index.php?page=inventory");
    }

    if ($act === 'admin_add_ingredient' && isAdmin()) {
        $conn->query("CREATE TABLE IF NOT EXISTS `ingredients` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(120) NOT NULL,
            `stock_qty` DECIMAL(10,2) NOT NULL DEFAULT 0,
            `min_stock` DECIMAL(10,2) NOT NULL DEFAULT 500,
            `unit` VARCHAR(30) NOT NULL DEFAULT 'kg',
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $iname = trim((string)($_POST['ing_name'] ?? ''));
        $iqty  = (float)($_POST['ing_qty'] ?? 0);
        $iunit = trim((string)($_POST['ing_unit'] ?? 'kg'));
        if ($iname !== '') {
            $ingCols = getTableColumns($conn, 'ingredients');
            $stockCol = in_array('stock_qty', $ingCols, true)
                ? 'stock_qty'
                : (in_array('stock_quantity', $ingCols, true) ? 'stock_quantity' : 'quantity');
            $stmt = $conn->prepare("INSERT INTO `ingredients` (`name`, `{$stockCol}`, `unit`) VALUES (?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("sds", $iname, $iqty, $iunit);
                $stmt->execute();
                $_SESSION['flash_msg'] = "Đã thêm nguyên liệu: " . $iname;
            }
        }
        redirectToUrl("./index.php?page=inventory");
    }
}

$adminPage = isset($_GET['page']) ? trim((string)$_GET['page']) : '';
$allowedAdminPages = ['dashboard', 'pos', 'reports', 'orders', 'products', 'categories', 'tables', 'inventory'];

if ($adminPage !== '' && in_array($adminPage, $allowedAdminPages, true)) {
    require_once __DIR__ . '/includes/header.php';
    if (!isAdmin()) {
        echo '<div class="alert alert-danger">Tài khoản khách hàng không có quyền truy cập khu vực quản trị.</div>';
        echo '<a href="./index.php" class="btn btn-cafe">Về trang thực đơn</a>';
        echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script></body></html>';
        exit;
    }

    $pageMeta = [
        'dashboard'  => ['Tổng Quan Quán', 'Theo dõi đơn hàng, bàn đang phục vụ và tình trạng thực đơn, kho.'],
        'pos'        => ['Bán Hàng Tại Quầy', 'Thêm nhiều món vào phiếu, chọn hình thức phục vụ, thanh toán và xuất bill.'],
        'reports'    => ['Báo Cáo Doanh Thu', 'Lọc theo khoảng ngày, xuất CSV và đối soát doanh thu thực nhận.'],
        'orders'     => ['Quản Lý Đơn Hàng', 'Theo dõi thanh toán và xác nhận trạng thái đơn.'],
        'products'   => ['Quản Lý Sản Phẩm', 'Thêm món mới, bật/tắt kinh doanh, xóa món và xem danh sách món.'],
        'categories' => ['Quản Lý Danh Mục', 'Tạo và quản lý các nhóm đồ uống và món ăn.'],
        'tables'     => ['Quản Lý Bàn', 'Thêm bàn và cập nhật trạng thái bàn.'],
        'inventory'  => ['Kho & Nguyên Liệu', 'Nhập xuất kho, quy đổi đơn vị và theo dõi tồn kho.'],
    ];
    ?>
    <div class="hero-banner mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <h3 class="fw-bold mb-1"><?= htmlspecialchars($pageMeta[$adminPage][0]) ?></h3>
        <p class="mb-0 opacity-75 small"><?= htmlspecialchars($pageMeta[$adminPage][1]) ?></p>
      </div>
      <a href="./index.php" class="btn btn-sm btn-light fw-semibold">Về trang thực đơn</a>
    </div>

    <?php if ($adminPage === 'dashboard'):
      $tableNameMap = [];
      $occupiedTableList = [];
      if ($rtAll = $conn->query("SELECT * FROM `tables` ORDER BY `id` ASC")) {
          while ($t = $rtAll->fetch_assoc()) {
              $tid = (int)($t['id'] ?? 0);
              if ($tid > 0) {
                  $tableNameMap[$tid] = formatTableDisplayName($t);
              }
              $tst = strtoupper((string)($t['status'] ?? ''));
              if (in_array($tst, ['OCCUPIED', 'IN_USE', 'RESERVED'], true)) {
                  $occupiedTableList[] = $t;
              }
          }
      }

      $brewingOrders = [];
      $recentOrdersFallback = [];
      $activeBrewCnt = 0;
      $lowStockCnt = 0;

      if ($ro = $conn->query("SELECT * FROM `orders` ORDER BY `id` DESC")) {
          while ($r = $ro->fetch_assoc()) {
              if (count($recentOrdersFallback) < 5) {
                  $recentOrdersFallback[] = $r;
              }
              $stVal = strtoupper((string)($r['status'] ?? ($r['prep_status'] ?? ($r['order_status'] ?? 'BREWING'))));
              if (in_array($stVal, ['PENDING', 'CONFIRMED', 'BREWING', 'PROCESSING', 'READY'], true)) {
                  $activeBrewCnt++;
                  if (count($brewingOrders) < 6) {
                      $brewingOrders[] = $r;
                  }
              }
          }
      }

      if ($conn->query("SHOW TABLES LIKE 'ingredients'")->num_rows > 0) {
          $iCols = getTableColumns($conn, 'ingredients');
          $sCol = in_array('stock_quantity', $iCols, true) ? 'stock_quantity' : (in_array('stock_qty', $iCols, true) ? 'stock_qty' : 'quantity');
          if (in_array('min_stock', $iCols, true)) {
              $rl = $conn->query("SELECT COUNT(*) AS c FROM `ingredients` WHERE `{$sCol}` <= `min_stock`");
              if ($rl) $lowStockCnt = (int)($rl->fetch_assoc()['c'] ?? 0);
          }
      }

      $menuCount = (int)($conn->query("SELECT COUNT(*) AS c FROM `products` p WHERE {$availSql}")->fetch_assoc()['c'] ?? 0);
      $listToShow = !empty($brewingOrders) ? $brewingOrders : $recentOrdersFallback;
      $isFallbackMode = empty($brewingOrders) && !empty($recentOrdersFallback);
    ?>
      <div class="row g-3 mb-4">
        <div class="col-md-4">
          <div class="card card-cafe p-3">
            <div class="text-muted small">Đơn đang xử lý / pha chế</div>
            <div class="fs-3 fw-bold price-text mt-1"><?= $activeBrewCnt ?> đơn</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="card card-cafe p-3">
            <div class="text-muted small">Bàn đang phục vụ / đặt trước</div>
            <div class="fs-3 fw-bold mt-1"><?= count($occupiedTableList) ?> bàn</div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="card card-cafe p-3">
            <div class="text-muted small">Món mở bán / Nguyên liệu chạm ngưỡng</div>
            <div class="fs-3 fw-bold mt-1"><?= $menuCount ?> món <span class="fs-6 fw-normal text-muted">/ <?= $lowStockCnt ?> cảnh báo</span></div>
          </div>
        </div>
      </div>

      <div class="row g-4">
        <div class="col-lg-7">
          <div class="card card-cafe p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h5 class="fw-bold mb-0"><?= $isFallbackMode ? 'Đơn Hàng Mới Nhất' : 'Đơn Cần Theo Dõi Tại Quầy' ?></h5>
              <a href="./index.php?page=orders" class="btn btn-sm btn-cafe">Tất cả đơn</a>
            </div>
            <?php if (empty($listToShow)): ?>
              <div class="text-muted small py-3">Chưa có đơn hàng nào.</div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead>
                    <tr>
                      <th>Mã đơn</th>
                      <th>Phục vụ</th>
                      <th>Trạng thái</th>
                      <th class="text-end">Tiền</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($listToShow as $bo):
                      $boid = (int)($bo['id'] ?? 0);
                      $bcode = (string)($bo['order_code'] ?? ('ORD' . $boid));
                      $isTakeaway = strtoupper((string)($bo['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY';
                      $tidOrd = (int)($bo['table_id'] ?? 0);
                      $tLabel = $tableNameMap[$tidOrd] ?? ($tidOrd > 0 ? ('Bàn ' . $tidOrd) : '');
                      $btype = $isTakeaway
                        ? 'Mang đi'
                        : ($tLabel !== '' ? ('Tại quán · ' . $tLabel) : 'Tại quán');
                      $bst = strtoupper((string)($bo['status'] ?? ($bo['prep_status'] ?? ($bo['order_status'] ?? 'BREWING'))));
                      [$bLbl, $bBdg] = orderStatusMeta($bst);
                    ?>
                      <tr>
                        <td class="fw-semibold"><a href="./bill.php?id=<?= $boid ?>&code=<?= urlencode($bcode) ?>" class="text-decoration-none text-dark"><?= htmlspecialchars($bcode) ?></a></td>
                        <td class="small"><?= htmlspecialchars($btype) ?></td>
                        <td><span class="badge <?= $bBdg ?>"><?= htmlspecialchars($bLbl) ?></span></td>
                        <td class="text-end fw-bold price-text"><?= number_format(getOrderRowAmount($bo), 0, ',', '.') ?>đ</td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="col-lg-5">
          <div class="card card-cafe p-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h5 class="fw-bold mb-0">Bàn Đang Có Khách</h5>
              <a href="./index.php?page=tables" class="btn btn-sm btn-coffee-outline">Sơ đồ bàn</a>
            </div>
            <?php if (empty($occupiedTableList)): ?>
              <div class="text-muted small py-3">Tất cả các bàn hiện đang trống.</div>
            <?php else: ?>
              <div class="list-group list-group-flush">
                <?php foreach ($occupiedTableList as $ot):
                  $otSt = strtoupper((string)($ot['status'] ?? 'OCCUPIED'));
                  [$otLbl, $otBdg] = tableStatusMeta($otSt);
                ?>
                  <div class="list-group-item bg-transparent d-flex justify-content-between align-items-center px-0">
                    <div>
                      <div class="fw-bold"><?= htmlspecialchars(formatTableDisplayName($ot)) ?></div>
                      <div class="small text-muted"><?= (int)($ot['capacity'] ?? 4) ?> chỗ</div>
                    </div>
                    <span class="badge <?= $otBdg ?>"><?= htmlspecialchars($otLbl) ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

    <?php elseif ($adminPage === 'reports'):
      $fromDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? (string)$_GET['from'] : date('Y-m-01');
      $toDate   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? (string)$_GET['to'] : date('Y-m-d');
      if ($fromDate > $toDate) {
          [$fromDate, $toDate] = [$toDate, $fromDate];
      }

      $reportOrders = [];
      $paidRevenue = 0.0;
      $unpaidRevenue = 0.0;
      $paidCount = 0;
      $cancelCount = 0;

      $stRep = $conn->prepare("SELECT * FROM `orders` WHERE DATE(`created_at`) BETWEEN ? AND ? ORDER BY `id` DESC");
      if ($stRep) {
          $stRep->bind_param("ss", $fromDate, $toDate);
          $stRep->execute();
          $rsRep = $stRep->get_result();
          while ($row = $rsRep->fetch_assoc()) {
              $reportOrders[] = $row;
              $amt = getOrderRowAmount($row);
              $pStat = strtoupper((string)($row['payment_status'] ?? 'UNPAID'));
              $oStat = strtoupper((string)($row['status'] ?? ($row['prep_status'] ?? ($row['order_status'] ?? 'BREWING'))));
              if (in_array($oStat, ['CANCELLED', 'CANCELED'], true)) {
                  $cancelCount++;
              } elseif ($pStat === 'PAID') {
                  $paidRevenue += $amt;
                  $paidCount++;
              } else {
                  $unpaidRevenue += $amt;
              }
          }
      }
    ?>
      <div class="card card-cafe p-3 mb-4">
        <form method="GET" class="row g-2 align-items-end">
          <input type="hidden" name="page" value="reports">
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Từ ngày</label>
            <input type="date" name="from" class="form-control form-control-sm" value="<?= htmlspecialchars($fromDate) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Đến ngày</label>
            <input type="date" name="to" class="form-control form-control-sm" value="<?= htmlspecialchars($toDate) ?>">
          </div>
          <div class="col-md-6 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-cafe">Lọc doanh thu</button>
            <a href="./index.php?page=reports&from=<?= urlencode($fromDate) ?>&to=<?= urlencode($toDate) ?>&export=csv" class="btn btn-sm btn-success">Xuất CSV</a>
          </div>
        </form>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
          <div class="card card-cafe p-3">
            <div class="text-muted small">Doanh thu đã thanh toán</div>
            <div class="fs-4 fw-bold price-text mt-1"><?= number_format($paidRevenue, 0, ',', '.') ?>đ</div>
          </div>
        </div>
        <div class="col-sm-6 col-lg-3">
          <div class="card card-cafe p-3">
            <div class="text-muted small">Chờ thanh toán</div>
            <div class="fs-4 fw-bold text-secondary mt-1"><?= number_format($unpaidRevenue, 0, ',', '.') ?>đ</div>
          </div>
        </div>
        <div class="col-sm-6 col-lg-3">
          <div class="card card-cafe p-3">
            <div class="text-muted small">Số đơn đã thanh toán</div>
            <div class="fs-4 fw-bold mt-1"><?= $paidCount ?> đơn</div>
          </div>
        </div>
        <div class="col-sm-6 col-lg-3">
          <div class="card card-cafe p-3">
            <div class="text-muted small">Đơn bị hủy trong kỳ</div>
            <div class="fs-4 fw-bold text-danger mt-1"><?= $cancelCount ?> đơn</div>
          </div>
        </div>
      </div>

      <div class="card card-cafe p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="fw-bold mb-0">Chi Tiết Doanh Thu Theo Đơn (<?= count($reportOrders) ?>)</h5>
          <a href="./index.php?page=orders" class="btn btn-sm btn-coffee-outline">Quản lý đơn hàng</a>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>Mã đơn</th>
                <th>Loại</th>
                <th>Trạng thái đơn</th>
                <th>Thanh toán</th>
                <th class="text-end">Tổng tiền</th>
                <th class="text-end">Thao tác</th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($reportOrders)): ?>
              <tr><td colspan="6" class="text-center text-muted py-3">Không có đơn hàng nào trong khoảng ngày này.</td></tr>
            <?php else: foreach ($reportOrders as $o):
              $oid   = (int)($o['id'] ?? 0);
              $ocode = (string)($o['order_code'] ?? ('ORD' . $oid));
              $otype = strtoupper((string)($o['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY' ? 'Mang đi' : 'Tại quán';
              $rawSt = strtoupper((string)($o['status'] ?? ($o['prep_status'] ?? ($o['order_status'] ?? 'BREWING'))));
              $rawPy = strtoupper((string)($o['payment_status'] ?? 'UNPAID'));
              [$stL, $stB] = orderStatusMeta($rawSt);
              [$pyL, $pyB] = paymentStatusMeta($rawPy);
              $amt = getOrderRowAmount($o);
              $isDone = in_array($rawSt, ['COMPLETED', 'DONE', 'PAID'], true);
              $isPaid = ($rawPy === 'PAID');
            ?>
              <tr>
                <td class="fw-semibold"><?= htmlspecialchars($ocode) ?></td>
                <td><?= htmlspecialchars($otype) ?></td>
                <td><span class="badge <?= $stB ?>"><?= htmlspecialchars($stL) ?></span></td>
                <td><span class="badge <?= $pyB ?>"><?= htmlspecialchars($pyL) ?></span></td>
                <td class="text-end fw-bold price-text"><?= number_format($amt, 0, ',', '.') ?>đ</td>
                <td class="text-end">
                  <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                    <?php if (!$isDone): ?>
                      <form method="POST" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="act" value="admin_quick_complete_order">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="return_page" value="reports">
                        <input type="hidden" name="from" value="<?= htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="to" value="<?= htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-sm btn-cafe">Hoàn thành</button>
                      </form>
                    <?php endif; ?>
                    <?php if (!$isPaid): ?>
                      <form method="POST" class="d-inline">
                        <?= csrfField() ?>
                        <input type="hidden" name="act" value="admin_quick_pay_order">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="return_page" value="reports">
                        <input type="hidden" name="from" value="<?= htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="to" value="<?= htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="btn btn-sm btn-success">Thanh toán</button>
                      </form>
                    <?php endif; ?>
                    <a href="./bill.php?id=<?= $oid ?>&code=<?= urlencode($ocode) ?>" class="btn btn-sm btn-coffee-outline">Xem bill</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($adminPage === 'orders'):
      $ordersAll = [];
      if ($ro = $conn->query("SELECT * FROM `orders` ORDER BY `id` DESC")) {
          while ($r = $ro->fetch_assoc()) $ordersAll[] = $r;
      }
    ?>
      <div class="card card-cafe p-4">
        <h5 class="fw-bold mb-3">Danh Sách Đơn Hàng (<?= count($ordersAll) ?>)</h5>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th>Mã đơn</th>
                <th>Loại</th>
                <th>Thanh toán</th>
                <th>Tổng tiền</th>
                <th>Xác nhận trạng thái đơn</th>
                <th class="text-end">Chi tiết</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ordersAll as $o):
                $oid = (int)($o['id'] ?? 0);
                $ocode = (string)($o['order_code'] ?? ('ORD' . $oid));
                $otype = strtoupper((string)($o['order_type'] ?? 'DINE_IN')) === 'TAKEAWAY' ? 'Mang đi' : 'Tại quán';
                $curSt = strtoupper((string)($o['status'] ?? ($o['prep_status'] ?? ($o['order_status'] ?? 'BREWING'))));
                $curPy = strtoupper((string)($o['payment_status'] ?? 'UNPAID'));
                [$pyL, $pyB] = paymentStatusMeta($curPy);
                $amt = getOrderRowAmount($o);
              ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars($ocode) ?></td>
                  <td><?= htmlspecialchars($otype) ?></td>
                  <td><span class="badge <?= $pyB ?>"><?= htmlspecialchars($pyL) ?></span></td>
                  <td class="fw-bold price-text"><?= number_format($amt, 0, ',', '.') ?>đ</td>
                  <td>
                    <form method="POST" class="d-flex flex-wrap gap-2 align-items-center">
                      <?= csrfField() ?>
                      <input type="hidden" name="act" value="admin_update_order">
                      <input type="hidden" name="order_id" value="<?= $oid ?>">
                      <select name="status" class="form-select form-select-sm" style="width:180px;">
                        <option value="PENDING" <?= $curSt === 'PENDING' ? 'selected' : '' ?>>Chờ xác nhận</option>
                        <option value="CONFIRMED" <?= $curSt === 'CONFIRMED' ? 'selected' : '' ?>>Đã xác nhận</option>
                        <option value="BREWING" <?= in_array($curSt, ['BREWING','PROCESSING'], true) ? 'selected' : '' ?>>Đang pha chế</option>
                        <option value="READY" <?= $curSt === 'READY' ? 'selected' : '' ?>>Sẵn sàng phục vụ</option>
                        <option value="COMPLETED" <?= in_array($curSt, ['COMPLETED','DONE','PAID'], true) ? 'selected' : '' ?>>Hoàn thành</option>
                        <option value="CANCELLED" <?= in_array($curSt, ['CANCELLED','CANCELED'], true) ? 'selected' : '' ?>>Đã hủy</option>
                      </select>
                      <button type="submit" class="btn btn-sm btn-cafe">Xác nhận trạng thái</button>
                    </form>
                  </td>
                  <td class="text-end"><a href="./bill.php?id=<?= $oid ?>&code=<?= urlencode($ocode) ?>" class="btn btn-sm btn-coffee-outline">Xem bill</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($adminPage === 'pos'):
      $posList = [];
      $posTotal = 0.0;
      if (!empty($_SESSION['pos_cart'])) {
          $pids = array_values(array_filter(array_map('intval', array_keys($_SESSION['pos_cart'])), fn($v) => $v > 0));
          if (!empty($pids)) {
              $ph = implode(',', array_fill(0, count($pids), '?'));
              $tp = str_repeat('i', count($pids));
              $st = $conn->prepare("SELECT id, name, price FROM products WHERE id IN ($ph)");
              if ($st) {
                  $st->bind_param($tp, ...$pids);
                  $st->execute();
                  $rs = $st->get_result();
                  while ($r = $rs->fetch_assoc()) {
                      $id = (int)$r['id'];
                      $q = (int)($_SESSION['pos_cart'][$id] ?? 0);
                      if ($q > 0) {
                          $pr = (float)$r['price'];
                          $lt = $pr * $q;
                          $posTotal += $lt;
                          $posList[] = [
                              'id'    => $id,
                              'name'  => (string)$r['name'],
                              'price' => $pr,
                              'qty'   => $q,
                              'line'  => $lt,
                          ];
                      }
                  }
              }
          }
      }
      $posTables = [];
      if ($rt = $conn->query("SELECT * FROM `tables` ORDER BY `id` ASC")) {
          while ($t = $rt->fetch_assoc()) $posTables[] = $t;
      }
    ?>
      <div class="row g-4">
        <div class="col-lg-7">
          <div class="card card-cafe p-4 mb-4">
            <h5 class="fw-bold mb-3">Thêm Món Vào Phiếu</h5>
            <form method="POST" class="row g-2 align-items-end">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="pos_add_item">
              <div class="col-md-8">
                <label class="form-label small fw-semibold">Chọn món</label>
                <select name="product_id" class="form-select" required>
                  <?php if ($rp = $conn->query("SELECT id, name, price FROM products ORDER BY name ASC")): while ($p = $rp->fetch_assoc()): ?>
                    <option value="<?= (int)$p['id'] ?>"><?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?> — <?= number_format((float)$p['price'], 0, ',', '.') ?>đ</option>
                  <?php endwhile; endif; ?>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label small fw-semibold">Số lượng</label>
                <input type="number" name="qty" value="1" min="1" max="50" class="form-control" required>
              </div>
              <div class="col-md-2">
                <button type="submit" class="btn btn-cafe w-100">Thêm</button>
              </div>
            </form>
          </div>

          <div class="card card-cafe p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h5 class="fw-bold mb-0">Danh Sách Món Trong Phiếu (<?= count($posList) ?> loại)</h5>
              <?php if (!empty($posList)): ?>
                <form method="POST" class="d-inline">
                  <?= csrfField() ?>
                  <input type="hidden" name="act" value="pos_clear_items">
                  <button type="submit" class="btn btn-sm btn-coffee-outline">Xóa hết</button>
                </form>
              <?php endif; ?>
            </div>
            <?php if (empty($posList)): ?>
              <div class="text-muted small py-3">Chưa có món nào trong phiếu. Chọn món bên trên và bấm <strong>Thêm</strong>.</div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead>
                    <tr>
                      <th>Tên món</th>
                      <th>Đơn giá</th>
                      <th>SL</th>
                      <th class="text-end">Thành tiền</th>
                      <th class="text-end">Xóa</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($posList as $item): ?>
                      <tr>
                        <td class="fw-semibold"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= number_format($item['price'], 0, ',', '.') ?>đ</td>
                        <td><?= (int)$item['qty'] ?></td>
                        <td class="text-end fw-bold price-text"><?= number_format($item['line'], 0, ',', '.') ?>đ</td>
                        <td class="text-end">
                          <form method="POST" class="d-inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="act" value="pos_remove_item">
                            <input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">&times;</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="col-lg-5">
          <div class="card card-cafe p-4">
            <h5 class="fw-bold mb-3">Lập Đơn Tại Quầy &amp; In Bill</h5>
            <div class="d-flex justify-content-between fw-bold fs-5 mb-3 pb-2 border-bottom">
              <span>Tổng tiền:</span>
              <span class="price-text"><?= number_format($posTotal, 0, ',', '.') ?>đ</span>
            </div>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="pos_checkout">
              <div class="mb-3">
                <label class="form-label small fw-semibold">Hình thức phục vụ</label>
                <select name="order_type" class="form-select">
                  <option value="DINE_IN">Tại quán</option>
                  <option value="TAKEAWAY">Mang đi</option>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Chọn bàn (nếu tại quán)</label>
                <select name="table_id" class="form-select">
                  <option value="">-- Không chọn bàn --</option>
                  <?php foreach ($posTables as $t): ?>
                    <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars(formatTableDisplayName($t), ENT_QUOTES, 'UTF-8') ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Phương thức thanh toán</label>
                <select name="payment_method" class="form-select">
                  <option value="CASH">Tiền mặt</option>
                  <option value="QR">Chuyển khoản QR</option>
                </select>
              </div>
              <button type="submit" class="btn btn-cafe w-100 py-2">Tạo đơn &amp; In bill</button>
            </form>
          </div>
        </div>
      </div>

    <?php elseif ($adminPage === 'categories'): ?>
      <div class="row g-4">
        <div class="col-lg-4">
          <div class="card card-cafe p-4">
            <h5 class="fw-bold mb-3">Thêm Danh Mục</h5>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="admin_add_category">
              <div class="mb-3"><label class="form-label small fw-semibold">Tên danh mục</label><input type="text" name="cat_name" class="form-control" required placeholder="VD: Trà Trái Cây"></div>
              <button type="submit" class="btn btn-cafe w-100">Thêm danh mục</button>
            </form>
          </div>
        </div>
        <div class="col-lg-8">
          <div class="card card-cafe p-4">
            <h5 class="fw-bold mb-3">Danh Sách Danh Mục</h5>
            <ul class="list-group list-group-flush">
              <?php if ($rc = $conn->query("SELECT * FROM categories ORDER BY name ASC")): while ($c = $rc->fetch_assoc()): ?>
                <li class="list-group-item d-flex justify-content-between"><span class="fw-semibold"><?= htmlspecialchars((string)$c['name']) ?></span><span class="text-muted small">#<?= (int)$c['id'] ?></span></li>
              <?php endwhile; endif; ?>
            </ul>
          </div>
        </div>
      </div>

    <?php elseif ($adminPage === 'products'):
      $prodsAdmin = [];
      if ($rpa = $conn->query("SELECT p.*, c.name AS cat_name FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.id DESC")) {
          while ($pa = $rpa->fetch_assoc()) $prodsAdmin[] = $pa;
      }
    ?>
      <div class="row g-4">
        <div class="col-lg-4">
          <div class="card card-cafe p-4">
            <h5 class="fw-bold mb-3">Thêm Món Mới</h5>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="admin_add_product">
              <div class="mb-3"><label class="form-label small fw-semibold">Tên món</label><input type="text" name="prod_name" class="form-control" required></div>
              <div class="mb-3"><label class="form-label small fw-semibold">Giá (đ)</label><input type="number" name="prod_price" class="form-control" min="1000" step="500" required></div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Danh mục</label>
                <select name="cat_id" class="form-select">
                  <option value="">-- Chọn danh mục --</option>
                  <?php if ($rc = $conn->query("SELECT * FROM categories ORDER BY name ASC")): while ($c = $rc->fetch_assoc()): ?>
                    <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars((string)$c['name']) ?></option>
                  <?php endwhile; endif; ?>
                </select>
              </div>
              <div class="mb-3"><label class="form-label small fw-semibold">Mô tả</label><textarea name="prod_desc" rows="2" class="form-control"></textarea></div>
              <button type="submit" class="btn btn-cafe w-100">Thêm món</button>
            </form>
          </div>
        </div>
        <div class="col-lg-8">
          <div class="card card-cafe p-4">
            <h5 class="fw-bold mb-3">Danh Sách Món (<?= count($prodsAdmin) ?>)</h5>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Tên món</th><th>Danh mục</th><th>Giá</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                <tbody>
                  <?php foreach ($prodsAdmin as $pa):
                    $stVal = strtoupper((string)($pa['status'] ?? 'AVAILABLE'));
                    $isStop = in_array($stVal, ['STOPPED', 'OUT_OF_STOCK', 'HIDDEN', 'INACTIVE'], true);
                  ?>
                    <tr>
                      <td class="fw-semibold"><?= htmlspecialchars((string)$pa['name']) ?></td>
                      <td><?= htmlspecialchars((string)($pa['cat_name'] ?? '')) ?></td>
                      <td class="fw-bold price-text"><?= number_format((float)$pa['price'], 0, ',', '.') ?>đ</td>
                      <td><span class="badge <?= $isStop ? 'bg-secondary' : 'bg-success' ?>"><?= $isStop ? 'Tạm ngừng' : 'Đang bán' ?></span></td>
                      <td class="text-end">
                        <div class="d-inline-flex gap-1 justify-content-end">
                          <?php if (in_array('status', $prodCols, true)): ?>
                            <form method="POST" class="d-inline">
                              <?= csrfField() ?>
                              <input type="hidden" name="act" value="admin_toggle_product">
                              <input type="hidden" name="product_id" value="<?= (int)$pa['id'] ?>">
                              <input type="hidden" name="status" value="<?= $isStop ? 'AVAILABLE' : 'STOPPED' ?>">
                              <button type="submit" class="btn btn-sm btn-coffee-outline"><?= $isStop ? 'Mở bán' : 'Tạm ngừng' ?></button>
                            </form>
                          <?php endif; ?>
                          <form method="POST" class="d-inline" onsubmit="return confirm('Xóa món này khỏi thực đơn?');">
                            <?= csrfField() ?>
                            <input type="hidden" name="act" value="admin_delete_product">
                            <input type="hidden" name="product_id" value="<?= (int)$pa['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger">Xóa</button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

    <?php elseif ($adminPage === 'tables'):
      $tablesAdmin = [];
      if ($rta = $conn->query("SELECT * FROM `tables` ORDER BY `id` ASC")) {
          while ($ta = $rta->fetch_assoc()) $tablesAdmin[] = $ta;
      }
      $suggestNum = 1;
      foreach ($tablesAdmin as $ta) {
          $n = extractTableNumber($ta);
          if ($n >= $suggestNum) $suggestNum = $n + 1;
      }
    ?>
      <div class="card card-cafe p-4 mb-4">
        <h5 class="fw-bold mb-3">Thêm Bàn Mới</h5>
        <form method="POST" class="row g-2 align-items-end">
          <?= csrfField() ?>
          <input type="hidden" name="act" value="admin_save_table">
          <div class="col-md-5">
            <label class="form-label small fw-semibold">Số bàn</label>
            <input type="number" name="table_name" min="1" value="<?= $suggestNum ?>" class="form-control" required>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Số chỗ</label>
            <input type="number" name="capacity" class="form-control" min="1" value="4">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Trạng thái</label>
            <select name="status" class="form-select">
              <option value="AVAILABLE">Trống</option>
              <option value="OCCUPIED">Đang sử dụng</option>
              <option value="RESERVED">Đã đặt trước</option>
              <option value="CLEANING">Đang dọn dẹp</option>
            </select>
          </div>
          <div class="col-md-2"><button type="submit" class="btn btn-cafe w-100">Thêm bàn</button></div>
        </form>
      </div>

      <div class="row g-3">
        <?php foreach ($tablesAdmin as $ta):
          $tst = strtoupper((string)($ta['status'] ?? 'AVAILABLE'));
          [$tLbl, $tBdg] = tableStatusMeta($tst);
          $tTitle = formatTableDisplayName($ta);
        ?>
          <div class="col-sm-6 col-lg-3">
            <div class="card card-cafe p-3 h-100 d-flex flex-column justify-content-between">
              <div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <span class="fw-bold fs-5"><?= htmlspecialchars($tTitle) ?></span>
                  <span class="badge <?= $tBdg ?>"><?= htmlspecialchars($tLbl) ?></span>
                </div>
                <div class="small text-muted mb-3">Sức chứa: <?= (int)($ta['capacity'] ?? 4) ?> chỗ</div>
              </div>
              <form method="POST" class="d-flex gap-1">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="admin_toggle_table">
                <input type="hidden" name="table_id" value="<?= (int)$ta['id'] ?>">
                <select name="status" class="form-select form-select-sm">
                  <option value="AVAILABLE" <?= $tst === 'AVAILABLE' ? 'selected' : '' ?>>Trống</option>
                  <option value="OCCUPIED" <?= in_array($tst, ['OCCUPIED','IN_USE'], true) ? 'selected' : '' ?>>Đang sử dụng</option>
                  <option value="RESERVED" <?= $tst === 'RESERVED' ? 'selected' : '' ?>>Đã đặt trước</option>
                  <option value="CLEANING" <?= $tst === 'CLEANING' ? 'selected' : '' ?>>Đang dọn dẹp</option>
                </select>
                <button type="submit" class="btn btn-sm btn-cafe">Đổi</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

    <?php elseif ($adminPage === 'inventory'):
      $ings = [];
      $stockCol = 'stock_qty';
      if ($conn->query("SHOW TABLES LIKE 'ingredients'")->num_rows > 0) {
          $iCols = getTableColumns($conn, 'ingredients');
          $stockCol = in_array('stock_quantity', $iCols, true) ? 'stock_quantity' : (in_array('stock_qty', $iCols, true) ? 'stock_qty' : 'quantity');
          if ($ri = $conn->query("SELECT * FROM `ingredients` ORDER BY `id` ASC")) {
              while ($r = $ri->fetch_assoc()) $ings[] = $r;
          }
      }
    ?>
      <div class="row g-4 mb-4">
        <div class="col-lg-6">
          <div class="card card-cafe p-4 h-100">
            <h5 class="fw-bold mb-3">Nhập / Xuất Kho (Quy Đổi kg/g, lít/ml)</h5>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="admin_stock_move">
              <div class="mb-2">
                <label class="form-label small fw-semibold">Nguyên liệu</label>
                <select name="ingredient_id" class="form-select" required>
                  <?php foreach ($ings as $ig): ?>
                    <option value="<?= (int)$ig['id'] ?>"><?= htmlspecialchars((string)$ig['name']) ?> (Tồn: <?= (float)($ig[$stockCol] ?? 0) ?> <?= htmlspecialchars((string)($ig['unit'] ?? 'g')) ?>)</option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="row g-2 mb-2">
                <div class="col-4">
                  <label class="form-label small fw-semibold">Loại</label>
                  <select name="move_type" class="form-select">
                    <option value="IMPORT">Nhập kho</option>
                    <option value="EXPORT">Xuất kho</option>
                  </select>
                </div>
                <div class="col-4">
                  <label class="form-label small fw-semibold">Số lượng</label>
                  <input type="number" name="quantity" step="0.01" min="0.01" class="form-control" required>
                </div>
                <div class="col-4">
                  <label class="form-label small fw-semibold">Đơn vị</label>
                  <select name="unit" class="form-select">
                    <option value="g">g</option>
                    <option value="kg">kg</option>
                    <option value="ml">ml</option>
                    <option value="lít">lít</option>
                  </select>
                </div>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Ghi chú</label>
                <input type="text" name="note" class="form-control" placeholder="Nhập/xuất kho...">
              </div>
              <button type="submit" class="btn btn-cafe w-100">Xác nhận phiếu kho</button>
            </form>
          </div>
        </div>
        <div class="col-lg-6">
          <div class="card card-cafe p-4 h-100">
            <h5 class="fw-bold mb-3">Thêm Nguyên Liệu Mới</h5>
            <form method="POST">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="admin_add_ingredient">
              <div class="mb-2"><label class="form-label small fw-semibold">Tên nguyên liệu</label><input type="text" name="ing_name" class="form-control" required placeholder="VD: Sữa tươi, Hạt Arabica..."></div>
              <div class="row g-2 mb-3">
                <div class="col-6"><label class="form-label small fw-semibold">Số lượng ban đầu</label><input type="number" name="ing_qty" step="0.01" value="10" class="form-control" required></div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Đơn vị</label>
                  <select name="ing_unit" class="form-select">
                    <option value="kg">kg</option>
                    <option value="g">g</option>
                    <option value="lít">lít</option>
                    <option value="ml">ml</option>
                  </select>
                </div>
              </div>
              <button type="submit" class="btn btn-cafe w-100">Thêm nguyên liệu</button>
            </form>
          </div>
        </div>
      </div>

      <div class="card card-cafe p-4">
        <h5 class="fw-bold mb-3">Danh Sách Tồn Kho</h5>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Nguyên liệu</th><th>Tồn kho</th><th>Đơn vị</th><th>Cập nhật</th></tr></thead>
            <tbody>
              <?php foreach ($ings as $ig): ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars((string)$ig['name']) ?></td>
                  <td class="fw-bold price-text"><?= number_format((float)($ig[$stockCol] ?? 0), 2, ',', '.') ?></td>
                  <td><?= htmlspecialchars((string)($ig['unit'] ?? '')) ?></td>
                  <td class="small text-muted"><?= htmlspecialchars((string)($ig['updated_at'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    </body></html>
    <?php
    exit;
}

// Trang thực đơn & đặt hàng khách hàng
$cats = [];
if ($rc = $conn->query("SELECT * FROM categories ORDER BY name ASC")) {
    while ($c = $rc->fetch_assoc()) $cats[] = $c;
}

$selectedCat = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$searchKw = trim((string)($_GET['q'] ?? ''));

$whereParts = ["({$availSql})"];
if ($selectedCat > 0) {
    $whereParts[] = "p.category_id = " . $selectedCat;
}
if ($searchKw !== '') {
    $safeKw = $conn->real_escape_string($searchKw);
    $whereParts[] = "p.name LIKE '%{$safeKw}%'";
}
$whereSql = implode(' AND ', $whereParts);

$products = [];
$rp = $conn->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE {$whereSql}
    ORDER BY p.id ASC
");
if ($rp) {
    while ($p = $rp->fetch_assoc()) {
        $products[] = $p;
    }
}

$tables = [];
if ($rt = $conn->query("SELECT * FROM tables ORDER BY id ASC")) {
    while ($t = $rt->fetch_assoc()) {
        $tables[] = $t;
    }
}

$cartItems = [];
$cartSubtotal = 0.0;
if (!empty($_SESSION['cart'])) {
    $cids = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), fn($v) => $v > 0));
    if (!empty($cids)) {
        $ph = implode(',', array_fill(0, count($cids), '?'));
        $tp = str_repeat('i', count($cids));
        $st = $conn->prepare("SELECT id, name, price FROM products WHERE id IN ($ph)");
        if ($st) {
            $st->bind_param($tp, ...$cids);
            $st->execute();
            $rs = $st->get_result();
            while ($row = $rs->fetch_assoc()) {
                $pid = (int)$row['id'];
                $qty = max(0, (int)($_SESSION['cart'][$pid] ?? 0));
                if ($qty > 0) {
                    $line = (float)$row['price'] * $qty;
                    $cartSubtotal += $line;
                    $cartItems[] = [
                        'id'    => $pid,
                        'name'  => (string)$row['name'],
                        'price' => (float)$row['price'],
                        'qty'   => $qty,
                        'line'  => $line,
                    ];
                }
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="hero-banner mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
  <div>
    <h3 class="fw-bold mb-1">Thực Đơn &amp; Đặt Món Tại Quán</h3>
    <p class="mb-0 opacity-75 small">Chọn danh mục, tìm món yêu thích, thanh toán QR hoặc tiền mặt nhanh chóng.</p>
  </div>
  <span class="badge badge-caramel px-3 py-2 rounded-pill"><?= count($products) ?> món sẵn sàng</span>
</div>

<div class="card card-cafe p-3 mb-4">
  <form method="GET" class="row g-2 align-items-center">
    <div class="col-md-4">
      <select name="cat" class="form-select">
        <option value="0">-- Tất cả danh mục --</option>
        <?php foreach ($cats as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= $selectedCat === (int)$c['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars((string)$c['name'], ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-5">
      <input type="text" name="q" class="form-control" placeholder="Tìm tên món..." value="<?= htmlspecialchars($searchKw, ENT_QUOTES, 'UTF-8') ?>">
    </div>
    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-cafe flex-grow-1">Lọc món</button>
      <a href="./index.php" class="btn btn-coffee-outline">Reset</a>
    </div>
  </form>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="row g-3">
      <?php if (empty($products)): ?>
        <div class="col-12">
          <div class="card card-cafe p-5 text-center text-muted">Không tìm thấy món phù hợp.</div>
        </div>
      <?php else: foreach ($products as $p): ?>
        <div class="col-sm-6 col-md-4">
          <div class="card card-cafe h-100 p-3 d-flex flex-column justify-content-between">
            <div>
              <?php if (!empty($p['category_name'])): ?>
                <div class="small text-muted mb-1"><?= htmlspecialchars((string)$p['category_name'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
              <div class="fw-bold fs-6"><?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?></div>
              <div class="price-text fw-bold my-1"><?= number_format((float)$p['price'], 0, ',', '.') ?>đ</div>
              <p class="small text-muted mb-3"><?= htmlspecialchars((string)($p['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <form method="POST" class="d-flex gap-2">
              <?= csrfField() ?>
              <input type="hidden" name="act" value="add">
              <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
              <input type="number" name="qty" value="1" min="1" max="50" class="form-control form-control-sm" style="width:62px;">
              <button type="submit" class="btn btn-sm btn-cafe flex-grow-1">Thêm vào giỏ</button>
            </form>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <div class="col-lg-4" id="cart-box">
    <div class="card card-cafe p-4 sticky-top" style="top:84px;">
      <h5 class="fw-bold mb-3">Giỏ hàng &amp; Đặt món</h5>
      <?php if (empty($cartItems)): ?>
        <p class="text-muted small mb-0">Chưa có món nào trong giỏ hàng.</p>
      <?php else: ?>
        <?php foreach ($cartItems as $ci): ?>
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom small">
            <div>
              <div class="fw-semibold"><?= htmlspecialchars($ci['name'], ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-muted"><?= number_format($ci['price'], 0, ',', '.') ?>đ x <?= $ci['qty'] ?></div>
            </div>
            <div class="d-flex align-items-center gap-1">
              <form method="POST" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="update_qty">
                <input type="hidden" name="product_id" value="<?= $ci['id'] ?>">
                <input type="hidden" name="qty" value="<?= $ci['qty'] - 1 ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2">-</button>
              </form>
              <span class="px-1 fw-semibold"><?= $ci['qty'] ?></span>
              <form method="POST" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="update_qty">
                <input type="hidden" name="product_id" value="<?= $ci['id'] ?>">
                <input type="hidden" name="qty" value="<?= $ci['qty'] + 1 ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2">+</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>

        <div class="d-flex justify-content-between fw-bold fs-5 my-3">
          <span>Tạm tính:</span>
          <span class="price-text"><?= number_format($cartSubtotal, 0, ',', '.') ?>đ</span>
        </div>

        <form method="POST" action="./index.php">
          <?= csrfField() ?>
          <input type="hidden" name="act" value="checkout">
          <div class="mb-2">
            <label class="form-label small fw-semibold">Hình thức phục vụ</label>
            <select name="order_type" class="form-select form-select-sm">
              <option value="DINE_IN">Tại quán</option>
              <option value="TAKEAWAY">Mang đi</option>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Chọn bàn</label>
            <select name="table_id" class="form-select form-select-sm">
              <option value="">-- Chọn bàn --</option>
              <?php foreach ($tables as $t): ?>
                <option value="<?= (int)$t['id'] ?>"><?= htmlspecialchars(formatTableDisplayName($t), ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Phương thức thanh toán</label>
            <select name="payment_method" class="form-select form-select-sm">
              <option value="QR">Chuyển khoản QR</option>
              <option value="CASH">Tiền mặt</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Ghi chú</label>
            <input type="text" name="note" class="form-control form-control-sm" placeholder="Ít đá, ít ngọt...">
          </div>
          <button type="submit" class="btn btn-cafe w-100 py-2 mb-2">Xác nhận đơn hàng</button>
        </form>

        <form method="POST">
          <?= csrfField() ?>
          <input type="hidden" name="act" value="clear_cart">
          <button type="submit" class="btn btn-sm btn-coffee-outline w-100">Xóa giỏ hàng</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>