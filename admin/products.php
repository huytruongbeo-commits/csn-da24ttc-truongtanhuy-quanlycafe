<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    if ($act === 'create') {
        $name = trim($_POST['name'] ?? '');
        $catId = (int)($_POST['category_id'] ?? 0);
        $price = (float)($_POST['price'] ?? 0);
        $desc = trim($_POST['description'] ?? '');
        $avail = isset($_POST['is_available']) ? 1 : 0;

        if ($name === '' || $catId <= 0 || $price <= 0) {
            $_SESSION['flash_err'] = "Vui lòng nhập tên món, chọn danh mục và nhập giá lớn hơn 0.";
        } else {
            $stmt = $conn->prepare("INSERT INTO products (name, category_id, price, description, is_available) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sidsi", $name, $catId, $price, $desc, $avail);
            $stmt->execute();
            $_SESSION['flash_msg'] = "Đã thêm món mới thành công.";
        }
        header("Location: /cafe_quan_ly/admin/products.php");
        exit;
    }

    if ($act === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $conn->prepare("UPDATE products SET is_available = IF(is_available = 1, 0, 1) WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $_SESSION['flash_msg'] = "Đã cập nhật trạng thái bán của món.";
        }
        header("Location: /cafe_quan_ly/admin/products.php");
        exit;
    }

    if ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $_SESSION['flash_msg'] = "Đã xóa món thành công.";
            } else {
                $_SESSION['flash_err'] = "Không thể xóa món đã có trong đơn hàng.";
            }
        }
        header("Location: /cafe_quan_ly/admin/products.php");
        exit;
    }
}

$categories = [];
$resCat = $conn->query("SELECT * FROM categories ORDER BY name ASC");
if ($resCat) {
    $categories = $resCat->fetch_all(MYSQLI_ASSOC);
}

$products = [];
$resProd = $conn->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON p.category_id = c.id ORDER BY p.id DESC");
if ($resProd) {
    $products = $resProd->fetch_all(MYSQLI_ASSOC);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <h4 class="fw-bold mb-0">Quản lý Thực đơn (Products)</h4>
  <div class="d-flex gap-2">
    <a href="/cafe_quan_ly/admin/index.php" class="btn btn-sm btn-outline-dark">← Đơn hàng</a>
    <a href="/cafe_quan_ly/admin/tables.php" class="btn btn-sm btn-outline-dark">Quản lý Bàn</a>
    <a href="/cafe_quan_ly/index.php" class="btn btn-sm btn-cafe">Trang Menu</a>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3">Thêm món mới</h5>
      <form method="POST">
        <input type="hidden" name="act" value="create">
        <div class="mb-2">
          <label class="form-label small fw-semibold">Tên món</label>
          <input type="text" name="name" class="form-control form-control-sm" required>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Danh mục</label>
          <select name="category_id" class="form-select form-select-sm" required>
            <option value="">-- Chọn danh mục --</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Giá bán (VNĐ)</label>
          <input type="number" name="price" class="form-control form-control-sm" min="1000" step="500" required>
        </div>
        <div class="mb-2">
          <label class="form-label small fw-semibold">Mô tả</label>
          <textarea name="description" class="form-control form-control-sm" rows="2"></textarea>
        </div>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="is_available" id="is_available" checked>
          <label class="form-check-label small" for="is_available">Đang mở bán</label>
        </div>
        <button type="submit" class="btn btn-cafe w-100">Lưu món mới</button>
      </form>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3">Danh sách món hiện có</h5>
      <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Tên món</th>
              <th>Danh mục</th>
              <th>Giá</th>
              <th>Trạng thái</th>
              <th>Thao tác</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($products)): ?>
              <tr><td colspan="5" class="text-center text-muted">Chưa có món nào.</td></tr>
            <?php endif; ?>
            <?php foreach ($products as $p): ?>
              <tr>
                <td class="fw-semibold"><?= htmlspecialchars($p['name']) ?></td>
                <td><?= htmlspecialchars($p['category_name'] ?? 'Khác') ?></td>
                <td class="price-text fw-bold"><?= number_format((float)$p['price'], 0, ',', '.') ?>đ</td>
                <td>
                  <?php if ((int)($p['is_available'] ?? 1) === 1): ?>
                    <span class="badge text-bg-success">Đang bán</span>
                  <?php else: ?>
                    <span class="badge text-bg-secondary">Tạm ngưng</span>
                  <?php endif; ?>
                </td>
                <td class="d-flex gap-1">
                  <form method="POST" class="d-inline">
                    <input type="hidden" name="act" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-primary">Đổi TT</button>
                  </form>
                  <form method="POST" class="d-inline" onsubmit="return confirm('Xóa món này?');">
                    <input type="hidden" name="act" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger">Xóa</button>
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