<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
block_admin_from_storefront();

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/media.php';
require_once __DIR__ . '/../config/paypal.php';
if($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$isLoggedIn = !empty($_SESSION['loggedIn']);
$isGuest    = !empty($_SESSION['guest']) && !$isLoggedIn;
$userId     = $_SESSION['userId'] ?? null;
$cartItems  = [];
$subtotal   = 0;
$userData   = [];
$defaultAddress = [];

if($userId) {
    $userRes = $conn->prepare("SELECT CONCAT(first_name, ' ', last_name) AS full_name, email, phone FROM users WHERE id=?");
    $userRes->bind_param("i", $userId);
    $userRes->execute();
    $userData = $userRes->get_result()->fetch_assoc() ?? [];
    $userRes->close();

    $addrRes = $conn->prepare("SELECT address_line, city FROM addresses WHERE user_id=? AND is_default=1 LIMIT 1");
    $addrRes->bind_param("i", $userId);
    $addrRes->execute();
    $defaultAddress = $addrRes->get_result()->fetch_assoc() ?? [];
    $addrRes->close();

    $stmt = $conn->prepare("SELECT c.product_id, c.quantity, c.selected, p.name, p.price, p.category, p.subcategory, p.image FROM carts c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?");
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
    $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM wishlists WHERE user_id=?");
    $stmt->bind_param("i",$userId); $stmt->execute();
    $res  = $stmt->get_result()->fetch_assoc();
    $wishlistCount = $res['cnt'] ?? 0;
    $stmt->close();
}

$showSelected  = isset($_GET['from_cart']) && $_GET['from_cart'] == '1';
$selectedItems = array_filter($cartItems, fn($item) => ($item['selected'] ?? 0) == 1);
$conn->close();

function money($v){ return '₱'.number_format($v,2); }

$totalSelectedQty = 0;
$totalSelectedProducts = 0;
foreach($selectedItems as $item) {
    $totalSelectedQty += intval($item['qty'] ?? $item['quantity'] ?? 1);
    $totalSelectedProducts++;
}
$isBulkOrder = ($totalSelectedQty >= 2 || $totalSelectedProducts >= 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout — Bigasify</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,400;0,600;0,700;0,900;1,400;1,600&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<?php if (!empty(PAYPAL_CLIENT_ID)): ?>
<script src="https://www.paypal.com/sdk/js?client-id=<?=urlencode(PAYPAL_CLIENT_ID)?>&currency=PHP&intent=capture&components=buttons"></script>
<?php endif; ?>
<style>
:root {
  --rice:   #faf5eb;
  --husk:   #f0e6cc;
  --straw:  #d4b483;
  --grain:  #b8892a;
  --bark:   #7a4f1e;
  --earth:  #2c1a0e;
  --leaf:   #3d6b35;
  --moss:   #2a5024;
  --fog:    #f7f2e8;
  --smoke:  #e8dfc8;
  --ash:    #7a6a58;
  --char:   #4a3828;
  --white:  #ffffff;
  --bulk:   #1a4a6e;
  --bulk-light: #e8f2fa;
  --bulk-border: #b8d4ea;
  --gold:   #c9922a;
  --ff-head: 'Fraunces', Georgia, serif;
  --ff: 'DM Sans', sans-serif;
  --ease: cubic-bezier(.16,1,.3,1);
  --r: 16px;
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{scroll-behavior:smooth;}
body{font-family:var(--ff);background:var(--rice);color:var(--earth);-webkit-font-smoothing:antialiased;overflow-x:hidden;font-size:15px;line-height:1.6;}
img{display:block;max-width:100%;}
a{text-decoration:none;color:inherit;}
button{font-family:inherit;cursor:pointer;border:none;background:none;}
input,select,textarea{font-family:inherit;}
::-webkit-scrollbar{width:5px;}
::-webkit-scrollbar-track{background:var(--husk);}
::-webkit-scrollbar-thumb{background:var(--straw);border-radius:3px;}

.wrap{max-width:1280px;margin:0 auto;padding:0 48px;}

/* ── HEADER ── */
.site-header{position:sticky;top:0;left:0;right:0;z-index:500;background:rgba(250,245,235,.97);backdrop-filter:blur(16px) saturate(200%);box-shadow:0 1px 0 rgba(180,140,80,.15),0 4px 24px rgba(44,26,14,.07);}
.header-inner{display:flex;align-items:center;height:72px;}
.logo{display:flex;align-items:center;gap:12px;margin-right:auto;}
.logo-mark{width:42px;height:42px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:12px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(122,79,30,.35);flex-shrink:0;}
.logo-mark svg{width:22px;height:22px;fill:#fff;}
.logo-name{font-family:var(--ff-head);font-size:1.3rem;font-weight:700;color:var(--earth);letter-spacing:-.3px;display:block;}
.logo-tagline{font-size:10px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);display:block;margin-top:1px;}
.main-nav{display:flex;align-items:center;gap:2px;margin-right:24px;}
.main-nav a{font-size:14px;font-weight:600;color:var(--char);padding:8px 16px;border-radius:8px;transition:background .2s,color .2s;position:relative;}
.main-nav a:hover{background:var(--husk);color:var(--earth);}
.main-nav a.active{color:var(--moss);}
.nav-actions{display:flex;align-items:center;gap:6px;}
.hdr-btn{position:relative;width:40px;height:40px;background:var(--husk);border:1px solid rgba(180,140,80,.2);border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--char);transition:background .2s,border-color .2s,transform .15s;}
.hdr-btn:hover{background:var(--smoke);border-color:var(--straw);transform:translateY(-1px);}
.hdr-btn svg{width:18px;height:18px;}
.badge{position:absolute;top:-5px;right:-5px;background:var(--grain);color:#fff;font-size:9px;font-weight:700;min-width:17px;height:17px;border-radius:9px;display:flex;align-items:center;justify-content:center;padding:0 4px;border:2px solid var(--rice);}
.hdr-cta{display:inline-flex;align-items:center;gap:7px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:9px 18px;border-radius:10px;margin-left:4px;transition:background .2s,transform .15s,box-shadow .2s;}
.hdr-cta:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 6px 20px rgba(44,26,14,.25);}

/* ── PAGE HERO ── */
.page-hero{background:var(--earth);position:relative;overflow:hidden;padding:48px 0 40px;}
.page-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 70% 80% at 50% 110%,rgba(184,137,42,.22) 0%,transparent 70%);}
.page-hero::after{content:'🌾';position:absolute;right:6%;top:50%;transform:translateY(-50%);font-size:130px;opacity:.04;line-height:1;pointer-events:none;}
.page-hero-inner{position:relative;z-index:1;text-align:center;max-width:520px;margin:0 auto;}
.hero-eyebrow{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);color:var(--straw);font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;padding:6px 16px;border-radius:100px;margin-bottom:16px;}
.page-hero h1{font-family:var(--ff-head);font-size:clamp(1.8rem,3.5vw,2.6rem);font-weight:700;color:#fff;line-height:1.15;letter-spacing:-.5px;margin-bottom:10px;}
.page-hero h1 em{font-style:italic;color:var(--straw);}
.page-hero p{font-size:14px;color:rgba(255,255,255,.5);}

/* ── BREADCRUMB ── */
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--smoke);}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;height:44px;font-size:12.5px;font-weight:500;color:var(--ash);}
.breadcrumb-inner a{color:var(--ash);transition:color .2s;}
.breadcrumb-inner a:hover{color:var(--grain);}
.breadcrumb-sep{opacity:.4;font-size:10px;}
.breadcrumb-cur{color:var(--earth);font-weight:600;}

