<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

if (isset($_SESSION['loggedIn']) && $_SESSION['loggedIn'] === true) {
    session_unset();
    session_destroy();
    secure_session_start();
}

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_helpers.php';

$loginError = '';
$verifiedNotice = isset($_GET['verified']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $loginError = "Please enter both email and password.";
    } else {
        $stmt = $conn->prepare("
            SELECT id, first_name, last_name, password, role, phone, birthday, gender, province, city, email_verified
            FROM users
            WHERE email = ?
        ");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows === 0) {
            record_login_attempt($conn, $email, 'password', false);
            // Deliberately identical to the "wrong password" message below —
            // telling an attacker an email isn't registered makes it cheap to
            // build a list of which addresses do have accounts here.
            $loginError = "Invalid email or password.";
        } else {
            $stmt->bind_result(
                $id, $first_name, $last_name, $hashed_password,
                $role, $phone, $birthday, $gender, $province, $city, $emailVerified
            );
            $stmt->fetch();

            if (password_verify($password, $hashed_password)) {
                if (!$emailVerified) {
                    record_login_attempt($conn, $email, 'password', false);
                    $loginError = "Please verify your email before logging in.";
                } else {
                    record_login_attempt($conn, $email, 'password', true);
                    $stmt->close();

                    $pending = [
                        'id'         => $id,
                        'role'       => $role,
                        'email'      => $email,
                        'first_name' => $first_name,
                        'last_name'  => $last_name,
                        'phone'      => $phone,
                        'birthday'   => $birthday,
                        'gender'     => $gender,
                        'province'   => $province,
                        'city'       => $city,
                    ];

                    // Role-based redirect: admin → admin/dashboard.php, user → index.php
                    finalize_login($conn, $pending);
                }
            } else {
                record_login_attempt($conn, $email, 'password', false);
                $loginError = "Invalid email or password.";
            }
        }
        $stmt->close();
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1.0"/>
  <title>Login — Bigasify</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;1,600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --rice:   #f9f3e8;
      --husk:   #efe5cf;
      --straw:  #d4b483;
      --grain:  #b8892a;
      --bark:   #7a4f1e;
      --earth:  #2c1a0e;
      --leaf:   #3d6b35;
      --fog:    #f5f0e8;
      --smoke:  #ede5d8;
      --ash:    #7a6a58;
      --char:   #4a3828;
      --white:  #ffffff;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { height: 100%; }
    body {
      font-family: 'DM Sans', sans-serif;
      background: var(--rice);
      color: var(--earth);
      display: flex;
      align-items: stretch;
      min-height: 100vh;
      overflow: hidden;
    }
      
      .btn-google {
  display: flex; align-items: center; justify-content: center; gap: 10px;
  width: 100%; padding: 13px;
  background: var(--white); color: var(--char);
  border: 1.5px solid var(--smoke); border-radius: 12px;
  font-family: 'DM Sans', sans-serif; font-size: 14px; font-weight: 600;
  text-decoration: none; transition: border-color .2s, background .2s;
}
.btn-google:hover { border-color: var(--straw); background: var(--fog); }
      
      .btn-guest {
  display: flex; align-items: center; justify-content: center;
  width: 100%; padding: 13px; margin-top: 10px;
  background: transparent; color: var(--ash);
  border: 1.5px dashed var(--smoke); border-radius: 12px;
  font-family: 'DM Sans', sans-serif; font-size: 13.5px; font-weight: 600;
  text-decoration: none; transition: border-color .2s, color .2s;
}
.btn-guest:hover { border-color: var(--grain); color: var(--grain); }

    /* ── PANEL LAYOUT ── */
    .auth-wrap {
      display: flex;
      width: 100%;
      min-height: 100vh;
    }

    /* LEFT — form side */
    .form-panel {
      flex: 0 0 48%;
      display: flex;
      flex-direction: column;
      justify-content: center;
      padding: 60px 64px;
      background: var(--white);
      position: relative;
      z-index: 2;
      animation: slideLeft .7s cubic-bezier(.16,1,.3,1) both;
    }
    @keyframes slideLeft {
      from { opacity: 0; transform: translateX(-28px); }
      to   { opacity: 1; transform: none; }
    }

    .brand-row {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 48px;
    }
    .logo-mark {
      width: 42px; height: 42px;
      background: linear-gradient(145deg, var(--grain), var(--bark));
      border-radius: 12px;
      display: flex; align-items: center; justify-content: center;
      box-shadow: 0 4px 14px rgba(122,79,30,.35);
      flex-shrink: 0;
    }
    .logo-mark svg { width: 22px; height: 22px; fill: #fff; }
    .brand-name { font-family: 'Playfair Display', serif; font-size: 1.35rem; font-weight: 800; color: var(--earth); }
    .brand-sub  { font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--ash); }

    .form-heading { margin-bottom: 8px; }
    .form-heading h1 {
      font-family: 'Playfair Display', serif;
      font-size: 2.4rem; font-weight: 800;
      color: var(--earth); line-height: 1.15; letter-spacing: -.5px;
    }
    .form-heading h1 em { font-style: italic; font-weight: 600; color: var(--grain); }
    .form-sub {
      font-size: 14px; color: var(--ash); line-height: 1.65;
      margin-bottom: 36px; font-weight: 400;
    }

    .field { margin-bottom: 18px; }
    .field label {
      display: block; font-size: 12px; font-weight: 600;
      letter-spacing: .4px; color: var(--char);
      text-transform: uppercase; margin-bottom: 7px;
    }
    .field input {
      width: 100%; padding: 13px 16px;
      border: 1.5px solid var(--smoke);
      border-radius: 12px;
      font-family: 'DM Sans', sans-serif;
      font-size: 14px; color: var(--earth);
      background: var(--fog);
      outline: none;
      transition: border-color .2s, background .2s, box-shadow .2s;
    }
    .field input:focus {
      border-color: var(--grain);
      background: var(--white);
      box-shadow: 0 0 0 3px rgba(184,137,42,.12);
    }
    .field input::placeholder { color: var(--straw); }

    .field-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 7px; }
    .field-row label { margin-bottom: 0; }
    .forgot-link { font-size: 12px; font-weight: 600; color: var(--grain); transition: color .2s; }
    .forgot-link:hover { color: var(--bark); }

    .pw-wrap { position: relative; }
    .pw-wrap input { padding-right: 46px; }
    .pw-toggle {
      position: absolute; right: 14px; top: 50%; transform: translateY(-50%);
      background: none; border: none; cursor: pointer; color: var(--ash);
      font-size: 16px; line-height: 1; padding: 0;
      transition: color .2s;
    }
    .pw-toggle:hover { color: var(--grain); }

    .remember-row {
      display: flex; align-items: center; gap: 9px;
      margin-bottom: 24px; margin-top: 4px;
    }
    .remember-row input[type=checkbox] { width: 15px; height: 15px; accent-color: var(--grain); cursor: pointer; }
    .remember-row label { font-size: 13px; color: var(--ash); cursor: pointer; user-select: none; }

    .btn-primary {
      width: 100%; padding: 15px;
      background: linear-gradient(135deg, var(--grain) 0%, var(--bark) 100%);
      color: #fff; border: none; border-radius: 12px;
      font-family: 'DM Sans', sans-serif;
      font-size: 15px; font-weight: 700;
      cursor: pointer; letter-spacing: .2px;
      transition: opacity .2s, transform .15s, box-shadow .2s;
      box-shadow: 0 8px 24px rgba(122,79,30,.3);
    }
    .btn-primary:hover { opacity: .92; transform: translateY(-2px); box-shadow: 0 12px 32px rgba(122,79,30,.4); }
    .btn-primary:active { transform: translateY(0); }

    .divider {
      display: flex; align-items: center; gap: 12px;
      margin: 20px 0; color: var(--ash); font-size: 12px; font-weight: 500;
    }
    .divider::before, .divider::after {
      content: ''; flex: 1; height: 1px; background: var(--smoke);
    }

    .error-msg {
      background: #fdf0f0; border: 1px solid #f5c6c6;
      color: #c0392b; font-size: 13px; font-weight: 500;
      padding: 12px 16px; border-radius: 10px;
      margin-bottom: 18px; display: flex; align-items: center; gap: 8px;
      animation: shake .4s ease;
    }
    @keyframes shake {
      0%,100%{transform:translateX(0);}
      25%{transform:translateX(-6px);}
      75%{transform:translateX(6px);}
    }

    .signup-row {
      text-align: center; margin-top: 20px;
      font-size: 13.5px; color: var(--ash); font-weight: 400;
    }
    .signup-row a {
      color: var(--grain); font-weight: 700;
      text-decoration: none; transition: color .2s;
    }
    .signup-row a:hover { color: var(--bark); }

    /* RIGHT — visual side */
    .visual-panel {
      flex: 1;
      background: var(--earth);
      position: relative;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      justify-content: flex-end;
      padding: 56px 60px;
      animation: slideRight .7s cubic-bezier(.16,1,.3,1) .1s both;
    }
    @keyframes slideRight {
      from { opacity: 0; transform: translateX(28px); }
      to   { opacity: 1; transform: none; }
    }

    .vis-bg {
      position: absolute; inset: 0; z-index: 0;
    }
    .vis-bg img {
      width: 100%; height: 100%; object-fit: cover;
      filter: brightness(.45) saturate(.8);
    }
    .vis-overlay {
      position: absolute; inset: 0;
      background: linear-gradient(160deg, rgba(44,26,14,.3) 0%, rgba(44,26,14,.85) 70%);
      z-index: 1;
    }
    .vis-grain {
      position: absolute; inset: 0; z-index: 2;
      background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='noise'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23noise)' opacity='0.04'/%3E%3C/svg%3E");
      pointer-events: none;
    }

    .vis-content { position: relative; z-index: 3; }

    .vis-badge {
      display: inline-flex; align-items: center; gap: 9px;
      background: rgba(255,255,255,.08);
      border: 1px solid rgba(255,255,255,.15);
      backdrop-filter: blur(8px);
      color: var(--straw); font-size: 11px; font-weight: 700;
      letter-spacing: 2px; text-transform: uppercase;
      padding: 8px 18px; border-radius: 100px;
      margin-bottom: 22px;
    }
    .vis-badge span { width: 6px; height: 6px; background: var(--straw); border-radius: 50%; }

    .vis-heading {
      font-family: 'Playfair Display', serif;
      font-size: clamp(2rem, 3vw, 3rem);
      font-weight: 800; color: #fff;
      line-height: 1.15; letter-spacing: -.5px;
      margin-bottom: 16px;
    }
    .vis-heading em { font-style: italic; font-weight: 600; color: var(--straw); }

    .vis-desc {
      font-size: 14.5px; color: rgba(255,255,255,.6);
      line-height: 1.75; max-width: 380px;
      font-weight: 400; margin-bottom: 36px;
    }

    .vis-stats {
      display: flex; gap: 0;
      background: rgba(255,255,255,.07);
      border: 1px solid rgba(255,255,255,.1);
      backdrop-filter: blur(12px);
      border-radius: 16px; overflow: hidden;
      width: fit-content;
    }
    .vstat {
      padding: 18px 28px;
      border-right: 1px solid rgba(255,255,255,.08);
      text-align: center;
    }
    .vstat:last-child { border-right: none; }
    .vstat-num { font-size: 1.5rem; font-weight: 800; color: #fff; line-height: 1; }
    .vstat-lbl { font-size: 10px; font-weight: 500; color: rgba(255,255,255,.45); margin-top: 4px; letter-spacing: .3px; }

    /* floating rice decoration */
    .floaty {
      position: absolute; z-index: 2; pointer-events: none;
      animation: float 8s ease-in-out infinite;
      opacity: .12; font-size: 80px; line-height: 1;
    }
    .floaty:nth-child(1) { top: 8%; right: 10%; animation-delay: 0s; }
    .floaty:nth-child(2) { top: 35%; right: 5%; animation-delay: -3s; font-size: 50px; }
    .floaty:nth-child(3) { top: 60%; right: 18%; animation-delay: -5s; font-size: 40px; }
    @keyframes float {
      0%,100% { transform: translateY(0) rotate(0deg); }
      33%      { transform: translateY(-16px) rotate(5deg); }
      66%      { transform: translateY(8px) rotate(-3deg); }
    }

    /* RESPONSIVE */
    @media (max-width: 900px) {
      .visual-panel { display: none; }
      .form-panel { flex: 1; padding: 48px 32px; }
    }
    @media (max-width: 480px) {
      .form-panel { padding: 36px 20px; }
      .form-heading h1 { font-size: 1.9rem; }
    }
  </style>
</head>
<body>
<div class="auth-wrap">

  <!-- FORM PANEL -->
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

    <div class="form-heading">
      <h1>Welcome <em>back.</em></h1>
    </div>
    <p class="form-sub">Sign in to your wholesale account to manage orders, track deliveries, and browse our latest rice varieties.</p>

    <?php if ($verifiedNotice): ?>
      <div class="error-msg" style="background:#eefbf1;border-color:#bdeecb;color:#1e8449;">
        Your email has been verified! You can now log in.
      </div>
    <?php endif; ?>
    <?php if ($loginError): ?>
      <div class="error-msg">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm1 15h-2v-2h2v2Zm0-4h-2V7h2v6Z"/></svg>
        <?= htmlspecialchars($loginError) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="">
      <div class="field">
        <label for="email">Email Address</label>
        <input id="email" type="email" name="email" placeholder="you@email.com" required autocomplete="email">
      </div>

      <div class="field">
        <div class="field-row">
          <label for="password">Password</label>
          <a href="/auth/forgot_password.php" class="forgot-link">Forgot password?</a>
        </div>
        <div class="pw-wrap">
          <input id="password" type="password" name="password" placeholder="••••••••" required autocomplete="current-password">
          <button type="button" class="pw-toggle" id="pwToggle" title="Show/hide password">👁</button>
        </div>
      </div>

      <div class="remember-row">
        <input type="checkbox" id="remember" name="remember">
        <label for="remember">Remember me on this device</label>
      </div>

      <button class="btn-primary" type="submit">Sign In →</button>
    </form>
      
    <div class="divider">or continue with</div>
      
            <a href="/auth/guest.php" class="btn-guest">Continue as Guest</a>
      <br>
      
<a href="/google-login.php" class="btn-google">
  <svg width="18" height="18" viewBox="0 0 48 48">
    <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.5 6.1 29.5 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.7-.4-3.5z"/>
    <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.6 15.9 18.9 13 24 13c3.1 0 5.9 1.2 8 3.1l5.7-5.7C34.5 6.1 29.5 4 24 4c-7.7 0-14.3 4.3-17.7 10.7z"/>
    <path fill="#4CAF50" d="M24 44c5.4 0 10.3-2.1 14-5.5l-6.5-5.4C29.4 34.9 26.8 36 24 36c-5.3 0-9.7-3.3-11.3-8l-6.6 5.1C9.6 39.6 16.2 44 24 44z"/>
    <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.3-2.3 4.3-4.2 5.7l6.5 5.4C39.9 36.9 44 31 44 24c0-1.3-.1-2.7-.4-3.5z"/>
  </svg>
  Sign in with Google
</a>

    <div class="signup-row">
      Don't have an account? <a href="/auth/signup.php">Create one here →</a>
    </div>
  </div>

  <!-- VISUAL PANEL -->
  <div class="visual-panel">
    <div class="vis-bg">
      <img src="https://images.unsplash.com/photo-1586201375761-83865001e31c?w=1400&q=80" alt="Premium rice">
    </div>
    <div class="vis-overlay"></div>
    <div class="vis-grain"></div>

    <span class="floaty">🌾</span>
    <span class="floaty">🌾</span>
    <span class="floaty">🌾</span>

    <div class="vis-content">
      <div class="vis-badge"><span></span> Philippines · Trusted Wholesale</div>
      <div class="vis-heading">Track Your<br><em>Rice Orders</em><br>in Real Time.</div>
      <p class="vis-desc">Manage bulk orders, monitor deliveries to Metro Manila and key areas, and reorder your favorite varieties — all from one dashboard.</p>
      <div class="vis-stats">
        <div class="vstat"><div class="vstat-num">15+</div><div class="vstat-lbl">Varieties</div></div>
        <div class="vstat"><div class="vstat-num">50 kg</div><div class="vstat-lbl">Per Sack</div></div>
        <div class="vstat"><div class="vstat-num">100%</div><div class="vstat-lbl">PH-Sourced</div></div>
      </div>
    </div>
  </div>

</div>

<script>
  const pwInput = document.getElementById('password');
  const pwBtn   = document.getElementById('pwToggle');
  pwBtn.addEventListener('click', () => {
    const isText = pwInput.type === 'text';
    pwInput.type = isText ? 'password' : 'text';
    pwBtn.textContent = isText ? '👁' : '🙈';
  });
</script>
</body>
</html>