<?php
require_once __DIR__ . '/includes/security.php';
secure_session_start();
block_admin_from_storefront();

require_once __DIR__ . '/config/db_connect.php';
require_once __DIR__ . '/includes/media.php';

$isLoggedIn = !empty($_SESSION['loggedIn']);
$isGuest    = !empty($_SESSION['guest']) && !$isLoggedIn;
$userId     = $_SESSION['userId'] ?? null;

$cartItems = [];
$subtotal  = 0;
if ($userId) {
    $stmt = $conn->prepare("SELECT c.product_id,c.quantity,c.selected,p.name,p.price,p.category,p.subcategory,p.image FROM carts c JOIN products p ON c.product_id=p.id WHERE c.user_id=?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) $cartItems[] = $row;
    $stmt->close();
    $cartItems = normalize_cart_items($cartItems);
    foreach ($cartItems as $row) if ($row['selected']) $subtotal += $row['price'] * $row['qty'];
}

$wishlistCount = 0;
if ($userId) {
    $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM wishlists WHERE user_id=?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $wishlistCount = $res['cnt'] ?? 0;
    $stmt->close();
}

$featuredProducts = [];
$result = $conn->query("SELECT * FROM products WHERE status=1 ORDER BY id DESC LIMIT 4");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $row['image_url'] = product_image_url($row['image'] ?? null);
        $featuredProducts[] = $row;
    }
}

