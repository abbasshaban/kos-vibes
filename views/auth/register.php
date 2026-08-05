<?php
// File: views/auth/register.php
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up - KOS VIBES</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/style.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/auth.css" rel="stylesheet">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-card fade-in">
            <div class="auth-header">
                <div class="auth-logo">
                    <img src="<?php echo BASE_URL; ?>assets/images/logo.png" alt="KOS VIBES Logo">
                    <h1>KOS VIBES</h1>
                    <p class="tagline">Join the community today!</p>
                </div>
                <h2>Create Account</h2>
                <p class="auth-subtitle">It's free and always will be</p>
            </div>

            <?php if (isset($_SESSION['errors'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle"></i>
                    <ul class="mb-0">
                        <?php foreach ($_SESSION['errors'] as $error): ?>
                            <li><?php echo $error; ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['errors']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form action="<?php echo BASE_URL; ?>auth/register" method="POST" class="auth-form" id="registerForm">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                
                <div class="row">
                    <div class="col-12 form-group">
                        <label for="full_name" class="form-label">
                            <i class="fas fa-user"></i> Full Name
                        </label>
                        <input type="text" id="full_name" name="full_name" class="form-control form-control-lg" 
                               placeholder="Enter your full name" required
                               value="<?php echo isset($_SESSION['old_input']['full_name']) ? $_SESSION['old_input']['full_name'] : ''; ?>">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="email" class="form-label">
                            <i class="fas fa-envelope"></i> Email
                        </label>
                        <input type="email" id="email" name="email" class="form-control form-control-lg" 
                               placeholder="Enter your email" required
                               value="<?php echo isset($_SESSION['old_input']['email']) ? $_SESSION['old_input']['email'] : ''; ?>">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="phone" class="form-label">
                            <i class="fas fa-phone"></i> Phone (Optional)
                        </label>
                        <input type="tel" id="phone" name="phone" class="form-control form-control-lg" 
                               placeholder="Enter your phone number"
                               value="<?php echo isset($_SESSION['old_input']['phone']) ? $_SESSION['old_input']['phone'] : ''; ?>">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="password" class="form-label">
                            <i class="fas fa-lock"></i> Password
                        </label>
                        <div class="password-wrapper">
                            <input type="password" id="password" name="password" class="form-control form-control-lg" 
                                   placeholder="Create a strong password" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('password', 'toggleIcon1')">
                                <i class="fas fa-eye" id="toggleIcon1"></i>
                            </button>
                        </div>
                        <div class="password-strength mt-2">
                            <div class="progress" style="height: 4px;">
                                <div id="strengthBar" class="progress-bar" role="progressbar" style="width: 0%"></div>
                            </div>
                            <small id="strengthText" class="text-muted">Password strength: Weak</small>
                        </div>
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="confirm_password" class="form-label">
                            <i class="fas fa-check-circle"></i> Confirm Password
                        </label>
                        <div class="password-wrapper">
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control form-control-lg" 
                                   placeholder="Confirm your password" required>
                            <button type="button" class="password-toggle" onclick="togglePassword('confirm_password', 'toggleIcon2')">
                                <i class="fas fa-eye" id="toggleIcon2"></i>
                            </button>
                        </div>
                        <small id="passwordMatch" class="text-muted">Passwords must match</small>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="birthday" class="form-label">
                            <i class="fas fa-calendar-alt"></i> Birthday
                        </label>
                        <input type="date" id="birthday" name="birthday" class="form-control form-control-lg" required
                               value="<?php echo isset($_SESSION['old_input']['birthday']) ? $_SESSION['old_input']['birthday'] : ''; ?>">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="gender" class="form-label">
                            <i class="fas fa-venus-mars"></i> Gender
                        </label>
                        <select id="gender" name="gender" class="form-select form-select-lg">
                            <option value="prefer_not_to_say">Prefer not to say</option>
                            <option value="male">Male</option>
                            <option value="female">Female</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="form-group form-check">
                    <input type="checkbox" class="form-check-input" id="terms" name="terms" required>
                    <label class="form-check-label" for="terms">
                        I agree to the <a href="#" class="auth-link">Terms of Service</a> and 
                        <a href="#" class="auth-link">Privacy Policy</a>
                    </label>
                </div>

                <button type="submit" class="btn btn-primary btn-lg w-100 auth-btn" id="registerBtn">
                    <i class="fas fa-user-plus"></i> Create Account
                </button>
            </form>

            <div class="auth-footer">
                <p>Already have an account? <a href="<?php echo BASE_URL; ?>auth/login" class="auth-link">Sign In</a></p>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function togglePassword(inputId, iconId) {
            const password = document.getElementById(inputId);
            const icon = document.getElementById(iconId);
            if (password.type === 'password') {
                password.type = 'text';
                icon.className = 'fas fa-eye-slash';
            } else {
                password.type = 'password';
                icon.className = 'fas fa-eye';
            }
        }

        // Password strength checker
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const strengthBar = document.getElementById('strengthBar');
            const strengthText = document.getElementById('strengthText');
            
            let strength = 0;
            if (password.length >= 8) strength++;
            if (password.match(/[a-z]/)) strength++;
            if (password.match(/[A-Z]/)) strength++;
            if (password.match(/[0-9]/)) strength++;
            if (password.match(/[!@#$%^&*(),.?":{}|<>]/)) strength++;

            const colors = ['#dc3545', '#ffc107', '#28a745'];
            const texts = ['Weak', 'Medium', 'Strong'];
            const percentages = [20, 60, 100];

            if (strength <= 2) {
                strengthBar.style.width = percentages[0] + '%';
                strengthBar.style.background = colors[0];
                strengthText.textContent = 'Password strength: ' + texts[0];
                strengthText.style.color = colors[0];
            } else if (strength <= 3) {
                strengthBar.style.width = percentages[1] + '%';
                strengthBar.style.background = colors[1];
                strengthText.textContent = 'Password strength: ' + texts[1];
                strengthText.style.color = colors[1];
            } else {
                strengthBar.style.width = percentages[2] + '%';
                strengthBar.style.background = colors[2];
                strengthText.textContent = 'Password strength: ' + texts[2];
                strengthText.style.color = colors[2];
            }
        });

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

        // Form validation
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            
            if (password !== confirm) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            const terms = document.getElementById('terms');
            if (!terms.checked) {
                e.preventDefault();
                alert('Please agree to the Terms of Service and Privacy Policy.');
                return false;
            }
        });
    </script>
</body>
</html>