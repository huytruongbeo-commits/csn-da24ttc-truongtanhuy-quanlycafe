<?php

if (!function_exists('tableExists')) {
    function tableExists(mysqli $conn, string $table): bool {
        $safe = $conn->real_escape_string($table);
        $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
        return ($res && $res->num_rows > 0);
    }
}

if (!function_exists('getTableCols')) {
    function getTableCols(mysqli $conn, string $table): array {
        static $cache = [];
        if (isset($cache[$table])) {
            return $cache[$table];
        }
        $cols = [];
        if (tableExists($conn, $table)) {
            $res = $conn->query("SHOW COLUMNS FROM `{$table}`");
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    if (!empty($r['Field'])) {
                        $cols[] = (string)$r['Field'];
                    }
                }
            }
        }
        $cache[$table] = $cols;
        return $cols;
    }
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
            default                     => ['Chờ xác nhận', 'bg-secondary text-white'],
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

if (!function_exists('deductInventoryForOrder')) {
    function deductInventoryForOrder(mysqli $conn, int $orderId, ?int $actorId = null): void {
        $oCols = getTableCols($conn, 'orders');
        if (!in_array('inventory_deducted', $oCols, true)) {
            return;
        }
        $st = $conn->prepare("SELECT `inventory_deducted` FROM `orders` WHERE `id` = ? FOR UPDATE");
        $st->bind_param("i", $orderId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        if (!$row || (int)$row['inventory_deducted'] === 1) {
            return;
        }

        $recipeTable = tableExists($conn, 'product_recipes') ? 'product_recipes' : (tableExists($conn, 'recipes') ? 'recipes' : '');
        if ($recipeTable === '' || !tableExists($conn, 'order_details') || !tableExists($conn, 'ingredients')) {
            $conn->query("UPDATE `orders` SET `inventory_deducted` = 1 WHERE `id` = {$orderId}");
            return;
        }

        $rCols = getTableCols($conn, $recipeTable);
        $reqCol = in_array('quantity_required', $rCols, true)
            ? 'quantity_required'
            : (in_array('quantity', $rCols, true) ? 'quantity' : 'amount');

        $ingCols = getTableCols($conn, 'ingredients');
        $stockCol = in_array('stock_quantity', $ingCols, true)
            ? 'stock_quantity'
            : (in_array('quantity', $ingCols, true) ? 'quantity' : 'stock');

        $sql = "
            SELECT od.product_id,
                   SUM(COALESCE(od.quantity, 1)) AS total_qty,
                   r.ingredient_id,
                   r.`{$reqCol}` AS req_qty
            FROM `order_details` od
            INNER JOIN `{$recipeTable}` r ON r.product_id = od.product_id
            WHERE od.order_id = ?
            GROUP BY od.product_id, r.ingredient_id, r.`{$reqCol}`
        ";
        $q = $conn->prepare($sql);
        if ($q) {
            $q->bind_param("i", $orderId);
            $q->execute();
            $res = $q->get_result();
            while ($item = $res->fetch_assoc()) {
                $ingId = (int)$item['ingredient_id'];
                $useQty = (float)$item['total_qty'] * (float)$item['req_qty'];
                if ($ingId > 0 && $useQty > 0) {
                    $u = $conn->prepare("UPDATE `ingredients` SET `{$stockCol}` = GREATEST(0, `{$stockCol}` - ?) WHERE `id` = ?");
                    $u->bind_param("di", $useQty, $ingId);
                    $u->execute();

                    if (tableExists($conn, 'inventory_transactions')) {
                        $note = "Xuất tự động theo đơn #{$orderId}";
                        $ins = $conn->prepare("INSERT INTO `inventory_transactions` (`ingredient_id`, `type`, `quantity`, `note`, `order_id`, `created_by`) VALUES (?, 'ORDER_DEDUCT', ?, ?, ?, ?)");
                        if ($ins) {
                            $ins->bind_param("idsii", $ingId, $useQty, $note, $orderId, $actorId);
                            $ins->execute();
                        }
                    }
                }
            }
        }

        $updFlag = $conn->prepare("UPDATE `orders` SET `inventory_deducted` = 1 WHERE `id` = ?");
        $updFlag->bind_param("i", $orderId);
        $updFlag->execute();
    }
}

if (!function_exists('restoreInventoryForOrder')) {
    function restoreInventoryForOrder(mysqli $conn, int $orderId, ?int $actorId = null): void {
        $oCols = getTableCols($conn, 'orders');
        if (!in_array('inventory_deducted', $oCols, true)) {
            return;
        }
        $st = $conn->prepare("SELECT `inventory_deducted` FROM `orders` WHERE `id` = ? FOR UPDATE");
        $st->bind_param("i", $orderId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        if (!$row || (int)$row['inventory_deducted'] !== 1) {
            return;
        }

        $ingCols = getTableCols($conn, 'ingredients');
        $stockCol = in_array('stock_quantity', $ingCols, true)
            ? 'stock_quantity'
            : (in_array('quantity', $ingCols, true) ? 'quantity' : 'stock');

        if (tableExists($conn, 'inventory_transactions')) {
            $q = $conn->prepare("SELECT `ingredient_id`, SUM(`quantity`) AS qty FROM `inventory_transactions` WHERE `order_id` = ? AND `type` = 'ORDER_DEDUCT' GROUP BY `ingredient_id`");
            $q->bind_param("i", $orderId);
            $q->execute();
            $res = $q->get_result();
            while ($r = $res->fetch_assoc()) {
                $ingId = (int)$r['ingredient_id'];
                $qty   = (float)$r['qty'];
                if ($ingId > 0 && $qty > 0) {
                    $u = $conn->prepare("UPDATE `ingredients` SET `{$stockCol}` = `{$stockCol}` + ? WHERE `id` = ?");
                    $u->bind_param("di", $qty, $ingId);
                    $u->execute();

                    $note = "Hoàn kho do hủy đơn #{$orderId}";
                    $ins = $conn->prepare("INSERT INTO `inventory_transactions` (`ingredient_id`, `type`, `quantity`, `note`, `order_id`, `created_by`) VALUES (?, 'ORDER_RESTORE', ?, ?, ?, ?)");
                    if ($ins) {
                        $ins->bind_param("idsii", $ingId, $qty, $note, $orderId, $actorId);
                        $ins->execute();
                    }
                }
            }
        }

        $updFlag = $conn->prepare("UPDATE `orders` SET `inventory_deducted` = 0 WHERE `id` = ?");
        $updFlag->bind_param("i", $orderId);
        $updFlag->execute();
    }
}