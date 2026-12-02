<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();

// Must have a pending user in session
if (!isset($_SESSION['pending_user'])) {
    header('Location: /auth/login.php');
    exit;
}

// 2FA is ONLY for Google/OAuth logins — password logins are redirected away
if (($_SESSION['pending_user']['source'] ?? '') !== 'google') {
    header('Location: /auth/login.php');
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../config/mail.php';           // 1. Load the mail function first
require_once __DIR__ . '/../includes/auth_helpers.php'; // 2. Then load the helper that uses it

$pending = $_SESSION['pending_user'];
$statusMessage = '';
$errorMessage = '';

// --- Role-based redirect helper ---
// Used after successful OTP verification if finalize_login() does not handle it
function redirect_by_role(string $role): void {
    switch ($role) {
        case 'admin':
            header("Location: /admin/dashboard.php");
            break;
        case 'user':
        default:
            header("Location: /index.php");
            break;
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['resend'])) {
        $result = create_and_send_login_otp($conn, $pending);
        if ($result['success']) {
            $statusMessage = $result['message'];
        } else {
            $errorMessage = $result['message'];
        }
    } else {
        $code = trim($_POST['code'] ?? '');
        $otpIdentifier = (string) $pending['id'];
        if ($code === '') {
            $errorMessage = 'Enter the 6-digit code we emailed you.';
        } elseif (!preg_match('/^\d{6}$/', $code)) {
            $errorMessage = 'Codes are 6 digits. Check the email and try again.';
        } else {
            if (verify_login_otp($conn, (int) $pending['id'], $code)) {
                record_login_attempt($conn, $otpIdentifier, 'otp', true);

                // finalize_login() sets the session, logs the login, and redirects by role.
                finalize_login($conn, $pending);
            } else {
                record_login_attempt($conn, $otpIdentifier, 'otp', false);
                $errorMessage = 'Invalid or expired code. Please check your email and try again.';
            }
        }
    }
} else {
    // First page load — send OTP automatically
    $result = create_and_send_login_otp($conn, $pending);
    if ($result['success']) {
        $statusMessage = $result['message'];
    } else {
        $errorMessage = $result['message'];
    }
}

$conn->close();
$maskedEmail = mask_email($pending['email'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification — Bigasify</title>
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
            display: flex; align-items: center; justify-content: center;
            min-height: 100vh; padding: 24px;
        }
        .container { width: 100%; }
        .card {
            max-width: 440px; margin: 0 auto;
            background: var(--white); border-radius: 20px;
            box-shadow: 0 20px 60px rgba(44,26,14,.12);
            animation: riseIn .5s cubic-bezier(.16,1,.3,1) both;
        }
        @keyframes riseIn { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
        .title {
            font-family: 'Playfair Display', serif;
            font-size: 1.6rem; font-weight: 800; color: var(--earth);
            margin-bottom: 8px !important;
        }
        .card p { font-size: 13.5px; color: var(--ash); line-height: 1.6; }
        .field label {
            display: block; font-size: 12px; font-weight: 600;
            letter-spacing: .4px; color: var(--char);
            text-transform: uppercase; margin-bottom: 7px;
        }
        .field input {
            width: 100%; padding: 13px 16px;
            border: 1.5px solid var(--smoke); border-radius: 12px;
            font-family: 'DM Sans', sans-serif; font-size: 18px; letter-spacing: 4px;
            text-align: center; color: var(--earth); background: var(--fog); outline: none;
            transition: border-color .2s, background .2s, box-shadow .2s;
        }
        .field input:focus {
            border-color: var(--grain); background: var(--white);
            box-shadow: 0 0 0 3px rgba(184,137,42,.12);
        }
        .btn {
            padding: 13px; border: none; border-radius: 12px;
            font-family: 'DM Sans', sans-serif; font-size: 14.5px; font-weight: 700;
            cursor: pointer; transition: opacity .2s, transform .15s;
            background: linear-gradient(135deg, var(--grain) 0%, var(--bark) 100%);
            color: #fff; box-shadow: 0 8px 20px rgba(122,79,30,.3);
        }
        .btn:hover { opacity: .92; transform: translateY(-1px); }
        .btn.outline {
            background: transparent; color: var(--grain);
            border: 1.5px solid var(--straw); box-shadow: none;
        }
        .btn.outline:hover { background: var(--fog); }
    </style>
</head>
<body>
    <main class="container" style="max-width:440px; margin:40px auto;">
        <div class="card" style="padding:32px;">
            <h3 class="title" style="text-align:center;">Check Your Email</h3>
            <p style="text-align:center; opacity:.75;">
                We sent a 6-digit security code to <strong><?= htmlspecialchars($maskedEmail) ?></strong>.
                Enter the code below to continue.
            </p>

            <?php if ($statusMessage): ?>
                <p style="color:#1e8449; text-align:center;"><?= htmlspecialchars($statusMessage) ?></p>
            <?php endif; ?>
            <?php if ($errorMessage): ?>
                <p style="color:#c0392b; text-align:center;"><?= htmlspecialchars($errorMessage) ?></p>
            <?php endif; ?>

            <form method="post">
                <div class="field" style="margin:20px 0;">
                    <label for="code">Verification Code</label>
                    <input type="text" id="code" name="code" required pattern="\d{6}" placeholder="123456" inputmode="numeric" autocomplete="one-time-code">
                </div>
                <button class="btn" type="submit" style="width:100%;">Verify &amp; Continue</button>
            </form>

            <form method="post" style="margin-top:16px; text-align:center;">
                <input type="hidden" name="resend" value="1">
                <button class="btn outline" type="submit" style="width:100%;">Resend Code</button>
            </form>

            <p style="text-align:center; margin-top:12px; opacity:.7;">
                Tip: check your spam or promotions folder if you don't see the email.
            </p>

            <p style="text-align:center; margin-top:8px;">
                <a href="/auth/login.php" style="color:var(--grain); font-weight:600; font-size:.9rem;">← Back to Login</a>
            </p>
        </div>
    </main>
</body>
</html>