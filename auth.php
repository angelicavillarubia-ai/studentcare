<?php
/**
 * shared/includes/auth.php
 *
 * Server-side access control for every protected page (student, admin, shared).
 * A protected page calls require_login() or require_role() at the very top,
 * BEFORE any HTML is printed. This file now also provides:
 *
 *   - "no-store" cache headers  -> after Log-out, the Back button cannot show
 *                                  a protected page from the browser cache
 *   - idle timeout (seeded, IDLE_MINUTES) enforced on the SERVER
 *   - a small script that warns IDLE_WARN_SECONDS before the timeout and then
 *     logs the user out automatically
 */

require_once __DIR__ . "/db.php";
require_once __DIR__ . "/../../login_security/seed.php";

/** URL path of the project root, e.g. /student_care (pages live one folder below it). */
function app_root(): string
{
    return rtrim(str_replace("\\", "/", dirname(dirname($_SERVER["SCRIPT_NAME"] ?? "/"))), "/");
}

function send_no_cache_headers(): void
{
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    header("Expires: 0");
}

/** One CSRF token per session, shared by every form (key "csrf"). */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf"];
}

/** True if the posted "csrf" field matches the session token. */
function csrf_valid(): bool
{
    return !empty($_SESSION["csrf"]) && hash_equals($_SESSION["csrf"], (string) ($_POST["csrf"] ?? ""));
}

/** Wipes the session completely (data + cookie). */
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $p = session_get_cookie_params();
        setcookie(session_name(), "", time() - 42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
    }
    session_destroy();
}

/**
 * "ok"      logged in and active  (the idle clock is refreshed)
 * "none"    nobody logged in
 * "expired" was logged in but idle too long (the session is destroyed)
 */
function session_state(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION["user_id"])) {
        return "none";
    }
    $now  = time();
    $last = (int) ($_SESSION["last_activity"] ?? $now);
    if ($now - $last > IDLE_MINUTES * 60) {
        destroy_session();
        return "expired";
    }
    $_SESSION["last_activity"] = $now;
    return "ok";
}

/** Adds the idle-warning / auto-logout script just before </body>. */
function inject_idle_script(): void
{
    if (defined("SKIP_IDLE_SCRIPT")) {
        return;
    }
    $cfg = json_encode([
        "idleMs"    => IDLE_MINUTES * 60 * 1000,
        "warnMs"    => IDLE_WARN_SECONDS * 1000,
        "keepalive" => app_root() . "/shared/keepalive.php",
        "logout"    => app_root() . "/shared/logout.php?timeout=1",
    ]);

    $loadingSrc = app_root() . "/shared/assets/loading.js";

    $script = <<<HTML
    <script src="{$loadingSrc}" defer></script>
<div id="idleWarn" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:99999;align-items:center;justify-content:center;font-family:Inter,Arial,sans-serif;">
  <div style="background:#fff;border-radius:14px;padding:26px 28px;max-width:380px;box-shadow:0 20px 50px rgba(0,0,0,.3);text-align:center;">
    <h3 style="margin:0 0 8px;color:#0f172a;">Still there?</h3>
    <p style="margin:0 0 18px;color:#475569;">You will be logged out in <strong id="idleSecs">60</strong> seconds because of inactivity.</p>
    <button id="idleStay" type="button" style="background:#0f9d6a;color:#fff;border:0;border-radius:8px;padding:10px 18px;cursor:pointer;font-weight:600;">Stay signed in</button>
    <button id="idleOut" type="button" style="background:#fff;color:#475569;border:1px solid #cbd5e1;border-radius:8px;padding:10px 18px;cursor:pointer;margin-left:8px;">Log out</button>
  </div>
</div>
<script>
(function () {
    var C = {$cfg};
    var lastActivity = Date.now(), lastPing = Date.now(), warned = false;
    var box = document.getElementById("idleWarn"), secs = document.getElementById("idleSecs");

    function go() { window.location.href = C.logout; }

    function ping() {
        lastPing = Date.now();
        fetch(C.keepalive, {credentials: "same-origin", cache: "no-store"})
            .then(function (r) { if (r.status === 401) { go(); } })   // only when the server says the session ended
            .catch(function () {});
    }

    function activity() {
        if (warned) { return; }                 // after the warning, only the button counts
        lastActivity = Date.now();
        if (Date.now() - lastPing > 15000) { ping(); }
    }
    ["mousemove", "keydown", "click", "scroll", "touchstart"].forEach(function (e) {
        window.addEventListener(e, activity, {passive: true});
    });

    document.getElementById("idleStay").onclick = function () {
        warned = false; box.style.display = "none";
        lastActivity = Date.now(); ping();
    };
    document.getElementById("idleOut").onclick = go;

    setInterval(function () {
        var idle = Date.now() - lastActivity;
        if (idle >= C.idleMs) { go(); return; }
        if (idle >= C.idleMs - C.warnMs) {
            warned = true;
            box.style.display = "flex";
            secs.textContent = Math.max(0, Math.ceil((C.idleMs - idle) / 1000));
        }
    }, 1000);

    /* Back/forward cache: never show a stale protected page - ask the server again. */
    window.addEventListener("pageshow", function (e) { if (e.persisted) { window.location.reload(); } });
})();
</script>
HTML;

    ob_start(function ($html) use ($script) {
        $pos = strripos($html, "</body>");
        return $pos === false ? $html : substr($html, 0, $pos) . $script . substr($html, $pos);
    });
}

