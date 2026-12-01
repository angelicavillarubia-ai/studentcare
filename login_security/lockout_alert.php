<?php
/**
 * Owner security emails for account lockout tiers.
 * Include after the database connection is available. Sends once at tiers 1-3
 * (3, 6 and 9 failures); later tier-3 lockouts do not generate duplicate mail.
 */
require_once __DIR__ . "/seed.php";
require_once __DIR__ . "/lockout.php";
require_once __DIR__ . "/../shared/includes/security_log.php";
require_once __DIR__ . "/../shared/includes/mailer.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as LockoutMailException;

/** Build the Forgot Password URL at this installation's root. */
function lockout_alert_forgot_url(): string
{
    $host = (string) ($_SERVER["HTTP_HOST"] ?? "");
    // Do not reflect malformed or header-injected hosts into the email.
    if ($host === "" || !preg_match('/\A[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z/', $host)) {
        return "";
    }
    $https = (!empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off");
    $scheme = $https ? "https" : "http";
    $scriptDir = str_replace("\\", "/", dirname((string) ($_SERVER["SCRIPT_NAME"] ?? "/login.php")));
    $root = rtrim($scriptDir, "/.");
    if ($root === "") {
        $root = "";
    }
    return $scheme . "://" . $host . $root . "/forgot_password/forgot_password.php";
}

/** @return array{ok:bool,error:string} */
function send_lockout_alert_email(
    string $toEmail,
    string $toName,
    int $tier,
    int $failures,
    int $lockSeconds,
    string $ip,
    string $browser
): array {
    $configFile = dirname(__DIR__) . "/shared/includes/config.local.php";
    if (!is_file($configFile)) {
        error_log("Student Care: config.local.php is missing (SMTP not configured).");
        return ["ok" => false, "error" => "Email is not set up yet."];
    }
    $cfg = require $configFile;
    if (!otp_mail_load_phpmailer()) {
        error_log("Student Care: PHPMailer library not found.");
        return ["ok" => false, "error" => "Email is not set up yet."];
    }

    $safeName = htmlspecialchars($toName, ENT_QUOTES, "UTF-8");
    $safeIp = htmlspecialchars($ip !== "" ? $ip : "unknown", ENT_QUOTES, "UTF-8");
    $browser = substr($browser, 0, 200);
    $safeBrowser = htmlspecialchars($browser !== "" ? $browser : "unknown", ENT_QUOTES, "UTF-8");
    $phtNow = new DateTimeImmutable("now", new DateTimeZone("Asia/Manila"));
    $time = $phtNow->format("Y-m-d g:i:s A") . " PHT";
    $forgotUrl = lockout_alert_forgot_url();
    $safeForgotUrl = htmlspecialchars($forgotUrl, ENT_QUOTES, "UTF-8");
    $htmlLink = $forgotUrl !== ""
        ? '<a href="' . $safeForgotUrl . '">Forgot Password</a>'
        : "Forgot Password page on the Student Care sign-in screen";
    $textLink = $forgotUrl !== "" ? $forgotUrl : "Forgot Password page on the Student Care sign-in screen";

    $html = "<div style=\"font-family:Arial,sans-serif\">"
        . "<h2>Student Care - Security alert</h2>"
        . "<p>Hello {$safeName},</p>"
        . "<p>We detected failed sign-in attempts on your account. Your account reached lockout level {$tier}.</p>"
        . "<table cellpadding=\"4\" style=\"border-collapse:collapse\">"
        . "<tr><td><strong>Failed attempts</strong></td><td>{$failures}</td></tr>"
        . "<tr><td><strong>Lockout duration</strong></td><td>{$lockSeconds} seconds</td></tr>"
        . "<tr><td><strong>Date and time</strong></td><td>{$time}</td></tr>"
        . "<tr><td><strong>IP address</strong></td><td>{$safeIp}</td></tr>"
        . "<tr><td><strong>Browser/device</strong></td><td>{$safeBrowser}</td></tr>"
        . "</table>"
        . "<p>If this was not you, reset your password now using {$htmlLink}.</p>"
        . "<p>This message does not include any password you or someone else entered.</p>"
        . "</div>";
    $text = "Student Care - Failed sign-in attempts on your account\n\n"
        . "Your account reached lockout level {$tier}.\n"
        . "Failed attempts: {$failures}\nLockout duration: {$lockSeconds} seconds\n"
        . "Date and time: {$time}\nIP address: " . ($ip !== "" ? $ip : "unknown")
        . "\nBrowser/device: " . ($browser !== "" ? $browser : "unknown") . "\n\n"
        . "If this was not you, reset your password now: {$textLink}\n"
        . "This message does not include any password you or someone else entered.\n";

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $cfg["host"];
        $mail->Port = (int) $cfg["port"];
        $mail->SMTPAuth = (bool) ($cfg["auth"] ?? true);
        $mail->Username = $cfg["username"] ?? "";
        $mail->Password = $cfg["password"] ?? "";
        $mail->SMTPSecure = $cfg["encryption"] ?? "";
        $mail->SMTPAutoTLS = ($cfg["encryption"] ?? "") !== "";
        $mail->Timeout = 8;
        $mail->CharSet = "UTF-8";
        $mail->setFrom($cfg["from_email"], $cfg["from_name"] ?? "Student Care");
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = "Student Care - Failed sign-in attempts on your account (level {$tier})";
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->send();
        return ["ok" => true, "error" => ""];
    } catch (LockoutMailException $e) {
        error_log("Student Care lockout-alert mail error: " . $e->getMessage());
        return ["ok" => false, "error" => "Email could not be sent."];
    }
}

