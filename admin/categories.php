<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    if ($act === 'create') {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            $_SESSION['flash_err'] = "Vui lòng nhập tên danh mục.";
        } else {
            $stmt = $conn->prepare("INSERT INTO categories (name) VALUES (?)");
            $stmt->bind_param("s", $name);
            if ($stmt->execute()) {
                $_SESSION['flash_msg'] = "Đã thêm danh mục mới.";
            } else {
                $_SESSION['flash_err'] = "Không thể thêm danh mục (có thể đã tồn tại).";
            }
        }
        header("Location: /cafe_quan_ly/admin/categories.php");
        exit;
    }

    if ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $conn->prepare("DELETE FROM categories WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $_SESSION['flash_msg'] = "Đã xóa danh mục.";
            } else {
                $_SESSION['flash_err'] = "Không thể xóa danh mục đang có món.";
            }
        }
        header("Location: /cafe_quan_ly/admin/categories.php");
        exit;
    }
}

$categories = [];
$resCat = $conn->query("SELECT c.*, COUNT(p.id) AS total_products FROM categories c LEFT JOIN products p ON c.id = p.category_id GROUP BY c.id ORDER BY c.name ASC");
if ($resCat) {
    $categories = $resCat->fetch_all(MYSQLI_ASSOC);
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <h4 class="fw-bold mb-0">Quản lý Danh mục món</h4>
  <div class="d-flex flex-wrap gap-2">
    <a href="/cafe_quan_ly/admin/index.php" class="btn btn-sm btn-outline-dark">Quản trị Đơn</a>
    <a href="/cafe_quan_ly/admin/products.php" class="btn btn-sm btn-cafe">Quản lý Món</a>
    <a href="/cafe_quan_ly/admin/tables.php" class="btn btn-sm btn-cafe">Quản lý Bàn</a>
    <a href="/cafe_quan_ly/index.php" class="btn btn-sm btn-outline-dark">Trang Menu</a>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3">Thêm danh mục</h5>
      <form method="POST">
        <input type="hidden" name="act" value="create">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Tên danh mục</label>
          <input type="text" name="name" class="form-control form-control-sm" placeholder="VD: Cà phê, Trà sữa..." required>
        </div>
        <button type="submit" class="btn btn-cafe w-100">Lưu danh mục</button>
      </form>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card card-cafe p-3">
      <h5 class="fw-bold mb-3">Danh sách danh mục</h5>
      <div class="table-responsive">
        <table class="table table-bordered align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>ID</th>
              <th>Tên danh mục</th>
              <th>Số món</th>
              <th>Thao tác</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($categories)): ?>
              <tr><td colspan="4" class="text-center text-muted">Chưa có danh mục nào.</td></tr>
            <?php endif; ?>
            <?php foreach ($categories as $c): ?>
              <tr>
                <td><?= (int)$c['id'] ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($c['name']) ?></td>
                <td><?= (int)($c['total_products'] ?? 0) ?></td>
                <td>
                  <form method="POST" class="d-inline" onsubmit="return confirm('Xóa danh mục này?');">
                    <input type="hidden" name="act" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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