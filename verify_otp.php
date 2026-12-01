<?php
require_once __DIR__ . "/shared/includes/session.php";
/**
 * verify_otp.php - the OTP step for registration and log-in.
 *
 * Rule 7: this step cannot be skipped. login.php / signup.php only put an
 * "otp_pending" marker in the session; the real login session (user_id, role)
 * is created HERE, after the code is correct. Typing a dashboard URL before
 * that finds no session and bounces back to login.php.
 */
start_app_session();
require_once __DIR__ . "/shared/includes/db.php";
require_once __DIR__ . "/shared/includes/otp.php";
require_once __DIR__ . "/login_security/lockout.php";
require_once __DIR__ . "/login_security/lockout_alert.php";

$pending = $_SESSION["otp_pending"] ?? null;
if (
    !is_array($pending)
    || empty($pending["user_id"])
    || !in_array($pending["purpose"] ?? "", ["register", "login", "reset"], true)
) {
    header("Location: login.php");
    exit();
}

$userId  = (int) $pending["user_id"];
$purpose = $pending["purpose"];
$conn    = get_db_connection();

$stmt = $conn->prepare("SELECT id, name, username, email, role, email_verified FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    unset($_SESSION["otp_pending"]);
    header("Location: login.php");
    exit();
}

/**
 * What happens once the OTP step is passed (or skipped by the dev switch).
 * Redirects and exits on success; returns an error message if it cannot continue.
 */
function otp_complete(mysqli $conn, array $user, string $purpose): string
{
    $userId = (int) $user["id"];

    if ($purpose === "register") {
        $up = $conn->prepare("UPDATE users SET email_verified = 1 WHERE id = ?");
        $up->bind_param("i", $userId);
        $up->execute();
        $up->close();
        security_log_event($conn, "ACCOUNT_VERIFIED", $user["username"], $userId, ["purpose" => "register"]);

        unset($_SESSION["otp_pending"]);
        $_SESSION["success"] = "Your account is verified. You can now log in.";
        header("Location: login.php");
        exit();
    }

    if ($purpose === "reset") {
        // Allow the Change Password page (NO log-in session)
        unset($_SESSION["otp_pending"]);
        $_SESSION["reset_ok"] = ["user_id" => $userId, "time" => time()];
        header("Location: forgot_password/change_password.php");
        exit();
    }

    // purpose = login -> NOW the real session is created
    if ((int) $user["email_verified"] !== 1) {
        return "Please verify your account first.";
    }
    session_regenerate_id(true);
    lockout_reset($conn, $user["username"]);   // a successful log-in resets the failure counter
    unset($_SESSION["otp_pending"], $_SESSION["last_username"], $_SESSION["csrf"]);
    $_SESSION["user_id"]       = $userId;
    $_SESSION["last_activity"] = time();       // idle-timeout clock starts now
    $_SESSION["name"]          = $user["name"];
    $_SESSION["email"]         = $user["email"];
    $_SESSION["role"]          = $user["role"];
    security_log_event($conn, "LOGIN_SUCCESS", $user["username"], $userId, ["purpose" => "login"]);

    header("Location: " . ($user["role"] === "administrator"
        ? "admin_dashboard/monitoring.php"
        : "student_dashboard/student_dashboard.php"));
    exit();
}

// CSRF token for the two forms on this page
if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(32));
}

$error   = "";
$info    = "";
if (!empty($_SESSION["otp_notice"])) {
    $error = $_SESSION["otp_notice"];
    unset($_SESSION["otp_notice"]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) {
        http_response_code(403);
        security_log_event($conn, "CSRF_REJECTED", $user["username"] ?? null, $userId, ["form" => "verify_otp"]);
        $error = "Your session expired. Please try again.";
    } else {
        $action = $_POST["action"] ?? "verify";

        /* ---------- RESEND ---------- */
        if ($action === "resend") {
            $sent = otp_issue($conn, $user, $purpose, true);
            if ($sent["ok"]) {
                $info = "A new code has been sent. The previous code no longer works.";
            } else {
                $error = $sent["error"];
            }

        /* ---------- VERIFY ---------- */
        } else {
            $code = preg_replace("/\s+/", "", $_POST["code"] ?? "");

            if (!preg_match("/^\d{6}$/", $code)) {
                $error = "Please enter the 6-digit code.";
            } else {
                $res = otp_verify($conn, $userId, $purpose, $user["email"], $code);

                switch ($res["status"]) {
                    case "ok":
                        $error = otp_complete($conn, $user, $purpose);   // redirects on success
                        break;

                    case "wrong":
                        if ($purpose === "login") { otp_failure_register($conn, $user); }
                        security_log_event($conn, "OTP_FAILED", $user["username"], $userId, ["purpose" => $purpose, "remaining" => $res["remaining"]]);
                        $left = $res["remaining"];
                        $error = "Incorrect code. " . $left . " attempt" . ($left === 1 ? "" : "s") . " left.";
                        break;
                    case "cancelled":
                        if ($purpose === "login") { otp_failure_register($conn, $user); }
                        security_log_event($conn, "OTP_FAILED", $user["username"], $userId, ["purpose" => $purpose, "status" => "cancelled"]);
                        $error = "Too many wrong attempts. This code is cancelled. Please request a new one.";
                        break;
                    case "expired":
                        security_log_event($conn, "OTP_FAILED", $user["username"], $userId, ["purpose" => $purpose, "status" => "expired"]);
                        $error = "This code has expired. Please request a new one.";
                        break;
                    default:
                        $error = "This code is no longer valid. Please request a new one.";
                }
            }
        }
    }
}

