-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Máy chủ: 127.0.0.1
-- Thời gian đã tạo: Th12 19, 2026 lúc 02:22 PM
-- Phiên bản máy phục vụ: 10.4.32-MariaDB
-- Phiên bản PHP: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Cơ sở dữ liệu: `quan_ly_cafe_db`
--

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `areas`
--

CREATE TABLE `areas` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `areas`
--

INSERT INTO `areas` (`id`, `name`, `description`) VALUES
(1, 'Khu Sân Vườn', 'Thoáng mát, nhiều cây xanh'),
(2, 'Khu Máy Lạnh', 'Yên tĩnh, phù hợp học tập & làm việc');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `categories`
--

INSERT INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Cà phê', 'Cà phê rang xay nguyên chất'),
(2, 'Trà sữa', 'Trà sữa thơm béo'),
(3, 'Trà trái cây', 'Trà thanh mát trái cây'),
(4, 'Nước ép', 'Nước ép tươi nguyên chất'),
(5, 'Đồ uống khác', 'Đá xay, cacao, matcha'),
(6, 'Trà & Trà sữa', ''),
(7, 'Nước ép & Đá xay', ''),
(8, 'Đồ ăn nhẹ', '');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `ingredients`
--

CREATE TABLE `ingredients` (
  `id` int(11) NOT NULL,
  `name` varchar(120) NOT NULL,
  `unit` varchar(30) NOT NULL,
  `stock_qty` decimal(12,2) NOT NULL DEFAULT 0.00,
  `min_qty` decimal(12,2) NOT NULL DEFAULT 5.00,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `ingredients`
--

INSERT INTO `ingredients` (`id`, `name`, `unit`, `stock_qty`, `min_qty`, `updated_at`) VALUES
(1, 'Hạt cà phê rang', 'g', 10500.00, 500.00, '2026-12-15 22:29:57'),
(2, 'Sữa đặc', 'g', 6000.00, 800.00, '2026-12-10 20:30:00'),
(3, 'Trà ô long', 'g', 3000.00, 400.00, '2026-12-10 20:30:00'),
(4, 'Đào miếng & sả', 'g', 4000.00, 500.00, '2026-12-10 20:30:00'),
(5, 'sữa tươi', 'kg', 20.10, 5.00, '2026-12-15 22:29:47');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `inventory_transactions`
--

CREATE TABLE `inventory_transactions` (
  `id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `tx_type` enum('IMPORT','EXPORT') NOT NULL,
  `qty` decimal(10,2) NOT NULL,
  `note` varchar(255) DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `invoices`
--

CREATE TABLE `invoices` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `invoice_code` varchar(40) NOT NULL,
  `payment_method` enum('Tiền mặt','Chuyển khoản ngân hàng','Ví điện tử') NOT NULL DEFAULT 'Tiền mặt',
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `table_id` int(11) DEFAULT NULL,
  `order_type` enum('DINE_IN','ONLINE') NOT NULL DEFAULT 'DINE_IN',
  `prep_status` enum('PENDING','PREPARING','READY','COMPLETED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  `payment_status` enum('UNPAID','PAID') NOT NULL DEFAULT 'UNPAID',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `note` varchar(255) DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `table_id`, `order_type`, `prep_status`, `payment_status`, `total_amount`, `note`, `created_at`) VALUES
(24, 6, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 32000.00, '[ORD26121420384148 | TT: Chuyển khoản QR]', '2026-12-14 19:38:41'),
(25, 6, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 32000.00, '[ORD26121420394551 | TT: Chuyển khoản QR]', '2026-12-14 19:39:45'),
(26, 8, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 86000.00, '[ORD26121509445817 | TT: Chuyển khoản QR]', '2026-12-15 08:44:58'),
(27, 8, 2, 'DINE_IN', 'COMPLETED', 'PAID', 33000.00, '[ORD26121509591774 | TT: Chuyển khoản QR]', '2026-12-15 08:59:17'),
(28, 8, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 32000.00, '[ORD26121510003987 | TT: Chuyển khoản QR]', '2026-12-15 09:00:39'),
(29, 8, 1, 'DINE_IN', 'COMPLETED', 'PAID', 32000.00, '[ORD26121511274945 | TT: Chuyển khoản QR]', '2026-12-15 10:27:49'),
(30, 7, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 33000.00, '[ORD26121522482116 | TT: Tiền mặt] - Đơn bán tại quầy POS', '2026-12-15 21:48:22'),
(31, 7, 4, 'DINE_IN', 'COMPLETED', 'PAID', 61000.00, '[ORD26121608532638 | TT: Chuyển khoản QR]', '2026-12-16 07:53:26'),
(32, 7, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 96000.00, '[ORD26121608542530 | TT: Chuyển khoản QR] - Đơn bán tại quầy POS', '2026-12-16 07:54:25'),
(33, 9, 4, 'DINE_IN', 'COMPLETED', 'PAID', 131000.00, '[ORD26121608560053 | TT: Chuyển khoản QR]', '2026-12-16 07:56:00'),
(34, 9, 3, 'DINE_IN', 'COMPLETED', 'PAID', 128000.00, '[ORD26121608574548 | TT: Chuyển khoản QR]', '2026-12-16 07:57:46'),
(35, 9, 2, 'DINE_IN', 'COMPLETED', 'PAID', 58000.00, '[ORD26121609032296 | TT: Chuyển khoản QR]', '2026-12-16 08:03:23'),
(36, 9, 2, 'DINE_IN', 'COMPLETED', 'PAID', 38000.00, '[ORD26121609162373 | TT: Chuyển khoản QR]', '2026-12-16 08:16:23'),
(37, 9, 6, 'DINE_IN', 'COMPLETED', 'PAID', 70000.00, '[ORD26121609564643 | TT: Chuyển khoản QR]', '2026-12-16 08:56:46'),
(38, 9, NULL, '', 'COMPLETED', 'PAID', 38000.00, '[ORD26121610214939 | TT: Chuyển khoản QR]', '2026-12-16 09:21:49'),
(39, 9, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 38000.00, '[ORD26121610504496 | TT: Chuyển khoản QR]', '2026-12-16 09:50:44'),
(40, 10, 4, 'DINE_IN', 'COMPLETED', 'PAID', 70000.00, '[ORD26121618265098 | TT: Chuyển khoản QR]', '2026-12-16 17:26:50'),
(41, 12, NULL, 'DINE_IN', 'COMPLETED', 'PAID', 38000.00, '[ORD26121620245641 | TT: Chuyển khoản QR]', '2026-12-16 19:24:56'),
(42, 7, 3, 'DINE_IN', 'COMPLETED', 'PAID', 61000.00, '[ORD26121710123763 | TT: Tiền mặt] - Đơn bán tại quầy', '2026-12-17 09:12:37'),
(43, 7, 4, 'DINE_IN', 'COMPLETED', 'PAID', 29000.00, '[ORD26121715373385 | TT: Chuyển khoản QR]', '2026-12-17 14:37:33'),
(44, 7, NULL, '', 'COMPLETED', 'PAID', 70000.00, '[ORD26121715381875 | TT: Chuyển khoản QR]', '2026-12-17 14:38:18'),
(45, 7, 6, 'DINE_IN', 'COMPLETED', 'PAID', 67000.00, '[ORD26121715392284 | TT: Tiền mặt] - Đơn bán tại quầy', '2026-12-17 14:39:22'),
(46, 7, 6, 'DINE_IN', 'COMPLETED', 'PAID', 134000.00, '[ORD26121716384126 | TT: Chuyển khoản QR]', '2026-12-17 15:38:41'),
(47, 7, 7, 'DINE_IN', 'COMPLETED', 'PAID', 32000.00, '[ORD26121718074633 | TT: Chuyển khoản QR]', '2026-12-17 17:07:46');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `order_details`
--

CREATE TABLE `order_details` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `product_name` varchar(150) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `subtotal` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `order_details`
--

INSERT INTO `order_details` (`id`, `order_id`, `product_id`, `product_name`, `unit_price`, `quantity`, `subtotal`) VALUES
(44, 24, 3, '', 32000.00, 1, 0.00),
(45, 25, 3, '', 32000.00, 1, 0.00),
(46, 26, 1, '', 29000.00, 1, 0.00),
(47, 26, 3, '', 32000.00, 1, 0.00),
(48, 26, 4, '', 25000.00, 1, 0.00),
(49, 27, 6, '', 33000.00, 1, 0.00),
(50, 28, 3, '', 32000.00, 1, 0.00),
(51, 29, 3, '', 32000.00, 1, 0.00),
(52, 30, 6, '', 33000.00, 1, 0.00),
(53, 31, 1, '', 29000.00, 1, 0.00),
(54, 31, 3, '', 32000.00, 1, 0.00),
(55, 32, 3, '', 32000.00, 3, 0.00),
(56, 33, 1, '', 29000.00, 1, 0.00),
(57, 33, 2, '', 38000.00, 1, 0.00),
(58, 33, 3, '', 32000.00, 2, 0.00),
(59, 34, 3, '', 32000.00, 4, 0.00),
(60, 35, 1, '', 29000.00, 2, 0.00),
(61, 36, 2, '', 38000.00, 1, 0.00),
(62, 37, 2, '', 38000.00, 1, 0.00),
(63, 37, 3, '', 32000.00, 1, 0.00),
(64, 38, 2, '', 38000.00, 1, 0.00),
(65, 39, 2, '', 38000.00, 1, 0.00),
(66, 40, 2, '', 38000.00, 1, 0.00),
(67, 40, 3, '', 32000.00, 1, 0.00),
(68, 41, 2, '', 38000.00, 1, 0.00),
(69, 42, 12, '', 36000.00, 1, 0.00),
(70, 42, 15, '', 25000.00, 1, 0.00),
(71, 43, 1, '', 29000.00, 1, 0.00),
(72, 44, 2, '', 38000.00, 1, 0.00),
(73, 44, 3, '', 32000.00, 1, 0.00),
(74, 45, 6, '', 33000.00, 1, 0.00),
(75, 45, 13, '', 34000.00, 1, 0.00),
(76, 46, 1, '', 29000.00, 1, 0.00),
(77, 46, 2, '', 38000.00, 1, 0.00),
(78, 46, 3, '', 32000.00, 1, 0.00),
(79, 46, 5, '', 35000.00, 1, 0.00),
(80, 47, 3, '', 32000.00, 1, 0.00);

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `image_url` varchar(255) DEFAULT '',
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `status` varchar(30) NOT NULL DEFAULT 'AVAILABLE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `products`
--

INSERT INTO `products` (`id`, `category_id`, `name`, `description`, `price`, `image_url`, `is_available`, `status`) VALUES
(1, 1, 'Cà Phê Sữa Đá', 'Đậm đà hương vị cà phê Việt pha sữa đặc', 29000.00, 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?w=600', 1, 'AVAILABLE'),
(2, 3, 'Trà Đào Cam Sả', 'Thanh mát giải nhiệt với đào miếng và sả tươi', 38000.00, 'https://images.unsplash.com/photo-1556679343-c7306c1976bc?w=600', 1, 'AVAILABLE'),
(3, 1, 'Bạc Xỉu Đá', 'Cà phê sữa ngọt dịu, béo thơm', 32000.00, '', 1, 'AVAILABLE'),
(4, 1, 'Cà Phê Đen Đá', 'Đậm đà cà phê rang xay nguyên chất', 25000.00, '', 1, 'AVAILABLE'),
(5, 1, 'Cà Phê Muối', 'Cà phê đậm vị kết hợp lớp kem muối mặn ngọt', 35000.00, '', 1, 'AVAILABLE'),
(6, 1, 'Americano Đá', 'Espresso pha loãng thanh nhẹ, ít ngọt', 33000.00, '', 1, 'AVAILABLE'),
(7, 6, 'Trà Sữa Truyền Thống', 'Trà đậm hương hòa quyện sữa béo mịn', 35000.00, '', 1, 'AVAILABLE'),
(8, 6, 'Trà Vải Hạt Chia', 'Trà thanh mát kèm vải ngọt và hạt chia', 36000.00, '', 1, 'AVAILABLE'),
(9, 6, 'Trà Chanh Dây', 'Chua ngọt giải nhiệt, hương thơm tươi mát', 32000.00, '', 1, 'AVAILABLE'),
(10, 6, 'Matcha Latte', 'Bột matcha thơm dịu kết hợp sữa tươi', 42000.00, '', 1, 'AVAILABLE'),
(11, 7, 'Nước Cam Ép', 'Cam tươi ép nguyên chất giàu vitamin C', 35000.00, '', 1, 'AVAILABLE'),
(12, 7, 'Nước Ép Dứa Táo', 'Dứa và táo tươi ép lạnh thanh mát', 36000.00, '', 1, 'AVAILABLE'),
(13, 7, 'Soda Việt Quất', 'Soda mát lạnh vị việt quất chua ngọt', 34000.00, '', 1, 'AVAILABLE'),
(14, 7, 'Cookie Đá Xay', 'Bánh quy xay mịn cùng sữa và đá lạnh', 44000.00, '', 1, 'AVAILABLE'),
(15, 8, 'Bánh Mì Chả Lụa', 'Bánh mì giòn nóng kẹp chả lụa và rau dưa', 25000.00, '', 1, 'AVAILABLE'),
(16, 8, 'Khoai Tây Chiên', 'Khoai tây chiên vàng giòn dùng kèm tương ớt', 28000.00, '', 1, 'AVAILABLE');

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `product_recipes`
--

CREATE TABLE `product_recipes` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `qty_per_cup` decimal(10,3) NOT NULL DEFAULT 0.020
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `recipes`
--

CREATE TABLE `recipes` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `quantity_needed` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `recipes`
--

INSERT INTO `recipes` (`id`, `product_id`, `ingredient_id`, `quantity_needed`) VALUES
(1, 1, 1, 20.00),
(2, 1, 2, 30.00),
(3, 2, 3, 15.00),
(4, 2, 4, 40.00);

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `tables`
--

CREATE TABLE `tables` (
  `id` int(11) NOT NULL,
  `area_id` int(11) NOT NULL,
  `table_name` varchar(60) NOT NULL,
  `seats` int(11) NOT NULL DEFAULT 4,
  `status` varchar(30) NOT NULL DEFAULT 'AVAILABLE',
  `table_code` varchar(30) DEFAULT NULL,
  `capacity` int(11) NOT NULL DEFAULT 4
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `tables`
--

INSERT INTO `tables` (`id`, `area_id`, `table_name`, `seats`, `status`, `table_code`, `capacity`) VALUES
(1, 1, 'Bàn SV-01', 4, 'AVAILABLE', 'TB-01', 4),
(2, 1, 'Bàn SV-02', 6, 'AVAILABLE', 'TB-02', 4),
(3, 2, 'Bàn ML-01', 2, 'AVAILABLE', 'TB-03', 4),
(4, 2, 'Bàn ML-02', 4, 'AVAILABLE', 'TB-04', 4),
(6, 1, '', 4, 'AVAILABLE', '5', 4),
(7, 1, '', 4, 'AVAILABLE', '6', 4);

-- --------------------------------------------------------

--
-- Cấu trúc bảng cho bảng `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(120) NOT NULL,
  `phone` varchar(25) DEFAULT '',
  `address` varchar(255) DEFAULT '',
  `password_hash` varchar(255) NOT NULL,
  `role` enum('ADMIN','STAFF','USER') NOT NULL DEFAULT 'USER',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Đang đổ dữ liệu cho bảng `users`
--

INSERT INTO `users` (`id`, `full_name`, `email`, `phone`, `address`, `password_hash`, `role`, `created_at`) VALUES
(6, 'huyhuy', 'huyhuy', '', '', '$2y$10$Vnw0zBWwOmBUnh8DGkeiHeb6GoJyUPCikAMxUsiAE0MIicrCT0JNG', '', '2026-12-14 19:38:13'),
(7, 'Trương Tấn Huy', 'huytruong', '0886737885', 'Trà Vinh', '$2y$10$lW4Unj3f4.JhmiSlNq6/SOyjXJS7busrQdKqqUrEmYnMDZaTuLbZq', 'ADMIN', '2026-12-15 07:47:02'),
(8, 'tấn huy', 'huy', '', '', '$2y$10$RDd7zy0HE7d1dy3JD/jqYe35MV7Win8bYSb4YhFOym9sYtQpLYai.', '', '2026-12-15 08:44:35'),
(9, 'duyanh', 'duyanh', '', '', '$2y$10$i/Rb/R2fU.9HKfSDDA8FGO7mHjTG04I5gatZ.mISRf9Mj/f.oJ1ue', '', '2026-12-16 07:55:32'),
(10, 'nhật duy', 'duy', '', '', '$2y$10$NQfDU/iWxGXDcMv4ENfNRus2Ki9iiJv2prUBwiI6fuMNQzocJTf6S', '', '2026-12-16 17:26:11'),
(11, 'huyy', 'huytan', '', '', '$2y$10$K7u.Db60SJAtawZc.iabhO0jo8Ak4DF4QrapmFb8E8Te3DZ5ftmyy', '', '2026-12-16 19:13:42'),
(12, 'nguyễn vũ duy anh', 'duy anh', '', '', '$2y$10$P8YPe6sf1V.YpIG3mtn50.i3/jNksZ3F4kY/AtVBs5jk3zTBTo27.', '', '2026-12-16 19:17:22'),
(13, 'huy tấn', 'huytann', '', '', '$2y$10$0UjlrJXpbJsNn1Lsk1EhpOKGh5g7H8nYpeK43OBCVKBwC7RfyY6r2', '', '2026-12-17 14:19:25');

--
-- Chỉ mục cho các bảng đã đổ
--

--
-- Chỉ mục cho bảng `areas`
--
ALTER TABLE `areas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Chỉ mục cho bảng `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Chỉ mục cho bảng `ingredients`
--
ALTER TABLE `ingredients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Chỉ mục cho bảng `inventory_transactions`
--
ALTER TABLE `inventory_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ing` (`ingredient_id`);

--
-- Chỉ mục cho bảng `invoices`
--
ALTER TABLE `invoices`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_id` (`order_id`),
  ADD UNIQUE KEY `invoice_code` (`invoice_code`);

--
-- Chỉ mục cho bảng `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_orders_user` (`user_id`),
  ADD KEY `fk_orders_table` (`table_id`);

--
-- Chỉ mục cho bảng `order_details`
--
ALTER TABLE `order_details`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_detail_order` (`order_id`),
  ADD KEY `fk_detail_product` (`product_id`);

--
-- Chỉ mục cho bảng `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_products_category` (`category_id`);

--
-- Chỉ mục cho bảng `product_recipes`
--
ALTER TABLE `product_recipes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_prod_ing` (`product_id`,`ingredient_id`);

--
-- Chỉ mục cho bảng `recipes`
--
ALTER TABLE `recipes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_product_ingredient` (`product_id`,`ingredient_id`),
  ADD KEY `fk_recipe_ingredient` (`ingredient_id`);

--
-- Chỉ mục cho bảng `tables`
--
ALTER TABLE `tables`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_tables_area` (`area_id`);

--
-- Chỉ mục cho bảng `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT cho các bảng đã đổ
--

--
-- AUTO_INCREMENT cho bảng `areas`
--
ALTER TABLE `areas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT cho bảng `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT cho bảng `ingredients`
--
ALTER TABLE `ingredients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT cho bảng `inventory_transactions`
--
ALTER TABLE `inventory_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT cho bảng `invoices`
--
ALTER TABLE `invoices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT cho bảng `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT cho bảng `order_details`
--
ALTER TABLE `order_details`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=81;

--
-- AUTO_INCREMENT cho bảng `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT cho bảng `product_recipes`
--
ALTER TABLE `product_recipes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT cho bảng `recipes`
--
ALTER TABLE `recipes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT cho bảng `tables`
--
ALTER TABLE `tables`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT cho bảng `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- Các ràng buộc cho các bảng đã đổ
--

--
-- Các ràng buộc cho bảng `invoices`
--
ALTER TABLE `invoices`
  ADD CONSTRAINT `fk_invoice_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE;

--
-- Các ràng buộc cho bảng `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_table` FOREIGN KEY (`table_id`) REFERENCES `tables` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Các ràng buộc cho bảng `order_details`
--
ALTER TABLE `order_details`
  ADD CONSTRAINT `fk_detail_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_detail_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL;

--
-- Các ràng buộc cho bảng `products`
--
ALTER TABLE `products`
  ADD CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);

--
-- Các ràng buộc cho bảng `recipes`
--
ALTER TABLE `recipes`
  ADD CONSTRAINT `fk_recipe_ingredient` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`),
  ADD CONSTRAINT `fk_recipe_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE;

--
-- Các ràng buộc cho bảng `tables`
--
ALTER TABLE `tables`
  ADD CONSTRAINT `fk_tables_area` FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
