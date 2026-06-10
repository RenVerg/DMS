<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../PHPMailer/src/Exception.php';
require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

function sendOTPEmail($to, $otp) {
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'renvergara22@gmail.com';   // ← your Gmail
        $mail->Password   = 'fnqv hghx swzp dnot'; // ← Gmail App Password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('your_email@gmail.com', 'DMS No-Reply');
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = 'Your DMS Login Verification Code';
        $mail->Body    = "
        <html>
        <body style='font-family:Arial,sans-serif;background:#f0f2f5;padding:40px;'>
          <div style='max-width:480px;margin:0 auto;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08);'>
            <div style='background:linear-gradient(135deg,#0A2E57,#1a5296);padding:32px;text-align:center;'>
              <h2 style='color:#fff;font-size:22px;margin:0;'>Document Management System</h2>
              <p style='color:rgba(255,255,255,0.6);font-size:13px;margin:8px 0 0;'>Login Verification</p>
            </div>
            <div style='padding:36px 32px;'>
              <p style='color:#555;font-size:15px;margin:0 0 24px;'>Your one-time verification code is:</p>
              <div style='background:#f5f5f7;border-radius:12px;padding:24px;text-align:center;letter-spacing:14px;font-size:36px;font-weight:700;color:#0A2E57;'>{$otp}</div>
              <p style='color:#aaa;font-size:13px;margin:20px 0 0;text-align:center;'>This code expires in <strong>10 minutes</strong>. Do not share it with anyone.</p>
            </div>
            <div style='background:#f9f9f9;padding:16px 32px;text-align:center;'>
              <p style='color:#ccc;font-size:12px;margin:0;'>Document Management System &mdash; Civil Defense Philippines</p>
            </div>
          </div>
        </body>
        </html>";

        $mail->send();
        return true;

    } catch (Exception $e) {
        error_log("Mail error: " . $mail->ErrorInfo);
        return false;
    }
}