<?php
session_start();
require 'db.php';

// Auth guard
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'lecturer') {
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Check and add lecturer_id column to courseunit table if missing
$checkCol = $conn->query("SHOW COLUMNS FROM courseunit LIKE 'lecturer_id'");
if ($checkCol && $checkCol->num_rows === 0) {
    $conn->query("ALTER TABLE courseunit ADD COLUMN lecturer_id INT NULL AFTER code");
}

// Check and add profile_pic column to users table if missing
$checkPicCol = $conn->query("SHOW COLUMNS FROM users LIKE 'profile_pic'");
if ($checkPicCol && $checkPicCol->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN profile_pic VARCHAR(255) NULL AFTER role");
}

// Fetch lecturer profile
$stmt = $conn->prepare("SELECT l.*, u.username, u.profile_pic FROM lecturers l JOIN users u ON l.user_id = u.id WHERE l.user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$lecturer = $stmt->get_result()->fetch_assoc();
$stmt->close();

$lecturer_id = (int)$lecturer['id'];

$active_page = $_GET['page'] ?? 'overview';
$allowed_pages = ['overview', 'students', 'marks', 'units', 'profile', 'chat'];
if (!in_array($active_page, $allowed_pages)) $active_page = 'overview';

$msg = ''; $msg_type = '';

// ─── Handle POST actions ───────────────────────────────────────────────────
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
                        if (!empty($lecturer['profile_pic']) && file_exists($lecturer['profile_pic'])) {
                            @unlink($lecturer['profile_pic']);
                        }
                        $upd = $conn->prepare("UPDATE users SET profile_pic = ? WHERE id = ?");
                        $upd->bind_param("si", $target, $user_id);
                        $upd->execute();
                        $upd->close();

                        $lecturer['profile_pic'] = $target;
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
        if (!empty($lecturer['profile_pic']) && file_exists($lecturer['profile_pic'])) {
            @unlink($lecturer['profile_pic']);
        }
        $upd = $conn->prepare("UPDATE users SET profile_pic = NULL WHERE id = ?");
        $upd->bind_param("i", $user_id);
        $upd->execute();
        $upd->close();

        $lecturer['profile_pic'] = null;
        $msg = "Profile picture removed."; $msg_type = 'success';
        $active_page = 'profile';
    }

    // Add Mark
    if (isset($_POST['action']) && $_POST['action'] === 'add_mark') {
        $regno = trim($_POST['regno'] ?? '');
        $code  = trim($_POST['courseunit_code'] ?? '');
        $score = floatval($_POST['score'] ?? 0);

        if ($regno && $code && $score >= 0 && $score <= 100) {
            // Verify course unit belongs to this lecturer
            $verify = $conn->prepare("SELECT id FROM courseunit WHERE code = ? AND lecturer_id = ?");
            $verify->bind_param("si", $code, $lecturer_id);
            $verify->execute();
            $isOwned = $verify->get_result()->fetch_assoc();
            $verify->close();

            if ($isOwned) {
                // Upsert: update if exists, insert if not
                $check = $conn->prepare("SELECT id FROM marks WHERE regno = ? AND courseunit_code = ?");
                $check->bind_param("ss", $regno, $code);
                $check->execute();
                $exists = $check->get_result()->fetch_assoc();
                $check->close();

                if ($exists) {
                    $upd = $conn->prepare("UPDATE marks SET score = ? WHERE regno = ? AND courseunit_code = ?");
                    $upd->bind_param("dss", $score, $regno, $code);
                    $upd->execute();
                    $upd->close();
                    $msg = "Mark updated successfully."; $msg_type = 'success';
                } else {
                    $ins = $conn->prepare("INSERT INTO marks (regno, courseunit_code, score) VALUES (?, ?, ?)");
                    $ins->bind_param("ssd", $regno, $code, $score);
                    $ins->execute();
                    $ins->close();
                    $msg = "Mark added successfully."; $msg_type = 'success';
                }
            } else {
                $msg = "You can only add or update marks for course units you teach."; $msg_type = 'error';
            }
        } else {
            $msg = "Please fill in all fields with a valid score (0–100)."; $msg_type = 'error';
        }
        $active_page = 'marks';
    }

    // Add Course Unit
    if (isset($_POST['action']) && $_POST['action'] === 'add_unit') {
        $uname = trim($_POST['courseunit_name'] ?? '');
        $ucode = strtoupper(trim($_POST['code'] ?? ''));
        if ($uname && $ucode) {
            $s = $conn->prepare("INSERT INTO courseunit (courseunit_name, code, lecturer_id) VALUES (?, ?, ?)");
            $s->bind_param("ssi", $uname, $ucode, $lecturer_id);
            if ($s->execute()) {
                $msg = "Course unit added successfully."; $msg_type = 'success';
            } else {
                if ($conn->errno === 1062) {
                    $msg = "Course unit code already exists.";
                } else {
                    $msg = "Failed to add course unit.";
                }
                $msg_type = 'error';
            }
            $s->close();
        } else {
            $msg = "Please fill in all required fields."; $msg_type = 'error';
        }
        $active_page = 'units';
    }

    // Delete Course Unit
    if (isset($_POST['action']) && $_POST['action'] === 'delete_unit') {
        $unit_id = intval($_POST['unit_id'] ?? 0);
        $d = $conn->prepare("DELETE FROM courseunit WHERE id = ? AND lecturer_id = ?");
        $d->bind_param("ii", $unit_id, $lecturer_id);
        if ($d->execute() && $d->affected_rows > 0) {
            $msg = "Course unit deleted successfully."; $msg_type = 'success';
        } else {
            $msg = "Failed to delete course unit or permission denied."; $msg_type = 'error';
        }
        $d->close();
        $active_page = 'units';
    }

    // Delete Mark
    if (isset($_POST['action']) && $_POST['action'] === 'delete_mark') {
        $mid = intval($_POST['mark_id'] ?? 0);
        $d = $conn->prepare(
            "DELETE m FROM marks m
             JOIN courseunit c ON m.courseunit_code = c.code
             WHERE m.id = ? AND c.lecturer_id = ?"
        );
        $d->bind_param("ii", $mid, $lecturer_id);
        if ($d->execute() && $d->affected_rows > 0) {
            $msg = "Mark deleted successfully."; $msg_type = 'success';
        } else {
            $msg = "Failed to delete mark or permission denied."; $msg_type = 'error';
        }
        $d->close();
        $active_page = 'marks';
    }
}

