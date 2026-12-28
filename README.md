# Hệ Thống Quản Lý Quán Cà Phê (PHP & MySQL)

Đồ án Cơ sở ngành (CSN) — Ứng dụng web quản lý bán hàng, đặt món, quản lý bàn, kho nguyên liệu và báo cáo doanh thu cho quán cà phê.

## Thông tin sinh viên
- **Họ và tên:** Trương Tấn Huy
- **Lớp:** DA24TTC
- **Trường:** Đại học Trà Vinh
- **Loại đồ án:** Cơ sở ngành (CSN)
- **Repository:** `csn-da24ttc-truongtanhuy-quanlycafe`

## Công nghệ sử dụng
- **Backend:** PHP (`mysqli`, Session, CSRF protection)
- **Database:** MySQL / MariaDB (`quan_ly_cafe_db`)
- **Frontend:** HTML5, CSS3, Bootstrap 5
- **Môi trường phát triển:** XAMPP (Apache, MySQL), VS Code, Git & GitHub

## Chức năng chính
- **Khách hàng:** Xem thực đơn, lọc theo danh mục, tìm kiếm món, giỏ hàng, chọn hình thức phục vụ và bàn, thanh toán QR hoặc tiền mặt, xem hóa đơn (`bill.php`).
- **Quản trị / Thu ngân:** Tổng quan quán (`dashboard`), bán hàng tại quầy (`pos`), quản lý đơn hàng (`orders`), quản lý sản phẩm & danh mục (`products`, `categories`), quản lý bàn (`tables`), quản lý kho & quy đổi đơn vị (`inventory`), báo cáo doanh thu & xuất CSV (`reports`).

## Tài khoản demo
- **Quản trị (Admin):** `huytruong` / Mật khẩu: `123456` (truy cập đầy đủ khu vực quản trị, POS, kho, báo cáo).
- **Khách hàng:** Có thể tự đăng ký tại trang đăng ký hoặc đặt món trực tiếp trên giao diện khách hàng.
- *Lưu ý:* Đây là tài khoản mẫu phục vụ chấm đồ án trên môi trường local (`quan_ly_cafe_db`), nên đổi mật khẩu nếu triển khai thực tế.

## Cấu trúc thư mục
```text
cafe_quan_ly/
├── admin/
├── assets/
├── config/
│   └── db.php
├── database/
│   └── quan_ly_cafe_db.sql
├── includes/
├── index.php
├── bill.php
├── login.php
├── logout.php
├── my_orders.php
├── profile.php
├── qr_pay.php
├── register.php
└── README.md