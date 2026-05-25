<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/auth.php';

if (isLoggedIn()) { header('Location: index.php'); exit(); }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';
    if (login($user, $pass)) {
        header('Location: index.php');
        exit();
    }
    $error = 'Invalid username or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Wazuh Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg,#1e3a5f,#0f172a); min-height: 100vh; display:flex; align-items:center; }
        .login-card { border-radius: 16px; border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.4); }
        .login-logo { background: #dc2626; border-radius: 50%; width:70px; height:70px; display:flex; align-items:center; justify-content:center; margin: 0 auto 16px; }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-4">
            <div class="card login-card">
                <div class="card-body p-5">
                    <div class="login-logo">
                        <i class="fas fa-shield-alt fa-2x text-white"></i>
                    </div>
                    <h4 class="text-center fw-bold mb-1">Wazuh Dashboard</h4>
                    <p class="text-center text-muted mb-4 small">Brute Force Detection System</p>

                    <?php if ($error): ?>
                    <div class="alert alert-danger py-2 small"><i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Username</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-user"></i></span>
                                <input type="text" name="username" class="form-control" placeholder="admin" required>
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-semibold">Password</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-danger w-100 fw-semibold">
                            <i class="fas fa-sign-in-alt me-2"></i>Login
                        </button>
                    </form>
                </div>
            </div>
            <p class="text-center text-white-50 mt-3 small">Wazuh Security Dashboard v1.0</p>
        </div>
    </div>
</div>
</body>
</html>
