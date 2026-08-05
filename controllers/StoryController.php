<?php
// File: controllers/StoryController.php

class StoryController {
    private $db;
    private $user;
    private $security;
    
    public function __construct($db, $user) {
        $this->db = $db;
        $this->user = $user;
        $this->security = Security::getInstance();
    }
    
    public function index() {
        require_once 'views/stories/index.php';
    }
    
    public function create() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $privacy = isset($_POST['privacy']) ? $_POST['privacy'] : 'friends';
        $text_content = isset($_POST['content']) ? trim($_POST['content']) : '';
        $media_type = 'text';
        $media_path = null;
        $voice_path = null;
        
        // Handle photo/video upload
        if (isset($_FILES['media']) && $_FILES['media']['error'] === 0) {
            $upload_dir = STORY_PATH;
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['media']['name']);
            $file_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['media']['tmp_name'], $file_path)) {
                $media_type = strpos($_FILES['media']['type'], 'video') !== false ? 'video' : 'photo';
                $media_path = 'stories/' . $file_name;
            }
        }
        
        // Handle voice message
        if (isset($_FILES['voice']) && $_FILES['voice']['error'] === 0) {
            $upload_dir = STORY_PATH . 'voice/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['voice']['name']);
            $file_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['voice']['tmp_name'], $file_path)) {
                $media_type = 'voice';
                $voice_path = 'stories/voice/' . $file_name;
            }
        }
        
        // Expires in 24 hours
        $expires_at = date('Y-m-d H:i:s', time() + 86400);
        
        $stmt = $this->db->prepare("
            INSERT INTO stories (user_id, media_type, media_path, text_content, voice_path, privacy, expires_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $result = $stmt->execute([
            $this->user['id'],
            $media_type,
            $media_path,
            $text_content,
            $voice_path,
            $privacy,
            $expires_at
        ]);
        
        if ($result) {
            return json_encode(['success' => true, 'message' => 'Story created successfully']);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to create story']);
    }
    
    public function getStories() {
        // Get stories from friends and user
        $stmt = $this->db->prepare("
            SELECT s.*, u.username, u.full_name, u.profile_picture,
                   (SELECT COUNT(*) FROM story_views WHERE story_id = s.id) as view_count
            FROM stories s
            INNER JOIN users u ON s.user_id = u.id
            WHERE s.is_active = TRUE 
                AND s.expires_at > NOW()
                AND (
                    s.privacy = 'public'
                    OR s.user_id = ?
                    OR s.user_id IN (SELECT friend_id FROM friends WHERE user_id = ? AND status = 'accepted')
                )
            ORDER BY s.created_at DESC
        ");
        $stmt->execute([$this->user['id'], $this->user['id']]);
        $stories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Group by user
        $grouped = [];
        foreach ($stories as $story) {
            $user_id = $story['user_id'];
            if (!isset($grouped[$user_id])) {
                $grouped[$user_id] = [
                    'user_id' => $user_id,
                    'username' => $story['username'],
                    'full_name' => $story['full_name'],
                    'avatar' => getProfilePicture($user_id),
                    'stories' => []
                ];
            }
            $story['media_url'] = $story['media_path'] ? BASE_URL . 'assets/uploads/' . $story['media_path'] : null;
            $story['voice_url'] = $story['voice_path'] ? BASE_URL . 'assets/uploads/' . $story['voice_path'] : null;
            $story['time_ago'] = $this->timeAgo($story['created_at']);
            $story['is_viewed'] = $this->isViewed($story['id']);
            $grouped[$user_id]['stories'][] = $story;
        }
        
        return json_encode([
            'success' => true,
            'stories' => array_values($grouped)
        ]);
    }
    
    public function view() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $story_id = isset($_POST['story_id']) ? (int)$_POST['story_id'] : 0;
        
        // Check if already viewed
        $stmt = $this->db->prepare("
            SELECT id FROM story_views 
            WHERE story_id = ? AND viewer_id = ?
        ");
        $stmt->execute([$story_id, $this->user['id']]);
        
        if (!$stmt->fetch()) {
            // Add view
            $stmt = $this->db->prepare("
                INSERT INTO story_views (story_id, viewer_id) 
                VALUES (?, ?)
            ");
            $stmt->execute([$story_id, $this->user['id']]);
            
            // Update view count
            $stmt = $this->db->prepare("
                UPDATE stories SET views = views + 1 
                WHERE id = ?
            ");
            $stmt->execute([$story_id]);
        }
        
        return json_encode(['success' => true]);
    }
    
    public function delete() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $story_id = isset($_POST['story_id']) ? (int)$_POST['story_id'] : 0;
        
        // Check ownership
        $stmt = $this->db->prepare("
            SELECT user_id, media_path, voice_path FROM stories WHERE id = ?
        ");
        $stmt->execute([$story_id]);
        $story = $stmt->fetch();
        
        if (!$story || $story['user_id'] != $this->user['id']) {
            return json_encode(['success' => false, 'message' => 'Unauthorized']);
        }
        
        // Delete files
        if ($story['media_path']) {
            $file = UPLOADS_PATH . $story['media_path'];
            if (file_exists($file)) unlink($file);
        }
        
        if ($story['voice_path']) {
            $file = UPLOADS_PATH . $story['voice_path'];
            if (file_exists($file)) unlink($file);
        }
        
        $stmt = $this->db->prepare("DELETE FROM stories WHERE id = ?");
        $result = $stmt->execute([$story_id]);
        
        if ($result) {
            return json_encode(['success' => true, 'message' => 'Story deleted']);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to delete story']);
    }
    
    public function getViewers() {
        $story_id = isset($_POST['story_id']) ? (int)$_POST['story_id'] : 0;
        
        $stmt = $this->db->prepare("
            SELECT u.id, u.username, u.full_name, u.profile_picture, sv.viewed_at
            FROM story_views sv
            INNER JOIN users u ON sv.viewer_id = u.id
            WHERE sv.story_id = ?
            ORDER BY sv.viewed_at DESC
        ");
        $stmt->execute([$story_id]);
        $viewers = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($viewers as &$viewer) {
            $viewer['avatar'] = getProfilePicture($viewer['id']);
            $viewer['time'] = $this->timeAgo($viewer['viewed_at']);
        }
        
        return json_encode([
            'success' => true,
            'viewers' => $viewers
        ]);
    }
    
    private function isViewed($story_id) {
        $stmt = $this->db->prepare("
            SELECT id FROM story_views 
            WHERE story_id = ? AND viewer_id = ?
        ");
        $stmt->execute([$story_id, $this->user['id']]);
        return $stmt->fetch() !== false;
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