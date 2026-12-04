<?php
/**
 * shared/keepalive.php
 * Called by the idle-warning script ("Stay signed in" and while the user is active).
 * Refreshes the idle clock if the session is still valid, otherwise answers 401.
 */
define("SKIP_IDLE_SCRIPT", true);
require_once __DIR__ . "/includes/auth.php";

send_no_cache_headers();
header("Content-Type: application/json");

if (session_state() === "ok") {
    echo json_encode(["ok" => true]);
} else {
    http_response_code(401);
    echo json_encode(["ok" => false]);
}