$conn->close();
function money($v) { return '₱' . number_format($v, 2); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Bigasify — Premium Rice Wholesale</title>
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

/* LAYOUT */
.wrap{max-width:1280px;margin:0 auto;padding:0 48px;}

/* ─── HEADER ─────────────────────────────────────────────────────────────── */
.site-header{position:fixed;top:0;left:0;right:0;z-index:500;transition:background .4s,box-shadow .4s;}
.site-header.scrolled{background:rgba(249,243,232,.97);backdrop-filter:blur(16px) saturate(200%);box-shadow:0 1px 0 rgba(180,140,80,.15),0 4px 24px rgba(44,26,14,.07);}
.header-inner{display:flex;align-items:center;height:72px;gap:0;}

.logo{display:flex;align-items:center;gap:12px;margin-right:auto;}
.logo-mark{width:42px;height:42px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:12px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(122,79,30,.35);flex-shrink:0;}
.logo-mark svg{width:22px;height:22px;fill:#fff;}
.logo-name{font-size:1.3rem;font-weight:800;color:#fff;letter-spacing:-.3px;display:block;transition:color .4s;}
.logo-tagline{font-size:10px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:rgba(255,255,255,.55);display:block;margin-top:1px;transition:color .4s;}
.site-header.scrolled .logo-name{color:var(--earth);}
.site-header.scrolled .logo-tagline{color:var(--ash);}

.main-nav{display:flex;align-items:center;gap:2px;margin-right:24px;}
.main-nav a{font-size:14px;font-weight:600;color:rgba(255,255,255,.85);padding:8px 16px;border-radius:8px;transition:background .2s,color .2s;position:relative;}
.main-nav a:hover{background:rgba(255,255,255,.12);color:#fff;}
.main-nav a.active{color:#fff;}
.main-nav a.active::after{content:'';position:absolute;bottom:4px;left:50%;transform:translateX(-50%);width:18px;height:2px;background:var(--straw);border-radius:2px;}
.site-header.scrolled .main-nav a{color:var(--char);}
.site-header.scrolled .main-nav a:hover{background:var(--husk);color:var(--earth);}
.site-header.scrolled .main-nav a.active{color:var(--moss);}
.site-header.scrolled .main-nav a.active::after{background:var(--grain);}

.nav-actions{display:flex;align-items:center;gap:6px;}
.hdr-btn{position:relative;width:40px;height:40px;background:var(--husk);border:1px solid rgba(180,140,80,.2);border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--char);transition:background .2s,border-color .2s,transform .15s;}
.hdr-btn:hover{background:var(--smoke);border-color:var(--straw);transform:translateY(-1px);}
.hdr-btn svg{width:18px;height:18px;}
.badge{position:absolute;top:-5px;right:-5px;background:var(--grain);color:#fff;font-size:9px;font-weight:700;min-width:17px;height:17px;border-radius:9px;display:flex;align-items:center;justify-content:center;padding:0 4px;border:2px solid var(--rice);}
.hdr-cta{display:inline-flex;align-items:center;gap:7px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:9px 18px;border-radius:10px;margin-left:4px;transition:background .2s,transform .15s,box-shadow .2s;}
.hdr-cta:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 6px 20px rgba(44,26,14,.25);}

/* HERO */
.hero{position:relative;min-height:100vh;display:flex;align-items:center;overflow:hidden;padding-top:72px;}
.hero-bg{position:absolute;inset:0;z-index:0;}
.hero-bg img{width:100%;height:100%;object-fit:cover;object-position:center 30%;}
.hero-bg::after{content:'';position:absolute;inset:0;background:linear-gradient(105deg,rgba(44,26,14,.9) 0%,rgba(44,26,14,.65) 45%,rgba(44,26,14,.12) 75%,transparent 100%);}
.hero-bg::before{content:'';position:absolute;bottom:0;left:0;right:0;height:220px;background:linear-gradient(to top,rgba(44,26,14,.55),transparent);z-index:1;}
.hero-content{position:relative;z-index:2;max-width:640px;padding:80px 0 200px;animation:heroIn .9s var(--ease) both;}
@keyframes heroIn{from{opacity:0;transform:translateY(32px);}to{opacity:1;transform:none;}}
.hero-kicker{display:inline-flex;align-items:center;gap:9px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);backdrop-filter:blur(8px);color:var(--straw);font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;padding:7px 16px;border-radius:100px;margin-bottom:24px;}
.hero-kicker span{width:6px;height:6px;background:var(--straw);border-radius:50%;display:block;}
.hero h1{font-size:clamp(2.6rem,5vw,4.2rem);font-weight:800;color:#fff;line-height:1.1;letter-spacing:-1.5px;margin-bottom:20px;transition:opacity .5s,transform .5s;}
.hero h1 em{font-style:italic;font-weight:400;color:var(--straw);}
.hero-sub{font-size:16px;color:rgba(255,255,255,.7);line-height:1.75;max-width:480px;margin-bottom:36px;font-weight:400;}
.hero-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap;}
.btn-solid{display:inline-flex;align-items:center;gap:9px;background:var(--grain);color:#fff;font-size:14px;font-weight:700;padding:14px 28px;border-radius:12px;transition:background .2s,transform .15s,box-shadow .2s;border:none;}
.btn-solid:hover{background:var(--bark);transform:translateY(-2px);box-shadow:0 8px 28px rgba(184,137,42,.45);}
.btn-hollow{display:inline-flex;align-items:center;gap:9px;background:transparent;color:rgba(255,255,255,.85);font-size:14px;font-weight:600;padding:13px 24px;border-radius:12px;border:1.5px solid rgba(255,255,255,.28);transition:border-color .2s,color .2s,background .2s;}
.btn-hollow:hover{border-color:rgba(255,255,255,.6);color:#fff;background:rgba(255,255,255,.07);}
.hero-stats{position:absolute;bottom:40px;left:0;right:0;z-index:3;}
.hero-stats-inner{display:flex;align-items:center;background:rgba(255,255,255,.07);backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.12);border-radius:16px;padding:20px 32px;width:fit-content;}
.hstat{padding:0 28px;border-right:1px solid rgba(255,255,255,.12);text-align:center;}
.hstat:first-child{padding-left:0;}
.hstat:last-child{border-right:none;}
.hstat-num{font-size:1.8rem;font-weight:800;color:#fff;line-height:1;margin-bottom:4px;}
.hstat-lbl{font-size:11px;font-weight:500;color:rgba(255,255,255,.5);letter-spacing:.3px;}
.hero-dots{position:absolute;right:48px;top:50%;transform:translateY(-50%);display:flex;flex-direction:column;gap:10px;z-index:3;}
.hdot{width:6px;height:6px;background:rgba(255,255,255,.3);border-radius:3px;border:none;cursor:pointer;transition:all .3s;padding:0;}
.hdot.active{background:var(--straw);height:22px;}

/* MARQUEE */
.marquee-strip{background:var(--earth);padding:18px 0;overflow:hidden;}
.marquee-track{display:flex;align-items:center;white-space:nowrap;animation:mq 30s linear infinite;}
.marquee-track:hover{animation-play-state:paused;}
@keyframes mq{from{transform:translateX(0);}to{transform:translateX(-50%);}}
.mq-item{display:inline-flex;align-items:center;gap:12px;padding:0 28px;font-size:12px;font-weight:600;color:rgba(255,255,255,.5);letter-spacing:.3px;border-right:1px solid rgba(255,255,255,.08);}
.mq-dot{width:4px;height:4px;background:var(--straw);border-radius:50%;flex-shrink:0;}

/* SECTION COMMONS */
.section{padding:96px 0;}
.eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--grain);margin-bottom:12px;}
.eyebrow::before{content:'';display:block;width:20px;height:1.5px;background:var(--grain);}
.sec-title{font-size:clamp(1.9rem,3.2vw,2.8rem);font-weight:800;color:var(--earth);line-height:1.15;letter-spacing:-.5px;}
.sec-title em{font-style:italic;font-weight:400;color:var(--grain);}
.sec-sub{font-size:15px;color:var(--ash);line-height:1.7;font-weight:400;margin-top:12px;max-width:520px;}
.sec-head{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin-bottom:52px;flex-wrap:wrap;}
.btn-tlink{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:700;color:var(--grain);border-bottom:1.5px solid var(--straw);padding-bottom:2px;transition:color .2s,border-color .2s;flex-shrink:0;align-self:flex-end;}
.btn-tlink:hover{color:var(--bark);border-color:var(--bark);}

/* CATEGORIES BENTO */
.cat-bento{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;}
.cat-tile{background:var(--white);border-radius:20px;overflow:hidden;display:flex;flex-direction:column;text-decoration:none;transition:transform .3s var(--ease),box-shadow .3s;border:1px solid rgba(180,140,80,.1);}
.cat-tile:hover{transform:translateY(-6px);box-shadow:0 24px 56px rgba(44,26,14,.13);}
.cat-tile-img{height:180px;overflow:hidden;background:var(--smoke);position:relative;}
.cat-tile-img img{width:100%;height:100%;object-fit:cover;transition:transform .5s var(--ease);}
.cat-tile:hover .cat-tile-img img{transform:scale(1.08);}
.cat-tile-img::after{content:'';position:absolute;inset:0;background:linear-gradient(to bottom,transparent 40%,rgba(44,26,14,.45) 100%);}
.cat-tile-body{padding:18px 20px 22px;background:#fff;flex:1;}
.cat-ico{font-size:20px;margin-bottom:8px;}
.cat-name{font-size:1rem;font-weight:700;color:var(--earth);margin-bottom:5px;}
.cat-desc{font-size:13px;color:var(--ash);line-height:1.6;font-weight:400;}
.cat-tag{display:inline-block;font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:var(--grain);background:rgba(184,137,42,.1);border:1px solid rgba(184,137,42,.2);padding:3px 10px;border-radius:100px;margin-top:10px;}

/* PRODUCTS */
.products-section{background:var(--fog);}
.prod-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:20px;}
.prod-card{background:#fff;border-radius:20px;overflow:hidden;display:flex;flex-direction:column;transition:transform .3s var(--ease),box-shadow .3s;border:1px solid rgba(180,140,80,.08);}
.prod-card:hover{transform:translateY(-8px);box-shadow:0 28px 64px rgba(44,26,14,.15);}
.prod-img{position:relative;height:200px;background:var(--smoke);overflow:hidden;}
.prod-img img{width:100%;height:100%;object-fit:cover;transition:transform .5s var(--ease);}
.prod-card:hover .prod-img img{transform:scale(1.07);}
.prod-cat-pill{position:absolute;top:14px;left:14px;background:rgba(44,26,14,.75);backdrop-filter:blur(8px);color:var(--straw);font-size:10px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;padding:5px 12px;border-radius:100px;border:1px solid rgba(255,255,255,.1);}
.prod-new-pill{position:absolute;top:14px;right:14px;background:var(--leaf);color:#fff;font-size:10px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;padding:5px 10px;border-radius:100px;}
.prod-wish{position:absolute;bottom:12px;right:12px;width:32px;height:32px;background:rgba(255,255,255,.85);backdrop-filter:blur(6px);border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:14px;transition:transform .2s;cursor:pointer;border:1px solid rgba(255,255,255,.6);}
.prod-wish:hover{transform:scale(1.2);}
.prod-body{padding:18px 18px 12px;flex:1;display:flex;flex-direction:column;}
.prod-sub{font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:var(--sage);margin-bottom:6px;}
.prod-name{font-size:1rem;font-weight:700;color:var(--earth);line-height:1.35;margin-bottom:6px;}
.prod-desc{font-size:13px;color:var(--ash);line-height:1.6;font-weight:400;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;margin-bottom:14px;}
.prod-foot{display:flex;align-items:flex-end;justify-content:space-between;padding:14px 18px 18px;border-top:1px solid var(--smoke);}
.prod-price-num{font-size:1.5rem;font-weight:800;color:var(--earth);line-height:1;}
.prod-price-unit{font-size:11px;color:var(--ash);font-weight:500;margin-top:3px;}
.btn-view{display:inline-flex;align-items:center;gap:6px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;padding:9px 18px;border-radius:10px;transition:background .2s,transform .15s;}
.btn-view:hover{background:var(--bark);transform:translateY(-1px);}

/* WHY */
.why-section{background:var(--earth);position:relative;overflow:hidden;}
.why-section::before{content:'';position:absolute;top:-30%;right:-10%;width:60%;height:160%;background:radial-gradient(ellipse at center,rgba(122,79,30,.3) 0%,transparent 70%);pointer-events:none;}
.why-grid{display:grid;grid-template-columns:1fr 1fr;min-height:580px;}
.why-img-col{position:relative;overflow:hidden;}
.why-img-col img{width:100%;height:100%;object-fit:cover;filter:saturate(.9) brightness(.88);}
.why-img-col::after{content:'';position:absolute;inset:0;background:linear-gradient(to right,transparent 65%,var(--earth) 100%);}
.why-content-col{padding:80px 64px;display:flex;flex-direction:column;justify-content:center;}
.why-ey{color:var(--straw);}
.why-ey::before{background:var(--straw);}
.why-title{font-size:clamp(1.7rem,2.6vw,2.5rem);font-weight:800;color:#fff;line-height:1.2;letter-spacing:-.3px;margin-bottom:14px;}
.why-sub{font-size:15px;color:rgba(255,255,255,.55);line-height:1.7;margin-bottom:40px;font-weight:400;}
.why-list{display:flex;flex-direction:column;gap:20px;}
.why-item{display:flex;align-items:flex-start;gap:14px;}
.why-check{flex-shrink:0;width:26px;height:26px;background:rgba(184,137,42,.15);border:1.5px solid rgba(184,137,42,.3);border-radius:50%;display:flex;align-items:center;justify-content:center;color:var(--straw);font-size:11px;font-weight:700;margin-top:2px;}
.why-text{font-size:14px;color:rgba(255,255,255,.75);line-height:1.7;font-weight:400;}
.why-text strong{color:rgba(255,255,255,.95);font-weight:600;}
.trust-row{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:rgba(255,255,255,.06);border-top:1px solid rgba(255,255,255,.06);}
.trust-item{padding:28px 32px;display:flex;align-items:center;gap:14px;background:var(--earth);}
.trust-icon{font-size:22px;width:48px;height:48px;background:rgba(255,255,255,.06);border-radius:12px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.trust-num{font-size:1.35rem;font-weight:800;color:#fff;line-height:1;}
.trust-lbl{font-size:12px;color:rgba(255,255,255,.45);font-weight:500;margin-top:3px;}

/* NEWSLETTER */
.nl-section{background:linear-gradient(135deg,var(--leaf) 0%,var(--moss) 100%);padding:72px 0;position:relative;overflow:hidden;}
.nl-section::before{content:'🌾';position:absolute;right:8%;top:50%;transform:translateY(-50%);font-size:180px;opacity:.05;line-height:1;pointer-events:none;}
.nl-inner{display:grid;grid-template-columns:1fr 1fr;gap:60px;align-items:center;}
.nl-heading{font-size:clamp(1.5rem,2.3vw,2rem);font-weight:800;color:#fff;line-height:1.25;letter-spacing:-.2px;margin-bottom:10px;}
.nl-sub{font-size:14px;color:rgba(255,255,255,.65);line-height:1.7;}
.nl-form{display:flex;gap:10px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);border-radius:14px;padding:6px 6px 6px 20px;backdrop-filter:blur(8px);}
.nl-input{flex:1;background:transparent;border:none;outline:none;color:#fff;font-family:var(--ff);font-size:14px;}
.nl-input::placeholder{color:rgba(255,255,255,.4);}
.nl-btn{background:#fff;color:var(--moss);font-family:var(--ff);font-size:13px;font-weight:700;padding:11px 22px;border-radius:10px;border:none;cursor:pointer;transition:background .2s,transform .15s;white-space:nowrap;}
.nl-btn:hover{background:var(--rice);transform:translateY(-1px);}

/* FOOTER */
.site-footer{background:#1a0f07;padding:72px 0 36px;}
.footer-top{display:grid;grid-template-columns:1.8fr 1fr 1fr 1fr;gap:48px;padding-bottom:52px;border-bottom:1px solid rgba(255,255,255,.06);margin-bottom:36px;}
.footer-brand-name{font-size:1.3rem;font-weight:800;color:var(--rice);}
.footer-brand-tagline{font-size:10px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:rgba(255,255,255,.3);}
.footer-brand p{font-size:13px;color:rgba(255,255,255,.45);line-height:1.75;margin-top:14px;font-weight:400;}
.footer-col h6{font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--straw);margin-bottom:18px;}
.footer-links{list-style:none;display:flex;flex-direction:column;gap:9px;}
.footer-links a{font-size:13px;color:rgba(255,255,255,.45);font-weight:500;transition:color .2s;display:flex;align-items:center;gap:8px;}
.footer-links a:hover{color:rgba(255,255,255,.85);}
.footer-links a::before{content:'';width:12px;height:1px;background:rgba(255,255,255,.2);flex-shrink:0;}
.footer-bottom{display:flex;justify-content:space-between;align-items:center;font-size:12px;color:rgba(255,255,255,.35);font-weight:500;}
.footer-socials{display:flex;gap:10px;}
.fsoc{width:34px;height:34px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08);border-radius:8px;display:flex;align-items:center;justify-content:center;color:rgba(255,255,255,.4);font-size:12px;font-weight:700;transition:background .2s,color .2s;}
.fsoc:hover{background:rgba(255,255,255,.1);color:rgba(255,255,255,.85);}

/* CART */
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

/* TOAST */
.toast{position:fixed;bottom:28px;right:28px;background:var(--earth);color:var(--rice);padding:14px 20px;border-radius:14px;font-size:13.5px;font-weight:600;z-index:1000;display:flex;align-items:center;gap:10px;box-shadow:0 16px 48px rgba(44,26,14,.3);animation:toastUp .3s var(--ease) both;max-width:320px;border-left:3px solid var(--grain);}
@keyframes toastUp{from{opacity:0;transform:translateY(20px) scale(.97);}to{opacity:1;transform:none;}}

/* REVEAL */
.reveal{opacity:0;transform:translateY(28px);transition:opacity .7s var(--ease),transform .7s var(--ease);}
.reveal.visible{opacity:1;transform:none;}
.d1{transition-delay:.08s;}.d2{transition-delay:.16s;}.d3{transition-delay:.24s;}.d4{transition-delay:.32s;}

/* RESPONSIVE */
@media(max-width:1024px){
  .cat-bento,.prod-grid{grid-template-columns:repeat(2,1fr);}
  .why-grid{grid-template-columns:1fr;}
  .why-img-col{min-height:300px;}
  .trust-row,.nl-inner{grid-template-columns:1fr;}
  .footer-top{grid-template-columns:1fr 1fr;gap:32px;}
}
@media(max-width:768px){
  .wrap{padding:0 20px;}
  .main-nav,.hdr-cta{display:none;}
  .hero h1{font-size:2.4rem;}
  .hero-content{padding-bottom:220px;}
  .hero-stats-inner{flex-direction:column;gap:16px;padding:20px;}
  .hstat{border-right:none;padding:0;}
  .hero-dots{display:none;}
  .cat-bento,.prod-grid{grid-template-columns:1fr;}
  .footer-top{grid-template-columns:1fr;}
  .footer-bottom{flex-direction:column;gap:14px;text-align:center;}
  .why-content-col{padding:48px 28px;}
  .section{padding:64px 0;}
}
</style>
<script>window.AQUATERRA_SESSION={loggedIn:<?=$isLoggedIn?'true':'false'?>,guest:<?=$isGuest?'true':'false'?>};</script>
</head>
<body>

<!-- HEADER -->
<header class="site-header" id="siteHeader">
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
        <a href="/index.php" class="active">Home</a>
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
        <a href="/account/wishlist.php" class="hdr-btn" title="Wishlist"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 6 3.99 4 6.5 4c1.74 0 3.41.81 4.5 2.09C12.09 4.81 13.76 4 15.5 4 18.01 4 20 6 20 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35Z"/></svg><span class="badge" id="wishlistCount"><?=$wishlistCount?></span></a>
        <button class="hdr-btn" id="openCart" title="Cart"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M7 18c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2Zm10 0c-1.1 0-2 .9-2 2s.9 2 2 2 2-.9 2-2-.9-2-2-2ZM8.1 6h12.4l-1.8 8H8.85L8.1 6ZM6.5 4H3V2H1v2H0v2h2l3.6 7.59-1.35 2.44A2 2 0 0 0 6 21h14v-2H6.42l1.1-2H18a2 2 0 0 0 1.82-1.18L22 8a1 1 0 0 0-.93-1.39H7.21L6.8 5z"/></svg><span class="badge" id="cartCount"><?=count($cartItems)?></span></button>
        <a href="/shop/products.php" class="hdr-cta">Order Now →</a>
      </div>
    </div>
  </div>
</header>

<!-- HERO -->
<section class="hero" id="heroSection">
  <div class="hero-bg">
    <img src="https://images.unsplash.com/photo-1586201375761-83865001e31c?w=1800&q=80" alt="Premium rice" id="heroImg">
  </div>
  <div class="wrap" style="position:relative;z-index:2;width:100%;">
    <div class="hero-content">
      <div class="hero-kicker"><span></span> Premium Wholesale Rice · Philippines</div>
      <h1 id="heroTitle">Quality Rice,<br><em>Trusted</em> by<br>Retailers.</h1>
      <p class="hero-sub">We source, mill, and deliver premium Philippine rice varieties directly to your store — at honest wholesale prices, in proper 50 kg sacks, every time.</p>
      <div class="hero-actions">
        <a class="btn-solid" href="/shop/products.php">Browse Products →</a>
        <a class="btn-hollow" href="/pages/contact.php">Get Wholesale Quote</a>
      </div>
    </div>
  </div>
  <div class="hero-stats">
    <div class="wrap">
      <div class="hero-stats-inner">
        <div class="hstat"><div class="hstat-num">15+</div><div class="hstat-lbl">Rice Varieties</div></div>
        <div class="hstat"><div class="hstat-num">50 kg</div><div class="hstat-lbl">Per Sack</div></div>
        <div class="hstat"><div class="hstat-num">100%</div><div class="hstat-lbl">Philippine-Sourced</div></div>
        <div class="hstat"><div class="hstat-num">Metro</div><div class="hstat-lbl">&amp; Key Areas Delivery</div></div>
      </div>
    </div>
  </div>
  <div class="hero-dots" id="heroDots"></div>
</section>

<!-- MARQUEE -->
<div class="marquee-strip">
  <div class="marquee-track" id="mqTrack">
    <?php
    $mq=['Wagwag','Sinandomeng','Dinorado','Milagrosa','Ifugao Heirloom','Basmati','Brown Rice','Black Rice','Red Rice','Angelica','C-4 Special','Thai Jasmine','Pinipig'];
    $h='';foreach($mq as $it)$h.="<span class='mq-item'><span class='mq-dot'></span>$it</span>";
    echo $h.$h;
    ?>
  </div>
</div>

<!-- CATEGORIES -->
<section class="section">
  <div class="wrap">
    <div class="sec-head reveal">
      <div>
        <div class="eyebrow">Browse by Type</div>
        <h2 class="sec-title">Shop Our <em>Rice</em> Categories</h2>
        <p class="sec-sub">From everyday household staples to rare heirloom varieties — find exactly what your customers are looking for.</p>
      </div>
      <a class="btn-tlink" href="/shop/products.php">View all products →</a>
    </div>
    <div class="cat-bento">
      <a class="cat-tile reveal d1" href="/shop/products.php?category=local">
        <div class="cat-tile-img"><img src="https://5.imimg.com/data5/SELLER/Default/2025/4/500012366/VD/KM/SZ/161181883/white-whole-paddy-rice-1000x1000.jpg" alt="Local white rice" loading="lazy"></div>
        <div class="cat-tile-body">
          <div class="cat-ico">🌾</div>
          <div class="cat-name">Local White Rice</div>
          <div class="cat-desc">Wagwag, C-4, Sinandomeng — high-demand everyday varieties for sari-sari stores and supermarkets.</div>
          <div class="cat-tag">Most Popular</div>
        </div>
      </a>
      <a class="cat-tile reveal d2" href="/shop/products.php?category=premium">
        <div class="cat-tile-img"><img src="https://5.imimg.com/data5/SELLER/Default/2024/12/472035997/QP/MC/RH/202330503/gauri-special-basmati-rice-1000x1000.png" alt="Premium rice" loading="lazy"></div>
        <div class="cat-tile-body">
          <div class="cat-ico">✨</div>
          <div class="cat-name">Premium White</div>
          <div class="cat-desc">Milagrosa, Dinorado, Angelica — well-milled premium varieties with superior fragrance and texture.</div>
          <div class="cat-tag">Top Grade</div>
        </div>
      </a>
      <a class="cat-tile reveal d3" href="/shop/products.php?category=organic">
        <div class="cat-tile-img"><img src="https://tse2.mm.bing.net/th/id/OIP.LbsFi7TbY-ymm8FhBlTw7wHaE8?rs=1&pid=ImgDetMain&o=7&rm=3" alt="Organic rice" loading="lazy"></div>
        <div class="cat-tile-body">
          <div class="cat-ico">🌿</div>
          <div class="cat-name">Healthy &amp; Organic</div>
          <div class="cat-desc">Brown, black, and red rice packed with fiber and antioxidants. High-margin for health food stores.</div>
          <div class="cat-tag">Health-Forward</div>
        </div>
      </a>
      <a class="cat-tile reveal d4" href="/shop/products.php?category=heirloom">
        <div class="cat-tile-img"><img src="https://news.grainpro.com/hs-fs/hubfs/15388486202_1eac022edd_o.jpg?width=2832&name=15388486202_1eac022edd_o.jpg" alt="Heirloom rice" loading="lazy"></div>
        <div class="cat-tile-body">
          <div class="cat-ico">🏔️</div>
          <div class="cat-name">Special &amp; Heirloom</div>
          <div class="cat-desc">Ifugao Heirloom, Basmati, Thai Jasmine — rare specialty rice for boutique retailers and food enthusiasts.</div>
          <div class="cat-tag">Limited Supply</div>
        </div>
      </a>
    </div>
  </div>
</section>

<!-- FEATURED PRODUCTS -->
<?php if(!empty($featuredProducts)): ?>
<section class="section products-section">
  <div class="wrap">
    <div class="sec-head reveal">
      <div>
        <div class="eyebrow">Just Arrived</div>
        <h2 class="sec-title">New <em>Arrivals</em></h2>
        <p class="sec-sub">Our latest wholesale listings — freshly milled and ready to ship.</p>
      </div>
      <a class="btn-tlink" href="/shop/products.php">See all products →</a>
    </div>
    <div class="prod-grid">
      <?php foreach($featuredProducts as $i=>$prod):
        $cat=$prod['category']??'Rice';
        $sub=$prod['subcategory']??'';
        $dl=['','d1','d2','d3'][$i]??'';
      ?>
      <article class="prod-card reveal <?=$dl?>">
        <div class="prod-img">
          <img src="<?=htmlspecialchars($prod['image_url'])?>" alt="<?=htmlspecialchars($prod['name'])?>" onerror="this.src='/assets/placeholder.svg'" loading="lazy">
          <div class="prod-cat-pill"><?=htmlspecialchars($cat)?></div>
          <div class="prod-new-pill">New</div>
          <div class="prod-wish">♡</div>
        </div>
        <div class="prod-body">
          <?php if($sub):?><div class="prod-sub"><?=htmlspecialchars($sub)?></div><?php endif;?>
          <div class="prod-name"><?=htmlspecialchars($prod['name'])?></div>
          <?php if(!empty($prod['description'])):?><div class="prod-desc"><?=htmlspecialchars($prod['description'])?></div><?php endif;?>
        </div>
        <div class="prod-foot">
          <div>
            <div class="prod-price-num">₱<?=number_format($prod['price'],2)?></div>
            <div class="prod-price-unit">per 50 kg sack</div>
          </div>
          <a class="btn-view" href="/shop/product-details.php?id=<?=$prod['id']?>">View →</a>
        </div>
      </article>
      <?php endforeach;?>
    </div>
  </div>
</section>
<?php endif;?>

<!-- WHY US -->
<section class="why-section">
  <div class="why-grid">
    <div class="why-img-col">
      <img src="https://images.unsplash.com/photo-1625246333195-78d9c38ad449?w=1000&q=80" alt="Philippine rice terraces">
    </div>
    <div class="why-content-col">
      <div class="eyebrow why-ey">Our Promise</div>
      <div class="why-title">Why Retailers<br>Choose Bigasify</div>
      <p class="why-sub">We're not just a supplier — we're a partner that makes your business easier and more profitable.</p>
      <ul class="why-list">
        <li class="why-item reveal"><div class="why-check">✓</div><div class="why-text"><strong>Trusted local sourcing.</strong> Every sack comes from vetted Philippine farm cooperatives with consistent milling standards.</div></li>
        <li class="why-item reveal d1"><div class="why-check">✓</div><div class="why-text"><strong>Competitive wholesale pricing</strong> with volume discount tiers — the more you order, the better your margins.</div></li>
        <li class="why-item reveal d2"><div class="why-check">✓</div><div class="why-text"><strong>Reliable delivery to Metro Manila and select key areas</strong> in sturdy 50 kg sacks — no spillage, properly labeled, on time.</div></li>
        <li class="why-item reveal d3"><div class="why-check">✓</div><div class="why-text"><strong>Wide catalog</strong> from everyday value rice to premium heirloom varieties — all in one wholesale order.</div></li>
        <li class="why-item reveal d4"><div class="why-check">✓</div><div class="why-text"><strong>Dedicated account support</strong> — real people to help you with bulk quotes, custom orders, and reorders.</div></li>
      </ul>
    </div>
  </div>
  <div class="trust-row">
    <div class="trust-item"><div class="trust-icon">🌾</div><div><div class="trust-num">15+</div><div class="trust-lbl">Rice varieties available</div></div></div>
    <div class="trust-item"><div class="trust-icon">📦</div><div><div class="trust-num">50 kg</div><div class="trust-lbl">Standard sack size</div></div></div>
    <div class="trust-item"><div class="trust-icon">🚚</div><div><div class="trust-num">Metro &amp; Key Areas</div><div class="trust-lbl">Delivery coverage</div></div></div>
  </div>
</section>

<!-- NEWSLETTER -->
<section class="nl-section">
  <div class="wrap">
    <div class="nl-inner">
      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,.5);margin-bottom:10px;display:flex;align-items:center;gap:8px;"><span style="width:20px;height:1.5px;background:rgba(255,255,255,.35);display:block;"></span>Stay Updated</div>
        <div class="nl-heading">New varieties. Better prices.<br>Direct to your inbox.</div>
        <p class="nl-sub" style="margin-top:10px;">Be first to know about new rice arrivals, wholesale promotions, and seasonal offers.</p>
      </div>
      <div>
        <form class="nl-form" id="nlForm">
          <input class="nl-input" type="email" placeholder="your@email.com" required>
          <button class="nl-btn" type="submit">Subscribe →</button>
        </form>
        <p style="font-size:11px;color:rgba(255,255,255,.3);margin-top:10px;font-weight:500;">No spam. Unsubscribe anytime.</p>
      </div>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer class="site-footer">
  <div class="wrap">
    <div class="footer-top">
      <div class="footer-brand">
        <div class="logo" style="margin-bottom:14px;">
          <div class="logo-mark"><svg viewBox="0 0 24 24"><path d="M12 3C9.5 3 7 5.2 7 8.5c0 2.1 1 3.9 2.5 5l2.5 2 2.5-2C16 12.4 17 10.6 17 8.5 17 5.2 14.5 3 12 3Zm0 9c-2 0-3.5-1.6-3.5-3.5S10 5 12 5s3.5 1.6 3.5 3.5S14 12 12 12Zm-4 5h8v1.5c0 1.4-1.8 2.5-4 2.5s-4-1.1-4-2.5V17Z"/></svg></div>
          <div><span class="footer-brand-name">Bigasify</span><span class="footer-brand-tagline" style="display:block;margin-top:2px;">Premium Wholesale Rice</span></div>
        </div>
        <p>Premium rice varieties for wholesale buyers. Quality sourced from trusted local farm cooperatives — delivered to Metro Manila and select key areas.</p>
      </div>
      <div class="footer-col">
        <h6>Pages</h6>
        <ul class="footer-links">
          <li><a href="/index.php">Home</a></li>
          <li><a href="/shop/products.php">Products</a></li>
          <li><a href="/pages/about.php">About Us</a></li>
          <li><a href="/pages/contact.php">Contact</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h6>Account</h6>
        <ul class="footer-links">
          <li><a href="/auth/login.php">Login</a></li>
          <li><a href="/account/profile.php">My Profile</a></li>
          <li><a href="/account/wishlist.php">Wishlist</a></li>
          <li><a href="/shop/checkout.php">Checkout</a></li>
        </ul>
      </div>
      <div class="footer-col">
        <h6>Categories</h6>
        <ul class="footer-links">
          <li><a href="/shop/products.php?category=local">Local White Rice</a></li>
          <li><a href="/shop/products.php?category=premium">Premium White</a></li>
          <li><a href="/shop/products.php?category=organic">Healthy &amp; Organic</a></li>
          <li><a href="/shop/products.php?category=heirloom">Heirloom Varieties</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>© <?=date('Y')?> Bigasify. All rights reserved. · Premium Rice Wholesale, Philippines</span>
      <div class="footer-socials">
        <a class="fsoc" href="#">fb</a>
        <a class="fsoc" href="#">ig</a>
        <a class="fsoc" href="#">vi</a>
      </div>
    </div>
  </div>
</footer>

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
/* HERO SLIDES */
const SLIDES=[
  {img:'https://images.unsplash.com/photo-1586201375761-83865001e31c?w=1800&q=80',h1:'Quality Rice,<br><em>Trusted</em> by<br>Retailers.'},
  {img:'https://images.unsplash.com/photo-1625246333195-78d9c38ad449?w=1800&q=80',h1:'Rare <em>Heirloom</em><br>Rice, Now<br>Available.'},
  {img:'https://v.cdn.ww.com/media/system/cms/ca/whole_grains_article_masthead.jpg?auto=webp&optimize=medium',h1:'Order More,<br>Save <em>More</em><br>Always.'},
];
let cur=0;
const hImg=document.getElementById('heroImg');
const hTitle=document.getElementById('heroTitle');
const hDots=document.getElementById('heroDots');
SLIDES.forEach((_,i)=>{const d=document.createElement('button');d.className='hdot'+(i===0?' active':'');d.onclick=()=>goSlide(i);hDots.appendChild(d);});
function goSlide(n){
  document.querySelectorAll('.hdot')[cur].classList.remove('active');
  cur=n;
  document.querySelectorAll('.hdot')[cur].classList.add('active');
  hImg.style.transition='opacity .6s';hImg.style.opacity='0';
  setTimeout(()=>{hImg.src=SLIDES[n].img;hImg.onload=()=>{hImg.style.opacity='1';};},300);
  hTitle.style.opacity='0';hTitle.style.transform='translateY(14px)';
  setTimeout(()=>{hTitle.innerHTML=SLIDES[n].h1;hTitle.style.transition='opacity .5s,transform .5s';hTitle.style.opacity='1';hTitle.style.transform='none';},350);
}
setInterval(()=>goSlide((cur+1)%SLIDES.length),6000);

/* HEADER SCROLL */
const hdr=document.getElementById('siteHeader');
window.addEventListener('scroll',()=>hdr.classList.toggle('scrolled',window.scrollY>40),{passive:true});
hdr.classList.toggle('scrolled',window.scrollY>40);

/* SCROLL REVEAL */
const io=new IntersectionObserver(entries=>{entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('visible');io.unobserve(e.target);}});},{threshold:.08});
document.querySelectorAll('.reveal').forEach(el=>io.observe(el));

/* CART */
const sess=window.AQUATERRA_SESSION||{};
const state={cart:<?=json_encode($cartItems)?>};
function showToast(msg){document.querySelector('.toast')?.remove();const t=document.createElement('div');t.className='toast';t.innerHTML=`<span>🌾</span> ${msg}`;document.body.appendChild(t);setTimeout(()=>{t.style.transition='opacity .3s';t.style.opacity='0';setTimeout(()=>t.remove(),300);},3000);}
function guardGuest(a){if(sess.guest){showToast(`Please log in to ${a}.`);return true;}return false;}
const backdrop=document.getElementById('cartBackdrop');
const drawer=document.getElementById('cartDrawer');
document.getElementById('openCart').addEventListener('click',()=>{drawer.classList.add('open');backdrop.classList.add('open');document.body.style.overflow='hidden';});
document.getElementById('closeCart').addEventListener('click',()=>{drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';});
backdrop.addEventListener('click',()=>{drawer.classList.remove('open');backdrop.classList.remove('open');document.body.style.overflow='';});

function renderCart(){
  const list=document.getElementById('cartList');
  const countEl=document.getElementById('cartCount');
  const totalEl=document.getElementById('cartTotal');
  const selAll=document.getElementById('selAllCb');
  const total=state.cart.reduce((s,i)=>i.selected?s+Number(i.price)*Number(i.quantity):s,0);
  countEl.textContent=state.cart.length;
  totalEl.textContent='₱'+total.toLocaleString('en-PH',{minimumFractionDigits:2});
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

document.getElementById('nlForm').addEventListener('submit',e=>{e.preventDefault();showToast("Subscribed! We'll keep you updated. 🌾");e.target.reset();});

renderCart();
</script>
<!-- ╔══════════════════════════════════════════╗
     ║   BIGASIFY CHATBOT — paste before </body> ║
     ╚══════════════════════════════════════════╝ -->

<style>
#bgchat-fab{position:fixed;bottom:28px;right:28px;width:58px;height:58px;background:var(--earth);border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;z-index:900;border:none;box-shadow:0 6px 24px rgba(44,26,14,.4);transition:transform .2s,background .2s;}
#bgchat-fab:hover{transform:scale(1.1);background:var(--bark);}
#bgchat-fab svg{width:26px;height:26px;fill:var(--rice);}
#bgchat-fab .bgchat-notif{position:absolute;top:-2px;right:-2px;width:14px;height:14px;background:var(--sage);border-radius:50%;border:2px solid var(--rice);}

#bgchat-win{position:fixed;bottom:100px;right:28px;width:370px;max-height:560px;background:var(--rice);border-radius:20px;border:1px solid rgba(180,140,80,.2);display:flex;flex-direction:column;z-index:901;box-shadow:0 20px 60px rgba(44,26,14,.22);overflow:hidden;transform:scale(.9) translateY(20px);opacity:0;pointer-events:none;transition:transform .35s cubic-bezier(.16,1,.3,1),opacity .3s;}
#bgchat-win.open{transform:scale(1) translateY(0);opacity:1;pointer-events:all;}

.bgc-head{background:var(--earth);padding:16px 18px;display:flex;align-items:center;gap:12px;flex-shrink:0;}
.bgc-avatar{width:38px;height:38px;background:var(--grain);border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:18px;}
.bgc-info{flex:1;}
.bgc-title{font-size:14px;font-weight:700;color:var(--rice);font-family:var(--ff);}
.bgc-status{font-size:11px;color:rgba(249,243,232,.55);font-family:var(--ff);display:flex;align-items:center;gap:5px;}
.bgc-dot{width:6px;height:6px;background:var(--sage);border-radius:50%;display:inline-block;}
.bgc-close{background:rgba(255,255,255,.1);border:none;color:var(--rice);width:30px;height:30px;border-radius:50%;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;transition:background .2s;font-family:var(--ff);}
.bgc-close:hover{background:rgba(255,255,255,.2);}

.bgc-messages{flex:1;overflow-y:auto;padding:16px;display:flex;flex-direction:column;gap:10px;scroll-behavior:smooth;}
.bgc-messages::-webkit-scrollbar{width:4px;}
.bgc-messages::-webkit-scrollbar-thumb{background:var(--straw);border-radius:2px;}

.bgc-msg{max-width:82%;display:flex;flex-direction:column;gap:3px;}
.bgc-msg.bot{align-self:flex-start;}
.bgc-msg.user{align-self:flex-end;}
.bgc-bubble{padding:10px 14px;border-radius:16px;font-size:13.5px;line-height:1.6;font-family:var(--ff);}
.bgc-msg.bot .bgc-bubble{background:#fff;color:var(--earth);border:1px solid var(--smoke);border-bottom-left-radius:4px;}
.bgc-msg.user .bgc-bubble{background:var(--earth);color:var(--rice);border-bottom-right-radius:4px;}
.bgc-time{font-size:10px;color:var(--ash);font-family:var(--ff);}
.bgc-msg.user .bgc-time{text-align:right;}

.bgc-typing{align-self:flex-start;background:#fff;border:1px solid var(--smoke);border-radius:16px;border-bottom-left-radius:4px;padding:12px 16px;display:flex;gap:5px;align-items:center;}
.bgc-typing span{width:7px;height:7px;background:var(--straw);border-radius:50%;animation:bgcbounce 1.2s infinite;}
.bgc-typing span:nth-child(2){animation-delay:.2s;}
.bgc-typing span:nth-child(3){animation-delay:.4s;}
@keyframes bgcbounce{0%,60%,100%{transform:translateY(0);}30%{transform:translateY(-6px);}}

.bgc-quick-btns{padding:0 14px 10px;display:flex;flex-wrap:wrap;gap:6px;}
.bgc-qbtn{background:#fff;border:1px solid var(--straw);color:var(--bark);font-size:12px;font-weight:600;padding:6px 12px;border-radius:100px;cursor:pointer;transition:background .2s,border-color .2s;font-family:var(--ff);}
.bgc-qbtn:hover{background:var(--husk);border-color:var(--grain);}

.bgc-input-row{display:flex;align-items:center;gap:8px;padding:12px 14px;border-top:1px solid var(--husk);background:#fff;flex-shrink:0;}
.bgc-input{flex:1;border:1.5px solid var(--smoke);border-radius:10px;padding:9px 13px;font-size:13.5px;font-family:var(--ff);color:var(--earth);background:var(--fog);outline:none;transition:border-color .2s;resize:none;}
.bgc-input:focus{border-color:var(--straw);}
.bgc-send{width:36px;height:36px;background:var(--earth);border:none;border-radius:10px;cursor:pointer;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:background .2s,transform .15s;}
.bgc-send:hover{background:var(--bark);transform:scale(1.05);}
.bgc-send svg{width:16px;height:16px;fill:var(--rice);}
.bgc-send:disabled{opacity:.45;cursor:not-allowed;transform:none;}
</style>

<!-- FAB BUTTON -->
<button id="bgchat-fab" title="Chat with Bigasify">
  <svg viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2Zm-2 12H6v-2h12v2Zm0-3H6V9h12v2Zm0-3H6V6h12v2Z"/></svg>
  <div class="bgchat-notif"></div>
</button>

<!-- CHAT WINDOW -->
<div id="bgchat-win">
  <div class="bgc-head">
    <div class="bgc-avatar">🌾</div>
    <div class="bgc-info">
      <div class="bgc-title">Bigasify Assistant</div>
      <div class="bgc-status"><span class="bgc-dot"></span>Online — Rice Wholesale Expert</div>
    </div>
    <button class="bgc-close" id="bgchat-close">✕</button>
  </div>

  <div class="bgc-messages" id="bgchat-messages"></div>

  <div class="bgc-quick-btns" id="bgchat-qbtns">
    <button class="bgc-qbtn" data-q="What rice varieties do you have?">🌾 Varieties</button>
    <button class="bgc-qbtn" data-q="What are your prices?">💰 Pricing</button>
    <button class="bgc-qbtn" data-q="How do I place a wholesale order?">📦 How to Order</button>
    <button class="bgc-qbtn" data-q="What areas do you deliver to?">🚚 Delivery</button>
  </div>

  <div class="bgc-input-row">
    <textarea class="bgc-input" id="bgchat-input" rows="1" placeholder="Ask about rice, pricing, orders…"></textarea>
    <button class="bgc-send" id="bgchat-send" disabled>
      <svg viewBox="0 0 24 24"><path d="M2 21l21-9L2 3v7l15 2-15 2z"/></svg>
    </button>
  </div>
</div>

<script>
(function(){
  // ── CONFIG ──────────────────────────────────────────────
  // The API key and system prompt live server-side now (chatbot_proxy.php) —
  // never put a live API key in client-side JS, it's readable by anyone via
  // view-source.

  // ── STATE ────────────────────────────────────────────────
  let history = [];
  let isOpen = false;
  let isBusy = false;

  // ── ELEMENTS ─────────────────────────────────────────────
  const fab    = document.getElementById('bgchat-fab');
  const win    = document.getElementById('bgchat-win');
  const msgs   = document.getElementById('bgchat-messages');
  const input  = document.getElementById('bgchat-input');
  const sendBtn= document.getElementById('bgchat-send');
  const closeBtn=document.getElementById('bgchat-close');
  const qbtns  = document.getElementById('bgchat-qbtns');

  // ── OPEN / CLOSE ─────────────────────────────────────────
  fab.addEventListener('click', () => {
    isOpen = !isOpen;
    win.classList.toggle('open', isOpen);
    if(isOpen && !msgs.children.length) {
      addMessage('bot', 'Hi! 👋 Welcome to Bigasify. I can help you find the right rice variety, check prices, or guide you through placing a wholesale order. What can I help you with?');
      fab.querySelector('.bgchat-notif')?.remove();
    }
    if(isOpen) setTimeout(()=>input.focus(), 350);
  });
  closeBtn.addEventListener('click', () => { isOpen = false; win.classList.remove('open'); });

  // ── QUICK BUTTONS ─────────────────────────────────────────
  qbtns.querySelectorAll('.bgc-qbtn').forEach(btn => {
    btn.addEventListener('click', () => {
      sendMessage(btn.dataset.q);
      qbtns.style.display = 'none';
    });
  });

  // ── INPUT ─────────────────────────────────────────────────
  input.addEventListener('input', () => {
    sendBtn.disabled = !input.value.trim() || isBusy;
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 100) + 'px';
  });
  input.addEventListener('keydown', e => {
    if(e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); if(!sendBtn.disabled) sendMessage(input.value.trim()); }
  });
  sendBtn.addEventListener('click', () => { if(!sendBtn.disabled) sendMessage(input.value.trim()); });

  // ── HELPERS ───────────────────────────────────────────────
  function timeNow() {
    return new Date().toLocaleTimeString('en-PH', {hour:'2-digit', minute:'2-digit'});
  }

  function addMessage(role, text) {
    const wrapper = document.createElement('div');
    wrapper.className = `bgc-msg ${role}`;
    const bubble = document.createElement('div');
    bubble.className = 'bgc-bubble';
    bubble.textContent = text;
    const time = document.createElement('div');
    time.className = 'bgc-time';
    time.textContent = timeNow();
    wrapper.appendChild(bubble);
    wrapper.appendChild(time);
    msgs.appendChild(wrapper);
    msgs.scrollTop = msgs.scrollHeight;
    return bubble;
  }

  function showTyping() {
    const el = document.createElement('div');
    el.className = 'bgc-typing';
    el.id = 'bgc-typing-ind';
    el.innerHTML = '<span></span><span></span><span></span>';
    msgs.appendChild(el);
    msgs.scrollTop = msgs.scrollHeight;
  }

  function removeTyping() {
    document.getElementById('bgc-typing-ind')?.remove();
  }

  // ── SEND ──────────────────────────────────────────────────
  async function sendMessage(text) {
    if(!text || isBusy) return;
    isBusy = true;
    sendBtn.disabled = true;
    input.value = '';
    input.style.height = 'auto';

    addMessage('user', text);
    history.push({ role: 'user', content: text });

    showTyping();

    try {
      const res = await fetch('/chatbot_proxy.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ messages: history })
      });

      const data = await res.json();
      removeTyping();
      const reply = data?.choices?.[0]?.message?.content || data?.error || "Sorry, I couldn't get a response. Please try again.";

      addMessage('bot', reply);
      history.push({ role: 'assistant', content: reply });

      // Keep history short (last 10 exchanges)
      if(history.length > 20) history = history.slice(-20);

    } catch(err) {
      removeTyping();
      addMessage('bot', 'Sorry, I\'m having trouble connecting right now. Please try again in a moment.');
      console.error('Bigasify chatbot error:', err);
    }

    isBusy = false;
    sendBtn.disabled = !input.value.trim();
  }
})();
</script>
<!-- ══ END BIGASIFY CHATBOT ══ -->
</body>
</html>