// ─── Data fetches ──────────────────────────────────────────────────────────

// Fetch ALL students for the mark entry dropdown
$all_students = $conn->query("SELECT * FROM students ORDER BY student_name")->fetch_all(MYSQLI_ASSOC);

// Fetch course units owned ONLY by this lecturer
$u_stmt = $conn->prepare("SELECT * FROM courseunit WHERE lecturer_id = ? ORDER BY courseunit_name");
$u_stmt->bind_param("i", $lecturer_id);
$u_stmt->execute();
$courseunits = $u_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$u_stmt->close();

// Fetch students related to this lecturer's course units
$s_stmt = $conn->prepare(
    "SELECT DISTINCT s.*
     FROM students s
     JOIN marks m ON s.regno = m.regno
     JOIN courseunit c ON m.courseunit_code = c.code
     WHERE c.lecturer_id = ?
     ORDER BY s.student_name"
);
$s_stmt->bind_param("i", $lecturer_id);
$s_stmt->execute();
$lecturer_students = $s_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$s_stmt->close();

// Fetch marks ONLY for course units owned by this lecturer
$m_stmt = $conn->prepare(
    "SELECT m.*, s.student_name, c.courseunit_name
     FROM marks m
     JOIN students s ON m.regno = s.regno
     JOIN courseunit c ON m.courseunit_code = c.code
     WHERE c.lecturer_id = ?
     ORDER BY s.student_name, c.courseunit_name"
);
$m_stmt->bind_param("i", $lecturer_id);
$m_stmt->execute();
$all_marks = $m_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$m_stmt->close();

$total_students = count($lecturer_students);
$total_units    = count($courseunits);
$total_marks    = count($all_marks);
$avg_all        = $total_marks > 0 ? round(array_sum(array_column($all_marks, 'score')) / $total_marks, 1) : 0;

function getGrade($score) {
    if ($score >= 80) return ['A', '#00E676'];
    if ($score >= 70) return ['B', '#00B0FF'];
    if ($score >= 60) return ['C', '#FFD600'];
    if ($score >= 50) return ['D', '#FF9100'];
    return ['F', '#FF1744'];
}

