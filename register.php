<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$err = '';
$fullNameVal = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullNameVal = trim((string)($_POST['full_name'] ?? ''));
    $usernameVal = trim((string)($_POST['username'] ?? ''));
    $password    = (string)($_POST['password'] ?? '');

    if ($fullNameVal === '' || $usernameVal === '' || strlen($password) < 4) {
        $err = "Vui lòng nhập đầy đủ họ tên, tên đăng nhập và mật khẩu tối thiểu 4 ký tự.";
    } else {
        $cols = [];
        $rCol = $conn->query("SHOW COLUMNS FROM `users`");
        if ($rCol) {
            while ($c = $rCol->fetch_assoc()) {
                if (!empty($c['Field'])) {
                    $cols[] = (string)$c['Field'];
                }
            }
        }

        $loginCol = null;
        foreach (['username', 'user_name', 'email', 'phone', 'account', 'ten_dang_nhap'] as $cand) {
            if (in_array($cand, $cols, true)) {
                $loginCol = $cand;
                break;
            }
        }

        if (!$loginCol) {
            $err = "Không tìm thấy cột tên đăng nhập trong bảng users.";
        } else {
            $chk = $conn->prepare("SELECT `id` FROM `users` WHERE `{$loginCol}` = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param("s", $usernameVal);
                $chk->execute();
                if ($chk->get_result()->num_rows > 0) {
                    $err = "Tên đăng nhập này đã tồn tại, vui lòng chọn tên khác.";
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $f = [];
                    $t = '';
                    $v = [];

                    foreach (['full_name', 'name', 'ho_ten'] as $nc) {
                        if (in_array($nc, $cols, true)) {
                            $f[] = "`{$nc}`";
                            $t .= 's';
                            $v[] = $fullNameVal;
                            break;
                        }
                    }

                    $f[] = "`{$loginCol}`";
                    $t .= 's';
                    $v[] = $usernameVal;

                    foreach (['password', 'password_hash', 'pass', 'mat_khau'] as $pc) {
                        if (in_array($pc, $cols, true)) {
                            $f[] = "`{$pc}`";
                            $t .= 's';
                            $v[] = $hash;
                            break;
                        }
                    }

                    if (in_array('role', $cols, true)) {
                        $f[] = "`role`";
                        $t .= 's';
                        $v[] = 'CUSTOMER';
                    }

                    $marks = implode(',', array_fill(0, count($f), '?'));
                    $ins = $conn->prepare("INSERT INTO `users` (" . implode(',', $f) . ") VALUES ({$marks})");
                    if ($ins) {
                        $ins->bind_param($t, ...$v);
                        if ($ins->execute()) {
                            unset($_SESSION['user']);
                            $_SESSION['flash_msg'] = "Tạo tài khoản thành công! Vui lòng đăng nhập.";
                            header("Location: ./login.php?user=" . urlencode($usernameVal));
                            exit;
                        }
                    }
                    $err = "Không thể tạo tài khoản lúc này: " . $conn->error;
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Đăng Ký Khách Hàng — Brew &amp; Bean</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body {
      background: linear-gradient(135deg, #3E2418 0%, #70452A 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      font-family: 'Segoe UI', system-ui, sans-serif;
      padding: 16px;
    }
    .auth-card {
      background: #FAF4EC;
      border-radius: 20px;
      padding: 32px;
      width: 100%;
      max-width: 420px;
      box-shadow: 0 12px 32px rgba(0, 0, 0, 0.25);
    }
    .btn-cafe {
      background: #C58B45;
      color: #fff;
      font-weight: 600;
      border: none;
    }
    .btn-cafe:hover {
      background: #70452A;
      color: #fff;
    }
  </style>
</head>
<body>
  <div class="auth-card">
    <div class="text-center mb-4">
      <div class="d-inline-flex align-items-center justify-content-center rounded-3 fw-bold text-white mb-2" style="width:48px;height:48px;background:#C58B45;font-size:1.2rem;">BB</div>
      <h4 class="fw-bold mb-1" style="color:#3E2418;">Đăng Ký Thành Viên</h4>
      <p class="text-muted small mb-0">Tạo tài khoản khách hàng Brew &amp; Bean</p>
    </div>

    <?php if ($err !== ''): ?>
      <div class="alert alert-danger py-2 small"><?= htmlspecialchars($err) ?></div>
    <?php endif; ?>

    <form method="POST" action="./register.php">
      <div class="mb-3">
        <label class="form-label small fw-semibold">Họ và tên</label>
        <input type="text" name="full_name" class="form-control" required value="<?= htmlspecialchars($fullNameVal) ?>" placeholder="VD: Nguyễn Văn A">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Tên đăng nhập</label>
        <input type="text" name="username" class="form-control" required value="<?= htmlspecialchars($usernameVal) ?>" placeholder="VD: khachhang01">
      </div>
      <div class="mb-3">
        <label class="form-label small fw-semibold">Mật khẩu</label>
        <input type="password" name="password" class="form-control" required placeholder="Tối thiểu 4 ký tự">
      </div>
      <button type="submit" class="btn btn-cafe w-100 py-2 mb-3">Tạo tài khoản khách</button>
    </form>

    <div class="text-center small">
      Đã có tài khoản? <a href="./login.php" class="fw-semibold text-decoration-none" style="color:#C58B45;">Đăng nhập ngay</a>
    </div>
  </div>
</body>
</html>