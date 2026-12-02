<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_helpers.php';

$email = $_SESSION['pending_signup_email'] ?? '';
if ($email === '') {
    header('Location: /auth/signup.php');
    exit;
}

$error  = '';
$resent = isset($_GET['resent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code   = trim($_POST['otp'] ?? '');
    $result = verify_signup_otp($conn, $email, $code);

    if ($result['success']) {
        unset($_SESSION['pending_signup_email']);
        $conn->close();
        header('Location: /auth/login.php?verified=1');
        exit;
    }
    $error = $result['message'];
}

$conn->close();
$maskedEmail = mask_email($email);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1.0"/>
  <title>Verify Your Email — Bigasify</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;1,600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --rice: #f9f3e8; --husk: #efe5cf; --straw: #d4b483;
      --grain: #b8892a; --bark: #7a4f1e; --earth: #2c1a0e;
      --fog: #f5f0e8; --smoke: #ede5d8; --ash: #7a6a58;
      --char: #4a3828; --white: #ffffff;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'DM Sans', sans-serif; background: var(--rice); color: var(--earth);
      display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px;
    }
    .card {
      max-width: 440px; width: 100%; background: var(--white); border-radius: 20px;
      box-shadow: 0 20px 60px rgba(44,26,14,.12); padding: 36px; text-align: center;
    }
    .icon-circle {
      width: 72px; height: 72px; border-radius: 50%; background: rgba(184,137,42,.12);
      display: flex; align-items: center; justify-content: center;
      margin: 0 auto 20px; font-size: 32px;
    }
    h1 { font-family: 'Playfair Display', serif; font-size: 1.7rem; font-weight: 800; margin-bottom: 10px; }
    p { font-size: 14px; color: var(--ash); line-height: 1.6; }
    .sub { margin-bottom: 22px; }
    .sub b { color: var(--char); }
    .otp-input {
      width: 100%; padding: 16px; margin-bottom: 14px;
      border: 1.5px solid var(--smoke); border-radius: 12px;
      font-family: 'DM Sans', sans-serif; font-size: 22px; font-weight: 700;
      letter-spacing: 10px; text-align: center; color: var(--earth);
      background: var(--fog); outline: none;
    }
    .otp-input:focus { border-color: var(--grain); background: var(--white); box-shadow: 0 0 0 3px rgba(184,137,42,.1); }
    .btn-primary {
      display: block; width: 100%; padding: 14px; border: none; border-radius: 12px;
      background: linear-gradient(135deg, var(--grain) 0%, var(--bark) 100%);
      color: #fff; font-family: 'DM Sans', sans-serif; font-weight: 700; font-size: 14.5px;
      cursor: pointer; box-shadow: 0 8px 20px rgba(122,79,30,.3); margin-bottom: 12px;
    }
    .btn-guest {
      display: block; width: 100%; padding: 13px; background: transparent; color: var(--ash);
      border: 1.5px dashed var(--smoke); border-radius: 12px;
      font-family: 'DM Sans', sans-serif; font-size: 13px; font-weight: 600; cursor: pointer;
    }
    .btn-guest:hover { border-color: var(--grain); color: var(--grain); }
    .error-msg, .notice-msg {
      font-size: 13px; font-weight: 500; padding: 12px 16px; border-radius: 10px;
      margin-bottom: 18px; text-align: left;
    }
    .error-msg { background: #fdf0f0; border: 1px solid #f5c6c6; color: #c0392b; }
    .notice-msg { background: #eefbf1; border: 1px solid #bdeecb; color: #1e8449; }
  </style>
</head>
<body>
  <div class="card">
    <div class="icon-circle">✉️</div>
    <h1>Verify Your Email</h1>
    <p class="sub">We've sent a 6-digit code to <b><?= htmlspecialchars($maskedEmail) ?></b>. Enter it below to finish creating your account.</p>

    <?php if ($resent): ?>
      <div class="notice-msg">A new code has been sent, if that signup is still pending.</div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="error-msg"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <input class="otp-input" type="text" name="otp" inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="------" required autofocus>
      <button class="btn-primary" type="submit">Verify &amp; Create Account</button>
    </form>
    <form method="POST" action="/auth/resend_signup_otp.php">
      <button class="btn-guest" type="submit">Resend code</button>
    </form>
  </div>
</body>
</html>
