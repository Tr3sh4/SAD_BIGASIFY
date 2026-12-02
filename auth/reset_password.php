<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
require_once __DIR__ . '/../config/db_connect.php';

// 1. Get the token from the URL (GET) or the Form (POST)
$token   = trim($_GET['token'] ?? $_POST['token'] ?? '');
$message = '';
$messageType = '';
$validToken  = false;
$userEmail   = '';

// 2. Validate the token immediately
if (empty($token)) {
    $message     = 'Invalid or missing reset token.';
    $messageType = 'error';
} else {
    // Check if token exists and is not older than 1 hour
    $stmt = $conn->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW()");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows === 0) {
        $message     = 'This reset link is invalid or has expired. Please request a new one.';
        $messageType = 'error';
    } else {
        $row = $res->fetch_assoc();
        $userEmail = $row['email'];
        $validToken = true; // Form will show
    }
    $stmt->close();
}

// 3. Handle the Password Update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validToken) {
    $newPassword = $_POST['password'] ?? '';
    $confirm     = $_POST['confirm']  ?? '';

    if (strlen($newPassword) < 8) {
        $message     = 'Password must be at least 8 characters.';
        $messageType = 'error';
    } elseif ($newPassword !== $confirm) {
        $message     = 'Passwords do not match.';
        $messageType = 'error';
    } else {
        $hashed = password_hash($newPassword, PASSWORD_DEFAULT);

        // Update User Password
        $upd = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
        $upd->bind_param("ss", $hashed, $userEmail);
        
        if ($upd->execute()) {
            // Delete the used token
            $delTok = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
            $delTok->bind_param("s", $userEmail);
            $delTok->execute();
            $delTok->close();
            
            $message     = 'success';
            $messageType = 'success';
            $validToken  = false; // Hide form, show success card
        } else {
            $message     = 'Database error. Please try again.';
            $messageType = 'error';
        }
        $upd->close();
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1.0"/>
  <title>Reset Password — Bigasify</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;1,600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --rice: #f9f3e8; --husk: #efe5cf; --straw: #d4b483;
      --grain: #b8892a; --bark: #7a4f1e; --earth: #2c1a0e;
      --fog: #f5f0e8; --smoke: #ede5d8; --ash: #7a6a58;
      --char: #4a3828; --white: #ffffff;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'DM Sans', sans-serif; background: var(--rice); color: var(--earth); display: flex; min-height: 100vh; overflow: hidden; }
    .auth-wrap { display: flex; width: 100%; }

    .form-panel { flex: 0 0 48%; display: flex; flex-direction: column; justify-content: center; padding: 60px 64px; background: var(--white); position: relative; z-index: 2; animation: slideLeft .7s ease both; }
    @keyframes slideLeft { from { opacity: 0; transform: translateX(-28px); } to { opacity: 1; transform: none; } }

    .brand-row { display: flex; align-items: center; gap: 12px; margin-bottom: 48px; }
    .logo-mark { width: 42px; height: 42px; background: linear-gradient(145deg, var(--grain), var(--bark)); border-radius: 12px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 14px rgba(122,79,30,0.35); }
    .brand-name { font-family: 'Playfair Display', serif; font-size: 1.35rem; font-weight: 800; }

    .form-heading h1 { font-family: 'Playfair Display', serif; font-size: 2.4rem; font-weight: 800; margin-bottom: 8px; }
    .form-heading h1 em { font-style: italic; color: var(--grain); }
    .form-sub { font-size: 14px; color: var(--ash); margin-bottom: 32px; }

    .alert { padding: 13px 16px; border-radius: 10px; margin-bottom: 20px; font-size: 13px; font-weight: 500; }
    .alert-error { background: #fdf0f0; border: 1px solid #f5c6c6; color: #c0392b; }

    .field { margin-bottom: 18px; }
    .field label { display: block; font-size: 12px; font-weight: 600; text-transform: uppercase; margin-bottom: 7px; color: var(--char); }
    .field input { width: 100%; padding: 13px 16px; border: 1.5px solid var(--smoke); border-radius: 12px; background: var(--fog); outline: none; }
    .field input:focus { border-color: var(--grain); background: var(--white); box-shadow: 0 0 0 3px rgba(184,137,42,0.12); }

    .btn-primary { width: 100%; padding: 15px; background: linear-gradient(135deg, var(--grain), var(--bark)); color: #fff; border: none; border-radius: 12px; font-weight: 700; cursor: pointer; box-shadow: 0 8px 24px rgba(122,79,30,0.3); transition: transform 0.2s; }
    .btn-primary:hover { transform: translateY(-2px); opacity: 0.95; }

    .success-card, .invalid-card { text-align: center; }
    .icon-circle { width: 72px; height: 72px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; font-size: 32px; }

    .visual-panel { flex: 1; background: var(--earth); position: relative; display: flex; flex-direction: column; justify-content: flex-end; padding: 56px 60px; overflow: hidden; }
    .vis-bg { position: absolute; inset: 0; z-index: 0; }
    .vis-bg img { width: 100%; height: 100%; object-fit: cover; filter: brightness(0.4); }
    .vis-overlay { position: absolute; inset: 0; background: linear-gradient(160deg, rgba(44,26,14,0.3) 0%, rgba(44,26,14,0.88) 70%); z-index: 1; }
    .vis-content { position: relative; z-index: 3; color: #fff; }

    @media (max-width: 900px) { .visual-panel { display: none; } .form-panel { flex: 1; } }
  </style>
</head>
<body>

<div class="auth-wrap">
  <div class="form-panel">
    <div class="brand-row">
      <div class="logo-mark">🌾</div>
      <div>
        <div class="brand-name">Bigasify</div>
      </div>
    </div>

    <?php if ($messageType === 'success'): ?>
      <div class="success-card">
        <div class="icon-circle" style="background:#dcfce7;">✅</div>
        <h1>Password <em>Updated!</em></h1>
        <p class="form-sub">Your account is now secure. You can log in with your new password.</p>
        <a href="/auth/login.php" class="btn-primary" style="text-decoration:none; display:block;">Sign In Now →</a>
      </div>

    <?php elseif (!$validToken): ?>
      <div class="invalid-card">
        <div class="icon-circle" style="background:#fef2f2;">⛔</div>
        <h1>Link <em>Expired.</em></h1>
        <p class="form-sub"><?= htmlspecialchars($message) ?></p>
        <a href="/auth/forgot_password.php" class="btn-primary" style="text-decoration:none; display:block; background:var(--ash);">Request New Link</a>
      </div>

    <?php else: ?>
      <div class="form-heading">
        <h1>New <em>password.</em></h1>
      </div>
      <p class="form-sub">Resetting password for <b><?= htmlspecialchars($userEmail) ?></b></p>

      <?php if ($messageType === 'error'): ?>
        <div class="alert alert-error"><?= htmlspecialchars($message) ?></div>
      <?php endif; ?>

      <form method="POST" action="/auth/reset_password.php">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

        <div class="field">
          <label>New Password</label>
          <input type="password" name="password" placeholder="Min. 8 characters" required minlength="8">
        </div>

        <div class="field">
          <label>Confirm Password</label>
          <input type="password" name="confirm" placeholder="Repeat password" required minlength="8">
        </div>

        <button type="submit" class="btn-primary">Set New Password →</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="visual-panel">
    <div class="vis-bg"><img src="https://images.unsplash.com/photo-1586201375761-83865001e31c?w=1400" alt="Rice"></div>
    <div class="vis-overlay"></div>
    <div class="vis-content">
      <h2 style="font-family:Playfair Display; font-size: 3rem;">Secure your<br><em>Grain.</em></h2>
      <p style="opacity:0.7; margin-top:15px;">A strong password keeps your wholesale business safe.</p>
    </div>
  </div>
</div>

</body>
</html>