<?php
session_start();
require 'db_connect.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'counsellor') {
    header("Location: index.php"); exit();
}
$username = $_SESSION['username'];
$message  = "";

// Auto-create burnout alert when stress >= 8 and no alert exists yet
$conn->query("
    INSERT IGNORE INTO burnout_alert (user_id, risk_level, alert_date, priority, case_status)
    SELECT al.user_id, wl.stress_level, al.log_date,
        CASE WHEN wl.stress_level = 10 THEN 'High'
             WHEN wl.stress_level >= 9  THEN 'High'
             ELSE 'Medium' END,
        'Pending'
    FROM wellness_log wl
    JOIN activity_log al ON wl.log_id = al.log_id
    WHERE wl.stress_level >= 8
      AND NOT EXISTS (
          SELECT 1 FROM burnout_alert ba
          WHERE ba.user_id = al.user_id AND ba.alert_date = al.log_date
      )
");

// Update case: priority + status + notes
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_case'])) {
    $alert_id  = (int)$_POST['alert_id'];
    $priority  = $conn->real_escape_string($_POST['priority']);
    $status    = $conn->real_escape_string($_POST['case_status']);
    $notes     = $conn->real_escape_string($_POST['notes']);
    $conn->query("UPDATE burnout_alert SET priority='$priority', case_status='$status', notes='$notes' WHERE alert_id=$alert_id");
    $message = "<div class='msg success'>✅ Case updated successfully.</div>";
}

// Stats
$active   = $conn->query("SELECT COUNT(*) AS c FROM burnout_alert WHERE case_status != 'Resolved'")->fetch_assoc()['c'];
$resolved = $conn->query("SELECT COUNT(*) AS c FROM burnout_alert WHERE case_status = 'Resolved'")->fetch_assoc()['c'];
$critical = $conn->query("SELECT COUNT(*) AS c FROM burnout_alert WHERE priority = 'High' AND case_status != 'Resolved'")->fetch_assoc()['c'];

