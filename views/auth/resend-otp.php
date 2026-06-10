<?php
session_start();
require_once '../../config/database.php';
require_once '../../config/email.php';

if (!isset($_SESSION['dms_temp_user_id'])) {
    header("Location: login.php");
    exit;
}

$db      = (new Database())->connect();
$user_id = $_SESSION['dms_temp_user_id'];

$otp        = sprintf("%06d", mt_rand(0, 999999));
$otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

$stmt = $db->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $user_id]);
$user = $stmt->fetch();

if ($user) {
    $db->prepare("UPDATE users SET otp=:otp, otp_expiry=:exp WHERE id=:id")
       ->execute([':otp' => $otp, ':exp' => $otp_expiry, ':id' => $user_id]);

    if (sendOTPEmail($user['email'], $otp)) {
        $_SESSION['dms_otp_message'] = '✅ A new OTP has been sent to your email.';
    } else {
        $_SESSION['dms_otp_message'] = '❌ Failed to resend OTP. Please try again.';
    }
}

header("Location: verify-otp.php");
exit;
