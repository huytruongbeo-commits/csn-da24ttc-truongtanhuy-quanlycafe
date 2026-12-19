<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
requireLogin();

$u = currentUser();
$uid = (int)($u['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $_SESSION['flash_err'] = "Phiên gửi biểu mẫu không hợp lệ (CSRF).";
        header("Location: /cafe_quan_ly/profile.php");
        exit;
    }
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    if ($fullName !== '' && $uid > 0) {
        $stmt = $conn->prepare("UPDATE users SET full_name = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $fullName, $uid);
            $stmt->execute();
            $_SESSION['user']['full_name'] = $fullName;
            $_SESSION['flash_msg'] = "Đã cập nhật họ tên tài khoản.";
        }
    }
    header("Location: /cafe_quan_ly/profile.php");
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="card card-cafe p-4" style="max-width: 540px;">
  <h4 class="fw-bold mb-3">Tài Khoản Cá Nhân</h4>
  <div class="mb-2 small"><b>Tên đăng nhập:</b> <?= htmlspecialchars((string)($u['username'] ?? '')) ?></div>
  <div class="mb-3 small"><b>Vai trò:</b> <span class="badge badge-caramel"><?= htmlspecialchars((string)($u['role'] ?? 'USER')) ?></span></div>

  <form method="POST">
    <?= csrfField() ?>
    <div class="mb-3">
      <label class="form-label small fw-semibold">Họ và tên hiển thị</label>
      <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars((string)($u['full_name'] ?? '')) ?>" required>
    </div>
    <button type="submit" class="btn btn-cafe">Lưu thay đổi</button>
    <a href="/cafe_quan_ly/my_orders.php" class="btn btn-coffee-outline ms-2">Xem đơn hàng</a>
  </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>