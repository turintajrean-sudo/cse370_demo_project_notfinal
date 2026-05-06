<?php
session_start();
require 'db_connect.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'student') {
    header("Location: index.php"); exit();
}
$user_id  = $_SESSION['user_id'];
$username = $_SESSION['username'];
$message  = "";

// ── Log Study Session ──────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['log_study'])) {
    $subj_id    = (int)$_POST['subj_id'];
    $focus      = (int)$_POST['focus'];
    $start_time = $conn->real_escape_string($_POST['start_time']);
    $end_time   = $conn->real_escape_string($_POST['end_time']);
    $log_date   = date("Y-m-d", strtotime($start_time));
    $conn->query("INSERT INTO activity_log (user_id,log_date,log_type) VALUES ($user_id,'$log_date','study')");
    $log_id = $conn->insert_id;
    $conn->query("INSERT INTO study_session (log_id,subj_id,start_time,end_time,focus_rating)
                  VALUES ($log_id,$subj_id,'$start_time','$end_time',$focus)");
    $message = "<div class='msg success'>✅ Study session logged!</div>";
}

// ── Log Wellness ───────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['log_wellness'])) {
    $sleep    = (float)$_POST['sleep'];
    $stress   = (int)$_POST['stress'];
    $log_date = $conn->real_escape_string($_POST['log_date']);
    $check    = $conn->query("SELECT log_id FROM activity_log WHERE user_id=$user_id AND log_date='$log_date' AND log_type='wellness'");
    if ($check->num_rows > 0) {
        $eid = $check->fetch_assoc()['log_id'];
        $conn->query("UPDATE wellness_log SET sleep_hours=$sleep,stress_level=$stress WHERE log_id=$eid");
        $message = "<div class='msg success'>✅ Wellness updated for $log_date!</div>";
    } else {
        $conn->query("INSERT INTO activity_log (user_id,log_date,log_type) VALUES ($user_id,'$log_date','wellness')");
        $log_id = $conn->insert_id;
        $conn->query("INSERT INTO wellness_log (log_id,sleep_hours,stress_level,mood_score) VALUES ($log_id,$sleep,$stress,5)");
        $message = "<div class='msg success'>✅ Wellness logged!</div>";
    }
}

// ── Create Study Group ─────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['create_group'])) {
    $group_name  = $conn->real_escape_string($_POST['group_name']);
    $joined_date = date("Y-m-d");
    $conn->query("INSERT INTO study_group (group_name) VALUES ('$group_name')");
    $grp_id = $conn->insert_id;
    $conn->query("INSERT INTO group_member (user_id,grp_id,joined_date) VALUES ($user_id,$grp_id,'$joined_date')");
    if (!empty($_POST['members'])) {
        foreach ($_POST['members'] as $mid) {
            $mid = (int)$mid;
            $conn->query("INSERT INTO group_member (user_id,grp_id,joined_date) VALUES ($mid,$grp_id,'$joined_date')");
        }
    }
    $message = "<div class='msg success'>✅ Group '$group_name' created!</div>";
}

// ── FEATURE 1: Send Tutor Request ─────────────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['send_request'])) {
    $tutor_id = (int)$_POST['tutor_id'];
    $subj_id  = (int)$_POST['req_subj_id'];
    // Prevent duplicate pending requests
    $dup = $conn->query("SELECT request_id FROM tutor_request 
                         WHERE requester_id=$user_id AND tutor_id=$tutor_id 
                         AND subj_id=$subj_id AND status='Pending'");
    if ($dup->num_rows == 0) {
        $conn->query("INSERT INTO tutor_request (requester_id,tutor_id,subj_id) VALUES ($user_id,$tutor_id,$subj_id)");
        $message = "<div class='msg success'>✅ Tutor request sent!</div>";
    } else {
        $message = "<div class='msg warn'>⚠️ You already have a pending request to this tutor for this subject.</div>";
    }
}

// ── FEATURE 1: Accept/Reject Tutor Request ────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['respond_request'])) {
    $req_id   = (int)$_POST['request_id'];
    $response = $conn->real_escape_string($_POST['response']);
    $conn->query("UPDATE tutor_request SET status='$response' WHERE request_id=$req_id AND tutor_id=$user_id");
    $message = "<div class='msg success'>✅ Request marked as $response.</div>";
}

