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
    'first_name' => '',
    'last_name'  => '',
    'email'      => $email,
    'phone'      => '',
    'birthday'   => '',
    'gender'     => '',
    'province'   => '',
    'city'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name  = trim($_POST['last_name']  ?? '');
    $phone      = trim($_POST['phone']      ?? '');
    $birthday   = trim($_POST['birthday']   ?? '');
    $gender     = trim($_POST['gender']     ?? '');
    $province   = trim($_POST['province']   ?? '');
    $city       = trim($_POST['city']       ?? '');

    if (empty($email)) die("No user email found in session.");

    $validationError = '';
    if ($first_name === '' || mb_strlen($first_name) > 100) {
        $validationError = 'First name is required and must be under 100 characters.';
    } elseif ($last_name === '' || mb_strlen($last_name) > 100) {
        $validationError = 'Last name is required and must be under 100 characters.';
    } elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        $validationError = 'Enter a valid phone number (7-20 digits, may include +, -, spaces, parentheses).';
    } elseif (!DateTime::createFromFormat('Y-m-d', $birthday) || DateTime::createFromFormat('Y-m-d', $birthday) >= new DateTime()) {
        $validationError = 'Enter a valid birthday in the past.';
    } elseif (!in_array($gender, ['male', 'female', 'prefer-not-to-say'], true)) {
        $validationError = 'Please select a valid gender option.';
    } elseif ($province === '' || mb_strlen($province) > 100) {
        $validationError = 'Province is required and must be under 100 characters.';
    } elseif ($city === '' || mb_strlen($city) > 100) {
        $validationError = 'City is required and must be under 100 characters.';
    }

    if ($validationError !== '') {
        $success_message = $validationError;
    } else {
        $stmt = $conn->prepare("UPDATE users SET first_name=?, last_name=?, phone=?, birthday=?, gender=?, province=?, city=? WHERE email=?");
        $stmt->bind_param("ssssssss", $first_name, $last_name, $phone, $birthday, $gender, $province, $city, $email);

        if ($stmt->execute()) {
            $_SESSION['first_name'] = $first_name;
            $_SESSION['last_name']  = $last_name;
            $_SESSION['phone']      = $phone;
            $_SESSION['birthday']   = $birthday;
            $_SESSION['gender']     = strtolower($gender);
            $_SESSION['province']   = $province;
            $_SESSION['city']       = $city;
            $success_message = "Profile updated successfully!";
            log_activity($conn, 'profile_update', (string) $userId, "Updated name/phone/birthday/gender/province/city");
        } else {
            $success_message = "Update failed. Please try again.";
        }
        $stmt->close();
    }
}

