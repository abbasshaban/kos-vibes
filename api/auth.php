<?php
// File: api/auth.php
// KOS VIBES - Authentication API Endpoints

session_start();
header('Content-Type: application/json');

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../config/security.php';

$security = Security::getInstance();
$db = $GLOBALS['db'];

$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {
    case 'login':
        handleLogin();
        break;
        
    case 'register':
        handleRegister();
        break;
        
    case 'logout':
        handleLogout();
        break;
        
    case 'verify':
        handleVerify();
        break;
        
    case 'forgot':
        handleForgotPassword();
        break;
        
    case 'reset':
        handleResetPassword();
        break;
        
    case 'check':
        handleCheckAuth();
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function handleLogin() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $remember = isset($_POST['remember']) ? true : false;
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    
    // Validate CSRF
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    // Validate email
    if (!$security->validateEmail($email)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email address']);
        return;
    }
    
    // Rate limiting
    $ip = $security->getClientIP();
    if (!$security->checkRateLimit('login_' . $ip, 5, 900)) {
        echo json_encode(['success' => false, 'message' => 'Too many login attempts. Please try again later.']);
        return;
    }
    
    // Get user
    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? OR username = ?");
    $stmt->execute([$email, $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && $security->verifyPassword($password, $user['password_hash'])) {
        // Check account status
        if (!$user['is_active']) {
            echo json_encode(['success' => false, 'message' => 'Account is deactivated']);
            return;
        }
        
        if ($user['is_suspended']) {
            echo json_encode(['success' => false, 'message' => 'Account is suspended']);
            return;
        }
        
        // Start session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        
        // Update last login
        $stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$user['id']]);
        
        // Log login history
        $stmt = $db->prepare("INSERT INTO login_history (user_id, ip_address, user_agent, login_status) VALUES (?, ?, ?, 'success')");
        $stmt->execute([$user['id'], $ip, $_SERVER['HTTP_USER_AGENT']]);
        
        // Remember me
        if ($remember) {
            $token = bin2hex(random_bytes(32));
            $expires = time() + 30 * 24 * 60 * 60;
            setcookie('remember_token', $token, $expires, '/', '', true, true);
            
            $stmt = $db->prepare("INSERT INTO sessions (user_id, session_token, expires_at, ip_address, user_agent) VALUES (?, ?, FROM_UNIXTIME(?), ?, ?)");
            $stmt->execute([$user['id'], $token, $expires, $ip, $_SERVER['HTTP_USER_AGENT']]);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Login successful',
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role'],
                'avatar' => getProfilePicture($user['id'])
            ]
        ]);
    } else {
        // Log failed attempt
        $stmt = $db->prepare("INSERT INTO login_history (user_id, ip_address, user_agent, login_status) VALUES (?, ?, ?, 'failed')");
        $stmt->execute([$email, $ip, $_SERVER['HTTP_USER_AGENT']]);
        
        echo json_encode(['success' => false, 'message' => 'Invalid email or password']);
    }
}

