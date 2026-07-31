<?php
session_start();
require 'db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username && $password) {
        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['username']  = $user['username'];
            $_SESSION['role']      = $user['role'];

            if ($user['role'] === 'student') {
                header("Location: student_dashboard.php");
            } else {
                header("Location: lecturer_dashboard.php");
            }
            exit;
        } else {
            $error = "Invalid username or password.";
        }
        $stmt->close();
    } else {
        $error = "Please fill in all fields.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login – Student Management System</title>
    <meta name="description" content="Sign in to the Student Management System to access your personalised dashboard.">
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

        body.light-mode {
            --bg-dark: #F0F4F8;
            --bg-mid: #E2E8F0;
            --bg-light: #CBD5E1;
            --surface: #FFFFFF;
            --glass-bg: rgba(255, 255, 255, 0.85);
            --glass-border: rgba(18, 0, 255, 0.15);
            --text-primary: #0F172A;
            --text-muted: #64748B;
            --input-bg: rgba(18, 0, 255, 0.04);
        }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, var(--bg-dark) 0%, var(--bg-mid) 50%, var(--bg-light) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow: hidden;
            transition: background 0.3s, color 0.3s;
        }

        /* Animated background blobs */
        body::before, body::after {
            content: '';
            position: fixed;
            border-radius: 50%;
            filter: blur(90px);
            opacity: 0.30;
            animation: float 8s ease-in-out infinite;
        }
        body::before {
            width: 500px; height: 500px;
            background: radial-gradient(circle, var(--primary), transparent);
            top: -150px; left: -150px;
        }
        body::after {
            width: 400px; height: 400px;
            background: radial-gradient(circle, var(--accent), transparent);
            bottom: -100px; right: -100px;
            animation-delay: -4s;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0) scale(1); }
            50% { transform: translateY(-30px) scale(1.05); }
        }

        .auth-wrapper {
            width: 100%;
            max-width: 440px;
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
            padding: 40px 36px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
        }

        .form-control-custom {
            width: 100%;
            padding: 13px 14px 13px 42px;
            background: var(--input-bg);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            color: var(--text-primary);
            font-size: 0.95rem;
            font-family: 'Inter', sans-serif;
            transition: border-color 0.25s, box-shadow 0.25s, background 0.25s;
            outline: none;
        }
        .form-control-custom::placeholder { color: var(--text-muted); opacity: 0.7; }
        .form-control-custom:focus {
            border-color: var(--accent);
            background: rgba(0, 229, 255, 0.07);
            box-shadow: 0 0 0 3px rgba(0, 229, 255, 0.18);
        }

        .input-wrap {
            position: relative;
        }
        .input-wrap .input-icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 15px;
            color: var(--text-muted);
            pointer-events: none;
            z-index: 3;
        }

        .toggle-pw {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            font-size: 15px;
            padding: 0;
            transition: color 0.2s;
            z-index: 3;
        }
        .toggle-pw:hover { color: var(--text-primary); }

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
            letter-spacing: 0.3px;
        }
        .btn-glow:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(0, 229, 255, 0.4);
            color: #fff;
        }
        .btn-glow:active { transform: translateY(0); }

        .alert-custom-error {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.875rem;
            background: rgba(255, 23, 68, 0.12);
            border: 1px solid rgba(255, 23, 68, 0.3);
            color: var(--error);
        }

        .forgot-link { color: var(--accent); text-decoration: none; font-weight: 500; transition: opacity 0.2s; }
        .forgot-link:hover { opacity: 0.75; color: var(--accent); }

        .remember-check { accent-color: var(--accent); }

        .divider-line {
            flex: 1; height: 1px;
            background: var(--glass-border);
        }

        .footer-link a {
            color: var(--accent);
            font-weight: 600;
            text-decoration: none;
            transition: opacity 0.2s;
        }
        .footer-link a:hover { opacity: 0.75; }

        .theme-toggle-btn {
            position: fixed;
            top: 20px;
            right: 20px;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            color: var(--text-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            cursor: pointer;
            z-index: 100;
            backdrop-filter: blur(10px);
            transition: transform 0.2s, background 0.2s;
        }
        .theme-toggle-btn:hover {
            transform: scale(1.08);
        }

        .text-muted-custom { color: var(--text-muted) !important; }
        .text-primary-custom { color: var(--text-primary) !important; }
    </style>
</head>
<body>
    <button class="theme-toggle-btn" onclick="toggleTheme()" title="Toggle Dark/Light Mode">
        <i class="fas fa-sun" id="theme-icon"></i>
    </button>

    <div class="auth-wrapper">
        <div class="text-center mb-4">
            <div class="logo-icon mb-3 mx-auto">
                <i class="fas fa-graduation-cap"></i>
            </div>
            <h1 class="fw-bold text-primary-custom fs-4">EduManage</h1>
            <p class="text-muted-custom small mb-0">Student Management System</p>
        </div>

        <div class="glass-card">
            <h2 class="fw-bold text-primary-custom fs-5 mb-1">Welcome back</h2>
            <p class="text-muted-custom small mb-4">Sign in to your account to continue</p>

            <?php if ($error): ?>
            <div class="alert-custom-error d-flex align-items-center gap-2 mb-3">
                <i class="fas fa-triangle-exclamation"></i> <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <div class="mb-3">
                    <label for="username" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.8rem;">Username</label>
                    <div class="input-wrap">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" id="username" name="username" class="form-control-custom" placeholder="Enter your username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
                    </div>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label small fw-semibold text-uppercase text-muted-custom" style="letter-spacing:0.5px;font-size:0.8rem;">Password</label>
                    <div class="input-wrap">
                        <i class="fas fa-lock input-icon"></i>
                        <input type="password" id="password" name="password" class="form-control-custom" placeholder="Enter your password" required>
                        <button type="button" class="toggle-pw" onclick="togglePassword()" id="toggleBtn">
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-4" style="font-size:0.85rem;">
                    <label class="d-flex align-items-center gap-2 text-muted-custom" style="cursor:pointer;">
                        <input type="checkbox" name="remember" id="remember" class="remember-check" style="width:15px;height:15px;">
                        Remember me
                    </label>
                    <a href="#" class="forgot-link">Forgot password?</a>
                </div>

                <button type="submit" class="btn-glow" id="loginBtn">
                    Sign In <i class="fas fa-arrow-right ms-1"></i>
                </button>
            </form>

            <div class="d-flex align-items-center gap-3 my-4">
                <div class="divider-line"></div>
                <span class="text-muted-custom" style="font-size:0.8rem;">or</span>
                <div class="divider-line"></div>
            </div>

            <p class="footer-link text-center small text-muted-custom mb-0">
                Don't have an account? <a href="register.php">Create one now</a>
            </p>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword() {
            const pw = document.getElementById('password');
            const icon = document.getElementById('toggleIcon');
            if (pw.type === 'password') {
                pw.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                pw.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        function applyTheme(theme) {
            const icon = document.getElementById('theme-icon');
            if (theme === 'light') {
                document.body.classList.add('light-mode');
                if (icon) { icon.classList.remove('fa-sun'); icon.classList.add('fa-moon'); }
            } else {
                document.body.classList.remove('light-mode');
                if (icon) { icon.classList.remove('fa-moon'); icon.classList.add('fa-sun'); }
            }
        }

        function toggleTheme() {
            const current = localStorage.getItem('app-theme') === 'light' ? 'dark' : 'light';
            localStorage.setItem('app-theme', current);
            applyTheme(current);
        }

        (function() {
            const saved = localStorage.getItem('app-theme') || 'dark';
            applyTheme(saved);
        })();

        document.getElementById('loginForm').addEventListener('submit', function () {
            const btn = document.getElementById('loginBtn');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Signing in…';
            btn.style.opacity = '0.8';
            btn.disabled = true;
        });
    </script>
</body>
</html>