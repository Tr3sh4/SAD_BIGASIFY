<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../config/mailer.php'; // PHPMailer setup (see mailer.php)
require_once __DIR__ . '/../includes/auth_helpers.php';

$step        = 1;   // 1 = enter email, 2 = "check your inbox"
$message     = '';
$messageType = '';

// ── STEP 1: Verify email & send reset link ───────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['step']) && $_POST['step'] === '1') {
    $email = trim($_POST['email'] ?? '');

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message     = 'Please enter a valid email address.';
        $messageType = 'error';
        $step        = 1;
    } elseif (too_many_recent_attempts($conn, $email, 'password_reset', 3, 15)) {
        // Rate-limited — still show step 2 (same as the normal path) so this
        // can't be used to fingerprint whether an email address exists.
        $step = 2;
    } else {
        record_login_attempt($conn, $email, 'password_reset', true);
        $stmt = $conn->prepare("SELECT id, first_name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user   = $result->fetch_assoc();
        $stmt->close();

        // Always show step 2 regardless — prevents email enumeration
        $step = 2;

        if ($user) {
            // Generate a secure token
            $token     = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // Delete any existing token for this email
            $del = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
            $del->bind_param("s", $email);
            $del->execute();
            $del->close();

            // Insert new token
            $ins = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
            $ins->bind_param("sss", $email, $token, $expiresAt);
            $ins->execute();
            $ins->close();

            // Build reset URL from the actual request host/scheme — never
            // hardcode a domain here (it silently breaks in production).
            $resetUrl = site_url('download/auth/reset_password.php?token=' . $token);
            $firstName = htmlspecialchars($user['first_name']);

            // ── Send email via Gmail SMTP ────────────────────
            $mail = getMailer(); // from config/mailer.php
            try {
                $mail->addAddress($email, $firstName);
                $mail->Subject = 'Reset your Bigasify password';
                $mail->isHTML(true);
                $mail->Body    = getEmailTemplate($firstName, $resetUrl);
                $mail->AltBody = "Hi $firstName,\n\nClick the link below to reset your Bigasify password (valid for 1 hour):\n\n$resetUrl\n\nIf you didn't request this, ignore this email.\n\n— The Bigasify Team";
                $mail->send();
            } catch (Exception $e) {
                // Log silently — don't expose mail errors to user
                error_log('Mailer error: ' . $mail->ErrorInfo);
            }
        }
    }
}

$conn->close();

