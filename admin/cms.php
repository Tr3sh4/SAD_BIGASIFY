<?php
// cms.php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    header("Location: /auth/login.php");
    exit;
}
enforce_admin_idle_timeout();

// Database connection
    require_once __DIR__ . '/../config/db_connect.php';
    log_admin_access($conn);
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

// Get user info
$userName = $_SESSION['first_name'] ?? $_SESSION['username'] ?? 'Admin';
$userEmail = $_SESSION['email'] ?? 'admin@example.com';

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Content Management System - Admin Panel</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet" />
  <link rel="stylesheet" href="style.css" />
  <style>
/* ============================================
   CMS PAGE — EARTH TONE THEME (matches inventory)
   ============================================ */
:root {
    --main-bg: #f2ede4;
    --card-bg: #faf7f2;
    --card-hover: #f0ebe0;
    --modal-bg-dark: #f5f0e6;
    --text-color: #2e2416;
    --text-secondary: #6b5c47;
    --text-muted: #a8957e;
    --border-color: #ddd0bb;
    --blue: #5a7f4a;
    --blue-hover: #446038;
    --input-bg: #f5f0e6;
    --action-success: #4a7038;
    --action-warning: #b8782a;
    --action-danger: #a84832;
    --action-info: #4e8a70;
    --shadow-sm: 0 1px 3px rgba(90,60,20,0.08);
    --shadow-md: 0 4px 12px rgba(90,60,20,0.10);
    --shadow-lg: 0 10px 32px rgba(90,60,20,0.14);
    --gradient-primary: linear-gradient(135deg, #7aaa66 0%, #5a7f4a 100%);
    --sidebar-width: 260px;
    --header-height: 70px;
}

* { margin: 0; padding: 0; box-sizing: border-box; }

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    background: var(--main-bg);
    color: var(--text-color);
    transition: background 0.3s ease;
    overflow: hidden;
}

/* ============================================
   GRID LAYOUT
   ============================================ */

.grid-container {
    display: grid;
    grid-template-columns: var(--sidebar-width) 1fr;
    grid-template-rows: var(--header-height) 1fr;
    grid-template-areas:
        'sidebar header'
        'sidebar main';
    height: 100vh;
    overflow: hidden;
}

/* ============================================
   HEADER
   ============================================ */

.header {
    grid-area: header;
    height: var(--header-height);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 30px;
    background: var(--card-bg);
    border-bottom: 1px solid var(--border-color);
    box-shadow: var(--shadow-sm);
    position: relative;
    z-index: 100;
}

.menu-icon {
    display: none;
    cursor: pointer;
    padding: 10px;
    border-radius: 10px;
    transition: all 0.2s ease;
}
.menu-icon:hover { background: var(--card-hover); }
.menu-icon span { font-size: 28px; color: var(--text-color); }

.header-left { flex: 1; display: flex; align-items: center; max-width: 500px; }
.header-right { display: flex; align-items: center; gap: 8px; }

.header-icon {
    position: relative;
    width: 44px; height: 44px;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer;
    border-radius: 12px;
    transition: all 0.2s ease;
}
.header-icon:hover { background: var(--card-hover); transform: translateY(-2px); }
.header-icon span { font-size: 24px; color: var(--text-secondary); }

.notification-badge {
    position: absolute;
    top: 6px; right: 6px;
    background: linear-gradient(135deg, #c86048, #a84832);
    color: #fff8f5;
    font-size: 8px; font-weight: 700;
    min-width: 14px; height: 14px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 50%;
    padding: 0 3px;
    border: 1.5px solid var(--card-bg);
    animation: pulse-badge 2s infinite;
}

@keyframes pulse-badge {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.1); }
}

/* ============================================
   DROPDOWNS
   ============================================ */

.dropdown-menu {
    display: none;
    position: absolute;
    right: 30px; top: 85px;
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    box-shadow: var(--shadow-lg);
    min-width: 280px;
    z-index: 1001;
    animation: slideDown 0.3s ease;
    overflow: hidden;
}
.dropdown-menu.show { display: block; }

