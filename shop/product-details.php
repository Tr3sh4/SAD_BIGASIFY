<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();

// Viewing product details is public (guests included) — only cart/review
// actions require login, and those are already gated server-side.
$userId = (int) ($_SESSION['userId'] ?? 0);

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/media.php';

$isLoggedIn = !empty($_SESSION['loggedIn']);
$isGuest    = !empty($_SESSION['guest']) && !$isLoggedIn;

$product = null;
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $product_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        $product = $result->fetch_assoc();
        $product['image_url'] = product_image_url($product['image'] ?? null);
    }
    $stmt->close();
}

$cartItems = [];
$subtotal  = 0;
$stmt = $conn->prepare("SELECT c.product_id, c.quantity, c.selected, p.name, p.price, p.category, p.subcategory, p.image FROM carts c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) $cartItems[] = $row;
$stmt->close();
$cartItems = normalize_cart_items($cartItems);
foreach ($cartItems as $row) {
    if ($row['selected']) $subtotal += $row['price'] * $row['qty'];
}

$userWishlist  = [];
$wishlistCount = 0;
$stmt = $conn->prepare("SELECT product_id FROM wishlists WHERE user_id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();
if ($res) {
    $userWishlist  = array_column($res->fetch_all(MYSQLI_ASSOC), 'product_id');
    $wishlistCount = count($userWishlist);
}
$stmt->close();

// ── FETCH REVIEWS ─────────────────────────────────────────────────
$reviews         = [];
$avgRating       = 0;
$reviewCount     = 0;
$userAlreadyReviewed = false;

if ($product) {
    $pid = (int)$product['id'];

    $revStmt = $conn->prepare("
        SELECT pr.rating, pr.comment, pr.created_at,
               UPPER(CONCAT(LEFT(u.first_name,1), LEFT(u.last_name,1))) AS initials,
               CONCAT(u.first_name, ' ', LEFT(u.last_name,1), '.')      AS display_name
        FROM   product_reviews pr
        JOIN   users u ON pr.user_id = u.id
        WHERE  pr.product_id = ? AND pr.status = 'approved'
        ORDER  BY pr.created_at DESC
    ");
    $revStmt->bind_param("i", $pid);
    $revStmt->execute();
    $revResult = $revStmt->get_result();
    while ($r = $revResult->fetch_assoc()) $reviews[] = $r;
    $revStmt->close();

    $reviewCount = count($reviews);
    if ($reviewCount > 0) {
        $avgRating = array_sum(array_column($reviews, 'rating')) / $reviewCount;
    }

    if ($userId) {
        $chkStmt = $conn->prepare("SELECT 1 FROM product_reviews WHERE user_id = ? AND product_id = ? LIMIT 1");
        $chkStmt->bind_param("ii", $userId, $pid);
        $chkStmt->execute();
        $chkStmt->store_result();
        $userAlreadyReviewed = $chkStmt->num_rows > 0;
        $chkStmt->close();
    }
}

$conn->close();

function money($v){ return '₱'.number_format($v,2); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?=$product ? htmlspecialchars($product['name']).' — ' : ''?>Bigasify</title>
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

/* ── BREADCRUMB ── */
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--smoke);}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;height:44px;font-size:12.5px;font-weight:500;color:var(--ash);}
.breadcrumb-inner a{color:var(--ash);transition:color .2s;}
.breadcrumb-inner a:hover{color:var(--grain);}
.breadcrumb-sep{opacity:.4;font-size:10px;}
.breadcrumb-cur{color:var(--earth);font-weight:600;}

/* ── PAGE BODY ── */
.page-body{padding:40px 0 96px;}

/* ── PRODUCT LAYOUT ── */
.product-layout{display:grid;grid-template-columns:1fr 1fr;gap:32px;background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;padding:36px;box-shadow:0 8px 40px rgba(44,26,14,.08);}

/* ── IMAGE COLUMN ── */
.img-col{display:flex;flex-direction:column;gap:12px;}
.main-img{position:relative;border-radius:16px;overflow:hidden;background:var(--smoke);aspect-ratio:4/3;}
.main-img img{width:100%;height:100%;object-fit:cover;transition:transform .5s var(--ease);}
.main-img:hover img{transform:scale(1.04);}
.img-badges{position:absolute;top:14px;left:14px;right:14px;display:flex;justify-content:space-between;align-items:flex-start;}
.badge-cat{font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;background:rgba(44,26,14,.78);color:var(--straw);padding:5px 12px;border-radius:100px;backdrop-filter:blur(4px);}
.badge-wt{font-size:10px;font-weight:600;background:rgba(249,243,232,.92);color:var(--char);padding:5px 10px;border-radius:100px;}
.stock-bar{display:flex;align-items:center;gap:10px;background:var(--fog);border:1px solid var(--smoke);border-radius:12px;padding:13px 18px;}
.stock-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0;}
.stock-dot.ok{background:#2e7d32;}
.stock-dot.low{background:#e65100;}
.stock-dot.out{background:#c62828;}
.stock-text{font-size:13px;font-weight:600;color:var(--char);}

/* ── INFO COLUMN ── */
.info-col{display:flex;flex-direction:column;gap:20px;}
.taxonomy{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.tax-chip{font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;padding:4px 12px;border-radius:100px;}
.tax-cat{background:rgba(42,80,36,.1);color:var(--moss);border:1px solid rgba(42,80,36,.2);}
.tax-sub{background:rgba(184,137,42,.1);color:var(--grain);border:1px solid rgba(184,137,42,.25);}
.prod-name-big{font-size:clamp(1.7rem,2.6vw,2.4rem);font-weight:800;color:var(--earth);line-height:1.1;letter-spacing:-.5px;}
.divider{height:1px;background:var(--smoke);}
.desc-label{font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--ash);margin-bottom:8px;}
.desc-text{font-size:14px;font-weight:400;color:var(--char);line-height:1.8;}
.price-block{background:var(--fog);border:1.5px solid var(--smoke);border-radius:14px;padding:20px 22px;display:flex;align-items:flex-end;justify-content:space-between;gap:12px;}
.price-main{font-size:2.4rem;font-weight:800;color:var(--earth);line-height:1;letter-spacing:-1px;}
.price-unit{font-size:11px;color:var(--ash);font-weight:500;margin-top:4px;}
.price-note{font-size:12px;color:var(--ash);text-align:right;line-height:1.6;max-width:160px;}
.qty-section{display:flex;flex-direction:column;gap:8px;}
.field-label{font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--ash);}
.qty-row{display:flex;align-items:center;justify-content:space-between;}
.qty-sack-note{font-size:12px;color:var(--ash);font-weight:500;}
.qty-control{display:flex;align-items:center;border:1.5px solid var(--smoke);border-radius:12px;overflow:hidden;background:var(--white);width:148px;}
.qty-btn{width:42px;height:44px;background:var(--fog);border:none;font-size:1.2rem;font-weight:700;color:var(--earth);cursor:pointer;transition:background .2s,color .2s;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.qty-btn:hover{background:var(--grain);color:#fff;}
.qty-input{flex:1;border:none;text-align:center;font-family:var(--ff);font-size:15px;font-weight:700;color:var(--earth);background:transparent;outline:none;}
.actions-row{display:grid;grid-template-columns:1fr auto;gap:10px;}
.btn-add-cart{display:flex;align-items:center;justify-content:center;gap:8px;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:13px;font-weight:700;padding:13px 20px;border-radius:12px;border:none;cursor:pointer;transition:background .2s,transform .15s,box-shadow .2s;}
.btn-add-cart:hover:not(:disabled){background:var(--bark);transform:translateY(-1px);box-shadow:0 8px 24px rgba(44,26,14,.25);}
.btn-add-cart:disabled{opacity:.4;cursor:not-allowed;}
.btn-wishlist{display:flex;align-items:center;gap:7px;white-space:nowrap;font-family:var(--ff);font-size:13px;font-weight:700;color:var(--ash);background:var(--white);border:1.5px solid var(--smoke);border-radius:12px;padding:13px 18px;cursor:pointer;transition:all .2s;}
.btn-wishlist:hover{border-color:#f87171;color:#c62828;background:#fff5f5;}
.btn-wishlist.in-wishlist{border-color:#f87171;color:#c62828;background:#fff5f5;}

/* ── REVIEWS SECTION ── */
.reviews-section{margin-top:28px;}
.reviews-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;box-shadow:0 4px 24px rgba(44,26,14,.06);}
.reviews-head{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;padding:22px 28px;border-bottom:1px solid var(--smoke);}
.reviews-head-left h2{font-size:1.1rem;font-weight:800;color:var(--earth);margin-bottom:3px;}
.reviews-head-left p{font-size:12px;color:var(--ash);font-weight:500;}
.reviews-summary{display:flex;align-items:center;gap:14px;background:var(--fog);border:1px solid var(--smoke);border-radius:14px;padding:12px 18px;}
.sum-big{font-size:2.6rem;font-weight:800;color:var(--earth);line-height:1;}
.sum-stars{display:flex;gap:2px;margin-bottom:3px;}
.sum-star{font-size:17px;color:var(--smoke);}
.sum-star.lit{color:var(--grain);}
.sum-count{font-size:11px;color:var(--ash);font-weight:500;}
.btn-write-review{display:inline-flex;align-items:center;gap:7px;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:13px;font-weight:700;padding:10px 18px;border-radius:12px;border:none;cursor:pointer;transition:background .2s,transform .15s,box-shadow .2s;white-space:nowrap;text-decoration:none;}
.btn-write-review:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 6px 20px rgba(44,26,14,.2);}
.already-reviewed-note{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:var(--moss);background:rgba(42,80,36,.08);border:1px solid rgba(42,80,36,.2);border-radius:10px;padding:9px 16px;}
.reviews-list{padding:20px 24px;display:flex;flex-direction:column;gap:14px;}
.review-item{background:var(--fog);border:1px solid var(--smoke);border-radius:14px;padding:16px 20px;transition:box-shadow .2s;}
.review-item:hover{box-shadow:0 4px 16px rgba(44,26,14,.07);}
.review-top{display:flex;align-items:center;gap:12px;margin-bottom:10px;}
.rv-avatar{width:38px;height:38px;border-radius:50%;background:linear-gradient(145deg,var(--grain),var(--bark));display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;color:#fff;flex-shrink:0;}
.rv-name{font-size:13.5px;font-weight:700;color:var(--earth);}
.rv-date{font-size:11px;color:var(--ash);font-weight:500;margin-top:1px;}
.rv-stars{display:flex;gap:2px;margin-left:auto;}
.rv-star{font-size:14px;color:var(--smoke);}
.rv-star.lit{color:var(--grain);}
.rv-comment{font-size:13.5px;color:var(--char);line-height:1.75;}
.reviews-empty{text-align:center;padding:52px 20px;}
.reviews-empty .ei{font-size:2.2rem;opacity:.22;display:block;margin-bottom:12px;}
.reviews-empty h4{font-size:1rem;font-weight:700;color:var(--char);margin-bottom:5px;}
.reviews-empty p{font-size:13px;color:var(--ash);}

/* Write-review inline form */
.write-review-form{padding:22px 28px;border-top:1px solid var(--smoke);display:none;}
.write-review-form.open{display:block;}
.wrf-title{font-size:.95rem;font-weight:800;color:var(--earth);margin-bottom:16px;}
.wrf-label{font-size:10.5px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--ash);display:block;margin-bottom:8px;}
.wrf-stars{display:flex;gap:6px;margin-bottom:18px;}
.wrf-star{font-size:32px;color:var(--smoke);cursor:pointer;transition:color .12s,transform .12s;line-height:1;user-select:none;}
.wrf-star:hover,.wrf-star.filled{color:var(--grain);}
.wrf-star:hover{transform:scale(1.18);}
.wrf-textarea{width:100%;background:var(--white);border:1.5px solid var(--smoke);border-radius:12px;padding:13px 15px;font-family:var(--ff);font-size:14px;color:var(--earth);outline:none;resize:vertical;min-height:114px;transition:border-color .2s;}
.wrf-textarea:focus{border-color:var(--grain);}
.wrf-actions{display:flex;gap:10px;margin-top:14px;}
.btn-wrf-submit{display:inline-flex;align-items:center;gap:7px;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:13.5px;font-weight:700;padding:11px 24px;border-radius:12px;border:none;cursor:pointer;transition:background .2s,transform .15s;}
.btn-wrf-submit:hover:not(:disabled){background:var(--bark);transform:translateY(-1px);}
.btn-wrf-submit:disabled{opacity:.45;cursor:not-allowed;transform:none;}
.btn-wrf-cancel{display:inline-flex;align-items:center;background:var(--fog);color:var(--ash);font-family:var(--ff);font-size:13.5px;font-weight:600;padding:11px 18px;border-radius:12px;border:1px solid var(--smoke);cursor:pointer;transition:background .2s;}
.btn-wrf-cancel:hover{background:var(--smoke);}

/* ── NOT FOUND ── */
.not-found{text-align:center;padding:80px 20px;}
.not-found .icon{font-size:3.5rem;opacity:.3;margin-bottom:16px;}
.not-found h2{font-size:1.8rem;font-weight:800;color:var(--earth);margin-bottom:8px;letter-spacing:-.3px;}
.not-found p{font-size:14px;color:var(--ash);margin-bottom:24px;}
.btn-back-big{display:inline-flex;align-items:center;gap:8px;background:var(--earth);color:var(--rice);font-family:var(--ff);font-size:14px;font-weight:700;padding:12px 24px;border-radius:12px;transition:background .2s;}
.btn-back-big:hover{background:var(--bark);}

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
@keyframes spin{to{transform:rotate(360deg)}}

/* ── REVEAL ── */
.reveal{opacity:0;transform:translateY(22px);transition:opacity .6s var(--ease),transform .6s var(--ease);}
.reveal.visible{opacity:1;transform:none;}
.d1{transition-delay:.08s;}.d2{transition-delay:.16s;}.d3{transition-delay:.24s;}

/* ── RESPONSIVE ── */
@media(max-width:960px){
  .product-layout{grid-template-columns:1fr;padding:24px;}
  .main-nav,.hdr-cta{display:none;}
}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .actions-row{grid-template-columns:1fr;}
  .price-block{flex-direction:column;align-items:flex-start;gap:8px;}
  .price-note{text-align:left;max-width:none;}
  .prod-name-big{font-size:1.6rem;}
  .reviews-head{flex-direction:column;align-items:flex-start;}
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
        <a href="/shop/products.php" class="active">Products</a>
        <a href="/pages/about.php">About</a>
        <a href="/pages/contact.php">Contact</a>
      </nav>
      <div class="nav-actions">
        <?php if(!$isLoggedIn): ?>
          <a href="/auth/login.php" class="hdr-btn" title="Login">
            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.8 0 5-2.2 5-5s-2.2-5-5-5-5 2.2-5 5 2.2 5 5 5Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg>
          </a>
        <?php else: ?>
          <a href="/account/profile.php" class="hdr-btn" title="My Account">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          </a>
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

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <a href="/shop/products.php">All Products</a>
      <?php if($product): ?>
        <span class="breadcrumb-sep">›</span>
        <span class="breadcrumb-cur"><?=htmlspecialchars($product['name'])?></span>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- PAGE BODY -->
<div class="page-body">
  <div class="wrap">

<?php if($product):
  $imgPath     = $product['image_url'];
  $category    = !empty($product['category'])    ? $product['category']    : 'Uncategorized';
  $subcategory = !empty($product['subcategory']) ? $product['subcategory'] : '';
  $description = !empty($product['description']) ? $product['description'] : 'No description available.';
  $price       = $product['price'] ?? 0;
  $stock       = (int)($product['stock'] ?? 0);
  $stockClass  = $stock > 0 ? ($stock > 20 ? 'ok' : 'low') : 'out';
  $stockLabel  = $stock > 0 ? "$stock sacks available" : 'Currently out of stock';
  $inWishlist  = in_array($product['id'], $userWishlist);
?>

<!-- ── PRODUCT CARD ── -->
<div class="product-layout reveal">

  <!-- Image Column -->
  <div class="img-col">
    <div class="main-img">
      <img src="<?=htmlspecialchars($imgPath)?>" alt="<?=htmlspecialchars($product['name'])?>" onerror="this.src='/assets/placeholder.svg'">
      <div class="img-badges">
        <span class="badge-cat"><?=htmlspecialchars($category)?></span>
        <span class="badge-wt">⚖️ 50 kg</span>
      </div>
    </div>
    <div class="stock-bar">
      <div class="stock-dot <?=$stockClass?>"></div>
      <div class="stock-text"><?=$stockLabel?></div>
    </div>
  </div>

  <!-- Info Column -->
  <div class="info-col reveal d1">

    <div class="taxonomy">
      <span class="tax-chip tax-cat"><?=htmlspecialchars($category)?></span>
      <?php if($subcategory):?>
        <span style="color:var(--smoke);font-size:1rem;">›</span>
        <span class="tax-chip tax-sub"><?=htmlspecialchars($subcategory)?></span>
      <?php endif;?>
    </div>

    <div class="prod-name-big"><?=htmlspecialchars($product['name'])?></div>

    <!-- Inline rating summary under product name -->
    <?php if($reviewCount > 0): ?>
    <div style="display:flex;align-items:center;gap:8px;">
      <div style="display:flex;gap:2px;">
        <?php for($s=1;$s<=5;$s++): ?>
          <span style="font-size:15px;color:<?=$s<=$avgRating?'var(--grain)':'var(--smoke)'?>">★</span>
        <?php endfor; ?>
      </div>
      <span style="font-size:12.5px;color:var(--ash);font-weight:600;"><?=number_format($avgRating,1)?> · <?=$reviewCount?> review<?=$reviewCount!==1?'s':''?></span>
    </div>
    <?php endif; ?>

    <div class="divider"></div>

    <div>
      <div class="desc-label">About this variety</div>
      <div class="desc-text"><?=nl2br(htmlspecialchars($description))?></div>
    </div>

    <div class="divider"></div>

    <div class="price-block">
      <div>
        <div class="price-main">₱<?=number_format($price,2)?></div>
        <div class="price-unit">per 50 kg sack (wholesale)</div>
      </div>
      <div class="price-note">Bulk discounts available — contact us for volume orders</div>
    </div>

    <div class="qty-section">
      <div class="qty-row">
        <span class="field-label">Quantity (sacks)</span>
        <span class="qty-sack-note">1 sack = 50 kg</span>
      </div>
      <div class="qty-control">
        <button class="qty-btn" id="qtyDec">−</button>
        <input class="qty-input" type="number" id="qtyInput" value="1" min="1" max="<?=max(1,$stock)?>">
        <button class="qty-btn" id="qtyInc">+</button>
      </div>
    </div>

    <div class="actions-row">
      <button class="btn-add-cart" id="addToCartBtn"
        data-id="<?=$product['id']?>"
        data-name="<?=htmlspecialchars($product['name'])?>"
        data-price="<?=$price?>"
        data-img="<?=htmlspecialchars($imgPath)?>"
        data-cat="<?=htmlspecialchars($category)?>"
        data-sub="<?=htmlspecialchars($subcategory)?>"
        <?=$stock===0?'disabled':''?>>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M7 18c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2Zm10 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2ZM8.1 6h12.4l-1.8 8H8.85L8.1 6ZM6.5 4H3V2H1v2H0v2h2l3.6 7.59-1.35 2.44A2 2 0 0 0 6 21h14v-2H6.42l1.1-2H18a2 2 0 0 0 1.82-1.18L22 8a1 1 0 0 0-.93-1.39H7.21L6.8 5z"/></svg>
        <?=$stock===0?'Out of Stock':'Add to Order'?>
      </button>
      <button class="btn-wishlist <?=$inWishlist?'in-wishlist':''?>" id="wishlistBtn"
        data-id="<?=$product['id']?>"
        data-name="<?=htmlspecialchars($product['name'])?>">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="<?=$inWishlist?'currentColor':'none'?>" stroke="currentColor" stroke-width="2" id="wlIcon">
          <path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 6 3.99 4 6.5 4c1.74 0 3.41.81 4.5 2.09C12.09 4.81 13.76 4 15.5 4 18.01 4 20 6 20 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35Z"/>
        </svg>
        <span id="wlText"><?=$inWishlist?'Saved':'Save'?></span>
      </button>
    </div>

  </div><!-- /info-col -->
</div><!-- /product-layout -->


<!-- ── REVIEWS SECTION ── -->
<div class="reviews-section reveal d2">
  <div class="reviews-card">

    <!-- Header -->
    <div class="reviews-head">
      <div class="reviews-head-left">
        <h2>Customer Reviews</h2>
        <p>Verified buyers who purchased this variety</p>
      </div>
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">

        <?php if($reviewCount > 0): ?>
        <div class="reviews-summary">
          <div class="sum-big"><?=number_format($avgRating,1)?></div>
          <div>
            <div class="sum-stars">
              <?php for($s=1;$s<=5;$s++): ?>
                <span class="sum-star <?=$s<=$avgRating?'lit':''?>">★</span>
              <?php endfor; ?>
            </div>
            <div class="sum-count"><?=$reviewCount?> review<?=$reviewCount!==1?'s':''?></div>
          </div>
        </div>
        <?php endif; ?>

        <?php if($isLoggedIn): ?>
          <?php if($userAlreadyReviewed): ?>
            <span class="already-reviewed-note">✔ You've reviewed this product</span>
          <?php else: ?>
            <button class="btn-write-review" id="openWrf">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM21.41 6.34l-3.75-3.75-2.53 2.54 3.75 3.75 2.53-2.54z"/></svg>
              Write a Review
            </button>
          <?php endif; ?>
        <?php else: ?>
          <a href="/auth/login.php" class="btn-write-review">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.8 0 5-2.2 5-5s-2.2-5-5-5-5 2.2-5 5 2.2 5 5 5Zm0 2c-4.4 0-8 2.2-8 5v1h16v-1c0-2.8-3.6-5-8-5Z"/></svg>
            Login to Review
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Review list -->
    <div id="reviewsList">
      <?php if($reviewCount > 0): ?>
      <div class="reviews-list">
        <?php foreach($reviews as $rev):
          $initials    = htmlspecialchars(strtoupper($rev['initials'] ?? 'US'));
          $displayName = htmlspecialchars($rev['display_name'] ?? 'Customer');
          $revDate     = date('F j, Y', strtotime($rev['created_at']));
          $rating      = (int)$rev['rating'];
        ?>
        <div class="review-item">
          <div class="review-top">
            <div class="rv-avatar"><?=$initials?></div>
            <div>
              <div class="rv-name"><?=$displayName?></div>
              <div class="rv-date"><?=$revDate?></div>
            </div>
            <div class="rv-stars">
              <?php for($s=1;$s<=5;$s++): ?>
                <span class="rv-star <?=$s<=$rating?'lit':''?>">★</span>
              <?php endfor; ?>
            </div>
          </div>
          <div class="rv-comment"><?=nl2br(htmlspecialchars($rev['comment']))?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <div class="reviews-empty">
        <span class="ei">⭐</span>
        <h4>No reviews yet</h4>
        <p>Be the first to share your experience with this variety.</p>
      </div>
      <?php endif; ?>
    </div>

    <!-- Write Review Form -->
    <?php if($isLoggedIn && !$userAlreadyReviewed): ?>
    <div class="write-review-form" id="wrfPanel">
      <div class="wrf-title">Share your experience</div>

      <span class="wrf-label">Your Rating</span>
      <div class="wrf-stars" id="wrfStars">
        <span class="wrf-star" data-v="1">★</span>
        <span class="wrf-star" data-v="2">★</span>
        <span class="wrf-star" data-v="3">★</span>
        <span class="wrf-star" data-v="4">★</span>
        <span class="wrf-star" data-v="5">★</span>
      </div>

      <span class="wrf-label">Your Feedback</span>
      <textarea class="wrf-textarea" id="wrfComment" placeholder="What did you think about the quality, taste, or freshness of this rice variety?"></textarea>

      <div class="wrf-actions">
        <button class="btn-wrf-submit" id="wrfSubmit">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
          Submit Review
        </button>
        <button class="btn-wrf-cancel" id="wrfCancel">Cancel</button>
      </div>
    </div>
    <?php endif; ?>

  </div>
</div><!-- /reviews-section -->

<?php else: ?>
<div class="not-found">
  <div class="icon">🌾</div>
  <h2>Product Not Found</h2>
  <p>This product may no longer be available.</p>
  <a href="/shop/products.php" class="btn-back-big">← Back to Products</a>
</div>
<?php endif; ?>

  </div><!-- /wrap -->
</div><!-- /page-body -->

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
    <a class="btn-checkout" href="/shop/checkout.php?from_cart=1" id="checkoutLink">Place Wholesale Order →</a>
  </div>
</aside>

<script>
const PRODUCT_ID = <?=isset($product) ? (int)$product['id'] : 0?>;

const sess = { loggedIn: <?=$isLoggedIn?'true':'false'?>, guest: <?=$isGuest?'true':'false'?> };
const state = {
  cart:     sess.guest ? [] : <?=json_encode($cartItems)?>,
  wishlist: sess.guest ? [] : <?=json_encode($userWishlist)?>
};

/* ── TOAST ── */
function showToast(msg){
  document.querySelector('.toast')?.remove();
  const t=document.createElement('div');
  t.className='toast';
  t.innerHTML=`<span>🌾</span> ${msg}`;
  document.body.appendChild(t);
  setTimeout(()=>{t.style.transition='opacity .3s';t.style.opacity='0';setTimeout(()=>t.remove(),300);},3200);
}
function guardGuest(a){if(sess.guest){showToast(`Please log in to ${a}.`);return true;}return false;}

/* ── CART ── */
const backdrop=document.getElementById('cartBackdrop');
const drawer=document.getElementById('cartDrawer');
document.getElementById('openCart').addEventListener('click',()=>{drawer.classList.add('open');backdrop.classList.add('open');document.body.style.overflow='hidden';});
document.getElementById('closeCart').addEventListener('click',closeCart);
backdrop.addEventListener('click',closeCart);
function closeCart(){drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';}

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
  if(guardGuest('place a wholesale order')){e.preventDefault();return;}
  if(!state.cart.some(i=>i.selected)){e.preventDefault();showToast('Select at least one item to checkout.');}
});

/* ── QTY CONTROLS ── */
const qtyInput=document.getElementById('qtyInput');
document.getElementById('qtyDec')?.addEventListener('click',()=>{if(+qtyInput.value>1)qtyInput.value--;});
document.getElementById('qtyInc')?.addEventListener('click',()=>{qtyInput.value++;});

/* ── ADD TO CART ── */
document.getElementById('addToCartBtn')?.addEventListener('click',()=>{
  if(guardGuest('add items to your order'))return;
  const qty=parseInt(qtyInput?.value||1);
  const btn=document.getElementById('addToCartBtn');
  const product={product_id:+btn.dataset.id,name:btn.dataset.name,price:+btn.dataset.price,image:btn.dataset.img,category:btn.dataset.cat,subcategory:btn.dataset.sub,quantity:qty,selected:1};
  const found=state.cart.find(i=>i.product_id==product.product_id);
  if(found){found.quantity=Number(found.quantity)+qty;syncCart('update',product.product_id,found.quantity);}
  else{state.cart.push(product);syncCart('add',product.product_id,qty);}
  renderCart();
  drawer.classList.add('open');backdrop.classList.add('open');document.body.style.overflow='hidden';
  showToast(`${product.name} — ${qty} sack${qty>1?'s':''} added`);
});

/* ── WISHLIST ── */
const wlBtn=document.getElementById('wishlistBtn');
const wlIcon=document.getElementById('wlIcon');
const wlText=document.getElementById('wlText');

function updateWishlistUI(){
  if(!wlBtn)return;
  const inWl=state.wishlist.includes(+wlBtn.dataset.id);
  wlBtn.classList.toggle('in-wishlist',inWl);
  wlIcon?.setAttribute('fill',inWl?'currentColor':'none');
  if(wlText)wlText.textContent=inWl?'Saved':'Save';
  const countEl=document.getElementById('wishlistCount');
  if(countEl)countEl.textContent=state.wishlist.length;
}

wlBtn?.addEventListener('click',()=>{
  const prodId=+wlBtn.dataset.id;
  const idx=state.wishlist.indexOf(prodId);
  const action=idx===-1?'add':'remove';
  if(idx===-1)state.wishlist.push(prodId);else state.wishlist.splice(idx,1);
  fetch('/account/update_wishlist.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,product_id:prodId})})
    .then(r=>r.json())
    .then(data=>{if(data.success){updateWishlistUI();showToast(action==='add'?`${wlBtn.dataset.name} saved to wishlist`:'Removed from wishlist');}});
});

/* ── REVEAL ON SCROLL ── */
const io=new IntersectionObserver(entries=>{
  entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('visible');io.unobserve(e.target);}});
},{threshold:.06});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));

