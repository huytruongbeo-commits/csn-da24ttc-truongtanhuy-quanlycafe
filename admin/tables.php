<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    if ($act === 'create') {
        $areaId = (int)($_POST['area_id'] ?? 0);
        $code = trim($_POST['table_code'] ?? '');
        $name = trim($_POST['table_name'] ?? '');
        $status = $_POST['status'] ?? 'AVAILABLE';
        $allowedStatus = ['AVAILABLE', 'OCCUPIED', 'RESERVED'];
        if (!in_array($status, $allowedStatus, true)) {
            $status = 'AVAILABLE';
        }

        if ($areaId <= 0 || $code === '' || $name === '') {
            $_SESSION['flash_err'] = "Vui lòng chọn khu vực, nhập mã bàn và tên bàn.";
        } else {
            $stmt = $conn->prepare("INSERT INTO tables (area_id, table_code, table_name, status) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $areaId, $code, $name, $status);
            $stmt->execute();
            $_SESSION['flash_msg'] = "Đã thêm bàn mới thành công.";
        }
        header("Location: /cafe_quan_ly/admin/tables.php");
        exit;
    }

    if ($act === 'update_status') {
        $id = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'AVAILABLE';
        $allowedStatus = ['AVAILABLE', 'OCCUPIED', 'RESERVED'];
        if ($id > 0 && in_array($status, $allowedStatus, true)) {
            $stmt = $conn->prepare("UPDATE tables SET status = ? WHERE id = ?");
            $stmt->bind_param("si", $status, $id);
            $stmt->execute();
            $_SESSION['flash_msg'] = "Đã cập nhật trạng thái bàn.";
        }
        header("Location: /cafe_quan_ly/admin/tables.php");
        exit;
    }
}

$areas = [];
$resArea = $conn->query("SELECT * FROM areas ORDER BY name ASC");
if ($resArea) {
    $areas = $resArea->fetch_all(MYSQLI_ASSOC);
}

$tables = [];
$resTbl = $conn->query("SELECT t.*, a.name AS area_name FROM tables t LEFT JOIN areas a ON t.area_id = a.id ORDER BY a.name, t.table_code");
if ($resTbl) {
    $tables = $resTbl->fetch_all(MYSQLI_ASSOC);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <h4 class="fw-bold mb-0">Quản lý Bàn phục vụ (Tables)</h4>
  <div class="d-flex gap-2">
    <a href="/cafe_quan_ly/admin/index.php" class="btn btn-sm btn-outline-dark">← Đơn hàng</a>
    <a href="/cafe_quan_ly/admin/products.php" class="btn btn-sm btn-outline-dark">Quản lý Món</a>
    <a href="/cafe_quan_ly/index.php" class="btn btn-sm btn-cafe">Trang Menu</a>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3">Thêm bàn mới</h5>
      <form method="POST">
        <input type="hidden" name="act" value="create">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Khu vực</label>
          <select name="area_id" class="form-select form-select-sm" required>
            <option value="">-- Chọn khu vực --</option>
            <?php foreach ($areas as $a): ?>
              <option value="<?= (int)$a['id'] ?>"><?= htmlspecialchars($a['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Mã bàn</label>
          <input type="text" name="table_code" class="form-control form-control-sm" placeholder="VD: B01" required>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Tên bàn</label>
          <input type="text" name="table_name" class="form-control form-control-sm" placeholder="VD: Bàn cửa sổ 1" required>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Trạng thái ban đầu</label>
          <select name="status" class="form-select form-select-sm">
            <option value="AVAILABLE">AVAILABLE (Trống)</option>
            <option value="OCCUPIED">OCCUPIED (Đang phục vụ)</option>
            <option value="RESERVED">RESERVED (Đã đặt)</option>
          </select>
        </div>
        <button type="submit" class="btn btn-cafe w-100">Lưu bàn mới</button>
      </form>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3">Danh sách bàn</h5>
      <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Khu vực</th>
              <th>Mã bàn</th>
              <th>Tên bàn</th>
              <th>Trạng thái</th>
              <th>Cập nhật</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($tables)): ?>
              <tr><td colspan="5" class="text-center text-muted">Chưa có bàn nào.</td></tr>
            <?php endif; ?>
            <?php foreach ($tables as $t): ?>
              <tr>
                <td><?= htmlspecialchars($t['area_name'] ?? 'Chưa rõ') ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($t['table_code'] ?? '') ?></td>
                <td><?= htmlspecialchars($t['table_name'] ?? '') ?></td>
                <td><span class="badge text-bg-secondary"><?= htmlspecialchars($t['status'] ?? '') ?></span></td>
                <td>
                  <form method="POST" class="d-flex gap-1">
                    <input type="hidden" name="act" value="update_status">
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <select name="status" class="form-select form-select-sm" style="width:140px;">
                      <?php foreach (['AVAILABLE', 'OCCUPIED', 'RESERVED'] as $st): ?>
                        <option value="<?= $st ?>" <?= ($t['status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option>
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
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>