@keyframes slideDown {
    from { opacity: 0; transform: translateY(-20px); }
    to   { opacity: 1; transform: translateY(0); }
}

.dropdown-menu ul { list-style: none; padding: 8px; margin: 0; }
.dropdown-menu ul li a {
    display: flex; align-items: center; gap: 12px;
    padding: 12px 16px;
    color: var(--text-color);
    text-decoration: none;
    border-radius: 8px;
    font-size: 14px; font-weight: 500;
    transition: all 0.2s ease;
}
.dropdown-menu ul li a:hover { background: var(--card-hover); color: var(--blue); }
.dropdown-menu ul li a span { font-size: 20px; }

#notification-list { max-height: 400px; overflow-y: auto; }
#notification-list li { border-bottom: 1px solid var(--border-color); }
#notification-list li:last-child { border-bottom: none; }
.notification-item { padding: 16px 20px; cursor: pointer; transition: background 0.2s ease; }
.notification-item:hover { background: var(--card-hover); }
.notification-item span { display: block; font-size: 14px; color: var(--text-color); margin-bottom: 4px; }
.notification-item small { font-size: 12px; color: var(--text-muted); }

/* Profile Dropdown */
#profileDropdown {
    display: none;
    position: absolute;
    right: 30px; top: 85px;
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    box-shadow: var(--shadow-lg);
    min-width: 280px;
    z-index: 1001;
    animation: slideDown 0.3s ease;
    overflow: hidden;
}

.dropdown-content { padding: 16px; }

.profile-info {
    display: flex; align-items: center; gap: 14px;
    padding: 16px;
    border-radius: 12px;
    background: var(--input-bg);
    margin-bottom: 12px;
    border: 1px solid var(--border-color);
}

.profile-avatar {
    width: 52px; height: 52px;
    border-radius: 50%; object-fit: cover;
    border: 3px solid var(--blue);
    box-shadow: 0 2px 8px rgba(90,127,74,0.2);
}

.profile-info h4 { font-size: 15px; font-weight: 600; color: var(--text-color); margin: 0 0 4px; }
.profile-info p  { font-size: 13px; color: var(--text-secondary); margin: 0; }
#profileDropdown hr { border: none; border-top: 1px solid var(--border-color); margin: 12px 0; }

#profileDropdown a {
    display: flex; align-items: center; gap: 12px;
    padding: 14px 16px;
    color: var(--text-color); text-decoration: none;
    border-radius: 10px;
    font-size: 14px; font-weight: 500;
    transition: all 0.2s ease;
    margin-bottom: 4px;
}
#profileDropdown a:hover { background: var(--card-hover); padding-left: 20px; color: var(--blue); }
#profileDropdown a.logout { color: var(--action-danger); }
#profileDropdown a.logout:hover { background: rgba(168,72,50,0.08); }
#profileDropdown a span { font-size: 22px; }

/* ============================================
   SIDEBAR
   ============================================ */

#sidebar {
    grid-area: sidebar;
    background: var(--card-bg);
    border-right: 1px solid var(--border-color);
    overflow-y: auto; overflow-x: hidden;
    height: 100vh;
    position: sticky; top: 0;
    transition: all 0.3s ease;
    z-index: 200;
}

#sidebar::-webkit-scrollbar { width: 6px; }
#sidebar::-webkit-scrollbar-track { background: transparent; }
#sidebar::-webkit-scrollbar-thumb { background: var(--border-color); border-radius: 3px; }
#sidebar::-webkit-scrollbar-thumb:hover { background: var(--text-muted); }

.sidebar-title {
    display: flex; align-items: center; justify-content: space-between;
    padding: 24px 24px 20px;
    border-bottom: 1px solid var(--border-color);
    position: sticky; top: 0;
    background: var(--card-bg);
    z-index: 10;
}

