<?php
// File: controllers/NotificationController.php

class NotificationController {
    private $db;
    private $user;
    private $security;
    
    public function __construct($db, $user) {
        $this->db = $db;
        $this->user = $user;
        $this->security = Security::getInstance();
    }
    
    public function index() {
        require_once 'views/notifications/index.php';
    }
    
    public function getNotifications() {
        $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
        $limit = 20;
        $offset = ($page - 1) * $limit;
        
        $stmt = $this->db->prepare("
            SELECT n.*, u.username, u.full_name, u.profile_picture
            FROM notifications n
            LEFT JOIN users u ON n.sender_id = u.id
            WHERE n.user_id = ?
            ORDER BY n.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$this->user['id'], $limit, $offset]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($notifications as &$notification) {
            $notification['avatar'] = $notification['sender_id'] 
                ? getProfilePicture($notification['sender_id']) 
                : BASE_URL . 'assets/images/default-avatar.png';
            $notification['time_ago'] = $this->timeAgo($notification['created_at']);
            $notification['icon'] = $this->getNotificationIcon($notification['type']);
            $notification['color'] = $this->getNotificationColor($notification['type']);
        }
        
        // Mark as read
        $stmt = $this->db->prepare("
            UPDATE notifications SET is_read = TRUE 
            WHERE user_id = ? AND is_read = FALSE
        ");
        $stmt->execute([$this->user['id']]);
        
        return json_encode([
            'success' => true,
            'notifications' => $notifications
        ]);
    }
    
    public function markAsRead() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $notification_id = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;
        
        if ($notification_id) {
            $stmt = $this->db->prepare("
                UPDATE notifications SET is_read = TRUE 
                WHERE id = ? AND user_id = ?
            ");
            $stmt->execute([$notification_id, $this->user['id']]);
        } else {
            $stmt = $this->db->prepare("
                UPDATE notifications SET is_read = TRUE 
                WHERE user_id = ? AND is_read = FALSE
            ");
            $stmt->execute([$this->user['id']]);
        }
        
        return json_encode(['success' => true]);
    }
    
    public function deleteNotification() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $notification_id = isset($_POST['notification_id']) ? (int)$_POST['notification_id'] : 0;
        
        $stmt = $this->db->prepare("
            DELETE FROM notifications 
            WHERE id = ? AND user_id = ?
        ");
        $result = $stmt->execute([$notification_id, $this->user['id']]);
        
        if ($result) {
            return json_encode(['success' => true]);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to delete notification']);
    }
    
    public function deleteAll() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $stmt = $this->db->prepare("
            DELETE FROM notifications WHERE user_id = ?
        ");
        $result = $stmt->execute([$this->user['id']]);
        
        if ($result) {
            return json_encode(['success' => true]);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to delete notifications']);
    }
    
    public function getUnreadCount() {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM notifications 
            WHERE user_id = ? AND is_read = FALSE
        ");
        $stmt->execute([$this->user['id']]);
        $count = $stmt->fetchColumn();
        
        return json_encode([
            'success' => true,
            'count' => (int)$count
        ]);
    }
    
    private function getNotificationIcon($type) {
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
    
    private function getNotificationColor($type) {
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
        } elseif ($diff < 604800) {
            $days = floor($diff / 86400);
            return $days . 'd ago';
        } else {
            return date('M d, Y', $time);
        }
    }
}