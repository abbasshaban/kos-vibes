<?php
// File: views/auth/forgot-password.php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - KOS VIBES</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/style.css" rel="stylesheet">
    <style>
        .auth-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--body-bg);
        }
        .auth-card {
            max-width: 420px;
            width: 100%;
            padding: 40px;
            background: var(--card-bg);
            border-radius: 16px;
            box-shadow: 0 8px 40px rgba(0,0,0,0.1);
            border: 1px solid var(--border-color);
        }
        .auth-logo {
            text-align: center;
            margin-bottom: 24px;
        }
        .auth-logo img {
            height: 50px;
        }
        .auth-logo h1 {
            font-size: 1.5rem;
            font-weight: 800;
            margin: 8px 0 0;
            background: linear-gradient(135deg, #6c5ce7, #0984e3);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .auth-logo .tagline {
            font-size: 0.85rem;
            color: var(--text-muted);
            -webkit-text-fill-color: var(--text-muted);
        }
        .auth-btn {
            padding: 12px;
            border-radius: 8px;
            font-weight: 600;
        }
        .auth-link {
            color: var(--primary-color);
            text-decoration: none;
        }
        .auth-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body class="auth-page">
    <div class="auth-card fade-in">
        <div class="auth-logo">
            <img src="<?php echo BASE_URL; ?>assets/images/logo.png" alt="KOS VIBES">
            <h1>KOS VIBES</h1>
            <p class="tagline">Reset your password</p>
        </div>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle"></i>
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <p class="text-muted text-center mb-4">
            Enter your email address and we'll send you a link to reset your password.
        </p>

        <form action="<?php echo BASE_URL; ?>auth/forgot-password" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            
            <div class="mb-3">
                <label for="email" class="form-label">Email Address</label>
                <input type="email" id="email" name="email" class="form-control form-control-lg" 
                       placeholder="Enter your email" required>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100 auth-btn">
                <i class="fas fa-paper-plane"></i> Send Reset Link
            </button>
        </form>

        <div class="text-center mt-4">
            <a href="<?php echo BASE_URL; ?>auth/login" class="auth-link">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>