.sidebar-brand {
    display: flex; align-items: center; gap: 12px;
    font-size: 20px; font-weight: 700;
    color: var(--text-color);
}
.sidebar-brand .material-icons-outlined {
    font-size: 32px;
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.close-icon {
    display: none; cursor: pointer;
    padding: 8px; border-radius: 8px;
    transition: all 0.2s ease;
    color: var(--text-secondary);
}
.close-icon:hover { background: var(--card-hover); color: var(--action-danger); transform: rotate(90deg); }

.sidebar-list { list-style: none; padding: 16px 12px; margin: 0; }
.sidebar-list-item { margin-bottom: 4px; }

.sidebar-list-item a {
    display: flex; align-items: center; gap: 14px;
    padding: 14px 16px;
    color: var(--text-secondary); text-decoration: none;
    border-radius: 12px;
    font-size: 15px; font-weight: 500;
    transition: all 0.2s ease;
    position: relative; overflow: hidden;
}
.sidebar-list-item a::before {
    content: '';
    position: absolute; left: 0; top: 0;
    height: 100%; width: 4px;
    background: var(--blue);
    transform: translateX(-4px);
    transition: transform 0.2s ease;
}
.sidebar-list-item a:hover { background: var(--card-hover); color: var(--text-color); padding-left: 20px; }
.sidebar-list-item a:hover::before { transform: translateX(0); }
.sidebar-list-item.active a {
    background: linear-gradient(90deg, rgba(90,127,74,0.12), transparent);
    color: var(--blue); font-weight: 600; padding-left: 20px;
}
.sidebar-list-item.active a::before { transform: translateX(0); }
.sidebar-list-item a .material-icons-outlined { font-size: 24px; flex-shrink: 0; }

.sidebar-overlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(60,40,10,0.45);
    z-index: 199;
    backdrop-filter: blur(2px);
}
.sidebar-overlay.active { display: block; }

/* ============================================
   PAGE TITLE
   ============================================ */

.main-title { margin-bottom: 12px; }
.main-title h2 {
    font-size: 28px; font-weight: 700;
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.content-section > p {
    color: var(--text-muted);
    margin-bottom: 24px;
    font-size: 14px;
    line-height: 1.6;
}

/* ============================================
   TAB NAVIGATION
   ============================================ */

.tab-nav {
    display: flex;
    gap: 4px;
    margin-bottom: 24px;
    border-bottom: 2px solid var(--border-color);
    padding-bottom: 0;
}

.tab-button {
    padding: 12px 22px;
    background: transparent;
    color: var(--text-secondary);
    border: none;
    border-bottom: 3px solid transparent;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    font-family: inherit;
    transition: all 0.2s ease;
    margin-bottom: -2px;
    display: flex;
    align-items: center;
    gap: 7px;
    border-radius: 8px 8px 0 0;
}
.tab-button:hover {
    color: var(--text-color);
    background: var(--card-hover);
}
.tab-button.active {
    color: var(--blue);
    border-bottom-color: var(--blue);
    background: transparent;
}
.tab-button .material-icons-outlined { font-size: 18px; }

/* ============================================
   TAB PANES
   ============================================ */

.tab-pane { display: none; animation: fadeInUp 0.3s ease; }
.tab-pane.active { display: block; }

@keyframes fadeInUp {
    from { opacity: 0; transform: translateY(10px); }
    to   { opacity: 1; transform: translateY(0); }
}

/* ============================================
   CMS CARD
   ============================================ */

.card {
    background: var(--card-bg);
    border-radius: 16px;
    padding: 24px 28px;
    box-shadow: var(--shadow-sm);
    border: 1px solid var(--border-color);
}

.card-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--border-color);
}
.card-header .material-icons-outlined { font-size: 24px; color: var(--blue); }
.card-header h3 { font-size: 18px; font-weight: 700; color: var(--text-color); margin: 0; }

/* ============================================
   STATIC PAGES TABLE
   ============================================ */

.data-table-container {
    background: var(--card-bg);
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid var(--border-color);
}

