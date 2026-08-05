<?php
// File: controllers/ChatController.php

class ChatController {
    private $db;
    private $user;
    private $security;
    
    public function __construct($db, $user) {
        $this->db = $db;
        $this->user = $user;
        $this->security = Security::getInstance();
    }
    
    public function index() {
        require_once 'views/messages/index.php';
    }
    
    public function getConversations() {
        $stmt = $this->db->prepare("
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
                    WHERE (sender_id = ? AND receiver_id = user_id) OR (sender_id = user_id AND receiver_id = ?)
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
            GROUP BY user_id
            ORDER BY last_message_time DESC
        ");
        $stmt->execute([$this->user['id'], $this->user['id'], $this->user['id'], $this->user['id'], $this->user['id'], $this->user['id']]);
        $conversations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($conversations as &$conv) {
            $conv['avatar'] = getProfilePicture($conv['user_id']);
            $conv['is_online'] = $this->isOnline($conv['last_login']);
            $conv['time_ago'] = $this->timeAgo($conv['last_message_time']);
        }
        
        return json_encode([
            'success' => true,
            'conversations' => $conversations
        ]);
    }
    
    public function getMessages() {
        $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
        $limit = 20;
        $offset = ($page - 1) * $limit;
        
        // Mark messages as read
        $stmt = $this->db->prepare("
            UPDATE messages 
            SET is_read = TRUE 
            WHERE sender_id = ? AND receiver_id = ? AND is_read = FALSE
        ");
        $stmt->execute([$user_id, $this->user['id']]);
        
        // Get messages
        $stmt = $this->db->prepare("
            SELECT m.*, u.username, u.full_name, u.profile_picture
            FROM messages m
            INNER JOIN users u ON m.sender_id = u.id
            WHERE (m.sender_id = ? AND m.receiver_id = ?)
               OR (m.sender_id = ? AND m.receiver_id = ?)
            ORDER BY m.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$this->user['id'], $user_id, $user_id, $this->user['id'], $limit, $offset]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Reverse to show in chronological order
        $messages = array_reverse($messages);
        
        foreach ($messages as &$msg) {
            $msg['avatar'] = getProfilePicture($msg['sender_id']);
            $msg['time'] = date('h:i A', strtotime($msg['created_at']));
            $msg['is_mine'] = $msg['sender_id'] == $this->user['id'];
            
            if ($msg['message_type'] !== 'text') {
                $msg['file_url'] = BASE_URL . 'assets/uploads/messages/' . $msg['file_path'];
            }
        }
        
        // Check if there are more messages
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM messages 
            WHERE (sender_id = ? AND receiver_id = ?)
               OR (sender_id = ? AND receiver_id = ?)
        ");
        $stmt->execute([$this->user['id'], $user_id, $user_id, $this->user['id']]);
        $total = $stmt->fetchColumn();
        $has_more = ($page * $limit) < $total;
        
        return json_encode([
            'success' => true,
            'messages' => $messages,
            'has_more' => $has_more
        ]);
    }
    
    public function sendMessage() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $receiver_id = isset($_POST['receiver_id']) ? (int)$_POST['receiver_id'] : 0;
        $content = isset($_POST['content']) ? trim($_POST['content']) : '';
        $message_type = 'text';
        
        // Check if receiver exists
        $stmt = $this->db->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$receiver_id]);
        if (!$stmt->fetch()) {
            return json_encode(['success' => false, 'message' => 'User not found']);
        }
        
        // Check if file is uploaded
        $file_path = null;
        if (isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
            $upload_dir = MESSAGES_PATH;
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['file']['name']);
            $file_path = 'messages/' . $file_name;
            
