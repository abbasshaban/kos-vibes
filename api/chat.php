<?php
// File: api/chat.php
// KOS VIBES - Chat API Endpoints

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
    case 'get_conversations':
        handleGetConversations();
        break;
        
    case 'get_user':
        handleGetUser();
        break;
        
    case 'get_messages':
        handleGetMessages();
        break;
        
    case 'send':
        handleSendMessage();
        break;
        
    case 'send_file':
        handleSendFile();
        break;
        
    case 'send_audio':
        handleSendAudio();
        break;
        
    case 'mark_read':
        handleMarkRead();
        break;
        
    case 'typing':
        handleTyping();
        break;
        
    case 'delete_message':
        handleDeleteMessage();
        break;
        
    case 'react':
        handleReact();
        break;
        
    case 'poll':
        handlePoll();
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function handleGetConversations() {
    global $db, $user_id;
    
    $stmt = $db->prepare("
        SELECT 
            CASE 
                WHEN m.sender_id = ? THEN m.receiver_id
                ELSE m.sender_id
            END as user_id,
            u.username,
            u.full_name,
            u.profile_picture,
            u.is_online,
            u.last_login,
            MAX(m.created_at) as last_message_time,
            (
                SELECT content FROM messages 
                WHERE (sender_id = ? AND receiver_id = user_id) 
                   OR (sender_id = user_id AND receiver_id = ?)
                ORDER BY created_at DESC 
                LIMIT 1
            ) as last_message,
            (
                SELECT COUNT(*) FROM messages 
                WHERE sender_id = user_id AND receiver_id = ? AND is_read = FALSE
            ) as unread_count
        FROM messages m
        INNER JOIN users u ON (m.sender_id = u.id OR m.receiver_id = u.id)
        WHERE (m.sender_id = ? OR m.receiver_id = ?)
            AND u.id != ?
            AND m.is_deleted_for_sender = FALSE
            AND m.is_deleted_for_receiver = FALSE
        GROUP BY user_id
        ORDER BY last_message_time DESC
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id]);
    $conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($conversations as &$conv) {
        $conv['avatar'] = getProfilePicture($conv['user_id']);
        $conv['is_online'] = isOnline($conv['last_login']);
        $conv['time_ago'] = timeAgo($conv['last_message_time']);
    }
    
    echo json_encode([
        'success' => true,
        'conversations' => $conversations
    ]);
}

function handleGetUser() {
    global $db;
    
    $target_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    
    $stmt = $db->prepare("SELECT id, username, full_name, profile_picture, is_online, last_login FROM users WHERE id = ?");
    $stmt->execute([$target_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        $user['avatar'] = getProfilePicture($user['id']);
        $user['is_online'] = isOnline($user['last_login']);
        echo json_encode(['success' => true, 'user' => $user]);
    } else {
        echo json_encode(['success' => false, 'message' => 'User not found']);
    }
}

function handleGetMessages() {
    global $db, $user_id;
    
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
    $limit = 20;
    $offset = ($page - 1) * $limit;
    
    if ($type === 'user') {
        // Mark messages as read
        $stmt = $db->prepare("
            UPDATE messages 
            SET is_read = TRUE 
            WHERE sender_id = ? AND receiver_id = ? AND is_read = FALSE
        ");
        $stmt->execute([$id, $user_id]);
        
        // Get messages
        $stmt = $db->prepare("
            SELECT m.*, u.username, u.full_name, u.profile_picture
            FROM messages m
            INNER JOIN users u ON m.sender_id = u.id
            WHERE (m.sender_id = ? AND m.receiver_id = ?)
               OR (m.sender_id = ? AND m.receiver_id = ?)
               AND m.is_deleted_for_sender = FALSE
               AND m.is_deleted_for_receiver = FALSE
            ORDER BY m.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$user_id, $id, $id, $user_id, $limit, $offset]);
    } else {
        // Group messages
        $stmt = $db->prepare("
            SELECT gm.*, u.username, u.full_name, u.profile_picture
            FROM group_messages gm
            INNER JOIN users u ON gm.sender_id = u.id
            WHERE gm.group_id = ? AND gm.is_deleted = FALSE
            ORDER BY gm.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$id, $limit, $offset]);
    }
    
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $messages = array_reverse($messages);
    
    foreach ($messages as &$msg) {
        $msg['avatar'] = getProfilePicture($msg['sender_id']);
        $msg['time'] = date('h:i A', strtotime($msg['created_at']));
        $msg['is_mine'] = $msg['sender_id'] == $user_id;
        
        if ($msg['message_type'] !== 'text' && isset($msg['file_path'])) {
            $msg['file_url'] = BASE_URL . 'assets/uploads/' . $msg['file_path'];
        }
        
        // Get reactions
        if (isset($msg['id'])) {
            $stmt = $db->prepare("SELECT reaction FROM message_reactions WHERE message_id = ?");
            $stmt->execute([$msg['id']]);
            $reactions = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $msg['reactions'] = array_count_values($reactions);
        }
    }
    
    // Check if more messages exist
    if ($type === 'user') {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM messages 
            WHERE (sender_id = ? AND receiver_id = ?)
               OR (sender_id = ? AND receiver_id = ?)
        ");
        $stmt->execute([$user_id, $id, $id, $user_id]);
    } else {
        $stmt = $db->prepare("SELECT COUNT(*) FROM group_messages WHERE group_id = ?");
        $stmt->execute([$id]);
    }
    $total = $stmt->fetchColumn();
    $has_more = ($page * $limit) < $total;
    
    echo json_encode([
        'success' => true,
        'messages' => $messages,
        'has_more' => $has_more
    ]);
}