.data-table { width: 100%; border-collapse: collapse; }

.data-table thead th {
    background: #f0ebe0;
    padding: 14px 20px;
    text-align: left;
    font-size: 11px; font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: var(--blue);
    border-bottom: 1px solid var(--border-color);
}

.data-table tbody tr { border-bottom: 1px solid #f0ebe0; transition: background 0.15s; }
.data-table tbody tr:hover { background: #f7f3ec; }
.data-table tbody tr:last-child { border-bottom: none; }

.data-table td {
    padding: 14px 20px;
    font-size: 14px;
    color: var(--text-color);
    vertical-align: middle;
}

.data-table td .action-button {
    padding: 7px 14px;
    font-size: 12px; font-weight: 600;
    border-radius: 8px;
    border: 1px solid #c4d9b4;
    background: #eef5e8;
    color: #3a6028;
    cursor: pointer;
    font-family: inherit;
    display: inline-flex; align-items: center; gap: 5px;
    transition: all 0.2s ease;
}
.data-table td .action-button:hover { background: #ddefd6; transform: translateY(-1px); }

/* ============================================
   BANNER TAB HEADER
   ============================================ */

.banner-tab-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    padding: 20px 24px;
    background: var(--card-bg);
    border-radius: 16px;
    border: 1px solid var(--border-color);
    box-shadow: var(--shadow-sm);
    gap: 16px;
}
.banner-tab-header p {
    margin: 0; font-size: 14px; color: var(--text-secondary);
}
.banner-tab-header .action-button {
    padding: 10px 20px;
    background: var(--gradient-primary);
    color: white;
    border: none;
    border-radius: 10px;
    cursor: pointer;
    font-size: 14px; font-weight: 600;
    font-family: inherit;
    transition: all 0.2s ease;
    display: inline-flex; align-items: center; gap: 7px;
    box-shadow: 0 4px 12px rgba(90, 127, 74, 0.22);
    white-space: nowrap;
}
.banner-tab-header .action-button:hover { filter: brightness(1.06); transform: translateY(-1px); }
.banner-tab-header .action-button .material-icons-outlined { font-size: 18px; }

/* ============================================
   BANNER GRID
   ============================================ */

.banner-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
    gap: 22px;
    margin-top: 4px;
}

/* ============================================
   BANNER CARD
   ============================================ */

.banner-card {
    background: var(--card-bg);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: var(--shadow-sm);
    transition: all 0.3s ease;
    border: 1px solid var(--border-color);
    display: flex;
    flex-direction: column;
}
.banner-card:hover {
    transform: translateY(-4px);
    box-shadow: var(--shadow-md);
    border-color: var(--blue);
}

.banner-image-container {
    width: 100%;
    height: 200px;
    overflow: hidden;
    background: var(--input-bg);
    position: relative;
}
.banner-image {
    width: 100%; height: 100%;
    object-fit: cover;
    transition: transform 0.3s ease;
}
.banner-card:hover .banner-image { transform: scale(1.05); }

.banner-details {
    padding: 16px 18px;
    display: flex;
    flex-direction: column;
    gap: 7px;
    flex: 1;
}
.banner-details h4 {
    font-size: 15px; font-weight: 600;
    color: var(--text-color); margin: 0; line-height: 1.4;
}
.banner-details p {
    font-size: 13px; color: var(--text-secondary);
    margin: 0; display: flex; align-items: center; gap: 5px;
}
.banner-details .material-icons-outlined { font-size: 15px; color: var(--text-muted); }
.banner-details a {
    color: var(--blue); text-decoration: none;
    word-break: break-all; transition: color 0.2s ease;
}
.banner-details a:hover { color: var(--blue-hover); text-decoration: underline; }

.banner-actions {
    display: flex;
    gap: 8px;
    margin-top: auto;
    padding: 12px 18px;
    border-top: 1px solid var(--border-color);
}
.banner-actions .action-button {
    flex: 1;
    font-size: 12px; font-weight: 600;
    padding: 8px 12px;
    border-radius: 8px;
    border: 1px solid transparent;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.2s ease;
    display: flex; align-items: center; justify-content: center; gap: 5px;
}
.banner-actions .action-button .material-icons-outlined { font-size: 15px; }

.banner-actions .action-button.edit {
    background: #eef5e8; color: #3a6028; border-color: #c4d9b4;
}
.banner-actions .action-button.edit:hover { background: #ddefd6; transform: translateY(-1px); }

.banner-actions .action-button.delete {
    background: #f8edeb; color: #8a3020; border-color: #e0bdb0;
}
.banner-actions .action-button.delete:hover { background: #f0d8d2; transform: translateY(-1px); }

/* ============================================
   EMPTY STATE
   ============================================ */

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: var(--text-muted);
    background: var(--card-bg);
    border-radius: 16px;
    border: 1px dashed var(--border-color);
}
.empty-state .material-icons-outlined {
    font-size: 60px; color: var(--blue);
    opacity: 0.25; margin-bottom: 14px; display: block;
}
.empty-state h4 { font-size: 17px; font-weight: 600; color: var(--text-secondary); margin-bottom: 8px; }
.empty-state p  { font-size: 14px; color: var(--text-muted); }

/* ============================================
   MODAL
   ============================================ */

.modal {
    display: none;
    position: fixed; inset: 0;
    z-index: 1000;
    background: rgba(46, 36, 22, 0.55);
    backdrop-filter: blur(3px);
    justify-content: center;
    align-items: center;
    padding: 20px;
    overflow: auto;
}
.modal.show { display: flex; }

.modal-content {
    background: var(--modal-bg-dark);
    padding: 28px 32px;
    border-radius: 20px;
    width: 100%; max-width: 540px;
    color: var(--text-color);
    position: relative;
    box-shadow: var(--shadow-lg);
    border: 1px solid var(--border-color);
    animation: modalIn 0.28s ease;
}

@keyframes modalIn {
    from { opacity: 0; transform: translateY(-20px) scale(0.97); }
    to   { opacity: 1; transform: translateY(0)    scale(1); }
}

.modal-content h3 {
    font-size: 20px; font-weight: 700;
    margin-bottom: 20px;
    color: var(--text-color);
    padding-bottom: 14px;
    border-bottom: 1px solid var(--border-color);
}

.close-btn {
    position: absolute;
    top: 18px; right: 20px;
    background: var(--card-hover);
    border: 1px solid var(--border-color);
    width: 32px; height: 32px;
    border-radius: 8px;
    cursor: pointer;
    color: var(--text-secondary);
    display: flex; align-items: center; justify-content: center;
    font-size: 20px; line-height: 1;
    transition: all 0.2s ease;
}
.close-btn:hover {
    color: var(--action-danger);
    border-color: #e0bdb0;
    background: #f8edeb;
    transform: rotate(90deg);
}

/* Modal form labels */
.modal label {
    display: block;
    font-size: 11px; font-weight: 700;
    color: var(--text-secondary);
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-bottom: 6px;
    margin-top: 16px;
}
.modal label:first-of-type { margin-top: 0; }

/* Modal inputs */
.modal input[type="text"],
.modal input[type="url"],
.modal textarea {
    width: 100%;
    padding: 11px 14px;
    border-radius: 10px;
    border: 1px solid var(--border-color);
    background: var(--input-bg);
    color: var(--text-color);
    font-size: 14px;
    font-family: inherit;
    transition: border-color 0.2s, box-shadow 0.2s;
}
.modal input[type="text"]:focus,
.modal input[type="url"]:focus,
.modal textarea:focus {
    outline: none;
    border-color: var(--blue);
    box-shadow: 0 0 0 3px rgba(90, 127, 74, 0.12);
    background: var(--card-bg);
}
.modal input::placeholder,
.modal textarea::placeholder { color: var(--text-muted); }
.modal textarea { resize: vertical; min-height: 120px; }
.modal input[type="file"] { display: none; }

/* Image preview */
.image-preview-container { margin-top: 8px; }

.image-preview {
    width: 100%; height: 180px;
    background: var(--input-bg);
    display: flex; justify-content: center; align-items: center;
    border-radius: 10px;
    overflow: hidden;
    cursor: pointer;
    border: 2px dashed var(--border-color);
    transition: all 0.2s ease;
    margin-bottom: 10px;
}
.image-preview:hover { border-color: var(--blue); background: var(--card-hover); }
.image-preview img { max-width: 100%; max-height: 100%; object-fit: contain; }
.image-preview .material-icons-outlined { font-size: 44px; color: var(--text-muted); }

.image-upload-label {
    display: inline-block;
    padding: 8px 16px;
    background: var(--gradient-primary);
    color: white;
    border-radius: 8px;
    cursor: pointer;
    font-size: 13px; font-weight: 600;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(90, 127, 74, 0.2);
}
.image-upload-label:hover { filter: brightness(1.06); transform: translateY(-1px); }

/* Modal button group */
.button-group {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 24px;
}

.button-group .action-button {
    padding: 10px 20px;
    font-size: 14px; font-weight: 600;
    border-radius: 10px;
    border: 1px solid transparent;
    cursor: pointer;
    font-family: inherit;
    display: inline-flex; align-items: center; gap: 6px;
    transition: all 0.2s ease;
}

.button-group .action-button:not(.delete):not(.cancel) {
    background: var(--gradient-primary);
    color: white;
    box-shadow: 0 4px 12px rgba(90, 127, 74, 0.22);
}
.button-group .action-button:not(.delete):not(.cancel):hover {
    filter: brightness(1.06);
    transform: translateY(-1px);
}

.button-group .action-button.cancel {
    background: var(--card-hover);
    color: var(--text-secondary);
    border-color: var(--border-color);
}
.button-group .action-button.cancel:hover {
    background: var(--border-color);
    color: var(--text-color);
}

.button-group .action-button.delete {
    background: #f8edeb; color: #8a3020; border-color: #e0bdb0;
}
.button-group .action-button.delete:hover { background: #f0d8d2; }

/* Delete confirmation modal */
#deleteConfirmationModal .modal-content p {
    color: var(--text-secondary);
    font-size: 14px;
    line-height: 1.6;
    margin: 14px 0 22px;
}

/* ============================================
   RESPONSIVE
   ============================================ */

@media (max-width: 1024px) {
    .banner-grid { grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); }
}

@media (max-width: 768px) {
    .banner-grid { grid-template-columns: 1fr; }
    .banner-tab-header {
        flex-direction: column;
        align-items: flex-start;
    }
    .banner-tab-header .action-button { width: 100%; justify-content: center; }
    .modal-content { padding: 22px 18px; }
    .tab-button { padding: 10px 16px; font-size: 13px; }
    .tab-button .material-icons-outlined { font-size: 16px; }
}
</style>
</head>
<body class="dark-theme">
    <div class="grid-container">
        <header class="header">
            <div class="menu-icon" onclick="openSidebar()">
                <span class="material-icons-outlined">menu</span>
            </div>
            <div class="header-left"></div>
            <div class="header-right">
                <div class="header-icon" id="notification-icon" onclick="toggleDropdown('notificationDropdown')">
                    <span class="material-icons-outlined">notifications</span>
                    <span class="notification-badge" style="display:none">0</span>
                </div>
                <div class="header-icon" id="profile-icon" onclick="toggleDropdown('profileDropdown')">
                    <span class="material-icons-outlined">account_circle</span>
                </div>
            </div>
        </header>

        <div id="profileDropdown" class="dropdown-menu">
            <div class="dropdown-content">
                <div class="profile-info">
                    <img src="assets/default-avatar.png" alt="Profile" class="profile-avatar">
                    <div>
                        <h4 style="margin: 0; color: var(--text-color);"><?php echo $userName; ?></h4>
                        <p style="font-size: 0.9em; color: var(--text-secondary); margin: 0;">Administrator</p>
                    </div>
                </div>
                <hr>
                <a href="profile_admin.php"><span class="material-icons-outlined">account_circle</span> My Profile</a>
                <a href="accountsettings.php"><span class="material-icons-outlined">settings</span> Settings</a>
                <a href="logout.php" class="logout"><span class="material-icons-outlined">logout</span> Logout</a>
            </div>
        </div>

      <!-- Notifications -->
      <?php include __DIR__ . '/includes/notification_panel.php'; ?>

    </header>

    <!-- Sidebar -->
    <aside id="sidebar">
      <div class="sidebar-title">
        <div class="sidebar-brand">
          <span class="material-icons-outlined">storefront</span> Admin Panel
        </div>
        <span class="material-icons-outlined close-icon" onclick="closeSidebar()">close</span>
      </div>

      <ul class="sidebar-list">
        <li class="sidebar-list-item"><a href="dashboard.php"><span class="material-icons-outlined">dashboard</span> Dashboard</a></li>
        <li class="sidebar-list-item"><a href="products_admin.php"><span class="material-icons-outlined">inventory_2</span> Product</a></li>
        <li class="sidebar-list-item"><a href="inventory.php"><span class="material-icons-outlined">leaderboard</span> Inventory</a></li>
        <li class="sidebar-list-item"><a href="orders.php"><span class="material-icons-outlined">shopping_cart</span> Orders</a></li>
        <li class="sidebar-list-item"><a href="users.php"><span class="material-icons-outlined">group</span> Users</a></li>
        <li class="sidebar-list-item"><a href="reviews.php"><span class="material-icons-outlined">rate_review</span> Reviews</a></li>
        <li class="sidebar-list-item"><a href="reports.php"><span class="material-icons-outlined">bar_chart</span> Reports</a></li>
        <li class="sidebar-list-item"><a href="cms.php"><span class="material-icons-outlined">web</span> CMS</a></li>
      </ul>
    </aside>

    <main class="main-container">
      <section id="cms-content" class="content-section active">
        <div class="main-title">
          <h2>CONTENT MANAGEMENT SYSTEM</h2>
        </div>
        <p style="color: var(--text-secondary); margin-bottom: 24px;">Manage your website's static pages and promotional banners.</p>

        <div class="tab-nav">
          <button class="tab-button active" onclick="switchTab('static-pages-tab')">
            <span class="material-icons-outlined">description</span>
            Static Pages
          </button>
        </div>

        <!-- Static Pages Tab -->
        <div id="static-pages-tab" class="tab-pane active">
          <div class="card">
            <div class="card-header">
              <span class="material-icons-outlined">description</span>
              <h3>Manage Static Pages</h3>
            </div>
            <div class="data-table-container" style="box-shadow: none; border: none;">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>Page Title</th>
                    <th style="text-align: right; width: 120px;">Actions</th>
                  </tr>
                </thead>
                <tbody id="staticPagesTableBody">
                  <!-- Dynamic content -->
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>
    </main>
  </div>

  <!-- Edit Static Page Modal -->
  <div id="editStaticPageModal" class="modal">
    <div class="modal-content">
      <span class="close-btn" onclick="closeModal('editStaticPageModal')">&times;</span>
      <h3 id="editStaticPageTitle">Edit Page</h3>
      <form id="editStaticPageForm">
        <input type="hidden" id="editStaticPageId" name="id" />
        <label for="editStaticPageContent">Page Content</label>
        <textarea id="editStaticPageContent" name="content" rows="15" placeholder="Enter page content..."></textarea>
        <div class="button-group">
          <button type="button" class="action-button cancel" onclick="closeModal('editStaticPageModal')">Cancel</button>
          <button type="submit" class="action-button">Save Changes</button>
        </div>
      </form>
    </div>
  </div>

  <script src="cms.js?v=<?= time() ?>"></script>
  <script src="common.js"></script>
</body>
</html>