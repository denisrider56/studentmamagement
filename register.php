<?php
session_start();
require 'db.php';

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $role     = $_POST['role'] ?? 'student';
    $regno    = trim($_POST['regno'] ?? '');
    $course   = $_POST['course'] ?? 'BIT';
    $contact  = trim($_POST['contact'] ?? '');

    if (!$username || !$password || !$confirm || !$name || !$email) {
        $error = "Please fill in all required fields.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters.";
    } elseif ($role === 'student' && (!$regno || !$contact)) {
        $error = "Please fill in all student-specific fields.";
    } else {
        $hashed = password_hash($password, PASSWORD_BCRYPT);

        // Insert into users
        $stmt = $conn->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $username, $hashed, $role);

        if ($stmt->execute()) {
            $user_id = $conn->insert_id;
            $stmt->close();

            if ($role === 'student') {
                $s = $conn->prepare("INSERT INTO students (user_id, student_name, regno, course, email, contact) VALUES (?, ?, ?, ?, ?, ?)");
                $s->bind_param("isssss", $user_id, $name, $regno, $course, $email, $contact);
                $s->execute();
                $s->close();
            } else {
                $l = $conn->prepare("INSERT INTO lecturers (user_id, lecturer_name, email) VALUES (?, ?, ?)");
                $l->bind_param("iss", $user_id, $name, $email);
                $l->execute();
                $l->close();
            }

            $success = "Account created successfully! You can now <a href='index.php'>sign in</a>.";
        } else {
            if ($conn->errno === 1062) {
                $error = "Username, email, or registration number already exists.";
            } else {
                $error = "Registration failed. Please try again.";
            }
            if (isset($stmt)) $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register – Student Management System</title>
    <meta name="description" content="Create a new account on the Student Management System as a student or lecturer.">
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome 6.5 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <!-- Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #1200FF;
            --accent: #00E5FF;
            --gradient-mid: #0066FF;
            --bg-dark: #060620;
            --bg-mid: #0A0A35;
            --bg-light: #10104A;
            --surface: #0D0D30;
            --glass-bg: rgba(0, 229, 255, 0.04);
            --glass-border: rgba(0, 229, 255, 0.12);
            --text-primary: #F0F4FF;
            --text-muted: #8899BB;
            --input-bg: rgba(0, 229, 255, 0.05);
            --error: #FF1744;
            --success: #00E676;
        }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, var(--bg-dark) 0%, var(--bg-mid) 50%, var(--bg-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 20px;
            position: relative;
            overflow-x: hidden;
        }

        body::before, body::after {
            content: '';
            position: fixed;
            border-radius: 50%;
            filter: blur(90px);
            opacity: 0.25;
            animation: float 9s ease-in-out infinite;
        }
        body::before {
            width: 500px; height: 500px;
            background: radial-gradient(circle, var(--primary), transparent);
            top: -200px; right: -150px;
        }
        body::after {
            width: 400px; height: 400px;
            background: radial-gradient(circle, var(--accent), transparent);
            bottom: -100px; left: -100px;
            animation-delay: -4.5s;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0) scale(1); }
            50% { transform: translateY(-25px) scale(1.05); }
        }

        .auth-wrapper {
            width: 100%;
            max-width: 500px;
            animation: fadeSlideIn 0.6s ease forwards;
            position: relative;
            z-index: 2;
        }

        @keyframes fadeSlideIn {
            from { opacity: 0; transform: translateY(30px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .logo-icon {
            width: 64px; height: 64px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            border-radius: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            color: #fff;
            box-shadow: 0 8px 32px rgba(18, 0, 255, 0.4);
        }

        .glass-card {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            padding: 38px 36px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.5);
        }

        .alert-custom-error {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.875rem;
            background: rgba(255, 23, 68, 0.12);
            border: 1px solid rgba(255, 23, 68, 0.3);
            color: var(--error);
        }
        .alert-custom-success {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.875rem;
            background: rgba(0, 230, 118, 0.12);
            border: 1px solid rgba(0, 230, 118, 0.3);
            color: var(--success);
        }
        .alert-custom-success a { color: var(--success); font-weight: 600; }

        /* Role switcher tabs */
        .role-tabs {
            display: flex;
            gap: 8px;
            background: rgba(0, 0, 0, 0.3);
            padding: 5px;
            border-radius: 12px;
            margin-bottom: 26px;
        }
        .role-tab {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 9px;
            background: transparent;
            color: var(--text-muted);
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.25s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .role-tab.active {
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: #fff;
            box-shadow: 0 4px 15px rgba(18, 0, 255, 0.4);
        }

        .form-control-custom {
            width: 100%;
            padding: 12px 12px 12px 40px;
            background: var(--input-bg);
            border: 1px solid var(--glass-border);
            border-radius: 11px;
            color: var(--text-primary);
            font-size: 0.9rem;
            font-family: 'Inter', sans-serif;
            transition: border-color 0.25s, box-shadow 0.25s, background 0.25s;
            outline: none;
            appearance: none;
        }
        .form-control-custom::placeholder { color: #4A5580; }
        .form-control-custom:focus {
            border-color: var(--accent);
            background: rgba(0, 229, 255, 0.07);
            box-shadow: 0 0 0 3px rgba(0, 229, 255, 0.18);
        }
        select.form-control-custom option { background: #0D0D30; color: var(--text-primary); }

        .input-wrap { position: relative; }
        .input-wrap .input-icon {
            position: absolute;
            left: 13px; top: 50%;
            transform: translateY(-50%);
            font-size: 14px;
            color: var(--text-muted);
            pointer-events: none;
            z-index: 3;
        }

        .toggle-pw {
            position: absolute;
            right: 12px; top: 50%;
            transform: translateY(-50%);
            background: none; border: none;
            color: var(--text-muted); cursor: pointer;
            font-size: 14px; padding: 0;
            transition: color 0.2s;
            z-index: 3;
        }
        .toggle-pw:hover { color: var(--text-primary); }

        .student-section {
            overflow: hidden;
            max-height: 0;
            opacity: 0;
            transition: max-height 0.45s ease, opacity 0.35s ease;
        }
        .student-section.visible {
            max-height: 500px;
            opacity: 1;
        }

        .section-divider {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 6px 0 18px;
        }
        .section-divider span {
            color: var(--text-muted);
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }
        .section-divider::before, .section-divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--glass-border);
        }

        .password-strength {
            margin-top: 6px;
            display: flex;
            gap: 4px;
        }
        .strength-bar {
            flex: 1; height: 3px;
            border-radius: 2px;
            background: rgba(255,255,255,0.08);
            transition: background 0.3s;
        }
        .strength-label { font-size: 0.75rem; color: var(--text-muted); margin-top: 4px; }

        .btn-glow {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, var(--primary), var(--accent));
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 700;
            font-family: 'Inter', sans-serif;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            box-shadow: 0 6px 24px rgba(18, 0, 255, 0.45);
            margin-top: 8px;
        }
        .btn-glow:hover { transform: translateY(-2px); box-shadow: 0 10px 30px rgba(0, 229, 255, 0.4); color: #fff; }
        .btn-glow:active { transform: translateY(0); }

        .footer-link a { color: var(--accent); font-weight: 600; text-decoration: none; }
        .footer-link a:hover { opacity: 0.75; }

        .text-muted-custom { color: var(--text-muted) !important; }
        .text-primary-custom { color: var(--text-primary) !important; }
    </style>
</head>
<body>
    <div class="auth-wrapper">
        <div class="text-center mb-4">
            <div class="logo-icon mb-3 mx-auto">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <h1 class="fw-bold text-primary-custom fs-4">EduManage</h1>
            <p class="text-muted-custom small mb-0">Create your account</p>
        </div>

        <div class="glass-card">
            <h2 class="fw-bold text-primary-custom fs-5 mb-1">Get started</h2>
            <p class="text-muted-custom small mb-4">Fill in the details below to register</p>

            <?php if ($error): ?>
            <div class="alert-custom-error d-flex align-items-start gap-2 mb-3">
                <i class="fas fa-triangle-exclamation mt-1"></i> <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>
            <?php if ($success): ?>
            <div class="alert-custom-success d-flex align-items-start gap-2 mb-3">
                <i class="fas fa-circle-check mt-1"></i> <?= $success ?>
            </div>
            <?php endif; ?>

            <form method="POST" id="regForm">
                <input type="hidden" name="role" id="role-input" value="<?= htmlspecialchars($_POST['role'] ?? 'student') ?>">

                <!-- Role Tabs -->
                <div class="role-tabs">
                    <button type="button" class="role-tab <?= ($_POST['role'] ?? 'student') === 'student' ? 'active' : '' ?>" id="tab-student" onclick="setRole('student')">
                        <i class="fas fa-user-graduate"></i> Student
                    </button>
                    <button type="button" class="role-tab <?= ($_POST['role'] ?? '') === 'lecturer' ? 'active' : '' ?>" id="tab-lecturer" onclick="setRole('lecturer')">
                        <i class="fas fa-chalkboard-user"></i> Lecturer
                    </button>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <label for="name" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Full Name</label>
                        <div class="input-wrap">
                            <i class="fas fa-pen input-icon"></i>
                            <input type="text" id="name" name="name" class="form-control-custom" placeholder="Your full name" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="username" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Username</label>
                        <div class="input-wrap">
                            <i class="fas fa-user input-icon"></i>
                            <input type="text" id="username" name="username" class="form-control-custom" placeholder="Choose username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Email Address</label>
                        <div class="input-wrap">
                            <i class="fas fa-envelope input-icon"></i>
                            <input type="email" id="email" name="email" class="form-control-custom" placeholder="you@example.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="password" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Password</label>
                        <div class="input-wrap">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" id="password" name="password" class="form-control-custom" placeholder="Min. 6 characters" required oninput="checkStrength(this.value)">
                            <button type="button" class="toggle-pw" onclick="togglePw('password', this)">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                        <div class="password-strength">
                            <div class="strength-bar" id="s1"></div>
                            <div class="strength-bar" id="s2"></div>
                            <div class="strength-bar" id="s3"></div>
                            <div class="strength-bar" id="s4"></div>
                        </div>
                        <div class="strength-label" id="strength-label"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="confirm_password" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Confirm Password</label>
                        <div class="input-wrap">
                            <i class="fas fa-shield-halved input-icon"></i>
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control-custom" placeholder="Repeat password" required>
                            <button type="button" class="toggle-pw" onclick="togglePw('confirm_password', this)">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Student-only fields -->
                <div class="student-section <?= ($_POST['role'] ?? 'student') !== 'lecturer' ? 'visible' : '' ?>" id="student-fields">
                    <div class="section-divider"><span>Student Details</span></div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="regno" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Registration Number</label>
                            <div class="input-wrap">
                                <i class="fas fa-id-card input-icon"></i>
                                <input type="text" id="regno" name="regno" class="form-control-custom" placeholder="e.g. 2024/BIT/001" value="<?= htmlspecialchars($_POST['regno'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label for="contact" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Contact Number</label>
                            <div class="input-wrap">
                                <i class="fas fa-phone input-icon"></i>
                                <input type="text" id="contact" name="contact" class="form-control-custom" placeholder="e.g. 0712345678" value="<?= htmlspecialchars($_POST['contact'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="course" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.78rem;">Course / Programme</label>
                            <div class="input-wrap">
                                <i class="fas fa-book-open input-icon"></i>
                                <select id="course" name="course" class="form-control-custom">
                                    <option value="BIT" <?= ($_POST['course'] ?? '') === 'BIT' ? 'selected' : '' ?>>Bachelor of Information Technology (BIT)</option>
                                    <option value="CS"  <?= ($_POST['course'] ?? '') === 'CS'  ? 'selected' : '' ?>>Computer Science (CS)</option>
                                    <option value="SE"  <?= ($_POST['course'] ?? '') === 'SE'  ? 'selected' : '' ?>>Software Engineering (SE)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn-glow mt-3" id="regBtn">
                    Create Account <i class="fas fa-arrow-right ms-1"></i>
                </button>
            </form>

            <p class="footer-link text-center small text-muted-custom mt-4 mb-0">
                Already have an account? <a href="index.php">Sign in here</a>
            </p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function setRole(role) {
            document.getElementById('role-input').value = role;
            document.getElementById('tab-student').classList.toggle('active', role === 'student');
            document.getElementById('tab-lecturer').classList.toggle('active', role === 'lecturer');
            const sf = document.getElementById('student-fields');
            if (role === 'student') {
                sf.classList.add('visible');
            } else {
                sf.classList.remove('visible');
            }
        }

        function togglePw(id, btn) {
            const input = document.getElementById(id);
            const icon = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        function checkStrength(pw) {
            const bars = [document.getElementById('s1'), document.getElementById('s2'), document.getElementById('s3'), document.getElementById('s4')];
            const label = document.getElementById('strength-label');
            bars.forEach(b => b.style.background = 'rgba(255,255,255,0.08)');
            let score = 0;
            if (pw.length >= 6) score++;
            if (pw.length >= 10) score++;
            if (/[A-Z]/.test(pw) && /[0-9]/.test(pw)) score++;
            if (/[^A-Za-z0-9]/.test(pw)) score++;
            const colors = ['#FF1744','#fb923c','#FFD600','#00E676'];
            const labels = ['Weak','Fair','Good','Strong'];
            for (let i = 0; i < score; i++) bars[i].style.background = colors[score - 1];
            label.textContent = score > 0 ? labels[score - 1] : '';
            label.style.color = score > 0 ? colors[score - 1] : '';
        }

        document.getElementById('regForm').addEventListener('submit', function () {
            const btn = document.getElementById('regBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating account…';
            btn.style.opacity = '0.8';
            btn.disabled = true;
        });
    </script>
</body>
</html>