function handleRegister() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    $birthday = isset($_POST['birthday']) ? $_POST['birthday'] : null;
    $gender = isset($_POST['gender']) ? $_POST['gender'] : 'prefer_not_to_say';
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    
    // Validate CSRF
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    // Validate inputs
    $errors = [];
    
    if (strlen($full_name) < 2) {
        $errors[] = 'Full name is required';
    }
    
    if (!$security->validateEmail($email)) {
        $errors[] = 'Invalid email address';
    }
    
    if ($phone && !$security->validatePhone($phone)) {
        $errors[] = 'Invalid phone number';
    }
    
    if (!$security->validatePassword($password)) {
        $errors[] = 'Password must be at least 8 characters with uppercase, lowercase, number, and special character';
    }
    
    if ($password !== $confirm_password) {
        $errors[] = 'Passwords do not match';
    }
    
    if ($birthday) {
        $age = date_diff(date_create($birthday), date_create('now'))->y;
        if ($age < 13) {
            $errors[] = 'You must be at least 13 years old';
        }
    }
    
    // Check if email exists
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $errors[] = 'Email already registered';
    }
    
    if (!empty($errors)) {
        echo json_encode(['success' => false, 'message' => implode(', ', $errors)]);
        return;
    }
    
    // Generate username
    $username = strtolower(explode('@', $email)[0]);
    $base_username = $username;
    $counter = 1;
    while (true) {
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        if (!$stmt->fetch()) break;
        $username = $base_username . $counter;
        $counter++;
    }
    
    // Hash password
    $password_hash = $security->hashPassword($password);
    
    // Insert user
    $stmt = $db->prepare("INSERT INTO users (username, email, phone, password_hash, full_name, birth_date, gender) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $result = $stmt->execute([$username, $email, $phone, $password_hash, $full_name, $birthday, $gender]);
    
    if ($result) {
        $user_id = $db->lastInsertId();
        
        // Send verification email if enabled
        if (defined('REQUIRE_EMAIL_VERIFICATION') && REQUIRE_EMAIL_VERIFICATION) {
            $token = bin2hex(random_bytes(32));
            $stmt = $db->prepare("INSERT INTO email_verifications (user_id, token) VALUES (?, ?)");
            $stmt->execute([$user_id, $token]);
            
            // Send email (implement email sending)
            sendVerificationEmail($email, $token);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Registration successful! Please check your email to verify your account.',
            'user_id' => $user_id
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Registration failed. Please try again.']);
    }
}

function handleLogout() {
    session_destroy();
    setcookie('remember_token', '', time() - 3600, '/', '', true, true);
    
    echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
}

function handleVerify() {
    global $db;
    
    $token = isset($_GET['token']) ? $_GET['token'] : '';
    
    if (empty($token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid verification token']);
        return;
    }
    
    $stmt = $db->prepare("SELECT user_id FROM email_verifications WHERE token = ? AND expires_at > NOW()");
    $stmt->execute([$token]);
    $verification = $stmt->fetch();
    
    if (!$verification) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired verification token']);
        return;
    }
    
    $stmt = $db->prepare("UPDATE users SET is_verified = TRUE WHERE id = ?");
    $stmt->execute([$verification['user_id']]);
    
    $stmt = $db->prepare("DELETE FROM email_verifications WHERE token = ?");
    $stmt->execute([$token]);
    
    echo json_encode(['success' => true, 'message' => 'Email verified successfully']);
}

function handleForgotPassword() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    if (!$security->validateEmail($email)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email address']);
        return;
    }
    
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user) {
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + 3600);
        
        $stmt = $db->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at), created_at = NOW()");
        $stmt->execute([$email, $token, $expires]);
        
        // Send reset email
        sendPasswordResetEmail($email, $token);
        
        echo json_encode(['success' => true, 'message' => 'Password reset link sent to your email']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Email not found']);
    }
}

function handleResetPassword() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $token = isset($_POST['token']) ? $_POST['token'] : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    if (empty($token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid reset token']);
        return;
    }
    
    if (!$security->validatePassword($password)) {
        echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters with uppercase, lowercase, number, and special character']);
        return;
    }
    
    if ($password !== $confirm_password) {
        echo json_encode(['success' => false, 'message' => 'Passwords do not match']);
        return;
    }
    
    $stmt = $db->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW()");
    $stmt->execute([$token]);
    $reset = $stmt->fetch();
    
    if (!$reset) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired reset token']);
        return;
    }
    
    $password_hash = $security->hashPassword($password);
    
    $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
    $stmt->execute([$password_hash, $reset['email']]);
    
    $stmt = $db->prepare("DELETE FROM password_resets WHERE token = ?");
    $stmt->execute([$token]);
    
    echo json_encode(['success' => true, 'message' => 'Password reset successfully']);
}

function handleCheckAuth() {
    if (isset($_SESSION['user_id'])) {
        echo json_encode([
            'success' => true,
            'authenticated' => true,
            'user' => [
                'id' => $_SESSION['user_id'],
                'username' => $_SESSION['username'],
                'full_name' => $_SESSION['full_name'] ?? '',
                'role' => $_SESSION['role'] ?? 'user'
            ]
        ]);
    } else {
        // Check remember me token
        if (isset($_COOKIE['remember_token'])) {
            $token = $_COOKIE['remember_token'];
            global $db;
            
            $stmt = $db->prepare("SELECT user_id FROM sessions WHERE session_token = ? AND expires_at > NOW()");
            $stmt->execute([$token]);
            $session = $stmt->fetch();
            
            if ($session) {
                $_SESSION['user_id'] = $session['user_id'];
                // Get user data
                $stmt = $db->prepare("SELECT username, full_name, role FROM users WHERE id = ?");
                $stmt->execute([$session['user_id']]);
                $user = $stmt->fetch();
                
                if ($user) {
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    
                    echo json_encode([
                        'success' => true,
                        'authenticated' => true,
                        'user' => [
                            'id' => $session['user_id'],
                            'username' => $user['username'],
                            'full_name' => $user['full_name'],
                            'role' => $user['role']
                        ]
                    ]);
                    return;
                }
            }
        }
        
        echo json_encode(['success' => true, 'authenticated' => false]);
    }
}

function getProfilePicture($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT profile_picture FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && $user['profile_picture']) {
        return BASE_URL . 'assets/uploads/profiles/' . $user['profile_picture'];
    }
    return BASE_URL . 'assets/images/default-avatar.png';
}

function sendVerificationEmail($email, $token) {
    // Implement email sending
    // For production, use PHPMailer or similar
}

function sendPasswordResetEmail($email, $token) {
    // Implement email sending
    // For production, use PHPMailer or similar
}
?>