<?php
// File: api/admin.php
// KOS VIBES - Admin API Endpoints

session_start();
header('Content-Type: application/json');

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../config/security.php';
require_once '../includes/functions.php';

$security = Security::getInstance();
$db = $GLOBALS['db'];

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {
    case 'stats':
        handleGetStats();
        break;
        
    case 'get_user':
        handleGetUser();
        break;
        
    case 'update_user':
        handleUpdateUser();
        break;
        
    case 'add_user':
        handleAddUser();
        break;
        
    case 'delete_user':
        handleDeleteUser();
        break;
        
    case 'suspend_user':
        handleSuspendUser();
        break;
        
    case 'unsuspend_user':
        handleUnsuspendUser();
        break;
        
    case 'get_posts':
        handleGetPosts();
        break;
        
    case 'delete_post':
        handleDeletePost();
        break;
        
    case 'get_reports':
        handleGetReports();
        break;
        
    case 'resolve_report':
        handleResolveReport();
        break;
        
    case 'dismiss_report':
        handleDismissReport();
        break;
        
    case 'backup':
        handleBackup();
        break;
        
    case 'restore':
        handleRestore();
        break;
        
    case 'settings':
        handleSettings();
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function handleGetStats() {
    global $db;
    
    $stats = [];
    
    // Total users
    $stmt = $db->query("SELECT COUNT(*) FROM users");
    $stats['total_users'] = (int)$stmt->fetchColumn();
    
    // Active users
    $stmt = $db->query("SELECT COUNT(*) FROM users WHERE last_login > DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $stats['active_users'] = (int)$stmt->fetchColumn();
    
    // Total posts
    $stmt = $db->query("SELECT COUNT(*) FROM posts");
    $stats['total_posts'] = (int)$stmt->fetchColumn();
    
    // Total comments
    $stmt = $db->query("SELECT COUNT(*) FROM comments");
    $stats['total_comments'] = (int)$stmt->fetchColumn();
    
    // Total products
    $stmt = $db->query("SELECT COUNT(*) FROM products");
    $stats['total_products'] = (int)$stmt->fetchColumn();
    
    // Total groups
    $stmt = $db->query("SELECT COUNT(*) FROM `groups`");
    $stats['total_groups'] = (int)$stmt->fetchColumn();
    
    // Pending reports
    $stmt = $db->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
    $stats['pending_reports'] = (int)$stmt->fetchColumn();
    
    // New users this week
    $stmt = $db->query("SELECT COUNT(*) FROM users WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $stats['new_users'] = (int)$stmt->fetchColumn();
    
    // Total messages
    $stmt = $db->query("SELECT COUNT(*) FROM messages");
    $stats['total_messages'] = (int)$stmt->fetchColumn();
    
    // Pending friend requests
    $stmt = $db->query("SELECT COUNT(*) FROM friends WHERE status = 'pending'");
    $stats['pending_requests'] = (int)$stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'stats' => $stats
    ]);
}

function handleGetUser() {
    global $db;
    
    $user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        $user['avatar'] = getProfilePicture($user['id']);
        unset($user['password_hash']);
        echo json_encode(['success' => true, 'user' => $user]);
    } else {
        echo json_encode(['success' => false, 'message' => 'User not found']);
    }
}

function handleUpdateUser() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $role = isset($_POST['role']) ? $_POST['role'] : 'user';
    $status = isset($_POST['status']) ? $_POST['status'] : 'active';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    
    // Validate inputs
    if (empty($full_name) || empty($email) || empty($username)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        return;
    }
    
    // Check if email exists (excluding current user)
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
    $stmt->execute([$email, $user_id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Email already in use']);
        return;
    }
    
    // Check if username exists (excluding current user)
    $stmt = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $stmt->execute([$username, $user_id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Username already in use']);
        return;
    }
    
    // Build update query
    $updates = [
        'full_name = ?',
        'email = ?',
        'username = ?',
        'role = ?',
        'is_active = ?',
        'is_suspended = ?'
    ];
    $params = [$full_name, $email, $username, $role, $status === 'active' ? 1 : 0, $status === 'suspended' ? 1 : 0];
    
    if (!empty($password)) {
        $updates[] = 'password_hash = ?';
        $params[] = $security->hashPassword($password);
    }
    
    $params[] = $user_id;
    $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
    $stmt = $db->prepare($sql);
    $result = $stmt->execute($params);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'User updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update user']);
    }
}

function handleAddUser() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $full_name = isset($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $role = isset($_POST['role']) ? $_POST['role'] : 'user';
    
    // Validate inputs
    if (empty($full_name) || empty($email) || empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        return;
    }
    
    // Check if email exists
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Email already in use']);
        return;
    }
    
    // Check if username exists
    $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Username already in use']);
        return;
    }
    
    // Validate password
    if (!$security->validatePassword($password)) {
        echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters with uppercase, lowercase, number, and special character']);
        return;
    }
    
    $password_hash = $security->hashPassword($password);
    
    $stmt = $db->prepare("
        INSERT INTO users (username, email, password_hash, full_name, role, is_verified, is_active) 
        VALUES (?, ?, ?, ?, ?, TRUE, TRUE)
    ");
    $result = $stmt->execute([$username, $email, $password_hash, $full_name, $role]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'User added successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to add user']);
    }
}