if ($email) {
    $stmt = $conn->prepare("SELECT first_name, last_name, phone, birthday, gender, province, city FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->bind_result($fn, $ln, $ph, $bd, $gn, $pv, $ct);
    if ($stmt->fetch()) {
        $customer['first_name'] = $fn;
        $customer['last_name']  = $ln;
        $customer['phone']      = $ph;
        $customer['birthday']   = $bd;
        $customer['gender']     = strtolower($gn);
        $customer['province']   = $pv;
        $customer['city']       = $ct;
    }
    $stmt->close();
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
<title>Personal Data — Bigasify</title>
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

/* ── SIDEBAR ── */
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

/* ── CONTENT CARD ── */
.content-card{background:var(--white);border:1px solid rgba(180,140,80,.1);border-radius:20px;overflow:hidden;}

/* ── SECTION HEADER ── */
.section-head{display:flex;align-items:center;justify-content:space-between;padding:20px 24px 16px;border-bottom:1px solid var(--smoke);}
.section-head-left h2{font-size:1.05rem;font-weight:800;color:var(--earth);margin-bottom:2px;}
.section-head-left p{font-size:12px;color:var(--ash);}

/* ── ALERTS ── */
.alert{display:flex;align-items:center;gap:10px;padding:14px 20px;border-radius:12px;font-size:13px;font-weight:500;margin:20px 24px 0;}
.alert-success{background:rgba(61,107,53,.08);color:var(--moss);border:1px solid rgba(61,107,53,.2);}
.alert-success i{color:var(--leaf);}

/* ── DATA DISPLAY (read mode) ── */
.data-display{display:grid;grid-template-columns:1fr 1fr;gap:0;padding:8px 0;}
.data-group{padding:14px 24px;border-bottom:1px solid var(--smoke);}
.data-group.full-width{grid-column:1/-1;}
.data-group:last-child,.data-group:nth-last-child(2):not(.full-width){border-bottom:none;}
.data-label{font-size:10.5px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:var(--ash);margin-bottom:4px;}
.data-value{font-size:14px;font-weight:600;color:var(--earth);}
.data-value.empty{color:var(--straw);font-style:italic;font-weight:400;}

/* ── EDIT FORM ── */
.edit-form{display:none;padding:20px 24px;display:none;}
.edit-form.open{display:block;}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
.field{display:flex;flex-direction:column;gap:6px;}
.field.full-row{grid-column:1/-1;}
.field label{font-size:11.5px;font-weight:700;letter-spacing:.8px;text-transform:uppercase;color:var(--ash);}
.field input,.field select{padding:10px 14px;border:1.5px solid var(--smoke);border-radius:10px;font-family:var(--ff);font-size:13.5px;font-weight:500;color:var(--earth);background:var(--fog);transition:border-color .2s,box-shadow .2s;outline:none;}
.field input:focus,.field select:focus{border-color:var(--grain);box-shadow:0 0 0 3px rgba(184,137,42,.12);}
.field input[readonly]{background:var(--smoke);color:var(--ash);cursor:not-allowed;}
.form-actions-row{display:flex;gap:10px;margin-top:20px;grid-column:1/-1;}
.btn-save{display:inline-flex;align-items:center;gap:7px;padding:10px 20px;background:var(--earth);color:var(--rice);font-size:13px;font-weight:700;border-radius:10px;transition:background .2s,transform .15s,box-shadow .2s;border:none;cursor:pointer;}
.btn-save:hover{background:var(--bark);transform:translateY(-1px);box-shadow:0 4px 12px rgba(44,26,14,.2);}
.btn-cancel{display:inline-flex;align-items:center;gap:7px;padding:10px 20px;background:var(--fog);color:var(--char);font-size:13px;font-weight:700;border-radius:10px;border:1.5px solid var(--smoke);transition:background .2s;cursor:pointer;}
.btn-cancel:hover{background:var(--husk);}

/* ── EDIT BUTTON ── */
.btn-edit{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:rgba(184,137,42,.1);color:var(--bark);font-size:12.5px;font-weight:700;border-radius:10px;border:1.5px solid rgba(184,137,42,.25);transition:background .2s;cursor:pointer;}
.btn-edit:hover{background:rgba(184,137,42,.18);}

@media(max-width:1024px){.page-layout{grid-template-columns:1fr;}.sidebar{position:static;}}
@media(max-width:640px){
  .wrap{padding:0 20px;}
  .main-nav{display:none;}
  .hero-stats{display:none;}
  .page-body{padding:20px 0 72px;}
  .form-grid{grid-template-columns:1fr;}
  .data-display{grid-template-columns:1fr;}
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

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
  <div class="wrap">
    <div class="breadcrumb-inner">
      <a href="/index.php">Home</a>
      <span class="breadcrumb-sep">›</span>
      <a href="/account/profile.php">My Account</a>
      <span class="breadcrumb-sep">›</span>
      <span class="breadcrumb-cur">Personal Data</span>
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
        <a href="/account/profile.php"       class="sidebar-link"><i class="fa fa-box-open"></i> Orders</a>
        <a href="/account/order_history.php" class="sidebar-link"><i class="fa fa-history"></i> Order History</a>
        <a href="/account/personal.php"      class="sidebar-link active"><i class="fa fa-user"></i> Personal Data</a>
        <a href="/account/password.php"      class="sidebar-link"><i class="fa fa-lock"></i> Change Password</a>
        <a href="/account/address.php"       class="sidebar-link"><i class="fa fa-home"></i> Addresses</a>
        <div class="sidebar-divider"></div>
        <a href="/auth/logout.php" class="sidebar-logout"><i class="fa fa-sign-out-alt"></i> Sign Out</a>
      </aside>

      <!-- MAIN -->
      <main>
        <div class="content-card">

          <div class="section-head">
            <div class="section-head-left">
              <h2>Personal Data</h2>
              <p>Manage your personal information and preferences.</p>
            </div>
            <button class="btn-edit" id="editBtn"><i class="fa fa-pen"></i> Edit Profile</button>
          </div>

          <?php if (isset($success_message)): ?>
          <div class="alert alert-success"><i class="fa fa-check-circle"></i> <?=$success_message?></div>
          <?php endif; ?>

          <!-- READ VIEW -->
          <div class="data-display" id="dataDisplay">
            <div class="data-group">
              <div class="data-label">First Name</div>
              <div class="data-value <?=!$customer['first_name']?'empty':''?>"><?=htmlspecialchars($customer['first_name']?:'Not set')?></div>
            </div>
            <div class="data-group">
              <div class="data-label">Last Name</div>
              <div class="data-value <?=!$customer['last_name']?'empty':''?>"><?=htmlspecialchars($customer['last_name']?:'Not set')?></div>
            </div>
            <div class="data-group full-width">
              <div class="data-label">Email Address</div>
              <div class="data-value"><?=htmlspecialchars($customer['email'])?></div>
            </div>
            <div class="data-group">
              <div class="data-label">Phone Number</div>
              <div class="data-value <?=!$customer['phone']?'empty':''?>"><?=htmlspecialchars($customer['phone']?:'Not set')?></div>
            </div>
            <div class="data-group">
              <div class="data-label">Birthday</div>
              <div class="data-value <?=!$customer['birthday']?'empty':''?>"><?=$customer['birthday']?date('F j, Y',strtotime($customer['birthday'])):'Not set'?></div>
            </div>
            <div class="data-group">
              <div class="data-label">Gender</div>
              <div class="data-value <?=!$customer['gender']?'empty':''?>"><?=ucfirst(str_replace('-',' ',$customer['gender']?:'Not set'))?></div>
            </div>
            <div class="data-group">
              <div class="data-label">Province</div>
              <div class="data-value <?=!$customer['province']?'empty':''?>"><?=htmlspecialchars($customer['province']?:'Not set')?></div>
            </div>
            <div class="data-group">
              <div class="data-label">City</div>
              <div class="data-value <?=!$customer['city']?'empty':''?>"><?=htmlspecialchars($customer['city']?:'Not set')?></div>
            </div>
          </div>

          <!-- EDIT FORM -->
          <div class="edit-form" id="editForm">
            <form method="POST" action="">
              <div class="form-grid">
                <div class="field">
                  <label for="first_name">First Name</label>
                  <input type="text" id="first_name" name="first_name" value="<?=htmlspecialchars($customer['first_name'])?>" required>
                </div>
                <div class="field">
                  <label for="last_name">Last Name</label>
                  <input type="text" id="last_name" name="last_name" value="<?=htmlspecialchars($customer['last_name'])?>" required>
                </div>
                <div class="field full-row">
                  <label for="email">Email Address</label>
                  <input type="email" id="email" value="<?=htmlspecialchars($customer['email'])?>" readonly>
                </div>
                <div class="field">
                  <label for="phone">Phone Number</label>
                  <input type="tel" id="phone" name="phone" value="<?=htmlspecialchars($customer['phone'])?>" placeholder="+63 912 345 6789" required>
                </div>
                <div class="field">
                  <label for="birthday">Birthday</label>
                  <input type="date" id="birthday" name="birthday" value="<?=htmlspecialchars($customer['birthday'])?>" required>
                </div>
                <div class="field">
                  <label for="gender">Gender</label>
                  <select id="gender" name="gender" required>
                    <option value="male"             <?=$customer['gender']==='male'?'selected':''?>>Male</option>
                    <option value="female"           <?=$customer['gender']==='female'?'selected':''?>>Female</option>
                    <option value="prefer-not-to-say"<?=$customer['gender']==='prefer-not-to-say'?'selected':''?>>Prefer not to say</option>
                  </select>
                </div>
                <div class="field">
                  <label for="province">Province</label>
                  <input type="text" id="province" name="province" value="<?=htmlspecialchars($customer['province'])?>" placeholder="e.g., Metro Manila" required>
                </div>
                <div class="field">
                  <label for="city">City</label>
                  <input type="text" id="city" name="city" value="<?=htmlspecialchars($customer['city'])?>" placeholder="e.g., Quezon City" required>
                </div>
                <div class="form-actions-row">
                  <button type="submit" class="btn-save"><i class="fa fa-save"></i> Save Changes</button>
                  <button type="button" class="btn-cancel" id="cancelBtn"><i class="fa fa-times"></i> Cancel</button>
                </div>
              </div>
            </form>
          </div>

        </div>
      </main>
    </div>
  </div>
</div>

<script>
const editBtn    = document.getElementById('editBtn');
const cancelBtn  = document.getElementById('cancelBtn');
const dataDisplay = document.getElementById('dataDisplay');
const editForm   = document.getElementById('editForm');

editBtn.addEventListener('click', () => {
  dataDisplay.style.display = 'none';
  editForm.style.display = 'block';
  editBtn.style.display = 'none';
});
cancelBtn.addEventListener('click', () => {
  dataDisplay.style.display = 'grid';
  editForm.style.display = 'none';
  editBtn.style.display = 'inline-flex';
});
</script>
</body>
</html>