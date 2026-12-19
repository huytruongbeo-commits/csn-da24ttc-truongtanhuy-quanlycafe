<?php
require_once __DIR__ . '/config/db.php';

$accounts = [
    [
        'name'  => 'thungan',
        'email' => 'thungan@cafe.vn',
        'pass'  => '123456',
        'role'  => 'ADMIN',
        'phone' => '0900000000',
        'addr'  => 'Quầy Thu Ngân'
    ],
    [
        'name'  => 'Admin Quán',
        'email' => 'admin@cafe.vn',
        'pass'  => 'Admin@123',
        'role'  => 'ADMIN',
        'phone' => '0901111111',
        'addr'  => 'Văn phòng quán'
    ],
    [
        'name'  => 'Khách Hàng Mẫu',
        'email' => 'user@cafe.vn',
        'pass'  => 'User@123',
        'role'  => 'USER',
        'phone' => '0902222222',
        'addr'  => 'Trà Vinh'
    ]
];

foreach ($accounts as $acc) {
    $hash = password_hash($acc['pass'], PASSWORD_BCRYPT);

    $chk = $conn->prepare("SELECT id FROM users WHERE email = ? OR full_name = ? LIMIT 1");
    $chk->bind_param("ss", $acc['email'], $acc['name']);
    $chk->execute();
    $res = $chk->get_result();

    if ($res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $upd = $conn->prepare("UPDATE users SET password_hash = ?, role = ? WHERE id = ?");
        $upd->bind_param("ssi", $hash, $acc['role'], $row['id']);
        $upd->execute();
    } else {
        $ins = $conn->prepare("INSERT INTO users (full_name, email, phone, address, password_hash, role) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->bind_param("ssssss", $acc['name'], $acc['email'], $acc['phone'], $acc['addr'], $hash, $acc['role']);
        $ins->execute();
    }
}

echo "<h3>Đã tạo/cập nhật tài khoản thành công!</h3>";
echo "- Tên tài khoản: <b>thungan</b> (hoặc <b>thungan@cafe.vn</b>) / Mật khẩu: <b>123456</b> (Quyền: ADMIN)<br>";
echo "- Admin cũ: <b>admin@cafe.vn</b> / Mật khẩu: <b>Admin@123</b><br>";
echo "- User cũ: <b>user@cafe.vn</b> / Mật khẩu: <b>User@123</b><br><br>";
echo '<a href="/cafe_quan_ly/login.php">>>> Đi tới trang Đăng nhập</a>';