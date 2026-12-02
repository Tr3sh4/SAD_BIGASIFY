<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
if(!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']){
    header("Location: /auth/login.php");
    exit;
}

$userId = $_SESSION['userId'];

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/media.php';
if($conn->connect_error) die("DB Connection failed: ".$conn->connect_error);

// --- Fetch wishlist products ---
$stmt = $conn->prepare("
    SELECT p.*
    FROM wishlists w
    JOIN products p ON w.product_id = p.id
    WHERE w.user_id = ?
    ORDER BY w.created_at DESC
");
$stmt->bind_param("i",$userId);
$stmt->execute();
$wishlist = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($wishlist as &$item) {
    $item['image_url'] = product_image_url($item['image'] ?? null);
}
unset($item);

// --- Fetch cart ---
$cartItems = [];
$subtotal  = 0;

$stmt = $conn->prepare("
    SELECT c.product_id, c.quantity, c.selected, p.name, p.price, p.category, p.subcategory, p.image
    FROM carts c
    JOIN products p ON c.product_id = p.id
    WHERE c.user_id = ?
");
$stmt->bind_param("i",$userId);
$stmt->execute();
$result = $stmt->get_result();
while($row = $result->fetch_assoc()) $cartItems[] = $row;
$stmt->close();
$conn->close();

$cartItems = normalize_cart_items($cartItems);
foreach ($cartItems as $row) {
    if($row['selected']) $subtotal += $row['price'] * $row['qty'];
}

function money($v){ return '₱'.number_format($v,2); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Wishlist — Bigasify</title>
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
  --red:    #c0392b;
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
.page-hero::after{content:'♡';position:absolute;right:6%;top:50%;transform:translateY(-50%);font-size:160px;opacity:.04;line-height:1;pointer-events:none;}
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

/* ── PAGE BODY ── */
.page-body{padding:52px 0 96px;}

/* ── EYEBROW ── */
.eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--grain);margin-bottom:12px;}
.eyebrow::before{content:'';display:block;width:20px;height:1.5px;background:var(--grain);}

/* ── SECTION HEADER ── */
.section-header{margin-bottom:28px;}
.section-title{font-size:clamp(1.5rem,2.2vw,2rem);font-weight:800;color:var(--earth);letter-spacing:-.3px;line-height:1.2;margin-top:4px;}
.section-title em{font-style:italic;font-weight:400;color:var(--grain);}

/* ── STATS ROW ── */
.stats-row{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:48px;}
.stat-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:16px;padding:28px 20px;text-align:center;transition:transform .3s var(--ease),box-shadow .3s;}
.stat-card:hover{transform:translateY(-4px);box-shadow:0 16px 40px rgba(44,26,14,.1);}
.stat-num{font-size:2rem;font-weight:800;color:var(--earth);line-height:1;letter-spacing:-1px;}
.stat-lbl{font-size:10px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);margin-top:6px;}
.stat-accent{display:block;width:24px;height:3px;background:var(--grain);border-radius:2px;margin:10px auto 0;}

/* ── WISHLIST GRID ── */
.wishlist-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:20px;margin-bottom:48px;}

.wl-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;transition:transform .3s var(--ease),box-shadow .3s;display:flex;flex-direction:column;}
.wl-card:hover{transform:translateY(-6px);box-shadow:0 24px 56px rgba(44,26,14,.12);}

