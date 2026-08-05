<?php
// File: views/auth/reset-password.php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - KOS VIBES</title>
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
        .auth-btn {
            padding: 12px;
            border-radius: 8px;
            font-weight: 600;
        }
        .password-wrapper {
            position: relative;
        }
        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
        }
    </style>
</head>
<body class="auth-page">
    <div class="auth-card fade-in">
        <div class="auth-logo">
            <img src="<?php echo BASE_URL; ?>assets/images/logo.png" alt="KOS VIBES">
            <h1>KOS VIBES</h1>
            <p class="tagline">Create new password</p>
        </div>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form action="<?php echo BASE_URL; ?>auth/reset-password?token=<?php echo $token; ?>" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
            <input type="hidden" name="token" value="<?php echo $token; ?>">
            
            <div class="mb-3">
                <label for="password" class="form-label">New Password</label>
                <div class="password-wrapper">
                    <input type="password" id="password" name="password" class="form-control form-control-lg" 
                           placeholder="Enter new password" required>
                    <button type="button" class="password-toggle" onclick="togglePassword('password', 'toggleIcon1')">
                        <i class="fas fa-eye" id="toggleIcon1"></i>
                    </button>
                </div>
                <small class="text-muted">At least 8 characters with uppercase, lowercase, number, and special character</small>
            </div>

            <div class="mb-4">
                <label for="confirm_password" class="form-label">Confirm Password</label>
                <div class="password-wrapper">
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control form-control-lg" 
                           placeholder="Confirm new password" required>
                    <button type="button" class="password-toggle" onclick="togglePassword('confirm_password', 'toggleIcon2')">
                        <i class="fas fa-eye" id="toggleIcon2"></i>
                    </button>
                </div>
                <small id="passwordMatch" class="text-muted">Passwords must match</small>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100 auth-btn">
                <i class="fas fa-key"></i> Reset Password
            </button>
        </form>

        <div class="text-center mt-4">
            <a href="<?php echo BASE_URL; ?>auth/login" class="text-decoration-none text-primary">
                <i class="fas fa-arrow-left"></i> Back to Login
            </a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword(inputId, iconId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(iconId);
            if (input.type === 'password') {
                input.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                input.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }

        // Password match checker
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirm = this.value;
            const matchText = document.getElementById('passwordMatch');
            
            if (confirm.length > 0) {
                if (password === confirm) {
                    matchText.textContent = '✓ Passwords match';
                    matchText.style.color = '#28a745';
                } else {
                    matchText.textContent = '✗ Passwords do not match';
                    matchText.style.color = '#dc3545';
                }
            } else {
                matchText.textContent = 'Passwords must match';
                matchText.style.color = '#6c757d';
            }
        });

        // Password strength
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            if (password.length >= 8) strength++;
            if (password.match(/[a-z]/)) strength++;
            if (password.match(/[A-Z]/)) strength++;
            if (password.match(/[0-9]/)) strength++;
            if (password.match(/[!@#$%^&*(),.?":{}|<>]/)) strength++;
            
            const indicator = document.getElementById('passwordMatch');
            if (strength <= 2 && password.length > 0) {
                indicator.textContent = 'Weak password';
                indicator.style.color = '#dc3545';
            } else if (strength <= 3) {
                indicator.textContent = 'Medium password';
                indicator.style.color = '#ffc107';
            } else if (strength >= 4) {
                indicator.textContent = 'Strong password';
                indicator.style.color = '#28a745';
            }
        });
    </script>
</body>
</html>