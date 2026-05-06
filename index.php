<?php
session_start();
require 'db_connect.php';
$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $conn->real_escape_string($_POST['email']);
    $result = $conn->query("SELECT user_id, username, user_type FROM user WHERE email='$email'");
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $_SESSION['user_id']   = $row['user_id'];
        $_SESSION['username']  = $row['username'];
        $_SESSION['user_type'] = $row['user_type'];
        if ($row['user_type'] == 'student')      header("Location: student_dashboard.php");
        elseif ($row['user_type'] == 'counsellor') header("Location: counsellor_dashboard.php");
        elseif ($row['user_type'] == 'admin')    header("Location: admin_dashboard.php");
        exit();
    } else {
        $error = "Email not found.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>MindPace Login</title>
<style>
* { margin:0; padding:0; box-sizing:border-box; }
body {
    font-family:'Segoe UI',sans-serif;
    background: linear-gradient(135deg,#667eea,#764ba2);
    display:flex; justify-content:center; align-items:center; height:100vh;
}
.card {
    background:white; padding:45px 40px; border-radius:20px;
    box-shadow:0 25px 60px rgba(0,0,0,0.25); width:380px; text-align:center;
}
.logo { font-size:3em; margin-bottom:10px; }
h2 { color:#2d3748; font-size:1.6em; }
.sub { color:#718096; font-size:0.9em; margin-bottom:30px; }
input {
    width:100%; padding:13px 15px; margin-bottom:15px;
    border:2px solid #e2e8f0; border-radius:10px; font-size:1em;
}
input:focus { outline:none; border-color:#667eea; }
button {
    width:100%; padding:13px;
    background:linear-gradient(135deg,#667eea,#764ba2);
    color:white; border:none; border-radius:10px;
    font-size:1em; font-weight:bold; cursor:pointer;
}
button:hover { opacity:0.9; }
.error { color:#e53e3e; font-size:0.88em; margin-bottom:12px; }
.hints {
    margin-top:22px; background:#f7fafc; padding:14px;
    border-radius:10px; font-size:0.8em; color:#4a5568; text-align:left;
}
.hints strong { display:block; margin-bottom:6px; }
</style>
</head>
<body>
<div class="card">
    <div class="logo"></div>
    <h2>MindPace</h2>
    <p class="sub">Student Wellness & Study Tracker</p>
    <?php if($error) echo "<p class='error'>$error</p>"; ?>
    <form method="POST">
        <input type="email" name="email" placeholder="Enter your email" required>
        <button type="submit">Log In →</button>
    </form>
    <div class="hints">
        <strong>Test Accounts:</strong>
        Student: student@test.com<br>
        Counsellor: counsellor@test.com<br>
        Admin: admin@test.com
    </div>
</div>
</body>
</html>