<?php
/**
 * dashboard/student_dashboard.php
 *
 * Student landing dashboard. Every query below is scoped to
 * $_SESSION['user_id'] — a student can only ever see their own data,
 * never another student's reports or notifications.
 */

session_start();

require_once __DIR__ . "/../shared/includes/db.php";
require_once __DIR__ . "/../shared/includes/auth.php";

$conn = get_db_connection();
require_role($conn, "student"); // kicks out guests and administrators

$studentId = (int) $_SESSION["user_id"];
$studentName = $_SESSION["name"] ?? "Student";

/* ---------------- Greeting based on time of day ---------------- */
$hour = (int) date("G");
if ($hour < 12) {
    $greeting = "Good morning";
} elseif ($hour < 18) {
    $greeting = "Good afternoon";
} else {
    $greeting = "Good evening";
}

/* ---------------- Statistics (this student only) ---------------- */
$stats = [
    "total" => 0,
    "submitted" => 0,
    "in_progress" => 0,
    "resolved" => 0,
];

$stmt = $conn->prepare(
    "SELECT status, COUNT(*) AS c
     FROM reports
     WHERE student_id = ?
     GROUP BY status"
);
$stmt->bind_param("i", $studentId);
$stmt->execute();
$res = $stmt->get_result();

while ($row = $res->fetch_assoc()) {
    $stats["total"] += (int) $row["c"];
    switch ($row["status"]) {
        case "Submitted":
            $stats["submitted"] += (int) $row["c"];
            break;
        case "In Progress":
            $stats["in_progress"] += (int) $row["c"];
            break;
        case "Resolved":
            $stats["resolved"] += (int) $row["c"];
            break;
    }
}
$stmt->close();

/* ---------------- Recent reports (latest 5, this student only) ---------------- */
$recent = [];
$stmt = $conn->prepare(
    "SELECT r.id, r.title, r.location, r.status, r.created_at, c.name AS category
     FROM reports r
     JOIN categories c ON c.id = r.category_id
     WHERE r.student_id = ?
     ORDER BY r.created_at DESC
     LIMIT 5"
);
$stmt->bind_param("i", $studentId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $recent[] = $row;
}
$stmt->close();

/* ---------------- Categories (dynamic, from DB) ---------------- */
$categories = [];
$res = $conn->query("SELECT name FROM categories ORDER BY name ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $categories[] = $row["name"];
    }
}

/* ---------------- Unread notification count ---------------- */
$unreadCount = 0;
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0"
);
$stmt->bind_param("i", $studentId);
$stmt->execute();
$unreadCount = (int) $stmt->get_result()->fetch_assoc()["c"];
$stmt->close();

/* ---------------- Progress bar percentages ---------------- */
$pct = ["resolved" => 0, "progress" => 0, "pending" => 0];
if ($stats["total"] > 0) {
    $pct["resolved"] = round($stats["resolved"] / $stats["total"] * 100);
    $pct["progress"] = round($stats["in_progress"] / $stats["total"] * 100);
    $pct["pending"]  = max(0, 100 - $pct["resolved"] - $pct["progress"]);
}