.wl-img-wrap{position:relative;aspect-ratio:4/3;overflow:hidden;background:var(--smoke);}
.wl-img-wrap img{width:100%;height:100%;object-fit:cover;transition:transform .5s var(--ease);}
.wl-card:hover .wl-img-wrap img{transform:scale(1.04);}
.wl-remove-btn{position:absolute;top:12px;right:12px;width:32px;height:32px;background:rgba(255,255,255,.92);backdrop-filter:blur(6px);border:1px solid rgba(200,60,60,.15);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#c0392b;font-size:14px;cursor:pointer;transition:background .2s,transform .2s,border-color .2s;z-index:2;}
.wl-remove-btn:hover{background:#fde8e8;border-color:rgba(200,60,60,.4);transform:scale(1.1);}

.wl-body{padding:20px;display:flex;flex-direction:column;flex:1;gap:8px;}
.wl-cat{font-size:10px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--grain);}
.wl-name{font-size:1rem;font-weight:700;color:var(--earth);line-height:1.3;}
.wl-sub{font-size:12px;color:var(--ash);font-weight:500;}
.wl-price{font-size:1.3rem;font-weight:800;color:var(--earth);letter-spacing:-.5px;margin-top:auto;padding-top:8px;}
.wl-price span{font-size:11px;font-weight:500;color:var(--ash);letter-spacing:0;margin-left:4px;}

.wl-footer{padding:0 20px 20px;display:flex;gap:8px;}
.btn-add-cart{flex:1;display:inline-flex;align-items:center;justify-content:center;gap:7px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:11px 16px;border-radius:10px;border:none;cursor:pointer;transition:background .2s,transform .15s,box-shadow .2s;}
.btn-add-cart:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 6px 20px rgba(44,26,14,.2);}
.btn-view{display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;background:var(--fog);border:1px solid var(--smoke);border-radius:10px;color:var(--char);font-size:15px;flex-shrink:0;transition:background .2s,border-color .2s,transform .15s;}
.btn-view:hover{background:var(--husk);border-color:var(--straw);transform:translateY(-1px);}

/* ── EMPTY STATE ── */
.empty-band{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;padding:72px 40px;text-align:center;}
.empty-ico{font-size:4rem;opacity:.25;display:block;margin-bottom:20px;}
.empty-title{font-size:1.4rem;font-weight:800;color:var(--earth);margin-bottom:10px;}
.empty-sub{font-size:14px;color:var(--ash);line-height:1.7;max-width:380px;margin:0 auto 28px;}
.btn-browse{display:inline-flex;align-items:center;gap:8px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:13px 24px;border-radius:10px;transition:background .2s,transform .15s,box-shadow .2s;}
.btn-browse:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 6px 20px rgba(44,26,14,.25);}

