<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

require_once '../../config/database.php';

$db = (new Database())->connect();

if (!isset($_SESSION['dms_temp_user_id'])) {
    header("Location: login.php");
    exit;
}

$error   = '';
$success = '';

if (isset($_SESSION['dms_otp_message'])) {
    $success = $_SESSION['dms_otp_message'];
    unset($_SESSION['dms_otp_message']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entered_otp = trim($_POST['otp'] ?? '');
    $user_id     = $_SESSION['dms_temp_user_id'];

    $stmt = $db->prepare("SELECT * FROM users WHERE id = :id AND is_active = 1 LIMIT 1");
    $stmt->execute([':id' => $user_id]);
    $user = $stmt->fetch();

    if ($user) {
        if (strtotime($user['otp_expiry']) < time()) {
            $error = "OTP has expired. Please log in again.";
        } elseif ($user['otp'] === $entered_otp) {
            // ── Set full session ──
            $_SESSION['dms_logged_in'] = true;
            $_SESSION['dms_user_id']   = $user['id'];
            $_SESSION['dms_username']  = $user['username'];
            $_SESSION['dms_name']      = $user['name'];
            $_SESSION['dms_role']      = $_SESSION['dms_temp_role'] ?? $user['role'];

            // Clear temp
            unset(
                $_SESSION['dms_temp_user_id'],
                $_SESSION['dms_temp_username'],
                $_SESSION['dms_temp_name'],
                $_SESSION['dms_temp_role']
            );

            // Clear OTP
            $db->prepare("UPDATE users SET otp = NULL, otp_expiry = NULL WHERE id = :id")
               ->execute([':id' => $user['id']]);

            header("Location: /DMS/public/index.php");
            exit;
        } else {
            $error = "Invalid OTP. Please try again.";
        }
    } else {
        $error = "User not found. Please log in again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP — Document Management System</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --orange: #F28C1A; --blue: #0A2E57;
            --orange-light: #F9A94B; --blue-light: #1A4A7A;
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'DM Sans', sans-serif; min-height: 100vh;
            display: flex; align-items: stretch; background: var(--blue); overflow: hidden;
        }
        .panel-left {
            flex: 1;
            background: linear-gradient(145deg, var(--blue) 0%, #0d3a6e 40%, #1a5296 100%);
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            padding: 60px 50px; position: relative; overflow: hidden;
        }
        .panel-left::before {
            content: ''; position: absolute; width: 420px; height: 420px; border-radius: 50%;
            background: radial-gradient(circle, rgba(242,140,26,0.18) 0%, transparent 70%);
            top: -80px; left: -80px;
        }
        .panel-left::after {
            content: ''; position: absolute; width: 300px; height: 300px; border-radius: 50%;
            background: radial-gradient(circle, rgba(242,140,26,0.12) 0%, transparent 70%);
            bottom: -60px; right: -40px;
        }
        .accent-bar { position: absolute; top: 0; left: 0; right: 0; height: 5px; background: linear-gradient(90deg, var(--orange), var(--orange-light)); }
        .dot-grid { position: absolute; top: 30px; right: 30px; width: 120px; height: 120px; background-image: radial-gradient(circle, rgba(255,255,255,0.12) 1.5px, transparent 1.5px); background-size: 16px 16px; }
        .dot-grid-bottom { position: absolute; bottom: 30px; left: 30px; width: 100px; height: 100px; background-image: radial-gradient(circle, rgba(242,140,26,0.25) 1.5px, transparent 1.5px); background-size: 14px 14px; }
        .left-content { position: relative; z-index: 2; text-align: center; }
        .brand-logo { width: 110px; height: 110px; border-radius: 50%; background: rgba(255,255,255,0.08); border: 3px solid rgba(242,140,26,0.5); display: flex; align-items: center; justify-content: center; margin: 0 auto 32px; box-shadow: 0 0 0 8px rgba(242,140,26,0.08), 0 20px 40px rgba(0,0,0,0.3); overflow: hidden; }
        .brand-logo img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
        .brand-name { font-family: 'DM Serif Display', serif; font-size: 34px; color: #fff; line-height: 1.15; margin-bottom: 10px; letter-spacing: -0.01em; }
        .brand-name span { color: var(--orange); font-style: italic; }
        .brand-tagline { font-size: 13px; color: rgba(255,255,255,0.5); font-weight: 400; letter-spacing: 0.07em; text-transform: uppercase; margin-bottom: 44px; }
        .feature-list { list-style: none; text-align: left; display: flex; flex-direction: column; gap: 14px; }
        .feature-list li { display: flex; align-items: center; gap: 12px; font-size: 14px; color: rgba(255,255,255,0.7); }
        .feature-list li::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--orange); flex-shrink: 0; box-shadow: 0 0 8px rgba(242,140,26,0.6); }
        .divider-shape { position: absolute; top: 0; right: -1px; bottom: 0; width: 70px; background: linear-gradient(135deg, transparent 49%, #f5f5f7 50%); z-index: 10; }
        .panel-right { width: 480px; flex-shrink: 0; background: #f5f5f7; display: flex; align-items: center; justify-content: center; padding: 60px 50px; position: relative; }
        .panel-right::before { content: ''; position: absolute; bottom: 0; right: 0; width: 200px; height: 200px; background: linear-gradient(135deg, transparent 60%, rgba(242,140,26,0.06) 100%); }
        .panel-right::after { content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 4px; background: linear-gradient(90deg, var(--orange), var(--orange-light)); }
        .form-wrapper { width: 100%; max-width: 340px; position: relative; z-index: 2; animation: slideUp 0.5s ease both; }
        @keyframes slideUp { from { opacity:0; transform: translateY(20px); } to { opacity:1; transform: translateY(0); } }
        .otp-icon { width: 80px; height: 80px; border-radius: 50%; background: linear-gradient(135deg, var(--blue), var(--blue-light)); display: flex; align-items: center; justify-content: center; margin: 0 auto 24px; box-shadow: 0 8px 24px rgba(10,46,87,0.25); }
        .otp-icon svg { width: 38px; height: 38px; color: #fff; }
        .form-title { font-family: 'DM Serif Display', serif; font-size: 26px; color: var(--blue); text-align: center; margin-bottom: 6px; }
        .form-subtitle { font-size: 13px; color: #999; text-align: center; margin-bottom: 32px; line-height: 1.6; }
        .alert { border-radius: 10px; padding: 11px 16px; font-size: 13px; font-weight: 500; margin-bottom: 20px; border-left-width: 3px; border-left-style: solid; }
        .alert-error   { background: #fce4ec; color: #c62828; border-color: #c62828; }
        .alert-success { background: #e8f5e9; color: #2e7d32; border-color: #2e7d32; }
        .otp-input-wrap { margin-bottom: 20px; }
        .otp-input { width: 100%; padding: 16px; border: 1.5px solid #e0e0e0; border-radius: 14px; font-size: 32px; font-weight: 700; font-family: 'DM Sans', sans-serif; text-align: center; letter-spacing: 14px; color: var(--blue); background: #fff; outline: none; transition: border-color 0.2s, box-shadow 0.2s; }
        .otp-input:focus { border-color: var(--orange); box-shadow: 0 0 0 3px rgba(242,140,26,0.12); }
        .otp-input::placeholder { color: #ddd; letter-spacing: 10px; font-size: 24px; }
        .otp-timer { text-align: center; font-size: 13px; color: #aaa; margin-bottom: 20px; }
        .otp-timer span { color: var(--orange); font-weight: 600; }
        .btn-submit { width: 100%; padding: 13px; background: linear-gradient(135deg, var(--orange) 0%, #e07810 100%); color: #fff; border: none; border-radius: 12px; font-size: 15px; font-weight: 700; font-family: 'DM Sans', sans-serif; cursor: pointer; letter-spacing: 0.03em; transition: opacity 0.2s, transform 0.15s, box-shadow 0.2s; box-shadow: 0 6px 20px rgba(242,140,26,0.35); }
        .btn-submit:hover { opacity: 0.92; transform: translateY(-1px); box-shadow: 0 10px 28px rgba(242,140,26,0.45); }
        .btn-submit:active { transform: translateY(0); }
        .otp-links { display: flex; justify-content: center; align-items: center; gap: 16px; margin-top: 22px; font-size: 13px; }
        .otp-links a { color: var(--blue); font-weight: 600; text-decoration: none; transition: color 0.2s; }
        .otp-links a:hover { color: var(--orange); }
        .otp-links .sep { color: #ddd; }
        @media (max-width: 768px) { .panel-left { display: none; } .panel-right { width: 100%; padding: 40px 28px; } }
    </style>
</head>
<body>

<!-- LEFT PANEL -->
<div class="panel-left">
    <div class="accent-bar"></div>
    <div class="dot-grid"></div>
    <div class="dot-grid-bottom"></div>
    <div class="left-content">
        <div class="brand-logo">
            <img src="/DMS/images/logo.jpg" alt="OCD Logo">
        </div>
        <h1 class="brand-name">Document<br><span>Management</span></h1>
        <p class="brand-tagline">Secure · Organized · Accessible</p>
        <ul class="feature-list">
            <li>Centralized document repository</li>
            <li>Role-based access control</li>
            <li>Secure OTP-based authentication</li>
            <li>Version tracking &amp; audit logs</li>
        </ul>
    </div>
    <div class="divider-shape"></div>
</div>

<!-- RIGHT PANEL -->
<div class="panel-right">
    <div class="form-wrapper">
        <div class="otp-icon">
            <svg fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                <polyline points="22,6 12,13 2,6"/>
            </svg>
        </div>
        <h2 class="form-title">Check Your Email</h2>
        <p class="form-subtitle">A 6-digit verification code was sent to your email address. Enter it below to continue.</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="otp-input-wrap">
                <input type="text" name="otp" class="otp-input"
                       placeholder="000000" maxlength="6"
                       pattern="[0-9]{6}" inputmode="numeric"
                       required autofocus autocomplete="one-time-code">
            </div>
            <div class="otp-timer">
                Code expires in <span id="countdown">10:00</span>
            </div>
            <button type="submit" class="btn-submit">Verify Code</button>
        </form>

        <div class="otp-links">
            <a href="resend-otp.php">Resend Code</a>
            <span class="sep">|</span>
            <a href="login.php">Back to Login</a>
        </div>
    </div>
</div>

<script>
let seconds = 600;
const el = document.getElementById('countdown');
const timer = setInterval(() => {
    seconds--;
    if (seconds <= 0) {
        clearInterval(timer);
        el.textContent = 'Expired';
        el.style.color = '#c62828';
        return;
    }
    const m = String(Math.floor(seconds / 60)).padStart(2, '0');
    const s = String(seconds % 60).padStart(2, '0');
    el.textContent = `${m}:${s}`;
}, 1000);
document.querySelector('.otp-input').addEventListener('input', function() {
    this.value = this.value.replace(/[^0-9]/g, '');
});
</script>
</body>
</html>
