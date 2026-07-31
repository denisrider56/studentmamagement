<?php
session_start();
require 'db.php';

// ── Auth guard ──────────────────────────────────────────────────────────────
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

// Check and add profile_pic column to users table if missing
$checkPicCol = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_pic'");
if ($checkPicCol && $checkPicCol->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN profile_pic VARCHAR(255) NULL AFTER role");
}

// ── Fetch THIS student's profile only ───
$stmt = $conn->prepare(
    "SELECT s.id, s.student_name, s.regno, s.course, s.email, s.contact, s.created_at,
            u.username, u.profile_pic
     FROM students s
     INNER JOIN users u ON s.user_id = u.id
     WHERE s.user_id = ?
     LIMIT 1"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

// ── If no student profile found, show an error ─────────────────────────────
if (!$student) {
    session_destroy();
    header("Location: index.php?err=profile");
    exit;
}

$active_page = $_GET['page'] ?? 'overview';
$allowed_pages = ['overview', 'marks', 'profile', 'chat'];
if (!in_array($active_page, $allowed_pages)) $active_page = 'overview';

$msg = ''; $msg_type = '';

// ── Handle Profile Picture Actions ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Upload Profile Picture
    if (isset($_POST['action']) && $_POST['action'] === 'upload_profile_pic') {
        if (isset($_FILES['profile_pic']) && $_FILES['profile_pic']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['profile_pic'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

            if (in_array($ext, $allowed)) {
                if ($file['size'] <= 5 * 1024 * 1024) { // Max 5MB
                    if (!is_dir('uploads')) {
                        mkdir('uploads', 0777, true);
                    }
                    $filename = 'avatar_' . $user_id . '_' . time() . '.' . $ext;
                    $target = 'uploads/' . $filename;

                    if (move_uploaded_file($file['tmp_name'], $target)) {
                        // Delete old profile picture if exists
                        if (!empty($student['profile_pic']) && file_exists($student['profile_pic'])) {
                            @unlink($student['profile_pic']);
                        }
                        $upd = $conn->prepare("UPDATE users SET profile_pic = ? WHERE id = ?");
                        $upd->bind_param("si", $target, $user_id);
                        $upd->execute();
                        $upd->close();

                        $student['profile_pic'] = $target;
                        $msg = "Profile picture updated successfully."; $msg_type = 'success';
                    } else {
                        $msg = "Failed to upload file."; $msg_type = 'error';
                    }
                } else {
                    $msg = "Image file size must be 5MB or less."; $msg_type = 'error';
                }
            } else {
                $msg = "Invalid file type. Allowed formats: JPG, JPEG, PNG, WEBP, GIF."; $msg_type = 'error';
            }
        } else {
            $msg = "Please select an image file to upload."; $msg_type = 'error';
        }
        $active_page = 'profile';
    }

    // Remove Profile Picture
    if (isset($_POST['action']) && $_POST['action'] === 'remove_profile_pic') {
        if (!empty($student['profile_pic']) && file_exists($student['profile_pic'])) {
            @unlink($student['profile_pic']);
        }
        $upd = $conn->prepare("UPDATE users SET profile_pic = NULL WHERE id = ?");
        $upd->bind_param("i", $user_id);
        $upd->execute();
        $upd->close();

        $student['profile_pic'] = null;
        $msg = "Profile picture removed."; $msg_type = 'success';
        $active_page = 'profile';
    }
}

// ── Fetch ONLY this student's marks ──────
$stmt2 = $conn->prepare(
    "SELECT m.id, m.score, m.created_at AS mark_date,
            c.courseunit_name, c.code
     FROM marks m
     INNER JOIN courseunit c ON m.courseunit_code = c.code
     WHERE m.regno = ?
     ORDER BY c.courseunit_name ASC"
);
$stmt2->bind_param("s", $student['regno']);
$stmt2->execute();
$marks = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt2->close();

// ── Compute statistics ──────────────────────────────────────────────────────
$total_units = count($marks);
$avg = $highest = $lowest = null;
if ($total_units > 0) {
    $scores  = array_column($marks, 'score');
    $avg     = round(array_sum($scores) / $total_units, 1);
    $highest = max($scores);
    $lowest  = min($scores);
}

function getGrade(float $score): array {
    if ($score >= 80) return ['A', '#00E676', 'Excellent'];
    if ($score >= 70) return ['B', '#00B0FF', 'Good'];
    if ($score >= 60) return ['C', '#FFD600', 'Average'];
    if ($score >= 50) return ['D', '#FF9100', 'Pass'];
    return ['F', '#FF1744', 'Fail'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard – EduManage</title>
    <meta name="description" content="View your personal marks, academic stats, profile, and chat on EduManage Student Portal.">
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome 6.5 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <!-- Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-w: 268px;
            --topbar-h: 68px;
            --primary: #1200FF;
            --accent: #00E5FF;
            --gradient-mid: #0066FF;
            --bg: #060620;
            --sidebar-bg: #080828;
            --surface: #0D0D30;
            --surface2: #141445;
            --border: rgba(0, 229, 255, 0.08);
            --green: #00E676;
            --blue: #00B0FF;
            --yellow: #FFD600;
            --orange: #FF9100;
            --red: #FF1744;
            --text: #F0F4FF;
            --muted: #8899BB;
            --glass: rgba(0, 229, 255, 0.03);
        }

        html, body { height: 100%; margin: 0; }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            color: var(--text);
            display: flex;
            min-height: 100vh;
        }

        /* ── Sidebar ───────────────────────────────────────────────────────── */
        .sidebar {
            width: var(--sidebar-w);
            flex-shrink: 0;
            background: var(--sidebar-bg);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            height: 100vh;
            position: sticky;
            top: 0;
            overflow-y: auto;
            z-index: 200;
        }
        .sidebar::-webkit-scrollbar { width: 4px; }
        .sidebar::-webkit-scrollbar-track { background: transparent; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(0,229,255,0.1); border-radius: 4px; }

        .sidebar-brand {
            padding: 26px 22px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 13px;
            flex-shrink: 0;
        }
        .brand-icon {
            width: 44px; height: 44px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 13px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px;
            color: #fff;
            box-shadow: 0 4px 18px rgba(18, 0, 255, 0.45);
            flex-shrink: 0;
        }
        .brand-name { font-size: 1.1rem; font-weight: 800; letter-spacing: -0.3px; line-height: 1.2; }
        .brand-sub  { font-size: 0.68rem; color: var(--muted); font-weight: 500; margin-top: 1px; }

        .sidebar-user {
            padding: 18px 22px;
            border-bottom: 1px solid var(--border);
            flex-shrink: 0;
        }
        .user-avatar {
            width: 50px; height: 50px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px;
            color: #fff;
            margin-bottom: 10px;
            box-shadow: 0 4px 14px rgba(18, 0, 255, 0.35);
            overflow: hidden;
        }
        .avatar-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }
        .user-name  { font-weight: 700; font-size: 0.95rem; line-height: 1.3; }
        .user-regno { font-size: 0.72rem; color: var(--muted); margin-top: 3px; font-family: monospace; letter-spacing: 0.3px; }
        .user-badge {
            display: inline-block;
            margin-top: 7px;
            padding: 3px 11px;
            border-radius: 20px;
            font-size: 0.68rem; font-weight: 700;
            background: rgba(0, 229, 255, 0.15);
            color: var(--accent);
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        .sidebar-nav { padding: 14px 10px; flex: 1; }
        .nav-section-label {
            font-size: 0.67rem; font-weight: 700;
            color: rgba(136,153,187,0.6);
            text-transform: uppercase;
            letter-spacing: 0.9px;
            padding: 0 14px;
            margin: 14px 0 6px;
        }
        .nav-item {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 11px 14px;
            border-radius: 11px;
            color: var(--muted);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 500;
            transition: background 0.2s, color 0.2s;
            margin-bottom: 3px;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .nav-item:hover { background: rgba(0, 229, 255, 0.06); color: var(--text); }
        .nav-item.active {
            background: linear-gradient(135deg, rgba(18, 0, 255, 0.25), rgba(0, 229, 255, 0.12));
            color: #fff;
            font-weight: 600;
            border-color: rgba(0, 229, 255, 0.2);
        }
        .nav-item .ni { font-size: 15px; width: 22px; text-align: center; flex-shrink: 0; }
        .nav-badge {
            margin-left: auto;
            background: rgba(0, 229, 255, 0.2);
            color: var(--accent);
            font-size: 0.7rem; font-weight: 700;
            padding: 2px 7px; border-radius: 10px;
        }

        .sidebar-footer {
            padding: 12px 10px 18px;
            border-top: 1px solid var(--border);
            flex-shrink: 0;
        }
        .nav-item.logout { color: #ff8a80; }
        .nav-item.logout:hover { background: rgba(255, 23, 68, 0.08); color: var(--red); }

        /* ── Main wrapper ──────────────────────────────────────────────────── */
        .main-wrap {
            flex: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
            overflow-x: hidden;
        }

        /* ── Topbar ────────────────────────────────────────────────────────── */
        .topbar {
            height: var(--topbar-h);
            background: rgba(8, 8, 40, 0.85);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 28px;
            position: sticky;
            top: 0;
            z-index: 100;
            flex-shrink: 0;
        }
        .topbar-title { font-size: 1.15rem; font-weight: 700; }
        .topbar-subtitle { font-size: 0.78rem; color: var(--muted); margin-top: 2px; }
        .time-pill {
            padding: 6px 14px;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 20px;
            font-size: 0.8rem; color: var(--muted);
            font-variant-numeric: tabular-nums;
        }

        .hamburger {
            display: none;
            background: none; border: 1px solid var(--border);
            color: var(--text); font-size: 16px; cursor: pointer;
            padding: 7px 10px; border-radius: 8px;
            transition: background 0.2s;
        }
        .hamburger:hover { background: rgba(0, 229, 255, 0.06); }

        /* ── Page content ──────────────────────────────────────────────────── */
        .content { padding: 28px 30px; flex: 1; }
        .page { animation: fadeUp 0.35s ease both; }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(14px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* ── Alerts ── */
        .alert-custom-success {
            padding: 12px 16px; border-radius: 10px; font-size: 0.875rem; margin-bottom: 22px;
            display: flex; align-items: center; gap: 8px;
            background: rgba(0, 230, 118, 0.1); border: 1px solid rgba(0, 230, 118, 0.3); color: var(--green);
        }
        .alert-custom-error {
            padding: 12px 16px; border-radius: 10px; font-size: 0.875rem; margin-bottom: 22px;
            display: flex; align-items: center; gap: 8px;
            background: rgba(255, 23, 68, 0.1); border: 1px solid rgba(255, 23, 68, 0.3); color: var(--red);
        }

        /* ── Stats grid ────────────────────────────────────────────────────── */
        .stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px 18px;
            position: relative;
            overflow: hidden;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 14px 38px rgba(0,0,0,0.35); }
        .stat-card::before {
            content: '';
            position: absolute; top: 0; left: 0; right: 0; height: 3px;
        }
        .stat-card.s-purple::before { background: linear-gradient(90deg, var(--primary), var(--accent)); }
        .stat-card.s-green::before  { background: linear-gradient(90deg, #00C853, var(--green)); }
        .stat-card.s-blue::before   { background: linear-gradient(90deg, var(--gradient-mid), var(--accent)); }
        .stat-card.s-orange::before { background: linear-gradient(90deg, var(--orange), var(--yellow)); }
        .stat-icon-bg { position: absolute; top: 16px; right: 16px; font-size: 24px; opacity: 0.1; color: var(--accent); }
        .stat-label { font-size: 0.73rem; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-value { font-size: 2.1rem; font-weight: 800; margin: 8px 0 3px; letter-spacing: -1px; }
        .stat-sub   { font-size: 0.76rem; color: var(--muted); }

        /* ── Card ──────────────────────────────────────────────────────────── */
        .card-custom {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 22px;
            margin-bottom: 22px;
        }
        .card-link { color: var(--accent); font-size: 0.83rem; font-weight: 600; text-decoration: none; transition: opacity 0.2s; }
        .card-link:hover { opacity: 0.7; color: var(--accent); }

        /* ── Marks Table ───────────────────────────────────────────────────── */
        .marks-table { width: 100%; border-collapse: collapse; }
        .marks-table thead th {
            text-align: left; padding: 10px 14px;
            font-size: 0.71rem; font-weight: 700;
            color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px;
            border-bottom: 1px solid var(--border);
        }
        .marks-table tbody tr { border-bottom: 1px solid var(--border); transition: background 0.15s; }
        .marks-table tbody tr:last-child { border-bottom: none; }
        .marks-table tbody tr:hover { background: rgba(0, 229, 255, 0.03); }
        .marks-table tbody td { padding: 13px 14px; font-size: 0.875rem; vertical-align: middle; }

        .grade-pill {
            display: inline-flex; align-items: center; justify-content: center;
            width: 30px; height: 30px;
            border-radius: 8px; font-weight: 800; font-size: 0.85rem;
        }
        .bar-row { display: flex; align-items: center; gap: 9px; }
        .bar-track {
            flex: 1; height: 6px; min-width: 60px;
            background: rgba(0, 229, 255, 0.06);
            border-radius: 3px; overflow: hidden;
        }
        .bar-fill { height: 100%; border-radius: 3px; transition: width 1.2s ease; }
        .score-num { font-weight: 700; font-size: 0.875rem; min-width: 36px; }

        /* ── Profile ───────────────────────────────────────────────────────── */
        .profile-avatar-lg {
            width: 82px; height: 82px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 32px;
            color: #fff;
            box-shadow: 0 6px 20px rgba(18, 0, 255, 0.35);
            flex-shrink: 0;
            overflow: hidden;
        }
        .profile-name { font-size: 1.25rem; font-weight: 800; margin-bottom: 4px; }
        .regno-tag {
            display: inline-block;
            padding: 3px 12px; border-radius: 20px;
            background: rgba(0, 229, 255, 0.12); color: var(--accent);
            font-size: 0.8rem; font-weight: 600; font-family: monospace;
            margin-bottom: 16px;
        }
        .info-cell label { font-size: 0.7rem; color: var(--muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; display: block; margin-bottom: 4px; }
        .info-cell span  { font-size: 0.9rem; font-weight: 600; }

        .form-control-custom {
            padding: 11px 14px;
            background: rgba(0, 229, 255, 0.04);
            border: 1px solid var(--border);
            border-radius: 10px;
            color: var(--text);
            font-size: 0.875rem;
            font-family: 'Inter', sans-serif;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }
        .form-control-custom:focus { border-color: var(--accent); }

        .btn-glow {
            padding: 11px 20px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: #fff;
            border: none;
            border-radius: 10px;
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.15s, box-shadow 0.15s;
            box-shadow: 0 4px 14px rgba(18, 0, 255, 0.4);
        }
        .btn-glow:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(0, 229, 255, 0.3); color: #fff; }
        .btn-glow:active { transform: translateY(0); }

        .btn-danger-custom {
            padding: 6px 12px;
            background: rgba(255, 23, 68, 0.12);
            color: var(--red);
            border: 1px solid rgba(255, 23, 68, 0.25);
            border-radius: 8px;
            font-family: 'Inter', sans-serif;
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
        }
        .btn-danger-custom:hover { background: rgba(255, 23, 68, 0.22); }

        .btn-clear {
            padding: 11px 20px;
            background: rgba(0, 229, 255, 0.05);
            color: var(--muted);
            border: 1px solid var(--border);
            border-radius: 10px;
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
            transition: background 0.2s;
        }
        .btn-clear:hover { background: rgba(0, 229, 255, 0.08); color: var(--text); }

        /* ── Empty State ───────────────────────────────────────────────────── */
        .empty-state { text-align: center; padding: 50px 20px; color: var(--muted); }
        .empty-state .ei { font-size: 44px; margin-bottom: 12px; color: rgba(0,229,255,0.2); }

        .text-muted-custom { color: var(--muted) !important; }

        /* ── Mobile overlay ────────────────────────────────────────────────── */
        .sidebar-overlay {
            display: none;
            position: fixed; inset: 0;
            background: rgba(0,0,0,0.6);
            z-index: 199;
        }

        /* ── Responsive ────────────────────────────────────────────────────── */
        @media (max-width: 960px) {
            .sidebar {
                position: fixed;
                top: 0; left: 0; bottom: 0;
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            .sidebar.open { transform: translateX(0); }
            .sidebar-overlay.open { display: block; }
            .main-wrap { margin-left: 0; }
            .hamburger { display: flex; align-items: center; }
        }
        @media (max-width: 600px) {
            .content { padding: 16px; }
        }
    </style>
</head>
<body>

<!-- Overlay for mobile sidebar close -->
<div class="sidebar-overlay" id="overlay" onclick="closeSidebar()"></div>

<!-- ══ SIDEBAR ══════════════════════════════════════════════════════════════ -->
<aside class="sidebar" id="sidebar">

    <div class="sidebar-brand">
        <div class="brand-icon">
            <i class="fas fa-graduation-cap"></i>
        </div>
        <div>
            <div class="brand-name">EduManage</div>
            <div class="brand-sub">Student Portal</div>
        </div>
    </div>

    <div class="sidebar-user">
        <div class="user-avatar">
            <?php if (!empty($student['profile_pic']) && file_exists($student['profile_pic'])): ?>
                <img src="<?= htmlspecialchars($student['profile_pic']) ?>" alt="Avatar" class="avatar-img">
            <?php else: ?>
                <i class="fas fa-user-graduate"></i>
            <?php endif; ?>
        </div>
        <div class="user-name"><?= htmlspecialchars($student['student_name']) ?></div>
        <div class="user-regno"><?= htmlspecialchars($student['regno']) ?></div>
        <span class="user-badge">Student</span>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Navigation</div>

        <a href="?page=overview" class="nav-item <?= $active_page === 'overview' ? 'active' : '' ?>">
            <span class="ni"><i class="fas fa-chart-pie"></i></span> Overview
        </a>
        <a href="?page=marks" class="nav-item <?= $active_page === 'marks' ? 'active' : '' ?>">
            <span class="ni"><i class="fas fa-clipboard-list"></i></span> My Marks
        </a>
        <a href="?page=chat" class="nav-item <?= $active_page === 'chat' ? 'active' : '' ?>">
            <span class="ni"><i class="fas fa-comments"></i></span> Chat
            <span class="nav-badge d-none" id="chat-unread-badge">0</span>
        </a>
        <a href="?page=profile" class="nav-item <?= $active_page === 'profile' ? 'active' : '' ?>">
            <span class="ni"><i class="fas fa-user-circle"></i></span> My Profile
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="logout.php" class="nav-item logout">
            <span class="ni"><i class="fas fa-right-from-bracket"></i></span> Sign Out
        </a>
    </div>

</aside>

<!-- ══ MAIN WRAP ════════════════════════════════════════════════════════════ -->
<div class="main-wrap">

    <!-- Topbar -->
    <header class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="hamburger" id="hamburger" onclick="openSidebar()" aria-label="Open menu">
                <i class="fas fa-bars"></i>
            </button>
            <div>
                <div class="topbar-title">
                    <?php
                        $titles = ['overview' => 'Dashboard Overview', 'marks' => 'My Marks', 'profile' => 'My Profile', 'chat' => 'Messages & Discussion'];
                        echo $titles[$active_page];
                    ?>
                </div>
                <div class="topbar-subtitle"><?= date('l, F j, Y') ?></div>
            </div>
        </div>
        <div>
            <span class="time-pill" id="clock"></span>
        </div>
    </header>

    <!-- Page content -->
    <div class="content">

    <?php if ($msg): ?>
    <div class="alert-custom-<?= $msg_type ?>">
        <i class="fas <?= $msg_type === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
        <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>

    <!-- ══ OVERVIEW PAGE ══════════════════════════════════════════════════ -->
    <?php if ($active_page === 'overview'): ?>
    <div class="page">

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-purple">
                    <span class="stat-icon-bg"><i class="fas fa-book"></i></span>
                    <div class="stat-label">Units Assessed</div>
                    <div class="stat-value"><?= $total_units ?></div>
                    <div class="stat-sub">Course units with marks</div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-green">
                    <span class="stat-icon-bg"><i class="fas fa-chart-line"></i></span>
                    <div class="stat-label">Average Score</div>
                    <div class="stat-value"><?= $avg !== null ? $avg : '—' ?></div>
                    <div class="stat-sub"><?= $avg !== null ? 'Out of 100' : 'No marks yet' ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-blue">
                    <span class="stat-icon-bg"><i class="fas fa-trophy"></i></span>
                    <div class="stat-label">Highest Score</div>
                    <div class="stat-value"><?= $highest !== null ? $highest : '—' ?></div>
                    <div class="stat-sub"><?= $highest !== null ? 'Best performance' : 'No marks yet' ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-orange">
                    <span class="stat-icon-bg"><i class="fas fa-exclamation-triangle"></i></span>
                    <div class="stat-label">Lowest Score</div>
                    <div class="stat-value"><?= $lowest !== null ? $lowest : '—' ?></div>
                    <div class="stat-sub"><?= $lowest !== null ? 'Needs attention' : 'No marks yet' ?></div>
                </div>
            </div>
        </div>

        <!-- Preview table -->
        <div class="card-custom">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="fs-6 fw-bold mb-1">My Performance</h2>
                    <div class="small" style="color:var(--muted)"><?= $total_units ?> mark(s) recorded for <?= htmlspecialchars($student['student_name']) ?></div>
                </div>
                <?php if ($total_units > 0): ?>
                <a href="?page=marks" class="card-link">View all <i class="fas fa-arrow-right ms-1"></i></a>
                <?php endif; ?>
            </div>

            <?php if ($total_units > 0):
                $preview = array_slice($marks, 0, 5); ?>
            <div class="table-responsive">
            <table class="marks-table">
                <thead>
                    <tr>
                        <th>Course Unit</th>
                        <th>Code</th>
                        <th>Score / 100</th>
                        <th>Grade</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($preview as $m):
                    [$grade, $color, $remark] = getGrade((float)$m['score']); ?>
                <tr>
                    <td style="font-weight:600;"><?= htmlspecialchars($m['courseunit_name']) ?></td>
                    <td style="color:var(--muted);font-family:monospace;font-size:0.82rem;"><?= htmlspecialchars($m['code']) ?></td>
                    <td>
                        <div class="bar-row">
                            <div class="bar-track">
                                <div class="bar-fill" style="width:<?= $m['score'] ?>%;background:<?= $color ?>;"></div>
                            </div>
                            <span class="score-num" style="color:<?= $color ?>"><?= $m['score'] ?></span>
                        </div>
                    </td>
                    <td>
                        <span class="grade-pill" style="background:<?= $color ?>22;color:<?= $color ?>;"><?= $grade ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="ei"><i class="fas fa-inbox"></i></div>
                <p>No marks have been recorded for you yet.</p>
            </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- ══ MARKS PAGE ════════════════════════════════════════════════════ -->
    <?php elseif ($active_page === 'marks'): ?>
    <div class="page">

        <!-- Mini stat row -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card s-green">
                    <div class="stat-label">Average Score</div>
                    <div class="stat-value" style="font-size:1.8rem;"><?= $avg !== null ? $avg : '—' ?></div>
                    <div class="stat-sub">Out of 100</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card s-purple">
                    <div class="stat-label">Overall Grade</div>
                    <div class="stat-value" style="font-size:1.8rem;">
                        <?php if ($avg !== null): [$g] = getGrade($avg); echo $g; else: echo '—'; endif; ?>
                    </div>
                    <div class="stat-sub">Aggregate grade</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card s-blue">
                    <div class="stat-label">Units Taken</div>
                    <div class="stat-value" style="font-size:1.8rem;"><?= $total_units ?></div>
                    <div class="stat-sub">Course units</div>
                </div>
            </div>
        </div>

        <div class="card-custom">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="fs-6 fw-bold mb-1">My Marks</h2>
                    <div class="small" style="color:var(--muted);">
                        Showing marks for <strong><?= htmlspecialchars($student['student_name']) ?></strong>
                        — Reg No: <code style="font-family:monospace;color:var(--accent);"><?= htmlspecialchars($student['regno']) ?></code>
                    </div>
                </div>
            </div>

            <?php if ($total_units > 0): ?>
            <div class="table-responsive">
            <table class="marks-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Course Unit</th>
                        <th>Code</th>
                        <th>Score / 100</th>
                        <th>Grade</th>
                        <th>Remark</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($marks as $i => $m):
                    [$grade, $color, $remark] = getGrade((float)$m['score']); ?>
                <tr>
                    <td style="color:var(--muted);font-size:0.8rem;"><?= $i + 1 ?></td>
                    <td style="font-weight:600;"><?= htmlspecialchars($m['courseunit_name']) ?></td>
                    <td style="color:var(--muted);font-family:monospace;font-size:0.82rem;"><?= htmlspecialchars($m['code']) ?></td>
                    <td>
                        <div class="bar-row">
                            <div class="bar-track">
                                <div class="bar-fill" style="width:<?= $m['score'] ?>%;background:<?= $color ?>;"></div>
                            </div>
                            <span class="score-num" style="color:<?= $color ?>"><?= $m['score'] ?></span>
                        </div>
                    </td>
                    <td><span class="grade-pill" style="background:<?= $color ?>22;color:<?= $color ?>;"><?= $grade ?></span></td>
                    <td style="color:<?= $color ?>;font-weight:600;font-size:0.83rem;"><?= $remark ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="ei"><i class="fas fa-inbox"></i></div>
                <p>No marks recorded yet. Check back after your assessments.</p>
            </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- ══ CHAT PAGE ═════════════════════════════════════════════════════ -->
    <?php elseif ($active_page === 'chat'): ?>
    <div class="page">
        <?php require 'chat_component.php'; ?>
    </div>

    <!-- ══ PROFILE PAGE ═══════════════════════════════════════════════════ -->
    <?php elseif ($active_page === 'profile'): ?>
    <div class="page">

        <div class="card-custom">
            <div class="d-flex gap-4 align-items-start flex-wrap">
                <div class="profile-avatar-lg">
                    <?php if (!empty($student['profile_pic']) && file_exists($student['profile_pic'])): ?>
                        <img src="<?= htmlspecialchars($student['profile_pic']) ?>" alt="Avatar" class="avatar-img">
                    <?php else: ?>
                        <i class="fas fa-user-graduate"></i>
                    <?php endif; ?>
                </div>
                <div style="flex:1;min-width:220px;">
                    <div class="profile-name"><?= htmlspecialchars($student['student_name']) ?></div>
                    <span class="regno-tag"><?= htmlspecialchars($student['regno']) ?></span>
                    <div class="row g-3">
                        <div class="col-md-4 info-cell">
                            <label>Username</label>
                            <span><?= htmlspecialchars($student['username']) ?></span>
                        </div>
                        <div class="col-md-4 info-cell">
                            <label>Email</label>
                            <span><?= htmlspecialchars($student['email'] ?? '—') ?></span>
                        </div>
                        <div class="col-md-4 info-cell">
                            <label>Course</label>
                            <span><?= htmlspecialchars($student['course'] ?? '—') ?></span>
                        </div>
                        <div class="col-md-4 info-cell">
                            <label>Contact</label>
                            <span><?= htmlspecialchars($student['contact'] ?? '—') ?></span>
                        </div>
                        <div class="col-md-4 info-cell">
                            <label>Reg. Number</label>
                            <span style="font-family:monospace;"><?= htmlspecialchars($student['regno']) ?></span>
                        </div>
                        <div class="col-md-4 info-cell">
                            <label>Member Since</label>
                            <span><?= date('M j, Y', strtotime($student['created_at'])) ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Upload Profile Picture Section -->
        <div class="card-custom">
            <h3 class="fs-6 fw-bold mb-3"><i class="fas fa-camera me-2" style="color:var(--accent);"></i>Profile Picture</h3>
            <form method="POST" enctype="multipart/form-data" class="d-flex align-items-center gap-3 flex-wrap">
                <input type="hidden" name="action" value="upload_profile_pic">
                <div style="flex:1;min-width:220px;">
                    <input type="file" name="profile_pic" class="form-control-custom" accept="image/*" required>
                </div>
                <button type="submit" class="btn-glow">
                    <i class="fas fa-upload me-1"></i> Upload Picture
                </button>
            </form>
            <?php if (!empty($student['profile_pic']) && file_exists($student['profile_pic'])): ?>
            <form method="POST" class="mt-3">
                <input type="hidden" name="action" value="remove_profile_pic">
                <button type="submit" class="btn-danger-custom" onclick="return confirm('Remove your profile picture?')">
                    <i class="fas fa-trash me-1"></i> Remove Picture
                </button>
            </form>
            <?php endif; ?>
        </div>

        <!-- Academic summary on profile page -->
        <div class="row g-3">
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-purple">
                    <div class="stat-label">Units</div>
                    <div class="stat-value"><?= $total_units ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-green">
                    <div class="stat-label">Average</div>
                    <div class="stat-value"><?= $avg !== null ? $avg : '—' ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-blue">
                    <div class="stat-label">Highest</div>
                    <div class="stat-value"><?= $highest !== null ? $highest : '—' ?></div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6">
                <div class="stat-card s-orange">
                    <div class="stat-label">Lowest</div>
                    <div class="stat-value"><?= $lowest !== null ? $lowest : '—' ?></div>
                </div>
            </div>
        </div>

    </div>
    <?php endif; ?>

    </div><!-- .content -->
</div><!-- .main-wrap -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    /* Live clock */
    function tick() {
        document.getElementById('clock').textContent = new Date().toLocaleTimeString();
    }
    tick();
    setInterval(tick, 1000);

    /* Mobile sidebar */
    function openSidebar() {
        document.getElementById('sidebar').classList.add('open');
        document.getElementById('overlay').classList.add('open');
    }
    function closeSidebar() {
        document.getElementById('sidebar').classList.remove('open');
        document.getElementById('overlay').classList.remove('open');
    }

    // Auto-update unread chat badge
    function checkGlobalUnread() {
        fetch('chat_api.php?action=unread_count')
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const badge = document.getElementById('chat-unread-badge');
                    if (badge) {
                        if (data.unread > 0) {
                            badge.textContent = data.unread;
                            badge.classList.remove('d-none');
                        } else {
                            badge.classList.add('d-none');
                        }
                    }
                }
            })
            .catch(() => {});
    }
    checkGlobalUnread();
    setInterval(checkGlobalUnread, 5000);
</script>
</body>
</html>
