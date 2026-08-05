<?php
// File: includes/functions.php
// KOS VIBES - Common Functions

/**
 * Get user profile picture URL
 */
function getProfilePicture($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT profile_picture FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && $user['profile_picture'] && $user['profile_picture'] !== 'default-avatar.png') {
        return BASE_URL . 'assets/uploads/profiles/' . $user['profile_picture'];
    }
    return BASE_URL . 'assets/images/default-avatar.png';
}

/**
 * Get user cover photo URL
 */
function getCoverPhoto($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT cover_photo FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user && $user['cover_photo'] && $user['cover_photo'] !== 'default-cover.jpg') {
        return BASE_URL . 'assets/uploads/covers/' . $user['cover_photo'];
    }
    return BASE_URL . 'assets/images/default-cover.jpg';
}

/**
 * Check if user is online
 */
function isOnline($last_login) {
    $time = strtotime($last_login);
    return (time() - $time) < 300; // Online if last seen within 5 minutes
}

/**
 * Format time ago
 */
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $diff = time() - $time;
    
    if ($diff < 60) {
        return 'Just now';
    } elseif ($diff < 3600) {
        $minutes = floor($diff / 60);
        return $minutes . 'm ago';
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return $hours . 'h ago';
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return $days . 'd ago';
    } elseif ($diff < 2592000) {
        $weeks = floor($diff / 604800);
        return $weeks . 'w ago';
    } elseif ($diff < 31536000) {
        $months = floor($diff / 2592000);
        return $months . 'mo ago';
    } else {
        $years = floor($diff / 31536000);
        return $years . 'y ago';
    }
}

/**
 * Generate CSRF token
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 */
function validateCSRFToken($token) {
    if (!isset($_SESSION['csrf_token']) || $_SESSION['csrf_token'] !== $token) {
        return false;
    }
    return true;
}

/**
 * Sanitize input
 */