// ── Branded HTML email template ─────────────────────────────
function getEmailTemplate(string $name, string $url): string {
    return <<<HTML
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
</head>
<body style="margin:0;padding:0;background:#f9f3e8;font-family:'Helvetica Neue',Arial,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f9f3e8;padding:40px 20px;">
    <tr><td align="center">
      <table width="520" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(44,26,14,.08);">

        <!-- Header -->
        <tr>
          <td style="background:linear-gradient(135deg,#b8892a,#7a4f1e);padding:32px 40px;text-align:center;">
            <div style="display:inline-flex;align-items:center;gap:10px;">
              <div style="width:40px;height:40px;background:rgba(255,255,255,.2);border-radius:10px;display:inline-block;line-height:40px;text-align:center;font-size:20px;">🌾</div>
              <span style="font-family:Georgia,serif;font-size:22px;font-weight:800;color:#ffffff;vertical-align:middle;">Bigasify</span>
            </div>
            <p style="color:rgba(255,255,255,.7);font-size:11px;letter-spacing:2px;text-transform:uppercase;margin:8px 0 0;">Premium Wholesale Rice</p>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style="padding:40px 40px 32px;">
            <h1 style="font-family:Georgia,serif;font-size:26px;font-weight:800;color:#2c1a0e;margin:0 0 8px;">Reset your password</h1>
            <p style="font-size:15px;color:#7a6a58;line-height:1.7;margin:0 0 24px;">Hi {$name}, we received a request to reset the password for your Bigasify account. Click the button below — this link is valid for <strong style="color:#2c1a0e;">1 hour</strong>.</p>

            <!-- CTA Button -->
            <table cellpadding="0" cellspacing="0" style="margin:0 0 28px;">
              <tr>
                <td style="background:linear-gradient(135deg,#b8892a,#7a4f1e);border-radius:10px;">
                  <a href="{$url}" target="_blank"
                     style="display:inline-block;padding:14px 32px;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;letter-spacing:.2px;">
                    Set New Password →
                  </a>
                </td>
              </tr>
            </table>

            <!-- Fallback URL -->
            <p style="font-size:13px;color:#7a6a58;line-height:1.6;margin:0 0 8px;">If the button doesn't work, copy and paste this link into your browser:</p>
            <p style="font-size:12px;word-break:break-all;background:#f5f0e8;border:1px solid #ede5d8;border-radius:8px;padding:10px 14px;color:#4a3828;margin:0 0 28px;">{$url}</p>

            <!-- Security note -->
            <div style="background:#fdf8f0;border:1px solid #efe5cf;border-radius:10px;padding:14px 16px;">
              <p style="font-size:12.5px;color:#7a6a58;margin:0;line-height:1.65;">
                🔒 <strong style="color:#4a3828;">Didn't request this?</strong> Your password won't change unless you click the link above. You can safely ignore this email.
              </p>
            </div>
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style="padding:20px 40px 32px;border-top:1px solid #ede5d8;text-align:center;">
            <p style="font-size:12px;color:#b0a090;margin:0;line-height:1.6;">
              © <?= date('Y') ?> Bigasify &nbsp;·&nbsp; Premium Wholesale Rice<br>
              You're receiving this because a password reset was requested for your account.
            </p>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>
HTML;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1.0"/>
  <title>Forgot Password — Bigasify</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;1,600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --rice:  #f9f3e8; --husk: #efe5cf; --straw: #d4b483;
      --grain: #b8892a; --bark: #7a4f1e; --earth: #2c1a0e;
      --fog:   #f5f0e8; --smoke: #ede5d8; --ash: #7a6a58;
      --char:  #4a3828; --white: #ffffff;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { height: 100%; }
    body {
      font-family: 'DM Sans', sans-serif;
      background: var(--rice); color: var(--earth);
      display: flex; align-items: stretch; min-height: 100vh; overflow: hidden;
    }
    .auth-wrap { display: flex; width: 100%; min-height: 100vh; }

    /* ── FORM PANEL ── */
    .form-panel {
      flex: 0 0 48%;
      display: flex; flex-direction: column; justify-content: center;
      padding: 60px 64px;
      background: var(--white); position: relative; z-index: 2;
      animation: slideLeft .7s cubic-bezier(.16,1,.3,1) both;
    }
    @keyframes slideLeft {
      from { opacity: 0; transform: translateX(-28px); }
      to   { opacity: 1; transform: none; }
    }

    .brand-row { display: flex; align-items: center; gap: 12px; margin-bottom: 48px; }
    .logo-mark {
      width: 42px; height: 42px;
      background: linear-gradient(145deg, var(--grain), var(--bark));
      border-radius: 12px; display: flex; align-items: center; justify-content: center;
      box-shadow: 0 4px 14px rgba(122,79,30,.35); flex-shrink: 0;
    }
    .logo-mark svg { width: 22px; height: 22px; fill: #fff; }
    .brand-name { font-family: 'Playfair Display', serif; font-size: 1.35rem; font-weight: 800; color: var(--earth); }
    .brand-sub  { font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--ash); }

    .back-link {
      display: inline-flex; align-items: center; gap: 7px;
      font-size: 13px; font-weight: 600; color: var(--ash);
      text-decoration: none; margin-bottom: 32px; transition: color .2s;
    }
    .back-link:hover { color: var(--grain); }
    .back-link svg { width: 16px; height: 16px; }

    .form-heading h1 {
      font-family: 'Playfair Display', serif;
      font-size: 2.4rem; font-weight: 800;
      color: var(--earth); line-height: 1.15; letter-spacing: -.5px; margin-bottom: 8px;
    }
    .form-heading h1 em { font-style: italic; font-weight: 600; color: var(--grain); }
    .form-sub { font-size: 14px; color: var(--ash); line-height: 1.65; margin-bottom: 32px; }

    .alert {
      font-size: 13px; font-weight: 500;
      padding: 12px 16px; border-radius: 10px;
      margin-bottom: 20px; display: flex; align-items: flex-start; gap: 10px; line-height: 1.5;
    }
    .alert svg { flex-shrink: 0; margin-top: 1px; }
    .alert-error { background: #fdf0f0; border: 1px solid #f5c6c6; color: #c0392b; animation: shake .4s ease; }
    @keyframes shake { 0%,100%{transform:translateX(0);} 25%{transform:translateX(-6px);} 75%{transform:translateX(6px);} }

    .field { margin-bottom: 18px; }
    .field label { display: block; font-size: 12px; font-weight: 600; letter-spacing: .4px; color: var(--char); text-transform: uppercase; margin-bottom: 7px; }
    .field input {
      width: 100%; padding: 13px 16px;
      border: 1.5px solid var(--smoke); border-radius: 12px;
      font-family: 'DM Sans', sans-serif; font-size: 14px; color: var(--earth);
      background: var(--fog); outline: none;
      transition: border-color .2s, background .2s, box-shadow .2s;
    }
    .field input:focus { border-color: var(--grain); background: var(--white); box-shadow: 0 0 0 3px rgba(184,137,42,.12); }
    .field input::placeholder { color: var(--straw); }

    .btn-primary {
      width: 100%; padding: 15px;
      background: linear-gradient(135deg, var(--grain), var(--bark));
      color: #fff; border: none; border-radius: 12px;
      font-family: 'DM Sans', sans-serif; font-size: 15px; font-weight: 700;
      cursor: pointer; letter-spacing: .2px;
      transition: opacity .2s, transform .15s, box-shadow .2s;
      box-shadow: 0 8px 24px rgba(122,79,30,.3);
      display: flex; align-items: center; justify-content: center; gap: 10px;
      margin-top: 4px;
    }
    .btn-primary:hover { opacity: .92; transform: translateY(-2px); box-shadow: 0 12px 32px rgba(122,79,30,.4); }
    .btn-primary:active { transform: translateY(0); }
    .spinner {
      display: none; width: 18px; height: 18px;
      border: 2.5px solid rgba(255,255,255,.3); border-top-color: #fff;
      border-radius: 50%; animation: spin .7s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ── Inbox confirmation card ── */
    .inbox-card { text-align: center; padding: 8px 0; }
    .inbox-icon {
      width: 80px; height: 80px;
      background: linear-gradient(135deg, #fef9ec, #fde68a);
      border-radius: 50%; display: flex; align-items: center; justify-content: center;
      margin: 0 auto 20px; font-size: 38px;
    }
    .inbox-card h2 {
      font-family: 'Playfair Display', serif;
      font-size: 2rem; font-weight: 800; color: var(--earth); margin-bottom: 10px;
    }
    .inbox-card h2 em { font-style: italic; color: var(--grain); }
    .inbox-card p { font-size: 14px; color: var(--ash); line-height: 1.75; margin-bottom: 8px; }
    .inbox-card .email-chip {
      display: inline-flex; align-items: center; gap: 8px;
      background: var(--fog); border: 1px solid var(--husk);
      border-radius: 100px; padding: 8px 16px;
      font-size: 13px; font-weight: 600; color: var(--char);
      margin: 12px 0 24px;
    }
    .inbox-tips {
      background: var(--fog); border: 1px solid var(--husk);
      border-radius: 12px; padding: 16px 18px; text-align: left; margin-bottom: 24px;
    }
    .inbox-tips p { font-size: 12px; font-weight: 700; color: var(--char); text-transform: uppercase; letter-spacing: .5px; margin-bottom: 10px; }
    .inbox-tip { display: flex; align-items: flex-start; gap: 9px; font-size: 13px; color: var(--ash); line-height: 1.5; margin-bottom: 7px; }
    .inbox-tip:last-child { margin-bottom: 0; }
    .tip-dot { width: 5px; height: 5px; background: var(--straw); border-radius: 50%; flex-shrink: 0; margin-top: 6px; }
    .btn-outline {
      display: inline-flex; align-items: center; justify-content: center;
      gap: 7px; padding: 13px 28px;
      border: 2px solid var(--grain); border-radius: 12px;
      font-family: 'DM Sans', sans-serif; font-size: 14px; font-weight: 700;
      color: var(--grain); text-decoration: none; cursor: pointer;
      background: none; transition: background .2s, color .2s; width: 100%;
    }
    .btn-outline:hover { background: var(--grain); color: #fff; }

    .bottom-row { text-align: center; margin-top: 18px; font-size: 13.5px; color: var(--ash); }
    .bottom-row a { color: var(--grain); font-weight: 700; text-decoration: none; transition: color .2s; }
    .bottom-row a:hover { color: var(--bark); }

    /* ── VISUAL PANEL ── */
    .visual-panel {
      flex: 1; background: var(--earth); position: relative; overflow: hidden;
      display: flex; flex-direction: column; justify-content: flex-end; padding: 56px 60px;
      animation: slideRight .7s cubic-bezier(.16,1,.3,1) .1s both;
    }
    @keyframes slideRight { from { opacity: 0; transform: translateX(28px); } to { opacity: 1; transform: none; } }
    .vis-bg { position: absolute; inset: 0; z-index: 0; }
    .vis-bg img { width: 100%; height: 100%; object-fit: cover; filter: brightness(.4) saturate(.7); }
    .vis-overlay { position: absolute; inset: 0; background: linear-gradient(160deg, rgba(44,26,14,.3) 0%, rgba(44,26,14,.88) 70%); z-index: 1; }
    .vis-content { position: relative; z-index: 3; }
    .vis-badge {
      display: inline-flex; align-items: center; gap: 9px;
      background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.15);
      backdrop-filter: blur(8px); color: var(--straw);
      font-size: 11px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase;
      padding: 8px 18px; border-radius: 100px; margin-bottom: 22px;
    }
    .vis-badge span { width: 6px; height: 6px; background: var(--straw); border-radius: 50%; }
    .vis-heading { font-family: 'Playfair Display', serif; font-size: clamp(2rem,3vw,3rem); font-weight: 800; color: #fff; line-height: 1.15; letter-spacing: -.5px; margin-bottom: 16px; }
    .vis-heading em { font-style: italic; font-weight: 600; color: var(--straw); }
    .vis-desc { font-size: 14.5px; color: rgba(255,255,255,.6); line-height: 1.75; max-width: 380px; margin-bottom: 36px; }
    .vis-steps {
      display: flex; flex-direction: column; gap: 14px;
      background: rgba(255,255,255,.07); border: 1px solid rgba(255,255,255,.1);
      backdrop-filter: blur(12px); border-radius: 16px;
      padding: 22px 24px; width: fit-content; min-width: 280px;
    }
    .vstep { display: flex; align-items: flex-start; gap: 14px; }
    .vstep-num {
      width: 26px; height: 26px; flex-shrink: 0;
      background: rgba(212,180,131,.2); border: 1px solid rgba(212,180,131,.35);
      border-radius: 8px; display: flex; align-items: center; justify-content: center;
      font-size: 11px; font-weight: 800; color: var(--straw);
    }
    .vstep-text { font-size: 13px; color: rgba(255,255,255,.7); line-height: 1.5; padding-top: 3px; }
    .vstep-text strong { color: #fff; font-weight: 600; }
    .floaty { position: absolute; z-index: 2; pointer-events: none; animation: float 8s ease-in-out infinite; opacity: .1; font-size: 80px; }
    .floaty:nth-child(1) { top: 8%; right: 10%; }
    .floaty:nth-child(2) { top: 35%; right: 5%; font-size: 50px; animation-delay: -3s; }
    .floaty:nth-child(3) { top: 60%; right: 18%; font-size: 40px; animation-delay: -5s; }
    @keyframes float { 0%,100%{transform:translateY(0) rotate(0deg);} 33%{transform:translateY(-16px) rotate(5deg);} 66%{transform:translateY(8px) rotate(-3deg);} }

    @media (max-width: 900px) { .visual-panel { display: none; } .form-panel { flex: 1; padding: 48px 32px; } }
    @media (max-width: 480px) { .form-panel { padding: 36px 20px; } .form-heading h1 { font-size: 1.9rem; } }
  </style>
</head>
<body>
<div class="auth-wrap">

  <!-- ═══ FORM PANEL ═══ -->
  <div class="form-panel">
    <div class="brand-row">
      <div class="logo-mark">
        <svg viewBox="0 0 24 24"><path d="M12 3C9.5 3 7 5.2 7 8.5c0 2.1 1 3.9 2.5 5l2.5 2 2.5-2C16 12.4 17 10.6 17 8.5 17 5.2 14.5 3 12 3Zm0 9c-2 0-3.5-1.6-3.5-3.5S10 5 12 5s3.5 1.6 3.5 3.5S14 12 12 12Zm-4 5h8v1.5c0 1.4-1.8 2.5-4 2.5s-4-1.1-4-2.5V17Z"/></svg>
      </div>
      <div>
        <div class="brand-name">Bigasify</div>
        <div class="brand-sub">Premium Wholesale Rice</div>
      </div>
    </div>

    <a href="/auth/login.php" class="back-link">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
      Back to Sign In
    </a>


    <?php if ($step === 1): ?>
    <!-- ─── STEP 1: Enter email ─────────────────────────── -->

      <div class="form-heading">
        <h1>Reset your <em>password.</em></h1>
      </div>
      <p class="form-sub">Enter the email linked to your Bigasify account and we'll send you a secure reset link.</p>

      <?php if ($messageType === 'error'): ?>
        <div class="alert alert-error">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm1 15h-2v-2h2v2Zm0-4h-2V7h2v6Z"/></svg>
          <?= htmlspecialchars($message) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="" id="step1Form">
        <input type="hidden" name="step" value="1">
        <div class="field">
          <label for="email">Email Address</label>
          <input id="email" type="email" name="email"
                 placeholder="you@email.com" required autocomplete="email"
                 value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </div>
        <button class="btn-primary" type="submit" id="step1Btn">
          <span id="step1Text">Send Reset Link →</span>
          <span class="spinner" id="step1Spinner"></span>
        </button>
      </form>

      <div class="bottom-row">
        Remembered it? <a href="/auth/login.php">Sign in instead →</a>
      </div>


    <?php else: ?>
    <!-- ─── STEP 2: Check your inbox ─────────────────────── -->

      <?php $submittedEmail = htmlspecialchars($_POST['email'] ?? ''); ?>
      <div class="inbox-card">
        <div class="inbox-icon">📬</div>
        <h2>Check your <em>inbox!</em></h2>
        <p>We've sent a password reset link to:</p>
        <div class="email-chip">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="#b8892a"><path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4-8 5-8-5V6l8 5 8-5v2z"/></svg>
          <?= $submittedEmail ?>
        </div>
        <p style="font-size:13px;margin-bottom:0;">The link will expire in <strong style="color:var(--char)">1 hour</strong>. If you don't see it, check your spam folder.</p>

        <div class="inbox-tips" style="margin-top:20px;">
          <p>💡 Didn't receive it?</p>
          <div class="inbox-tip"><div class="tip-dot"></div>Check your <strong>spam</strong> or <strong>junk</strong> folder</div>
          <div class="inbox-tip"><div class="tip-dot"></div>Make sure you entered the correct email address</div>
          <div class="inbox-tip"><div class="tip-dot"></div>Wait a minute — delivery can take a moment</div>
        </div>

        <a href="forgot-password.php" class="btn-outline">
          ← Try a different email
        </a>
      </div>

      <div class="bottom-row">
        <a href="/auth/login.php">Back to Sign In →</a>
      </div>

    <?php endif; ?>
  </div><!-- /form-panel -->


  <!-- ═══ VISUAL PANEL ═══ -->
  <div class="visual-panel">
    <div class="vis-bg">
      <img src="https://images.unsplash.com/photo-1586201375761-83865001e31c?w=1400&q=80" alt="Premium rice">
    </div>
    <div class="vis-overlay"></div>
    <span class="floaty">🌾</span>
    <span class="floaty">🌾</span>
    <span class="floaty">🌾</span>
    <div class="vis-content">
      <?php if ($step === 1): ?>
        <div class="vis-badge"><span></span> Account Recovery</div>
        <div class="vis-heading">Back in<br><em>business</em><br>instantly.</div>
        <p class="vis-desc">Enter your email and we'll send a secure one-click link to reset your password.</p>
        <div class="vis-steps">
          <div class="vstep">
            <div class="vstep-num">1</div>
            <div class="vstep-text"><strong>Enter your email</strong> — the one you registered with.</div>
          </div>
          <div class="vstep">
            <div class="vstep-num">2</div>
            <div class="vstep-text"><strong>Check your inbox</strong> for a reset link from Bigasify.</div>
          </div>
          <div class="vstep">
            <div class="vstep-num">3</div>
            <div class="vstep-text"><strong>Set a new password</strong> and sign back in.</div>
          </div>
        </div>
      <?php else: ?>
        <div class="vis-badge"><span></span> Email Sent</div>
        <div class="vis-heading">On its<br><em>way</em> to<br>you.</div>
        <p class="vis-desc">The reset link is valid for 1 hour. Click it to choose a new password and get right back to your orders.</p>
        <div class="vis-steps">
          <div class="vstep">
            <div class="vstep-num">✓</div>
            <div class="vstep-text"><strong>Email verified</strong> — link dispatched.</div>
          </div>
          <div class="vstep">
            <div class="vstep-num">→</div>
            <div class="vstep-text"><strong>Open the email</strong> and click the button inside.</div>
          </div>
          <div class="vstep">
            <div class="vstep-num">★</div>
            <div class="vstep-text"><strong>Choose a new password</strong> and you're back in.</div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div><!-- /auth-wrap -->

<script>
  // Spinner on submit
  const form    = document.getElementById('step1Form');
  const btn     = document.getElementById('step1Btn');
  const txt     = document.getElementById('step1Text');
  const spinner = document.getElementById('step1Spinner');
  if (form) {
    form.addEventListener('submit', () => {
      if (btn)  btn.disabled = true;
      if (txt)  txt.textContent = 'Sending…';
      if (spinner) spinner.style.display = 'inline-block';
    });
  }
</script>
</body>
</html>