            if (move_uploaded_file($_FILES['file']['tmp_name'], $upload_dir . $file_name)) {
                $message_type = 'file';
            }
        }
        
        // Insert message
        $stmt = $this->db->prepare("
            INSERT INTO messages (sender_id, receiver_id, content, message_type, file_path, is_delivered) 
            VALUES (?, ?, ?, ?, ?, TRUE)
        ");
        $stmt->execute([$this->user['id'], $receiver_id, $content, $message_type, $file_path]);
        $message_id = $this->db->lastInsertId();
        
        // Create notification
        $stmt = $this->db->prepare("
            INSERT INTO notifications (user_id, type, message, link, sender_id) 
            VALUES (?, 'message', ?, ?, ?)
        ");
        $stmt->execute([
            $receiver_id,
            $this->user['username'] . ' sent you a message',
            BASE_URL . 'messages?user=' . $this->user['id'],
            $this->user['id']
        ]);
        
        // Get the inserted message
        $stmt = $this->db->prepare("
            SELECT m.*, u.username, u.full_name, u.profile_picture
            FROM messages m
            INNER JOIN users u ON m.sender_id = u.id
            WHERE m.id = ?
        ");
        $stmt->execute([$message_id]);
        $message = $stmt->fetch(PDO::FETCH_ASSOC);
        $message['avatar'] = getProfilePicture($message['sender_id']);
        $message['time'] = date('h:i A', strtotime($message['created_at']));
        $message['is_mine'] = true;
        
        return json_encode([
            'success' => true,
            'message' => $message
        ]);
    }
    
    public function deleteMessage() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $message_id = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
        $delete_type = isset($_POST['delete_type']) ? $_POST['delete_type'] : 'for_me'; // for_me or for_everyone
        
        $stmt = $this->db->prepare("SELECT sender_id, receiver_id FROM messages WHERE id = ?");
        $stmt->execute([$message_id]);
        $message = $stmt->fetch();
        
        if (!$message) {
            return json_encode(['success' => false, 'message' => 'Message not found']);
        }
        
        if ($delete_type === 'for_me') {
            if ($message['sender_id'] == $this->user['id']) {
                $stmt = $this->db->prepare("UPDATE messages SET is_deleted_for_sender = TRUE WHERE id = ?");
            } else if ($message['receiver_id'] == $this->user['id']) {
                $stmt = $this->db->prepare("UPDATE messages SET is_deleted_for_receiver = TRUE WHERE id = ?");
            } else {
                return json_encode(['success' => false, 'message' => 'Unauthorized']);
            }
            $stmt->execute([$message_id]);
        } else {
            // Delete for everyone (only sender can do this)
            if ($message['sender_id'] != $this->user['id']) {
                return json_encode(['success' => false, 'message' => 'Unauthorized']);
            }
            
            // Check if message is older than 24 hours
            $stmt = $this->db->prepare("SELECT created_at FROM messages WHERE id = ?");
            $stmt->execute([$message_id]);
            $created_at = $stmt->fetchColumn();
            if (strtotime($created_at) < time() - 86400) {
                return json_encode(['success' => false, 'message' => 'Message is too old to delete for everyone']);
            }
            
            $stmt = $this->db->prepare("DELETE FROM messages WHERE id = ?");
            $stmt->execute([$message_id]);
        }
        
        return json_encode(['success' => true]);
    }
    
    public function markAsRead() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $sender_id = isset($_POST['sender_id']) ? (int)$_POST['sender_id'] : 0;
        
        $stmt = $this->db->prepare("
            UPDATE messages 
            SET is_read = TRUE 
            WHERE sender_id = ? AND receiver_id = ? AND is_read = FALSE
        ");
        $stmt->execute([$sender_id, $this->user['id']]);
        
        return json_encode(['success' => true]);
    }
    
    public function getOnlineStatus() {
        $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        
        $stmt = $this->db->prepare("SELECT last_login, is_online FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return json_encode(['success' => false, 'message' => 'User not found']);
        }
        
        return json_encode([
            'success' => true,
            'is_online' => $this->isOnline($user['last_login'])
        ]);
    }
    
    private function isOnline($last_login) {
        $time = strtotime($last_login);
        return (time() - $time) < 300; // Online if last seen within 5 minutes
    }
    
    private function timeAgo($datetime) {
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
        } else {
            return date('M d, Y', $time);
        }
    }
}