<?php
require_once __DIR__ . "/shared/includes/session.php";
start_app_session();
require_once __DIR__ . "/shared/includes/otp.php";       // also sets the timezone
require_once __DIR__ . "/login_security/seed.php";
require_once __DIR__ . "/login_security/lockout.php";
require_once __DIR__ . "/shared/includes/security_log.php";
require_once __DIR__ . "/captcha/captcha.php";
require_once __DIR__ . "/login_security/lockout_alert.php";

$conn = new mysqli(
    "localhost",
    "root",
    "",
    "student_care_db",
);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

const LOGIN_WRONG_USERNAME_MSG = "Username not found.";
const LOGIN_WRONG_PASSWORD_MSG = "Incorrect password.";

if (empty($_SESSION["csrf"])) { $_SESSION["csrf"] = bin2hex(random_bytes(32)); }

$error = "";
$success = "";
$username = "";

function log_attempt($who, $status, $outcome) {
    $line = sprintf(
        "%s | %s | %d | %s\n",
        date("Y-m-d H:i:s"),
        $who,
        $status,
        $outcome
    );
    file_put_contents(__DIR__ . "/attempts.log", $line, FILE_APPEND | LOCK_EX);
}

/** Send the browser back to login.php (so a refresh never re-submits the form). */
function back_to_login(mysqli $conn): void
{
    $conn->close();
    header("Location: login.php");
    exit();
}

// Flash messages (set by signup, verify_otp or an earlier attempt)
if (isset($_SESSION["success"])) {
    $success = $_SESSION["success"];
    unset($_SESSION["success"]);
}
if (isset($_SESSION["error"])) {
    $error = $_SESSION["error"];
    unset($_SESSION["error"]);
}
if (isset($_GET["timeout"]) && $error === "") {
    $error = "You were logged out after " . IDLE_MINUTES . " seconds of inactivity. Please log in again.";
}

/* ======================= LOG-IN PROCESS (POST) ======================= */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION["csrf"], (string) ($_POST["csrf"] ?? ""))) {
        http_response_code(403);
        security_log_event($conn, "CSRF_REJECTED", (string) ($_POST["username"] ?? ""), null, ["form" => "login"]);
        $_SESSION["error"] = "Your session expired. Please try again.";
        back_to_login($conn);
    }
    $usernameTyped = (string) ($_POST["username"] ?? "");
    $username = trim($usernameTyped);
    $password = $_POST["password"] ?? "";

    /* 1) CAPTCHA - checked on the server first.
          A wrong CAPTCHA is NOT counted as a failed log-in (nobody can lock
          someone else's account with it) but it is logged for the monitor. */
    if (!captcha_check("login", $_POST["captcha"] ?? "")) {
        http_response_code(400);
        log_attempt($username, 400, "CAPTCHA_FAILED");
        security_log_event($conn, "CAPTCHA_FAILED", $username, null, ["form" => "login"]);
        $_SESSION["error"] = "Incorrect CAPTCHA. Please try again with the new image.";
        back_to_login($conn);
    }

    /* 2) IP-wide block (across all usernames), enforced server-side. */
    $ipBlock = security_ip_block_status($conn);
    if ($ipBlock["blocked"]) {
        http_response_code(429);
        $_SESSION["error"] = "Too many sign-in attempts from this network. Please wait " . $ipBlock["remaining"] . " seconds.";
        back_to_login($conn);
    }

    /* 3) All fields required */
    if ($username === "" || $password === "") {
        $_SESSION["error"] = "Username, password and CAPTCHA are all required.";
        back_to_login($conn);
    }

    /* 3) Seeded lengths and character rules (these are format errors, not
          failed log-ins: such a username can never exist, so they are not counted) */
    $problem = username_problem($username);
    if ($problem === "" && (strlen($password) < PASSWORD_MIN || strlen($password) > PASSWORD_MAX)) {
        $problem = "Password must be " . PASSWORD_MIN . "-" . PASSWORD_MAX . " characters.";
    }
    if ($problem !== "") {
        log_attempt($username, 400, "FORMAT_REJECTED");
        $_SESSION["error"] = $problem;
        back_to_login($conn);
    }

    // Remember who was being tried, so a reload can still show the lock countdown
    $_SESSION["last_username"] = $username;

    /* 4) Lockout check - by USERNAME, on the server, before the password is looked at */
    $state = lockout_status($conn, $username);
    if ($state["remaining"] > 0) {
        http_response_code(429);
        log_attempt($username, 429, "BLOCKED_WHILE_LOCKED");
        back_to_login($conn);                       // the page shows the countdown
    }

   