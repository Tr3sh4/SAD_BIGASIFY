<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/mail.php';

/**
 * Creates and returns a pre-configured PHPMailer instance.
 * Tries SSL/465 first (InfinityFree tends to allow this over STARTTLS/587),
 * with SMTPDebug wired to error_log so failures are diagnosable.
 */
function getMailer() {
    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; // SSL on 465
    $mail->Port       = MAIL_PORT;
    $mail->CharSet    = 'UTF-8';
    $mail->Timeout    = 15; // fail fast instead of hanging if the port is blocked

    // Route PHPMailer's internal debug output into your error log
    $mail->SMTPDebug   = 2; // 0=off, 2=client+server messages
    $mail->Debugoutput = function ($str, $level) {
        error_log("PHPMailer [level $level]: $str");
    };

    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ];

    $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);

    return $mail;
}

/**
 * Sends a standard 6-digit Login OTP email.
 */
function send_otp_email($toEmail, $userName, $code) {
    try {
        $mail = getMailer();
        $mail->addAddress($toEmail, $userName);
        $mail->isHTML(true);
        $mail->Subject = "Your Security Code: $code";
        $mail->Body    = "
            <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #ddd; border-radius: 10px; max-width: 400px;'>
                <h2 style='color: #2c1a0e;'>Verification Code</h2>
                <p>Hi <b>$userName</b>,</p>
                <p>Use the code below to complete your login. It is valid for 10 minutes.</p>
                <h1 style='background: #f9f3e8; padding: 10px; text-align: center; color: #b8892a; letter-spacing: 5px;'>$code</h1>
                <p style='font-size: 12px; color: #7a6a58;'>If you did not request this, please ignore this email.</p>
            </div>";
        $mail->AltBody = "Hi $userName,\n\nYour verification code is: $code\nIt is valid for 10 minutes.";

        return $mail->send();
    } catch (Exception $e) {
        error_log("PHPMailer OTP Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Sends the signup verification OTP. Returns whether the mail server
 * accepted the message, and — when it didn't — whether the rejection looked
 * like "this mailbox doesn't exist" (e.g. Gmail's 550 5.1.1 bounce) so the
 * caller can tell a fake address apart from a temporary mail-relay issue.
 */
function send_signup_otp_email($toEmail, $userName, $code): array {
    try {
        $mail = getMailer();
        $mail->addAddress($toEmail, $userName);
        $mail->isHTML(true);
        $mail->Subject = "Your Bigasify verification code: $code";
        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 500px; margin: auto; border: 1px solid #eee; border-radius: 15px; overflow: hidden;'>
                <div style='background: #7a4f1e; padding: 20px; text-align: center; color: #ffffff;'>
                    <h1 style='margin: 0;'>Bigasify</h1>
                </div>
                <div style='padding: 30px;'>
                    <h2 style='color: #2c1a0e;'>Confirm your email address</h2>
                    <p>Hi $userName,</p>
                    <p>Enter this code to finish creating your account. It's valid for <b>15 minutes</b>.</p>
                    <h1 style='background: #f9f3e8; padding: 14px; text-align: center; color: #b8892a; letter-spacing: 6px; border-radius: 10px;'>$code</h1>
                    <p style='font-size: 12px; color: #7a6a58; margin-top:20px;'>If you didn't try to create a Bigasify account, you can safely ignore this email.</p>
                </div>
                <div style='background: #f9f3e8; padding: 15px; text-align: center; font-size: 12px; color: #7a6a58;'>
                    &copy; " . date('Y') . " Bigasify Premium Wholesale Rice
                </div>
            </div>";
        $mail->AltBody = "Hi $userName,\n\nYour Bigasify verification code is: $code\nIt is valid for 15 minutes.";

        $mail->send();
        return ['success' => true, 'invalid_recipient' => false];
    } catch (Exception $e) {
        $msg = $e->getMessage();
        error_log("PHPMailer Signup OTP Error: " . $msg);
        $invalidRecipient = (bool) preg_match(
            '/(5\.1\.1|does not exist|no such user|user unknown|recipient rejected|mailbox unavailable|invalid recipient|address rejected|550)/i',
            $msg
        );
        return ['success' => false, 'invalid_recipient' => $invalidRecipient];
    }
}

/**
 * Sends a Password Reset Link email.
 * This is used by forgot_password.php
 */
function send_password_reset_email($toEmail, $userName, $resetUrl) {
    try {
        $mail = getMailer();
        $mail->addAddress($toEmail, $userName);
        $mail->isHTML(true);
        $mail->Subject = "Reset your Bigasify password";
        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 500px; margin: auto; border: 1px solid #eee; border-radius: 15px; overflow: hidden;'>
                <div style='background: #7a4f1e; padding: 20px; text-align: center; color: #ffffff;'>
                    <h1 style='margin: 0;'>Bigasify</h1>
                </div>
                <div style='padding: 30px;'>
                    <h2 style='color: #2c1a0e;'>Password Reset Request</h2>
                    <p>Hi $userName,</p>
                    <p>We received a request to reset your password. Click the button below to set a new one. This link is valid for <b>1 hour</b>.</p>
                    <div style='text-align: center; margin: 30px 0;'>
                        <a href='$resetUrl' style='background: #b8892a; color: #ffffff; padding: 15px 25px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block;'>Set New Password →</a>
                    </div>
                    <p style='font-size: 13px; color: #7a6a58;'>If the button above doesn't work, copy and paste this link into your browser:</p>
                    <p style='font-size: 12px; word-break: break-all; color: #b8892a;'>$resetUrl</p>
                </div>
                <div style='background: #f9f3e8; padding: 15px; text-align: center; font-size: 12px; color: #7a6a58;'>
                    &copy; " . date('Y') . " Bigasify Premium Wholesale Rice
                </div>
            </div>";
        $mail->AltBody = "Hi $userName,\n\nClick the link below to reset your password:\n$resetUrl\n\nIf you didn't request this, ignore this email.";

        return $mail->send();
    } catch (Exception $e) {
        error_log("PHPMailer Reset Error: " . $e->getMessage());
        return false;
    }
}