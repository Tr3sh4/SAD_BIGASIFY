SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";

CREATE TABLE `addresses` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `label` varchar(100) NOT NULL,
  `address_line` varchar(255) NOT NULL,
  `city` varchar(100) NOT NULL,
  `province` varchar(100) NOT NULL,
  `is_default` tinyint(1) DEFAULT 0,
  `latitude` decimal(10,6) DEFAULT NULL,
  `longitude` decimal(10,6) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `addresses`
--


-- --------------------------------------------------------

--
-- Table structure for table `carts`
--

CREATE TABLE `carts` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) DEFAULT 1,
  `price` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `selected` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `carts`
--


-- --------------------------------------------------------

--
-- Table structure for table `cms_pages`
--

CREATE TABLE `cms_pages` (
  `id` int(11) UNSIGNED NOT NULL,
  `page_name` varchar(50) NOT NULL COMMENT 'e.g., about, contact, privacy',
  `title` varchar(255) NOT NULL,
  `subtitle` varchar(255) DEFAULT NULL,
  `content` text DEFAULT NULL,
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cms_pages`
--

INSERT INTO `cms_pages` (`id`, `page_name`, `title`, `subtitle`, `content`, `last_updated`) VALUES
(1, 'about', 'About Bigasify', 'Quality wholesale rice for retailers and distributors in select areas.', '<p>\r\n  <strong>Bigasify</strong> supplies premium rice varieties for wholesale buyers,\r\n  carefully sourced from trusted local farmers to ensure quality, consistency, and freshness in every sack.\r\n</p>\r\n\r\n<p>\r\n  We focus on delivering well-milled, affordable rice that supports both retailers and bulk buyers,\r\n  offering a wide range of options—from everyday staples to specialty and organic varieties—\r\n  all handled with proper sourcing and reliable distribution.\r\n</p>', '2026-04-01 09:21:34'),
(2, 'contact', 'Contact Us', 'We\'d love to help you build your dream setup.', '\r\n<div class=\"store-details\">\r\n    <p><i>📧</i> <strong>Email:</strong> aquaterra@gmail.com</p>\r\n    <p><i>📞</i> <strong>Phone:</strong> +63 912 345 6789</p>\r\n    <p><i>⏰</i> <strong>Hours:</strong> Mon–Sat, 9:00am–7:00pm</p>\r\n</div>\r\n<div class=\"grid grid-2 contact-features\" style=\"margin-top:20px;\">\r\n    <div class=\"feature\">\r\n        <i>📦</i>\r\n        <div>\r\n            <h4>Nationwide shipping</h4>\r\n            <p>Eco‑friendly packaging.</p>\r\n        </div>\r\n    </div>\r\n    <div class=\"feature\">\r\n        <i>🏬</i>\r\n        <div>\r\n            <h4>Pick‑up point</h4>\r\n            <p>Available in Cubao, Quezon City.</p>\r\n        </div>\r\n    </div>\r\n</div>', '2025-10-25 16:34:27');

-- --------------------------------------------------------

--
-- Table structure for table `login_attempts`
--

CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL,
  `identifier` varchar(255) NOT NULL,
  `attempt_type` varchar(20) NOT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `success` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Table structure for table `login_otps`
--

CREATE TABLE `login_otps` (
  `user_id` int(11) NOT NULL,
  `code` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `order_code` varchar(30) DEFAULT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `city` varchar(50) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `payment_mode` varchar(50) DEFAULT NULL,
  `payment_reference` varchar(191) DEFAULT NULL,
  `subtotal` decimal(10,2) DEFAULT NULL,
  `shipping_fee` decimal(10,2) DEFAULT NULL,
  `total` decimal(10,2) DEFAULT NULL,
  `order_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `status` varchar(50) NOT NULL DEFAULT 'Pending',
  `delivery_mode` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `orders`
--


--
-- Dumping data for table `order_items`
--


-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_resets`
--


-- --------------------------------------------------------

--
-- Table structure for table `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `category` varchar(50) NOT NULL,
  `subcategory` varchar(100) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `stock` int(11) NOT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `description` text NOT NULL,
  `image` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `products`
--

INSERT INTO `products` (`id`, `name`, `category`, `subcategory`, `price`, `stock`, `status`, `description`, `image`) VALUES
(33, 'Coco Pandan Premium (50kg)', 'Rice', 'Imported Fragrant', '3250.00', 40, 1, 'High-quality imported fragrant rice known for its natural pandan scent, glossy white appearance, and soft, sticky texture.', '1774965499_cocopandan.png'),
(34, 'Basmati Rice (50kg)', 'Rice', 'Special', '6950.00', 7, 1, 'Extra-long, separate grains. Imported specialty for Biryani and middle-eastern dishes.', '1774965339_basmati rice.webp'),
(35, 'Local Japanese Rice (50kg)', 'Rice', 'Special', '4400.00', 10, 1, 'Locally grown short-grain rice. Sticky and fat; perfect for commercial sushi use.', '1774965270_japanese rice.webp'),
(36, 'C-4 Rice (50kg)', 'Rice', 'Local White', '2600.00', 55, 1, 'Very popular in local markets because it expands a lot, making it cost-efficient.', '1774965194_c-4 rice.webp'),
(37, 'Wagwag Rice (50kg)', 'Rice', 'Local White', '2550.00', 60, 1, 'The classic \"dry\" rice. Doesn\'t spoil easily and is perfect for fried rice (sinangag).', '1774965111_wagwag rice.webp'),
(38, 'Ifugao Heirloom (50kg)', 'Rice', 'Special', '6250.00', 3, 1, 'Authentic highland rice from the Cordillera terraces. A rare, high-premium grain.', '1774965048_ifugao rice.png'),
(39, 'Organic Brown Rice (50kg)', 'Rice', 'Healthy', '3900.00', 12, 1, 'Whole grain rice with the bran intact. Recommended for diabetics and fiber-rich diets.', '1774964981_brown rice.webp'),
(40, 'Organic Black Rice (50kg)', 'Rice', 'Healthy', '5200.00', 5, 1, 'Premium superfood rice with high antioxidant content. Deep nutty flavor.', '1774964909_black rice.jpg'),
(41, 'Organic Red Rice (50kg)', 'Rice', 'Healthy', '4500.00', 8, 1, 'Unpolished healthy rice. Rich in fiber and vitamins; popular among health-conscious buyers.', '1774964810_organic red.webp'),
(42, 'Malagkit Pirurutong (50kg)', 'Rice', 'Glutinous', '5800.00', 5, 1, 'Rare purple-black sticky rice. High-value specialty item used for Puto Bumbong.', '1774964704_Screenshot 2026-03-31 214418.png'),
(43, 'Malagkit White (50kg)', 'Rice', 'Glutinous', '2650.00', 10, 1, 'Pure white sticky rice. Essential for commercial kakanin makers and vendors.', '1774964503_malagkit.webp'),
(44, 'Milagrosa (50kg)', 'Rice', 'Premium White', '3600.00', 25, 1, 'A traditional variety loved for its \"milky\" scent and superior eating quality.', '1774964411_milagros.jpg'),
(45, 'Angelica Rice (50kg)', 'Rice', 'Local White', '2750.00', 40, 1, 'Budget-friendly soft rice. Very white and often used as a more affordable Dinorado alternative.', '1774964338_angelica rice.webp'),
(46, 'Thai Jasmine Rice (50kg)', 'Rice', 'Imported White', '4200.00', 15, 1, 'Long-grain, silky, and highly fragrant. The gold standard for premium white rice.', '1774964266_thai jasmine.jpeg'),
(47, 'Sinandomeng Premium (50kg)', 'Rice', 'Local White', '2850.00', 50, 1, 'A high-quality \"maalsa\" variety. Best for households that want a balance of soft and grainy.', '1774964159_sinandomeng.webp'),
(54, 'Dinorado Special (50kg)', 'Rice', 'Premium White', '3850.00', 20, 1, 'Authentic aromatic rice from Mindoro. Known for being very soft and fragrant when cooked.', '1774964017_dinorado.jpg');

-- --------------------------------------------------------

--
-- Table structure for table `product_reviews`
--

CREATE TABLE `product_reviews` (
  `id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `rating` tinyint(4) NOT NULL,
  `comment` text NOT NULL,
  `status` enum('pending','approved','blocked') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `product_reviews`
--


-- --------------------------------------------------------

--
-- Table structure for table `return_requests`
--

CREATE TABLE `return_requests` (
  `id` int(11) UNSIGNED NOT NULL,
  `order_id` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `request_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `response_date` datetime DEFAULT NULL,
  `status` enum('Requested','Processing','Approved','Rejected') NOT NULL DEFAULT 'Requested',
  `reason` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `return_requests`
--


-- --------------------------------------------------------

--
-- Table structure for table `signup_pending`
--

CREATE TABLE `signup_pending` (
  `id` int(11) NOT NULL,
  `email` varchar(255) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `birthday` varchar(20) DEFAULT NULL,
  `gender` varchar(20) DEFAULT NULL,
  `province` varchar(100) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `otp_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `signup_pending`
--


-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `email_verified` tinyint(1) NOT NULL DEFAULT 1,
  `google_id` varchar(255) DEFAULT NULL,
  `password` varchar(225) NOT NULL,
  `totp_secret` varchar(255) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `birthday` date NOT NULL,
  `gender` enum('Male','Female','Prefer-not-to-say') NOT NULL,
  `province` varchar(100) NOT NULL,
  `city` varchar(100) NOT NULL,
  `role` enum('User','Admin') NOT NULL,
  `status` enum('Active','Suspended','','') NOT NULL,
  `created_at` int(11) NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--


-- --------------------------------------------------------

--
-- Table structure for table `user_otp_codes`
--

CREATE TABLE `user_otp_codes` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `user_otp_codes`
--