/**
 * Redirects to login.php if nobody is logged in (or the session timed out).
 */
function require_login(): void
{
    send_no_cache_headers();
    $state = session_state();

    if ($state !== "ok") {
        header("Location: " . app_root() . "/login.php" . ($state === "expired" ? "?timeout=1" : ""));
        exit();
    }
    inject_idle_script();
}

/**
 * Returns 'student' or 'administrator' for the logged-in user.
 */
function current_role(mysqli $conn): string
{
    if (isset($_SESSION["role"])) {
        return $_SESSION["role"];
    }

    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->bind_param("i", $_SESSION["user_id"]);
    $stmt->execute();
    $result = $stmt->get_result();

    $role = "student"; // safe default if something is ever inconsistent
    if ($result->num_rows === 1) {
        $role = $result->fetch_assoc()["role"];
    }
    $stmt->close();

    $_SESSION["role"] = $role;

    return $role;
}

/** Counts the logged-in administrator's unread notifications (for the sidebar badge). */
function load_admin_unread(mysqli $conn): void
{
    $uid = (int) ($_SESSION["user_id"] ?? 0);
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->bind_param("i", $uid);
    $stmt->execute();
    $GLOBALS["admin_unread_count"] = (int) $stmt->get_result()->fetch_assoc()["c"];
    $stmt->close();
}

/** Small red "3" next to the Notifications link; empty when there is nothing new. */
function admin_notif_badge(): string
{
    $n = (int) ($GLOBALS["admin_unread_count"] ?? 0);
    if ($n <= 0) {
        return "";
    }
    return ' <span style="background:#ef4444;color:#fff;border-radius:999px;padding:1px 8px;font-size:11px;margin-left:6px;">' . $n . '</span>';
}

/**
 * Call at the top of every dashboard page:
 *   require_role($conn, 'student');        // student-only pages
 *   require_role($conn, 'administrator');  // admin-only pages
 *
 * Logged-out users -> login.php
 * Logged-in users with the WRONG role -> their OWN dashboard.
 */
function require_role(mysqli $conn, string $requiredRole): void
{
    require_login();

    $role = current_role($conn);

    if ($role !== $requiredRole) {
        if ($role === "administrator") {
            header("Location: " . app_root() . "/admin_dashboard/monitoring.php");
        } else {
            header("Location: " . app_root() . "/student_dashboard/student_dashboard.php");
        }
        exit();
    }

    if ($role === "administrator") {
        load_admin_unread($conn);
    }
}