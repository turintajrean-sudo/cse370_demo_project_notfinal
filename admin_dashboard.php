<?php
session_start();
require 'db_connect.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'admin') {
    header("Location: index.php"); exit();
}
$username = $_SESSION['username'];

$outlier = $conn->query("
    SELECT d.dept_name, s.subj_name,
           COUNT(ss.log_id) AS total_sessions,
           ROUND(AVG(TIMESTAMPDIFF(MINUTE,ss.start_time,ss.end_time)/60.0),2) AS avg_hours
    FROM department d
    JOIN subject s ON d.dept_id=s.dept_id
    JOIN study_session ss ON s.subj_id=ss.subj_id
    GROUP BY d.dept_name, s.subj_name
    ORDER BY avg_hours DESC
");
$total_students = $conn->query("SELECT COUNT(*) AS c FROM user WHERE user_type='student'")->fetch_assoc()['c'];
$total_sessions = $conn->query("SELECT COUNT(*) AS c FROM study_session")->fetch_assoc()['c'];
$total_alerts   = $conn->query("SELECT COUNT(*) AS c FROM burnout_alert")->fetch_assoc()['c'];
$total_requests = $conn->query("SELECT COUNT(*) AS c FROM tutor_request")->fetch_assoc()['c'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admin Dashboard - MindPace</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:'Segoe UI',sans-serif; background:#f0f2f5; }
.sidebar {
    position:fixed; top:0; left:0; width:230px; height:100vh;
    background:linear-gradient(180deg,#22543d,#1c4532);
    padding:28px 20px; color:white;
}
.sidebar .logo { font-size:1.4em; font-weight:700; margin-bottom:3px; }
.sidebar .sub  { font-size:0.75em; color:#9ae6b4; margin-bottom:28px; }
.sidebar .user-tag { position:absolute; bottom:20px; left:20px; right:20px; background:#276749; padding:12px; border-radius:10px; font-size:0.83em; }
.main { margin-left:230px; padding:28px 30px; }
.topbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:22px; }
.topbar h1 { font-size:1.4em; color:#2d3748; font-weight:700; }
.logout { background:#e53e3e; color:white; padding:8px 18px; border-radius:8px; text-decoration:none; font-size:0.85em; }
.stat-row { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:22px; }
.stat-pill { background:white; border-radius:12px; padding:18px; box-shadow:0 2px 8px rgba(0,0,0,0.06); text-align:center; }
.stat-pill .num { font-size:2em; font-weight:700; }
.stat-pill .lbl { color:#718096; font-size:0.8em; margin-top:4px; }
.card { background:white; border-radius:14px; padding:22px; box-shadow:0 2px 8px rgba(0,0,0,0.06); border-left:4px solid #38a169; }
.card .card-title { font-size:0.95em; font-weight:700; color:#2d3748; margin-bottom:4px; }
.card .card-sub   { font-size:0.78em; color:#a0aec0; margin-bottom:18px; }
table { width:100%; border-collapse:collapse; font-size:0.85em; }
th { background:#f0fff4; color:#276749; padding:10px; text-align:left; font-size:0.75em; text-transform:uppercase; }
td { padding:10px; border-bottom:1px solid #f0f4f8; }
tr:last-child td { border-bottom:none; }
.badge { padding:3px 12px; border-radius:20px; font-size:0.78em; font-weight:600; }
.badge-warn { background:#feebc8; color:#c05621; }
.badge-ok   { background:#c6f6d5; color:#276749; }
.progress-bar { background:#e2e8f0; border-radius:20px; height:8px; margin-top:4px; }
.progress-fill { background:linear-gradient(90deg,#38a169,#48bb78); border-radius:20px; height:8px; }
</style>
</head>
<body>
<div class="sidebar">
    <div class="logo">⚙️ MindPace</div>
    <div class="sub">Admin Portal</div>
    <div class="user-tag">
        <div style="font-weight:600">👤 <?=htmlspecialchars($username)?></div>
        <div style="color:#9ae6b4;font-size:0.85em">Administrator</div>
    </div>
</div>
<div class="main">
    <div class="topbar">
        <h1>⚙️ System Overview</h1>
        <a href="logout.php" class="logout">Logout</a>
    </div>

    <div class="stat-row">
        <div class="stat-pill">
            <div class="num" style="color:#3182ce"><?=$total_students?></div>
            <div class="lbl">👨‍🎓 Students</div>
        </div>
        <div class="stat-pill">
            <div class="num" style="color:#805ad5"><?=$total_sessions?></div>
            <div class="lbl">📚 Sessions Logged</div>
        </div>
        <div class="stat-pill">
            <div class="num" style="color:#e53e3e"><?=$total_alerts?></div>
            <div class="lbl">🚨 Burnout Alerts</div>
        </div>
        <div class="stat-pill">
            <div class="num" style="color:#38a169"><?=$total_requests?></div>
            <div class="lbl">🤝 Tutor Requests</div>
        </div>
    </div>

    <div class="card">
        <div class="card-title">⚠️ Outlier Course Detector</div>
        <div class="card-sub">Subjects where average study time per session exceeds 3 hours are flagged for curriculum review.</div>
        <?php if($outlier && $outlier->num_rows > 0): ?>
        <table>
            <tr><th>Department</th><th>Subject</th><th>Sessions</th><th>Avg Hours</th><th>Load</th><th>Status</th></tr>
            <?php while($r=$outlier->fetch_assoc()):
                $pct = min(100, round(($r['avg_hours']/5)*100));
            ?>
            <tr>
                <td><?=htmlspecialchars($r['dept_name'])?></td>
                <td><strong><?=htmlspecialchars($r['subj_name'])?></strong></td>
                <td><?=$r['total_sessions']?></td>
                <td><?=$r['avg_hours']?> hrs</td>
                <td style="width:120px">
                    <div class="progress-bar">
                        <div class="progress-fill" style="width:<?=$pct?>%;background:<?=$r['avg_hours']>3?'linear-gradient(90deg,#e53e3e,#fc8181)':'linear-gradient(90deg,#38a169,#48bb78)'?>"></div>
                    </div>
                </td>
                <td>
                    <?php if($r['avg_hours'] > 3): ?>
                    <span class="badge badge-warn">⚠️ Review Required</span>
                    <?php else: ?>
                    <span class="badge badge-ok">✅ Standard</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
        <?php else: ?>
        <p style="text-align:center;color:#a0aec0;padding:30px">No session data yet. Students need to log sessions first.</p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>