/* ── REVIEWS ── */
(function(){
  const openBtn  = document.getElementById('openWrf');
  const wrfPanel = document.getElementById('wrfPanel');
  const cancelBtn= document.getElementById('wrfCancel');
  const submitBtn= document.getElementById('wrfSubmit');
  const starsEl  = document.querySelectorAll('#wrfStars .wrf-star');
  const commentEl= document.getElementById('wrfComment');
  const listEl   = document.getElementById('reviewsList');

  let wrfRating = 0;

  function escHtml(str){
    return String(str)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;').replace(/'/g,'&#39;');
  }

  if(openBtn && wrfPanel){
    openBtn.addEventListener('click',()=>{
      wrfPanel.classList.add('open');
      wrfPanel.scrollIntoView({behavior:'smooth',block:'nearest'});
      openBtn.style.display='none';
    });
  }

  cancelBtn?.addEventListener('click',()=>{
    wrfPanel.classList.remove('open');
    if(openBtn) openBtn.style.display='';
  });

  /* stars */
  starsEl.forEach(star=>{
    star.addEventListener('mouseenter',()=>{
      const v=+star.dataset.v;
      starsEl.forEach(s=>s.classList.toggle('filled',+s.dataset.v<=v));
    });
    star.addEventListener('mouseleave',()=>{
      starsEl.forEach(s=>s.classList.toggle('filled',+s.dataset.v<=wrfRating));
    });
    star.addEventListener('click',()=>{
      wrfRating=+star.dataset.v;
      starsEl.forEach(s=>s.classList.toggle('filled',+s.dataset.v<=wrfRating));
    });
  });

  /* submit */
  submitBtn?.addEventListener('click',()=>{
    const comment=commentEl?.value.trim();
    if(!wrfRating){showToast('Please select a star rating.');return;}
    if(!comment)  {showToast('Please write a short review.'); return;}

    submitBtn.disabled=true;
    submitBtn.innerHTML='<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" style="animation:spin .7s linear infinite"><path d="M12 4V2A10 10 0 0 0 2 12h2a8 8 0 0 1 8-8Z"/></svg> Submitting…';

    fetch('/shop/handle_review.php',{
      method:'POST',
      headers:{'Content-Type':'application/json'},
      body:JSON.stringify({productId:PRODUCT_ID,rating:wrfRating,comment})
    })
    .then(r=>r.json())
    .then(data=>{
      showToast(data.message||(data.success?'Review submitted!':'Something went wrong.'));
      if(data.success){
        /* build star html */
        const starsHtml=Array.from({length:5},(_,i)=>
          `<span class="rv-star ${i<wrfRating?'lit':''}">★</span>`).join('');

        /* create new review card */
        const card=document.createElement('div');
        card.className='review-item';
        card.innerHTML=`
          <div class="review-top">
            <div class="rv-avatar">${escHtml(data.initials||'ME')}</div>
            <div>
              <div class="rv-name">${escHtml(data.display_name||'You')}</div>
              <div class="rv-date">Just now</div>
            </div>
            <div class="rv-stars">${starsHtml}</div>
          </div>
          <div class="rv-comment">${escHtml(comment).replace(/\n/g,'<br>')}</div>`;

        /* if showing empty state, replace with list */
        if(listEl.querySelector('.reviews-empty')){
          listEl.innerHTML='<div class="reviews-list"></div>';
        }
        const reviewsListDiv=listEl.querySelector('.reviews-list');
        if(reviewsListDiv) reviewsListDiv.prepend(card);
        else listEl.prepend(card);

        /* hide form + swap button */
        wrfPanel.classList.remove('open');
        if(openBtn){
          const note=document.createElement('span');
          note.className='already-reviewed-note';
          note.innerHTML='✔ You\'ve reviewed this product';
          openBtn.replaceWith(note);
        }
      }
    })
    .catch(()=>showToast('Network error. Please try again.'))
    .finally(()=>{
      submitBtn.disabled=false;
      submitBtn.innerHTML='<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg> Submit Review';
    });
  });
})();

renderCart();
updateWishlistUI();
</script>
</body>
</html>