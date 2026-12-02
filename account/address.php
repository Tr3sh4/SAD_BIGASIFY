<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']) {
    header("Location: /auth/login.php");
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';

$email  = $_SESSION['email']  ?? '';
$userId = $_SESSION['userId'] ?? 0;

$customer = [
    'first_name' => $_SESSION['first_name'] ?? '',
    'last_name'  => $_SESSION['last_name']  ?? '',
    'email'      => $email,
    'phone'      => $_SESSION['phone']      ?? '',
    'birthday'   => $_SESSION['birthday']   ?? '',
    'city'       => $_SESSION['city']       ?? '',
    'province'   => $_SESSION['province']   ?? '',
];

$orderCount = 0;
if ($userId) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM orders WHERE user_id=?");
    $stmt->bind_param("i", $userId); $stmt->execute();
    $stmt->bind_result($orderCount); $stmt->fetch(); $stmt->close();
}
$addressCount = 0;
if ($userId) {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM addresses WHERE user_id=?");
    $stmt->bind_param("i", $userId); $stmt->execute();
    $stmt->bind_result($addressCount); $stmt->fetch(); $stmt->close();
}
$conn->close();

$firstName = $customer['first_name'];
$lastName  = $customer['last_name'];
$initials  = strtoupper(substr($firstName?:'U',0,1).substr($lastName?:'S',0,1));
$fullName  = htmlspecialchars(trim(($firstName?:'User').' '.($lastName?:'Account')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Addresses — Bigasify</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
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
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}
html{scroll-behavior:smooth;}
body{font-family:var(--ff);background:var(--rice);color:var(--earth);-webkit-font-smoothing:antialiased;font-size:15px;line-height:1.6;overflow-x:hidden;}
a{text-decoration:none;color:inherit;}
button{font-family:inherit;cursor:pointer;border:none;background:none;}
::-webkit-scrollbar{width:5px;}
::-webkit-scrollbar-track{background:var(--husk);}
::-webkit-scrollbar-thumb{background:var(--straw);border-radius:3px;}
.wrap{max-width:1280px;margin:0 auto;padding:0 48px;}

/* HEADER */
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
.hdr-btn{width:40px;height:40px;background:var(--husk);border:1px solid rgba(180,140,80,.2);border-radius:10px;display:flex;align-items:center;justify-content:center;color:var(--char);transition:background .2s,border-color .2s,transform .15s;text-decoration:none;}
.hdr-btn:hover{background:var(--smoke);border-color:var(--straw);transform:translateY(-1px);}
.hdr-btn svg{width:18px;height:18px;}

/* HERO */
.page-hero{background:var(--earth);position:relative;overflow:hidden;padding:48px 0 40px;}
.page-hero::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 70% 80% at 50% 110%,rgba(184,137,42,.22) 0%,transparent 70%);}
.page-hero-inner{position:relative;z-index:1;display:flex;align-items:center;gap:24px;}
.avatar-circle{width:64px;height:64px;background:linear-gradient(145deg,var(--grain),var(--bark));border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:800;color:#fff;flex-shrink:0;box-shadow:0 6px 20px rgba(122,79,30,.4);}
.hero-text h1{font-size:clamp(1.5rem,2.8vw,2.2rem);font-weight:800;color:#fff;line-height:1.1;letter-spacing:-.5px;margin-bottom:4px;}
.hero-text p{font-size:13px;color:rgba(255,255,255,.5);}
.hero-stats{display:flex;align-items:center;gap:28px;margin-left:auto;}
.hstat{text-align:center;}
.hstat-num{font-size:1.5rem;font-weight:800;color:#fff;line-height:1;}
.hstat-lbl{font-size:10px;font-weight:600;letter-spacing:1.2px;text-transform:uppercase;color:rgba(255,255,255,.4);margin-top:3px;}
.hstat-div{width:1px;height:36px;background:rgba(255,255,255,.1);}

/* BREADCRUMB */
.breadcrumb-bar{background:var(--white);border-bottom:1px solid var(--smoke);}
.breadcrumb-inner{display:flex;align-items:center;gap:8px;height:44px;font-size:12.5px;font-weight:500;color:var(--ash);}
.breadcrumb-inner a{color:var(--ash);transition:color .2s;}
.breadcrumb-inner a:hover{color:var(--grain);}
.breadcrumb-sep{opacity:.4;font-size:10px;}
.breadcrumb-cur{color:var(--earth);font-weight:600;}

/* PAGE BODY */
.page-body{padding:36px 0 96px;}
.page-layout{display:grid;grid-template-columns:240px 1fr;gap:28px;align-items:start;}

/* SIDEBAR */
.sidebar{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;position:sticky;top:88px;}
.sidebar-section{padding:20px 16px 8px;font-size:10px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:var(--ash);}
.sidebar-link{display:flex;align-items:center;gap:10px;padding:11px 16px;font-size:13.5px;font-weight:600;color:var(--char);border-radius:10px;margin:2px 8px;transition:background .2s,color .2s;}
.sidebar-link:hover{background:var(--husk);color:var(--earth);}
.sidebar-link.active{background:rgba(184,137,42,.1);color:var(--grain);}
.sidebar-link i{width:16px;text-align:center;font-size:13px;opacity:.7;}
.sidebar-link.active i{opacity:1;}
.sidebar-divider{height:1px;background:var(--smoke);margin:8px 16px;}
.sidebar-logout{display:flex;align-items:center;gap:10px;padding:12px 16px;margin:8px;font-size:13px;font-weight:600;color:var(--ash);border-radius:10px;transition:background .2s,color .2s;}
.sidebar-logout:hover{background:#fde8e8;color:#c62828;}

/* CONTENT CARD */
.content-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;}
.section-head{display:flex;align-items:center;justify-content:space-between;padding:20px 24px 16px;border-bottom:1px solid var(--smoke);}
.section-head-left h2{font-size:1.05rem;font-weight:800;color:var(--earth);margin-bottom:2px;}
.section-head-left p{font-size:12px;color:var(--ash);}

/* ADD BUTTON */
.btn-add{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;background:var(--earth);color:var(--rice);font-size:12.5px;font-weight:700;border-radius:10px;border:none;cursor:pointer;transition:background .2s,transform .15s;}
.btn-add:hover{background:var(--bark);transform:translateY(-1px);}

/* ADDRESS CARDS */
.addresses-wrap{padding:16px;display:flex;flex-direction:column;gap:12px;}

.addr-card{background:var(--fog);border:1.5px solid var(--smoke);border-radius:14px;overflow:hidden;transition:box-shadow .25s;}
.addr-card:hover{box-shadow:0 6px 24px rgba(44,26,14,.09);}
.addr-card.is-default{border-color:rgba(184,137,42,.4);background:rgba(249,243,232,.7);}

.addr-card-head{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;background:var(--white);border-bottom:1px solid var(--smoke);}
.addr-label{display:flex;align-items:center;gap:8px;font-size:14px;font-weight:800;color:var(--earth);}
.addr-label i{color:var(--grain);font-size:13px;}
.default-badge{display:inline-flex;align-items:center;gap:4px;font-size:10px;font-weight:700;letter-spacing:.6px;text-transform:uppercase;padding:3px 10px;border-radius:100px;background:rgba(184,137,42,.12);color:var(--grain);border:1px solid rgba(184,137,42,.25);}
.default-badge i{font-size:9px;}

.addr-body{padding:14px 18px;}
.addr-line{font-size:13px;font-weight:500;color:var(--char);margin-bottom:4px;}
.addr-meta{font-size:11.5px;color:var(--ash);}
.addr-coords{display:inline-flex;align-items:center;gap:5px;font-size:11px;color:var(--ash);margin-top:6px;}
.addr-coords a{color:var(--grain);font-weight:600;}

.addr-actions{display:flex;align-items:center;gap:8px;padding:12px 16px;border-top:1px solid var(--smoke);flex-wrap:wrap;}
.btn-addr{display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;padding:7px 14px;border-radius:9px;cursor:pointer;transition:background .2s,transform .15s;border:none;}
.btn-addr:hover{transform:translateY(-1px);}
.btn-edit-addr{background:rgba(184,137,42,.1);color:var(--bark);border:1.5px solid rgba(184,137,42,.2);}
.btn-edit-addr:hover{background:rgba(184,137,42,.18);}
.btn-delete-addr{background:rgba(200,40,40,.07);color:#c82828;border:1.5px solid rgba(200,40,40,.15);}
.btn-delete-addr:hover{background:rgba(200,40,40,.14);}
.btn-setdefault{background:rgba(61,107,53,.08);color:var(--leaf);border:1.5px solid rgba(61,107,53,.18);}
.btn-setdefault:hover{background:rgba(61,107,53,.15);}

/* EMPTY STATE */
.empty-state{text-align:center;padding:60px 20px;}
.empty-state .ei{font-size:2.8rem;opacity:.2;display:block;margin-bottom:16px;}
.empty-state h4{font-size:1rem;font-weight:700;color:var(--char);margin-bottom:6px;}
.empty-state p{font-size:13px;color:var(--ash);max-width:280px;margin:0 auto;}

/* MODAL OVERLAY */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(44,26,14,.5);backdrop-filter:blur(4px);z-index:900;align-items:center;justify-content:center;padding:24px;}
.modal-overlay.open{display:flex;}
.modal-box{background:var(--white);border-radius:20px;width:100%;max-width:600px;max-height:90vh;overflow-y:auto;position:relative;box-shadow:0 24px 80px rgba(44,26,14,.25);}
.modal-head{display:flex;align-items:center;justify-content:space-between;padding:20px 24px 16px;border-bottom:1px solid var(--smoke);}
.modal-head h3{font-size:1rem;font-weight:800;color:var(--earth);}
.modal-close{width:32px;height:32px;background:var(--fog);border-radius:8px;display:flex;align-items:center;justify-content:center;color:var(--ash);font-size:13px;cursor:pointer;transition:background .2s;}
.modal-close:hover{background:var(--husk);color:var(--earth);}
.modal-body{padding:24px;}

/* MAP */
#addressMap{width:100%;height:280px;border-radius:12px;border:1.5px solid var(--smoke);margin-top:6px;}
.map-controls{display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;}
.map-controls input{flex:1;min-width:160px;}
.btn-map{display:inline-flex;align-items:center;gap:5px;padding:9px 14px;font-size:12.5px;font-weight:700;border-radius:9px;cursor:pointer;border:none;transition:background .2s;}
.btn-map-search{background:var(--earth);color:var(--rice);}
.btn-map-search:hover{background:var(--bark);}
.btn-map-locate{background:rgba(61,107,53,.1);color:var(--leaf);border:1.5px solid rgba(61,107,53,.2);}
.btn-map-locate:hover{background:rgba(61,107,53,.18);}
.map-hint{font-size:11.5px;color:var(--ash);margin-top:6px;display:block;}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
.field{display:flex;flex-direction:column;gap:5px;}
.field.full-row{grid-column:1/-1;}
.field label{font-size:11px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:var(--ash);}
.field input,.field select{padding:10px 14px;border:1.5px solid var(--smoke);border-radius:10px;font-family:var(--ff);font-size:13.5px;font-weight:500;color:var(--earth);background:var(--fog);transition:border-color .2s,box-shadow .2s;outline:none;}
.field input:focus,.field select:focus{border-color:var(--grain);box-shadow:0 0 0 3px rgba(184,137,42,.12);}
.checkbox-row{display:flex;align-items:center;gap:10px;padding:4px 0;}
.checkbox-row input[type=checkbox]{width:18px;height:18px;accent-color:var(--grain);cursor:pointer;}
.checkbox-row label{font-size:13px;font-weight:600;color:var(--char);cursor:pointer;margin:0;}
.form-btns{display:flex;gap:10px;grid-column:1/-1;margin-top:4px;}
.btn-save-addr{display:inline-flex;align-items:center;gap:6px;padding:10px 20px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;border-radius:10px;border:none;cursor:pointer;transition:background .2s,transform .15s;flex:1;justify-content:center;}
.btn-save-addr:hover{background:var(--bark);transform:translateY(-1px);}
.btn-cancel-form{display:inline-flex;align-items:center;gap:6px;padding:10px 20px;background:var(--fog);color:var(--char);font-size:13px;font-weight:700;border-radius:10px;border:1.5px solid var(--smoke);cursor:pointer;transition:background .2s;}
.btn-cancel-form:hover{background:var(--husk);}

@media(max-width:1024px){.page-layout{grid-template-columns:1fr;}.sidebar{position:static;}}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav{display:none;}
  .hero-stats{display:none;}
  .page-body{padding:20px 0 72px;}
  .form-grid{grid-template-columns:1fr;}
}
</style>
</head>
<body>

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
          <div class="hstat-num"><?=$orderCount?></div>
          <div class="hstat-lbl">Total Orders</div>
        </div>
        <div class="hstat-div"></div>
        <div class="hstat">
          <div class="hstat-num"><?=$addressCount?></div>
          <div class="hstat-lbl">Addresses</div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <a href="/account/profile.php">My Account</a>
      <span class="breadcrumb-sep">›</span>
      <span class="breadcrumb-cur">Addresses</span>
    </div>
  </div>
</div>

<div class="page-body">
  <div class="wrap">
    <div class="page-layout">

      <aside class="sidebar">
        <div class="sidebar-section">My Account</div>
        <a href="/account/profile.php"       class="sidebar-link"><i class="fa fa-box-open"></i> Orders</a>
        <a href="/account/order_history.php" class="sidebar-link"><i class="fa fa-history"></i> Order History</a>
        <a href="/account/personal.php"      class="sidebar-link"><i class="fa fa-user"></i> Personal Data</a>
        <a href="/account/password.php"      class="sidebar-link"><i class="fa fa-lock"></i> Change Password</a>
        <a href="/account/address.php"       class="sidebar-link active"><i class="fa fa-home"></i> Addresses</a>
        <div class="sidebar-divider"></div>
        <a href="/auth/logout.php" class="sidebar-logout"><i class="fa fa-sign-out-alt"></i> Sign Out</a>
      </aside>

      <main>
        <div class="content-card">

          <div class="section-head">
            <div class="section-head-left">
              <h2>Shipping Addresses</h2>
              <p>Manage your saved delivery locations.</p>
            </div>
            <button class="btn-add" id="addAddressBtn"><i class="fa fa-plus"></i> Add Address</button>
          </div>

          <div class="addresses-wrap" id="addressesList">
            <div class="empty-state">
              <span class="ei">📍</span>
              <h4>Loading addresses…</h4>
            </div>
          </div>

        </div>
      </main>
    </div>
  </div>
</div>

<!-- ADDRESS MODAL -->
<div class="modal-overlay" id="addressModal">
  <div class="modal-box">
    <div class="modal-head">
      <h3 id="modalTitle">Add New Address</h3>
      <button class="modal-close" id="closeModal"><i class="fa fa-times"></i></button>
    </div>
    <div class="modal-body">
      <form id="addressForm">
        <input type="hidden" id="addressIdHidden" name="addressIdHidden">
        <div class="form-grid">
          <div class="field full-row">
            <label>Address Label</label>
            <input type="text" id="addressName" name="addressName" placeholder="e.g., Home, Office" required>
          </div>
          <div class="field full-row">
            <label>Street / House No.</label>
            <input type="text" id="addressLine" name="addressLine" placeholder="Unit/House No., Building, Street" required>
          </div>
          <div class="field">
            <label>City / Municipality</label>
            <input type="text" id="addressCity" name="addressCity" placeholder="e.g., Quezon City" required>
          </div>
          <div class="field">
            <label>Province / Region</label>
            <input type="text" id="addressProvince" name="addressProvince" placeholder="e.g., Metro Manila" required>
          </div>
          <div class="field full-row">
            <label>Pin Location</label>
            <div id="addressMap"></div>
            <div class="map-controls">
              <input type="text" id="mapSearchInput" placeholder="Search for a place or barangay">
              <button type="button" class="btn-map btn-map-search" id="mapSearchBtn"><i class="fa fa-search"></i> Search</button>
              <button type="button" class="btn-map btn-map-locate" id="mapLocateBtn"><i class="fa fa-location-arrow"></i> My Location</button>
            </div>
            <small class="map-hint"><i class="fa fa-info-circle" style="color:var(--grain)"></i> Tap the map or drag the pin to set your exact location.</small>
          </div>
          <input type="hidden" id="addressLatitude"  name="addressLatitude">
          <input type="hidden" id="addressLongitude" name="addressLongitude">
          <div class="field full-row">
            <div class="checkbox-row">
              <input type="checkbox" id="addressDefault" name="addressDefault">
              <label for="addressDefault">Set as default shipping address</label>
            </div>
          </div>
          <div class="form-btns">
            <button type="submit" class="btn-save-addr"><i class="fa fa-check-circle"></i> Save Address</button>
            <button type="button" class="btn-cancel-form" id="cancelModalBtn"><i class="fa fa-times"></i> Cancel</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
const addressesList  = document.getElementById('addressesList');
const addressModal   = document.getElementById('addressModal');
const addAddressBtn  = document.getElementById('addAddressBtn');
const closeModal     = document.getElementById('closeModal');
const cancelModalBtn = document.getElementById('cancelModalBtn');
const addressForm    = document.getElementById('addressForm');
const modalTitle     = document.getElementById('modalTitle');
const latInput       = document.getElementById('addressLatitude');
const lngInput       = document.getElementById('addressLongitude');
const mapSearchInput = document.getElementById('mapSearchInput');
const mapSearchBtn   = document.getElementById('mapSearchBtn');
const mapLocateBtn   = document.getElementById('mapLocateBtn');

const defaultLat = 14.599512;
const defaultLng = 120.984219;
let addressMap    = null;
let addressMarker = null;
let editAddressId = null;
let addresses     = [];

function openModal() { addressModal.classList.add('open'); document.body.style.overflow = 'hidden'; }
function closeModalFn() { addressModal.classList.remove('open'); document.body.style.overflow = ''; }

function fetchAddresses() {
  fetch('/account/address_handler.php', { method:'POST', body: new URLSearchParams({ action:'fetch' }) })
    .then(r => r.json()).then(data => { addresses = data; renderAddresses(); })
    .catch(() => { addresses = []; renderAddresses(); });
}

function renderAddresses() {
  if (!addresses || addresses.length === 0) {
    addressesList.innerHTML = `
      <div class="empty-state">
        <span class="ei">📍</span>
        <h4>No addresses saved</h4>
        <p>Add a shipping address to make checkout faster.</p>
      </div>`;
    return;
  }
  addressesList.innerHTML = '';
  addresses.forEach(addr => {
    const isDefault = addr.is_default == 1;
    const hasCoords = addr.latitude && addr.longitude;
    const card = document.createElement('div');
    card.className = 'addr-card' + (isDefault ? ' is-default' : '');
    card.innerHTML = `
      <div class="addr-card-head">
        <div class="addr-label"><i class="fa fa-map-marker-alt"></i>${addr.label}</div>
        ${isDefault ? '<span class="default-badge"><i class="fa fa-star"></i> Default</span>' : ''}
      </div>
      <div class="addr-body">
        <div class="addr-line">${addr.address_line}</div>
        <div class="addr-meta">${addr.city}, ${addr.province}</div>
        ${hasCoords ? `<div class="addr-coords"><i class="fa fa-map-pin"></i>${parseFloat(addr.latitude).toFixed(5)}, ${parseFloat(addr.longitude).toFixed(5)} · <a href="https://www.openstreetmap.org/?mlat=${addr.latitude}&mlon=${addr.longitude}#map=18/${addr.latitude}/${addr.longitude}" target="_blank">View on map</a></div>` : ''}
      </div>
      <div class="addr-actions">
        <button class="btn-addr btn-edit-addr" data-id="${addr.id}"><i class="fa fa-pen"></i> Edit</button>
        <button class="btn-addr btn-delete-addr" data-id="${addr.id}"><i class="fa fa-trash-alt"></i> Delete</button>
        ${!isDefault ? `<button class="btn-addr btn-setdefault" data-id="${addr.id}"><i class="fa fa-star"></i> Set Default</button>` : ''}
      </div>`;
    addressesList.appendChild(card);
  });

  document.querySelectorAll('.btn-edit-addr').forEach(b => b.addEventListener('click', () => openAddressModal(b.dataset.id)));
  document.querySelectorAll('.btn-delete-addr').forEach(b => b.addEventListener('click', () => deleteAddress(b.dataset.id)));
  document.querySelectorAll('.btn-setdefault').forEach(b => b.addEventListener('click', () => setDefault(b.dataset.id)));
}

function initMap(lat = defaultLat, lng = defaultLng) {
  if (!addressMap) {
    addressMap = L.map('addressMap', { zoomControl:true, attributionControl:false });
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom:19 }).addTo(addressMap);
    addressMap.on('click', e => dropMarker(e.latlng.lat, e.latlng.lng, true));
  }
  dropMarker(lat, lng, false);
  addressMap.setView([lat, lng], 17);
  setTimeout(() => addressMap.invalidateSize(), 300);
}