// ── FEATURE 5: Send Challenge ──────────────────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['send_challenge'])) {
    $challenged_id = (int)$_POST['challenged_id'];
    $dup = $conn->query("SELECT challenge_id FROM challenge 
                         WHERE challenger_id=$user_id AND challenged_id=$challenged_id AND status='Pending'");
    if ($dup->num_rows == 0) {
        $conn->query("INSERT INTO challenge (challenger_id,challenged_id) VALUES ($user_id,$challenged_id)");
        $message = "<div class='msg success'>✅ Challenge sent!</div>";
    } else {
        $message = "<div class='msg warn'>⚠️ Challenge already pending.</div>";
    }
}

// ── FEATURE 5: Accept Challenge ───────────────────────────
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['accept_challenge'])) {
    $ch_id = (int)$_POST['challenge_id'];
    $conn->query("UPDATE challenge SET status='Accepted' WHERE challenge_id=$ch_id AND challenged_id=$user_id");
    $message = "<div class='msg success'>✅ Challenge accepted!</div>";
}

// ── Queries ────────────────────────────────────────────────
$subjects_result = $conn->query("SELECT subj_id,subj_name FROM subject");
$students_result = $conn->query("SELECT user_id,username FROM user WHERE user_type='student' AND user_id!=$user_id");