/* ── CTA STRIP ── */
.cta-strip{background:linear-gradient(135deg,var(--leaf) 0%,var(--moss) 100%);border-radius:20px;padding:44px 48px;display:flex;align-items:center;justify-content:space-between;gap:32px;position:relative;overflow:hidden;}
.cta-strip::before{content:'🌾';position:absolute;right:5%;top:50%;transform:translateY(-50%);font-size:120px;opacity:.06;line-height:1;pointer-events:none;}
.cta-heading{font-size:clamp(1.2rem,1.8vw,1.6rem);font-weight:800;color:#fff;line-height:1.25;letter-spacing:-.2px;margin-bottom:6px;}
.cta-sub{font-size:13px;color:rgba(255,255,255,.6);font-weight:400;}
.cta-actions{display:flex;gap:10px;flex-shrink:0;}
.btn-cta-solid{display:inline-flex;align-items:center;gap:8px;background:#fff;color:var(--moss);font-size:13px;font-weight:700;padding:12px 22px;border-radius:10px;transition:background .2s,transform .15s;}
.btn-cta-solid:hover{background:var(--rice);transform:translateY(-1px);}
.btn-cta-outline{display:inline-flex;align-items:center;gap:8px;background:transparent;color:rgba(255,255,255,.85);font-size:13px;font-weight:600;padding:11px 20px;border-radius:10px;border:1.5px solid rgba(255,255,255,.28);transition:border-color .2s,color .2s,background .2s;}
.btn-cta-outline:hover{border-color:rgba(255,255,255,.6);color:#fff;background:rgba(255,255,255,.08);}

/* ── CART DRAWER ── */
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
.reveal{opacity:0;transform:translateY(24px);transition:opacity .7s var(--ease),transform .7s var(--ease);}
.reveal.visible{opacity:1;transform:none;}
.d1{transition-delay:.05s;}.d2{transition-delay:.1s;}.d3{transition-delay:.15s;}.d4{transition-delay:.2s;}.d5{transition-delay:.25s;}.d6{transition-delay:.3s;}

/* ── RESPONSIVE ── */
@media(max-width:1024px){
  .stats-row{grid-template-columns:repeat(3,1fr);}
  .cta-strip{flex-direction:column;align-items:flex-start;padding:36px;}
  .wishlist-grid{grid-template-columns:repeat(auto-fill,minmax(220px,1fr));}
}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav,.hdr-cta{display:none;}
  .stats-row{grid-template-columns:1fr 1fr;}
  .cta-actions{flex-direction:column;width:100%;}
  .page-body{padding:36px 0 72px;}
  .wishlist-grid{grid-template-columns:1fr 1fr;}
}
@media(max-width:420px){
  .wishlist-grid{grid-template-columns:1fr;}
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
        <a href="/account/wishlist.php" class="hdr-btn active" title="Wishlist">
          <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 6 3.99 4 6.5 4c1.74 0 3.41.81 4.5 2.09C12.09 4.81 13.76 4 15.5 4 18.01 4 20 6 20 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35Z"/></svg>
          <span class="badge" id="wishlistCount"><?=count($wishlist)?></span>
        </a>
        <button class="hdr-btn" id="openCart" title="Cart">
          <svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 18c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2Zm10 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2ZM8.1 6h12.4l-1.8 8H8.85L8.1 6ZM6.5 4H3V2H1v2H0v2h2l3.6 7.59-1.35 2.44A2 2 0 0 0 6 21h14v-2H6.42l1.1-2H18a2 2 0 0 0 1.82-1.18L22 8a1 1 0 0 0-.93-1.39H7.21L6.8 5z"/></svg>
          <span class="badge" id="cartCount"><?=count($cartItems)?></span>
        </button>
        <a href="/shop/products.php" class="hdr-cta">Order Now →</a>
      </div>
    </div>
  </div>
</header>

<!-- PAGE HERO -->
<div class="page-hero">
  <div class="wrap">
    <div class="page-hero-inner">
      <div class="hero-eyebrow"><span>♡</span> Saved Items</div>
      <h1>My <em>Wishlist</em></h1>
      <p>Rice varieties you've saved for later. Add them to your cart whenever you're ready to order.</p>
    </div>
  </div>
</div>

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <a href="/shop/products.php">Products</a>
      <span class="breadcrumb-sep">›</span>
      <span class="breadcrumb-cur">Wishlist</span>
    </div>
  </div>
</div>

<!-- PAGE BODY -->
<div class="page-body">
  <div class="wrap">

    <!-- STATS -->
    <div class="stats-row reveal">
      <div class="stat-card">
        <div class="stat-num" id="statCount"><?=count($wishlist)?></div>
        <div class="stat-lbl">Saved Items</div>
        <span class="stat-accent"></span>
      </div>
      <div class="stat-card">
        <div class="stat-num">50 kg</div>
        <div class="stat-lbl">Per Sack</div>
        <span class="stat-accent"></span>
      </div>
      <div class="stat-card">
        <div class="stat-num">15+</div>
        <div class="stat-lbl">Varieties Available</div>
        <span class="stat-accent"></span>
      </div>
    </div>

    <!-- SECTION HEADER -->
    <div class="section-header reveal">
      <div class="eyebrow">Your Saved Rice</div>
      <div class="section-title">Wishlist <em>Items</em></div>
    </div>

    <!-- WISHLIST GRID / EMPTY STATE -->
    <?php if(empty($wishlist)): ?>
    <div class="empty-band reveal">
      <span class="empty-ico">♡</span>
      <div class="empty-title">Your wishlist is empty</div>
      <p class="empty-sub">Browse our selection of 15+ premium rice varieties and save the ones you love for later.</p>
      <a href="/shop/products.php" class="btn-browse">Browse Products →</a>
    </div>
    <?php else: ?>
    <div class="wishlist-grid" id="wishlistGrid">
      <?php foreach($wishlist as $idx => $p):
        $img = $p['image_url'] ?? 'placeholder.png';
        $delay = 'd'.( ($idx % 6) + 1 );
      ?>
      <div class="wl-card reveal <?=$delay?>" id="wishlist-row-<?=$p['id']?>">
        <div class="wl-img-wrap">
          <img src="<?=htmlspecialchars($img)?>" alt="<?=htmlspecialchars($p['name'])?>" loading="lazy" onerror="this.src='/assets/placeholder.svg'">
          <button class="wl-remove-btn remove-wishlist-btn" data-product-id="<?=$p['id']?>" title="Remove from wishlist">✕</button>
        </div>
        <div class="wl-body">
          <div class="wl-cat"><?=htmlspecialchars($p['category'] ?: 'Rice')?></div>
          <div class="wl-name"><?=htmlspecialchars($p['name'])?></div>
          <?php if(!empty($p['subcategory'])): ?>
            <div class="wl-sub"><?=htmlspecialchars($p['subcategory'])?></div>
          <?php endif; ?>
          <div class="wl-price"><?=money($p['price'])?> <span>/ sack</span></div>
        </div>
        <div class="wl-footer">
          <form action="/account/wishlist_actions.php" method="post" style="flex:1;display:flex;">
            <input type="hidden" name="product_id" value="<?=$p['id']?>">
            <button name="move_to_cart" class="btn-add-cart">
              <svg viewBox="0 0 24 24" fill="currentColor" width="14" height="14"><path d="M7 18c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2Zm10 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2ZM8.1 6h12.4l-1.8 8H8.85L8.1 6ZM6.5 4H3V2H1v2H0v2h2l3.6 7.59-1.35 2.44A2 2 0 0 0 6 21h14v-2H6.42l1.1-2H18a2 2 0 0 0 1.82-1.18L22 8a1 1 0 0 0-.93-1.39H7.21L6.8 5z"/></svg>
              Add to Cart
            </button>
          </form>
          <a href="/shop/products.php?id=<?=$p['id']?>" class="btn-view" title="View product">↗</a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- CTA STRIP -->
    <div class="cta-strip reveal">
      <div>
        <div class="cta-heading">Ready to place your wholesale order?</div>
        <div class="cta-sub">Browse 15+ rice varieties and get competitive pricing on every sack.</div>
      </div>
      <div class="cta-actions">
        <a class="btn-cta-solid" href="/shop/products.php">Browse Products →</a>
        <a class="btn-cta-outline" href="/pages/contact.php">Get a Quote</a>
      </div>
    </div>

  </div>
</div>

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
const state = { cart: <?=json_encode($cartItems)?> };

/* ── TOAST ── */
function showToast(msg, type=''){
  document.querySelector('.toast')?.remove();
  const t=document.createElement('div');
  t.className='toast';
  t.style.borderLeftColor = type==='success' ? 'var(--sage)' : 'var(--grain)';
  t.innerHTML=`<span>${type==='success'?'✓':'🌾'}</span> ${msg}`;
  document.body.appendChild(t);
  setTimeout(()=>{t.style.transition='opacity .3s';t.style.opacity='0';setTimeout(()=>t.remove(),300);},3000);
}

/* ── CART DRAWER ── */
const backdrop=document.getElementById('cartBackdrop');
const drawer=document.getElementById('cartDrawer');
document.getElementById('openCart').addEventListener('click',()=>{drawer.classList.add('open');backdrop.classList.add('open');document.body.style.overflow='hidden';});
document.getElementById('closeCart').addEventListener('click',()=>{drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';});
backdrop.addEventListener('click',()=>{drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';});

function renderCart(){
  const list=document.getElementById('cartList');
  const total=state.cart.reduce((s,i)=>i.selected?s+Number(i.price)*Number(i.quantity):s,0);
  document.getElementById('cartCount').textContent=state.cart.length;
  document.getElementById('cartTotal').textContent='₱'+total.toLocaleString('en-PH',{minimumFractionDigits:2});
  const selAll=document.getElementById('selAllCb');
  if(selAll) selAll.checked=state.cart.length>0&&state.cart.every(i=>i.selected);
  if(!state.cart.length){
    list.innerHTML=`<div class="cart-empty-state"><span class="ei">🛒</span><p>Your cart is empty.<br>Add rice varieties to get started.</p></div>`;
    return;
  }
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
  list.querySelectorAll('.cb[data-id]').forEach(cb=>cb.onchange=()=>{
    const item=state.cart.find(i=>i.product_id===+cb.dataset.id);
    if(item){item.selected=cb.checked?1:0;syncCart('select',+cb.dataset.id,item.selected);}
    renderCart();
  });
}
document.getElementById('selAllCb').onchange=function(){
  state.cart.forEach(i=>i.selected=this.checked?1:0);
  syncCart('select_all',0,this.checked?1:0);
  renderCart();
};
function syncCart(action,pid,qty=1){
  fetch('/shop/update_cart.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,product_id:pid,qty})});
}
function adjQty(pid,d){const i=state.cart.find(x=>x.product_id==pid);if(!i)return;i.quantity=Math.max(1,Number(i.quantity)+d);syncCart('update',pid,i.quantity);renderCart();}
function rmItem(pid){state.cart=state.cart.filter(i=>i.product_id!=pid);syncCart('remove',pid);renderCart();}
document.getElementById('checkoutLink').addEventListener('click',e=>{
  if(!state.cart.some(i=>i.selected)){e.preventDefault();showToast('Select at least one item to checkout.');}
});

/* ── WISHLIST REMOVE (AJAX) ── */
function removeFromWishlist(productId){
  fetch('/account/wishlist_actions.php',{
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`ajax_remove_wishlist=1&product_id=${productId}`
  }).then(r=>{
    if(r.ok){
      const row=document.getElementById(`wishlist-row-${productId}`);
      if(row){
        row.style.transition='opacity .3s,transform .3s';
        row.style.opacity='0';
        row.style.transform='scale(.96)';
        setTimeout(()=>{
          row.remove();
          const remaining=document.querySelectorAll('#wishlistGrid .wl-card').length;
          document.getElementById('wishlistCount').textContent=remaining;
          document.getElementById('statCount').textContent=remaining;
          if(remaining===0){
            document.getElementById('wishlistGrid').outerHTML=`
              <div class="empty-band reveal visible">
                <span class="empty-ico">♡</span>
                <div class="empty-title">Your wishlist is empty</div>
                <p class="empty-sub">Browse our selection of 15+ premium rice varieties and save the ones you love for later.</p>
                <a href="/shop/products.php" class="btn-browse">Browse Products →</a>
              </div>`;
          }
        },300);
      }
      showToast('Removed from wishlist.');
    } else { throw new Error(); }
  }).catch(()=>showToast('Could not remove item. Please try again.'));
}

document.addEventListener('DOMContentLoaded',()=>{
  document.querySelectorAll('.remove-wishlist-btn').forEach(btn=>{
    btn.addEventListener('click',e=>{
      const pid=e.currentTarget.dataset.productId;
      if(pid) removeFromWishlist(parseInt(pid));
    });
  });
});

/* ── SCROLL REVEAL ── */
const io=new IntersectionObserver(entries=>{
  entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('visible');io.unobserve(e.target);}});
},{threshold:.06});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));

renderCart();
</script>
</body>
</html>