/** Call immediately after lockout_register_failure(). */
function lockout_alert_after_failure(
    mysqli $conn,
    string $usernameTyped,
    ?int $userId,
    array $res,
    bool $logTierEvent = true
): void {
    $lockSeconds = (int) ($res["lock_seconds"] ?? 0);
    if ($lockSeconds <= 0) {
        return;
    }
    $fails = (int) ($res["fails"] ?? 0);
    $maxTier = count(LOCK_TIER_SECONDS);
    $tier = min((int) ceil($fails / LOCK_EVERY), $maxTier);
    if ($logTierEvent) {
        security_log_event($conn, "LOCKOUT_TIER_" . $tier, $usernameTyped, $userId, [
            "failures" => $fails,
            "seconds" => $lockSeconds,
        ]);
    }
    // Send only on first reaching each tier: 3, 6, and 9 failures.
    if ($fails > LOCK_EVERY * $maxTier || $userId === null || $userId <= 0) {
        return;
    }
    try {
        $stmt = $conn->prepare("SELECT name, email FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $owner = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$owner || empty($owner["email"])) {
            return;
        }
        $sent = send_lockout_alert_email(
            (string) $owner["email"],
            (string) $owner["name"],
            $tier,
            $fails,
            $lockSeconds,
            (string) (security_client_ip() ?? ""),
            (string) ($_SERVER["HTTP_USER_AGENT"] ?? "")
        );
        if ($sent["ok"]) {
            security_log_event($conn, "ALERT_EMAIL_SENT", $usernameTyped, $userId, ["alert" => "lockout_tier_" . $tier]);
        }
    } catch (Throwable $e) {
        // Email delivery failures must not change the sign-in response.
        error_log("Student Care lockout alert failed: " . $e->getMessage());
    }
}

/** Wrong login OTPs count as failed sign-ins, like wrong passwords. */
function otp_failure_register(mysqli $conn, array $user): void
{
    $userId = (int) $user["id"];
    $res = lockout_register_failure($conn, (string) $user["username"]);
    security_record_ip_failure($conn, (string) $user["username"], $userId);
    lockout_alert_after_failure($conn, (string) $user["username"], $userId, $res, true);
}
