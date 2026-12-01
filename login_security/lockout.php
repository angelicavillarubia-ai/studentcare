<?php
/**
 * shared/includes/lockout.php
 * Progressive lockout, kept ON THE SERVER in the login_lockouts table.
 *
 * It is keyed by USERNAME (not by session, cookie or browser), so reloading,
 * clearing cookies or re-enabling the button with the browser tools cannot
 * get around it. Usernames that do not exist are tracked the same way, so
 * the lockout never reveals whether an account exists.
 *
 *   3rd consecutive failure -> 20 s     6th -> 40 s     9th (and later multiples of 3) -> 80 s
 *   A successful log-in resets the counter.
 */

require_once __DIR__ . "/seed.php";


/** @return array{fails:int,remaining:int} remaining = seconds still locked (0 = not locked) */
function lockout_status(mysqli $conn, string $username): array
{
    $key = strtolower($username);
    $stmt = $conn->prepare("SELECT fail_count, locked_until FROM login_lockouts WHERE username = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ["fails" => 0, "remaining" => 0];
    }
    $remaining = 0;
    if ($row["locked_until"] !== null) {
        $remaining = max(0, strtotime($row["locked_until"]) - time());
    }
    return ["fails" => (int) $row["fail_count"], "remaining" => $remaining];
}

/**
 * Record one failed log-in.
 * @return array{fails:int,lock_seconds:int} lock_seconds > 0 means this failure triggered a lock
 */
function lockout_register_failure(mysqli $conn, string $username): array
{
    $key = strtolower($username);
    $now = date("Y-m-d H:i:s");

    $up = $conn->prepare(
        "INSERT INTO login_lockouts (username, fail_count, locked_until, last_fail)
         VALUES (?, 1, NULL, ?)
         ON DUPLICATE KEY UPDATE fail_count = fail_count + 1, last_fail = VALUES(last_fail)"
    );
    $up->bind_param("ss", $key, $now);
    $up->execute();
    $up->close();

    $fails = lockout_status($conn, $username)["fails"];
    $lockSeconds = 0;

    if ($fails > 0 && $fails % LOCK_EVERY === 0) {
        $tier = min((int) ($fails / LOCK_EVERY), count(LOCK_TIER_SECONDS)) - 1;
        $lockSeconds = LOCK_TIER_SECONDS[$tier];
        $until = date("Y-m-d H:i:s", time() + $lockSeconds);

        $lock = $conn->prepare("UPDATE login_lockouts SET locked_until = ? WHERE username = ?");
        $lock->bind_param("ss", $until, $key);
        $lock->execute();
        $lock->close();
    }
    return ["fails" => $fails, "lock_seconds" => $lockSeconds];
}

/** A successful log-in resets the failure counter. */
function lockout_reset(mysqli $conn, string $username): void
{
    $key = strtolower($username);
    $stmt = $conn->prepare("DELETE FROM login_lockouts WHERE username = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $stmt->close();
}