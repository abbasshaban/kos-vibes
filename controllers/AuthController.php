<?php
// File: controllers/AuthController.php

class AuthController {
    private $db;
    private $security;
    
    public function __construct($db) {
        $this->db = $db;
        $this->security = Security::getInstance();
    }
    
    public function login() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = isset($_POST['email']) ? trim($_POST['email']) : '';
            $password = isset($_POST['password']) ? $_POST['password'] : '';
            $remember = isset($_POST['remember']) ? true : false;
            $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
            
            // Validate CSRF token
            if (!$this->security->validateCSRFToken($csrf_token)) {
                $_SESSION['error'] = 'Invalid security token.';
                header('Location: ' . BASE_URL . 'auth/login');
                exit;
            }
            
            // Validate email
            if (!$this->security->validateEmail($email)) {
                $_SESSION['error'] = 'Invalid email address.';
                header('Location: ' . BASE_URL . 'auth/login');
                exit;
            }
            
            // Check rate limiting
            $ip = $this->security->getClientIP();
            if (!$this->security->checkRateLimit('login_' . $ip, 5, 900)) {
                $_SESSION['error'] = 'Too many login attempts. Please try again later.';
                header('Location: ' . BASE_URL . 'auth/login');
                exit;
            }
            
            // Get user by email
            $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ? OR username = ?");
            $stmt->execute([$email, $email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && $this->security->verifyPassword($password, $user['password_hash'])) {
                // Check if account is active
                if (!$user['is_active']) {
                    $_SESSION['error'] = 'Account is deactivated.';
                    header('Location: ' . BASE_URL . 'auth/login');
                    exit;
                }
                
                // Check if account is suspended
                if ($user['is_suspended']) {
                    $_SESSION['error'] = 'Account is suspended.';
                    header('Location: ' . BASE_URL . 'auth/login');
                    exit;
                }
                
                // Login successful
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                
                // Update last login
                $stmt = $this->db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $stmt->execute([$user['id']]);
                
                // Log login history
                $stmt = $this->db->prepare("INSERT INTO login_history (user_id, ip_address, user_agent, login_status) VALUES (?, ?, ?, 'success')");
                $stmt->execute([$user['id'], $ip, $_SERVER['HTTP_USER_AGENT']]);
                
                // Remember me
                if ($remember) {
                    $token = bin2hex(random_bytes(32));
                    $expires = time() + 30 * 24 * 60 * 60; // 30 days
                    setcookie('remember_token', $token, $expires, '/', '', true, true);
                    
                    // Store token in database
                    $stmt = $this->db->prepare("INSERT INTO sessions (user_id, session_token, expires_at, ip_address, user_agent) VALUES (?, ?, FROM_UNIXTIME(?), ?, ?)");
                    $stmt->execute([$user['id'], $token, $expires, $ip, $_SERVER['HTTP_USER_AGENT']]);
                }
                
                // Redirect to home
                header('Location: ' . BASE_URL . 'feed');
                exit;
            } else {
                // Log failed attempt
                $stmt = $this->db->prepare("INSERT INTO login_history (user_id, ip_address, user_agent, login_status) VALUES (?, ?, ?, 'failed')");
                $stmt->execute([$email, $ip, $_SERVER['HTTP_USER_AGENT']]);
                
                $_SESSION['error'] = 'Invalid email or password.';
                header('Location: ' . BASE_URL . 'auth/login');
                exit;
            }
        }
        
