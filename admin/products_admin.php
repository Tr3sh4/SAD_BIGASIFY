<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    header("Location: /auth/login.php");
    exit;
}
enforce_admin_idle_timeout();

require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);
if ($conn->connect_error) die("DB Connection failed: " . $conn->connect_error);

$userName  = $_SESSION['first_name'] ?? $_SESSION['username'] ?? 'Admin';
$userEmail = $_SESSION['email'] ?? 'admin@bigasify.com';

// All products newest first
$sql    = "SELECT * FROM products ORDER BY id DESC";
$result = $conn->query($sql);

// Unique categories
$category_result = $conn->query("SELECT DISTINCT category FROM products ORDER BY category ASC");
$categories = [];
if ($category_result && $category_result->num_rows > 0) {
    while ($r = $category_result->fetch_assoc()) $categories[] = htmlspecialchars($r['category']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Product Management — Admin Panel</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/icon?family=Material+Icons+Outlined" rel="stylesheet">
  <link rel="stylesheet" href="style.css?v=<?= time() ?>">
  <link rel="stylesheet" href="dashboard.css?v=<?= time() ?>">
<style>
/* ============================================
   PRODUCT PAGE — EARTH TONE THEME (matches dashboard)
   ============================================ */

/* Re-use dashboard variables */
:root {
    --main-bg: #f2ede4;
    --card-bg: #faf7f2;
    --card-hover: #f0ebe0;
    --text-color: #2e2416;
    --text-secondary: #6b5c47;
    --text-muted: #a8957e;
    --border-color: #ddd0bb;
    --blue: #5a7f4a;
    --blue-hover: #446038;
    --input-bg: #f5f0e6;
    --action-success: #6b9a52;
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

/* ---- Page Header ---- */
.page-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 28px;
    flex-wrap: wrap;
    gap: 16px;
}

.page-heading .main-title h2 {
    font-size: 28px;
    font-weight: 700;
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    margin: 0 0 4px 0;
}

.page-sub {
    font-size: 14px;
    color: var(--text-muted);
    margin: 0;
}

/* ---- Add Button ---- */
.btn-add-product {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--gradient-primary);
    color: #fff;
    border: none;
    border-radius: 12px;
    padding: 12px 22px;
    font-family: 'Inter', sans-serif;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: 0 4px 12px rgba(90,127,74,0.25);
    white-space: nowrap;
    text-decoration: none;
}

.btn-add-product:hover {
    filter: brightness(1.07);
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(90,127,74,0.35);
}

.btn-add-product .material-icons-outlined { font-size: 20px; }

/* ---- Filter Card ---- */
.filter-card {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    padding: 20px 24px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-sm);
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
    align-items: flex-end;
}

.filter-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
    flex: 1;
    min-width: 160px;
}

.filter-group label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: var(--text-secondary);
}

