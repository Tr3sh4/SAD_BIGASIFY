<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/media.php';
if($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$isLoggedIn = !empty($_SESSION['loggedIn']);
$isGuest = !empty($_SESSION['guest']) && !$isLoggedIn;

$products = [];
$result = $conn->query("SELECT * FROM products WHERE status = 1");
if($result) {
    $products = $result->fetch_all(MYSQLI_ASSOC);
    foreach ($products as &$prod) {
        $prod['image_url'] = product_image_url($prod['image'] ?? null);
    }
    unset($prod);
}

$categories = [];
$catResult = $conn->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND status = 1");
if($catResult) {
    while($row = $catResult->fetch_assoc()) $categories[] = $row['category'];
}

$subcategories = [];
$subResult = $conn->query("SELECT DISTINCT subcategory FROM products WHERE subcategory IS NOT NULL AND subcategory != '' AND status = 1 ORDER BY subcategory");
if($subResult) {
    while($row = $subResult->fetch_assoc()) $subcategories[] = $row['subcategory'];
}

$userId = $_SESSION['userId'] ?? null;
$cartItems = [];
$subtotal = 0;

if($userId) {
    $stmt = $conn->prepare("
        SELECT c.product_id, c.quantity, c.selected, p.name, p.price, p.category, p.subcategory, p.image
        FROM carts c JOIN products p ON c.product_id = p.id
        WHERE c.user_id = ? AND p.status = 1
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) $cartItems[] = $row;
    $stmt->close();
    $cartItems = normalize_cart_items($cartItems);
    foreach ($cartItems as $row) {
        if($row['selected']) $subtotal += $row['price'] * $row['qty'];
    }
}

$wishlistCount = 0;
if($userId) {
    $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM wishlists WHERE user_id = ?");
    $stmt->bind_param("i",$userId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $wishlistCount = $res['cnt'] ?? 0;
    $stmt->close();
}

$conn->close();
function money($value){ return '₱'.number_format($value,2); }

// Pre-count per category
$catCounts = [];
foreach($products as $p) {
    $c = $p['category'] ?? 'Uncategorized';
    $catCounts[$c] = ($catCounts[$c] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Products — Bigasify</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root {
  --rice:   #f9f3e8;
  --husk:   #efe5cf;
  --straw:  #d4b483;
  --grain:  #b8892a;
  --bark:   #7a4f1e;
  --earth:  #2c1a0e;
  --leaf:   #3d6b35;
  --moss:   #2a5024;
  --sage:   #5a9e4e;
  --fog:    #f5f0e8;
  --smoke:  #ede5d8;
  --ash:    #7a6a58;
  --char:   #4a3828;
  --white:  #ffffff;
  --ff: 'Inter', Arial, sans-serif;
  --ease: cubic-bezier(.16,1,.3,1);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{scroll-behavior:smooth;}
body{font-family:var(--ff);background:var(--rice);color:var(--earth);-webkit-font-smoothing:antialiased;overflow-x:hidden;font-size:15px;line-height:1.6;}
img{display:block;max-width:100%;}
a{text-decoration:none;color:inherit;}
button{font-family:inherit;cursor:pointer;border:none;background:none;}
::-webkit-scrollbar{width:5px;}
::-webkit-scrollbar-track{background:var(--husk);}
::-webkit-scrollbar-thumb{background:var(--straw);border-radius:3px;}
.wrap{max-width:1280px;margin:0 auto;padding:0 48px;}

/* ── HEADER ── */
.site-header{position:sticky;top:0;left:0;right:0;z-index:500;background:rgba(249,243,232,.97);backdrop-filter:blur(16px) saturate(200%);box-shadow:0 1px 0 rgba(180,140,80,.15),0 4px 24px rgba(44,26,14,.07);}
.header-inner{display:flex;align-items:center;height:72px;}
.logo{display:flex;align-items:center;gap:12px;margin-right:auto;}
.logo-mark{width:42px;height:42px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:12px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(122,79,30,.35);flex-shrink:0;}
.logo-mark svg{width:22px;height:22px;fill:#fff;}
.logo-name{font-size:1.3rem;font-weight:800;color:var(--earth);letter-spacing:-.3px;display:block;}
.logo-tagline{font-size:10px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);display:block;margin-top:1px;}
.main-nav{display:flex;align-items:center;gap:2px;margin-right:24px;}
.main-nav a{font-size:14px;font-weight:600;color:var(--char);padding:8px 16px;border-radius:8px;transition:background .2s,color .2s;position:relative;}
.main-nav a:hover{background:var(--husk);color:var(--earth);}
.main-nav a.active{color:var(--moss);}
.main-nav a.active::after{content:'';position:absolute;bottom:4px;left:50%;transform:translateX(-50%);width:18px;height:2px;background:var(--grain);border-radius:2px;}
.nav-actions{display:flex;align-items:center;gap:6px;}
.hdr-btn{position:relative;width:40px;height:40px;background:var(--husk);border:1px solid rgba(180,140,80,.2);border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--char);transition:background .2s,border-color .2s,transform .15s;}
.hdr-btn:hover{background:var(--smoke);border-color:var(--straw);transform:translateY(-1px);}
.hdr-btn svg{width:18px;height:18px;}
.badge{position:absolute;top:-5px;right:-5px;background:var(--grain);color:#fff;font-size:9px;font-weight:700;min-width:17px;height:17px;border-radius:9px;display:flex;align-items:center;justify-content:center;padding:0 4px;border:2px solid var(--rice);}
.hdr-cta{display:inline-flex;align-items:center;gap:7px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:9px 18px;border-radius:10px;margin-left:4px;transition:background .2s,transform .15s,box-shadow .2s;}
.hdr-cta:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 6px 20px rgba(44,26,14,.25);}

/* ── PAGE HERO ── */
.page-hero{background:var(--earth);position:relative;overflow:hidden;padding:72px 0 64px;}
.page-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 70% 80% at 50% 110%,rgba(184,137,42,.22) 0%,transparent 70%);}
.page-hero::after{content:'🌾';position:absolute;right:6%;top:50%;transform:translateY(-50%);font-size:160px;opacity:.04;line-height:1;pointer-events:none;}
.page-hero-inner{position:relative;z-index:1;text-align:center;max-width:600px;margin:0 auto;}
.hero-eyebrow{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);color:var(--straw);font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;padding:6px 16px;border-radius:100px;margin-bottom:20px;}
.page-hero h1{font-size:clamp(2rem,4vw,3rem);font-weight:800;color:#fff;line-height:1.1;letter-spacing:-1px;margin-bottom:14px;}
.page-hero h1 em{font-style:italic;font-weight:400;color:var(--straw);}
.page-hero p{font-size:15px;color:rgba(255,255,255,.55);line-height:1.7;font-weight:400;}

/* ── BREADCRUMB ── */
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--smoke);}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;height:44px;font-size:12.5px;font-weight:500;color:var(--ash);}
.breadcrumb-inner a{color:var(--ash);transition:color .2s;}
.breadcrumb-inner a:hover{color:var(--grain);}
.breadcrumb-sep{opacity:.4;font-size:10px;}
.breadcrumb-cur{color:var(--earth);font-weight:600;}

