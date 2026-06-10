<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
session_start();

require_once '../../config/database.php';
require_once '../../config/email.php';

$db = (new Database())->connect();

if (isset($_SESSION['dms_logged_in']) && $_SESSION['dms_logged_in'] === true) {
    header("Location: /DMS/public/index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $db->prepare("SELECT * FROM users WHERE username = :u AND is_active = 1 LIMIT 1");
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if ($user && hash('sha256', $password) === $user['password']) {
        $otp        = sprintf("%06d", mt_rand(0, 999999));
        $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        $db->prepare("UPDATE users SET otp=:otp, otp_expiry=:exp WHERE id=:id")
           ->execute([':otp' => $otp, ':exp' => $otp_expiry, ':id' => $user['id']]);

        if (sendOTPEmail($user['email'], $otp)) {
            $_SESSION['dms_temp_user_id']     = $user['id'];
            $_SESSION['dms_temp_username']    = $user['username'];
            $_SESSION['dms_temp_name']        = $user['name'];
            $_SESSION['dms_temp_role']        = $user['role'];
            header("Location: verify-otp.php");
            exit;
        } else {
            $error = "Failed to send OTP. Please try again.";
        }
    } else {
        $error = "Invalid username or password, or account is inactive.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Document Management System</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --orange: #F28C1A;
            --blue:   #0A2E57;
            --orange-light: #F9A94B;
            --blue-light:   #1A4A7A;
            --white: #ffffff;
        }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'DM Sans', sans-serif;
            min-height: 100vh; display: flex;
            align-items: stretch; background: var(--blue); overflow: hidden;
        }

        /* ── LEFT PANEL ── */
        .panel-left {
            flex: 1;
            background: linear-gradient(145deg, var(--blue) 0%, #0d3a6e 40%, #1a5296 100%);
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            padding: 60px 50px; position: relative; overflow: hidden;
        }
        .panel-left::before {
            content: ''; position: absolute;
            width: 420px; height: 420px; border-radius: 50%;
            background: radial-gradient(circle, rgba(242,140,26,0.18) 0%, transparent 70%);
            top: -80px; left: -80px;
        }
        .panel-left::after {
            content: ''; position: absolute;
            width: 300px; height: 300px; border-radius: 50%;
            background: radial-gradient(circle, rgba(242,140,26,0.12) 0%, transparent 70%);
            bottom: -60px; right: -40px;
        }
        .accent-bar {
            position: absolute; top: 0; left: 0; right: 0; height: 5px;
            background: linear-gradient(90deg, var(--orange), var(--orange-light));
        }
        .dot-grid {
            position: absolute; top: 30px; right: 30px;
            width: 120px; height: 120px;
            background-image: radial-gradient(circle, rgba(255,255,255,0.12) 1.5px, transparent 1.5px);
            background-size: 16px 16px;
        }
        .dot-grid-bottom {
            position: absolute; bottom: 30px; left: 30px;
            width: 100px; height: 100px;
            background-image: radial-gradient(circle, rgba(242,140,26,0.25) 1.5px, transparent 1.5px);
            background-size: 14px 14px;
        }
        .left-content { position: relative; z-index: 2; text-align: center; }
        .brand-logo {
            width: 110px; height: 110px; border-radius: 50%;
            background: rgba(255,255,255,0.08);
            border: 3px solid rgba(242,140,26,0.5);
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 32px;
            box-shadow: 0 0 0 8px rgba(242,140,26,0.08), 0 20px 40px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        .brand-logo img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
        .brand-name {
            font-family: 'DM Serif Display', serif;
            font-size: 34px; color: var(--white);
            line-height: 1.15; margin-bottom: 10px; letter-spacing: -0.01em;
        }
        .brand-name span { color: var(--orange); font-style: italic; }
        .brand-tagline {
            font-size: 13px; color: rgba(255,255,255,0.5);
            font-weight: 400; letter-spacing: 0.07em;
            text-transform: uppercase; margin-bottom: 44px;
        }
        .feature-list {
            list-style: none; text-align: left;
            display: flex; flex-direction: column; gap: 14px;
        }
        .feature-list li {
            display: flex; align-items: center; gap: 12px;
            font-size: 14px; color: rgba(255,255,255,0.7);
        }
        .feature-list li::before {
            content: ''; width: 8px; height: 8px; border-radius: 50%;
            background: var(--orange); flex-shrink: 0;
            box-shadow: 0 0 8px rgba(242,140,26,0.6);
        }
        .divider-shape {
            position: absolute; top: 0; right: -1px; bottom: 0; width: 70px;
            background: linear-gradient(135deg, transparent 49%, #f5f5f7 50%);
            z-index: 10;
        }

        /* ── RIGHT PANEL ── */
        .panel-right {
            width: 480px; flex-shrink: 0; background: #f5f5f7;
            display: flex; align-items: center; justify-content: center;
            padding: 60px 50px; position: relative;
        }
        .panel-right::before {
            content: ''; position: absolute; bottom: 0; right: 0;
            width: 200px; height: 200px;
            background: linear-gradient(135deg, transparent 60%, rgba(242,140,26,0.06) 100%);
        }
        .panel-right::after {
            content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 4px;
            background: linear-gradient(90deg, var(--orange), var(--orange-light));
        }
        .form-wrapper {
            width: 100%; max-width: 340px;
            position: relative; z-index: 2;
            animation: slideUp 0.5s ease both;
        }
        @keyframes slideUp {
            from { opacity:0; transform: translateY(20px); }
            to   { opacity:1; transform: translateY(0); }
        }
        .form-logo {
            width: 72px; height: 72px; border-radius: 50%;
            overflow: hidden; margin: 0 auto 24px;
            box-shadow: 0 8px 24px rgba(10,46,87,0.25);
        }
        .form-logo img { width: 100%; height: 100%; object-fit: cover; }
        .form-title {
            font-family: 'DM Serif Display', serif;
            font-size: 26px; color: var(--blue);
            text-align: center; margin-bottom: 6px; letter-spacing: -0.01em;
        }
        .form-subtitle { font-size: 13px; color: #999; text-align: center; margin-bottom: 32px; }
        .error-box {
            background: #fce4ec; color: #c62828; border-radius: 10px;
            padding: 11px 16px; font-size: 13px; font-weight: 500;
            margin-bottom: 20px; border-left: 3px solid #c62828;
        }
        .input-group { position: relative; margin-bottom: 16px; }
        .input-group input {
            width: 100%; padding: 13px 44px 13px 16px;
            border: 1.5px solid #e0e0e0; border-radius: 12px;
            font-size: 14px; font-family: 'DM Sans', sans-serif;
            background: #fff; color: #0d0d0d; outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .input-group input:focus {
            border-color: var(--orange);
            box-shadow: 0 0 0 3px rgba(242,140,26,0.12);
        }
        .input-group input::placeholder { color: #bbb; }
        .input-icon {
            position: absolute; right: 14px; top: 50%;
            transform: translateY(-50%); color: #ccc;
            width: 18px; height: 18px; cursor: pointer; transition: color 0.2s;
        }
        .input-icon:hover { color: var(--orange); }
        .btn-login {
            width: 100%; padding: 13px;
            background: linear-gradient(135deg, var(--orange) 0%, #e07810 100%);
            color: #fff; border: none; border-radius: 12px;
            font-size: 15px; font-weight: 700;
            font-family: 'DM Sans', sans-serif;
            cursor: pointer; letter-spacing: 0.03em; margin-top: 8px;
            transition: opacity 0.2s, transform 0.15s, box-shadow 0.2s;
            box-shadow: 0 6px 20px rgba(242,140,26,0.35);
        }
        .btn-login:hover {
            opacity: 0.92; transform: translateY(-1px);
            box-shadow: 0 10px 28px rgba(242,140,26,0.45);
        }
        .btn-login:active { transform: translateY(0); }
        .form-note {
            text-align: center; margin-top: 24px;
            font-size: 12.5px; color: #bbb; line-height: 1.6;
        }
        .form-note strong { color: #aaa; }
        @media (max-width: 768px) {
            .panel-left  { display: none; }
            .panel-right { width: 100%; padding: 40px 28px; }
        }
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
        <div class="form-logo">
            <img src="/DMS/images/logo.jpg" alt="OCD Logo">
        </div>
        <h2 class="form-title">Welcome Back</h2>
        <p class="form-subtitle">Sign in to access the Document Management System</p>

        <?php if ($error): ?>
            <div class="error-box"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="input-group">
                <input type="text" name="username" placeholder="Username"
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                       required autofocus>
                <svg class="input-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                </svg>
            </div>
            <div class="input-group">
                <input type="password" name="password" id="passwordInput"
                       placeholder="Password" required>
                <svg class="input-icon" id="togglePassword"
                     fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"
                     onclick="togglePwd()">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
            </div>
            <button type="submit" class="btn-login">Login</button>
        </form>

        <p class="form-note">
            <strong>No self-registration.</strong><br>
            Contact your administrator to request access.
        </p>
    </div>
</div>

<script>
function togglePwd() {
    const input = document.getElementById('passwordInput');
    input.type = input.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>
