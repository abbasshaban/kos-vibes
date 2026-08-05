<?php
// File: api/notifications.php
// KOS VIBES - Notifications API Endpoints

session_start();
header('Content-Type: application/json');

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../config/security.php';
require_once '../includes/functions.php';

$security = Security::getInstance();
$db = $GLOBALS['db'];

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Please login first']);
    exit;
}

$user_id = $_SESSION['user_id'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {
    case 'get':
        handleGetNotifications();
        break;
        
    case 'count':
        handleGetCount();
        break;
        
    case 'mark_read':
        handleMarkRead();
        break;
        
    case 'mark_all_read':
        handleMarkAllRead();
        break;
        
    case 'delete':
        handleDeleteNotification();
        break;
        
    case 'delete_all':
        handleDeleteAll();
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function handleGetNotifications() {
    global $db, $user_id;
    
    $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
    $limit = 20;
    $offset = ($page - 1) * $limit;
    
    $stmt = $db->prepare("
        SELECT n.*, u.username, u.full_name, u.profile_picture
        FROM notifications n
        LEFT JOIN users u ON n.sender_id = u.id
        WHERE n.user_id = ?
        ORDER BY n.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$user_id, $limit, $offset]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($notifications as &$notification) {
        $notification['avatar'] = $notification['sender_id'] 
            ? getProfilePicture($notification['sender_id']) 
            : BASE_URL . 'assets/images/default-avatar.png';
        $notification['time_ago'] = timeAgo($notification['created_at']);
        $notification['icon'] = getNotificationIcon($notification['type']);
        $notification['color'] = getNotificationColor($notification['type']);
    }
    
    // Check if more exist
    $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total = $stmt->fetchColumn();
    $has_more = ($page * $limit) < $total;
    
    echo json_encode([
        'success' => true,
        'notifications' => $notifications,
        'has_more' => $has_more,
        'unread_count' => getUnreadCount($user_id)
    ]);
}

function handleGetCount() {
    global $db, $user_id;
    
    $count = getUnreadCount($user_id);
    
    echo json_encode([
        'success' => true,
        'count' => $count
    ]);
}

function handleMarkRead() {
    global $db, $user_id, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $notification_id = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;
    
    if ($notification_id) {
        $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE id = ? AND user_id = ?");
        $result = $stmt->execute([$notification_id, $user_id]);
    } else {
        $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = ? AND is_read = FALSE");
        $result = $stmt->execute([$user_id]);
    }
    
    echo json_encode(['success' => $result]);
}

function handleMarkAllRead() {
    global $db, $user_id, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $stmt = $db->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = ? AND is_read = FALSE");
    $result = $stmt->execute([$user_id]);
    
    echo json_encode(['success' => $result]);
}

function handleDeleteNotification() {
    global $db, $user_id, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $notification_id = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;
    
    $stmt = $db->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
    $result = $stmt->execute([$notification_id, $user_id]);
    
    echo json_encode(['success' => $result]);
}

function handleDeleteAll() {
    global $db, $user_id, $security;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        return;
    }
    
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!$security->validateCSRFToken($csrf_token)) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        return;
    }
    
    $stmt = $db->prepare("DELETE FROM notifications WHERE user_id = ?");
    $result = $stmt->execute([$user_id]);
    
    echo json_encode(['success' => $result]);
}

function getUnreadCount($user_id) {
    global $db;
    $stmt = $db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = FALSE");
    $stmt->execute([$user_id]);
    return (int)$stmt->fetchColumn();
}

function getNotificationIcon($type) {
    $icons = [
        'like' => 'fa-heart',
        'comment' => 'fa-comment',
        'reply' => 'fa-reply',
        'friend_request' => 'fa-user-plus',
        'friend_accepted' => 'fa-user-check',
        'message' => 'fa-envelope',
        'mention' => 'fa-at',
        'group_invite' => 'fa-users',
        'marketplace' => 'fa-store',
        'story_view' => 'fa-circle',
        'reel_comment' => 'fa-video',
        'reel_like' => 'fa-heart',
        'post_share' => 'fa-share',
        'system' => 'fa-bell'
    ];
    return $icons[$type] ?? 'fa-bell';
}

function getNotificationColor($type) {
    $colors = [
        'like' => 'danger',
        'comment' => 'info',
        'reply' => 'info',
        'friend_request' => 'primary',
        'friend_accepted' => 'success',
        'message' => 'warning',
        'mention' => 'primary',
        'group_invite' => 'success',
        'marketplace' => 'success',
        'story_view' => 'secondary',
        'reel_comment' => 'danger',
        'reel_like' => 'danger',
        'post_share' => 'info',
        'system' => 'secondary'
    ];
    return $colors[$type] ?? 'secondary';
}
?>