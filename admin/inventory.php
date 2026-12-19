<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

function invCols(mysqli $conn, string $table): array {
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

$conn->query("
    CREATE TABLE IF NOT EXISTS ingredients (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        unit VARCHAR(30) NOT NULL DEFAULT 'g',
        stock_qty DECIMAL(10,2) NOT NULL DEFAULT 0,
        min_stock DECIMAL(10,2) NOT NULL DEFAULT 500,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS inventory_transactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ingredient_id INT NOT NULL,
        tx_type ENUM('IMPORT','EXPORT') NOT NULL,
        qty DECIMAL(10,2) NOT NULL,
        note VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ing (ingredient_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$conn->query("
    CREATE TABLE IF NOT EXISTS product_recipes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        product_id INT NOT NULL,
        ingredient_id INT NOT NULL,
        qty_per_cup DECIMAL(10,3) NOT NULL DEFAULT 0.02,
        UNIQUE KEY uniq_prod_ing (product_id, ingredient_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$ingCols = invCols($conn, 'ingredients');
$stockCol = in_array('stock_qty', $ingCols, true)
    ? 'stock_qty'
    : (in_array('quantity', $ingCols, true)
        ? 'quantity'
        : (in_array('stock', $ingCols, true) ? 'stock' : ''));

$minCol = in_array('min_stock', $ingCols, true)
    ? 'min_stock'
    : (in_array('min_qty', $ingCols, true)
        ? 'min_qty'
        : (in_array('warning_qty', $ingCols, true) ? 'warning_qty' : ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $_SESSION['flash_err'] = "Phiên gửi biểu mẫu không hợp lệ (CSRF).";
        header("Location: /cafe_quan_ly/admin/inventory.php");
        exit;
    }

    $act = (string)($_POST['act'] ?? '');

    if ($act === 'add_ingredient') {
        $name = trim((string)($_POST['name'] ?? ''));
        $unit = trim((string)($_POST['unit'] ?? 'g'));
        $stock = max(0, (float)($_POST['stock_qty'] ?? 0));
        $minStock = max(0, (float)($_POST['min_stock'] ?? 500));

        if ($name !== '') {
            $cols = ['name'];
            $types = 's';
            $vals = [$name];

            if (in_array('unit', $ingCols, true)) {
                $cols[] = 'unit';
                $types .= 's';
                $vals[] = $unit;
            }
            if ($stockCol !== '') {
                $cols[] = $stockCol;
                $types .= 'd';
                $vals[] = $stock;
            }
            if ($minCol !== '') {
                $cols[] = $minCol;
                $types .= 'd';
                $vals[] = $minStock;
            }

            $colSql = implode(', ', array_map(fn($c) => "`{$c}`", $cols));
            $phSql = implode(', ', array_fill(0, count($cols), '?'));
            $st = $conn->prepare("INSERT INTO `ingredients` ({$colSql}) VALUES ({$phSql})");
            if ($st) {
                $st->bind_param($types, ...$vals);
                $st->execute();
                $_SESSION['flash_msg'] = "Đã thêm nguyên liệu: {$name}.";
            }
        }
        header("Location: /cafe_quan_ly/admin/inventory.php");
        exit;
    }

    if ($act === 'stock_tx') {
        $ingId = (int)($_POST['ingredient_id'] ?? 0);
        $txType = strtoupper((string)($_POST['tx_type'] ?? 'IMPORT')) === 'EXPORT' ? 'EXPORT' : 'IMPORT';
        $qty = (float)($_POST['qty'] ?? 0);
        $note = trim((string)($_POST['note'] ?? ''));

        if ($ingId > 0 && $qty > 0 && $stockCol !== '') {
            $conn->begin_transaction();
            try {
                $qStmt = $conn->prepare("SELECT `{$stockCol}` AS cur_stock, name FROM `ingredients` WHERE id = ? FOR UPDATE");
                if (!$qStmt) {
                    throw new Exception("Không tìm thấy nguyên liệu.");
                }
                $qStmt->bind_param("i", $ingId);
                $qStmt->execute();
                $row = $qStmt->get_result()->fetch_assoc();
                if (!$row) {
                    throw new Exception("Nguyên liệu không tồn tại.");
                }
                $curStock = (float)($row['cur_stock'] ?? 0);
                $nextStock = $txType === 'IMPORT' ? ($curStock + $qty) : ($curStock - $qty);
                if ($nextStock < 0) {
                    throw new Exception("Tồn kho không đủ để xuất {$qty} ({$row['name']} hiện còn {$curStock}).");
                }

                $uStmt = $conn->prepare("UPDATE `ingredients` SET `{$stockCol}` = ? WHERE id = ?");
                $uStmt->bind_param("di", $nextStock, $ingId);
                $uStmt->execute();

                $lStmt = $conn->prepare("INSERT INTO inventory_transactions (ingredient_id, tx_type, qty, note) VALUES (?, ?, ?, ?)");
                if ($lStmt) {
                    $lStmt->bind_param("isds", $ingId, $txType, $qty, $note);
                    $lStmt->execute();
                }

                $conn->commit();
                $_SESSION['flash_msg'] = ($txType === 'IMPORT' ? "Nhập kho" : "Xuất kho") . " thành công ({$row['name']}).";
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['flash_err'] = $e->getMessage();
            }
        }
        header("Location: /cafe_quan_ly/admin/inventory.php");
        exit;
    }

    if ($act === 'save_recipe') {
        $prodId = (int)($_POST['product_id'] ?? 0);
        $ingId = (int)($_POST['ingredient_id'] ?? 0);
        $qtyCup = max(0.001, (float)($_POST['qty_per_cup'] ?? 0.02));
        if ($prodId > 0 && $ingId > 0) {
            $rSt = $conn->prepare("
                INSERT INTO product_recipes (product_id, ingredient_id, qty_per_cup)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE qty_per_cup = VALUES(qty_per_cup)
            ");
            if ($rSt) {
                $rSt->bind_param("iid", $prodId, $ingId, $qtyCup);
                $rSt->execute();
                $_SESSION['flash_msg'] = "Đã lưu định lượng công thức món.";
            }
        }
        header("Location: /cafe_quan_ly/admin/inventory.php");
        exit;
    }
}

$ingredients = [];
$rIng = $conn->query("SELECT * FROM ingredients ORDER BY name ASC");
if ($rIng) {
    $ingredients = $rIng->fetch_all(MYSQLI_ASSOC);
}

$products = [];
$rPr = $conn->query("SELECT id, name FROM products ORDER BY name ASC");
if ($rPr) {
    $products = $rPr->fetch_all(MYSQLI_ASSOC);
}

$recipes = [];
$rRec = $conn->query("
    SELECT pr.id, pr.qty_per_cup, p.name AS product_name, i.name AS ingredient_name, COALESCE(i.unit, 'g') AS unit
    FROM product_recipes pr
    JOIN products p ON pr.product_id = p.id
    JOIN ingredients i ON pr.ingredient_id = i.id
    ORDER BY p.name ASC
");
if ($rRec) {
    $recipes = $rRec->fetch_all(MYSQLI_ASSOC);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-0">Quản Lý Nguyên Liệu &amp; Kho</h4>
    <small class="text-muted">Nhập/xuất kho, cảnh báo nguyên liệu sắp hết và định lượng công thức món</small>
  </div>
  <div class="d-flex gap-2">
    <a href="/cafe_quan_ly/admin/pos.php" class="btn btn-sm btn-cafe">Bán hàng POS</a>
    <a href="/cafe_quan_ly/admin/index.php" class="btn btn-sm btn-coffee-outline">Dashboard &amp; Đơn</a>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3">Danh sách tồn kho nguyên liệu</h5>
      <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0">
          <thead>
            <tr>
              <th>Nguyên liệu</th>
              <th>Tồn kho</th>
              <th>Ngưỡng cảnh báo</th>
              <th>Trạng thái</th>
              <th>Nhập / Xuất nhanh</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($ingredients as $ing): ?>
              <?php
                $cur = (float)($ing[$stockCol] ?? ($ing['stock_qty'] ?? ($ing['quantity'] ?? ($ing['stock'] ?? 0))));
                $minS = (float)($ing[$minCol] ?? ($ing['min_stock'] ?? ($ing['min_qty'] ?? ($ing['warning_qty'] ?? 0))));
                $unitLabel = (string)($ing['unit'] ?? 'g');
                $lowStock = ($minS > 0 && $cur <= $minS);
              ?>
              <tr>
                <td class="fw-semibold"><?= htmlspecialchars((string)$ing['name']) ?></td>
                <td class="fw-bold"><?= number_format($cur, 2) ?> <?= htmlspecialchars($unitLabel) ?></td>
                <td><?= number_format($minS, 2) ?> <?= htmlspecialchars($unitLabel) ?></td>
                <td>
                  <?php if ($lowStock): ?>
                    <span class="badge text-bg-danger">Sắp hết</span>
                  <?php else: ?>
                    <span class="badge text-bg-success">Đủ dùng</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="POST" class="d-flex flex-wrap gap-1">
                    <?= csrfField() ?>
                    <input type="hidden" name="act" value="stock_tx">
                    <input type="hidden" name="ingredient_id" value="<?= (int)$ing['id'] ?>">
                    <select name="tx_type" class="form-select form-select-sm" style="width:92px;">
                      <option value="IMPORT">Nhập</option>
                      <option value="EXPORT">Xuất</option>
                    </select>
                    <input type="number" name="qty" step="0.1" min="0.1" placeholder="SL" class="form-control form-control-sm" style="width:76px;" required>
                    <input type="text" name="note" placeholder="Ghi chú" class="form-control form-control-sm" style="width:110px;">
                    <button type="submit" class="btn btn-sm btn-cafe">OK</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-4 d-flex flex-column gap-3">
    <div class="card card-cafe p-3">
      <h6 class="fw-bold mb-3">Thêm nguyên liệu mới</h6>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="act" value="add_ingredient">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Tên nguyên liệu</label>
          <input type="text" name="name" class="form-control form-control-sm" required placeholder="VD: Bột Matcha Nhật">
        </div>
        <div class="row g-2 mb-2">
          <div class="col-4">
            <label class="form-label small fw-semibold">Đơn vị</label>
            <input type="text" name="unit" class="form-control form-control-sm" value="g">
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold">Tồn đầu</label>
            <input type="number" name="stock_qty" step="0.1" min="0" class="form-control form-control-sm" value="10">
          </div>
          <div class="col-4">
            <label class="form-label small fw-semibold">Cảnh báo</label>
            <input type="number" name="min_stock" step="0.1" min="0" class="form-control form-control-sm" value="3">
          </div>
        </div>
        <button type="submit" class="btn btn-sm btn-cafe w-100">Thêm nguyên liệu</button>
      </form>
    </div>

    <div class="card card-cafe p-3">
      <h6 class="fw-bold mb-3">Gán công thức món</h6>
      <form method="POST">
        <?= csrfField() ?>
        <input type="hidden" name="act" value="save_recipe">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Món / Đồ uống</label>
          <select name="product_id" class="form-select form-select-sm" required>
            <?php foreach ($products as $pr): ?>
              <option value="<?= (int)$pr['id'] ?>"><?= htmlspecialchars((string)$pr['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Nguyên liệu</label>
          <select name="ingredient_id" class="form-select form-select-sm" required>
            <?php foreach ($ingredients as $ig): ?>
              <option value="<?= (int)$ig['id'] ?>"><?= htmlspecialchars((string)$ig['name']) ?> (<?= htmlspecialchars((string)($ig['unit'] ?? 'g')) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Định lượng / 1 phần</label>
          <input type="number" name="qty_per_cup" step="0.001" min="0.001" class="form-control form-control-sm" value="0.025" required>
        </div>
        <button type="submit" class="btn btn-sm btn-coffee-outline w-100">Lưu công thức</button>
      </form>
    </div>
  </div>
</div>

<div class="card card-cafe p-3">
  <h6 class="fw-bold mb-2">Công thức món đã thiết lập</h6>
  <?php if (empty($recipes)): ?>
    <div class="text-muted small">Chưa có định lượng công thức nào được gán.</div>
  <?php else: ?>
    <ul class="list-unstyled small mb-0">
      <?php foreach ($recipes as $rc): ?>
        <li class="mb-1">- <b><?= htmlspecialchars((string)$rc['product_name']) ?></b>: dùng <b><?= number_format((float)$rc['qty_per_cup'], 3) ?> <?= htmlspecialchars((string)$rc['unit']) ?></b> <?= htmlspecialchars((string)$rc['ingredient_name']) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>