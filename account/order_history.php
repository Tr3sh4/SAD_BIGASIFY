<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']) {
    header("Location: /auth/login.php");
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/media.php';
if ($conn->connect_error) die("Connection failed: ".$conn->connect_error);

// Product image resolution now shared via includes/media.php's product_image_url().

$userId = $_SESSION['userId'] ?? 0;
$email  = $_SESSION['email']  ?? '';
$orders = [];

// Fetch user name for hero
$firstName = $_SESSION['first_name'] ?? '';
$lastName  = $_SESSION['last_name']  ?? '';
if (!$firstName && $email) {
    $uStmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE email=?");
    $uStmt->bind_param("s", $email);
    $uStmt->execute();
    $uStmt->bind_result($firstName, $lastName);
    $uStmt->fetch();
    $uStmt->close();
}
$initials = strtoupper(substr($firstName?:'U',0,1).substr($lastName?:'S',0,1));
$fullName  = htmlspecialchars(trim(($firstName?:'User').' '.($lastName?:'Account')));

if ($userId) {
    $stmt = $conn->prepare("SELECT * FROM orders WHERE user_id=? AND status IN ('Delivered','Cancelled') ORDER BY order_date DESC");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($order = $result->fetch_assoc()) {
        $itemStmt = $conn->prepare("
            SELECT oi.quantity, oi.price, p.name, p.image
            FROM order_items oi
            JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id = ?
        ");
        $itemStmt->bind_param("i", $order['id']);
        $itemStmt->execute();
        $itemsResult = $itemStmt->get_result();
        $items = [];
        while ($item = $itemsResult->fetch_assoc()) {
            $items[] = [
                'name'  => $item['name'],
                'qty'   => (int)$item['quantity'],
                'price' => (float)$item['price'],
                'image' => product_image_url($item['image'] ?? null),  // ← FIXED
            ];
        }
        $itemStmt->close();

        $sc = strtolower($order['status']);
        $orders[] = [
            'id'               => $order['order_code'],
            'date'             => date('F j, Y', strtotime($order['order_date'])),
            'status'           => $order['status'],
            'status_class'     => $sc,
            'items'            => $items,
            'subtotal'         => (float)$order['subtotal'],
            'shipping'         => (float)$order['shipping_fee'],
            'total'            => (float)$order['total'],
            'shipping_address' => ($order['address'] ?? '') . ', ' . ($order['city'] ?? '') . ', ' . ($order['province'] ?? ''),
        ];
    }
    $stmt->close();
}
$conn->close();

$deliveredCount = count(array_filter($orders, fn($o) => $o['status'] === 'Delivered'));
$cancelledCount = count(array_filter($orders, fn($o) => $o['status'] === 'Cancelled'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order History — Bigasify</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
:root {
  --rice:  #f9f3e8;
  --husk:  #efe5cf;
  --straw: #d4b483;
  --grain: #b8892a;
  --bark:  #7a4f1e;
  --earth: #2c1a0e;
  --leaf:  #3d6b35;
  --moss:  #2a5024;
  --fog:   #f5f0e8;
  --smoke: #ede5d8;
  --ash:   #7a6a58;
  --char:  #4a3828;
  --white: #ffffff;
  --ff: 'Inter', Arial, sans-serif;
  --ease: cubic-bezier(.16,1,.3,1);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{scroll-behavior:smooth;}
body{font-family:var(--ff);background:var(--rice);color:var(--earth);-webkit-font-smoothing:antialiased;font-size:15px;line-height:1.6;overflow-x:hidden;}
img{display:block;max-width:100%;}
a{text-decoration:none;color:inherit;}
button{font-family:inherit;cursor:pointer;border:none;background:none;}
::-webkit-scrollbar{width:5px;}
::-webkit-scrollbar-track{background:var(--husk);}
::-webkit-scrollbar-thumb{background:var(--straw);border-radius:3px;}

.wrap{max-width:1280px;margin:0 auto;padding:0 48px;}

/* ── HEADER ── */
.site-header{position:sticky;top:0;z-index:500;background:rgba(249,243,232,.97);backdrop-filter:blur(16px) saturate(200%);box-shadow:0 1px 0 rgba(180,140,80,.15),0 4px 24px rgba(44,26,14,.07);}
.header-inner{display:flex;align-items:center;height:72px;}
.logo{display:flex;align-items:center;gap:12px;margin-right:auto;}
.logo-mark{width:42px;height:42px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:12px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(122,79,30,.35);flex-shrink:0;}
.logo-mark svg{width:22px;height:22px;fill:#fff;}
.logo-name{font-size:1.3rem;font-weight:800;color:var(--earth);letter-spacing:-.3px;display:block;}
.logo-tagline{font-size:10px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);display:block;margin-top:1px;}
.main-nav{display:flex;align-items:center;gap:2px;margin-right:24px;}
.main-nav a{font-size:14px;font-weight:600;color:var(--char);padding:8px 16px;border-radius:8px;transition:background .2s,color .2s;}
.main-nav a:hover{background:var(--husk);color:var(--earth);}
.nav-actions{display:flex;align-items:center;gap:6px;}
.hdr-btn{position:relative;width:40px;height:40px;background:var(--husk);border:1px solid rgba(180,140,80,.2);border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--char);transition:background .2s,border-color .2s,transform .15s;text-decoration:none;}
.hdr-btn:hover{background:var(--smoke);border-color:var(--straw);transform:translateY(-1px);}
.hdr-btn svg{width:18px;height:18px;}

/* ── PAGE HERO ── */
.page-hero{background:var(--earth);position:relative;overflow:hidden;padding:48px 0 40px;}
.page-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 70% 80% at 50% 110%,rgba(184,137,42,.22) 0%,transparent 70%);}
.page-hero-inner{position:relative;z-index:1;display:flex;align-items:center;gap:24px;}
.avatar-circle{width:64px;height:64px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:800;color:#fff;flex-shrink:0;box-shadow:0 6px 20px rgba(122,79,30,.4);}
.hero-text h1{font-size:clamp(1.5rem,2.8vw,2.2rem);font-weight:800;color:#fff;line-height:1.1;letter-spacing:-.5px;margin-bottom:4px;}
.hero-text p{font-size:13px;color:rgba(255,255,255,.5);font-weight:400;}
.hero-stats{display:flex;align-items:center;gap:28px;margin-left:auto;}
.hstat{text-align:center;}
.hstat-num{font-size:1.5rem;font-weight:800;color:#fff;line-height:1;}
.hstat-lbl{font-size:10px;font-weight:600;letter-spacing:1.2px;text-transform:uppercase;color:rgba(255,255,255,.4);margin-top:3px;}
.hstat-div{width:1px;height:36px;background:rgba(255,255,255,.1);}

/* ── BREADCRUMB ── */
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--smoke);}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;height:44px;font-size:12.5px;font-weight:500;color:var(--ash);}
.breadcrumb-inner a{color:var(--ash);transition:color .2s;}
.breadcrumb-inner a:hover{color:var(--grain);}
.breadcrumb-sep{opacity:.4;font-size:10px;}
.breadcrumb-cur{color:var(--earth);font-weight:600;}

/* ── PAGE BODY ── */
.page-body{padding:36px 0 96px;}
.page-layout{display:grid;grid-template-columns:240px 1fr;gap:28px;align-items:start;}

/* ── SIDEBAR NAV ── */
.sidebar{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;position:sticky;top:88px;}
.sidebar-section{padding:20px 16px 8px;font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--ash);}
.sidebar-link{display:flex;align-items:center;gap:10px;padding:11px 16px;font-size:13.5px;font-weight:600;color:var(--char);border-radius:10px;margin:2px 8px;transition:background .2s,color .2s;}
.sidebar-link:hover{background:var(--husk);color:var(--earth);}
.sidebar-link.active{background:rgba(184,137,42,.1);color:var(--grain);}
.sidebar-link i{width:16px;text-align:center;font-size:13px;opacity:.7;}
.sidebar-link.active i{opacity:1;}
.sidebar-divider{height:1px;background:var(--smoke);margin:8px 16px;}
.sidebar-logout{display:flex;align-items:center;gap:10px;padding:12px 16px;margin:8px;font-size:13px;font-weight:600;color:var(--ash);border-radius:10px;transition:background .2s,color .2s;cursor:pointer;}
.sidebar-logout:hover{background:#fde8e8;color:#c62828;}

/* ── MAIN CONTENT ── */
.content-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;margin-bottom:20px;}