// Feature 6: Total hours (SUM+JOIN)
$hours_row   = $conn->query("
    SELECT SUM(TIMESTAMPDIFF(MINUTE,ss.start_time,ss.end_time)/60.0) AS total_hours
    FROM study_session ss JOIN activity_log al ON ss.log_id=al.log_id
    WHERE al.user_id=$user_id
")->fetch_assoc();
$total_hours = round($hours_row['total_hours'] ?? 0, 1);

// Feature 6: Dynamic achievement check from DB
$conn->query("
    INSERT IGNORE INTO user_achievement (user_id, achv_id)
    SELECT $user_id, achv_id FROM achievement
    WHERE required_hours <= $total_hours
");
$achievements = $conn->query("
    SELECT a.achv_name, a.achv_icon, a.required_hours
    FROM user_achievement ua
    JOIN achievement a ON ua.achv_id = a.achv_id
    WHERE ua.user_id = $user_id
    ORDER BY a.required_hours DESC
");
$top_badge = ($achievements && $achievements->num_rows > 0)
    ? $achievements->fetch_assoc()
    : ['achv_icon'=>'📚','achv_name'=>'Keep Going! Log 5 hrs for your first badge'];
mysqli_data_seek($achievements, 0);

// Feature 1: Tutor matching query
$tutor_result = $conn->query("
    SELECT DISTINCT u.user_id AS tutor_id, u.username AS tutor_name,
                    s.subj_id, s.subj_name
    FROM study_session ss1
    JOIN activity_log al1 ON ss1.log_id=al1.log_id
    JOIN subject s ON ss1.subj_id=s.subj_id
    JOIN study_session ss2 ON ss1.subj_id=ss2.subj_id
    JOIN activity_log al2 ON ss2.log_id=al2.log_id
    JOIN user u ON al2.user_id=u.user_id
    WHERE al1.user_id=$user_id AND ss1.focus_rating<=5
      AND al2.user_id!=$user_id AND ss2.focus_rating>=8
");

// Feature 1: Incoming requests (someone wants ME to tutor them)
$incoming = $conn->query("
    SELECT tr.request_id, u.username AS requester, s.subj_name, tr.status, tr.requested_at
    FROM tutor_request tr
    JOIN user u ON tr.requester_id=u.user_id
    JOIN subject s ON tr.subj_id=s.subj_id
    WHERE tr.tutor_id=$user_id AND tr.status='Pending'
");

// Feature 2: Habit Impact Analyzer
$habit_result = $conn->query("
    SELECT al.log_date, wl.sleep_hours, wl.stress_level,
        (SELECT AVG(ss2.focus_rating)
         FROM activity_log al2 JOIN study_session ss2 ON al2.log_id=ss2.log_id
         WHERE al2.user_id=$user_id AND al2.log_date=al.log_date AND al2.log_type='study'
        ) AS avg_focus
    FROM activity_log al
    JOIN wellness_log wl ON al.log_id=wl.log_id
    WHERE al.user_id=$user_id AND al.log_type='wellness'
    ORDER BY al.log_date DESC LIMIT 7
");

// Feature 5: Leaderboard
$leaderboard = $conn->query("
    SELECT u.user_id, u.username,
           ROUND(SUM(TIMESTAMPDIFF(MINUTE,ss.start_time,ss.end_time)/60.0),1) AS total_hours
    FROM user u
    JOIN group_member gm ON u.user_id=gm.user_id
    JOIN activity_log al ON u.user_id=al.user_id
    JOIN study_session ss ON al.log_id=ss.log_id
    WHERE gm.grp_id IN (SELECT grp_id FROM group_member WHERE user_id=$user_id)
      AND al.log_type='study'
    GROUP BY u.user_id,u.username
    ORDER BY total_hours DESC LIMIT 5
");

// Feature 5: Incoming challenges
$incoming_challenges = $conn->query("
    SELECT c.challenge_id, u.username AS challenger, c.created_at
    FROM challenge c JOIN user u ON c.challenger_id=u.user_id
    WHERE c.challenged_id=$user_id AND c.status='Pending'
");
// Calculative Feature: Study Efficiency Score
$efficiency_data = $conn->query("
    SELECT 
        ROUND(AVG(ss.focus_rating), 1) AS avg_focus,
        ROUND(AVG(wl.sleep_hours), 1) AS avg_sleep,
        ROUND(AVG(wl.stress_level), 1) AS avg_stress
    FROM activity_log al
    LEFT JOIN study_session ss ON al.log_id = ss.log_id AND al.log_type = 'study'
    LEFT JOIN wellness_log wl ON al.log_id = wl.log_id AND al.log_type = 'wellness'
    WHERE al.user_id = $user_id
    HAVING avg_focus IS NOT NULL OR avg_sleep IS NOT NULL
")->fetch_assoc();

$eff_score  = null;
$eff_focus  = $efficiency_data['avg_focus']  ?? null;
$eff_sleep  = $efficiency_data['avg_sleep']  ?? null;
$eff_stress = $efficiency_data['avg_stress'] ?? null;

if ($eff_focus && $eff_sleep && $eff_stress) {
    $eff_score = round(
        ($eff_focus * 5) + ($eff_sleep * 3) + ((10 - $eff_stress) * 2),
        1
    );
}
// Graph: daily avg focus last 7 days
$graph_result = $conn->query("
    SELECT al.log_date, ROUND(AVG(ss.focus_rating),1) AS avg_focus
    FROM study_session ss JOIN activity_log al ON ss.log_id=al.log_id
    WHERE al.user_id=$user_id
    GROUP BY al.log_date ORDER BY al.log_date ASC LIMIT 7
");
$graph_dates = []; $graph_focus = [];
while ($gr = $graph_result->fetch_assoc()) {
    $graph_dates[] = $gr['log_date'];
    $graph_focus[] = $gr['avg_focus'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Student Dashboard - MindPace</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:'Segoe UI',sans-serif; background:#f0f2f5; }

.sidebar {
    position:fixed; top:0; left:0; width:230px; height:100vh;
    background:linear-gradient(180deg,#2d3748,#1a202c);
    padding:28px 20px; color:white; z-index:100;
}
.sidebar .logo { font-size:1.4em; font-weight:700; margin-bottom:3px; }
.sidebar .sub  { font-size:0.75em; color:#a0aec0; margin-bottom:28px; }
.sidebar .section-label { font-size:0.68em; color:#718096; text-transform:uppercase; letter-spacing:1px; margin:18px 0 6px; }
.sidebar a {
    display:flex; align-items:center; gap:10px;
    padding:9px 14px; border-radius:8px;
    color:#a0aec0; text-decoration:none; font-size:0.88em; margin-bottom:3px;
}
.sidebar a:hover { background:#4a5568; color:white; }
.sidebar .user-tag {
    position:absolute; bottom:20px; left:20px; right:20px;
    background:#4a5568; padding:12px 14px; border-radius:10px; font-size:0.83em;
}
.sidebar .user-tag .name { font-weight:600; }
.sidebar .user-tag .role { color:#a0aec0; font-size:0.85em; }

.main { margin-left:230px; padding:28px 30px; }
.topbar { display:flex; justify-content:space-between; align-items:center; margin-bottom:22px; }
.topbar h1 { font-size:1.4em; color:#2d3748; font-weight:700; }
.topbar .logout { background:#e53e3e; color:white; padding:8px 18px; border-radius:8px; text-decoration:none; font-size:0.85em; }

/* Badge bar */
.badge-bar {
    background:linear-gradient(135deg,#667eea,#764ba2);
    border-radius:14px; padding:20px 25px;
    display:flex; align-items:center; gap:18px;
    margin-bottom:22px; color:white;
}
.badge-bar .icon { font-size:2.8em; }
.badge-bar .info h3 { font-size:1.1em; }
.badge-bar .info p  { font-size:0.82em; opacity:0.85; margin-top:3px; }
.badge-bar .hours {
    margin-left:auto; background:rgba(255,255,255,0.2);
    padding:8px 18px; border-radius:20px; font-weight:700; font-size:0.95em;
}

/* Stat pills */
.stat-row { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; margin-bottom:22px; }
.stat-pill {
    background:white; border-radius:12px; padding:18px 20px;
    box-shadow:0 2px 8px rgba(0,0,0,0.06); text-align:center;
}
.stat-pill .num { font-size:1.9em; font-weight:700; }
.stat-pill .lbl { color:#718096; font-size:0.8em; margin-top:4px; }

/* Grid layouts */
.grid-2 { display:grid; grid-template-columns:1fr 1fr; gap:18px; margin-bottom:18px; }
.grid-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:18px; margin-bottom:18px; }

/* Cards */
.card { background:white; border-radius:14px; padding:22px; box-shadow:0 2px 8px rgba(0,0,0,0.06); }
.card .card-title { font-size:0.95em; font-weight:700; color:#2d3748; margin-bottom:4px; }
.card .card-sub   { font-size:0.78em; color:#a0aec0; margin-bottom:16px; }

/* Forms */
label { font-size:0.78em; color:#718096; display:block; margin-bottom:3px; font-weight:500; }
select, input[type="number"], input[type="datetime-local"],
input[type="date"], input[type="text"] {
    width:100%; padding:9px 12px; border:2px solid #edf2f7;
    border-radius:8px; font-size:0.88em; margin-bottom:11px;
    background:#f7fafc; transition:border 0.2s, background 0.2s;
}
select:focus, input:focus { outline:none; border-color:#667eea; background:white; }
.btn { width:100%; padding:10px; border:none; border-radius:9px; font-weight:700; cursor:pointer; font-size:0.88em; margin-top:2px; }
.btn-purple { background:linear-gradient(135deg,#667eea,#764ba2); color:white; }
.btn-teal   { background:linear-gradient(135deg,#38b2ac,#319795); color:white; }
.btn-orange { background:linear-gradient(135deg,#ed8936,#dd6b20); color:white; }
.btn-sm { width:auto; padding:5px 12px; font-size:0.8em; border:none; border-radius:6px; cursor:pointer; font-weight:600; }
.btn-send    { background:#667eea; color:white; }
.btn-accept  { background:#48bb78; color:white; }
.btn-reject  { background:#fc8181; color:#742a2a; }
.btn:hover, .btn-sm:hover { opacity:0.85; }

/* Tables */
table { width:100%; border-collapse:collapse; font-size:0.85em; }
th { background:#f7fafc; color:#718096; padding:9px 10px; text-align:left; font-size:0.75em; text-transform:uppercase; letter-spacing:0.5px; }
td { padding:9px 10px; border-bottom:1px solid #f0f4f8; color:#2d3748; vertical-align:middle; }
tr:last-child td { border-bottom:none; }

/* Status badges */
.badge { padding:3px 10px; border-radius:20px; font-size:0.75em; font-weight:600; display:inline-block; }
.badge-pending  { background:#fefcbf; color:#975a16; }
.badge-accepted { background:#c6f6d5; color:#276749; }
.badge-rejected { background:#fed7d7; color:#9b2c2c; }
.badge-low  { background:#fed7d7; color:#c53030; }
.badge-high { background:#c6f6d5; color:#276749; }
.badge-mid  { background:#feebc8; color:#c05621; }

/* Messages */
.msg { padding:11px 16px; border-radius:9px; margin-bottom:18px; font-size:0.88em; font-weight:500; }
.msg.success { background:#f0fff4; color:#276749; border:1px solid #c6f6d5; }
.msg.warn    { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
.empty { text-align:center; color:#a0aec0; padding:22px; font-size:0.85em; }

/* Notification dot */
.notif-dot { background:#e53e3e; color:white; font-size:0.65em; padding:1px 5px; border-radius:10px; margin-left:6px; vertical-align:middle; }
</style>
</head>
<body>

<!-- SIDEBAR -->
<div class="sidebar">
    <div class="logo">🎓 MindPace</div>
    <div class="sub">Student Portal</div>

    <div class="section-label">Overview</div>
    <a href="#">📊 Dashboard</a>

    <div class="section-label">Log Data</div>
    <a href="#">📚 Study Session</a>
    <a href="#">💤 Wellness</a>
    <a href="#">👥 Study Groups</a>

    <div class="section-label">Social</div>
    <a href="#">🤝 Tutors
        <?php if($incoming && $incoming->num_rows > 0) echo "<span class='notif-dot'>".$incoming->num_rows."</span>"; ?>
    </a>
    <a href="#">👑 Leaderboard
        <?php if($incoming_challenges && $incoming_challenges->num_rows > 0) echo "<span class='notif-dot'>".$incoming_challenges->num_rows."</span>"; ?>
    </a>

    <div class="user-tag">
        <div class="name">👤 <?php echo htmlspecialchars($username); ?></div>
        <div class="role">Student</div>
    </div>
</div>

<!-- MAIN -->
<div class="main">
    <div class="topbar">
        <h1>Welcome back, <?php echo htmlspecialchars($username); ?> 👋</h1>
        <a href="logout.php" class="logout">Logout</a>
    </div>

    <?php echo $message; ?>

    <!-- BADGE BAR -->
    <div class="badge-bar">
        <div class="icon"><?php echo $top_badge['achv_icon']; ?></div>
        <div class="info">
            <h3><?php echo htmlspecialchars($top_badge['achv_name']); ?></h3>
            <p>Your highest earned achievement — keep studying to unlock more!</p>
        </div>
        <div class="hours">⏱ <?php echo $total_hours; ?> hrs total</div>
    </div>

    <!-- STAT PILLS -->
    <?php
    $session_count = $conn->query("SELECT COUNT(*) AS c FROM study_session ss JOIN activity_log al ON ss.log_id=al.log_id WHERE al.user_id=$user_id")->fetch_assoc()['c'];
    $wellness_count = $conn->query("SELECT COUNT(*) AS c FROM wellness_log wl JOIN activity_log al ON wl.log_id=al.log_id WHERE al.user_id=$user_id")->fetch_assoc()['c'];
    $achv_count = $conn->query("SELECT COUNT(*) AS c FROM user_achievement WHERE user_id=$user_id")->fetch_assoc()['c'];
    ?>
    <div class="stat-row">
        <div class="stat-pill">
            <div class="num" style="color:#667eea"><?=$session_count?></div>
            <div class="lbl">📚 Sessions Logged</div>
        </div>
        <div class="stat-pill">
            <div class="num" style="color:#38b2ac"><?=$wellness_count?></div>
            <div class="lbl">💤 Wellness Check-ins</div>
        </div>
        <div class="stat-pill">
            <div class="num" style="color:#ed8936"><?=$achv_count?></div>
            <div class="lbl">🏆 Achievements Earned</div>
        </div>
    </div>

    <!-- ROW 1: Log Forms -->
    <div class="grid-3">
        <!-- Log Study -->
        <div class="card">
            <div class="card-title">📚 Log Study Session</div>
            <div class="card-sub">Record your focus and study time</div>
            <form method="POST">
                <label>Subject</label>
                <select name="subj_id" required>
                    <option value="">-- Choose --</option>
                    <?php mysqli_data_seek($subjects_result,0); while($r=$subjects_result->fetch_assoc()): ?>
                    <option value="<?=$r['subj_id']?>"><?=htmlspecialchars($r['subj_name'])?></option>
                    <?php endwhile; ?>
                </select>
                <label>Start Time</label>
                <input type="datetime-local" name="start_time" required>
                <label>End Time</label>
                <input type="datetime-local" name="end_time" required>
                <label>Focus Rating (1–10)</label>
                <input type="number" name="focus" min="1" max="10" required>
                <button type="submit" name="log_study" class="btn btn-purple">Save Session</button>
            </form>
        </div>

        <!-- Log Wellness -->
        <div class="card">
            <div class="card-title">💤 Wellness Check-in</div>
            <div class="card-sub">Track your sleep and stress daily</div>
            <form method="POST">
                <label>Date</label>
                <input type="date" name="log_date" value="<?=date('Y-m-d')?>" required>
                <label>Sleep Hours</label>
                <input type="number" name="sleep" step="0.5" min="0" max="24" required>
                <label>Stress Level (1–10)</label>
                <input type="number" name="stress" min="1" max="10" required>
                <button type="submit" name="log_wellness" class="btn btn-teal">Save Wellness</button>
            </form>
        </div>

        <!-- Create Group -->
        <div class="card">
            <div class="card-title">👥 Create Study Group</div>
            <div class="card-sub">Start a group and invite peers</div>
            <form method="POST">
                <label>Group Name</label>
                <input type="text" name="group_name" placeholder="e.g. Midnight Coders" required>
                <label>Invite Members (Ctrl+click for multiple)</label>
                <select name="members[]" multiple style="height:85px;">
                    <?php mysqli_data_seek($students_result,0); while($s=$students_result->fetch_assoc()): ?>
                    <option value="<?=$s['user_id']?>"><?=htmlspecialchars($s['username'])?></option>
                    <?php endwhile; ?>
                </select>
                <button type="submit" name="create_group" class="btn btn-orange" style="margin-top:8px;">Create Group</button>
            </form>
        </div>
    </div>

    <!-- ROW 2: Graph + Achievements -->
    <div class="grid-2">
        <!-- Focus Graph -->
        <div class="card">
            <div class="card-title">📈 Focus Trend — Last 7 Days</div>
            <div class="card-sub">Your daily average focus rating over time</div>
            <canvas id="focusChart" height="150"></canvas>
        </div>

        <!-- Achievements (Feature 6) -->
        <div class="card">
            <div class="card-title">🏆 Achievement Tracker</div>
            <div class="card-sub">Dynamically awarded based on your total study hours</div>
            <?php if($achievements && $achievements->num_rows > 0): mysqli_data_seek($achievements,0); ?>
            <table>
                <tr><th>Badge</th><th>Achievement</th><th>Required</th></tr>
                <?php while($a=$achievements->fetch_assoc()): ?>
                <tr>
                    <td style="font-size:1.4em"><?=$a['achv_icon']?></td>
                    <td><strong><?=htmlspecialchars($a['achv_name'])?></strong></td>
                    <td><?=$a['required_hours']?> hrs</td>
                </tr>
                <?php endwhile; ?>
            </table>
            <?php else: ?>
            <p class="empty">Log 5+ hours of study to earn your first achievement!</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- ROW 3: Tutor Matching + Incoming Requests (Feature 1) -->
    <div class="grid-2">
        <!-- Recommended Tutors -->
        <div class="card">
            <div class="card-title">🤝 Recommended Peer Tutors</div>
            <div class="card-sub">Students who scored 8+ in subjects where your focus was ≤5</div>
            <?php if($tutor_result && $tutor_result->num_rows > 0): ?>
            <table>
                <tr><th>Tutor</th><th>Subject</th><th>Action</th></tr>
                <?php while($r=$tutor_result->fetch_assoc()):
                    // Check if request already sent
                    $already = $conn->query("SELECT status FROM tutor_request WHERE requester_id=$user_id AND tutor_id={$r['tutor_id']} AND subj_id={$r['subj_id']}")->fetch_assoc();
                ?>
                <tr>
                    <td><strong><?=htmlspecialchars($r['tutor_name'])?></strong></td>
                    <td><?=htmlspecialchars($r['subj_name'])?></td>
                    <td>
                        <?php if($already): ?>
                        <span class="badge badge-<?=strtolower($already['status'])?>"><?=$already['status']?></span>
                        <?php else: ?>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="tutor_id" value="<?=$r['tutor_id']?>">
                            <input type="hidden" name="req_subj_id" value="<?=$r['subj_id']?>">
                            <button type="submit" name="send_request" class="btn-sm btn-send">Request</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </table>
            <?php else: ?>
            <p class="empty">No matches yet. Log sessions with focus ≤5 to find tutors.</p>
            <?php endif; ?>
        </div>

        <!-- Incoming Tutor Requests -->
        <div class="card">
            <div class="card-title">📩 Incoming Tutor Requests</div>
            <div class="card-sub">Students requesting your help — accept or reject</div>
            <?php
            mysqli_data_seek($incoming, 0);
            if($incoming && $incoming->num_rows > 0): ?>
            <table>
                <tr><th>From</th><th>Subject</th><th>Action</th></tr>
                <?php while($r=$incoming->fetch_assoc()): ?>
                <tr>
                    <td><strong><?=htmlspecialchars($r['requester'])?></strong></td>
                    <td><?=htmlspecialchars($r['subj_name'])?></td>
                    <td style="display:flex;gap:6px;">
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="request_id" value="<?=$r['request_id']?>">
                            <input type="hidden" name="response" value="Accepted">
                            <button type="submit" name="respond_request" class="btn-sm btn-accept">Accept</button>
                        </form>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="request_id" value="<?=$r['request_id']?>">
                            <input type="hidden" name="response" value="Rejected">
                            <button type="submit" name="respond_request" class="btn-sm btn-reject">Reject</button>
                        </form>
                    </td>
                </tr>
                <?php endwhile; ?>
            </table>
            <?php else: ?>
            <p class="empty">No incoming requests right now.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- ROW 4: Habit Analyzer + Leaderboard (Features 2 & 5) -->
    <div class="grid-2">
        <!-- Habit Analyzer -->
        <div class="card">
            <div class="card-title">📊 Habit Impact Analyzer</div>
            <div class="card-sub">How your sleep & stress correlates with focus</div>
            <?php if($habit_result && $habit_result->num_rows > 0): ?>
            <table>
                <tr><th>Date</th><th>Sleep</th><th>Stress</th><th>Avg Focus</th></tr>
                <?php while($r=$habit_result->fetch_assoc()):
                    $fv = $r['avg_focus'] ? round($r['avg_focus'],1) : "—";
                    $fc = $r['avg_focus'] ? ($r['avg_focus']>=7 ? 'badge-high' : ($r['avg_focus']>=5 ? 'badge-mid' : 'badge-low')) : '';
                ?>
                <tr>
                    <td><?=$r['log_date']?></td>
                    <td><?=$r['sleep_hours']?> hrs</td>
                    <td><?=$r['stress_level']?>/10</td>
                    <td><?=$r['avg_focus'] ? "<span class='badge $fc'>$fv</span>" : "—"?></td>
                </tr>
                <?php endwhile; ?>
            </table>
            <?php else: ?>
            <p class="empty">Log wellness and study data to see your habit patterns.</p>
            <?php endif; ?>
        </div>
        </div><!-- end grid-2 row 4 -->
        <!-- STUDY EFFICIENCY SCORE CALCULATOR -->
<div class="card" style="margin-bottom:18px;">
    <div class="card-title">🧮 Study Efficiency Score Calculator</div>
    <div class="card-sub">
        Formula: (Avg Focus × 5) + (Avg Sleep × 3) + ((10 − Avg Stress) × 2) = Score out of ~94
    </div>

    <?php if($eff_score !== null): 
        $color    = $eff_score >= 70 ? '#38a169' : ($eff_score >= 45 ? '#d69e2e' : '#e53e3e');
        $label    = $eff_score >= 70 ? 'Excellent' : ($eff_score >= 45 ? 'Moderate' : 'Needs Improvement');
        $bar_pct  = min(100, round(($eff_score / 94) * 100));
    ?>

    <div style="display:grid; grid-template-columns:1fr 1fr 1fr 1fr; gap:16px; margin-bottom:22px;">
        
        <div style="background:#f7fafc; border-radius:12px; padding:16px; text-align:center;">
            <div style="font-size:0.75em; color:#718096; margin-bottom:6px; text-transform:uppercase; letter-spacing:0.5px;">Avg Focus</div>
            <div style="font-size:2em; font-weight:700; color:#667eea"><?=$eff_focus?></div>
            <div style="font-size:0.75em; color:#a0aec0;">out of 10</div>
            <div style="font-size:0.8em; color:#667eea; margin-top:6px; font-weight:600;">× 5 = <?=round($eff_focus*5,1)?> pts</div>
        </div>

        <div style="background:#f7fafc; border-radius:12px; padding:16px; text-align:center;">
            <div style="font-size:0.75em; color:#718096; margin-bottom:6px; text-transform:uppercase; letter-spacing:0.5px;">Avg Sleep</div>
            <div style="font-size:2em; font-weight:700; color:#38b2ac"><?=$eff_sleep?></div>
            <div style="font-size:0.75em; color:#a0aec0;">hours</div>
            <div style="font-size:0.8em; color:#38b2ac; margin-top:6px; font-weight:600;">× 3 = <?=round($eff_sleep*3,1)?> pts</div>
        </div>

        <div style="background:#f7fafc; border-radius:12px; padding:16px; text-align:center;">
            <div style="font-size:0.75em; color:#718096; margin-bottom:6px; text-transform:uppercase; letter-spacing:0.5px;">Avg Stress</div>
            <div style="font-size:2em; font-weight:700; color:#e53e3e"><?=$eff_stress?></div>
            <div style="font-size:0.75em; color:#a0aec0;">out of 10</div>
            <div style="font-size:0.8em; color:#e53e3e; margin-top:6px; font-weight:600;">(10−<?=$eff_stress?>) × 2 = <?=round((10-$eff_stress)*2,1)?> pts</div>
        </div>

        <div style="background:<?=$color?>; border-radius:12px; padding:16px; text-align:center; color:white;">
            <div style="font-size:0.75em; opacity:0.85; margin-bottom:6px; text-transform:uppercase; letter-spacing:0.5px;">Efficiency Score</div>
            <div style="font-size:2.5em; font-weight:700;"><?=$eff_score?></div>
            <div style="font-size:0.75em; opacity:0.85;">out of 94</div>
            <div style="font-size:0.85em; font-weight:700; margin-top:6px;"><?=$label?></div>
        </div>
    </div>

    <div style="margin-bottom:10px;">
        <div style="display:flex; justify-content:space-between; font-size:0.78em; color:#718096; margin-bottom:6px;">
            <span>0</span>
            <span style="font-weight:600; color:<?=$color?>"><?=$bar_pct?>% efficiency</span>
            <span>94</span>
        </div>
        <div style="background:#e2e8f0; border-radius:20px; height:12px;">
            <div style="width:<?=$bar_pct?>%; background:<?=$color?>; border-radius:20px; height:12px;"></div>
        </div>
    </div>

    <div style="background:#f7fafc; border-radius:10px; padding:14px; font-size:0.83em; color:#4a5568; text-align:center;">
        (<?=$eff_focus?> × 5) + (<?=$eff_sleep?> × 3) + ((10 − <?=$eff_stress?>) × 2) 
        = <strong><?=round($eff_focus*5,1)?> + <?=round($eff_sleep*3,1)?> + <?=round((10-$eff_stress)*2,1)?></strong>
        = <strong style="color:<?=$color?>;font-size:1.1em"><?=$eff_score?> pts</strong>
    </div>

    <?php else: ?>
    <div class="empty">
        Log at least one study session and one wellness entry to calculate your efficiency score.
    </div>
    <?php endif; ?>
</div>

        <!-- Leaderboard + Challenge (Feature 5) -->
        <div class="card">
            <div class="card-title">👑 Leaderboard Challenge</div>
            <div class="card-sub">Top students in your groups — challenge them!</div>
            <?php if($leaderboard && $leaderboard->num_rows > 0):
                $medals = ["🥇","🥈","🥉","4️⃣","5️⃣"]; $rank=0;
            ?>
            <table>
                <tr><th>#</th><th>Student</th><th>Hours</th><th>Challenge</th></tr>
                <?php while($r=$leaderboard->fetch_assoc()):
                    $is_me = ($r['user_id'] == $user_id);
                    $already_ch = $conn->query("SELECT status FROM challenge WHERE challenger_id=$user_id AND challenged_id={$r['user_id']} AND status='Pending'")->fetch_assoc();
                ?>
                <tr <?=$is_me ? "style='background:#f7fafc;'" : ""?>>
                    <td><?=$medals[$rank++]?></td>
                    <td><strong><?=htmlspecialchars($r['username'])?></strong> <?=$is_me?"<span style='color:#a0aec0;font-size:0.8em'>(you)</span>":""?></td>
                    <td><?=$r['total_hours']?> hrs</td>
                    <td>
                        <?php if($is_me): ?>
                        <span style="color:#a0aec0;font-size:0.8em">—</span>
                        <?php elseif($already_ch): ?>
                        <span class="badge badge-pending">Pending</span>
                        <?php else: ?>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="challenged_id" value="<?=$r['user_id']?>">
                            <button type="submit" name="send_challenge" class="btn-sm btn-send">⚔️ Challenge</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </table>

            <!-- Incoming challenges -->
            <?php
            mysqli_data_seek($incoming_challenges, 0);
            if($incoming_challenges && $incoming_challenges->num_rows > 0): ?>
            <div style="margin-top:16px;padding-top:14px;border-top:1px solid #f0f4f8;">
                <div style="font-size:0.8em;font-weight:700;color:#2d3748;margin-bottom:8px;">⚔️ Challenges Received</div>
                <?php while($c=$incoming_challenges->fetch_assoc()): ?>
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                    <span style="font-size:0.85em"><strong><?=htmlspecialchars($c['challenger'])?></strong> challenged you!</span>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="challenge_id" value="<?=$c['challenge_id']?>">
                        <button type="submit" name="accept_challenge" class="btn-sm btn-accept">Accept</button>
                    </form>
                </div>
                <?php endwhile; ?>
            </div>
            <?php endif; ?>

            <?php else: ?>
            <p class="empty">Join a group and log sessions to appear on the leaderboard.</p>
            <?php endif; ?>
        </div>
    </div>

</div><!-- end .main -->

<script>
const ctx = document.getElementById('focusChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($graph_dates); ?>,
        datasets: [{
            label: 'Avg Focus',
            data: <?php echo json_encode($graph_focus); ?>,
            borderColor: '#667eea',
            backgroundColor: 'rgba(102,126,234,0.08)',
            borderWidth: 2.5,
            pointBackgroundColor: '#667eea',
            pointRadius: 5,
            tension: 0.4,
            fill: true
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: { min:0, max:10, grid:{ color:'#f0f4f8' }, ticks:{ color:'#718096' } },
            x: { grid:{ display:false }, ticks:{ color:'#718096' } }
        },
        plugins: { legend:{ display:false } }
    }
});
</script>
</body>
</html>