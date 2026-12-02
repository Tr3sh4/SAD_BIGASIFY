<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/media.php';
if($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$userId     = $_SESSION['userId'] ?? null;
$isLoggedIn = !empty($_SESSION['loggedIn']);
$isGuest    = !empty($_SESSION['guest']) && !$isLoggedIn;

$cartItems = [];
$subtotal  = 0;
if($userId) {
    $stmt = $conn->prepare("SELECT c.product_id, c.quantity, c.selected, p.name, p.price, p.category, p.subcategory, p.image FROM carts c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?");
    $stmt->bind_param("i", $userId); $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) $cartItems[] = $row;
    $stmt->close();
    $cartItems = normalize_cart_items($cartItems);
    foreach ($cartItems as $row) { if($row['selected']) $subtotal += $row['price'] * $row['qty']; }
}

$wishlistCount = 0;
if($userId) {
    $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM wishlists WHERE user_id = ?");
    $stmt->bind_param("i",$userId); $stmt->execute();
    $res  = $stmt->get_result()->fetch_assoc();
    $wishlistCount = $res['cnt'] ?? 0;
    $stmt->close();
}

$contactContent = [
    'title'    => 'Contact Us',
    'subtitle' => 'Reach out for wholesale inquiries, bulk pricing, or any questions about our rice varieties.',
    'email'    => 'bigasify@gmail.com',
    'phone'    => '+63 912 345 6789',
    'hours'    => 'Mon–Sat, 8:00am–6:00pm',
    'address'  => 'White Lane Gate, Pasig City, Metro Manila, Philippines',
];
$stmt = $conn->prepare("SELECT title, subtitle, content FROM cms_pages WHERE page_name = 'contact' LIMIT 1");
if($stmt) {
    $stmt->execute();
    $result = $stmt->get_result();
    if($row = $result->fetch_assoc()) {
        $contactContent['title']    = $row['title'];
        $contactContent['subtitle'] = $row['subtitle'];
    }
    $stmt->close();
}
$conn->close();
function money($v){ return '₱'.number_format($v,2); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?=htmlspecialchars($contactContent['title'])?> — Bigasify</title>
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
.page-hero::after{content:'📞';position:absolute;right:6%;top:50%;transform:translateY(-50%);font-size:160px;opacity:.04;line-height:1;pointer-events:none;}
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

/* ── TWO-COL LAYOUT ── */
.contact-layout{display:grid;grid-template-columns:1fr 400px;gap:24px;align-items:start;}

/* ── FORM CARD ── */
.form-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;padding:36px;box-shadow:0 8px 40px rgba(44,26,14,.07);}
.card-title{font-size:1.2rem;font-weight:800;color:var(--earth);letter-spacing:-.2px;margin-bottom:4px;}
.card-sub{font-size:13px;color:var(--ash);font-weight:400;margin-bottom:28px;line-height:1.6;}

.form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
.field{display:flex;flex-direction:column;gap:6px;margin-bottom:16px;}
.field:last-child{margin-bottom:0;}
.field label{font-size:10px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);}
.field input,
.field select,
.field textarea{padding:11px 14px;border:1.5px solid var(--smoke);border-radius:10px;background:var(--fog);color:var(--earth);font-family:var(--ff);font-size:13.5px;font-weight:500;outline:none;transition:border-color .2s,box-shadow .2s;width:100%;}
.field input:focus,
.field select:focus,
.field textarea:focus{border-color:var(--grain);box-shadow:0 0 0 3px rgba(184,137,42,.1);background:var(--white);}
.field input::placeholder,
.field textarea::placeholder{color:var(--ash);font-weight:400;}
.field textarea{resize:vertical;min-height:130px;line-height:1.7;}
.field select{cursor:pointer;}

.btn-submit{display:inline-flex;align-items:center;gap:8px;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:13.5px;font-weight:700;padding:13px 28px;border-radius:11px;border:none;cursor:pointer;transition:background .2s,transform .15s,box-shadow .2s;margin-top:4px;}
.btn-submit:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 8px 24px rgba(44,26,14,.25);}
.btn-submit svg{width:15px;height:15px;}

/* ── INFO SIDEBAR ── */
.info-sidebar{display:flex;flex-direction:column;gap:16px;}

.info-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;padding:28px;box-shadow:0 8px 40px rgba(44,26,14,.07);}

.info-list{display:flex;flex-direction:column;gap:0;}
.info-item{display:flex;align-items:flex-start;gap:14px;padding:16px 0;border-bottom:1px solid var(--smoke);}
.info-item:first-child{padding-top:0;}
.info-item:last-child{border-bottom:none;padding-bottom:0;}
.info-ico{width:40px;height:40px;background:var(--fog);border:1px solid var(--smoke);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0;}
.info-lbl{font-size:10px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);margin-bottom:3px;}
.info-val{font-size:13.5px;font-weight:600;color:var(--earth);}