/* ── STEPS BAR ── */
.steps-bar{background:var(--white);border-bottom:1px solid var(--smoke);padding:0;}
.steps-inner{display:flex;align-items:center;height:56px;gap:0;}
.step{display:flex;align-items:center;gap:10px;padding:0 28px;height:100%;font-size:13px;font-weight:600;color:var(--ash);border-bottom:2px solid transparent;flex-shrink:0;}
.step.active{color:var(--earth);border-bottom-color:var(--grain);}
.step.done{color:var(--moss);}
.step-num{width:22px;height:22px;border-radius:50%;background:var(--husk);border:1.5px solid var(--smoke);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;}
.step.active .step-num{background:var(--grain);border-color:var(--grain);color:#fff;}
.step.done .step-num{background:var(--moss);border-color:var(--moss);color:#fff;}
.step-sep{flex:1;height:1px;background:var(--smoke);}

/* ── ORDER TYPE BANNER ── */
.order-type-banner{border-radius:16px;padding:14px 20px;margin-bottom:20px;display:flex;align-items:center;gap:14px;border:1.5px solid;}
.order-type-banner.single{background:rgba(61,107,53,.06);border-color:rgba(61,107,53,.2);}
.order-type-banner.bulk{background:rgba(26,74,110,.06);border-color:rgba(26,74,110,.2);}
.otb-icon{font-size:28px;flex-shrink:0;}
.otb-title{font-family:var(--ff-head);font-size:1rem;font-weight:700;margin-bottom:2px;}
.order-type-banner.single .otb-title{color:var(--moss);}
.order-type-banner.bulk .otb-title{color:var(--bulk);}
.otb-desc{font-size:12.5px;color:var(--ash);font-weight:500;}

/* ── BULK DISCOUNT TIERS ── */
.discount-tiers{background:var(--white);border:1px solid rgba(26,74,110,.15);border-radius:16px;overflow:hidden;margin-bottom:20px;}
.dt-head{background:var(--bulk);color:#fff;padding:12px 20px;display:flex;align-items:center;gap:10px;font-size:13px;font-weight:700;}
.dt-head span{font-size:18px;}
.dt-grid{display:grid;grid-template-columns:repeat(4,1fr);}
.dt-tier{padding:14px 12px;text-align:center;border-right:1px solid rgba(26,74,110,.1);position:relative;}
.dt-tier:last-child{border-right:none;}
.dt-tier.active-tier{background:rgba(26,74,110,.06);}
.dt-tier.active-tier::after{content:'✓ Applied';position:absolute;bottom:6px;left:50%;transform:translateX(-50%);font-size:9px;font-weight:700;color:var(--bulk);letter-spacing:.5px;text-transform:uppercase;}
.dt-qty{font-size:11px;font-weight:700;color:var(--ash);letter-spacing:.5px;text-transform:uppercase;margin-bottom:4px;}
.dt-pct{font-family:var(--ff-head);font-size:1.4rem;font-weight:700;color:var(--bulk);line-height:1;}
.dt-label{font-size:11px;color:var(--ash);margin-top:2px;}

/* ── PAGE BODY ── */
.page-body{padding:36px 0 96px;}

/* ── CHECKOUT LAYOUT ── */
.checkout-layout{display:grid;grid-template-columns:1fr 380px;gap:28px;align-items:start;}

/* ── SECTION CARDS ── */
.co-card{background:var(--white);border:1px solid rgba(180,140,80,.12);border-radius:20px;overflow:hidden;margin-bottom:16px;}
.co-card:last-child{margin-bottom:0;}
.co-card-head{padding:18px 24px;border-bottom:1px solid var(--smoke);display:flex;align-items:center;justify-content:space-between;}
.co-card-title{font-size:.95rem;font-weight:700;color:var(--earth);display:flex;align-items:center;gap:10px;}
.co-card-title .ico{font-size:16px;}
.co-card-body{padding:22px;}

/* ── FORM FIELDS ── */
.field-grid{display:grid;gap:14px;}
.field-grid-2{grid-template-columns:1fr 1fr;}
.field{display:flex;flex-direction:column;gap:5px;}
.field label{font-size:11px;font-weight:700;color:var(--char);letter-spacing:.8px;text-transform:uppercase;}
.field input,.field select,.field textarea{background:var(--fog);border:1.5px solid var(--smoke);border-radius:10px;padding:11px 14px;font-size:14px;color:var(--earth);font-weight:500;outline:none;transition:border-color .2s,box-shadow .2s;appearance:none;-webkit-appearance:none;}
.field select{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%237a6a58' stroke-width='2'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:36px;}
.field input:focus,.field select:focus{border-color:var(--grain);box-shadow:0 0 0 3px rgba(184,137,42,.12);}
.field input::placeholder{color:var(--ash);font-weight:400;}
.field-full{grid-column:1/-1;}
.field select:disabled{opacity:.45;cursor:not-allowed;}

/* ── AUTOFILL BUTTON ── */
.autofill-btn{display:inline-flex;align-items:center;gap:7px;background:var(--fog);border:1px solid var(--smoke);color:var(--char);font-size:12px;font-weight:600;padding:7px 14px;border-radius:8px;cursor:pointer;transition:all .2s;}
.autofill-btn:hover{background:var(--husk);border-color:var(--straw);}
.autofill-btn.active{background:rgba(61,107,53,.08);border-color:var(--moss);color:var(--moss);}

/* ── DELIVERY OPTIONS ── */
.delivery-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.delivery-opt{position:relative;}
.delivery-opt input[type="radio"]{position:absolute;opacity:0;width:0;height:0;}

/* Base label — unselected */
.delivery-opt-label{
  display:flex;align-items:flex-start;gap:12px;
  background:var(--fog);
  border:1.5px solid var(--smoke);
  border-radius:14px;padding:14px;
  cursor:pointer;transition:all .2s;
}

/* Standard selected */
.delivery-opt input:checked + .delivery-opt-label{
  border-color:var(--grain);
  background:rgba(184,137,42,.06);
  box-shadow:0 0 0 3px rgba(184,137,42,.1);
}

/* Bulk-option selected */
.delivery-opt.bulk-only input:checked + .delivery-opt-label{
  border-color:var(--bulk);
  background:rgba(26,74,110,.05);
  box-shadow:0 0 0 3px rgba(26,74,110,.1);
}

/* Disabled */
.delivery-opt.disabled-opt .delivery-opt-label{
  opacity:.4;cursor:not-allowed;pointer-events:none;
}

.delivery-opt-radio{width:18px;height:18px;border-radius:50%;border:2px solid var(--straw);flex-shrink:0;margin-top:1px;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.delivery-opt input:checked + .delivery-opt-label .delivery-opt-radio{border-color:var(--grain);background:var(--grain);}
.delivery-opt.bulk-only input:checked + .delivery-opt-label .delivery-opt-radio{border-color:var(--bulk);background:var(--bulk);}
.delivery-opt input:checked + .delivery-opt-label .delivery-opt-radio::after{content:'';width:6px;height:6px;border-radius:50%;background:#fff;}

.delivery-opt-info{flex:1;}
.delivery-opt-name{font-size:13px;font-weight:700;color:var(--earth);margin-bottom:2px;}
.delivery-opt-desc{font-size:11.5px;color:var(--ash);font-weight:400;line-height:1.45;}
.delivery-fee-badge{display:inline-block;font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding:3px 10px;border-radius:100px;margin-top:6px;}
.fee-free{background:rgba(61,107,53,.1);color:var(--moss);border:1px solid rgba(61,107,53,.2);}
.fee-paid{background:rgba(184,137,42,.1);color:var(--bark);border:1px solid rgba(184,137,42,.2);}
.fee-bulk{background:rgba(26,74,110,.1);color:var(--bulk);border:1px solid rgba(26,74,110,.2);}
.bulk-badge{display:inline-flex;align-items:center;gap:4px;font-size:9px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding:2px 8px;border-radius:100px;background:rgba(26,74,110,.1);color:var(--bulk);border:1px solid rgba(26,74,110,.2);margin-left:6px;}

/* ── RESTRICTION NOTICE ── */
.restriction-notice{border-radius:10px;padding:10px 14px;margin-top:10px;font-size:12.5px;font-weight:500;display:none;}
.restriction-notice.warn{background:rgba(184,137,42,.07);border:1px solid rgba(184,137,42,.22);color:var(--bark);}
.restriction-notice.info{background:rgba(26,74,110,.06);border:1px solid rgba(26,74,110,.18);color:var(--bulk);}

/* ── PICKUP BANNER ── */
.pickup-banner{background:linear-gradient(135deg,rgba(61,107,53,.08),rgba(42,80,36,.05));border:1px solid rgba(61,107,53,.2);border-radius:14px;padding:18px 20px;margin-top:16px;display:none;}
.pickup-banner h4{font-size:.88rem;font-weight:700;color:var(--moss);margin-bottom:10px;display:flex;align-items:center;gap:7px;}
.pickup-banner p{font-size:13px;color:var(--char);margin-bottom:4px;font-weight:500;}
.pickup-note{margin-top:10px;font-size:12px;color:var(--moss);background:rgba(61,107,53,.08);border-radius:8px;padding:8px 12px;font-weight:500;}

/* ── PAYMENT OPTIONS ── */
.pay-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.pay-opt{position:relative;}
.pay-opt input[type="radio"]{position:absolute;opacity:0;width:0;height:0;}
.pay-opt-label{display:flex;align-items:center;gap:12px;background:var(--fog);border:1.5px solid var(--smoke);border-radius:14px;padding:14px;cursor:pointer;transition:all .2s;}
.pay-opt input:checked + .pay-opt-label{border-color:var(--grain);background:rgba(184,137,42,.06);box-shadow:0 0 0 3px rgba(184,137,42,.1);}
.pay-opt-radio{width:18px;height:18px;border-radius:50%;border:2px solid var(--straw);flex-shrink:0;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.pay-opt input:checked + .pay-opt-label .pay-opt-radio{border-color:var(--grain);background:var(--grain);}
.pay-opt input:checked + .pay-opt-label .pay-opt-radio::after{content:'';width:6px;height:6px;border-radius:50%;background:#fff;}
.pay-opt-ico{font-size:22px;flex-shrink:0;}
.pay-opt-info{flex:1;}
.pay-opt-name{font-size:13px;font-weight:700;color:var(--earth);}
.pay-opt-desc{font-size:11.5px;color:var(--ash);}
.pickup-cod-note{background:rgba(184,137,42,.07);border:1px solid rgba(184,137,42,.2);border-radius:10px;padding:12px 14px;margin-top:12px;font-size:13px;color:var(--bark);font-weight:500;display:none;}
.paypal-wrapper{margin-top:14px;display:none;}
.paypal-note{background:rgba(44,26,14,.04);border:1px solid var(--smoke);border-radius:10px;padding:10px 14px;font-size:12px;color:var(--ash);font-weight:500;margin-bottom:10px;}

/* ── ORDER SUMMARY ── */
.summary-card{background:var(--white);border:1px solid rgba(180,140,80,.12);border-radius:20px;overflow:hidden;position:sticky;top:88px;}
.summary-head{padding:20px 24px;border-bottom:1px solid var(--smoke);}
.summary-head-title{font-family:var(--ff-head);font-size:1.05rem;font-weight:700;color:var(--earth);}
.summary-head-sub{font-size:11px;color:var(--ash);font-weight:500;margin-top:2px;}
.summary-items{padding:14px;display:flex;flex-direction:column;gap:8px;max-height:260px;overflow-y:auto;}
.summary-empty{text-align:center;padding:32px 20px;}
.summary-empty .ei{font-size:2.5rem;opacity:.25;display:block;margin-bottom:10px;}
.summary-empty p{font-size:13px;color:var(--ash);}
.sum-item{display:grid;grid-template-columns:46px 1fr auto;gap:10px;align-items:center;background:var(--fog);border:1px solid var(--smoke);border-radius:12px;padding:10px 12px;}
.sum-item-img{width:46px;height:46px;border-radius:8px;object-fit:cover;background:var(--smoke);}
.sum-item-name{font-size:13px;font-weight:700;color:var(--earth);line-height:1.3;margin-bottom:1px;}
.sum-item-meta{font-size:11px;color:var(--ash);font-weight:500;}
.sum-item-price{font-size:13px;font-weight:800;color:var(--earth);white-space:nowrap;}
.summary-divider{height:1px;background:var(--smoke);margin:0 16px;}
.summary-totals{padding:16px 20px;display:flex;flex-direction:column;gap:8px;}
.sum-row{display:flex;justify-content:space-between;align-items:center;font-size:13px;}
.sum-row-lbl{color:var(--ash);font-weight:500;}
.sum-row-val{font-weight:700;color:var(--char);}
.sum-row.discount .sum-row-val{color:var(--moss);}
.sum-row.total{border-top:1px solid var(--smoke);padding-top:10px;margin-top:4px;}
.sum-row.total .sum-row-lbl{font-size:14px;font-weight:700;color:var(--earth);}
.sum-row.total .sum-row-val{font-family:var(--ff-head);font-size:1.5rem;font-weight:700;color:var(--earth);}
.summary-footer{padding:16px 20px;border-top:1px solid var(--smoke);}
.btn-place-order{display:flex;align-items:center;justify-content:center;gap:9px;width:100%;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:14px;font-weight:700;padding:15px;border-radius:12px;transition:all .2s;border:none;cursor:pointer;}
.btn-place-order:hover:not(:disabled){background:var(--bark);transform:translateY(-1px);box-shadow:0 8px 24px rgba(44,26,14,.25);}
.btn-place-order:disabled{opacity:.5;cursor:not-allowed;}
.secure-note{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:10px;font-size:11.5px;color:var(--ash);font-weight:500;}

/* ── CART DRAWER ── */
.cart-backdrop{position:fixed;inset:0;background:rgba(26,15,7,.5);backdrop-filter:blur(4px);z-index:800;opacity:0;pointer-events:none;transition:opacity .3s;}
.cart-backdrop.open{opacity:1;pointer-events:all;}
.cart-drawer{position:fixed;top:0;right:0;bottom:0;width:min(440px,96vw);background:var(--rice);border-left:1px solid var(--husk);z-index:801;transform:translateX(110%);transition:transform .4s var(--ease);display:flex;flex-direction:column;box-shadow:-24px 0 72px rgba(26,15,7,.18);}
.cart-drawer.open{transform:translateX(0);}
.cart-dr-head{display:flex;align-items:center;justify-content:space-between;padding:22px 24px;border-bottom:1px solid var(--husk);background:#fff;}
.cart-dr-title{font-family:var(--ff-head);font-size:1.05rem;font-weight:700;color:var(--earth);}
.cart-dr-sub{font-size:11px;color:var(--ash);font-weight:500;margin-top:2px;}
.cart-close-btn{width:32px;height:32px;background:var(--fog);border:1px solid var(--smoke);border-radius:8px;display:flex;align-items:center;justify-content:center;color:var(--char);font-size:14px;cursor:pointer;transition:all .2s;}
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
.qty-b{width:26px;height:26px;background:var(--husk);border:1px solid var(--smoke);border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:var(--earth);cursor:pointer;transition:all .2s;}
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
.total-amt{font-family:var(--ff-head);font-size:1.55rem;font-weight:700;color:var(--earth);}
.btn-checkout-link{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:14px;font-weight:700;padding:15px;border-radius:12px;text-decoration:none;transition:all .2s;border:none;cursor:pointer;}
.btn-checkout-link:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 8px 24px rgba(44,26,14,.25);}

/* ── TOAST ── */
.toast{position:fixed;bottom:28px;right:28px;background:var(--earth);color:var(--rice);padding:14px 20px;border-radius:14px;font-size:13.5px;font-weight:600;z-index:1000;display:flex;align-items:center;gap:10px;box-shadow:0 16px 48px rgba(44,26,14,.3);animation:toastUp .3s var(--ease) both;max-width:320px;border-left:3px solid var(--grain);}
@keyframes toastUp{from{opacity:0;transform:translateY(20px) scale(.97);}to{opacity:1;transform:none;}}

/* ── REVEAL ── */
.reveal{opacity:0;transform:translateY(18px);transition:opacity .55s var(--ease),transform .55s var(--ease);}
.reveal.visible{opacity:1;transform:none;}
.d1{transition-delay:.08s;}.d2{transition-delay:.16s;}.d3{transition-delay:.24s;}

/* ── RESPONSIVE ── */
@media(max-width:1024px){
  .checkout-layout{grid-template-columns:1fr;}
  .summary-card{position:static;}
}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav,.hdr-cta{display:none;}
  .delivery-grid,.pay-grid{grid-template-columns:1fr;}
  .field-grid-2{grid-template-columns:1fr;}
  .steps-bar{overflow-x:auto;}
  .page-body{padding:24px 0 72px;}
  .dt-grid{grid-template-columns:repeat(2,1fr);}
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
      </div>
    </div>
  </div>
</header>

<!-- PAGE HERO -->
<div class="page-hero">
  <div class="wrap">
    <div class="page-hero-inner">
      <div class="hero-eyebrow"><span>🛒</span> Place Your Order</div>
      <h1>Wholesale <em>Checkout</em></h1>
      <p>Complete your order details and we'll get your rice ready.</p>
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
      <span class="breadcrumb-cur">Checkout</span>
    </div>
  </div>
</div>

<!-- STEPS BAR -->
<div class="steps-bar">
  <div class="wrap">
    <div class="steps-inner">
      <div class="step done"><div class="step-num">✓</div><span>Cart</span></div>
      <div class="step-sep"></div>
      <div class="step active"><div class="step-num">2</div><span>Delivery & Payment</span></div>
      <div class="step-sep"></div>
      <div class="step"><div class="step-num">3</div><span>Confirmation</span></div>
    </div>
  </div>
</div>

<!-- PAGE BODY -->
<div class="page-body">
  <div class="wrap">
    <div class="checkout-layout">

      <!-- ── LEFT COLUMN ── -->
      <div>

        <!-- ORDER TYPE BANNER -->
        <?php if($showSelected && !empty($selectedItems)): ?>
        <div class="order-type-banner <?=$isBulkOrder?'bulk':'single'?> reveal" id="orderTypeBanner">
          <div class="otb-icon"><?=$isBulkOrder?'📦':'🛍️'?></div>
          <div>
            <div class="otb-title"><?=$isBulkOrder?'Bulk Order — Discounts Applied':'Single Order'?></div>
            <div class="otb-desc">
              <?php if($isBulkOrder): ?>
                <?php echo $totalSelectedQty?> sack<?=$totalSelectedQty>1?'s':''?> across <?=$totalSelectedProducts?> product<?=$totalSelectedProducts>1?'s':''?> — bulk delivery options available.
              <?php else: ?>
                1 sack · Standard delivery. Upgrade to bulk by adding more items.
              <?php endif; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <!-- BULK DISCOUNT TIERS -->
        <div class="discount-tiers reveal d1" id="discountTiersCard" style="display:none;">
          <div class="dt-head"><span>🏷️</span> Bulk Discount Tiers — Auto Applied</div>
          <div class="dt-grid">
            <div class="dt-tier" id="tier1">
              <div class="dt-qty">2–4 sacks</div>
              <div class="dt-pct">5%</div>
              <div class="dt-label">off subtotal</div>
            </div>
            <div class="dt-tier" id="tier2">
              <div class="dt-qty">5–9 sacks</div>
              <div class="dt-pct">10%</div>
              <div class="dt-label">off subtotal</div>
            </div>
            <div class="dt-tier" id="tier3">
              <div class="dt-qty">10–19 sacks</div>
              <div class="dt-pct">15%</div>
              <div class="dt-label">off subtotal</div>
            </div>
            <div class="dt-tier" id="tier4">
              <div class="dt-qty">20+ sacks</div>
              <div class="dt-pct">20%</div>
              <div class="dt-label">off subtotal</div>
            </div>
          </div>
        </div>

        <!-- DELIVERY ADDRESS (moved above delivery mode so address drives availability) -->
        <div class="co-card reveal d1" id="shippingAddressBlock">
          <div class="co-card-head">
            <div class="co-card-title"><span class="ico">📍</span> Delivery Address</div>
            <?php if(!empty($defaultAddress)): ?>
            <button class="autofill-btn" id="useSavedAddress">🏠 Saved address</button>
            <?php endif; ?>
          </div>
          <div class="co-card-body">
            <div class="field-grid field-grid-2">
              <div class="field field-full">
                <label>Region</label>
                <select id="shipRegion">
                  <option value="">— Select Region —</option>
                  <option value="NCR">NCR — National Capital Region</option>
                  <option value="CAR">CAR — Cordillera Administrative Region</option>
                  <option value="I">Region I — Ilocos Region</option>
                  <option value="II">Region II — Cagayan Valley</option>
                  <option value="III">Region III — Central Luzon</option>
                  <option value="IVA">Region IV-A — CALABARZON</option>
                  <option value="MIMAROPA">MIMAROPA Region</option>
                  <option value="V">Region V — Bicol Region</option>
                  <option value="VI">Region VI — Western Visayas</option>
                  <option value="VII">Region VII — Central Visayas</option>
                  <option value="VIII">Region VIII — Eastern Visayas</option>
                  <option value="IX">Region IX — Zamboanga Peninsula</option>
                  <option value="X">Region X — Northern Mindanao</option>
                  <option value="XI">Region XI — Davao Region</option>
                  <option value="XII">Region XII — SOCCSKSARGEN</option>
                  <option value="XIII">Region XIII — Caraga</option>
                  <option value="BARMM">BARMM — Bangsamoro</option>
                </select>
              </div>
              <div class="field">
                <label>City / Municipality</label>
                <select id="shipCity" disabled>
                  <option value="">— Select region first —</option>
                </select>
              </div>
              <div class="field">
                <label>Barangay / District</label>
                <input id="shipBarangay" placeholder="e.g. Brgy. San Antonio">
              </div>
              <div class="field field-full">
                <label>Full Address</label>
                <input id="shipAddress" placeholder="Street name, unit / house number">
              </div>
            </div>
            <!-- Delivery availability notice -->
            <div class="restriction-notice" id="deliveryNotice"></div>
          </div>
        </div>

        <!-- DELIVERY MODE -->
        <div class="co-card reveal d1">
          <div class="co-card-head">
            <div class="co-card-title"><span class="ico">🚚</span> Delivery Mode</div>
          </div>
          <div class="co-card-body">
            <div class="delivery-grid" id="deliveryModeGrid">

              <div class="delivery-opt" id="opt-pickup">
                <input type="radio" name="delivery" id="del_pickup" value="pickup" data-fee="0" checked>
                <label class="delivery-opt-label" for="del_pickup">
                  <div class="delivery-opt-radio"></div>
                  <div class="delivery-opt-info">
                    <div class="delivery-opt-name">🏪 Store Pickup</div>
                    <div class="delivery-opt-desc">Pick up at our store — no fee</div>
                    <span class="delivery-fee-badge fee-free">FREE · Always Available</span>
                  </div>
                </label>
              </div>

              <div class="delivery-opt" id="opt-store_delivery">
                <input type="radio" name="delivery" id="del_home" value="store_delivery" data-fee="50">
                <label class="delivery-opt-label" for="del_home">
                  <div class="delivery-opt-radio"></div>
                  <div class="delivery-opt-info">
                    <div class="delivery-opt-name">🛵 Store Delivery</div>
                    <div class="delivery-opt-desc">1–4 sacks · Pasig City only</div>
                    <span class="delivery-fee-badge fee-paid">₱50.00</span>
                  </div>
                </label>
              </div>

              <div class="delivery-opt bulk-only" id="opt-freight">
                <input type="radio" name="delivery" id="del_freight" value="freight" data-fee="150">
                <label class="delivery-opt-label" for="del_freight">
                  <div class="delivery-opt-radio"></div>
                  <div class="delivery-opt-info">
                    <div class="delivery-opt-name">🏗️ Freight / Bulk <span class="bulk-badge">5+ sacks</span></div>
                    <div class="delivery-opt-desc">Metro Manila only · large orders</div>
                    <span class="delivery-fee-badge fee-bulk">₱150.00</span>
                  </div>
                </label>
              </div>

              <div class="delivery-opt" id="opt-third_party_courier">
                <input type="radio" name="delivery" id="del_courier" value="third_party_courier" data-fee="80">
                <label class="delivery-opt-label" for="del_courier">
                  <div class="delivery-opt-radio"></div>
                  <div class="delivery-opt-info">
                    <div class="delivery-opt-name">📦 Third-Party Courier</div>
                    <div class="delivery-opt-desc">Lalamove / GrabExpress / JRS</div>
                    <span class="delivery-fee-badge fee-bulk">₱80.00</span>
                  </div>
                </label>
              </div>

            </div>

            <!-- Pickup Info Banner -->
            <div class="pickup-banner" id="pickupInfoBanner">
              <h4>📍 Pickup Location</h4>
              <p><strong>Bigasify Store</strong></p>
              <p>White Lane Gate, Pasig City</p>
              <p>📞 (02) 8123-4567 &nbsp;·&nbsp; 🕐 Mon–Sat, 9AM–6PM</p>
              <div class="pickup-note">💡 Bring a valid ID when collecting your order.</div>
            </div>
          </div>
        </div>

        <!-- CONTACT DETAILS -->
        <div class="co-card reveal d2">
          <div class="co-card-head">
            <div class="co-card-title"><span class="ico">👤</span> Contact Details</div>
            <?php if(!empty($userData)): ?>
            <button class="autofill-btn" id="useMyInfo">👤 Use my info</button>
            <?php endif; ?>
          </div>
          <div class="co-card-body">
            <div class="field-grid field-grid-2">
              <div class="field">
                <label>Full Name</label>
                <input id="shipName" placeholder="Juan Dela Cruz">
              </div>
              <div class="field">
                <label>Phone</label>
                <input id="shipPhone" placeholder="09xx xxx xxxx">
              </div>
              <div class="field field-full">
                <label>Email</label>
                <input id="shipEmail" type="email" placeholder="you@email.com">
              </div>
            </div>
          </div>
        </div>

        <!-- PAYMENT METHOD -->
        <div class="co-card reveal d3">
          <div class="co-card-head">
            <div class="co-card-title"><span class="ico">💳</span> Payment Method</div>
          </div>
          <div class="co-card-body">
            <div class="pay-grid">
              <div class="pay-opt">
                <input type="radio" name="pay" id="pay_paypal" value="paypal" checked>
                <label class="pay-opt-label" for="pay_paypal">
                  <div class="pay-opt-radio"></div>
                  <div class="pay-opt-ico">🅿️</div>
                  <div class="pay-opt-info">
                    <div class="pay-opt-name">PayPal</div>
                    <div class="pay-opt-desc">Secure online payment</div>
                  </div>
                </label>
              </div>
              <div class="pay-opt">
                <input type="radio" name="pay" id="pay_cod" value="cod">
                <label class="pay-opt-label" for="pay_cod">
                  <div class="pay-opt-radio"></div>
                  <div class="pay-opt-ico">💵</div>
                  <div class="pay-opt-info">
                    <div class="pay-opt-name">Cash on Delivery</div>
                    <div class="pay-opt-desc">Pay when you receive</div>
                  </div>
                </label>
              </div>
            </div>
            <div class="pickup-cod-note" id="pickupCodNote">
              💵 For Store Pickup, payment is made in-store when you collect your order.
            </div>
            <div class="paypal-wrapper" id="paypalButtonWrapper">
              <div class="paypal-note" id="paypalDemoNote">Loading PayPal…</div>
              <div id="paypal-button-container"></div>
              <small style="display:block;margin-top:8px;font-size:11px;color:var(--ash);">Sandbox — no real funds transferred.</small>
            </div>
          </div>
        </div>

      </div><!-- /LEFT -->

      <!-- ── RIGHT: ORDER SUMMARY ── -->
      <div>
        <div class="summary-card reveal">
          <div class="summary-head">
            <div class="summary-head-title">Order Summary</div>
            <div class="summary-head-sub">
              <?php
                $cnt = count($selectedItems);
                echo $cnt ? "$cnt item".($cnt>1?'s':'')." selected" : "No items selected";
              ?>
            </div>
          </div>

          <div class="summary-items" id="summaryItems">
            <?php if($showSelected && !empty($selectedItems)):
              foreach($selectedItems as $i): ?>
              <div class="sum-item">
                <img class="sum-item-img" src="<?=htmlspecialchars($i['image']?:'placeholder.png')?>" alt="<?=htmlspecialchars($i['name'])?>" onerror="this.src='/assets/placeholder.svg'">
                <div>
                  <div class="sum-item-name"><?=htmlspecialchars($i['name'])?></div>
                  <div class="sum-item-meta"><?=htmlspecialchars($i['category'])?> · <?=$i['qty']?> sack<?=$i['qty']>1?'s':''?></div>
                </div>
                <div class="sum-item-price"><?=money($i['price']*$i['qty'])?></div>
              </div>
            <?php endforeach; else: ?>
              <div class="summary-empty">
                <span class="ei">🛒</span>
                <p>Select items in your cart to see them here.</p>
              </div>
            <?php endif; ?>
          </div>

          <div class="summary-divider"></div>

          <?php
            $defaultShipping = 0; // default is now pickup = free
            $finalSubtotal   = ($showSelected && !empty($selectedItems)) ? array_reduce($selectedItems, fn($c,$i) => $c + $i['price']*$i['qty'], 0) : 0;
            $finalTotal      = $finalSubtotal + $defaultShipping;
          ?>
          <div class="summary-totals">
            <div class="sum-row">
              <span class="sum-row-lbl">Subtotal</span>
              <span class="sum-row-val" id="sumSubtotal"><?=money($finalSubtotal)?></span>
            </div>
            <div class="sum-row discount" id="discountRow" style="display:none;">
              <span class="sum-row-lbl">Bulk Discount (<span id="discountPctLabel">0</span>%)</span>
              <span class="sum-row-val" id="sumDiscount">−₱0.00</span>
            </div>
            <div class="sum-row">
              <span class="sum-row-lbl">Delivery <span id="deliveryModeLabel" style="font-size:11px;color:var(--ash);font-weight:400;">(Store Pickup)</span></span>
              <span class="sum-row-val" id="sumShipping"><?=money($defaultShipping)?></span>
            </div>
            <div class="sum-row total">
              <span class="sum-row-lbl">Total</span>
              <span class="sum-row-val" id="sumTotal"><?=money($finalTotal)?></span>
            </div>
          </div>

          <div class="summary-footer">
            <button class="btn-place-order" id="placeOrder">
              Place Wholesale Order →
            </button>
            <div class="secure-note">🔒 Secure checkout · SSL encrypted</div>
          </div>
        </div>
      </div>

    </div><!-- /checkout-layout -->
  </div>
</div>

<!-- CART DRAWER -->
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
    <a class="btn-checkout-link" href="/shop/checkout.php?from_cart=1" id="checkoutLink">Place Wholesale Order →</a>
  </div>
</aside>

<script>
/* ─────────────────────────────────────────────
   REGION → CITIES MAP
   Metro Manila cities included for delivery logic
───────────────────────────────────────────────*/
const REGION_CITIES = {
  NCR: ['Caloocan','Las Piñas','Makati','Malabon','Mandaluyong','Manila','Marikina','Muntinlupa','Navotas','Parañaque','Pasay','Pasig','Pateros','Quezon City','San Juan','Taguig','Valenzuela'],
  CAR: ['Baguio','Bangued','Lagawe','Lamut','La Trinidad','Tabuk','Bontoc'],
  I: ['Laoag','Vigan','San Fernando (La Union)','Lingayen','Urdaneta','Dagupan','San Carlos (Pangasinan)'],
  II: ['Tuguegarao','Ilagan','Cauayan','Santiago','Bayombong'],
  III: ['Balanga','Malolos','Meycauayan','San Jose del Monte','Cabanatuan','Gapan','Munoz','Palayan','San Jose (Nueva Ecija)','Olongapo','Angeles','Mabalacat','San Fernando (Pampanga)','Tarlac','Iba'],
  IVA: ['Antipolo','Biñan','Calamba','Lucena','San Pablo','Santa Rosa','Bacoor','Cavite City','Dasmariñas','General Trias','Imus','Tagaytay','Trece Martires','Batangas City','Lipa','Tanauan','San Jose (Batangas)','Lucban','Tayabas'],
  MIMAROPA: ['Calapan','Puerto Princesa','Mamburao','Odiongan','Boac'],
  V: ['Legazpi','Ligao','Tabaco','Iriga','Naga','Masbate City','Sorsogon City'],
  VI: ['Iloilo City','Passi','Roxas City','Bacolod','Bago','Cadiz','Escalante','Himamaylan','Kabankalan','La Carlota','Sagay','San Carlos (Negros Occidental)','Silay','Sipalay','Talisay','Victorias','Guimaras'],
  VII: ['Cebu City','Carcar','Danao','Lapu-Lapu','Mandaue','Naga (Cebu)','Talisay (Cebu)','Toledo','Tagbilaran','Dumaguete','Bayawan','Bais','Canlaon','Guihulngan','Tanjay','Maasin'],
  VIII: ['Tacloban','Baybay','Ormoc','Borongan','Calbayog','Catbalogan','Maasin (Leyte)'],
  IX: ['Zamboanga City','Dapitan','Dipolog','Pagadian','Isabela City'],
  X: ['Cagayan de Oro','El Salvador','Gingoog','Iligan','Malaybalay','Valencia','Oroquieta','Ozamis','Tangub','Marawi City','Lanao del Norte'],
  XI: ['Davao City','Digos','Mati','Panabo','Samal','Tagum'],
  XII: ['Kidapawan','Cotabato City','Koronadal','Tacurong','General Santos'],
  XIII: ['Butuan','Bislig','Cabadbaran','Bayugan','Surigao City','Tandag'],
  BARMM: ['Cotabato City','Marawi City','Lamitan','Jolo','Bongao']
};

/* Metro Manila cities (NCR) set for delivery logic */
const METRO_MANILA_CITIES = new Set(REGION_CITIES.NCR);
const PASIG_CITY = 'Pasig';

/* ── DELIVERY CONFIG ── */
const DELIVERY_CONFIG = {
  pickup:              { fee:0,   label:'Store Pickup',        needsAddress:false, bulk:false },
  store_delivery:      { fee:50,  label:'Store Delivery',      needsAddress:true,  bulk:false },
  third_party_courier: { fee:80,  label:'Third-Party Courier', needsAddress:true,  bulk:false },
  freight:             { fee:150, label:'Freight / Bulk',      needsAddress:true,  bulk:true  }
};
const DELIVERY_ICONS = {
  pickup:              '🏪 Store Pickup',
  store_delivery:      '🛵 Store Delivery',
  third_party_courier: '📦 Third-Party Courier',
  freight:             '🏗️ Freight / Bulk'
};
const STORE_INFO = { name:'Bigasify Store', address:'White Lane Gate, Pasig City', phone:'(02) 8123-4567', hours:'Mon–Sat, 9AM–6PM' };

/* ── BULK DISCOUNT TIERS ── */
const DISCOUNT_TIERS = [
  { min:20, max:Infinity, pct:20 },
  { min:10, max:19,       pct:15 },
  { min:5,  max:9,        pct:10 },
  { min:2,  max:4,        pct:5  }
];

function getDiscount(totalQty) {
  if (totalQty < 2) return 0;
  for (const t of DISCOUNT_TIERS) {
    if (totalQty >= t.min && totalQty <= t.max) return t.pct;
  }
  return 0;
}
function getActiveTierIndex(totalQty) {
  if (totalQty < 2) return -1;
  for (let i = 0; i < DISCOUNT_TIERS.length; i++) {
    const t = DISCOUNT_TIERS[i];
    if (totalQty >= t.min && totalQty <= t.max) return i;
  }
  return -1;
}

const sess  = { loggedIn: <?=$isLoggedIn?'true':'false'?>, guest: <?=$isGuest?'true':'false'?> };
const state = { cart: <?=json_encode($cartItems)?> };
if(sess.guest) state.cart = [];

let paypalReady=typeof paypal!=='undefined', paypalRenderInProgress=false, paypalPollTimer=null, pendingOrderPayload=null;
const PAYPAL_MAX_ATTEMPTS=20;

function showToast(msg){document.querySelector('.toast')?.remove();const t=document.createElement('div');t.className='toast';t.innerHTML=`<span>🌾</span> ${msg}`;document.body.appendChild(t);setTimeout(()=>{t.style.transition='opacity .3s';t.style.opacity='0';setTimeout(()=>t.remove(),300);},3500);}
function guardGuest(a){if(sess.guest){showToast(`Please log in to ${a}.`);return true;}return false;}
function getDeliveryMode(){return document.querySelector('input[name="delivery"]:checked')?.value??'pickup';}
function getDeliveryCfg(){return DELIVERY_CONFIG[getDeliveryMode()]??DELIVERY_CONFIG.pickup;}
function isPickup(){return getDeliveryMode()==='pickup';}

/* ── ADDRESS HELPERS ── */
function getSelectedRegion(){ return document.getElementById('shipRegion')?.value ?? ''; }
function getSelectedCity(){ return document.getElementById('shipCity')?.value ?? ''; }
function isMetroManila(){ return getSelectedRegion() === 'NCR'; }
function isPasigCity(){ return getSelectedCity() === PASIG_CITY; }

/* ── CITY DROPDOWN ── */
document.getElementById('shipRegion').addEventListener('change', function(){
  const citySelect = document.getElementById('shipCity');
  const region = this.value;
  citySelect.innerHTML = '';
  if(!region){
    citySelect.innerHTML = '<option value="">— Select region first —</option>';
    citySelect.disabled = true;
  } else {
    const cities = REGION_CITIES[region] || [];
    citySelect.innerHTML = '<option value="">— Select city —</option>';
    cities.forEach(c => {
      const opt = document.createElement('option');
      opt.value = c; opt.textContent = c;
      citySelect.appendChild(opt);
    });
    citySelect.disabled = false;
  }
  evaluateDeliveryAvailability();
});

document.getElementById('shipCity').addEventListener('change', evaluateDeliveryAvailability);

/* ── DELIVERY AVAILABILITY LOGIC ── */
function evaluateDeliveryAvailability(){
  const region = getSelectedRegion();
  const city   = getSelectedCity();
  const totalQty = getTotalSelectedQty();
  const noticeEl = document.getElementById('deliveryNotice');

  // Update delivery option states
  const storeDeliveryOpt  = document.getElementById('opt-store_delivery');
  const freightOpt        = document.getElementById('opt-freight');
  const courierOpt        = document.getElementById('opt-third_party_courier');

  // Store Delivery: 1–4 sacks AND Pasig City only
  const storeDeliveryOk = (totalQty >= 1 && totalQty <= 4) && city === PASIG_CITY;
  // Freight: 5+ sacks AND Metro Manila only
  const freightOk = totalQty >= 5 && region === 'NCR';
  // Courier: always available (no restriction)
  const courierOk = true;

  toggleDeliveryOpt(storeDeliveryOpt, storeDeliveryOk, 'del_home');
  toggleDeliveryOpt(freightOpt,       freightOk,        'del_freight');
  // courier never disabled
  courierOpt.classList.remove('disabled-opt');
  document.getElementById('del_courier').disabled = false;

  // Build notice message
  let notices = [];
  if(city && city !== PASIG_CITY && totalQty <= 4) {
    notices.push('🛵 Store Delivery is only available within <strong>Pasig City</strong>.');
  }
  if(city && region !== 'NCR' && totalQty >= 5) {
    notices.push('🏗️ Freight / Bulk is only available within <strong>Metro Manila (NCR)</strong>.');
  }
  if(!city && region) {
    notices.push('ℹ️ Select your city to see available delivery options.');
  }

  if(notices.length && noticeEl){
    noticeEl.innerHTML = notices.join('<br>');
    noticeEl.className = 'restriction-notice ' + (notices.some(n=>n.includes('only available')) ? 'warn' : 'info');
    noticeEl.style.display = 'block';
  } else if(noticeEl){
    noticeEl.style.display = 'none';
  }

  updateDeliveryOptions();
}

function toggleDeliveryOpt(optEl, available, radioId){
  if(!optEl) return;
  const radio = document.getElementById(radioId);
  if(available){
    optEl.classList.remove('disabled-opt');
    if(radio) radio.disabled = false;
  } else {
    optEl.classList.add('disabled-opt');
    if(radio){
      if(radio.checked){
        // Switch to pickup if unavailable option was selected
        document.getElementById('del_pickup').checked = true;
        handleDeliveryChange();
      }
      radio.disabled = true;
    }
  }
}

/* ── ORDER TYPE / BULK LOGIC ── */
function getTotalSelectedQty() {
  return state.cart.filter(i=>i.selected).reduce((s,i)=>s+Number(i.quantity??i.qty??1),0);
}
function isBulkOrder() {
  const sel = state.cart.filter(i=>i.selected);
  const totalQty = sel.reduce((s,i)=>s+Number(i.quantity??i.qty??1),0);
  return totalQty >= 2 || sel.length >= 2;
}

function updateDeliveryOptions() {
  const totalQty = getTotalSelectedQty();
  const bulk = isBulkOrder();

  // Show/hide discount tiers card
  const tiersCard = document.getElementById('discountTiersCard');
  if (tiersCard) tiersCard.style.display = bulk ? 'block' : 'none';

  // Highlight active discount tier
  const activeIdx = getActiveTierIndex(totalQty);
  ['tier1','tier2','tier3','tier4'].forEach((id, i) => {
    const el = document.getElementById(id);
    if (el) {
      const tierMapIdx = 3 - i;
      el.classList.toggle('active-tier', tierMapIdx === activeIdx);
    }
  });

  // Re-evaluate address-based availability too
  evaluateDeliveryAvailability();
}

function handleDeliveryChange(){
  const cfg=getDeliveryCfg();
  const pickupBanner=document.getElementById('pickupInfoBanner');
  const pickupCodNote=document.getElementById('pickupCodNote');
  const pickup=isPickup();

  if(pickupBanner) pickupBanner.style.display=pickup?'block':'none';

  if(pickup){
    const codR=document.querySelector('input[name="pay"][value="cod"]');
    if(codR) codR.checked=true;
    const ppLabel=document.querySelector('input[name="pay"][value="paypal"]')?.closest('.pay-opt');
    if(ppLabel) ppLabel.style.display='none';
    if(pickupCodNote) pickupCodNote.style.display='block';
  } else {
    const ppLabel=document.querySelector('input[name="pay"][value="paypal"]')?.closest('.pay-opt');
    if(ppLabel) ppLabel.style.display='';
    if(pickupCodNote) pickupCodNote.style.display='none';
  }
  updateSummary();
  handlePaymentChange();
}

function updateSummary(){
  const cfg=getDeliveryCfg();
  const sel=state.cart.filter(i=>i.selected);
  const sub=sel.reduce((s,i)=>s+Number(i.price)*Number(i.quantity??i.qty??1),0);
  const totalQty=sel.reduce((s,i)=>s+Number(i.quantity??i.qty??1),0);
  const discountPct = getDiscount(totalQty);
  const discountAmt = sub * (discountPct / 100);
  const discountedSub = sub - discountAmt;
  const total = discountedSub + cfg.fee;

  const el=id=>document.getElementById(id);
  if(el('sumSubtotal')) el('sumSubtotal').textContent='₱'+sub.toFixed(2);

  const discountRow = el('discountRow');
  if(discountRow) {
    if (discountPct > 0) {
      discountRow.style.display = 'flex';
      if(el('discountPctLabel')) el('discountPctLabel').textContent = discountPct;
      if(el('sumDiscount')) el('sumDiscount').textContent = '−₱'+discountAmt.toFixed(2);
    } else {
      discountRow.style.display = 'none';
    }
  }

  if(el('sumShipping')) el('sumShipping').textContent=cfg.fee===0?'₱0.00 (Free)':'₱'+cfg.fee.toFixed(2);
  if(el('sumTotal'))    el('sumTotal').textContent='₱'+total.toFixed(2);
  if(el('deliveryModeLabel')) el('deliveryModeLabel').textContent='('+cfg.label+')';
}

function handlePaymentChange(){
  const sel=document.querySelector('input[name="pay"]:checked')?.value;
  const placeBtn=document.getElementById('placeOrder');
  const ppWrapper=document.getElementById('paypalButtonWrapper');
  const ppNote=document.getElementById('paypalDemoNote');
  clearPayPalPoll();
  if(isPickup()||sel==='cod'){
    if(ppWrapper) ppWrapper.style.display='none';
    if(ppNote) ppNote.style.display='none';
    if(placeBtn){placeBtn.style.display='flex';placeBtn.disabled=false;}
    return;
  }
  if(sel==='paypal'){
    if(placeBtn) placeBtn.style.display='none';
    if(ppWrapper) ppWrapper.style.display='block';
    if(ppNote){ppNote.style.display='block';ppNote.textContent='Loading PayPal…';}
    waitForPayPal();
  }
}

function waitForPayPal(){
  if(paypalReady){renderPayPalButtons();return;}
  let attempts=0;
  paypalPollTimer=setInterval(()=>{
    if(typeof paypal!=='undefined'&&paypal?.Buttons){paypalReady=true;clearPayPalPoll();renderPayPalButtons();}
    else if(++attempts>=PAYPAL_MAX_ATTEMPTS){clearPayPalPoll();const n=document.getElementById('paypalDemoNote');if(n)n.textContent='Failed to load PayPal. Please use COD.';}
  },500);
}
function clearPayPalPoll(){if(paypalPollTimer){clearInterval(paypalPollTimer);paypalPollTimer=null;}}

function renderPayPalButtons(){
  if(!paypalReady||paypalRenderInProgress)return;
  const container=document.getElementById('paypal-button-container');
  if(!container)return;
  container.innerHTML='';
  paypalRenderInProgress=true;
  paypal.Buttons({
    style:{shape:'rect',color:'gold',layout:'vertical',label:'paypal'},
    onClick:(data,actions)=>{
      const r=buildOrderPayload({payment:'paypal'});
      if(r.error){showToast(r.error);return actions.reject();}
      pendingOrderPayload=r.payload;return actions.resolve();
    },
    createOrder:(data,actions)=>{
      if(!pendingOrderPayload)return actions.reject();
      return actions.order.create({purchase_units:[{description:'Bigasify order',amount:{currency_code:'PHP',value:Number(pendingOrderPayload.total).toFixed(2)}}]});
    },
    onApprove:(data,actions)=>actions.order.capture().then(details=>{
      if(!pendingOrderPayload)return;
      pendingOrderPayload.payment='paypal';pendingOrderPayload.payment_label='PayPal';pendingOrderPayload.paypal_reference=details.id;
      submitOrder(pendingOrderPayload);pendingOrderPayload=null;
    }),
    onCancel:()=>{pendingOrderPayload=null;},
    onError:err=>{console.error(err);showToast('PayPal failed. Please use COD.');pendingOrderPayload=null;}
  }).render('#paypal-button-container').then(()=>{
    paypalRenderInProgress=false;
    const n=document.getElementById('paypalDemoNote');if(n)n.textContent='Sandbox — no real funds transferred.';
  }).catch(()=>{paypalRenderInProgress=false;});
}

function buildOrderPayload(options={}){
  if(sess.guest)return{error:'Please log in to place an order.'};
  const name=document.getElementById('shipName').value.trim();
  const phone=document.getElementById('shipPhone').value.trim();
  const email=document.getElementById('shipEmail').value.trim();
  const mode=getDeliveryMode();
  const cfg=getDeliveryCfg();
  if(!name||!phone||!email)return{error:'Please fill in your contact details.'};
  let city='',address='',region='';
  if(cfg.needsAddress){
    region=document.getElementById('shipRegion').value.trim();
    city=document.getElementById('shipCity').value.trim();
    const barangay=document.getElementById('shipBarangay').value.trim();
    address=document.getElementById('shipAddress').value.trim();
    if(!region||!city)return{error:'Please select your region and city.'};
    if(!address)return{error:'Please enter your full delivery address.'};
    address = [address, barangay, city, region].filter(Boolean).join(', ');
  } else {
    city='Store Pickup';
    address=STORE_INFO.address;
  }
  const paymentRaw=options.payment||document.querySelector('input[name="pay"]:checked')?.value;
  if(!paymentRaw)return{error:'Please select a payment method.'};
  const selectedItems=state.cart.filter(i=>i.selected);
  if(!selectedItems.length)return{error:'No items selected for checkout.'};

  const items=selectedItems.map(i=>({product_id:Number(i.product_id),quantity:Number(i.quantity??i.qty??1),price:Number(i.price),name:i.name,image:i.image,category:i.category,subcategory:i.subcategory}));
  const sub=items.reduce((s,i)=>s+i.price*i.quantity,0);
  const totalQty=items.reduce((s,i)=>s+i.quantity,0);
  const discountPct=getDiscount(totalQty);
  const discountAmt=sub*(discountPct/100);
  const discountedSub=sub-discountAmt;

  const ymd=new Date().toISOString().slice(0,10).replace(/-/g,'');
  const rand=Math.random().toString(36).substring(2,8).toUpperCase();
  const orderId=`ORD-${ymd}-${rand}`;

  return{payload:{
    order_id:orderId,order_code:orderId,name,phone,email,city,address,
    payment:paymentRaw,
    payment_label:paymentRaw==='paypal'?'PayPal':(isPickup()?'Pay at Store':'Cash on Delivery'),
    delivery_mode:mode,
    subtotal:sub,
    discount_pct:discountPct,
    discount_amt:discountAmt,
    discounted_subtotal:discountedSub,
    shipping:cfg.fee,
    total:discountedSub+cfg.fee,
    items
  }};
}

async function submitOrder(orderData){
  if(sess.guest){showToast('Please log in to place orders.');return;}
  const placeBtn=document.getElementById('placeOrder');
  try{
    if(placeBtn)placeBtn.disabled=true;
    const res=await fetch('/shop/place_order.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({
      order_id:orderData.order_id,order_code:orderData.order_code,
      name:orderData.name,phone:orderData.phone,email:orderData.email,
      city:orderData.city,address:orderData.address,
      payment:orderData.payment,payment_reference:orderData.paypal_reference??null,
      delivery_mode:orderData.delivery_mode,
      subtotal:orderData.subtotal,
      discount_pct:orderData.discount_pct,
      discount_amt:orderData.discount_amt,
      shipping:orderData.shipping,
      total:orderData.total,
      items:orderData.items.map(i=>({product_id:i.product_id,quantity:i.quantity,price:i.price}))
    })});
    const result=await res.json();
    if(!res.ok||!result.success)throw new Error(result.message||'Unable to place order.');
    if(result.payment_reference)orderData.paypal_reference=result.payment_reference;
    if(result.payment_mode)orderData.payment_label=result.payment_mode;
    if(result.delivery_mode)orderData.delivery_mode=result.delivery_mode;
    state.cart=state.cart.filter(i=>!i.selected);
    renderCart();updateSummary();
    showSuccessModal(orderData);
  }catch(err){showToast('Error: '+err.message);}
  finally{if(placeBtn)placeBtn.disabled=false;}
}

function showSuccessModal(orderData){
  const modal=document.createElement('div');
  modal.id='orderModal';
  const pickup=orderData.delivery_mode==='pickup';
  const payLabel=orderData.payment_label||(orderData.payment==='paypal'?'PayPal':(pickup?'Pay at Store':'Cash on Delivery'));
  const paypalRow=(orderData.payment==='paypal'&&orderData.paypal_reference)?`<div class="mo-row"><span class="mo-lbl">PayPal Ref</span><span class="mo-val" style="font-size:12px">${orderData.paypal_reference}</span></div>`:'';
  const discountRow=orderData.discount_pct>0?`<div class="mo-row"><span class="mo-lbl">Bulk Discount (${orderData.discount_pct}%)</span><span class="mo-val" style="color:var(--moss)">−₱${orderData.discount_amt.toFixed(2)}</span></div>`:'';
  const addressSection=pickup
    ?`<div class="mo-row"><span class="mo-lbl">Pickup at</span><span class="mo-val">${STORE_INFO.name}</span></div><div class="mo-row"><span class="mo-lbl">Address</span><span class="mo-val">${STORE_INFO.address}</span></div><div class="mo-row"><span class="mo-lbl">Hours</span><span class="mo-val">${STORE_INFO.hours}</span></div>`
    :`<div class="mo-row"><span class="mo-lbl">Address</span><span class="mo-val">${orderData.address}</span></div>`;
  const itemsMarkup=orderData.items.map(item=>`
    <div class="mo-item">
      <img src="${item.image||'placeholder.png'}" alt="${item.name}" onerror="this.src='/assets/placeholder.svg'">
      <div class="mo-item-info"><strong>${item.name}</strong><small>${item.category} · ${item.quantity} sack${item.quantity>1?'s':''}</small></div>
      <div class="mo-item-price">₱${(item.price*item.quantity).toFixed(2)}</div>
    </div>`).join('');

  modal.innerHTML=`
    <div class="mo-wrap">
      <div class="mo-header">
        <div class="mo-check">✓</div>
        <h2>Order Placed!</h2>
        <p>Thank you for your wholesale order at Bigasify.</p>
        <div class="mo-id">Order ID: <strong>${orderData.order_id}</strong></div>
      </div>
      <div class="mo-body">
        <div class="mo-section">
          <div class="mo-sec-title">${pickup?'🏪 Pickup Info':'📦 Delivery Info'}</div>
          <div class="mo-row"><span class="mo-lbl">Name</span><span class="mo-val">${orderData.name}</span></div>
          <div class="mo-row"><span class="mo-lbl">Phone</span><span class="mo-val">${orderData.phone}</span></div>
          <div class="mo-row"><span class="mo-lbl">Email</span><span class="mo-val">${orderData.email}</span></div>
          ${addressSection}
          <div class="mo-row"><span class="mo-lbl">Delivery</span><span class="mo-val"><span class="mo-badge mo-badge-del">${DELIVERY_ICONS[orderData.delivery_mode]??orderData.delivery_mode}</span></span></div>
          <div class="mo-row"><span class="mo-lbl">Payment</span><span class="mo-val"><span class="mo-badge mo-badge-pay">${payLabel}</span></span></div>
          ${paypalRow}
        </div>
        ${pickup?`<div class="mo-section mo-pickup-note"><strong>📋 What's Next?</strong><p>We'll prepare your order and send a notification when ready for pickup. Bring a valid ID when you collect.</p></div>`:''}
        <div class="mo-section">
          <div class="mo-sec-title">🛒 Ordered Items</div>
          <div class="mo-items">${itemsMarkup}</div>
        </div>
        <div class="mo-totals">
          <div class="mo-row"><span class="mo-lbl">Subtotal</span><span class="mo-val">₱${orderData.subtotal.toFixed(2)}</span></div>
          ${discountRow}
          <div class="mo-row"><span class="mo-lbl">${DELIVERY_ICONS[orderData.delivery_mode]??'Delivery'}</span><span class="mo-val">${orderData.shipping===0?'Free':'₱'+orderData.shipping.toFixed(2)}</span></div>
          <div class="mo-row mo-grand"><span>Total</span><span>₱${orderData.total.toFixed(2)}</span></div>
        </div>
      </div>
      <div class="mo-footer">
        <button id="moClose">View My Orders →</button>
      </div>
    </div>`;

  const style=document.createElement('style');
  style.textContent=`
    #orderModal{position:fixed;inset:0;background:rgba(44,26,14,.65);display:flex;justify-content:center;align-items:center;padding:20px;z-index:9999;overflow-y:auto;animation:mFadeIn .3s ease;backdrop-filter:blur(6px);}
    #orderModal .mo-wrap{background:var(--white);width:560px;max-width:95%;border-radius:24px;max-height:90vh;display:flex;flex-direction:column;animation:mSlideUp .35s var(--ease);box-shadow:0 40px 80px rgba(44,26,14,.3);overflow:hidden;}
    #orderModal .mo-header{background:var(--earth);padding:32px 28px 28px;text-align:center;flex-shrink:0;}
    #orderModal .mo-check{width:64px;height:64px;background:var(--moss);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:28px;font-weight:700;margin:0 auto 14px;}
    #orderModal .mo-header h2{font-family:var(--ff-head);color:#fff;font-size:1.5rem;font-weight:700;letter-spacing:-.3px;margin-bottom:6px;}
    #orderModal .mo-header p{color:rgba(255,255,255,.55);font-size:13px;}
    #orderModal .mo-id{display:inline-block;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.15);color:var(--straw);font-size:12px;font-weight:700;padding:5px 14px;border-radius:100px;margin-top:10px;}
    #orderModal .mo-body{flex:1;overflow-y:auto;padding:20px;}
    #orderModal .mo-section{background:var(--fog);border:1px solid var(--smoke);border-radius:14px;padding:16px 18px;margin-bottom:14px;}
    #orderModal .mo-sec-title{font-size:11px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--grain);margin-bottom:12px;}
    #orderModal .mo-row{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:5px 0;border-bottom:1px solid var(--smoke);}
    #orderModal .mo-row:last-child{border-bottom:none;}
    #orderModal .mo-lbl{font-size:12px;color:var(--ash);font-weight:500;flex-shrink:0;}
    #orderModal .mo-val{font-size:13px;font-weight:600;color:var(--earth);text-align:right;}
    #orderModal .mo-badge{display:inline-block;font-size:11px;font-weight:700;padding:3px 10px;border-radius:100px;}
    #orderModal .mo-badge-del{background:rgba(184,137,42,.1);color:var(--bark);border:1px solid rgba(184,137,42,.2);}
    #orderModal .mo-badge-pay{background:rgba(61,107,53,.1);color:var(--moss);border:1px solid rgba(61,107,53,.2);}
    #orderModal .mo-pickup-note{background:rgba(61,107,53,.06);border:1px solid rgba(61,107,53,.18);border-radius:14px;padding:14px 18px;margin-bottom:14px;font-size:13px;color:var(--char);}
    #orderModal .mo-pickup-note strong{color:var(--moss);display:block;margin-bottom:6px;}
    #orderModal .mo-items{display:flex;flex-direction:column;gap:8px;max-height:200px;overflow-y:auto;}
    #orderModal .mo-item{display:flex;align-items:center;gap:10px;background:var(--white);border:1px solid var(--smoke);border-radius:10px;padding:10px 12px;}
    #orderModal .mo-item img{width:44px;height:44px;object-fit:cover;border-radius:8px;}
    #orderModal .mo-item-info{flex:1;}
    #orderModal .mo-item-info strong{display:block;font-size:13px;color:var(--earth);font-weight:700;}
    #orderModal .mo-item-info small{font-size:11px;color:var(--ash);}
    #orderModal .mo-item-price{font-size:13px;font-weight:800;color:var(--earth);}
    #orderModal .mo-totals{background:var(--fog);border:1px solid var(--smoke);border-radius:14px;padding:16px 18px;display:flex;flex-direction:column;gap:6px;}
    #orderModal .mo-grand{font-family:var(--ff-head);font-size:1.1rem;font-weight:700;color:var(--earth);border-top:1px solid var(--smoke);padding-top:10px;margin-top:4px;}
    #orderModal .mo-footer{padding:16px 20px 20px;border-top:1px solid var(--smoke);flex-shrink:0;}
    #orderModal #moClose{display:flex;align-items:center;justify-content:center;width:100%;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:14px;font-weight:700;padding:15px;border-radius:12px;border:none;cursor:pointer;transition:all .2s;}
    #orderModal #moClose:hover{background:var(--bark);transform:translateY(-1px);}
    @keyframes mFadeIn{from{opacity:0}to{opacity:1}}
    @keyframes mSlideUp{from{transform:translateY(40px);opacity:0}to{transform:translateY(0);opacity:1}}
  `;
  document.head.appendChild(style);
  document.body.appendChild(modal);
  document.getElementById('moClose').addEventListener('click',()=>{modal.remove();window.location.href='/account/order_history.php';});
}

/* ── CART DRAWER ── */
function renderCart(){
  const list=document.getElementById('cartList');
  const total=state.cart.reduce((s,i)=>i.selected?s+Number(i.price)*Number(i.quantity??i.qty??1):s,0);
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
          <span class="qty-n">${i.quantity??i.qty??1}</span>
          <button class="qty-b" data-inc="${i.product_id}">+</button>
          <span style="font-size:11px;color:var(--ash);margin-left:2px">sacks</span>
        </div>
      </div>
      <div class="ci-right">
        <div class="ci-total">₱${(Number(i.price)*Number(i.quantity??i.qty??1)).toLocaleString('en-PH',{minimumFractionDigits:2})}</div>
        <div class="ci-unit-price">₱${Number(i.price).toLocaleString('en-PH',{minimumFractionDigits:2})}/sack</div>
        <button data-remove="${i.product_id}" class="ci-del">🗑</button>
        <input type="checkbox" class="cb" data-id="${i.product_id}" ${i.selected?'checked':''}>
      </div>
    </div>`).join('');
  list.querySelectorAll('[data-inc]').forEach(b=>b.onclick=()=>adjQty(+b.dataset.inc,1));
  list.querySelectorAll('[data-dec]').forEach(b=>b.onclick=()=>adjQty(+b.dataset.dec,-1));
  list.querySelectorAll('[data-remove]').forEach(b=>b.onclick=()=>rmItem(+b.dataset.remove));
  list.querySelectorAll('.cb[data-id]').forEach(cb=>cb.onchange=()=>{const item=state.cart.find(i=>i.product_id===+cb.dataset.id);if(item){item.selected=cb.checked?1:0;syncCart('select',+cb.dataset.id,item.selected);}renderCart();updateSummary();evaluateDeliveryAvailability();});
}
document.getElementById('selAllCb').onchange=function(){state.cart.forEach(i=>i.selected=this.checked?1:0);syncCart('select_all',0,this.checked?1:0);renderCart();updateSummary();evaluateDeliveryAvailability();};
function syncCart(action,pid,qty=1){fetch('/shop/update_cart.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,product_id:pid,qty})});}
function adjQty(pid,d){const i=state.cart.find(x=>x.product_id==pid);if(!i)return;i.quantity=Math.max(1,Number(i.quantity??i.qty??1)+d);i.qty=i.quantity;syncCart('update',pid,i.quantity);renderCart();updateSummary();evaluateDeliveryAvailability();}
function rmItem(pid){state.cart=state.cart.filter(i=>i.product_id!=pid);syncCart('remove',pid);renderCart();updateSummary();evaluateDeliveryAvailability();}

const backdrop=document.getElementById('cartBackdrop');
const drawer=document.getElementById('cartDrawer');
document.getElementById('openCart').addEventListener('click',()=>{drawer.classList.add('open');backdrop.classList.add('open');document.body.style.overflow='hidden';});
document.getElementById('closeCart').addEventListener('click',()=>{drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';});
backdrop.addEventListener('click',()=>{drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';});
document.getElementById('checkoutLink').addEventListener('click',e=>{if(guardGuest('checkout')){e.preventDefault();return;}if(!state.cart.some(i=>i.selected)){e.preventDefault();showToast('Select at least one item to checkout.');}});

/* ── AUTOFILL ── */
(function initAutofill(){
  const useMyInfoBtn=document.getElementById('useMyInfo');
  if(useMyInfoBtn){
    const myInfo={name:"<?=htmlspecialchars($userData['full_name']??'')?>",phone:"<?=htmlspecialchars($userData['phone']??'')?>",email:"<?=htmlspecialchars($userData['email']??'')?>"};
    let using=false;
    useMyInfoBtn.addEventListener('click',()=>{
      if(!using){document.getElementById('shipName').value=myInfo.name;document.getElementById('shipPhone').value=myInfo.phone;document.getElementById('shipEmail').value=myInfo.email;useMyInfoBtn.textContent='✅ Using my info';useMyInfoBtn.classList.add('active');using=true;}
      else{document.getElementById('shipName').value='';document.getElementById('shipPhone').value='';document.getElementById('shipEmail').value='';useMyInfoBtn.textContent='👤 Use my info';useMyInfoBtn.classList.remove('active');using=false;}
    });
  }
  const useSavedBtn=document.getElementById('useSavedAddress');
  if(useSavedBtn){
    const saved={city:"<?=htmlspecialchars($defaultAddress['city']??'')?>",address:"<?=htmlspecialchars($defaultAddress['address_line']??'')?>"};
    let using=false;
    useSavedBtn.addEventListener('click',()=>{
      if(!using){
        // Try to pre-select region if city is known
        document.getElementById('shipAddress').value=saved.address;
        // Find which region has this city
        for(const [reg, cities] of Object.entries(REGION_CITIES)){
          if(cities.includes(saved.city)){
            const regionSel = document.getElementById('shipRegion');
            regionSel.value = reg;
            regionSel.dispatchEvent(new Event('change'));
            setTimeout(()=>{document.getElementById('shipCity').value=saved.city;evaluateDeliveryAvailability();},50);
            break;
          }
        }
        useSavedBtn.textContent='✅ Using saved';useSavedBtn.classList.add('active');using=true;
      } else {
        document.getElementById('shipRegion').value='';
        document.getElementById('shipCity').innerHTML='<option value="">— Select region first —</option>';
        document.getElementById('shipCity').disabled=true;
        document.getElementById('shipAddress').value='';
        useSavedBtn.textContent='🏠 Saved address';useSavedBtn.classList.remove('active');using=false;
        evaluateDeliveryAvailability();
      }
    });
  }
})();

/* ── PLACE ORDER BUTTON ── */
document.getElementById('placeOrder').addEventListener('click',async()=>{
  if(guardGuest('place orders'))return;
  const r=buildOrderPayload({payment:'cod'});
  if(r.error){showToast(r.error);return;}
  await submitOrder(r.payload);
});

/* ── DELIVERY & PAYMENT LISTENERS ── */
document.querySelectorAll('input[name="delivery"]').forEach(r=>r.addEventListener('change',handleDeliveryChange));
document.querySelectorAll('input[name="pay"]').forEach(r=>r.addEventListener('change',handlePaymentChange));

/* ── REVEAL ── */
const io=new IntersectionObserver(entries=>{entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('visible');io.unobserve(e.target);}});},{threshold:.06});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));

/* ── INIT ── */
renderCart();
updateSummary();
handleDeliveryChange();
evaluateDeliveryAvailability();
</script>
</body>
</html>