function dropMarker(lat, lng, center) {
  if (!addressMarker) {
    addressMarker = L.marker([lat, lng], { draggable:true }).addTo(addressMap);
    addressMarker.on('dragend', e => { const c = e.target.getLatLng(); updateCoords(c.lat, c.lng); });
  } else {
    addressMarker.setLatLng([lat, lng]);
  }
  updateCoords(lat, lng);
  if (center) addressMap.panTo([lat, lng]);
}

function updateCoords(lat, lng) {
  latInput.value = lat.toFixed(6);
  lngInput.value = lng.toFixed(6);
  fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat.toFixed(6)}&lon=${lng.toFixed(6)}&zoom=18&addressdetails=1`, { headers:{'Accept-Language':'en'} })
    .then(r => r.json()).then(data => {
      if (!data?.address) return;
      const a = data.address;
      const street = [a.house_number, a.road, a.neighbourhood, a.suburb].filter(Boolean).join(', ');
      if (street) addressForm.addressLine.value = street;
      for (const k of ['city','town','municipality','city_district','village','suburb']) { if (a[k]) { addressForm.addressCity.value = a[k]; break; } }
      for (const k of ['state','province','region','state_district']) { if (a[k]) { addressForm.addressProvince.value = a[k]; break; } }
    }).catch(() => {});
}

async function searchLocation(q) {
  if (!q) return;
  const res = await fetch(`https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=ph&q=${encodeURIComponent(q)}`, { headers:{'Accept-Language':'en'} });
  const data = await res.json();
  if (data?.length) { initMap(parseFloat(data[0].lat), parseFloat(data[0].lon)); }
  else alert('No location found. Try a more specific search.');
}

mapSearchBtn.addEventListener('click', () => searchLocation(mapSearchInput.value.trim()));
mapSearchInput.addEventListener('keyup', e => { if (e.key === 'Enter') { e.preventDefault(); searchLocation(mapSearchInput.value.trim()); } });
mapLocateBtn.addEventListener('click', () => {
  if (!navigator.geolocation) { alert('Geolocation not supported.'); return; }
  navigator.geolocation.getCurrentPosition(p => initMap(p.coords.latitude, p.coords.longitude), () => alert('Unable to access location.'), { enableHighAccuracy:true });
});

function openAddressModal(id = null) {
  editAddressId = id;
  addressForm.addressIdHidden.value = id || '';
  let lat = defaultLat, lng = defaultLng;

  if (id) {
    modalTitle.textContent = 'Edit Address';
    const addr = addresses.find(a => a.id == id);
    addressForm.addressName.value    = addr.label;
    addressForm.addressLine.value    = addr.address_line;
    addressForm.addressCity.value    = addr.city;
    addressForm.addressProvince.value= addr.province;
    addressForm.addressDefault.checked = addr.is_default == 1;
    if (addr.latitude && addr.longitude) { lat = parseFloat(addr.latitude); lng = parseFloat(addr.longitude); }
  } else {
    modalTitle.textContent = 'Add New Address';
    addressForm.reset();
    latInput.value = ''; lngInput.value = '';
  }
  mapSearchInput.value = '';
  openModal();
  setTimeout(() => { initMap(lat, lng); if (!latInput.value) updateCoords(lat, lng); }, 250);
}

addAddressBtn.addEventListener('click',  () => openAddressModal());
closeModal.addEventListener('click',     closeModalFn);
cancelModalBtn.addEventListener('click', closeModalFn);
addressModal.addEventListener('click', e => { if (e.target === addressModal) closeModalFn(); });

addressForm.addEventListener('submit', e => {
  e.preventDefault();
  if (!latInput.value || !lngInput.value) { alert('Please pin your location on the map.'); return; }
  const fd = new FormData(addressForm);
  fd.append('action', editAddressId ? 'update' : 'add');
  fetch('/account/address_handler.php', { method:'POST', body:fd })
    .then(r => r.json()).then(res => {
      if (res.success) { closeModalFn(); fetchAddresses(); }
      else alert('Error: ' + res.message);
    });
});

function deleteAddress(id) {
  if (!confirm('Delete this address?')) return;
  fetch('/account/address_handler.php', { method:'POST', body: new URLSearchParams({ action:'delete', id }) })
    .then(r => r.json()).then(() => fetchAddresses());
}

function setDefault(id) {
  fetch('/account/address_handler.php', { method:'POST', body: new URLSearchParams({ action:'set_default', id }) })
    .then(r => r.json()).then(() => fetchAddresses());
}

fetchAddresses();
</script>
</body>
</html>