// All cases
$cases = $conn->query("
    SELECT ba.alert_id, u.username, ba.risk_level, ba.alert_date,
           ba.priority, ba.case_status, ba.notes, wl.sleep_hours
    FROM burnout_alert ba
    JOIN user u ON ba.user_id = u.user_id
    JOIN activity_log al ON al.user_id = ba.user_id AND al.log_date = ba.alert_date AND al.log_type = 'wellness'
    JOIN wellness_log wl ON wl.log_id = al.log_id
    ORDER BY FIELD(ba.case_status,'Pending','In Progress','Resolved'), ba.risk_level DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Counsellor Dashboard - MindPace</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:'Segoe UI',sans-serif; background:#f0f2f5; }
.sidebar {
    position:fixed; top:0; left:0; width:230px; height:100vh;
    background:linear-gradient(180deg,#2c5282,#1a365d);
    padding:28px 20px; color:white;
}
.sidebar .logo { font-size:1.4em; font-weight:700; margin-bottom:3px; }
.sidebar .sub  { font-size:0.75em; color:#90cdf4; margin-bottom:28px; }
.sidebar .user-tag { position:absolute; bottom:20px; left:20px; right:20px; background:#2b4c7e; padding:12px; border-radius:10px; font-size:0.83em; }
.main { margin-left:230px; padding:28px 30px; }
.topbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:22px; }
.topbar h1 { font-size:1.4em; color:#2d3748; font-weight:700; }
.logout { background:#e53e3e; color:white; padding:8px 18px; border-radius:8px; text-decoration:none; font-size:0.85em; }
.stat-row { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:22px; }
.stat-pill { background:white; border-radius:12px; padding:18px; box-shadow:0 2px 8px rgba(0,0,0,0.06); text-align:center; }
.stat-pill .num { font-size:2em; font-weight:700; }
.stat-pill .lbl { color:#718096; font-size:0.8em; margin-top:4px; }
.card { background:white; border-radius:14px; padding:22px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border-left:4px solid #e53e3e; }
.card .card-title { font-size:0.95em; font-weight:700; color:#2d3748; margin-bottom:4px; }
.card .card-sub   { font-size:0.78em; color:#a0aec0; margin-bottom:18px; }
table { width:100%; border-collapse:collapse; font-size:0.85em; }
th { background:#fff5f5; color:#c53030; padding:10px; text-align:left; font-size:0.75em; text-transform:uppercase; }
td { padding:10px; border-bottom:1px solid #f0f4f8; vertical-align:top; }
tr:last-child td { border-bottom:none; }
.badge { padding:3px 10px; border-radius:20px; font-size:0.75em; font-weight:600; display:inline-block; }
.badge-high   { background:#fed7d7; color:#9b2c2c; }
.badge-medium { background:#feebc8; color:#c05621; }
.badge-low    { background:#bee3f8; color:#2c5282; }
.badge-pending    { background:#fefcbf; color:#975a16; }
.badge-inprogress { background:#c6f6d5; color:#276749; }
.badge-resolved   { background:#e2e8f0; color:#4a5568; }
select, textarea { padding:6px 9px; border:2px solid #edf2f7; border-radius:7px; font-size:0.83em; background:#f7fafc; }
select:focus, textarea:focus { outline:none; border-color:#4299e1; }
textarea { width:100%; resize:vertical; min-height:55px; font-family:inherit; }
.btn-update { background:#4299e1; color:white; border:none; padding:6px 14px; border-radius:7px; cursor:pointer; font-size:0.82em; font-weight:600; }
.btn-update:hover { background:#3182ce; }
.msg { padding:11px 16px; border-radius:9px; margin-bottom:18px; font-size:0.88em; font-weight:500; }
.msg.success { background:#f0fff4; color:#276749; border:1px solid #c6f6d5; }
.all-clear { text-align:center; padding:35px; color:#48bb78; font-size:1em; }
</style>
</head>
<body>
<div class="sidebar">
    <div class="logo">⚕️ MindPace</div>
    <div class="sub">Counsellor Portal</div>
    <div class="user-tag">
        <div style="font-weight:600">👤 Dr. <?=htmlspecialchars($username)?></div>
        <div style="color:#90cdf4;font-size:0.85em">Counsellor</div>
    </div>
</div>

<div class="main">
    <div class="topbar">
        <h1>⚕️ Wellbeing Case Management</h1>
        <a href="logout.php" class="logout">Logout</a>
    </div>
    <?php echo $message; ?>

    <div class="stat-row">
        <div class="stat-pill">
            <div class="num" style="color:#e53e3e"><?=$active?></div>
            <div class="lbl">🚨 Active Cases</div>
        </div>
        <div class="stat-pill">
            <div class="num" style="color:#dd6b20"><?=$critical?></div>
            <div class="lbl">⚠️ High Priority</div>
        </div>
        <div class="stat-pill">
            <div class="num" style="color:#38a169"><?=$resolved?></div>
            <div class="lbl">✅ Resolved</div>
        </div>
    </div>

    <div class="card">
        <div class="card-title">🚨 Case Management System</div>
        <div class="card-sub">All students with stress level 8 or above. Assign priority, update status, and add intervention notes.</div>

        <?php if($cases && $cases->num_rows > 0): ?>
        <table>
            <tr><th>Date</th><th>Student</th><th>Stress</th><th>Sleep</th><th>Priority</th><th>Status</th><th>Notes</th><th>Update</th></tr>
            <?php while($r=$cases->fetch_assoc()):
                $p_class = strtolower($r['priority']);
                $s_class = str_replace(' ','',$r['case_status'] == 'In Progress' ? 'inprogress' : strtolower($r['case_status']));
            ?>
            <tr>
                <td><?=$r['alert_date']?></td>
                <td><strong><?=htmlspecialchars($r['username'])?></strong></td>
                <td><span class="badge badge-<?=$p_class?>"><?=$r['risk_level']?>/10</span></td>
                <td><?=$r['sleep_hours']?> hrs</td>
                <td><span class="badge badge-<?=$p_class?>"><?=$r['priority']?></span></td>
                <td><span class="badge badge-<?=$s_class?>"><?=$r['case_status']?></span></td>
                <td style="max-width:150px;font-size:0.82em;color:#4a5568"><?=htmlspecialchars($r['notes'] ?? '—')?></td>
                <td>
                    <form method="POST">
                        <input type="hidden" name="alert_id" value="<?=$r['alert_id']?>">
                        <select name="priority" style="margin-bottom:5px;width:100%">
                            <option <?=$r['priority']=='Low'?'selected':''?>>Low</option>
                            <option <?=$r['priority']=='Medium'?'selected':''?>>Medium</option>
                            <option <?=$r['priority']=='High'?'selected':''?>>High</option>
                        </select>
                        <select name="case_status" style="margin-bottom:5px;width:100%">
                            <option <?=$r['case_status']=='Pending'?'selected':''?>>Pending</option>
                            <option <?=$r['case_status']=='In Progress'?'selected':''?>>In Progress</option>
                            <option <?=$r['case_status']=='Resolved'?'selected':''?>>Resolved</option>
                        </select>
                        <textarea name="notes" placeholder="Add notes..."><?=htmlspecialchars($r['notes'] ?? '')?></textarea>
                        <button type="submit" name="update_case" class="btn-update" style="margin-top:5px;width:100%">Update</button>
                    </form>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
        <?php else: ?>
        <div class="all-clear">✅ No active student cases. All students are doing well!</div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>