// Search filter for students
$search = trim($_GET['search'] ?? '');
$filtered_students = $lecturer_students;
if ($search) {
    $filtered_students = array_filter($lecturer_students, fn($s) =>
        stripos($s['student_name'], $search) !== false ||
        stripos($s['regno'], $search) !== false ||
        stripos($s['course'], $search) !== false
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lecturer Dashboard – EduManage</title>
    <meta name="description" content="Manage students, enter marks, oversee course units, and chat from the EduManage Lecturer Portal.">
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome 6.5 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <!-- Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-w: 260px;
            --primary: #1200FF;
            --accent: #00E5FF;
            --gradient-mid: #0066FF;
            --bg: #060620;
            --bg2: #0A0A35;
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
            min-height: 100vh;
            display: flex;
        }

        /* ── Sidebar ── */
        .sidebar {
            width: var(--sidebar-w);
            flex-shrink: 0;
            background: linear-gradient(180deg, #0A0A35 0%, #060620 100%);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            height: 100vh;
            position: sticky;
            top: 0;
            overflow-y: auto;
            z-index: 200;
            transition: transform 0.3s ease;
        }
        .sidebar::-webkit-scrollbar { width: 4px; }
        .sidebar::-webkit-scrollbar-track { background: transparent; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(0,229,255,0.1); border-radius: 4px; }

        .sidebar-brand {
            padding: 26px 22px 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .brand-icon {
            width: 42px; height: 42px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px;
            color: #fff;
            box-shadow: 0 4px 15px rgba(18, 0, 255, 0.4);
            flex-shrink: 0;
        }
        .brand-text { font-size: 1.1rem; font-weight: 800; }
        .brand-sub  { font-size: 0.7rem; color: var(--muted); }

        .sidebar-user {
            padding: 18px 22px;
            border-bottom: 1px solid var(--border);
        }
        .user-avatar {
            width: 46px; height: 46px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 18px; margin-bottom: 10px;
            color: #fff;
            overflow: hidden;
        }
        .avatar-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }
        .user-name  { font-weight: 700; font-size: 0.92rem; }
        .user-email { font-size: 0.72rem; color: var(--muted); margin-top: 2px; }
        .user-badge {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.68rem; font-weight: 700;
            background: rgba(0, 229, 255, 0.15);
            color: var(--accent);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .sidebar-nav { padding: 14px 10px; flex: 1; }
        .nav-label {
            font-size: 0.67rem; font-weight: 700;
            color: var(--muted); text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 0 12px; margin: 14px 0 7px;
        }
        .nav-item {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 14px;
            border-radius: 10px;
            color: var(--muted);
            text-decoration: none;
            font-size: 0.88rem; font-weight: 500;
            transition: all 0.2s;
            margin-bottom: 2px;
        }
        .nav-item:hover { background: rgba(0, 229, 255, 0.05); color: var(--text); }
        .nav-item.active {
            background: linear-gradient(135deg, rgba(18, 0, 255, 0.22), rgba(0, 229, 255, 0.10));
            color: var(--text);
            font-weight: 600;
            border: 1px solid rgba(0, 229, 255, 0.15);
        }
        .nav-item .icon { font-size: 15px; width: 22px; text-align: center; }
        .nav-badge {
            margin-left: auto;
            background: rgba(0, 229, 255, 0.15);
            color: var(--accent);
            font-size: 0.7rem; font-weight: 700;
            padding: 2px 7px; border-radius: 10px;
        }

        .sidebar-footer { padding: 14px 10px 18px; border-top: 1px solid var(--border); flex-shrink: 0; }

        /* ── Main ── */
        .main { flex: 1; display: flex; flex-direction: column; min-width: 0; overflow-x: hidden; }

        .sidebar-overlay {
            display: none;
            position: fixed; inset: 0;
            background: rgba(0,0,0,0.6);
            z-index: 199;
        }
        .sidebar-overlay.open { display: block; }

        .topbar {
            background: rgba(6, 6, 32, 0.85);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border);
            padding: 0 30px;
            height: 66px;
            display: flex; align-items: center; justify-content: space-between;
            position: sticky; top: 0; z-index: 50;
        }
        .topbar h1 { font-size: 1.15rem; font-weight: 700; margin: 0; }
        .topbar p  { font-size: 0.78rem; color: var(--muted); margin: 1px 0 0; }
        .time-badge {
            padding: 5px 14px;
            background: rgba(0, 229, 255, 0.03);
            border: 1px solid var(--border);
            border-radius: 20px;
            font-size: 0.78rem; color: var(--muted);
        }
        .hamburger { display: none; background: none; border: 1px solid var(--border); color: var(--text); font-size: 16px; cursor: pointer; padding: 7px 10px; border-radius: 8px; transition: background 0.2s; }
        .hamburger:hover { background: rgba(0, 229, 255, 0.06); }

        .content { padding: 30px; flex: 1; animation: fadeIn 0.4s ease; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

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

        /* ── Stats ── */
        .stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px 18px;
            position: relative;
            overflow: hidden;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 12px 35px rgba(0,0,0,0.35); }
        .stat-card::before { content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px; }
        .stat-card.blue::before   { background: linear-gradient(90deg, var(--primary), var(--accent)); }
        .stat-card.green::before  { background: linear-gradient(90deg, #00C853, var(--green)); }
        .stat-card.purple::before { background: linear-gradient(90deg, #7C3AED, var(--primary)); }
        .stat-card.orange::before { background: linear-gradient(90deg, var(--orange), var(--yellow)); }
        .stat-icon-bg { position: absolute; top: 16px; right: 16px; font-size: 24px; opacity: 0.1; color: var(--accent); }
        .stat-label { font-size: 0.75rem; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-value { font-size: 2rem; font-weight: 800; margin: 7px 0 3px; letter-spacing: -1px; }
        .stat-sub   { font-size: 0.78rem; color: var(--muted); }

        /* ── Cards ── */
        .card-custom {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 22px;
            margin-bottom: 22px;
        }

        /* ── Search ── */
        .search-input {
            flex: 1;
            padding: 10px 16px;
            background: rgba(0, 229, 255, 0.04);
            border: 1px solid var(--border);
            border-radius: 10px;
            color: var(--text);
            font-size: 0.9rem;
            font-family: 'Inter', sans-serif;
            outline: none;
            transition: border-color 0.2s;
        }
        .search-input:focus { border-color: var(--accent); }
        .search-input::placeholder { color: var(--muted); }

        /* ── Tables ── */
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table thead th {
            text-align: left;
            padding: 10px 14px;
            font-size: 0.73rem;
            font-weight: 700;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid var(--border);
        }
        .data-table tbody tr {
            border-bottom: 1px solid var(--border);
            transition: background 0.15s;
        }
        .data-table tbody tr:last-child { border-bottom: none; }
        .data-table tbody tr:hover { background: rgba(0, 229, 255, 0.03); }
        .data-table tbody td { padding: 13px 14px; font-size: 0.875rem; }

        .course-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.72rem; font-weight: 700;
            background: rgba(0, 229, 255, 0.12); color: var(--accent);
        }
        .grade-badge {
            display: inline-flex; align-items: center; justify-content: center;
            width: 30px; height: 30px;
            border-radius: 8px; font-weight: 800; font-size: 0.85rem;
        }
        .score-bar-wrap { display: flex; align-items: center; gap: 8px; }
        .score-bar-track { flex: 1; height: 5px; background: rgba(0, 229, 255, 0.06); border-radius: 3px; overflow: hidden; min-width: 60px; }
        .score-bar-fill  { height: 100%; border-radius: 3px; }
        .score-val { font-weight: 700; font-size: 0.875rem; min-width: 34px; }

        /* ── Forms ── */
        .form-card {
            background: var(--surface2);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 22px;
            margin-bottom: 22px;
        }
        .form-card h3 { font-size: 1rem; font-weight: 700; margin-bottom: 18px; }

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
            appearance: none;
            width: 100%;
        }
        .form-control-custom:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(0, 229, 255, 0.15); }
        .form-control-custom::placeholder { color: #4A5580; }
        .form-control-custom option { background: var(--surface); color: var(--text); }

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

        /* ── Profile ── */
        .profile-avatar {
            width: 76px; height: 76px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 30px;
            color: #fff;
            flex-shrink: 0;
            overflow: hidden;
        }
        .profile-name { font-size: 1.3rem; font-weight: 700; }
        .profile-email { font-size: 0.85rem; color: var(--muted); margin-top: 4px; }
        .info-item label { font-size: 0.72rem; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; display: block; margin-bottom: 4px; }
        .info-item span { font-size: 0.9rem; font-weight: 600; }

        .empty-state { text-align: center; padding: 44px 20px; color: var(--muted); }
        .empty-state .icon { font-size: 44px; margin-bottom: 10px; color: rgba(0,229,255,0.2); }

        .form-label-sm {
            font-size: 0.75rem; font-weight: 600;
            color: var(--muted); text-transform: uppercase; letter-spacing: 0.4px;
        }

        .text-muted-custom { color: var(--muted) !important; }

        /* Responsive */
        @media (max-width: 960px) {
            .sidebar {
                position: fixed;
                top: 0; left: 0; bottom: 0;
                transform: translateX(-100%);
                height: 100vh;
            }
            .sidebar.open { transform: translateX(0); }
            .hamburger { display: flex; align-items: center; }
        }
        @media (max-width: 640px) {
            .content { padding: 16px; }
        }
    </style>
</head>
<body>

<!-- Mobile overlay -->
<div class="sidebar-overlay" id="overlay" onclick="closeSidebar()"></div>

<!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon">
                <i class="fas fa-book"></i>
            </div>
            <div>
                <div class="brand-text">EduManage</div>
                <div class="brand-sub">Lecturer Portal</div>
            </div>
        </div>

        <div class="sidebar-user">
            <div class="user-avatar">
                <?php if (!empty($lecturer['profile_pic']) && file_exists($lecturer['profile_pic'])): ?>
                    <img src="<?= htmlspecialchars($lecturer['profile_pic']) ?>" alt="Avatar" class="avatar-img">
                <?php else: ?>
                    <i class="fas fa-chalkboard-user"></i>
                <?php endif; ?>
            </div>
            <div class="user-name"><?= htmlspecialchars($lecturer['lecturer_name'] ?? $_SESSION['username']) ?></div>
            <div class="user-email"><?= htmlspecialchars($lecturer['email'] ?? '') ?></div>
            <span class="user-badge">Lecturer</span>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-label">Management</div>
            <a href="?page=overview"  class="nav-item <?= $active_page === 'overview'  ? 'active' : '' ?>">
                <span class="icon"><i class="fas fa-chart-pie"></i></span> Overview
            </a>
            <a href="?page=students"  class="nav-item <?= $active_page === 'students'  ? 'active' : '' ?>">
                <span class="icon"><i class="fas fa-user-graduate"></i></span> Students
                <span class="nav-badge"><?= $total_students ?></span>
            </a>
            <a href="?page=marks"     class="nav-item <?= $active_page === 'marks'     ? 'active' : '' ?>">
                <span class="icon"><i class="fas fa-clipboard-list"></i></span> Marks
                <span class="nav-badge"><?= $total_marks ?></span>
            </a>
            <a href="?page=units"     class="nav-item <?= $active_page === 'units'     ? 'active' : '' ?>">
                <span class="icon"><i class="fas fa-book-open"></i></span> Course Units
                <span class="nav-badge"><?= $total_units ?></span>
            </a>
            <a href="?page=chat"      class="nav-item <?= $active_page === 'chat'      ? 'active' : '' ?>">
                <span class="icon"><i class="fas fa-comments"></i></span> Chat
                <span class="nav-badge d-none" id="chat-unread-badge">0</span>
            </a>

            <div class="nav-label">Account</div>
            <a href="?page=profile"   class="nav-item <?= $active_page === 'profile'   ? 'active' : '' ?>">
                <span class="icon"><i class="fas fa-user"></i></span> Profile
            </a>
        </nav>

        <div class="sidebar-footer">
            <a href="logout.php" class="nav-item" style="color: var(--red);">
                <span class="icon"><i class="fas fa-right-from-bracket"></i></span> Sign Out
            </a>
        </div>
    </aside>

    <!-- Main -->
    <div class="main">
        <header class="topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="hamburger" id="hamburger" onclick="openSidebar()" aria-label="Open menu">
                    <i class="fas fa-bars"></i>
                </button>
                <div>
                    <h1>
                        <?php
                        $titles = ['overview' => 'Dashboard Overview', 'students' => 'My Students',
                                   'marks' => 'Marks Management', 'units' => 'My Course Units', 'profile' => 'My Profile', 'chat' => 'Messages & Discussion'];
                        echo $titles[$active_page] ?? 'Dashboard';
                        ?>
                    </h1>
                    <p><?= date('l, F j, Y') ?></p>
                </div>
            </div>
            <div>
                <span class="time-badge" id="live-time"></span>
            </div>
        </header>

        <div class="content">
        <?php if ($msg): ?>
        <div class="alert-custom-<?= $msg_type ?>">
            <i class="fas <?= $msg_type === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
            <?= htmlspecialchars($msg) ?>
        </div>
        <?php endif; ?>

        <?php if ($active_page === 'overview'): ?>
            <!-- Stats Row -->
            <div class="row g-3 mb-4">
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card blue">
                        <div class="stat-icon-bg"><i class="fas fa-user-graduate"></i></div>
                        <div class="stat-label">Students Taught</div>
                        <div class="stat-value"><?= $total_students ?></div>
                        <div class="stat-sub">In your course units</div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card green">
                        <div class="stat-icon-bg"><i class="fas fa-book-open"></i></div>
                        <div class="stat-label">My Course Units</div>
                        <div class="stat-value"><?= $total_units ?></div>
                        <div class="stat-sub">Created by you</div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card purple">
                        <div class="stat-icon-bg"><i class="fas fa-clipboard-list"></i></div>
                        <div class="stat-label">Marks Entered</div>
                        <div class="stat-value"><?= $total_marks ?></div>
                        <div class="stat-sub">In your course units</div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="stat-card orange">
                        <div class="stat-icon-bg"><i class="fas fa-chart-line"></i></div>
                        <div class="stat-label">Class Average</div>
                        <div class="stat-value"><?= $avg_all ?: '—' ?></div>
                        <div class="stat-sub"><?= $total_marks ? 'Out of 100' : 'No marks yet' ?></div>
                    </div>
                </div>
            </div>

            <!-- Recent Marks -->
            <div class="card-custom">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="fs-6 fw-bold mb-1">Recent Marks</h2>
                        <p class="small mb-0" style="color:var(--muted)">Latest entries across your course units</p>
                    </div>
                    <a href="?page=marks" style="color:var(--accent); font-size:0.85rem; font-weight:600; text-decoration:none;">View all <i class="fas fa-arrow-right ms-1"></i></a>
                </div>
                <?php if ($total_marks > 0): $recent = array_slice($all_marks, 0, 6); ?>
                <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th>Student</th><th>Reg No</th><th>Course Unit</th><th>Score</th><th>Grade</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $m):
                        [$grade, $color] = getGrade($m['score']);
                    ?>
                        <tr>
                            <td style="font-weight:600;"><?= htmlspecialchars($m['student_name']) ?></td>
                            <td style="color:var(--muted); font-family:monospace;"><?= htmlspecialchars($m['regno']) ?></td>
                            <td><?= htmlspecialchars($m['courseunit_name']) ?></td>
                            <td>
                                <div class="score-bar-wrap">
                                    <div class="score-bar-track"><div class="score-bar-fill" style="width:<?= $m['score'] ?>%;background:<?= $color ?>;"></div></div>
                                    <span class="score-val" style="color:<?= $color ?>"><?= $m['score'] ?></span>
                                </div>
                            </td>
                            <td><span class="grade-badge" style="background:<?= $color ?>22;color:<?= $color ?>;"><?= $grade ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php else: ?>
                <div class="empty-state"><div class="icon"><i class="fas fa-inbox"></i></div><p>No marks entered yet for your course units.</p></div>
                <?php endif; ?>
            </div>

        <?php elseif ($active_page === 'students'): ?>
            <div class="card-custom">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="fs-6 fw-bold mb-1">Students in My Course Units</h2>
                        <p class="small mb-0" style="color:var(--muted)"><?= count($filtered_students) ?> student(s) enrolled in your courses</p>
                    </div>
                </div>
                <form method="GET" class="d-flex gap-2 mb-3 align-items-center">
                    <input type="hidden" name="page" value="students">
                    <input type="text" name="search" class="search-input" placeholder="Search by name, reg no, or course…" value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn-glow"><i class="fas fa-magnifying-glass me-1"></i> Search</button>
                    <?php if ($search): ?><a href="?page=students" class="btn-clear">Clear</a><?php endif; ?>
                </form>

                <?php if (count($filtered_students) > 0): ?>
                <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th>#</th><th>Student Name</th><th>Reg No</th><th>Course</th><th>Email</th><th>Contact</th><th>Joined</th></tr></thead>
                    <tbody>
                    <?php foreach (array_values($filtered_students) as $i => $s): ?>
                        <tr>
                            <td style="color:var(--muted);"><?= $i + 1 ?></td>
                            <td style="font-weight:600;"><?= htmlspecialchars($s['student_name']) ?></td>
                            <td style="font-family:monospace; color:var(--muted);"><?= htmlspecialchars($s['regno']) ?></td>
                            <td><span class="course-badge"><?= htmlspecialchars($s['course']) ?></span></td>
                            <td style="color:var(--muted);"><?= htmlspecialchars($s['email'] ?? '—') ?></td>
                            <td style="color:var(--muted);"><?= htmlspecialchars($s['contact'] ?? '—') ?></td>
                            <td style="color:var(--muted);"><?= date('M j, Y', strtotime($s['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php else: ?>
                <div class="empty-state">
                    <div class="icon"><i class="fas fa-user-graduate"></i></div>
                    <p><?= $search ? "No matching students found." : "No students currently graded in your course units. Go to Marks to enter marks for students." ?></p>
                </div>
                <?php endif; ?>
            </div>

        <?php elseif ($active_page === 'marks'): ?>
            <!-- Enter Mark Form -->
            <div class="form-card">
                <h3><i class="fas fa-plus me-2" style="color:var(--accent);"></i>Enter / Update Mark</h3>
                <?php if ($total_units === 0): ?>
                <p class="text-warning small mb-0"><i class="fas fa-exclamation-circle me-1"></i> You must <a href="?page=units" class="text-accent fw-bold" style="color:var(--accent);">add a course unit</a> first before you can enter marks.</p>
                <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="action" value="add_mark">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label-sm d-block mb-2">Student</label>
                            <select name="regno" class="form-control-custom" required>
                                <option value="">— Select student —</option>
                                <?php foreach ($all_students as $s): ?>
                                <option value="<?= htmlspecialchars($s['regno']) ?>"><?= htmlspecialchars($s['student_name']) ?> (<?= htmlspecialchars($s['regno']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label-sm d-block mb-2">Course Unit (Taught by You)</label>
                            <select name="courseunit_code" class="form-control-custom" required>
                                <option value="">— Select your course unit —</option>
                                <?php foreach ($courseunits as $u): ?>
                                <option value="<?= htmlspecialchars($u['code']) ?>"><?= htmlspecialchars($u['courseunit_name']) ?> (<?= htmlspecialchars($u['code']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label-sm d-block mb-2">Score (0 – 100)</label>
                            <input type="number" name="score" class="form-control-custom" placeholder="e.g. 78.5" min="0" max="100" step="0.1" required>
                        </div>

                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn-glow w-100">
                                <i class="fas fa-save me-1"></i> Save Mark
                            </button>
                        </div>
                    </div>
                </form>
                <?php endif; ?>
            </div>

            <!-- Marks Table -->
            <div class="card-custom">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="fs-6 fw-bold mb-1">Marks in My Course Units</h2>
                        <p class="small mb-0" style="color:var(--muted)"><?= $total_marks ?> record(s)</p>
                    </div>
                </div>
                <?php if ($total_marks > 0): ?>
                <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr><th>#</th><th>Student</th><th>Reg No</th><th>Course Unit</th><th>Score / 100</th><th>Grade</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($all_marks as $i => $m):
                        [$grade, $color] = getGrade($m['score']);
                    ?>
                        <tr>
                            <td style="color:var(--muted);"><?= $i + 1 ?></td>
                            <td style="font-weight:600;"><?= htmlspecialchars($m['student_name']) ?></td>
                            <td style="font-family:monospace; color:var(--muted);"><?= htmlspecialchars($m['regno']) ?></td>
                            <td><?= htmlspecialchars($m['courseunit_name']) ?></td>
                            <td>
                                <div class="score-bar-wrap">
                                    <div class="score-bar-track"><div class="score-bar-fill" style="width:<?= $m['score'] ?>%;background:<?= $color ?>;"></div></div>
                                    <span class="score-val" style="color:<?= $color ?>"><?= $m['score'] ?></span>
                                </div>
                            </td>
                            <td><span class="grade-badge" style="background:<?= $color ?>22;color:<?= $color ?>;"><?= $grade ?></span></td>
                            <td>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this mark?')">
                                    <input type="hidden" name="action" value="delete_mark">
                                    <input type="hidden" name="mark_id" value="<?= $m['id'] ?>">
                                    <button type="submit" class="btn-danger-custom">
                                        <i class="fas fa-trash me-1"></i> Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php else: ?>
                <div class="empty-state"><div class="icon"><i class="fas fa-inbox"></i></div><p>No marks recorded yet for your course units. Use the form above to add marks.</p></div>
                <?php endif; ?>
            </div>

        <?php elseif ($active_page === 'units'): ?>
            <!-- Add Unit Form -->
            <div class="form-card">
                <h3><i class="fas fa-plus me-2" style="color:var(--accent);"></i>Add Course Unit</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="add_unit">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label-sm d-block mb-2">Unit Name</label>
                            <input type="text" name="courseunit_name" class="form-control-custom" placeholder="e.g. Database Systems" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-sm d-block mb-2">Unit Code</label>
                            <input type="text" name="code" class="form-control-custom" placeholder="e.g. DB101" required>
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn-glow w-100">
                                <i class="fas fa-plus me-1"></i> Add Unit
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="card-custom">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="fs-6 fw-bold mb-1">My Course Units</h2>
                        <p class="small mb-0" style="color:var(--muted)"><?= $total_units ?> unit(s) taught by you</p>
                    </div>
                </div>
                <?php if ($total_units > 0): ?>
                <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th>#</th><th>Course Unit Name</th><th>Code</th><th>Created</th><th>Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($courseunits as $i => $u): ?>
                        <tr>
                            <td style="color:var(--muted);"><?= $i + 1 ?></td>
                            <td style="font-weight:600;"><?= htmlspecialchars($u['courseunit_name']) ?></td>
                            <td><span class="course-badge"><?= htmlspecialchars($u['code']) ?></span></td>
                            <td style="color:var(--muted);"><?= date('M j, Y', strtotime($u['created_at'])) ?></td>
                            <td>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this course unit and all associated marks?')">
                                    <input type="hidden" name="action" value="delete_unit">
                                    <input type="hidden" name="unit_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn-danger-custom">
                                        <i class="fas fa-trash me-1"></i> Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php else: ?>
                <div class="empty-state"><div class="icon"><i class="fas fa-book-open"></i></div><p>You have not added any course units yet. Use the form above to add course units you teach.</p></div>
                <?php endif; ?>
            </div>

        <?php elseif ($active_page === 'chat'): ?>
            <?php require 'chat_component.php'; ?>

        <?php elseif ($active_page === 'profile'): ?>
            <div class="card-custom">
                <div class="d-flex align-items-center gap-4 mb-4">
                    <div class="profile-avatar">
                        <?php if (!empty($lecturer['profile_pic']) && file_exists($lecturer['profile_pic'])): ?>
                            <img src="<?= htmlspecialchars($lecturer['profile_pic']) ?>" alt="Avatar" class="avatar-img">
                        <?php else: ?>
                            <i class="fas fa-chalkboard-user"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="profile-name"><?= htmlspecialchars($lecturer['lecturer_name'] ?? $_SESSION['username']) ?></div>
                        <div class="profile-email"><?= htmlspecialchars($lecturer['email'] ?? '') ?></div>
                        <span class="user-badge mt-2">Lecturer</span>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-4 info-item">
                        <label>Username</label>
                        <span><?= htmlspecialchars($lecturer['username'] ?? $_SESSION['username']) ?></span>
                    </div>
                    <div class="col-md-4 info-item">
                        <label>Email</label>
                        <span><?= htmlspecialchars($lecturer['email'] ?? 'N/A') ?></span>
                    </div>
                    <div class="col-md-4 info-item">
                        <label>Role</label>
                        <span>Lecturer</span>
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
                <?php if (!empty($lecturer['profile_pic']) && file_exists($lecturer['profile_pic'])): ?>
                <form method="POST" class="mt-3">
                    <input type="hidden" name="action" value="remove_profile_pic">
                    <button type="submit" class="btn-danger-custom" onclick="return confirm('Remove your profile picture?')">
                        <i class="fas fa-trash me-1"></i> Remove Picture
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <div class="stat-card blue">
                        <div class="stat-label">Students Taught</div>
                        <div class="stat-value"><?= $total_students ?></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card green">
                        <div class="stat-label">Course Units Taught</div>
                        <div class="stat-value"><?= $total_units ?></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card orange">
                        <div class="stat-label">Class Average</div>
                        <div class="stat-value"><?= $avg_all ?: '—' ?></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateTime() {
            const el = document.getElementById('live-time');
            if (el) el.textContent = new Date().toLocaleTimeString();
        }
        updateTime();
        setInterval(updateTime, 1000);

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