/* ── SHOP LAYOUT ── */
.shop-layout{display:grid;grid-template-columns:256px 1fr;gap:32px;padding:40px 0 96px;align-items:start;}

/* ── SIDEBAR ── */
.sidebar{position:sticky;top:88px;display:flex;flex-direction:column;gap:12px;}

.sb-card{background:var(--white);border:1px solid rgba(180,140,80,.12);border-radius:14px;overflow:hidden;}
.sb-head{display:flex;align-items:center;justify-content:space-between;padding:13px 18px;border-bottom:1px solid var(--smoke);background:var(--fog);}
.sb-title{font-size:10.5px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--ash);}
.sb-reset{font-size:11px;font-weight:600;color:var(--grain);cursor:pointer;transition:color .2s;background:none;border:none;padding:0;}
.sb-reset:hover{color:var(--bark);}
.sb-body{padding:12px 14px;display:flex;flex-direction:column;gap:4px;}

.search-wrap{display:flex;align-items:center;gap:9px;background:var(--fog);border:1.5px solid var(--smoke);border-radius:10px;padding:9px 13px;transition:border-color .2s,box-shadow .2s;}
.search-wrap:focus-within{border-color:var(--grain);box-shadow:0 0 0 3px rgba(184,137,42,.1);}
.search-wrap svg{width:14px;height:14px;color:var(--ash);flex-shrink:0;stroke:currentColor;}
.search-wrap input{flex:1;background:none;border:none;outline:none;font-family:var(--ff);font-size:13px;font-weight:500;color:var(--earth);}
.search-wrap input::placeholder{color:var(--ash);}

.fpill{display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:9px;font-size:13px;font-weight:500;color:var(--char);cursor:pointer;transition:background .15s,color .15s;border:none;background:none;width:100%;text-align:left;}
.fpill:hover{background:var(--fog);}
.fpill.active{background:rgba(184,137,42,.1);color:var(--bark);font-weight:700;}
.fpill.active .fdot{background:var(--grain);}
.fdot{width:7px;height:7px;border-radius:50%;background:var(--smoke);flex-shrink:0;transition:background .15s;}
.fcount{font-size:10px;font-weight:600;color:var(--ash);background:var(--fog);padding:2px 7px;border-radius:100px;margin-left:auto;}
.fpill.active .fcount{background:rgba(184,137,42,.15);color:var(--bark);}

.stock-row{display:flex;align-items:center;gap:9px;padding:8px 10px;cursor:pointer;}
.stock-row input[type=checkbox]{width:15px;height:15px;accent-color:var(--grain);cursor:pointer;flex-shrink:0;}
.stock-row span{font-size:13px;font-weight:500;color:var(--char);}

/* ── MAIN CONTENT ── */
.main-content{min-width:0;}

.toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px;flex-wrap:wrap;}
.toolbar-left{display:flex;align-items:center;gap:12px;}
.eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:11px;font-weight:700;letter-spacing:2.5px;text-transform:uppercase;color:var(--grain);}
.eyebrow::before{content:'';display:block;width:20px;height:1.5px;background:var(--grain);}
.results-label{font-size:13px;font-weight:500;color:var(--ash);}
.results-label strong{color:var(--earth);font-weight:700;}
.sort-wrap{display:flex;align-items:center;gap:8px;}
.sort-label{font-size:11px;font-weight:600;color:var(--ash);white-space:nowrap;}
.sort-select{font-family:var(--ff);font-size:13px;font-weight:600;color:var(--char);background:var(--white);border:1.5px solid var(--smoke);border-radius:10px;padding:8px 14px;outline:none;cursor:pointer;transition:border-color .2s;}
.sort-select:focus{border-color:var(--grain);}

/* Active filter tags */
.active-filters{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:18px;}
.active-filters:empty{margin-bottom:0;}
.af-label{font-size:11px;font-weight:600;color:var(--ash);}
.af-tag{display:inline-flex;align-items:center;gap:6px;background:rgba(184,137,42,.1);border:1px solid rgba(184,137,42,.2);color:var(--bark);font-size:12px;font-weight:600;padding:4px 10px 4px 12px;border-radius:100px;}
.af-tag button{display:flex;align-items:center;justify-content:center;width:15px;height:15px;background:var(--grain);color:#fff;border-radius:50%;font-size:9px;border:none;cursor:pointer;flex-shrink:0;}
.af-clear{font-size:12px;font-weight:600;color:var(--ash);background:none;border:none;cursor:pointer;padding:4px 8px;border-radius:8px;transition:color .2s,background .2s;}
.af-clear:hover{color:var(--bark);background:rgba(184,137,42,.08);}

/* ── PRODUCT GRID ── */
.prod-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;}

