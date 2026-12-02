<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']) {
    header("Location: /auth/login.php");
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/activity_log.php';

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

$error_message   = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current_password     = $_POST['current_password']     ?? '';
    $new_password         = $_POST['new_password']         ?? '';
    $confirm_new_password = $_POST['confirm_new_password'] ?? '';

    if (empty($current_password) || empty($new_password) || empty($confirm_new_password)) {
        $error_message = "All fields are required.";
    } elseif ($new_password !== $confirm_new_password) {
        $error_message = "New passwords do not match.";
    } elseif (strlen($new_password) < 8) {
        $error_message = "New password must be at least 8 characters long.";
    } elseif (!preg_match('/[A-Z]/', $new_password) || !preg_match('/[a-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
        $error_message = "Password must include uppercase, lowercase, and numbers.";
    } else {
        $stmt = $conn->prepare("SELECT password FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->bind_result($stored_password);
        $stmt->fetch();
        $stmt->close();

        if (password_verify($current_password, $stored_password)) {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
            $stmt->bind_param("ss", $hashed, $email);
            $passwordChanged = $stmt->execute();
            $success_message = $passwordChanged ? "Password changed successfully!" : "Failed to update password. Please try again.";
            $stmt->close();
            if ($passwordChanged) {
                log_activity($conn, 'password_change', (string) $userId);
            }
        } else {
            $error_message = "Current password is incorrect.";
        }
    }
}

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
<title>Change Password — Bigasify</title>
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

/* CONTENT */
.content-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;}
.section-head{padding:20px 24px 16px;border-bottom:1px solid var(--smoke);}
.section-head h2{font-size:1.05rem;font-weight:800;color:var(--earth);margin-bottom:2px;}
.section-head p{font-size:12px;color:var(--ash);}

/* ALERTS */
.alert{display:flex;align-items:center;gap:10px;padding:14px 20px;border-radius:12px;font-size:13px;font-weight:500;margin:20px 24px;}
.alert-success{background:rgba(61,107,53,.08);color:var(--moss);border:1px solid rgba(61,107,53,.2);}
.alert-error{background:rgba(200,40,40,.07);color:#9b1c1c;border:1px solid rgba(200,40,40,.18);}

/* FORM */
.form-body{padding:24px;}
.info-note{display:flex;align-items:flex-start;gap:10px;background:var(--fog);border:1px solid var(--smoke);border-radius:12px;padding:14px 16px;font-size:12.5px;color:var(--ash);margin-bottom:24px;line-height:1.55;}
.info-note i{color:var(--grain);margin-top:2px;flex-shrink:0;}
.form-grid{display:grid;grid-template-columns:1fr;gap:16px;}
.field{display:flex;flex-direction:column;gap:6px;}
.field label{font-size:11.5px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:var(--ash);}
.pw-wrap{position:relative;}
.pw-wrap input{width:100%;padding:10px 44px 10px 14px;border:1.5px solid var(--smoke);border-radius:10px;font-family:var(--ff);font-size:13.5px;font-weight:500;color:var(--earth);background:var(--fog);transition:border-color .2s,box-shadow .2s;outline:none;}
.pw-wrap input:focus{border-color:var(--grain);box-shadow:0 0 0 3px rgba(184,137,42,.12);}
.pw-toggle{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--ash);font-size:13px;padding:4px;}
.pw-toggle:hover{color:var(--grain);}

/* STRENGTH METER */
.strength-bar{display:flex;gap:4px;margin-top:6px;}
.strength-seg{height:4px;border-radius:4px;flex:1;background:var(--smoke);transition:background .3s;}
.strength-label{font-size:11px;font-weight:600;color:var(--ash);margin-top:4px;}

.btn-save{display:inline-flex;align-items:center;gap:7px;padding:11px 24px;background:var(--earth);color:var(--rice);font-size:13.5px;font-weight:700;border-radius:10px;border:none;cursor:pointer;transition:background .2s,transform .15s,box-shadow .2s;width:100%;justify-content:center;margin-top:8px;}
.btn-save:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 4px 14px rgba(44,26,14,.2);}