/* ---------------- Helpers ---------------- */
function statusBadgeClass(string $status): string
{
    return match ($status) {
        "Submitted" => "badge-submitted",
        "Under Review" => "badge-under-review",
        "In Progress" => "badge-in-progress",
        "Resolved" => "badge-resolved",
        "Rejected" => "badge-rejected",
        default => "badge-submitted",
    };
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="stylesheet" href="../shared/assets/site.css">
<title>Student Care - Student Dashboard</title>
<link rel="stylesheet" href="../shared/assets/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php require_once __DIR__ . "/../shared/includes/layout.php"; render_site_header(); ?>

<div class="app-shell">

    <!-- ============ SIDEBAR ============ -->
    <aside class="sidebar">
        <div class="brand">
            <h2>STUDENT <span>CARE</span></h2>
            <p>Report Today. A Better Campus Tomorrow.</p>
        </div>
        <nav>
            <a href="student_dashboard.php" class="active"><i class="fa-solid fa-gauge"></i> Dashboard</a>
            <a href="report_issue.php"><i class="fa-solid fa-triangle-exclamation"></i> Report an Issue</a>
            <a href="my_reports.php"><i class="fa-solid fa-list-check"></i> My Reports</a>
            <a href="notifications.php"><i class="fa-solid fa-bell"></i> Notifications<?php if ($unreadCount > 0): ?><span class="nav-badge"><?php echo $unreadCount > 9 ? "9+" : $unreadCount; ?></span><?php endif; ?></a>
            <a href="../shared/profile.php"><i class="fa-solid fa-user"></i> Profile</a>
            <a href="../shared/logout.php" class="logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
        </nav>
    </aside>

    <!-- ============ MAIN ============ -->
    <main class="main">

        <div class="topbar">
            <div class="page-title">Dashboard</div>
            <div class="topbar-right">
                <a href="notifications.php" class="notif-bell">
                    <i class="fa-regular fa-bell"></i>
                    <?php if ($unreadCount > 0): ?>
                        <span class="dot"><?php echo $unreadCount > 9 ? "9+" : $unreadCount; ?></span>
                    <?php endif; ?>
                </a>
                <div class="user-chip">
                    <div class="avatar"><?php echo strtoupper(substr($studentName, 0, 1)); ?></div>
                    <?php echo htmlspecialchars($studentName); ?>
                </div>
            </div>
        </div>

        <div class="content">

            <!-- WELCOME HERO -->
            <section class="sd-hero">
                <span class="sd-hero-date"><i class="fa-regular fa-calendar"></i> <?php echo date("l, F j, Y"); ?></span>
                <h1><?php echo htmlspecialchars($greeting); ?>, <?php echo htmlspecialchars($studentName); ?>!</h1>
                <p>Help us keep our campus safe, clean, and comfortable by reporting issues you see.</p>
                <a href="report_issue.php" class="sd-hero-btn"><i class="fa-solid fa-plus"></i> Report an Issue</a>
                <div class="sd-float" style="right:90px;top:22px;"><i class="fa-solid fa-shield-heart"></i></div>
                <div class="sd-float sm" style="right:28px;top:84px;animation-delay:1s;"><i class="fa-solid fa-lightbulb"></i></div>
                <div class="sd-float xs" style="right:150px;top:96px;animation-delay:2s;"><i class="fa-solid fa-heart"></i></div>
            </section>

            <!-- STATS -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="icon icon-total"><i class="fa-solid fa-folder-open"></i></div>
                    <div>
                        <div class="value"><span class="sd-count" data-count="<?php echo (int) $stats["total"]; ?>"><?php echo (int) $stats["total"]; ?></span></div>
                        <div class="label">Total Reports</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon icon-submitted"><i class="fa-solid fa-paper-plane"></i></div>
                    <div>
                        <div class="value"><span class="sd-count" data-count="<?php echo (int) $stats["submitted"]; ?>"><?php echo (int) $stats["submitted"]; ?></span></div>
                        <div class="label">Submitted / Pending</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon icon-progress"><i class="fa-solid fa-spinner"></i></div>
                    <div>
                        <div class="value"><span class="sd-count" data-count="<?php echo (int) $stats["in_progress"]; ?>"><?php echo (int) $stats["in_progress"]; ?></span></div>
                        <div class="label">In Progress</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon icon-resolved"><i class="fa-solid fa-circle-check"></i></div>
                    <div>
                        <div class="value"><span class="sd-count" data-count="<?php echo (int) $stats["resolved"]; ?>"><?php echo (int) $stats["resolved"]; ?></span></div>
                        <div class="label">Resolved</div>
                    </div>
                </div>
            </div>

            <!-- PROGRESS -->
            <?php if ($stats["total"] > 0): ?>
            <div class="panel sd-progress">
                <div class="panel-header"><h3>Your report progress</h3><span class="sd-pct"><?php echo $pct["resolved"]; ?>% resolved</span></div>
                <div class="panel-body pad">
                    <div class="sd-bar">
                        <i style="width:<?php echo $pct["resolved"]; ?>%;background:#0e9f6e;"></i>
                        <i style="width:<?php echo $pct["progress"]; ?>%;background:#f59e0b;"></i>
                        <i style="width:<?php echo $pct["pending"]; ?>%;background:#9ca3af;"></i>
                    </div>
                    <div class="sd-legend">
                        <span><b style="background:#0e9f6e;"></b>Resolved <?php echo $stats["resolved"]; ?></span>
                        <span><b style="background:#f59e0b;"></b>In progress <?php echo $stats["in_progress"]; ?></span>
                        <span><b style="background:#9ca3af;"></b>Pending <?php echo $stats["submitted"]; ?></span>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="two-col">
                <!-- RECENT REPORTS -->
                <div class="panel">
                    <div class="panel-header">
                        <h3>Recent Reports</h3>
                        <a href="my_reports.php">View all</a>
                    </div>
                    <div class="panel-body">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Issue</th>
                                    <th>Category</th>
                                    <th>Location</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recent)): ?>
                                    <tr class="empty-row">
                                        <td colspan="6">
                                            <div class="sd-empty">
                                                <div class="sd-empty-icon"><i class="fa-solid fa-clipboard-check"></i></div>
                                                <b>You haven't submitted any reports yet.</b>
                                                <span>See something that needs attention? Tell us and we'll follow up.</span>
                                                <a href="report_issue.php" class="sd-empty-btn"><i class="fa-solid fa-plus"></i> Submit your first report</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recent as $r): ?>
                                        <tr>
                                            <td><?php echo date("M. j", strtotime($r["created_at"])); ?></td>
                                            <td><?php echo htmlspecialchars($r["title"]); ?></td>
                                            <td><?php echo htmlspecialchars($r["category"]); ?></td>
                                            <td><?php echo htmlspecialchars($r["location"]); ?></td>
                                            <td><span class="badge <?php echo statusBadgeClass($r["status"]); ?>"><?php echo htmlspecialchars($r["status"]); ?></span></td>
                                            <td><a class="view-btn" href="../shared/view_report.php?id=<?php echo (int) $r["id"]; ?>"><i class="fa-solid fa-eye"></i> View</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- CATEGORIES + TIPS -->
                <div class="sd-side">
                    <div class="panel">
                        <div class="panel-header">
                            <h3>Report Categories</h3>
                        </div>
                        <div class="panel-body pad">
                            <div class="chip-row">
                                <?php foreach ($categories as $cat): ?>
                                    <span class="chip"><i class="fa-solid fa-tag"></i> <?php echo htmlspecialchars($cat); ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="panel">
                        <div class="panel-header">
                            <h3>Tips for a good report</h3>
                        </div>
                        <div class="panel-body pad">
                            <div class="sd-tip"><i class="fa-solid fa-location-dot"></i> Give the exact location, such as building and room.</div>
                            <div class="sd-tip"><i class="fa-solid fa-pen"></i> Describe what happened in one or two clear sentences.</div>
                            <div class="sd-tip"><i class="fa-solid fa-bell"></i> Check Notifications for updates from the administrator.</div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </main>
</div>

<?php render_site_footer(); ?>
<script>
/* count-up animation for the stat numbers */
(function () {
    var els = document.querySelectorAll(".sd-count");
    if (!els.length || window.matchMedia("(prefers-reduced-motion: reduce)").matches) { return; }
    els.forEach(function (el) {
        var target = parseInt(el.getAttribute("data-count"), 10) || 0;
        if (target === 0) { return; }
        var start = null;
        function step(ts) {
            if (start === null) { start = ts; }
            var p = Math.min((ts - start) / 900, 1);
            el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3)));
            if (p < 1) { requestAnimationFrame(step); }
        }
        el.textContent = "0";
        requestAnimationFrame(step);
    });
})();
</script>
</body>
</html>