function sanitizeInput($input) {
    if (is_array($input)) {
        return array_map('sanitizeInput', $input);
    }
    return htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Escape HTML
 */
function escapeHtml($str) {
    return htmlspecialchars($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Truncate text
 */
function truncateText($text, $length = 100, $suffix = '...') {
    if (strlen($text) <= $length) {
        return $text;
    }
    return substr($text, 0, $length) . $suffix;
}

/**
 * Generate random string
 */
function generateRandomString($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

/**
 * Get user by ID
 */
function getUserById($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Get user by username
 */
function getUserByUsername($username) {
    global $db;
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Check if user is friend
 */
function isFriend($user_id, $friend_id) {
    global $db;
    $stmt = $db->prepare("
        SELECT id FROM friends 
        WHERE ((user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)) 
        AND status = 'accepted'
    ");
    $stmt->execute([$user_id, $friend_id, $friend_id, $user_id]);
    return $stmt->fetch() !== false;
}

/**
 * Check if friend request exists
 */
function hasFriendRequest($user_id, $friend_id) {
    global $db;
    $stmt = $db->prepare("
        SELECT id FROM friends 
        WHERE user_id = ? AND friend_id = ? AND status = 'pending'
    ");
    $stmt->execute([$user_id, $friend_id]);
    return $stmt->fetch() !== false;
}

/**
 * Get friend count
 */
function getFriendCount($user_id) {
    global $db;
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM friends 
        WHERE (user_id = ? OR friend_id = ?) AND status = 'accepted'
    ");
    $stmt->execute([$user_id, $user_id]);
    return (int)$stmt->fetchColumn();
}

/**
 * Get follower count
 */
function getFollowerCount($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT COUNT(*) FROM followers WHERE following_id = ?");
    $stmt->execute([$user_id]);
    return (int)$stmt->fetchColumn();
}

/**
 * Get following count
 */
function getFollowingCount($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT COUNT(*) FROM followers WHERE follower_id = ?");
    $stmt->execute([$user_id]);
    return (int)$stmt->fetchColumn();
}

/**
 * Create notification
 */
function createNotification($user_id, $type, $message, $link = '', $sender_id = null) {
    global $db;
    $stmt = $db->prepare("
        INSERT INTO notifications (user_id, type, message, link, sender_id) 
        VALUES (?, ?, ?, ?, ?)
    ");
    return $stmt->execute([$user_id, $type, $message, $link, $sender_id]);
}

/**
 * Get unread notification count
 */
function getUnreadNotificationCount($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = FALSE");
    $stmt->execute([$user_id]);
    return (int)$stmt->fetchColumn();
}

/**
 * Format file size
 */
function formatFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } else {
        return $bytes . ' bytes';
    }
}

/**
 * Get user IP address
 */
function getClientIP() {
    $ipaddress = '';
    if (isset($_SERVER['HTTP_CLIENT_IP']))
        $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
    else if(isset($_SERVER['HTTP_X_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_X_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
    else if(isset($_SERVER['HTTP_FORWARDED_FOR']))
        $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
    else if(isset($_SERVER['HTTP_FORWARDED']))
        $ipaddress = $_SERVER['HTTP_FORWARDED'];
    else if(isset($_SERVER['REMOTE_ADDR']))
        $ipaddress = $_SERVER['REMOTE_ADDR'];
    else
        $ipaddress = 'UNKNOWN';
    return $ipaddress;
}

/**
 * Create slug from string
 */
function createSlug($string) {
    $string = strtolower($string);
    $string = preg_replace('/[^a-z0-9-]/', '-', $string);
    $string = preg_replace('/-+/', '-', $string);
    return trim($string, '-');
}

/**
 * Validate email
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number
 */
function isValidPhone($phone) {
    return preg_match('/^[\+\d\s\-\(\)]{10,20}$/', $phone);
}

/**
 * Validate username
 */
function isValidUsername($username) {
    return preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username);
}

/**
 * Validate password strength
 */
function isStrongPassword($password) {
    if (strlen($password) < 8) return false;
    if (!preg_match('/[A-Z]/', $password)) return false;
    if (!preg_match('/[a-z]/', $password)) return false;
    if (!preg_match('/[0-9]/', $password)) return false;
    if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) return false;
    return true;
}

/**
 * Get file extension
 */
function getFileExtension($filename) {
    return strtolower(pathinfo($filename, PATHINFO_EXTENSION));
}

/**
 * Check if file is image
 */
function isImageFile($filename) {
    $extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
    return in_array(getFileExtension($filename), $extensions);
}

/**
 * Check if file is video
 */
function isVideoFile($filename) {
    $extensions = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'wmv', 'flv'];
    return in_array(getFileExtension($filename), $extensions);
}

/**
 * Generate unique filename
 */
function generateUniqueFilename($original_filename) {
    $ext = getFileExtension($original_filename);
    return time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
}

/**
 * Get site settings
 */
function getSetting($key, $default = null) {
    global $db;
    $stmt = $db->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ? $result['setting_value'] : $default;
}

/**
 * Update site setting
 */
function updateSetting($key, $value) {
    global $db;
    $stmt = $db->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    return $stmt->execute([$key, $value, $value]);
}

/**
 * Log activity
 */
function logActivity($user_id, $action, $details = null) {
    global $db;
    $ip = getClientIP();
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $stmt = $db->prepare("
        INSERT INTO activity_logs (user_id, action, details, ip_address, user_agent) 
        VALUES (?, ?, ?, ?, ?)
    ");
    return $stmt->execute([$user_id, $action, json_encode($details), $ip, $user_agent]);
}

/**
 * Send email using PHPMailer
 */
function sendEmail($to, $subject, $body, $from = null) {
    // This is a placeholder - implement with PHPMailer or similar
    // For production, use a proper email library
    return true;
}

/**
 * Get user notifications
 */
function getUserNotifications($user_id, $limit = 10, $offset = 0) {
    global $db;
    $stmt = $db->prepare("
        SELECT * FROM notifications 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$user_id, $limit, $offset]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Mark notification as read
 */
function markNotificationRead($notification_id, $user_id) {
    global $db;
    $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE id = ? AND user_id = ?");
    return $stmt->execute([$notification_id, $user_id]);
}

/**
 * Mark all notifications as read
 */
function markAllNotificationsRead($user_id) {
    global $db;
    $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = ? AND is_read = FALSE");
    return $stmt->execute([$user_id]);
}

/**
 * Delete notification
 */
function deleteNotification($notification_id, $user_id) {
    global $db;
    $stmt = $db->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
    return $stmt->execute([$notification_id, $user_id]);
}
?>