@media(max-width:1024px){.page-layout{grid-template-columns:1fr;}.sidebar{position:static;}}
@media(max-width:640px){.wrap{padding:0 20px;}.main-nav{display:none;}.hero-stats{display:none;}.page-body{padding:20px 0 72px;}}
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
      <span class="breadcrumb-cur">Change Password</span>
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
        <a href="/account/password.php"      class="sidebar-link active"><i class="fa fa-lock"></i> Change Password</a>
        <a href="/account/address.php"       class="sidebar-link"><i class="fa fa-home"></i> Addresses</a>
        <div class="sidebar-divider"></div>
        <a href="/auth/logout.php" class="sidebar-logout"><i class="fa fa-sign-out-alt"></i> Sign Out</a>
      </aside>

      <main>
        <div class="content-card">

          <div class="section-head">
            <h2>Change Password</h2>
            <p>Update your account password to keep things secure.</p>
          </div>

          <?php if ($error_message): ?>
          <div class="alert alert-error"><i class="fa fa-exclamation-circle"></i> <?=$error_message?></div>
          <?php endif; ?>
          <?php if ($success_message): ?>
          <div class="alert alert-success"><i class="fa fa-check-circle"></i> <?=$success_message?></div>
          <?php endif; ?>

          <div class="form-body">
            <div class="info-note">
              <i class="fa fa-shield-alt"></i>
              <span>Your password must be at least 8 characters and include uppercase letters, lowercase letters, and numbers.</span>
            </div>

            <form method="POST" action="" class="form-grid">
              <div class="field">
                <label>Current Password</label>
                <div class="pw-wrap">
                  <input type="password" name="current_password" id="current_password" placeholder="Enter your current password" required>
                  <button type="button" class="pw-toggle" data-target="current_password"><i class="fa fa-eye"></i></button>
                </div>
              </div>
              <div class="field">
                <label>New Password</label>
                <div class="pw-wrap">
                  <input type="password" name="new_password" id="new_password" placeholder="Enter new password" required>
                  <button type="button" class="pw-toggle" data-target="new_password"><i class="fa fa-eye"></i></button>
                </div>
                <div class="strength-bar">
                  <div class="strength-seg" id="seg1"></div>
                  <div class="strength-seg" id="seg2"></div>
                  <div class="strength-seg" id="seg3"></div>
                  <div class="strength-seg" id="seg4"></div>
                </div>
                <div class="strength-label" id="strengthLabel"></div>
              </div>
              <div class="field">
                <label>Confirm New Password</label>
                <div class="pw-wrap">
                  <input type="password" name="confirm_new_password" id="confirm_new_password" placeholder="Confirm new password" required>
                  <button type="button" class="pw-toggle" data-target="confirm_new_password"><i class="fa fa-eye"></i></button>
                </div>
              </div>
              <button type="submit" class="btn-save"><i class="fa fa-lock"></i> Update Password</button>
            </form>
          </div>

        </div>
      </main>
    </div>
  </div>
</div>

<script>
// Toggle password visibility
document.querySelectorAll('.pw-toggle').forEach(btn => {
  btn.addEventListener('click', () => {
    const input = document.getElementById(btn.dataset.target);
    const icon  = btn.querySelector('i');
    if (input.type === 'password') {
      input.type = 'text';
      icon.className = 'fa fa-eye-slash';
    } else {
      input.type = 'password';
      icon.className = 'fa fa-eye';
    }
  });
});

// Password strength
const newPw = document.getElementById('new_password');
const segs  = [1,2,3,4].map(i => document.getElementById('seg'+i));
const lbl   = document.getElementById('strengthLabel');
const colors = ['#c82828','#e67e22','#f0ad00','#3d6b35'];
const labels = ['Weak','Fair','Good','Strong'];

newPw.addEventListener('input', () => {
  const v = newPw.value;
  let score = 0;
  if (v.length >= 8)               score++;
  if (/[A-Z]/.test(v))             score++;
  if (/[0-9]/.test(v))             score++;
  if (/[^A-Za-z0-9]/.test(v))      score++;

  segs.forEach((s, i) => {
    s.style.background = i < score ? colors[score - 1] : 'var(--smoke)';
  });
  lbl.textContent = v.length ? labels[score - 1] || '' : '';
  lbl.style.color  = score > 0 ? colors[score - 1] : 'var(--ash)';
});
</script>
</body>
</html>