function handleDeleteUser() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    
    // Prevent deleting self
    if ($user_id == $_SESSION['user_id']) {
        echo json_encode(['success' => false, 'message' => 'Cannot delete yourself']);
        return;
    }
    
    // Delete user's files
    $stmt = $db->prepare("SELECT profile_picture, cover_photo FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
    
    if ($user) {
        if ($user['profile_picture'] && $user['profile_picture'] !== 'default-avatar.png') {
            $file = UPLOADS_PATH . 'profiles/' . $user['profile_picture'];
            if (file_exists($file)) unlink($file);
        }
        if ($user['cover_photo'] && $user['cover_photo'] !== 'default-cover.jpg') {
            $file = UPLOADS_PATH . 'covers/' . $user['cover_photo'];
            if (file_exists($file)) unlink($file);
        }
    }
    
    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
    $result = $stmt->execute([$user_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'User deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete user']);
    }
}

function handleSuspendUser() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    
    // Prevent suspending self
    if ($user_id == $_SESSION['user_id']) {
        echo json_encode(['success' => false, 'message' => 'Cannot suspend yourself']);
        return;
    }
    
    $stmt = $db->prepare("UPDATE users SET is_suspended = TRUE, is_active = FALSE WHERE id = ?");
    $result = $stmt->execute([$user_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'User suspended successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to suspend user']);
    }
}

function handleUnsuspendUser() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    
    $stmt = $db->prepare("UPDATE users SET is_suspended = FALSE, is_active = TRUE WHERE id = ?");
    $result = $stmt->execute([$user_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'User unsuspended successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to unsuspend user']);
    }
}

function handleGetPosts() {
    global $db;
    
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 20;
    $offset = ($page - 1) * $limit;
    
    $stmt = $db->prepare("
        SELECT p.*, u.username, u.full_name, u.profile_picture,
               (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comment_count,
               (SELECT COUNT(*) FROM reactions WHERE post_id = p.id) as reaction_count
        FROM posts p
        INNER JOIN users u ON p.user_id = u.id
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$limit, $offset]);
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($posts as &$post) {
        $post['avatar'] = getProfilePicture($post['user_id']);
        $post['time_ago'] = timeAgo($post['created_at']);
    }
    
    $stmt = $db->query("SELECT COUNT(*) FROM posts");
    $total = $stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'posts' => $posts,
        'total' => (int)$total,
        'page' => $page,
        'has_more' => ($page * $limit) < $total
    ]);
}

function handleDeletePost() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    
    // Get media files to delete
    $stmt = $db->prepare("SELECT file_path FROM post_media WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $media = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($media as $file) {
        $full_path = UPLOADS_PATH . $file;
        if (file_exists($full_path)) unlink($full_path);
    }
    
    $stmt = $db->prepare("DELETE FROM posts WHERE id = ?");
    $result = $stmt->execute([$post_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Post deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete post']);
    }
}

function handleGetReports() {
    global $db;
    
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 20;
    $offset = ($page - 1) * $limit;
    
    $stmt = $db->prepare("
        SELECT r.*, 
               reporter.username as reporter_username, reporter.full_name as reporter_name,
               reported.username as reported_username, reported.full_name as reported_name
        FROM reports r
        LEFT JOIN users reporter ON r.reporter_id = reporter.id
        LEFT JOIN users reported ON r.user_id = reported.id
        ORDER BY r.status = 'pending' DESC, r.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$limit, $offset]);
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($reports as &$report) {
        $report['time_ago'] = timeAgo($report['created_at']);
    }
    
    $stmt = $db->query("SELECT COUNT(*) FROM reports");
    $total = $stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'reports' => $reports,
        'total' => (int)$total,
        'page' => $page
    ]);
}

function handleResolveReport() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $report_id = isset($_POST['report_id']) ? (int)$_POST['report_id'] : 0;
    
    $stmt = $db->prepare("UPDATE reports SET status = 'resolved', resolved_at = NOW() WHERE id = ?");
    $result = $stmt->execute([$report_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Report resolved']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to resolve report']);
    }
}

function handleDismissReport() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $report_id = isset($_POST['report_id']) ? (int)$_POST['report_id'] : 0;
    
    $stmt = $db->prepare("UPDATE reports SET status = 'dismissed', resolved_at = NOW() WHERE id = ?");
    $result = $stmt->execute([$report_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Report dismissed']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to dismiss report']);
    }
}

function handleBackup() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    // Create backup directory
    $backup_dir = ROOT_PATH . 'backups/';
    if (!file_exists($backup_dir)) {
        mkdir($backup_dir, 0777, true);
    }
    
    $filename = 'kos_vibes_backup_' . date('Y-m-d_H-i-s') . '.sql';
    $filepath = $backup_dir . $filename;
    
    // Get database credentials
    $db_config = require_once '../config/database.php';
    
    // Use mysqldump if available
    $command = sprintf(
        'mysqldump --host=%s --user=%s --password=%s %s > %s',
        escapeshellarg($db_config['host']),
        escapeshellarg($db_config['username']),
        escapeshellarg($db_config['password']),
        escapeshellarg($db_config['database']),
        escapeshellarg($filepath)
    );
    
    exec($command, $output, $return_code);
    
    if ($return_code === 0) {
        // Compress backup
        if (function_exists('gzopen')) {
            $gz_file = $filepath . '.gz';
            $fp = gzopen($gz_file, 'w9');
            gzwrite($fp, file_get_contents($filepath));
            gzclose($fp);
            unlink($filepath);
            $filepath = $gz_file;
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Backup created successfully',
            'file' => $filename . (function_exists('gzopen') ? '.gz' : '')
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Backup failed']);
    }
}

function handleRestore() {
    // Implement restore functionality
    echo json_encode(['success' => false, 'message' => 'Restore functionality coming soon']);
}

function handleSettings() {
    global $db, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $settings = isset($_POST['settings']) ? $_POST['settings'] : [];
    
    foreach ($settings as $key => $value) {
        $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$key, $value, $value]);
    }
    
    echo json_encode(['success' => true, 'message' => 'Settings updated']);
}