.filter-input,
.filter-select {
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    color: var(--text-color);
    font-family: 'Inter', sans-serif;
    font-size: 14px;
    padding: 10px 14px;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.filter-input:focus,
.filter-select:focus {
    border-color: var(--blue);
    box-shadow: 0 0 0 3px rgba(90,127,74,0.12);
}

.filter-input::placeholder { color: var(--text-muted); }

.btn-reset {
    background: var(--card-hover);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    color: var(--text-secondary);
    padding: 10px 16px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-family: 'Inter', sans-serif;
    font-size: 13px;
    font-weight: 500;
    transition: all 0.2s;
    align-self: flex-end;
}

.btn-reset:hover {
    color: var(--blue);
    border-color: var(--blue);
    background: #eef5e8;
}

/* ---- Table Card ---- */
.table-card {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: var(--shadow-md);
}

.data-table {
    width: 100%;
    border-collapse: collapse;
}

.data-table thead th {
    background: #f0ebe0;
    padding: 14px 18px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: var(--blue);
    text-align: left;
    border-bottom: 1px solid var(--border-color);
    white-space: nowrap;
}

.data-table tbody tr {
    border-bottom: 1px solid #f0ebe0;
    transition: background 0.15s;
}

.data-table tbody tr:hover { background: #f7f3ec; }
.data-table tbody tr:last-child { border-bottom: none; }

.data-table td {
    padding: 14px 18px;
    font-size: 14px;
    color: var(--text-color);
    vertical-align: middle;
}

/* ---- Product Thumbnail ---- */
.product-thumb {
    width: 54px;
    height: 54px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid var(--border-color);
    box-shadow: var(--shadow-sm);
    cursor: pointer;
    transition: transform 0.2s;
}

.product-thumb:hover { transform: scale(1.08); }

.no-img {
    width: 54px;
    height: 54px;
    background: var(--input-bg);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    color: var(--text-muted);
    border: 1px dashed var(--border-color);
    text-align: center;
}

.product-name-cell { font-weight: 600; max-width: 200px; }

/* ---- Price ---- */
.price-cell {
    font-weight: 700;
    color: var(--blue);
    font-size: 15px;
}

.sack-label {
    font-size: 11px;
    color: var(--text-muted);
    font-weight: 400;
}

/* ---- Stock ---- */
.stock-high { color: #4a7038; font-weight: 600; }
.stock-med  { color: var(--action-warning); font-weight: 600; }
.stock-low  { color: var(--action-danger);  font-weight: 700; }

/* ---- Status Badge ---- */
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.5px;
}

.status-active      { background: #eef5e8; color: #3a6028; border: 1px solid #c4d9b4; }
.status-deactivated { background: #f8edeb; color: #8a3020; border: 1px solid #e0bdb0; }

/* ---- Action Buttons ---- */
.action-group { display: flex; gap: 6px; flex-wrap: nowrap; }

.act-btn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 7px 13px;
    border-radius: 8px;
    border: 1px solid transparent;
    font-family: 'Inter', sans-serif;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    white-space: nowrap;
}

.act-btn .material-icons-outlined { font-size: 14px; }

.act-edit       { background: #eef5e8; color: #3a6028; border-color: #c4d9b4; }
.act-edit:hover { background: #ddefd6; transform: translateY(-1px); box-shadow: var(--shadow-sm); }

.act-deactivate       { background: #f7f0e2; color: #8a6828; border-color: #ddc898; }
.act-deactivate:hover { background: #f0e4c8; transform: translateY(-1px); }

.act-reactivate       { background: #e8f4ee; color: #2e6e54; border-color: #aed4c0; }
.act-reactivate:hover { background: #d6ece1; transform: translateY(-1px); }

.act-delete       { background: #f8edeb; color: #8a3020; border-color: #e0bdb0; }
.act-delete:hover { background: #f0d9d4; transform: translateY(-1px); }

/* ---- Empty State ---- */
.empty-row td {
    text-align: center;
    padding: 60px 20px;
    color: var(--text-muted);
}

.empty-icon { font-size: 48px; margin-bottom: 10px; }

/* ---- Modals ---- */
.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(46,36,22,0.55);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    padding: 20px;
    backdrop-filter: blur(3px);
}

.modal.open { display: flex; }

.modal-box {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 20px;
    width: 100%;
    max-width: 560px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: var(--shadow-lg);
    animation: modalIn 0.28s ease;
}

@keyframes modalIn {
    from { opacity: 0; transform: translateY(24px) scale(.97); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

.modal-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 22px 26px 18px;
    border-bottom: 1px solid var(--border-color);
}

.modal-head h3 {
    font-size: 18px;
    font-weight: 700;
    color: var(--text-color);
    margin: 0;
}

.modal-head h3 span {
    background: var(--gradient-primary);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.modal-close {
    background: var(--card-hover);
    border: 1px solid var(--border-color);
    width: 32px; height: 32px;
    border-radius: 8px;
    cursor: pointer;
    color: var(--text-secondary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    transition: all 0.2s;
}

.modal-close:hover { color: var(--action-danger); border-color: #e0bdb0; background: #f8edeb; }

.modal-body { padding: 22px 26px; }

.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }

.form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 16px;
}

.form-group:last-child { margin-bottom: 0; }

.form-group label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: var(--text-secondary);
}

.form-group label .req { color: var(--action-danger); margin-left: 2px; }

.form-control {
    background: var(--input-bg);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    color: var(--text-color);
    font-family: 'Inter', sans-serif;
    font-size: 14px;
    padding: 11px 14px;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
    width: 100%;
}

.form-control:focus {
    border-color: var(--blue);
    box-shadow: 0 0 0 3px rgba(90,127,74,0.12);
}

.form-control::placeholder { color: var(--text-muted); opacity: 0.8; }
textarea.form-control { resize: vertical; min-height: 80px; }

.form-hint { font-size: 11px; color: var(--text-muted); margin-top: 3px; }

.modal-foot {
    padding: 16px 26px 22px;
    border-top: 1px solid var(--border-color);
    display: flex;
    gap: 10px;
    justify-content: flex-end;
}

.btn-cancel {
    background: var(--card-hover);
    border: 1px solid var(--border-color);
    color: var(--text-secondary);
    border-radius: 10px;
    padding: 10px 20px;
    font-family: 'Inter', sans-serif;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.2s;
}

.btn-cancel:hover { color: var(--text-color); border-color: var(--text-muted); }

.btn-submit {
    background: var(--gradient-primary);
    color: #fff;
    border: none;
    border-radius: 10px;
    padding: 10px 22px;
    font-family: 'Inter', sans-serif;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    transition: all 0.2s;
    box-shadow: 0 3px 10px rgba(90,127,74,0.2);
}

.btn-submit:hover { filter: brightness(1.06); transform: translateY(-1px); }
.btn-submit .material-icons-outlined { font-size: 16px; }

/* ---- Toast ---- */
.toast {
    position: fixed;
    top: 84px;
    right: 26px;
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    color: var(--text-color);
    padding: 14px 20px;
    border-radius: 12px;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    box-shadow: var(--shadow-lg);
    z-index: 2000;
    animation: toastIn 0.3s ease;
}

@keyframes toastIn {
    from { opacity: 0; transform: translateX(30px); }
    to   { opacity: 1; transform: translateX(0); }
}

.toast.success { border-color: #c4d9b4; }
.toast.error   { border-color: #e0bdb0; }

/* ---- Profile Dropdown ---- */
#profileDropdown {
    display: none;
    position: absolute;
    right: 30px;
    top: 85px;
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 16px;
    box-shadow: var(--shadow-lg);
    min-width: 280px;
    z-index: 1001;
    animation: slideDown 0.3s ease;
    overflow: hidden;
}

@keyframes slideDown {
    from { opacity: 0; transform: translateY(-20px); }
    to   { opacity: 1; transform: translateY(0); }
}

.dropdown-content { padding: 16px; }

.profile-info {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 16px;
    border-radius: 12px;
    background: var(--input-bg);
    margin-bottom: 12px;
    border: 1px solid var(--border-color);
}

.profile-avatar {
    width: 52px; height: 52px;
    border-radius: 50%;
    object-fit: cover;
    border: 3px solid var(--blue);
    box-shadow: 0 2px 8px rgba(90,127,74,0.2);
}

.profile-info h4 { font-size: 15px; font-weight: 600; color: var(--text-color); margin: 0 0 4px; }
.profile-info p  { font-size: 13px; color: var(--text-secondary); margin: 0; }

#profileDropdown hr { border: none; border-top: 1px solid var(--border-color); margin: 12px 0; }

#profileDropdown a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    color: var(--text-color);
    text-decoration: none;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 500;
    transition: all 0.2s;
    margin-bottom: 4px;
}

#profileDropdown a:hover { background: var(--card-hover); padding-left: 20px; color: var(--blue); }
#profileDropdown a.logout { color: var(--action-danger); }
#profileDropdown a.logout:hover { background: rgba(168,72,50,0.08); color: var(--action-danger); }
#profileDropdown a span { font-size: 22px; }

/* ---- Responsive ---- */
@media (max-width: 900px) {
    .form-row { grid-template-columns: 1fr; }
    .filter-card { flex-direction: column; }
    .page-heading { flex-direction: column; align-items: stretch; }
    .btn-add-product { justify-content: center; }
}
</style>
</head>
<body class="dark-theme">

<div class="grid-container">

  <!-- ============ HEADER ============ -->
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

  <!-- Profile Dropdown -->
  <div id="profileDropdown">
    <div class="dropdown-content">
      <div class="profile-info">
        <img src="assets/default-avatar.png" alt="Profile" class="profile-avatar">
        <div>
          <h4><?= htmlspecialchars($userName) ?></h4>
          <p>Administrator</p>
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

  <!-- ============ SIDEBAR ============ -->
  <aside id="sidebar">
    <div class="sidebar-title">
      <div class="sidebar-brand">
        <span class="material-icons-outlined">storefront</span> Admin Panel
      </div>
      <span class="material-icons-outlined close-icon" onclick="closeSidebar()">close</span>
    </div>

    <ul class="sidebar-list">
      <li class="sidebar-list-item"><a href="dashboard.php"><span class="material-icons-outlined">dashboard</span> Dashboard</a></li>
      <li class="sidebar-list-item active"><a href="products_admin.php"><span class="material-icons-outlined">inventory_2</span> Product</a></li>
      <li class="sidebar-list-item"><a href="inventory.php"><span class="material-icons-outlined">leaderboard</span> Inventory</a></li>
      <li class="sidebar-list-item"><a href="orders.php"><span class="material-icons-outlined">shopping_cart</span> Orders</a></li>
      <li class="sidebar-list-item"><a href="users.php"><span class="material-icons-outlined">group</span> Users</a></li>
      <li class="sidebar-list-item"><a href="reviews.php"><span class="material-icons-outlined">rate_review</span> Reviews</a></li>
      <li class="sidebar-list-item"><a href="reports.php"><span class="material-icons-outlined">bar_chart</span> Reports</a></li>
      <li class="sidebar-list-item"><a href="forecasting.php"><span class="material-icons-outlined">query_stats</span> Forecasting</a></li>
      <li class="sidebar-list-item"><a href="cms.php"><span class="material-icons-outlined">web</span> CMS</a></li>
    </ul>
  </aside>

  <!-- ============ MAIN ============ -->
  <main class="main-container fade-in-up">

    <!-- Page Heading -->
    <div class="page-heading">
      <div class="main-title">
        <h2>PRODUCTS</h2>
        <p class="page-sub">Manage your rice varieties — all sold by 50kg sack</p>
      </div>
      <button class="btn-add-product" onclick="openModal('addModal')">
        <span class="material-icons-outlined">add</span>
        Add Rice Variety
      </button>
    </div>

    <!-- Filters -->
    <div class="filter-card">
      <div class="filter-group">
        <label>Search</label>
        <input type="text" id="productSearch" class="filter-input" placeholder="Search by name or category…" oninput="filterTable()">
      </div>
      <div class="filter-group">
        <label>Category</label>
        <select id="categoryFilter" class="filter-select" onchange="filterTable()">
          <option value="">All Categories</option>
          <?php foreach($categories as $cat): ?>
            <option value="<?= $cat ?>"><?= $cat ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="filter-group">
        <label>Status</label>
        <select id="statusFilter" class="filter-select" onchange="filterTable()">
          <option value="">All</option>
          <option value="active">Active</option>
          <option value="deactivated">Deactivated</option>
        </select>
      </div>
      <button class="btn-reset" onclick="resetFilters()">
        <span class="material-icons-outlined">refresh</span> Reset
      </button>
    </div>

    <!-- Table -->
    <div class="table-card">
      <table class="data-table">
        <thead>
          <tr>
            <th>Image</th>
            <th>Product Name</th>
            <th>Category</th>
            <th>Price / Sack</th>
            <th>Stock (sacks)</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody id="productTableBody">
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()):
              $img_name = htmlspecialchars($row['image'] ?? '');
              if (!empty($img_name)) {
                $imagePath = (filter_var($img_name, FILTER_VALIDATE_URL)) ? $img_name : "uploads/".$img_name;
              } else {
                $imagePath = null;
              }
              $is_active    = (int)($row['status'] ?? 1) === 1;
              $status_text  = $is_active ? 'Active' : 'Deactivated';
              $status_class = $is_active ? 'status-active' : 'status-deactivated';
              $action_text  = $is_active ? 'Deactivate' : 'Reactivate';
              $action_class = $is_active ? 'act-deactivate' : 'act-reactivate';
              $action_icon  = $is_active ? 'block' : 'check_circle';
              $stock        = (int)($row['stock'] ?? 0);
              $stock_class  = $stock > 20 ? 'stock-high' : ($stock > 5 ? 'stock-med' : 'stock-low');
            ?>
            <tr data-category="<?= htmlspecialchars($row['category']) ?>"
                data-status="<?= $is_active ? 'active' : 'deactivated' ?>">
              <td>
                <?php if($imagePath): ?>
                  <img src="<?= $imagePath ?>" class="product-thumb" alt="<?= htmlspecialchars($row['name']) ?>">
                <?php else: ?>
                  <div class="no-img">No<br>Img</div>
                <?php endif; ?>
              </td>
              <td class="product-name-cell"><?= htmlspecialchars($row['name']) ?></td>
              <td><?= htmlspecialchars($row['category']) ?></td>
              <td class="price-cell">
                ₱<?= number_format($row['price'], 2) ?>
                <span class="sack-label"> /50kg</span>
              </td>
              <td class="<?= $stock_class ?>"><?= $stock ?></td>
              <td>
                <span class="status-badge <?= $status_class ?>">
                  <?= $is_active ? '●' : '○' ?> <?= $status_text ?>
                </span>
              </td>
              <td>
                <div class="action-group">
                  <button class="act-btn act-edit"
                    onclick="openEditModal(
                      <?= $row['id'] ?>,
                      '<?= addslashes(htmlspecialchars($row['name'])) ?>',
                      '<?= addslashes(htmlspecialchars($row['category'] ?? '')) ?>',
                      '<?= addslashes(htmlspecialchars($row['subcategory'] ?? '')) ?>',
                      <?= $row['price'] ?>,
                      <?= $row['stock'] ?>,
                      `<?= addslashes(htmlspecialchars($row['description'] ?? '')) ?>`
                    )">
                    <span class="material-icons-outlined">edit</span> Edit
                  </button>
                  <button class="act-btn <?= $action_class ?>"
                    onclick="confirmStatusChange(<?= $row['id'] ?>, '<?= $action_text ?>')">
                    <span class="material-icons-outlined"><?= $action_icon ?></span>
                    <?= $action_text ?>
                  </button>
                  <button class="act-btn act-delete"
                    onclick="confirmDelete(<?= $row['id'] ?>)">
                    <span class="material-icons-outlined">delete</span>
                  </button>
                </div>
              </td>
            </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr class="empty-row" id="no-products-row">
              <td colspan="7">
                <div class="empty-icon">🌾</div>
                <div>No rice products found</div>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  </main>
</div>

<!-- ============ ADD PRODUCT MODAL ============ -->
<div id="addModal" class="modal">
  <div class="modal-box">
    <div class="modal-head">
      <h3>Add <span>Rice Variety</span></h3>
      <button class="modal-close" onclick="closeModal('addModal')">✕</button>
    </div>
    <form action="add_product.php" method="POST" enctype="multipart/form-data">
      <div class="modal-body">
        <div class="form-group">
          <label>Product Name <span class="req">*</span></label>
          <input type="text" name="name" class="form-control" required placeholder="e.g., Sinandomeng Premium (50kg)">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Category <span class="req">*</span></label>
            <input type="text" name="category" class="form-control" required placeholder="e.g., Premium White">
          </div>
          <div class="form-group">
            <label>Subcategory</label>
            <input type="text" name="subcategory" class="form-control" placeholder="e.g., Heirloom, Organic">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Price per Sack (₱) <span class="req">*</span></label>
            <input type="number" step="0.01" name="price" class="form-control" required placeholder="0.00">
            <div class="form-hint">Price for one 50kg sack</div>
          </div>
          <div class="form-group">
            <label>Stock (sacks) <span class="req">*</span></label>
            <input type="number" name="stock" class="form-control" required placeholder="0">
            <div class="form-hint">Number of 50kg sacks available</div>
          </div>
        </div>
        <div class="form-group">
          <label>Description</label>
          <textarea name="description" class="form-control" rows="3" placeholder="Describe this rice variety — origin, texture, best use…"></textarea>
        </div>
        <div class="form-group">
          <label>Product Image</label>
          <input type="file" name="image" class="form-control" accept="image/*">
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-cancel" onclick="closeModal('addModal')">Cancel</button>
        <button type="submit" class="btn-submit">
          <span class="material-icons-outlined">save</span> Save Product
        </button>
      </div>
    </form>
  </div>
</div>

<!-- ============ EDIT PRODUCT MODAL ============ -->
<div id="editModal" class="modal">
  <div class="modal-box">
    <div class="modal-head">
      <h3>Edit <span>Rice Variety</span></h3>
      <button class="modal-close" onclick="closeModal('editModal')">✕</button>
    </div>
    <form action="update_product.php" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="id" id="editId">
      <div class="modal-body">
        <div class="form-group">
          <label>Product Name <span class="req">*</span></label>
          <input type="text" name="name" id="editName" class="form-control" required>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Category <span class="req">*</span></label>
            <input type="text" name="category" id="editCategory" class="form-control" required>
          </div>
          <div class="form-group">
            <label>Subcategory</label>
            <input type="text" name="subcategory" id="editSubcategory" class="form-control">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Price per Sack (₱) <span class="req">*</span></label>
            <input type="number" step="0.01" name="price" id="editPrice" class="form-control" required>
          </div>
          <div class="form-group">
            <label>Stock (sacks) <span class="req">*</span></label>
            <input type="number" name="stock" id="editStock" class="form-control" required>
          </div>
        </div>
        <div class="form-group">
          <label>Description</label>
          <textarea name="description" id="editDescription" class="form-control" rows="3"></textarea>
        </div>
        <div class="form-group">
          <label>Upload New Image (optional)</label>
          <input type="file" name="image" class="form-control" accept="image/*">
        </div>
      </div>
      <div class="modal-foot">
        <button type="button" class="btn-cancel" onclick="closeModal('editModal')">Cancel</button>
        <button type="submit" class="btn-submit">
          <span class="material-icons-outlined">update</span> Update Product
        </button>
      </div>
    </form>
  </div>
</div>

<script src="common.js"></script>
<script>
/* ---- Modals ---- */
function openModal(id) {
    document.getElementById(id).classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeModal(id) {
    document.getElementById(id).classList.remove('open');
    document.body.style.overflow = '';
}
window.addEventListener('click', e => {
    document.querySelectorAll('.modal.open').forEach(m => {
        if (e.target === m) { m.classList.remove('open'); document.body.style.overflow = ''; }
    });
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal.open').forEach(m => m.classList.remove('open'));
        document.body.style.overflow = '';
    }
});

/* ---- Profile dropdown ---- */
function toggleDropdown(id) {
    const el = document.getElementById(id);
    const isVisible = el.style.display === 'block';
    document.querySelectorAll('#profileDropdown, .dropdown-menu').forEach(d => d.style.display = 'none');
    if (!isVisible) el.style.display = 'block';
}
document.addEventListener('click', e => {
    if (!e.target.closest('#profile-icon, #profileDropdown, #notification-icon, .dropdown-menu')) {
        document.querySelectorAll('#profileDropdown, .dropdown-menu').forEach(d => d.style.display = 'none');
    }
});

/* ---- Edit modal ---- */
function openEditModal(id, name, category, subcategory, price, stock, description) {
    document.getElementById('editId').value          = id;
    document.getElementById('editName').value        = name;
    document.getElementById('editCategory').value    = category;
    document.getElementById('editSubcategory').value = subcategory;
    document.getElementById('editPrice').value       = price;
    document.getElementById('editStock').value       = stock;
    document.getElementById('editDescription').value = description;
    openModal('editModal');
}

/* ---- Confirm actions ---- */
function confirmDelete(id) {
    if (confirm('Delete this rice product permanently? This cannot be undone.'))
        window.location.href = 'delete_product.php?id=' + id;
}
function confirmStatusChange(id, actionText) {
    if (confirm(`Are you sure you want to ${actionText.toLowerCase()} this product?`)) {
        const action = actionText.toLowerCase() === 'deactivate' ? 'deactivate' : 'activate';
        window.location.href = `deactivate_product.php?id=${id}&action=${action}`;
    }
}

/* ---- Filter table ---- */
function filterTable() {
    const q   = document.getElementById('productSearch').value.toLowerCase();
    const cat = document.getElementById('categoryFilter').value.toLowerCase();
    const st  = document.getElementById('statusFilter').value.toLowerCase();
    const rows = document.querySelectorAll('#productTableBody tr:not(.empty-row)');
    let visible = 0;

    rows.forEach(row => {
        const name   = (row.cells[1]?.textContent || '').toLowerCase();
        const rowCat = (row.dataset.category || '').toLowerCase();
        const rowSt  = (row.dataset.status || '').toLowerCase();
        const match  = name.includes(q) && (!cat || rowCat === cat) && (!st || rowSt === st);
        row.style.display = match ? '' : 'none';
        if (match) visible++;
    });

    let emptyRow = document.getElementById('no-products-row');
    if (!emptyRow) {
        const tbody = document.querySelector('#productTableBody');
        const r = tbody.insertRow(); r.id = 'no-products-row'; r.className = 'empty-row';
        const c = r.insertCell(); c.colSpan = 7;
        c.innerHTML = '<div class="empty-icon">🌾</div><div>No products match your filters</div>';
        emptyRow = r;
    }
    emptyRow.style.display = visible === 0 ? '' : 'none';
}

function resetFilters() {
    document.getElementById('productSearch').value = '';
    document.getElementById('categoryFilter').value = '';
    document.getElementById('statusFilter').value = '';
    filterTable();
}

/* ---- Toast ---- */
function showToast(msg, type = 'success') {
    const t = document.createElement('div');
    t.className = `toast ${type}`;
    const icon = type === 'success' ? 'check_circle' : 'error';
    const color = type === 'success' ? '#4a7038' : '#8a3020';
    t.innerHTML = `<span class="material-icons-outlined" style="font-size:18px;color:${color}">${icon}</span>${msg}`;
    document.body.appendChild(t);
    setTimeout(() => { t.style.transition = 'opacity .3s'; t.style.opacity = '0'; setTimeout(() => t.remove(), 300); }, 4000);
}

/* ---- URL param alerts ---- */
const params = new URLSearchParams(window.location.search);
if (params.get('success')) { showToast(params.get('message') || 'Operation successful!', 'success'); window.history.replaceState({}, '', ' '); }
if (params.get('error'))   { showToast(params.get('message') || 'An error occurred.', 'error'); window.history.replaceState({}, '', ' '); }

/* ---- Init: hide empty row if products exist ---- */
document.addEventListener('DOMContentLoaded', () => {
    const rows = document.querySelectorAll('#productTableBody tr:not(.empty-row)');
    const emptyRow = document.getElementById('no-products-row');
    if (rows.length > 0 && emptyRow) emptyRow.style.display = 'none';
});
</script>

</body>
</html>
<?php $conn->close(); ?>