function handleSendMessage() {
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
    
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $content = isset($_POST['content']) ? trim($_POST['content']) : '';
    
    if (empty($content)) {
        echo json_encode(['success' => false, 'message' => 'Message cannot be empty']);
        return;
    }
    
    if ($type === 'user') {
        // Check if user exists
        $stmt = $db->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'User not found']);
            return;
        }
        
        $stmt = $db->prepare("
            INSERT INTO messages (sender_id, receiver_id, content, message_type, is_delivered) 
            VALUES (?, ?, ?, 'text', TRUE)
        ");
        $result = $stmt->execute([$user_id, $id, $content]);
        $message_id = $db->lastInsertId();
        
        // Create notification
        $stmt = $db->prepare("
            INSERT INTO notifications (user_id, type, message, link, sender_id) 
            VALUES (?, 'message', ?, ?, ?)
        ");
        $stmt->execute([
            $id,
            $content,
            BASE_URL . 'messages?user=' . $user_id,
            $user_id
        ]);
        
    } else {
        // Group message
        // Check if user is member
        $stmt = $db->prepare("
            SELECT id FROM group_members 
            WHERE group_id = ? AND user_id = ? AND status = 'active'
        ");
        $stmt->execute([$id, $user_id]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'You are not a member of this group']);
            return;
        }
        
        $stmt = $db->prepare("
            INSERT INTO group_messages (group_id, sender_id, content, message_type) 
            VALUES (?, ?, ?, 'text')
        ");
        $result = $stmt->execute([$id, $user_id, $content]);
        $message_id = $db->lastInsertId();
        
        // Notify group members
        $stmt = $db->prepare("
            SELECT user_id FROM group_members 
            WHERE group_id = ? AND user_id != ? AND status = 'active'
        ");
        $stmt->execute([$id, $user_id]);
        $members = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($members as $member_id) {
            $stmt = $db->prepare("
                INSERT INTO notifications (user_id, type, message, link, sender_id) 
                VALUES (?, 'message', ?, ?, ?)
            ");
            $stmt->execute([
                $member_id,
                'New message in group',
                BASE_URL . 'groups/' . $id,
                $user_id
            ]);
        }
    }
    
    if ($result) {
        // Get the inserted message
        if ($type === 'user') {
            $stmt = $db->prepare("
                SELECT m.*, u.username, u.full_name, u.profile_picture
                FROM messages m
                INNER JOIN users u ON m.sender_id = u.id
                WHERE m.id = ?
            ");
        } else {
            $stmt = $db->prepare("
                SELECT gm.*, u.username, u.full_name, u.profile_picture
                FROM group_messages gm
                INNER JOIN users u ON gm.sender_id = u.id
                WHERE gm.id = ?
            ");
        }
        $stmt->execute([$message_id]);
        $message = $stmt->fetch(PDO::FETCH_ASSOC);
        $message['avatar'] = getProfilePicture($message['sender_id']);
        $message['time'] = date('h:i A', strtotime($message['created_at']));
        $message['is_mine'] = true;
        
        echo json_encode([
            'success' => true,
            'message' => $message
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to send message']);
    }
}

function handleSendFile() {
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
    
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== 0) {
        echo json_encode(['success' => false, 'message' => 'No file uploaded']);
        return;
    }
    
    // Validate file
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm', 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    if (!in_array($_FILES['file']['type'], $allowed_types)) {
        echo json_encode(['success' => false, 'message' => 'File type not allowed']);
        return;
    }
    
    if ($_FILES['file']['size'] > 25 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'File too large (max 25MB)']);
        return;
    }
    
    $upload_dir = MESSAGES_PATH;
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['file']['name']);
    $file_path = 'messages/' . $file_name;
    
    if (!move_uploaded_file($_FILES['file']['tmp_name'], $upload_dir . $file_name)) {
        echo json_encode(['success' => false, 'message' => 'Failed to upload file']);
        return;
    }
    
    // Determine message type
    $message_type = 'file';
    if (strpos($_FILES['file']['type'], 'image/') === 0) {
        $message_type = 'image';
    } elseif (strpos($_FILES['file']['type'], 'video/') === 0) {
        $message_type = 'video';
    } elseif (strpos($_FILES['file']['type'], 'audio/') === 0) {
        $message_type = 'audio';
    }
    
    if ($type === 'user') {
        $stmt = $db->prepare("
            INSERT INTO messages (sender_id, receiver_id, content, message_type, file_path, is_delivered) 
            VALUES (?, ?, ?, ?, ?, TRUE)
        ");
        $result = $stmt->execute([$user_id, $id, $_FILES['file']['name'], $message_type, $file_path]);
        $message_id = $db->lastInsertId();
    } else {
        $stmt = $db->prepare("
            INSERT INTO group_messages (group_id, sender_id, content, message_type, file_path) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $result = $stmt->execute([$id, $user_id, $_FILES['file']['name'], $message_type, $file_path]);
        $message_id = $db->lastInsertId();
    }
    
    if ($result) {
        // Get the inserted message
        if ($type === 'user') {
            $stmt = $db->prepare("
                SELECT m.*, u.username, u.full_name, u.profile_picture
                FROM messages m
                INNER JOIN users u ON m.sender_id = u.id
                WHERE m.id = ?
            ");
        } else {
            $stmt = $db->prepare("
                SELECT gm.*, u.username, u.full_name, u.profile_picture
                FROM group_messages gm
                INNER JOIN users u ON gm.sender_id = u.id
                WHERE gm.id = ?
            ");
        }
        $stmt->execute([$message_id]);
        $message = $stmt->fetch(PDO::FETCH_ASSOC);
        $message['avatar'] = getProfilePicture($message['sender_id']);
        $message['time'] = date('h:i A', strtotime($message['created_at']));
        $message['is_mine'] = true;
        $message['file_url'] = BASE_URL . 'assets/uploads/' . $file_path;
        
        echo json_encode([
            'success' => true,
            'message' => $message
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to send file']);
    }
}

function handleSendAudio() {
    // Similar to handleSendFile but specifically for audio
    // Implement audio recording upload
}

function handleMarkRead() {
    global $db, $user_id;
    
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    
    if ($type === 'user') {
        $stmt = $db->prepare("
            UPDATE messages 
            SET is_read = TRUE 
            WHERE sender_id = ? AND receiver_id = ? AND is_read = FALSE
        ");
        $result = $stmt->execute([$id, $user_id]);
    } else {
        $stmt = $db->prepare("
            UPDATE group_members 
            SET last_read = NOW() 
            WHERE group_id = ? AND user_id = ?
        ");
        $result = $stmt->execute([$id, $user_id]);
    }
    
    echo json_encode(['success' => $result]);
}

function handleTyping() {
    global $db, $user_id;
    
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $is_typing = isset($_POST['typing']) ? (bool)$_POST['typing'] : false;
    
    // Store typing status (could use Redis/memcached for production)
    // For now, we'll just acknowledge
    echo json_encode(['success' => true]);
}

function handleDeleteMessage() {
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
    
    $message_id = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
    $scope = isset($_POST['scope']) ? $_POST['scope'] : 'me';
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    
    if ($type === 'user') {
        $stmt = $db->prepare("SELECT sender_id, receiver_id FROM messages WHERE id = ?");
        $stmt->execute([$message_id]);
        $message = $stmt->fetch();
        
        if (!$message) {
            echo json_encode(['success' => false, 'message' => 'Message not found']);
            return;
        }
        
        if ($scope === 'me') {
            if ($message['sender_id'] == $user_id) {
                $stmt = $db->prepare("UPDATE messages SET is_deleted_for_sender = TRUE WHERE id = ?");
            } else {
                $stmt = $db->prepare("UPDATE messages SET is_deleted_for_receiver = TRUE WHERE id = ?");
            }
            $result = $stmt->execute([$message_id]);
        } else {
            // Delete for everyone (only sender can do this)
            if ($message['sender_id'] != $user_id) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                return;
            }
            $stmt = $db->prepare("DELETE FROM messages WHERE id = ?");
            $result = $stmt->execute([$message_id]);
        }
    } else {
        // Group message
        $stmt = $db->prepare("SELECT sender_id FROM group_messages WHERE id = ?");
        $stmt->execute([$message_id]);
        $message = $stmt->fetch();
        
        if (!$message) {
            echo json_encode(['success' => false, 'message' => 'Message not found']);
            return;
        }
        
        if ($message['sender_id'] != $user_id) {
            // Check if user is admin
            $stmt = $db->prepare("
                SELECT role FROM group_members 
                WHERE group_id = (SELECT group_id FROM group_messages WHERE id = ?) 
                AND user_id = ? AND status = 'active'
            ");
            $stmt->execute([$message_id, $user_id]);
            $role = $stmt->fetchColumn();
            
            if (!in_array($role, ['admin', 'moderator'])) {
                echo json_encode(['success' => false, 'message' => 'Unauthorized']);
                return;
            }
        }
        
        $stmt = $db->prepare("UPDATE group_messages SET is_deleted = TRUE WHERE id = ?");
        $result = $stmt->execute([$message_id]);
    }
    
    echo json_encode(['success' => $result]);
}

function handleReact() {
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
    
    $message_id = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
    $emoji = isset($_POST['emoji']) ? $_POST['emoji'] : '';
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    
    // Check if already reacted
    $stmt = $db->prepare("SELECT id FROM message_reactions WHERE message_id = ? AND user_id = ? AND reaction = ?");
    $stmt->execute([$message_id, $user_id, $emoji]);
    if ($stmt->fetch()) {
        // Remove reaction
        $stmt = $db->prepare("DELETE FROM message_reactions WHERE message_id = ? AND user_id = ? AND reaction = ?");
        $result = $stmt->execute([$message_id, $user_id, $emoji]);
        echo json_encode(['success' => $result, 'action' => 'removed']);
        return;
    }
    
    // Add reaction
    $stmt = $db->prepare("INSERT INTO message_reactions (message_id, user_id, reaction, type) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$message_id, $user_id, $emoji, $type]);
    
    echo json_encode(['success' => $result, 'action' => 'added']);
}

function handlePoll() {
    global $db, $user_id;
    
    // Check for new messages (polling fallback)
    $type = isset($_POST['type']) ? $_POST['type'] : 'user';
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $last_id = isset($_POST['last_id']) ? (int)$_POST['last_id'] : 0;
    
    if ($type === 'user') {
        $stmt = $db->prepare("
            SELECT m.*, u.username, u.full_name, u.profile_picture
            FROM messages m
            INNER JOIN users u ON m.sender_id = u.id
            WHERE (m.sender_id = ? AND m.receiver_id = ?)
               OR (m.sender_id = ? AND m.receiver_id = ?)
               AND m.id > ?
               AND m.is_deleted_for_sender = FALSE
               AND m.is_deleted_for_receiver = FALSE
            ORDER BY m.created_at ASC
        ");
        $stmt->execute([$id, $user_id, $user_id, $id, $last_id]);
    } else {
        $stmt = $db->prepare("
            SELECT gm.*, u.username, u.full_name, u.profile_picture
            FROM group_messages gm
            INNER JOIN users u ON gm.sender_id = u.id
            WHERE gm.group_id = ? AND gm.id > ? AND gm.is_deleted = FALSE
            ORDER BY gm.created_at ASC
        ");
        $stmt->execute([$id, $last_id]);
    }
    
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($messages as &$msg) {
        $msg['avatar'] = getProfilePicture($msg['sender_id']);
        $msg['time'] = date('h:i A', strtotime($msg['created_at']));
        $msg['is_mine'] = $msg['sender_id'] == $user_id;
    }
    
    echo json_encode([
        'success' => true,
        'messages' => $messages
    ]);
}
?>