// Page state
$active  = otp_active($conn, $userId, $purpose);
$status  = otp_resend_status($conn, $userId, $purpose);
$wait    = $status["wait"];
$capped  = $status["capped"];
$expires = $active ? strtotime($active["expires_at"]) : 0;
$stillValid = $active && $expires > time() && (int) $active["attempts"] < OTP_MAX_WRONG;

$titles = [
    "register" => ["Verify your account", "We sent a 6-digit code to"],
    "login"    => ["Check your email",    "We sent a log-in code to"],
    "reset"    => ["Reset your password", "We sent a password reset code to"],
];
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="shared/assets/site.css">
    <title>Student Care - Verify code</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php require_once __DIR__ . "/shared/includes/layout.php"; render_site_header(); ?>
<div class="main-container">
<section class="auth-section">

    <div class="brand">
        <h2> STUDENT <span>CARE</span> </h2>
        <p> We care. We listen. We help. </p>
    </div>

    <div class="form-card login-card">
        <h2><?php echo htmlspecialchars($titles[$purpose][0]); ?></h2>
        <p class="subtitle">
            <?php echo htmlspecialchars($titles[$purpose][1]); ?>
            <strong><?php echo htmlspecialchars(otp_mask_email($user["email"])); ?></strong>.
            <?php if ($stillValid): ?>
                It expires at <strong><?php echo date("g:i A", $expires); ?></strong>.
            <?php endif; ?>
        </p>

        <?php if ($info !== ""): ?>
            <div class="success-message"><?php echo htmlspecialchars($info); ?></div>
        <?php endif; ?>
        <?php if ($error !== ""): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <?php if (!$stillValid && $error === "" && $info === ""): ?>
            <div class="error-message">This code is no longer valid. Please request a new one.</div>
        <?php endif; ?>

        <form method="POST" action="verify_otp.php" autocomplete="off">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <input type="hidden" name="action" value="verify">

            <div class="form-group">
                <label> 6-digit code </label>
                <div class="input-box">
                    <span class="input-icon"><i class="fa-solid fa-shield-halved"></i></span>
                    <input type="text" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6"
                           placeholder="000000" required autofocus
                           style="letter-spacing:6px;font-size:18px;">
                </div>
            </div>

            <button type="submit" class="primary-btn" <?php echo $stillValid ? "" : "disabled"; ?>>Verify</button>
        </form>

        <form method="POST" action="verify_otp.php" style="margin-top:14px;">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION["csrf"]); ?>">
            <input type="hidden" name="action" value="resend">
            <button type="submit" id="resendBtn" class="primary-btn"
                    style="background:#fff;color:#0f9d6a;border:1px solid #0f9d6a;"
                    <?php echo $wait > 0 ? "disabled" : ""; ?>>Resend code</button>
            <p id="resendNote" class="bottom-text" style="margin-top:8px;">
                <?php if ($capped): ?>
                    Resend limit reached. Try again in <?php echo max(1, (int) ceil($wait / 60)); ?> minute(s).
                <?php endif; ?>
            </p>
        </form>

        <p class="bottom-text"><a href="login.php">Back to log in</a></p>
    </div>
</section>
</div>

<script>
(function () {
    let left = <?php echo (int) $wait; ?>;
    const capped = <?php echo $capped ? "true" : "false"; ?>;
    const btn = document.getElementById("resendBtn");
    const note = document.getElementById("resendNote");
    if (left <= 0 || capped) { return; }
    btn.disabled = true;
    function tick() {
        if (left <= 0) {
            btn.disabled = false;
            note.textContent = "";
            return;
        }
        note.textContent = "You can request a new code in " + left + "s";
        left--;
        setTimeout(tick, 1000);
    }
    tick();
})();
</script>
<script src="shared/assets/loading.js" defer></script>
<?php render_site_footer(); ?>
</body>
</html>