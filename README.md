# 🌾 Bigasify – Online Rice Store

**Bigasify** is a web-based e-commerce system for buying rice online. Customers can browse different rice varieties, add them to their cart, and check out, while admins manage products, orders, inventory, and reports from one dashboard.

This project was made at the **Technological Institute of the Philippines – Quezon City**, S.Y. 2025–2026.

---

## ✨ Features

### For Customers
- **Sign Up and Login** with email verification (OTP)
- **Google Sign-In** and **Two-Factor Authentication (2FA)**
- **Forgot Password** with a reset link sent by email
- **Browse Products** – view rice varieties such as Sinandomeng, Dinorado, Thai Jasmine, Japanese Rice, Basmati, Black Rice, and more
- **Cart and Checkout** with **PayPal** payment
- **Wishlist** for saving favorite products
- **Order History** and **Return Requests**
- **Product Reviews and Ratings**
- **Address Book** for saving delivery addresses
- **AI Chatbot** that answers customer questions
- **Guest Mode** for browsing without an account

### For Admins
- **Dashboard** with sales overview
- **Product Management** – add, edit, deactivate, and delete products
- **Inventory Management** with stock updates
- **Order Management** – update order status and print invoices
- **User Management** – create users, change roles, and suspend accounts
- **Reviews and Returns** approval
- **Sales Reports** and **Sales Forecasting**
- **Content Management (CMS)** for pages and homepage banners
- **Notifications** panel

### Security
- Password hashing, prepared SQL statements, and secure sessions
- Login attempt limits and suspicious input logging
- Content Security Policy (CSP) and HTTPS enforcement in production
- All API keys and passwords stored in a `.env` file, not in the code

---

## 🛠️ Tech Stack

| Category | Technology |
|---|---|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP |
| Database | MySQL |
| Email | PHPMailer (via Composer) |
| Payment | PayPal REST API (Sandbox) |
| Login | Google OAuth 2.0, TOTP 2FA |
| AI Chatbot | Groq API |
| Local Server | XAMPP (Apache + MySQL) |

---

## 📂 Project Structure

```
SAD_BIGASIFY/
├── account/        # Profile, addresses, orders, wishlist, returns
├── admin/          # Admin dashboard, products, orders, users, reports
├── auth/           # Login, sign up, OTP, 2FA, password reset
├── config/         # Database, mail, PayPal, Google OAuth, .env loader
├── includes/       # Shared helpers (security, uploads, logs)
├── shop/           # Products, cart, checkout, reviews
├── pages/          # About and Contact pages
├── notifications/  # Notification feed
├── assets/         # Images and icons
├── database/       # bigasify.sql (database structure and products)
├── index.php       # Home page
├── .env.example    # Sample settings file
└── composer.json   # PHP packages
```

---

## 🚀 How to Run (XAMPP)

1. **Install** [XAMPP](https://www.apachefriends.org/) and [Composer](https://getcomposer.org/).

2. **Download the project** into the `htdocs` folder
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/Tr3sh4/SAD_BIGASIFY.git bigasify
   cd bigasify
   ```

3. **Install PHP packages**
   ```bash
   composer install
   ```

4. **Set up the database**
   - Start **Apache** and **MySQL** in XAMPP.
   - Open **phpMyAdmin** (`http://localhost/phpmyadmin`).
   - Create a database named **`tictactwo`**.
   - Import **`database/bigasify.sql`**.

5. **Add your settings**
   - Copy **`.env.example`** and rename it to **`.env`**.
   - Fill in your database, Google, PayPal, email, and chatbot keys.

6. **Open the website**
   Go to **`http://localhost/bigasify`** in your browser.

7. **Create an admin account**
   Sign up on the website, then in phpMyAdmin open the **`users`** table and change your account's **`role`** to **`Admin`**.
