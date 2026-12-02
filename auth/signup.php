<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

if (isset($_SESSION['loggedIn']) && $_SESSION['loggedIn']) {
    header("Location: customer/index.php");
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_helpers.php';

$signupError   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = $_POST['first_name'] ?? '';
    $last_name  = $_POST['last_name']  ?? '';
    $email      = $_POST['email']      ?? '';
    $password   = $_POST['password']   ?? '';
    $confirm    = $_POST['confirmPassword'] ?? '';
    $phone      = $_POST['phone']      ?? '';
    $birthday   = $_POST['birthday']   ?? '';
    $gender     = $_POST['gender']     ?? '';
    $province   = $_POST['province']   ?? '';
    $city       = $_POST['city']       ?? '';

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $signupError = "Please enter a valid email address.";
    } elseif (!email_domain_looks_real($email)) {
        $signupError = "That email's domain doesn't seem to accept mail — please check for a typo.";
    } elseif (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $signupError = "Password must be at least 8 characters and include both letters and numbers.";
    } elseif ($password !== $confirm) {
        $signupError = "Passwords do not match.";
    } elseif ($ip !== '' && too_many_recent_attempts($conn, $ip, 'signup_start', 10, 15)) {
        // Throttles scripted mass-signup abuse, which would otherwise blast
        // verification emails through our own mail account for free.
        $signupError = "Too many signup attempts from this network. Please try again in a few minutes.";
    } else {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $stmt->close();
            $signupError = "Email is already registered. Please login.";
        } else {
            $stmt->close();
            record_login_attempt($conn, $ip, 'signup_start', true);
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $result = start_signup_verification($conn, [
                'email'         => $email,
                'first_name'    => $first_name,
                'last_name'     => $last_name,
                'password_hash' => $hashed_password,
                'phone'         => $phone,
                'birthday'      => $birthday,
                'gender'        => $gender,
                'province'      => $province,
                'city'          => $city,
            ]);

            if ($result['success']) {
                $_SESSION['pending_signup_email'] = $email;
                $conn->close();
                header('Location: /auth/verify_signup.php');
                exit;
            }
            $signupError = $result['message'];
        }
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1.0"/>
  <title>Sign Up — Bigasify</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,800;1,600&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --rice:  #f9f3e8;
      --husk:  #efe5cf;
      --straw: #d4b483;
      --grain: #b8892a;
      --bark:  #7a4f1e;
      --earth: #2c1a0e;
      --leaf:  #3d6b35;
      --fog:   #f5f0e8;
      --smoke: #ede5d8;
      --ash:   #7a6a58;
      --char:  #4a3828;
      --white: #ffffff;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { height: 100%; }
    body {
      font-family: 'DM Sans', sans-serif;
      background: var(--rice);
      color: var(--earth);
      display: flex;
      min-height: 100vh;
    }

    .auth-wrap { display: flex; width: 100%; min-height: 100vh; }

    /* VISUAL PANEL — left side on signup */
    .visual-panel {
      flex: 0 0 42%;
      background: var(--earth);
      position: relative;
      overflow: hidden;
      display: flex;
      flex-direction: column;
      justify-content: flex-end;
      padding: 56px 52px;
      animation: slideLeft .7s cubic-bezier(.16,1,.3,1) both;
    }
    @keyframes slideLeft {
      from { opacity: 0; transform: translateX(-28px); }
      to   { opacity: 1; transform: none; }
    }

    .vis-bg { position: absolute; inset: 0; z-index: 0; }
    .vis-bg img { width: 100%; height: 100%; object-fit: cover; filter: brightness(.4) saturate(.75); }
    .vis-overlay {
      position: absolute; inset: 0;
      background: linear-gradient(160deg, rgba(44,26,14,.2) 0%, rgba(44,26,14,.88) 65%);
      z-index: 1;
    }
    .vis-grain {
      position: absolute; inset: 0; z-index: 2;
      background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='noise'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23noise)' opacity='0.04'/%3E%3C/svg%3E");
      pointer-events: none;
    }
    .vis-content { position: relative; z-index: 3; }

    .vis-steps {
      margin-bottom: 32px;
      display: flex; flex-direction: column; gap: 14px;
    }
    .vis-step {
      display: flex; align-items: flex-start; gap: 14px;
    }
    .step-ico {
      width: 34px; height: 34px;
      background: rgba(184,137,42,.18);
      border: 1px solid rgba(212,180,131,.25);
      border-radius: 10px;
      display: flex; align-items: center; justify-content: center;
      font-size: 16px; flex-shrink: 0;
    }
    .step-text strong {
      display: block; font-size: 13.5px; font-weight: 600; color: #fff;
      line-height: 1.3; margin-bottom: 2px;
    }
    .step-text span {
      font-size: 12px; color: rgba(255,255,255,.45); font-weight: 400; line-height: 1.5;
    }

    .vis-badge {
      display: inline-flex; align-items: center; gap: 9px;
      background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.15);
      backdrop-filter: blur(8px);
      color: var(--straw); font-size: 11px; font-weight: 700;
      letter-spacing: 2px; text-transform: uppercase;
      padding: 8px 18px; border-radius: 100px; margin-bottom: 20px;
    }
    .vis-badge span { width: 6px; height: 6px; background: var(--straw); border-radius: 50%; }

    .vis-heading {
      font-family: 'Playfair Display', serif;
      font-size: clamp(1.8rem, 2.4vw, 2.6rem);
      font-weight: 800; color: #fff;
      line-height: 1.15; letter-spacing: -.4px;
      margin-bottom: 12px;
    }
    .vis-heading em { font-style: italic; font-weight: 600; color: var(--straw); }
    .vis-desc {
      font-size: 14px; color: rgba(255,255,255,.55);
      line-height: 1.75; font-weight: 400; margin-bottom: 32px;
    }

    .floaty {
      position: absolute; z-index: 2; pointer-events: none;
      animation: float 9s ease-in-out infinite; opacity: .1; line-height: 1;
    }
    .floaty:nth-child(1) { top: 6%;  left: 60%; font-size: 72px; animation-delay: 0s; }
    .floaty:nth-child(2) { top: 30%; left: 75%; font-size: 44px; animation-delay: -3s; }
    .floaty:nth-child(3) { top: 55%; left: 55%; font-size: 36px; animation-delay: -6s; }
    @keyframes float {
      0%,100% { transform: translateY(0) rotate(0deg); }
      33%      { transform: translateY(-14px) rotate(4deg); }
      66%      { transform: translateY(7px) rotate(-3deg); }
    }

    /* FORM PANEL */
    .form-panel {
      flex: 1;
      display: flex; flex-direction: column; justify-content: center;
      padding: 48px 56px;
      background: var(--white);
      overflow-y: auto;
      animation: slideRight .7s cubic-bezier(.16,1,.3,1) .1s both;
    }
    @keyframes slideRight {
      from { opacity: 0; transform: translateX(28px); }
      to   { opacity: 1; transform: none; }
    }

    .brand-row {
      display: flex; align-items: center; gap: 12px;
      margin-bottom: 40px;
    }
    .logo-mark {
      width: 40px; height: 40px;
      background: linear-gradient(145deg, var(--grain), var(--bark));
      border-radius: 11px;
      display: flex; align-items: center; justify-content: center;
      box-shadow: 0 4px 12px rgba(122,79,30,.3); flex-shrink: 0;
    }
    .logo-mark svg { width: 20px; height: 20px; fill: #fff; }
    .brand-name { font-family: 'Playfair Display', serif; font-size: 1.25rem; font-weight: 800; color: var(--earth); }
    .brand-sub  { font-size: 10px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--ash); }

    .form-heading h1 {
      font-family: 'Playfair Display', serif;
      font-size: 2rem; font-weight: 800;
      color: var(--earth); line-height: 1.2; letter-spacing: -.3px; margin-bottom: 6px;
    }
    .form-heading h1 em { font-style: italic; color: var(--grain); font-weight: 600; }
    .form-sub {
      font-size: 13.5px; color: var(--ash); line-height: 1.6;
      margin-bottom: 28px; font-weight: 400;
    }

    /* Progress steps */
    .step-progress {
      display: flex; align-items: center; gap: 0;
      margin-bottom: 28px;
    }
    .sp-item {
      display: flex; align-items: center; gap: 8px;
      font-size: 12px; font-weight: 600; color: var(--ash);
      transition: color .3s;
    }
    .sp-item.active { color: var(--grain); }
    .sp-item.done   { color: var(--leaf); }
    .sp-dot {
      width: 28px; height: 28px;
      border: 2px solid var(--smoke);
      border-radius: 50%; display: flex; align-items: center; justify-content: center;
      font-size: 11px; font-weight: 700; color: var(--ash);
      background: var(--fog); transition: all .3s;
    }
    .sp-item.active .sp-dot { border-color: var(--grain); color: var(--grain); background: rgba(184,137,42,.08); }
    .sp-item.done   .sp-dot { border-color: var(--leaf); color: #fff; background: var(--leaf); }
    .sp-line {
      flex: 1; height: 1.5px; background: var(--smoke);
      margin: 0 6px; transition: background .3s;
    }
    .sp-line.done { background: var(--leaf); }

    /* Form grid */
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 18px; }
    .full { grid-column: 1 / span 2; }

    .field { display: flex; flex-direction: column; }
    .field label {
      font-size: 11px; font-weight: 600; letter-spacing: .4px;
      text-transform: uppercase; color: var(--char); margin-bottom: 6px;
    }
    .field input, .field select {
      padding: 12px 14px;
      border: 1.5px solid var(--smoke); border-radius: 11px;
      font-family: 'DM Sans', sans-serif; font-size: 13.5px; color: var(--earth);
      background: var(--fog); outline: none;
      transition: border-color .2s, background .2s, box-shadow .2s;
      appearance: none; -webkit-appearance: none;
    }
    .field input:focus, .field select:focus {
      border-color: var(--grain); background: var(--white);
      box-shadow: 0 0 0 3px rgba(184,137,42,.1);
    }
    .field input::placeholder { color: var(--straw); }
    .field select { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%237a6a58' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 14px center; padding-right: 36px; }
    .field select option { color: var(--earth); }
    .field select option[value=''] { color: var(--ash); }

    .pw-wrap { position: relative; }
    .pw-wrap input { padding-right: 42px; }
    .pw-toggle {
      position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
      background: none; border: none; cursor: pointer; color: var(--ash); font-size: 15px; padding: 0;
      transition: color .2s;
    }
    .pw-toggle:hover { color: var(--grain); }

    .strength-bar {
      height: 3px; border-radius: 3px; background: var(--smoke);
      margin-top: 6px; overflow: hidden;
    }
    .strength-fill {
      height: 100%; border-radius: 3px; width: 0%;
      transition: width .4s, background .4s;
    }
    .strength-label { font-size: 11px; margin-top: 4px; font-weight: 500; }

    .section-divider {
      display: flex; align-items: center; gap: 10px;
      margin: 6px 0 2px; font-size: 11px; font-weight: 700;
      letter-spacing: 1.5px; text-transform: uppercase; color: var(--grain);
      grid-column: 1 / span 2;
    }
    .section-divider::before, .section-divider::after {
      content: ''; flex: 1; height: 1px; background: var(--smoke);
    }

    .error-msg {
      background: #fdf0f0; border: 1px solid #f5c6c6; color: #c0392b;
      font-size: 13px; font-weight: 500; padding: 12px 16px; border-radius: 10px;
      margin-bottom: 16px; display: flex; align-items: center; gap: 8px;
      grid-column: 1 / span 2; animation: shake .4s ease;
    }
    @keyframes shake {
      0%,100%{transform:translateX(0);}25%{transform:translateX(-6px);}75%{transform:translateX(6px);}
    }

    .btn-primary {
      grid-column: 1 / span 2; width: 100%; margin-top: 4px;
      padding: 15px;
      background: linear-gradient(135deg, var(--grain) 0%, var(--bark) 100%);
      color: #fff; border: none; border-radius: 12px;
      font-family: 'DM Sans', sans-serif; font-size: 15px; font-weight: 700;
      cursor: pointer; transition: opacity .2s, transform .15s, box-shadow .2s;
      box-shadow: 0 8px 24px rgba(122,79,30,.28); letter-spacing: .2px;
    }
    .btn-primary:hover { opacity: .91; transform: translateY(-2px); box-shadow: 0 12px 32px rgba(122,79,30,.38); }

    .login-row {
      text-align: center; margin-top: 18px;
      font-size: 13.5px; color: var(--ash); grid-column: 1 / span 2;
    }
    .login-row a { color: var(--grain); font-weight: 700; text-decoration: none; transition: color .2s; }
    .login-row a:hover { color: var(--bark); }

    /* RESPONSIVE */
    @media (max-width: 960px) {
      .visual-panel { display: none; }
      .form-panel { padding: 40px 28px; }
    }
    @media (max-width: 540px) {
      .form-grid { grid-template-columns: 1fr; }
      .full, .section-divider, .error-msg, .btn-primary, .login-row { grid-column: 1; }
      .form-panel { padding: 32px 18px; }
    }
  </style>
</head>
<body>
<div class="auth-wrap">

  <!-- VISUAL PANEL -->
  <div class="visual-panel">
    <div class="vis-bg">
      <img src="https://images.unsplash.com/photo-1625246333195-78d9c38ad449?w=1000&q=80" alt="Rice fields">
    </div>
    <div class="vis-overlay"></div>
    <div class="vis-grain"></div>
    <span class="floaty">🌾</span>
    <span class="floaty">🌾</span>
    <span class="floaty">🌾</span>

    <div class="vis-content">
      <div class="vis-badge"><span></span> Join the Network</div>
      <div class="vis-heading">Start Ordering<br><em>Premium Rice</em><br>Wholesale.</div>
      <p class="vis-desc">Set up your account in minutes and get instant access to 15+ Philippine rice varieties at competitive wholesale prices.</p>
      <div class="vis-steps">
        <div class="vis-step">
          <div class="step-ico">📝</div>
          <div class="step-text">
            <strong>Create your account</strong>
            <span>Fill in your details to get started quickly</span>
          </div>
        </div>
        <div class="vis-step">
          <div class="step-ico">🛒</div>
          <div class="step-text">
            <strong>Browse & add to cart</strong>
            <span>Explore all varieties and build your order</span>
          </div>
        </div>
        <div class="vis-step">
          <div class="step-ico">🚚</div>
          <div class="step-text">
            <strong>Fast Metro delivery</strong>
            <span>Get your 50 kg sacks delivered on schedule</span>
          </div>
        </div>
      </div>
    </div>
  </div>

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
      <h1>Create your <em>account.</em></h1>
    </div>
    <p class="form-sub">Join our wholesale network. Fill in your details below to get started.</p>

    <form method="POST" action="">
      <div class="form-grid">

        <?php if ($signupError): ?>
          <div class="error-msg">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2Zm1 15h-2v-2h2v2Zm0-4h-2V7h2v6Z"/></svg>
            <?= htmlspecialchars($signupError) ?>
          </div>
        <?php endif; ?>

        <div class="section-divider">Personal Info</div>

        <div class="field">
          <label for="first_name">First Name</label>
          <input type="text" id="first_name" name="first_name" placeholder="Juan" required>
        </div>
        <div class="field">
          <label for="last_name">Last Name</label>
          <input type="text" id="last_name" name="last_name" placeholder="Dela Cruz" required>
        </div>
        <div class="field full">
          <label for="email">Email Address</label>
          <input type="email" id="email" name="email" placeholder="you@email.com" required autocomplete="email">
        </div>
        <div class="field">
          <label for="phone">Phone Number</label>
          <input type="tel" id="phone" name="phone" placeholder="09xxxxxxxxx" required>
        </div>
        <div class="field">
          <label for="birthday">Birthday</label>
          <input type="date" id="birthday" name="birthday" required>
        </div>
        <div class="field full">
          <label for="gender">Gender</label>
          <select id="gender" name="gender" required>
            <option value="" disabled selected>Select your gender</option>
            <option value="male">Male</option>
            <option value="female">Female</option>
            <option value="prefer-not-to-say">Prefer not to say</option>
          </select>
        </div>

        <div class="section-divider">Location</div>

        <div class="field">
          <label for="province">Province</label>
          <input type="text" id="province" name="province" placeholder="e.g., Metro Manila" required>
        </div>
        <div class="field">
          <label for="city">City</label>
          <input type="text" id="city" name="city" placeholder="e.g., Quezon City" required>
        </div>

        <div class="section-divider">Security</div>

        <div class="field">
          <label for="password">Password</label>
          <div class="pw-wrap">
            <input type="password" id="password" name="password" placeholder="Min. 8 characters" required autocomplete="new-password">
            <button type="button" class="pw-toggle" id="pwToggle1">👁</button>
          </div>
          <div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
          <span class="strength-label" id="strengthLabel" style="color:var(--ash)"></span>
        </div>
        <div class="field">
          <label for="confirmPassword">Confirm Password</label>
          <div class="pw-wrap">
            <input type="password" id="confirmPassword" name="confirmPassword" placeholder="Repeat password" required autocomplete="new-password">
            <button type="button" class="pw-toggle" id="pwToggle2">👁</button>
          </div>
        </div>

        <button class="btn-primary" type="submit">Create My Account →</button>

        <div class="login-row">
          Already have an account? <a href="/auth/login.php">Sign in here →</a>
        </div>

      </div>
    </form>
  </div>

</div>

<script>
  // Password toggles
  function makeToggle(inputId, btnId) {
    const inp = document.getElementById(inputId);
    const btn = document.getElementById(btnId);
    btn.addEventListener('click', () => {
      const isText = inp.type === 'text';
      inp.type = isText ? 'password' : 'text';
      btn.textContent = isText ? '👁' : '🙈';
    });
  }
  makeToggle('password', 'pwToggle1');
  makeToggle('confirmPassword', 'pwToggle2');

  // Password strength
  const pwInput   = document.getElementById('password');
  const fillEl    = document.getElementById('strengthFill');
  const labelEl   = document.getElementById('strengthLabel');
  const levels = [
    { min: 0,  pct: 0,   color: 'transparent', text: '' },
    { min: 1,  pct: 25,  color: '#e74c3c',      text: 'Weak' },
    { min: 4,  pct: 50,  color: '#e67e22',      text: 'Fair' },
    { min: 6,  pct: 75,  color: '#f1c40f',      text: 'Good' },
    { min: 10, pct: 100, color: '#27ae60',       text: 'Strong' },
  ];
  pwInput.addEventListener('input', () => {
    const v = pwInput.value;
    let score = v.length;
    if (/[A-Z]/.test(v)) score += 2;
    if (/[0-9]/.test(v)) score += 2;
    if (/[^A-Za-z0-9]/.test(v)) score += 3;
    let lv = levels[0];
    for (const l of levels) { if (score >= l.min) lv = l; }
    fillEl.style.width = lv.pct + '%';
    fillEl.style.background = lv.color;
    labelEl.textContent = lv.text;
    labelEl.style.color = lv.color;
  });
</script>
</body>
</html>