/* ── SECTION HEADER ── */
.section-head{display:flex;align-items:center;justify-content:space-between;padding:20px 24px 16px;border-bottom:1px solid var(--smoke);}
.section-head-left h2{font-size:1.05rem;font-weight:800;color:var(--earth);margin-bottom:2px;}
.section-head-left p{font-size:12px;color:var(--ash);}
.section-head-right{display:flex;align-items:center;gap:8px;}

/* ── FILTER TABS ── */
.filter-bar{display:flex;align-items:center;gap:6px;padding:14px 20px;border-bottom:1px solid var(--smoke);overflow-x:auto;flex-wrap:nowrap;}
.filter-tab{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:100px;font-size:12.5px;font-weight:600;color:var(--ash);background:transparent;border:1.5px solid var(--smoke);white-space:nowrap;cursor:pointer;transition:background .2s,border-color .2s,color .2s;}
.filter-tab:hover{background:var(--husk);border-color:var(--straw);color:var(--earth);}
.filter-tab.active{background:var(--earth);border-color:var(--earth);color:#fff;}
.filter-tab .cnt{font-size:10px;font-weight:700;background:rgba(255,255,255,.25);padding:1px 6px;border-radius:100px;line-height:1.4;}
.filter-tab:not(.active) .cnt{background:var(--husk);color:var(--ash);}

/* ── ORDER CARDS ── */
.orders-wrap{padding:16px;}
.order-card{background:var(--fog);border:1px solid var(--smoke);border-radius:16px;margin-bottom:14px;overflow:hidden;transition:box-shadow .25s;}
.order-card:last-child{margin-bottom:0;}
.order-card:hover{box-shadow:0 8px 32px rgba(44,26,14,.09);}

.order-card-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;background:var(--white);border-bottom:1px solid var(--smoke);}
.order-id{font-size:13.5px;font-weight:800;color:var(--earth);}
.order-date-line{font-size:11.5px;color:var(--ash);font-weight:500;margin-top:2px;display:flex;align-items:center;gap:6px;}
.order-status-pill{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding:4px 12px;border-radius:100px;}
.status-delivered{background:rgba(61,107,53,.1);color:var(--leaf);border:1px solid rgba(61,107,53,.2);}
.status-cancelled{background:rgba(200,40,40,.08);color:#c82828;border:1px solid rgba(200,40,40,.18);}

/* ── ORDER ITEMS ── */
.order-items-list{padding:12px 16px;display:flex;flex-direction:column;gap:10px;}
.order-item-row{display:grid;grid-template-columns:52px 1fr auto;gap:12px;align-items:center;}
.oi-img{width:52px;height:52px;border-radius:10px;object-fit:cover;background:var(--smoke);border:1px solid var(--smoke);}
.oi-name{font-size:13px;font-weight:700;color:var(--earth);margin-bottom:3px;}
.oi-meta{font-size:11.5px;color:var(--ash);font-weight:500;}
.oi-price{font-size:13px;font-weight:800;color:var(--earth);white-space:nowrap;text-align:right;}

/* ── ORDER TOTALS ── */
.order-totals{padding:12px 18px;border-top:1px solid var(--smoke);display:flex;flex-direction:column;gap:4px;}
.tot-row{display:flex;justify-content:space-between;font-size:12.5px;color:var(--ash);font-weight:500;}
.tot-row.grand{font-size:14px;font-weight:800;color:var(--earth);border-top:1px solid var(--smoke);padding-top:8px;margin-top:4px;}

/* ── ORDER ACTIONS ── */
.order-actions-bar{padding:12px 16px;border-top:1px solid var(--smoke);display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.btn-act{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:700;padding:8px 16px;border-radius:10px;cursor:pointer;transition:background .2s,transform .15s,box-shadow .2s;border:none;text-decoration:none;}
.btn-act:hover{transform:translateY(-1px);}
.btn-receipt{background:var(--earth);color:var(--rice);border:1px solid transparent;}
.btn-receipt:hover{background:var(--bark);box-shadow:0 4px 12px rgba(44,26,14,.2);}
.btn-reorder{background:rgba(184,137,42,.1);color:var(--bark);border:1px solid rgba(184,137,42,.25);}
.btn-reorder:hover{background:rgba(184,137,42,.18);}
.btn-status-tag{display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:600;padding:7px 14px;border-radius:10px;background:var(--fog);color:var(--ash);border:1px solid var(--smoke);cursor:default;}

/* ── EMPTY STATE ── */
.empty-state{text-align:center;padding:64px 20px;}
.empty-state .ei{font-size:3rem;opacity:.2;display:block;margin-bottom:16px;}
.empty-state h4{font-size:1.05rem;font-weight:700;color:var(--char);margin-bottom:6px;}
.empty-state p{font-size:13px;color:var(--ash);line-height:1.6;max-width:280px;margin:0 auto;}
.empty-state a{display:inline-flex;align-items:center;gap:6px;margin-top:20px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:10px 20px;border-radius:10px;transition:background .2s;}
.empty-state a:hover{background:var(--bark);}

/* Responsive */
@media(max-width:1024px){.page-layout{grid-template-columns:1fr;}.sidebar{position:static;}}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav{display:none;}
  .hero-stats{display:none;}
  .page-body{padding:20px 0 72px;}
  .order-item-row{grid-template-columns:44px 1fr auto;}
  .section-head{flex-direction:column;align-items:flex-start;gap:10px;}
}
</style>
</head>
<body>

<!-- HEADER -->
<header class="site-header">
  <div class="wrap">
    <div class="header-inner">
      <a href="/index.php" class="logo">
        <div class="logo-mark">
          <svg viewBox="0 0 24 24"><path d="M12 3C9.5 3 7 5.2 7 8.5c0 2.1 1 3.9 2.5 5l2.5 2 2.5-2C16 12.4 17 10.6 17 8.5 17 5.2 14.5 3 12 3Zm0 9c-2 0-3.5-1.6-3.5-3.5S10 5 12 5s3.5 1.6 3.5 3.5S14 12 12 12Zm-4 5h8v1.5c0 1.4-1.8 2.5-4 2.5s-4-1.1-4-2.5V17Z"/></svg>
        </div>
        <div>
          <span class="logo-name">Bigasify</span>
          <span class="logo-tagline">Premium Wholesale Rice</span>
        </div>
      </a>
      <nav class="main-nav">
        <a href="/index.php">Home</a>
        <a href="/shop/products.php">Products</a>
        <a href="/pages/about.php">About</a>
        <a href="/pages/contact.php">Contact</a>
      </nav>
      <div class="nav-actions">
        <a href="/account/profile.php" class="hdr-btn" title="My Account">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </a>
      </div>
    </div>
  </div>
</header>

<!-- PAGE HERO -->
<div class="page-hero">
  <div class="wrap">
    <div class="page-hero-inner">
      <div class="avatar-circle"><?=$initials?></div>
      <div class="hero-text">
        <h1><?=$fullName?></h1>
        <p><?=htmlspecialchars($email)?></p>
      </div>
      <div class="hero-stats">
        <div class="hstat">
          <div class="hstat-num"><?=count($orders)?></div>
          <div class="hstat-lbl">Past Orders</div>
        </div>
        <div class="hstat-div"></div>
        <div class="hstat">
          <div class="hstat-num"><?=$deliveredCount?></div>
          <div class="hstat-lbl">Delivered</div>
        </div>
        <div class="hstat-div"></div>
        <div class="hstat">
          <div class="hstat-num"><?=$cancelledCount?></div>
          <div class="hstat-lbl">Cancelled</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <a href="/account/profile.php">My Account</a>
      <span class="breadcrumb-sep">›</span>
      <span class="breadcrumb-cur">Order History</span>
    </div>
  </div>
</div>

<!-- PAGE BODY -->
<div class="page-body">
  <div class="wrap">
    <div class="page-layout">

      <!-- SIDEBAR -->
      <aside class="sidebar">
        <div class="sidebar-section">My Account</div>
        <a href="/account/profile.php" class="sidebar-link"><i class="fa fa-box-open"></i> Orders</a>
        <a href="/account/order_history.php" class="sidebar-link active"><i class="fa fa-history"></i> Order History</a>
        <a href="/account/personal.php" class="sidebar-link"><i class="fa fa-user"></i> Personal Data</a>
        <a href="/account/password.php" class="sidebar-link"><i class="fa fa-lock"></i> Change Password</a>
        <a href="/account/address.php" class="sidebar-link"><i class="fa fa-home"></i> Addresses</a>
        <div class="sidebar-divider"></div>
        <a href="/auth/logout.php" class="sidebar-logout"><i class="fa fa-sign-out-alt"></i> Sign Out</a>
      </aside>

      <!-- MAIN -->
      <main>
        <div class="content-card">

          <!-- Section header -->
          <div class="section-head">
            <div class="section-head-left">
              <h2>Order History</h2>
              <p>Your completed and cancelled orders.</p>
            </div>
          </div>

          <!-- Filter tabs -->
          <div class="filter-bar">
            <button class="filter-tab active" data-filter="all">All <span class="cnt"><?=count($orders)?></span></button>
            <button class="filter-tab" data-filter="delivered">Delivered <span class="cnt"><?=$deliveredCount?></span></button>
            <button class="filter-tab" data-filter="cancelled">Cancelled <span class="cnt"><?=$cancelledCount?></span></button>
          </div>

          <!-- Order list -->
          <div class="orders-wrap" id="ordersWrap">
            <?php if (!empty($orders)): ?>
              <?php foreach ($orders as $order): ?>
              <div class="order-card" data-status="<?=strtolower($order['status'])?>">

                <div class="order-card-head">
                  <div>
                    <div class="order-id">Order #<?=htmlspecialchars($order['id'])?></div>
                    <div class="order-date-line">
                      <i class="fa fa-calendar" style="font-size:10px;color:var(--ash)"></i>
                      <?=$order['date']?>
                      <?php if ($order['shipping_address'] && $order['shipping_address'] !== ', , '): ?>
                        · <i class="fa fa-map-marker-alt" style="font-size:10px;color:var(--ash)"></i>
                        <?=htmlspecialchars($order['shipping_address'])?>
                      <?php endif; ?>
                    </div>
                  </div>
                  <span class="order-status-pill status-<?=strtolower($order['status'])?>"><?=$order['status']?></span>
                </div>

                <div class="order-items-list">
                  <?php foreach ($order['items'] as $item): ?>
                  <div class="order-item-row">
                    <img class="oi-img"
                         src="<?=htmlspecialchars($item['image'])?>"
                         alt="<?=htmlspecialchars($item['name'])?>"
                         onerror="this.onerror=null;this.src='/assets/placeholder.svg'">
                    <div>
                      <div class="oi-name"><?=htmlspecialchars($item['name'])?></div>
                      <div class="oi-meta">Qty: <?=$item['qty']?> sack<?=$item['qty']>1?'s':''?> · ₱<?=number_format($item['price'],2)?>/sack</div>
                    </div>
                    <div class="oi-price">₱<?=number_format($item['price']*$item['qty'],2)?></div>
                  </div>
                  <?php endforeach; ?>
                </div>

                <div class="order-totals">
                  <div class="tot-row"><span>Subtotal</span><span>₱<?=number_format($order['subtotal'],2)?></span></div>
                  <div class="tot-row"><span>Shipping Fee</span><span>₱<?=number_format($order['shipping'],2)?></span></div>
                  <div class="tot-row grand"><span>Order Total</span><span>₱<?=number_format($order['total'],2)?></span></div>
                </div>

                <div class="order-actions-bar">
                  <?php if ($order['status'] === 'Delivered'): ?>
                    <a href="/shop/products.php" class="btn-act btn-reorder"><i class="fa fa-redo"></i> Reorder</a>
                  <?php else: ?>
                    <span class="btn-status-tag"><i class="fa fa-ban"></i> Order Cancelled</span>
                  <?php endif; ?>
                </div>

              </div>
              <?php endforeach; ?>

              <!-- filtered empty state -->
              <div id="filteredEmpty" style="display:none;" class="empty-state">
                <span class="ei">🔍</span>
                <h4 id="filteredEmptyTitle">No orders found</h4>
                <p id="filteredEmptyMsg">Orders with this status will show here.</p>
              </div>

            <?php else: ?>
              <div class="empty-state">
                <span class="ei">📦</span>
                <h4>No past orders</h4>
                <p>Your completed or cancelled orders will appear here.</p>
                <a href="/shop/products.php"><i class="fa fa-store"></i> Shop Now</a>
              </div>
            <?php endif; ?>
          </div>

        </div>
      </main>
    </div>
  </div>
</div>

<script>
const tabs  = document.querySelectorAll('.filter-tab');
const cards = document.querySelectorAll('.order-card');
const empty = document.getElementById('filteredEmpty');

tabs.forEach(tab => tab.addEventListener('click', () => {
  tabs.forEach(t => t.classList.remove('active'));
  tab.classList.add('active');

  const f = tab.dataset.filter;
  let visible = 0;
  cards.forEach(card => {
    const show = f === 'all' || card.dataset.status === f;
    card.style.display = show ? '' : 'none';
    if (show) visible++;
  });

  if (empty) {
    if (visible === 0) {
      document.getElementById('filteredEmptyTitle').textContent = 'No ' + f + ' orders';
      document.getElementById('filteredEmptyMsg').textContent   = 'Orders with this status will appear here.';
      empty.style.display = 'block';
    } else {
      empty.style.display = 'none';
    }
  }
}));
</script>
</body>
</html>