/* ── QUICK LINKS CARD ── */
.quick-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;padding:24px;box-shadow:0 8px 40px rgba(44,26,14,.07);}
.quick-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:16px;}
.quick-tile{background:var(--fog);border:1px solid var(--smoke);border-radius:12px;padding:16px 12px;text-align:center;transition:background .2s,border-color .2s,transform .2s;}
.quick-tile:hover{background:var(--husk);border-color:var(--straw);transform:translateY(-2px);}
.quick-tile .q-ico{font-size:18px;margin-bottom:7px;}
.quick-tile h5{font-size:12px;font-weight:700;color:var(--earth);margin-bottom:3px;}
.quick-tile p{font-size:11px;color:var(--ash);font-weight:400;line-height:1.4;}

/* ── DARK CONTACT BAND ── */
.contact-band{background:var(--earth);border-radius:20px;padding:40px 48px;display:flex;align-items:center;justify-content:space-between;gap:32px;margin-top:24px;position:relative;overflow:hidden;}
.contact-band::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 50% 100% at 80% 50%,rgba(184,137,42,.15) 0%,transparent 70%);pointer-events:none;}
.contact-band-text{position:relative;}
.cb-eyebrow{font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--straw);margin-bottom:8px;}
.cb-title{font-size:1.3rem;font-weight:800;color:#fff;line-height:1.2;letter-spacing:-.2px;margin-bottom:6px;}
.cb-sub{font-size:13px;color:rgba(255,255,255,.5);font-weight:400;}
.contact-band-actions{display:flex;gap:10px;flex-shrink:0;position:relative;}
.btn-band-solid{display:inline-flex;align-items:center;gap:8px;background:#fff;color:var(--earth);font-family:var(--ff);font-size:13px;font-weight:700;padding:12px 22px;border-radius:10px;transition:background .2s,transform .15s;}
.btn-band-solid:hover{background:var(--rice);transform:translateY(-1px);}
.btn-band-outline{display:inline-flex;align-items:center;gap:8px;background:transparent;color:rgba(255,255,255,.8);font-family:var(--ff);font-size:13px;font-weight:600;padding:11px 20px;border-radius:10px;border:1.5px solid rgba(255,255,255,.25);transition:all .2s;}
.btn-band-outline:hover{border-color:rgba(255,255,255,.6);color:#fff;background:rgba(255,255,255,.07);}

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
.reveal{opacity:0;transform:translateY(22px);transition:opacity .7s var(--ease),transform .7s var(--ease);}
.reveal.visible{opacity:1;transform:none;}
.d1{transition-delay:.08s;}.d2{transition-delay:.16s;}

/* ── RESPONSIVE ── */
@media(max-width:1024px){
  .contact-layout{grid-template-columns:1fr;}
  .contact-band{flex-direction:column;align-items:flex-start;padding:32px;}
}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav,.hdr-cta{display:none;}
  .form-row{grid-template-columns:1fr;}
  .quick-grid{grid-template-columns:1fr 1fr;}
  .contact-band-actions{flex-direction:column;width:100%;}
  .page-body{padding:36px 0 72px;}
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
        <a href="/pages/contact.php" class="active">Contact</a>
      </nav>
      <div class="nav-actions">
        <?php if(!$isLoggedIn): ?>
          <a href="/auth/login.php" class="hdr-btn" title="Login"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.8 0 5-2.2 5-5s-2.2-5-5-5-5 2.2-5 5 2.2 5 5 5Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg></a>
        <?php else: ?>
          <a href="/account/profile.php" class="hdr-btn" title="My Account"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></a>
        <?php endif; ?>
        <a href="/account/wishlist.php" class="hdr-btn" title="Wishlist">
          <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 6 3.99 4 6.5 4c1.74 0 3.41.81 4.5 2.09C12.09 4.81 13.76 4 15.5 4 18.01 4 20 6 20 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35Z"/></svg>
          <span class="badge" id="wishlistCount"><?=$wishlistCount?></span>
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
      <div class="hero-eyebrow"><span>📞</span> Get in Touch</div>
      <h1><?=htmlspecialchars($contactContent['title'])?></h1>
      <p><?=htmlspecialchars($contactContent['subtitle'])?></p>
    </div>
  </div>
</div>

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <span class="breadcrumb-cur">Contact Us</span>
    </div>
  </div>
</div>

<!-- PAGE BODY -->
<div class="page-body">
  <div class="wrap">

    <div class="contact-layout">

      <!-- FORM -->
      <div class="form-card reveal">
        <div class="card-title">Send a Message</div>
        <div class="card-sub">Fill out the form and our team will get back to you within 24 hours.</div>
        <form id="contactForm">
          <div class="form-row">
            <div class="field"><label>Full Name</label><input type="text" placeholder="Your full name" required></div>
            <div class="field"><label>Email</label><input type="email" placeholder="you@email.com" required></div>
          </div>
          <div class="field">
            <label>Inquiry Type</label>
            <select>
              <option>Wholesale / Bulk Order Pricing</option>
              <option>Product Availability</option>
              <option>Delivery &amp; Logistics</option>
              <option>Order Support</option>
              <option>General Question</option>
            </select>
          </div>
          <div class="field">
            <label>Message</label>
            <textarea placeholder="Tell us about your wholesale requirements — rice variety, quantity, delivery area..."></textarea>
          </div>
          <button class="btn-submit" type="submit">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
            Send Message
          </button>
        </form>
      </div>

      <!-- SIDEBAR -->
      <div class="info-sidebar">

        <!-- Contact Details -->
        <div class="info-card reveal d1">
          <div class="card-title" style="margin-bottom:4px;">Store Information</div>
          <div class="card-sub" style="margin-bottom:20px;">Reach us through any of these channels.</div>
          <div class="info-list">
            <div class="info-item">
              <div class="info-ico">📧</div>
              <div>
                <div class="info-lbl">Email</div>
                <div class="info-val"><?=htmlspecialchars($contactContent['email'])?></div>
              </div>
            </div>
            <div class="info-item">
              <div class="info-ico">📞</div>
              <div>
                <div class="info-lbl">Phone / Viber</div>
                <div class="info-val"><?=htmlspecialchars($contactContent['phone'])?></div>
              </div>
            </div>
            <div class="info-item">
              <div class="info-ico">⏰</div>
              <div>
                <div class="info-lbl">Business Hours</div>
                <div class="info-val"><?=htmlspecialchars($contactContent['hours'])?></div>
              </div>
            </div>
            <div class="info-item">
              <div class="info-ico">📍</div>
              <div>
                <div class="info-lbl">Location / Pick-up</div>
                <div class="info-val"><?=htmlspecialchars($contactContent['address'])?></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Quick Links -->
        <div class="quick-card reveal d2">
          <div class="card-title" style="font-size:1rem;">Quick Links</div>
          <div class="quick-grid">
            <a class="quick-tile" href="/shop/products.php">
              <div class="q-ico">🛒</div>
              <h5>Browse Products</h5>
              <p>View all 15+ varieties</p>
            </a>
            <a class="quick-tile" href="/pages/about.php">
              <div class="q-ico">🌾</div>
              <h5>About Us</h5>
              <p>Our story &amp; values</p>
            </a>
            <a class="quick-tile" href="/account/wishlist.php">
              <div class="q-ico">♡</div>
              <h5>Wishlist</h5>
              <p>Your saved items</p>
            </a>
            <a class="quick-tile" href="/shop/checkout.php">
              <div class="q-ico">📦</div>
              <h5>Checkout</h5>
              <p>Place your order</p>
            </a>
          </div>
        </div>

      </div>
    </div>

    <!-- BOTTOM BAND -->
    <div class="contact-band reveal">
      <div class="contact-band-text">
        <div class="cb-eyebrow">Wholesale Partners</div>
        <div class="cb-title">Ready to place your first order?</div>
        <div class="cb-sub">Browse 15+ rice varieties and enjoy competitive pricing on every sack.</div>
      </div>
      <div class="contact-band-actions">
        <a class="btn-band-solid" href="/shop/products.php">Browse Products →</a>
        <a class="btn-band-outline" href="/pages/about.php">Learn About Us</a>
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
const sess  = { loggedIn: <?=$isLoggedIn?'true':'false'?>, guest: <?=$isGuest?'true':'false'?> };
const state = { cart: <?=json_encode($cartItems)?> };

function showToast(msg){document.querySelector('.toast')?.remove();const t=document.createElement('div');t.className='toast';t.innerHTML=`<span>🌾</span> ${msg}`;document.body.appendChild(t);setTimeout(()=>{t.style.transition='opacity .3s';t.style.opacity='0';setTimeout(()=>t.remove(),300);},3000);}
function guardGuest(a){if(sess.guest){showToast(`Please log in to ${a}.`);return true;}return false;}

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

/* FORM */
document.getElementById('contactForm').addEventListener('submit',function(e){
  e.preventDefault();
  showToast("Message sent! We'll get back to you soon.");
  this.reset();
});

/* REVEAL */
const io=new IntersectionObserver(entries=>{entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('visible');io.unobserve(e.target);}});},{threshold:.07});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));

renderCart();
</script>
</body>
</html>