.prod-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;display:flex;flex-direction:column;transition:transform .3s var(--ease),box-shadow .3s;}
.prod-card:hover{transform:translateY(-7px);box-shadow:0 24px 56px rgba(44,26,14,.13);}
.prod-img{position:relative;height:190px;background:var(--smoke);overflow:hidden;}
.prod-img img{width:100%;height:100%;object-fit:cover;transition:transform .5s var(--ease);}
.prod-card:hover .prod-img img{transform:scale(1.07);}
.prod-cat-pill{position:absolute;top:12px;left:12px;background:rgba(44,26,14,.78);backdrop-filter:blur(8px);color:var(--straw);font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;padding:5px 11px;border-radius:100px;}
.prod-sack-pill{position:absolute;top:12px;right:12px;background:rgba(249,243,232,.92);color:var(--char);font-size:10px;font-weight:600;padding:5px 10px;border-radius:100px;}
.prod-wish{position:absolute;bottom:11px;right:11px;width:30px;height:30px;background:rgba(255,255,255,.88);backdrop-filter:blur(6px);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;transition:transform .2s;cursor:pointer;border:1px solid rgba(255,255,255,.6);}
.prod-wish:hover{transform:scale(1.2);}
.prod-body{padding:16px 16px 10px;flex:1;display:flex;flex-direction:column;gap:4px;}
.prod-sub-tag{font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:var(--sage);}
.prod-name{font-size:.97rem;font-weight:700;color:var(--earth);line-height:1.35;}
.prod-desc{font-size:12.5px;color:var(--ash);line-height:1.6;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;margin-top:2px;}
.prod-meta{display:flex;align-items:center;justify-content:space-between;margin-top:auto;padding-top:8px;gap:6px;}
.prod-price{font-size:1.4rem;font-weight:800;color:var(--earth);line-height:1;}
.prod-price-unit{font-size:10.5px;color:var(--ash);font-weight:500;margin-top:2px;}
.stock-pill{font-size:10px;font-weight:700;padding:4px 9px;border-radius:100px;white-space:nowrap;}
.stock-ok{background:#e8f5e9;color:#2e7d32;}
.stock-low{background:#fff3e0;color:#e65100;}
.stock-out{background:#ffebee;color:#c62828;}
.prod-foot{display:grid;grid-template-columns:1fr auto;gap:7px;padding:11px 16px 15px;border-top:1px solid var(--smoke);}
.btn-cart{display:flex;align-items:center;justify-content:center;gap:6px;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:12.5px;font-weight:700;padding:10px 13px;border-radius:10px;border:none;cursor:pointer;transition:background .2s,transform .15s;}
.btn-cart:hover:not(:disabled){background:var(--bark);transform:translateY(-1px);}
.btn-cart:disabled{opacity:.4;cursor:not-allowed;}
.btn-view-card{display:flex;align-items:center;justify-content:center;font-family:var(--ff);font-size:12.5px;font-weight:700;color:var(--grain);border:1.5px solid var(--straw);background:transparent;border-radius:10px;padding:10px 13px;transition:background .2s,border-color .2s;}
.btn-view-card:hover{background:var(--fog);border-color:var(--grain);}

/* ── EMPTY STATE ── */
.empty-state{grid-column:1/-1;text-align:center;padding:80px 20px;}
.empty-state .ei{font-size:3rem;opacity:.3;margin-bottom:14px;display:block;}
.empty-state h3{font-size:1.2rem;font-weight:700;color:var(--earth);margin-bottom:6px;}
.empty-state p{font-size:13px;color:var(--ash);}
.btn-reset-all{display:inline-flex;align-items:center;gap:6px;margin-top:16px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:10px 20px;border-radius:10px;border:none;cursor:pointer;transition:background .2s;}
.btn-reset-all:hover{background:var(--bark);}

/* ── CART ── */
.cart-backdrop{position:fixed;inset:0;background:rgba(26,15,7,.5);backdrop-filter:blur(4px);z-index:800;opacity:0;pointer-events:none;transition:opacity .3s;}
.cart-backdrop.open{opacity:1;pointer-events:all;}
.cart-drawer{position:fixed;top:0;right:0;bottom:0;width:min(440px,96vw);background:var(--rice);border-left:1px solid var(--husk);z-index:801;transform:translateX(110%);transition:transform .4s var(--ease);display:flex;flex-direction:column;box-shadow:-24px 0 72px rgba(26,15,7,.18);}
.cart-drawer.open{transform:translateX(0);}
.cart-dr-head{display:flex;align-items:center;justify-content:space-between;padding:22px 24px;border-bottom:1px solid var(--husk);background:#fff;}
.cart-dr-title{font-size:1.05rem;font-weight:700;color:var(--earth);}
.cart-dr-sub{font-size:11px;color:var(--ash);font-weight:500;margin-top:2px;}
.cart-close-btn{width:32px;height:32px;background:var(--fog);border:1px solid var(--smoke);border-radius:8px;display:flex;align-items:center;justify-content:center;color:var(--char);font-size:14px;cursor:pointer;transition:background .2s,color .2s;}
.cart-close-btn:hover{background:#fde8e8;color:#c62828;}
.sel-all-row{display:flex;align-items:center;gap:9px;padding:10px 24px;background:var(--husk);border-bottom:1px solid var(--smoke);}
.sel-all-row label{font-size:12.5px;font-weight:600;color:var(--char);cursor:pointer;}
.cb{width:14px;height:14px;accent-color:var(--grain);cursor:pointer;}
.cart-list{flex:1;overflow-y:auto;padding:16px;}
.cart-empty-state{text-align:center;padding:56px 20px;}
.cart-empty-state .ei{font-size:3rem;opacity:.3;margin-bottom:14px;display:block;}
.cart-empty-state p{font-size:13px;color:var(--ash);line-height:1.6;font-weight:500;}
.cart-item-row{display:grid;grid-template-columns:64px 1fr auto;gap:12px;align-items:start;background:#fff;border:1px solid var(--smoke);border-radius:14px;padding:14px;margin-bottom:10px;transition:box-shadow .2s;}
.cart-item-row:hover{box-shadow:0 4px 16px rgba(44,26,14,.08);}
.ci-thumb{width:64px;height:64px;border-radius:10px;object-fit:cover;background:var(--smoke);}
.ci-name{font-size:13.5px;font-weight:700;color:var(--earth);margin-bottom:2px;}
.ci-cat{font-size:11px;color:var(--ash);font-weight:500;margin-bottom:8px;}
.qty-ctl{display:flex;align-items:center;gap:8px;}
.qty-b{width:26px;height:26px;background:var(--husk);border:1px solid var(--smoke);border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:var(--earth);cursor:pointer;transition:background .2s,border-color .2s;}
.qty-b:hover{background:var(--grain);border-color:var(--grain);color:#fff;}
.qty-n{font-size:13px;font-weight:700;min-width:20px;text-align:center;}
.ci-right{display:flex;flex-direction:column;align-items:flex-end;gap:6px;}
.ci-total{font-size:1.05rem;font-weight:800;color:var(--earth);}
.ci-unit-price{font-size:11px;color:var(--ash);font-weight:500;}
.ci-del{font-size:14px;opacity:.35;transition:opacity .2s;cursor:pointer;background:none;border:none;padding:2px;}
.ci-del:hover{opacity:1;}
.cart-dr-foot{padding:20px 24px;border-top:1px solid var(--husk);background:#fff;}
.cart-total-row{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;}
.total-lbl{font-size:12.5px;font-weight:600;color:var(--ash);}
.total-amt{font-size:1.55rem;font-weight:800;color:var(--earth);}
.btn-checkout{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:14px;font-weight:700;padding:15px;border-radius:12px;text-decoration:none;transition:background .2s,transform .15s,box-shadow .2s;border:none;cursor:pointer;}
.btn-checkout:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 8px 24px rgba(44,26,14,.25);}

/* ── TOAST ── */
.toast{position:fixed;bottom:28px;right:28px;background:var(--earth);color:var(--rice);padding:14px 20px;border-radius:14px;font-size:13.5px;font-weight:600;z-index:1000;display:flex;align-items:center;gap:10px;box-shadow:0 16px 48px rgba(44,26,14,.3);animation:toastUp .3s var(--ease) both;max-width:320px;border-left:3px solid var(--grain);}
@keyframes toastUp{from{opacity:0;transform:translateY(20px) scale(.97);}to{opacity:1;transform:none;}}

/* ── REVEAL ── */
.reveal{opacity:0;transform:translateY(22px);transition:opacity .6s var(--ease),transform .6s var(--ease);}
.reveal.visible{opacity:1;transform:none;}
.d1{transition-delay:.06s;}.d2{transition-delay:.12s;}.d3{transition-delay:.18s;}

/* ── RESPONSIVE ── */
@media(max-width:1100px){.prod-grid{grid-template-columns:repeat(2,1fr);}}
@media(max-width:900px){
  .shop-layout{grid-template-columns:1fr;}
  .sidebar{position:static;display:grid;grid-template-columns:1fr 1fr;gap:12px;}
}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav,.hdr-cta{display:none;}
  .sidebar{grid-template-columns:1fr;}
  .prod-grid{grid-template-columns:1fr;}
  .page-hero{padding:52px 0 44px;}
}
</style>
<script>window.AQUATERRA_SESSION={loggedIn:<?=$isLoggedIn?'true':'false'?>,guest:<?=$isGuest?'true':'false'?>};</script>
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
        <a href="/shop/products.php" class="active">Products</a>
        <a href="/pages/about.php">About</a>
        <a href="/pages/contact.php">Contact</a>
      </nav>
      <div class="nav-actions">
        <?php if(!$isLoggedIn): ?>
          <a href="/auth/login.php" class="hdr-btn" title="Login"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.8 0 5-2.2 5-5s-2.2-5-5-5-5 2.2-5 5 2.2 5 5 5Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg></a>
        <?php else: ?>
          <a href="/account/profile.php" class="hdr-btn" title="My Account"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></a>
        <?php endif; ?>
        <a href="/account/wishlist.php" class="hdr-btn" title="Wishlist"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 6 3.99 4 6.5 4c1.74 0 3.41.81 4.5 2.09C12.09 4.81 13.76 4 15.5 4 18.01 4 20 6 20 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35Z"/></svg><span class="badge" id="wishlistCount"><?=$wishlistCount?></span></a>
        <button class="hdr-btn" id="openCart" title="Cart"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 18c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2Zm10 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2ZM8.1 6h12.4l-1.8 8H8.85L8.1 6ZM6.5 4H3V2H1v2H0v2h2l3.6 7.59-1.35 2.44A2 2 0 0 0 6 21h14v-2H6.42l1.1-2H18a2 2 0 0 0 1.82-1.18L22 8a1 1 0 0 0-.93-1.39H7.21L6.8 5z"/></svg><span class="badge" id="cartCount"><?=count($cartItems)?></span></button>
        <a href="/index.php#order" class="hdr-cta">Order Now →</a>
      </div>
    </div>
  </div>
</header>

<!-- PAGE HERO -->
<div class="page-hero">
  <div class="wrap">
    <div class="page-hero-inner">
      <div class="hero-eyebrow"><span>🌾</span> Premium Rice — Wholesale</div>
      <h1>Quality <em>Rice Varieties</em><br>Direct to Your Store</h1>
      <p>Order by the sack (50 kg) and enjoy wholesale pricing on all our premium local and imported rice varieties.</p>
    </div>
  </div>
</div>

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <span class="breadcrumb-cur">All Products</span>
    </div>
  </div>
</div>

<!-- SHOP LAYOUT -->
<div class="wrap">
  <div class="shop-layout">

    <!-- ── SIDEBAR ── -->
    <aside class="sidebar">

      <!-- Search -->
      <div class="sb-card reveal">
        <div class="sb-head"><span class="sb-title">Search</span></div>
        <div class="sb-body">
          <div class="search-wrap">
            <svg viewBox="0 0 24 24" fill="none" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
            <input id="searchInput" type="search" placeholder="Search rice variety...">
          </div>
        </div>
      </div>

      <!-- Categories -->
      <div class="sb-card reveal d1">
        <div class="sb-head">
          <span class="sb-title">Category</span>
          <button class="sb-reset" id="resetCat">Clear</button>
        </div>
        <div class="sb-body" id="catList">
          <button class="fpill active" data-cat="">
            <span class="fdot"></span>
            All Categories
            <span class="fcount"><?=count($products)?></span>
          </button>
          <?php foreach($categories as $cat): $cnt = $catCounts[$cat] ?? 0; ?>
          <button class="fpill" data-cat="<?=htmlspecialchars($cat)?>">
            <span class="fdot"></span>
            <?=htmlspecialchars($cat)?>
            <span class="fcount"><?=$cnt?></span>
          </button>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Subcategories -->
      <?php if(!empty($subcategories)): ?>
      <div class="sb-card reveal d2">
        <div class="sb-head">
          <span class="sb-title">Subcategory</span>
          <button class="sb-reset" id="resetSub">Clear</button>
        </div>
        <div class="sb-body" id="subList">
          <button class="fpill active" data-sub="">
            <span class="fdot"></span>
            All
          </button>
          <?php foreach($subcategories as $sub): ?>
          <button class="fpill" data-sub="<?=htmlspecialchars($sub)?>">
            <span class="fdot"></span>
            <?=htmlspecialchars($sub)?>
          </button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Availability -->
      <div class="sb-card reveal d3">
        <div class="sb-head"><span class="sb-title">Availability</span></div>
        <div class="sb-body">
          <label class="stock-row">
            <input type="checkbox" id="inStockOnly">
            <span>In stock only</span>
          </label>
        </div>
      </div>

    </aside>

    <!-- ── MAIN CONTENT ── -->
    <div class="main-content">

      <!-- Toolbar -->
      <div class="toolbar reveal">
        <div class="toolbar-left">
          <div class="eyebrow">Products</div>
          <span class="results-label"><strong id="resultsCount"><?=count($products)?></strong> varieties</span>
        </div>
        <div class="sort-wrap">
          <span class="sort-label">Sort by</span>
          <select class="sort-select" id="sortSelect">
            <option value="default">Default</option>
            <option value="price-asc">Price: Low → High</option>
            <option value="price-desc">Price: High → Low</option>
            <option value="name-asc">Name: A → Z</option>
            <option value="name-desc">Name: Z → A</option>
          </select>
        </div>
      </div>

      <!-- Active filter tags -->
      <div class="active-filters" id="activeTags"></div>

      <!-- Grid -->
      <div class="prod-grid" id="productGrid">
        <?php if(!empty($products)): ?>
          <?php foreach($products as $i => $prod):
            $imgPath     = $prod['image_url'];
            $category    = $prod['category'] ?? 'Uncategorized';
            $subcategory = $prod['subcategory'] ?? '';
            $desc        = $prod['description'] ?? '';
            $stock       = (int)($prod['stock'] ?? 0);
            $stockClass  = $stock > 20 ? 'stock-ok' : ($stock > 0 ? 'stock-low' : 'stock-out');
            $stockLabel  = $stock > 20 ? "$stock sacks" : ($stock > 0 ? "Only $stock left" : 'Out of stock');
            $delay       = ['','d1','d2'][$i % 3] ?? '';
          ?>
          <div class="prod-card reveal <?=$delay?>"
            data-id="<?=$prod['id']?>"
            data-name="<?=htmlspecialchars($prod['name'])?>"
            data-price="<?=$prod['price']?>"
            data-category="<?=htmlspecialchars($category)?>"
            data-subcategory="<?=htmlspecialchars($subcategory)?>"
            data-stock="<?=$stock?>"
            data-image="<?=htmlspecialchars($imgPath)?>">
            <div class="prod-img">
              <img src="<?=htmlspecialchars($imgPath)?>" alt="<?=htmlspecialchars($prod['name'])?>" onerror="this.src='/assets/placeholder.svg'" loading="lazy">
              <div class="prod-cat-pill"><?=htmlspecialchars($category)?></div>
              <div class="prod-sack-pill">⚖️ 50 kg</div>
              <div class="prod-wish">♡</div>
            </div>
            <div class="prod-body">
              <?php if($subcategory):?><div class="prod-sub-tag"><?=htmlspecialchars($subcategory)?></div><?php endif;?>
              <div class="prod-name"><?=htmlspecialchars($prod['name'])?></div>
              <?php if($desc):?><div class="prod-desc"><?=htmlspecialchars($desc)?></div><?php endif;?>
              <div class="prod-meta">
                <div>
                  <div class="prod-price">₱<?=number_format($prod['price'],2)?></div>
                  <div class="prod-price-unit">per 50 kg sack</div>
                </div>
                <span class="stock-pill <?=$stockClass?>"><?=$stockLabel?></span>
              </div>
            </div>
            <div class="prod-foot">
              <button class="btn-cart add-to-cart" <?=$stock===0?'disabled':''?>>
                <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M7 18c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2Zm10 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2ZM8.1 6h12.4l-1.8 8H8.85L8.1 6ZM6.5 4H3V2H1v2H0v2h2l3.6 7.59-1.35 2.44A2 2 0 0 0 6 21h14v-2H6.42l1.1-2H18a2 2 0 0 0 1.82-1.18L22 8a1 1 0 0 0-.93-1.39H7.21L6.8 5z"/></svg>
                <?=$stock===0?'Out of Stock':'Add to Order'?>
              </button>
              <a class="btn-view-card" href="/shop/product-details.php?id=<?=$prod['id']?>">View</a>
            </div>
          </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="empty-state">
            <span class="ei">🌾</span>
            <h3>No products available</h3>
            <p>Check back soon for our latest rice varieties.</p>
          </div>
        <?php endif; ?>
      </div>

    </div><!-- /main-content -->
  </div><!-- /shop-layout -->
</div><!-- /wrap -->

<!-- CART -->
<div class="cart-backdrop" id="cartBackdrop"></div>
<aside class="cart-drawer" id="cartDrawer">
  <div class="cart-dr-head">
    <div><div class="cart-dr-title">Order Cart</div><div class="cart-dr-sub">All items in 50 kg sacks</div></div>
    <button class="cart-close-btn" id="closeCart">✕</button>
  </div>
  <div class="sel-all-row">
    <input type="checkbox" class="cb" id="selAllCb">
    <label for="selAllCb">Select All for Checkout</label>
  </div>
  <div class="cart-list" id="cartList"></div>
  <div class="cart-dr-foot">
    <div class="cart-total-row">
      <div class="total-lbl">Total (Selected)</div>
      <div class="total-amt" id="cartTotal"><?=money($subtotal)?></div>
    </div>
    <a class="btn-checkout" href="/shop/checkout.php?from_cart=1" id="checkoutLink">Place Wholesale Order →</a>
  </div>
</aside>

<script>
const sess = window.AQUATERRA_SESSION || {};
const state = { cart: <?=json_encode($cartItems)?>, activeCat:'', activeSub:'', inStock:false, sort:'default' };

function showToast(msg){document.querySelector('.toast')?.remove();const t=document.createElement('div');t.className='toast';t.innerHTML=`<span>🌾</span> ${msg}`;document.body.appendChild(t);setTimeout(()=>{t.style.transition='opacity .3s';t.style.opacity='0';setTimeout(()=>t.remove(),300);},3000);}
function guardGuest(a){if(sess.guest){showToast(`Please log in to ${a}.`);return true;}return false;}

/* ── CART ── */
const backdrop=document.getElementById('cartBackdrop');
const drawer=document.getElementById('cartDrawer');
function openCart(){drawer.classList.add('open');backdrop.classList.add('open');document.body.style.overflow='hidden';}
function closeCartFn(){drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';}
document.getElementById('openCart').addEventListener('click',openCart);
document.getElementById('closeCart').addEventListener('click',closeCartFn);
backdrop.addEventListener('click',closeCartFn);

function renderCart(){
  const list=document.getElementById('cartList');
  const total=state.cart.reduce((s,i)=>i.selected?s+Number(i.price)*Number(i.quantity):s,0);
  document.getElementById('cartCount').textContent=state.cart.length;
  document.getElementById('cartTotal').textContent='₱'+total.toLocaleString('en-PH',{minimumFractionDigits:2});
  const selAll=document.getElementById('selAllCb');
  if(selAll)selAll.checked=state.cart.length>0&&state.cart.every(i=>i.selected);
  if(!state.cart.length){list.innerHTML=`<div class="cart-empty-state"><span class="ei">🛒</span><p>Your cart is empty.<br>Add rice varieties to get started.</p></div>`;return;}
  list.innerHTML=state.cart.map(i=>`
    <div class="cart-item-row">
      <img class="ci-thumb" src="${i.image||'placeholder.png'}" alt="${i.name}" onerror="this.src='/assets/placeholder.svg'">
      <div>
        <div class="ci-name">${i.name}</div>
        <div class="ci-cat">${i.category}</div>
        <div class="qty-ctl">
          <button class="qty-b" data-dec="${i.product_id}">−</button>
          <span class="qty-n">${i.quantity}</span>
          <button class="qty-b" data-inc="${i.product_id}">+</button>
          <span style="font-size:11px;color:var(--ash);font-weight:500;margin-left:2px">sacks</span>
        </div>
      </div>
      <div class="ci-right">
        <div class="ci-total">₱${(Number(i.price)*Number(i.quantity)).toLocaleString('en-PH',{minimumFractionDigits:2})}</div>
        <div class="ci-unit-price">₱${Number(i.price).toLocaleString('en-PH',{minimumFractionDigits:2})}/sack</div>
        <button data-remove="${i.product_id}" class="ci-del">🗑</button>
        <input type="checkbox" class="cb" data-id="${i.product_id}" ${i.selected?'checked':''}>
      </div>
    </div>`).join('');
  list.querySelectorAll('[data-inc]').forEach(b=>b.onclick=()=>adjQty(+b.dataset.inc,1));
  list.querySelectorAll('[data-dec]').forEach(b=>b.onclick=()=>adjQty(+b.dataset.dec,-1));
  list.querySelectorAll('[data-remove]').forEach(b=>b.onclick=()=>rmItem(+b.dataset.remove));
  list.querySelectorAll('.cb[data-id]').forEach(cb=>cb.onchange=()=>{const item=state.cart.find(i=>i.product_id===+cb.dataset.id);if(item){item.selected=cb.checked?1:0;syncCart('select',+cb.dataset.id,item.selected);}renderCart();});
}
document.getElementById('selAllCb').onchange=function(){state.cart.forEach(i=>i.selected=this.checked?1:0);syncCart('select_all',0,this.checked?1:0);renderCart();};
function syncCart(action,pid,qty=1){fetch('/shop/update_cart.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,product_id:pid,qty})});}
function adjQty(pid,d){const i=state.cart.find(x=>x.product_id==pid);if(!i)return;i.quantity=Math.max(1,Number(i.quantity)+d);syncCart('update',pid,i.quantity);renderCart();}
function rmItem(pid){state.cart=state.cart.filter(i=>i.product_id!=pid);syncCart('remove',pid);renderCart();}
document.getElementById('checkoutLink').addEventListener('click',e=>{if(guardGuest('checkout')){e.preventDefault();return;}if(!state.cart.some(i=>i.selected)){e.preventDefault();showToast('Select at least one item to checkout.');}});

/* ── ADD TO CART ── */
function addToCart(product){
  if(guardGuest('add items to your order'))return;
  const found=state.cart.find(i=>i.product_id==product.product_id);
  if(found){found.quantity=Number(found.quantity)+1;syncCart('update',product.product_id,found.quantity);}
  else{state.cart.push({...product,quantity:1,selected:1});syncCart('add',product.product_id);}
  renderCart();openCart();
  showToast(`${product.name} added — 1 sack`);
}
document.querySelectorAll('.add-to-cart').forEach(btn=>{
  btn.addEventListener('click',e=>{
    if(guardGuest('add items to your order'))return;
    const card=e.target.closest('.prod-card');
    addToCart({product_id:+card.dataset.id,name:card.dataset.name,price:+card.dataset.price,image:card.dataset.image,category:card.dataset.category,subcategory:card.dataset.subcategory});
  });
});

/* ── FILTER PILLS ── */
function setCat(val){
  state.activeCat=val;
  document.querySelectorAll('#catList .fpill').forEach(p=>p.classList.toggle('active',p.dataset.cat===val));
  applyFilters();
}
function setSub(val){
  state.activeSub=val;
  document.querySelectorAll('#subList .fpill').forEach(p=>p.classList.toggle('active',p.dataset.sub===val));
  applyFilters();
}
document.querySelectorAll('#catList .fpill').forEach(p=>p.addEventListener('click',()=>setCat(p.dataset.cat)));
document.querySelectorAll('#subList .fpill').forEach(p=>p.addEventListener('click',()=>setSub(p.dataset.sub)));
document.getElementById('resetCat').addEventListener('click',()=>setCat(''));
const resetSubEl=document.getElementById('resetSub');
if(resetSubEl)resetSubEl.addEventListener('click',()=>setSub(''));
document.getElementById('inStockOnly').addEventListener('change',function(){state.inStock=this.checked;applyFilters();});
document.getElementById('searchInput').addEventListener('input',applyFilters);
document.getElementById('sortSelect').addEventListener('change',function(){state.sort=this.value;applyFilters();});

function applyFilters(){
  const q=document.getElementById('searchInput').value.trim().toLowerCase();
  const cat=state.activeCat.toLowerCase();
  const sub=state.activeSub.toLowerCase();
  let cards=[...document.querySelectorAll('.prod-card')];
  let visible=0;
  cards.forEach(card=>{
    const show=card.dataset.name.toLowerCase().includes(q)
      &&(!cat||card.dataset.category.toLowerCase()===cat)
      &&(!sub||card.dataset.subcategory.toLowerCase()===sub)
      &&(!state.inStock||parseInt(card.dataset.stock)>0);
    card.style.display=show?'':'none';
    if(show)visible++;
  });
  document.getElementById('resultsCount').textContent=visible;

  // sort
  const grid=document.getElementById('productGrid');
  cards.filter(c=>c.style.display!=='none').sort((a,b)=>{
    switch(state.sort){
      case 'price-asc':  return parseFloat(a.dataset.price)-parseFloat(b.dataset.price);
      case 'price-desc': return parseFloat(b.dataset.price)-parseFloat(a.dataset.price);
      case 'name-asc':   return a.dataset.name.localeCompare(b.dataset.name);
      case 'name-desc':  return b.dataset.name.localeCompare(a.dataset.name);
      default: return 0;
    }
  }).forEach(c=>grid.appendChild(c));

  // tags
  const tagsEl=document.getElementById('activeTags');
  tagsEl.innerHTML='';
  const tags=[];
  if(state.activeCat) tags.push([state.activeCat,()=>setCat('')]);
  if(state.activeSub) tags.push([state.activeSub,()=>setSub('')]);
  if(state.inStock)   tags.push(['In stock only',()=>{document.getElementById('inStockOnly').checked=false;state.inStock=false;applyFilters();}]);
  if(q)               tags.push([`"${q}"`,()=>{document.getElementById('searchInput').value='';applyFilters();}]);
  if(tags.length){
    const lbl=document.createElement('span');lbl.className='af-label';lbl.textContent='Filtered:';tagsEl.appendChild(lbl);
    tags.forEach(([label,rm])=>{
      const d=document.createElement('div');d.className='af-tag';
      d.innerHTML=`${label}<button>✕</button>`;
      d.querySelector('button').addEventListener('click',rm);
      tagsEl.appendChild(d);
    });
    if(tags.length>1){
      const cl=document.createElement('button');cl.className='af-clear';cl.textContent='Clear all';
      cl.addEventListener('click',resetAll);
      tagsEl.appendChild(cl);
    }
  }

  // empty state
  const existing=grid.querySelector('.empty-state');
  if(existing) existing.remove();
  if(visible===0){
    const es=document.createElement('div');es.className='empty-state';
    es.innerHTML=`<span class="ei">🔍</span><h3>No matches found</h3><p>Try adjusting your filters or search term.</p><button class="btn-reset-all" onclick="resetAll()">Clear all filters</button>`;
    grid.appendChild(es);
  }
}

function resetAll(){
  setCat('');setSub('');
  document.getElementById('inStockOnly').checked=false;state.inStock=false;
  document.getElementById('searchInput').value='';
  document.getElementById('sortSelect').value='default';state.sort='default';
  applyFilters();
}

/* ── REVEAL ── */
const io=new IntersectionObserver(entries=>{entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('visible');io.unobserve(e.target);}});},{threshold:.06});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));

renderCart();
</script>
</body>
</html>