        // Show login page
        $csrf_token = $this->security->generateCSRFToken();
        require_once 'views/auth/login.php';
    }
    
    public function register() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
            $email = isset($_POST['email']) ? trim($_POST['email']) : '';
            $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
            $password = isset($_POST['password']) ? $_POST['password'] : '';
            $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
            $birthday = isset($_POST['birthday']) ? $_POST['birthday'] : '';
            $gender = isset($_POST['gender']) ? $_POST['gender'] : 'prefer_not_to_say';
            $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
            
            // Validate CSRF token
            if (!$this->security->validateCSRFToken($csrf_token)) {
                $_SESSION['error'] = 'Invalid security token.';
                header('Location: ' . BASE_URL . 'auth/register');
                exit;
            }
            
            // Validate input
            $errors = [];
            
            if (strlen($full_name) < 2) {
                $errors[] = 'Full name is required.';
            }
            
            if (!$this->security->validateEmail($email)) {
                $errors[] = 'Invalid email address.';
            }
            
            if ($phone && !$this->security->validatePhone($phone)) {
                $errors[] = 'Invalid phone number.';
            }
            
            if (!$this->security->validatePassword($password)) {
                $errors[] = 'Password must be at least 8 characters and include uppercase, lowercase, number, and special character.';
            }
            
            if ($password !== $confirm_password) {
                $errors[] = 'Passwords do not match.';
            }
            
            if ($birthday) {
                $age = date_diff(date_create($birthday), date_create('now'))->y;
                if ($age < 13) {
                    $errors[] = 'You must be at least 13 years old to register.';
                }
            }
            
            // Check if email exists
            $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = 'Email address is already registered.';
            }
            
            if (!empty($errors)) {
                $_SESSION['errors'] = $errors;
                $_SESSION['old_input'] = $_POST;
                header('Location: ' . BASE_URL . 'auth/register');
                exit;
            }
            
            // Hash password
            $password_hash = $this->security->hashPassword($password);
            
            // Generate username
            $username = strtolower(explode('@', $email)[0]);
            $base_username = $username;
            $counter = 1;
            while (true) {
                $stmt = $this->db->prepare("SELECT id FROM users WHERE username = ?");
                $stmt->execute([$username]);
                if (!$stmt->fetch()) {
                    break;
                }
                $username = $base_username . $counter;
                $counter++;
            }
            
            // Insert user
            $stmt = $this->db->prepare("INSERT INTO users (username, email, phone, password_hash, full_name, birth_date, gender) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $result = $stmt->execute([$username, $email, $phone, $password_hash, $full_name, $birthday, $gender]);
            
            if ($result) {
                $user_id = $this->db->lastInsertId();
                
                // Send verification email (if enabled)
                if (REQUIRE_EMAIL_VERIFICATION) {
                    $verification_token = bin2hex(random_bytes(32));
                    $stmt = $this->db->prepare("INSERT INTO email_verifications (user_id, token) VALUES (?, ?)");
                    $stmt->execute([$user_id, $verification_token]);
                    
                    // Send email verification
                    // ... email sending code ...
                }
                
                $_SESSION['success'] = 'Registration successful! Please check your email to verify your account.';
                header('Location: ' . BASE_URL . 'auth/login');
                exit;
            } else {
                $_SESSION['error'] = 'Registration failed. Please try again.';
                header('Location: ' . BASE_URL . 'auth/register');
                exit;
            }
        }
        
        // Show registration page
        $csrf_token = $this->security->generateCSRFToken();
        require_once 'views/auth/register.php';
    }
    
    public function logout() {
        // Destroy session
        $this->security->destroySession();
        
        // Clear remember me cookie
        setcookie('remember_token', '', time() - 3600, '/', '', true, true);
        
        header('Location: ' . BASE_URL);
        exit;
    }
    
    public function forgotPassword() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = isset($_POST['email']) ? trim($_POST['email']) : '';
            $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
            
            if (!$this->security->validateCSRFToken($csrf_token)) {
                $_SESSION['error'] = 'Invalid security token.';
                header('Location: ' . BASE_URL . 'auth/forgot-password');
                exit;
            }
            
            if (!$this->security->validateEmail($email)) {
                $_SESSION['error'] = 'Invalid email address.';
                header('Location: ' . BASE_URL . 'auth/forgot-password');
                exit;
            }
            
            // Check if user exists
            $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                // Generate reset token
                $token = bin2hex(random_bytes(32));
                $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour
                
                $stmt = $this->db->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at), created_at = NOW()");
                $stmt->execute([$email, $token, $expires]);
                
                // Send reset email
                // ... email sending code ...
                
                $_SESSION['success'] = 'Password reset link has been sent to your email.';
            } else {
                $_SESSION['error'] = 'Email address not found.';
            }
            
            header('Location: ' . BASE_URL . 'auth/forgot-password');
            exit;
        }
        
        $csrf_token = $this->security->generateCSRFToken();
        require_once 'views/auth/forgot-password.php';
    }
    
    public function resetPassword() {
        $token = isset($_GET['token']) ? $_GET['token'] : '';
        
        if (empty($token)) {
            header('Location: ' . BASE_URL . 'auth/forgot-password');
            exit;
        }
        
        // Validate token
        $stmt = $this->db->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW()");
        $stmt->execute([$token]);
        $reset = $stmt->fetch();
        
        if (!$reset) {
            $_SESSION['error'] = 'Invalid or expired reset token.';
            header('Location: ' . BASE_URL . 'auth/forgot-password');
            exit;
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = isset($_POST['password']) ? $_POST['password'] : '';
            $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
            $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
            
            if (!$this->security->validateCSRFToken($csrf_token)) {
                $_SESSION['error'] = 'Invalid security token.';
                header('Location: ' . BASE_URL . 'auth/reset-password?token=' . $token);
                exit;
            }
            
            if (!$this->security->validatePassword($password)) {
                $_SESSION['error'] = 'Password must be at least 8 characters and include uppercase, lowercase, number, and special character.';
                header('Location: ' . BASE_URL . 'auth/reset-password?token=' . $token);
                exit;
            }
            
            if ($password !== $confirm_password) {
                $_SESSION['error'] = 'Passwords do not match.';
                header('Location: ' . BASE_URL . 'auth/reset-password?token=' . $token);
                exit;
            }
            
            // Update password
            $password_hash = $this->security->hashPassword($password);
            $stmt = $this->db->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
            $stmt->execute([$password_hash, $reset['email']]);
            
            // Delete reset token
            $stmt = $this->db->prepare("DELETE FROM password_resets WHERE token = ?");
            $stmt->execute([$token]);
            
            $_SESSION['success'] = 'Password reset successfully. You can now login.';
            header('Location: ' . BASE_URL . 'auth/login');
            exit;
        }
        
        $csrf_token = $this->security->generateCSRFToken();
        require_once 'views/auth/reset-password.php';
    }
}