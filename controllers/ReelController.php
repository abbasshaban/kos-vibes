<?php
// File: controllers/ReelController.php

class ReelController {
    private $db;
    private $user;
    private $security;
    
    public function __construct($db, $user) {
        $this->db = $db;
        $this->user = $user;
        $this->security = Security::getInstance();
    }
    
    public function index() {
        require_once 'views/reels/index.php';
    }
    
    public function upload() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $caption = isset($_POST['caption']) ? trim($_POST['caption']) : '';
        $music_title = isset($_POST['music_title']) ? trim($_POST['music_title']) : '';
        $music_artist = isset($_POST['music_artist']) ? trim($_POST['music_artist']) : '';
        
        // Handle video upload
        if (!isset($_FILES['video']) || $_FILES['video']['error'] !== 0) {
            return json_encode(['success' => false, 'message' => 'Video file is required']);
        }
        
        $upload_dir = REEL_PATH;
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // Validate video
        $video_info = getimagesize($_FILES['video']['tmp_name']);
        $file_type = $_FILES['video']['type'];
        $allowed_types = ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'];
        
        if (!in_array($file_type, $allowed_types)) {
            return json_encode(['success' => false, 'message' => 'Invalid video format']);
        }
        
        if ($_FILES['video']['size'] > 100 * 1024 * 1024) { // 100MB limit
            return json_encode(['success' => false, 'message' => 'Video file too large']);
        }
        
        $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['video']['name']);
        $file_path = $upload_dir . $file_name;
        
        if (!move_uploaded_file($_FILES['video']['tmp_name'], $file_path)) {
            return json_encode(['success' => false, 'message' => 'Failed to upload video']);
        }
        
        // Handle thumbnail
        $thumbnail_path = null;
        if (isset($_FILES['thumbnail']) && $_FILES['thumbnail']['error'] === 0) {
            $thumb_dir = REEL_PATH . 'thumbnails/';
            if (!file_exists($thumb_dir)) {
                mkdir($thumb_dir, 0777, true);
            }
            
            $thumb_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['thumbnail']['name']);
            $thumb_path = $thumb_dir . $thumb_name;
            
            if (move_uploaded_file($_FILES['thumbnail']['tmp_name'], $thumb_path)) {
                $thumbnail_path = 'reels/thumbnails/' . $thumb_name;
            }
        }
        
        // Handle music upload
        $music_path = null;
        if (isset($_FILES['music']) && $_FILES['music']['error'] === 0) {
            $music_dir = REEL_PATH . 'music/';
            if (!file_exists($music_dir)) {
                mkdir($music_dir, 0777, true);
            }
            
            $music_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['music']['name']);
            $music_file = $music_dir . $music_name;
            
            if (move_uploaded_file($_FILES['music']['tmp_name'], $music_file)) {
                $music_path = 'reels/music/' . $music_name;
            }
        }
        
        // Get video duration (using FFmpeg if available)
        $duration = 0;
        if (function_exists('shell_exec')) {
            $output = shell_exec("ffmpeg -i " . escapeshellarg($file_path) . " 2>&1");
            if (preg_match('/Duration: (\d{2}):(\d{2}):(\d{2})\.(\d+)/', $output, $matches)) {
                $duration = ($matches[1] * 3600) + ($matches[2] * 60) + $matches[3];
            }
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO reels (user_id, video_path, thumbnail_path, caption, music_title, music_artist, music_path, duration) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $result = $stmt->execute([
            $this->user['id'],
            'reels/' . $file_name,
            $thumbnail_path,
            $caption,
            $music_title,
            $music_artist,
            $music_path,
            $duration
        ]);
        
        if ($result) {
            // Notify followers
            $stmt = $this->db->prepare("
                SELECT follower_id FROM followers WHERE following_id = ?
            ");
            $stmt->execute([$this->user['id']]);
            $followers = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($followers as $follower_id) {
                $stmt = $this->db->prepare("
                    INSERT INTO notifications (user_id, type, message, link, sender_id) 
                    VALUES (?, 'reel', ?, ?, ?)
                ");
                $stmt->execute([
                    $follower_id,
                    $this->user['username'] . ' uploaded a new reel',
                    BASE_URL . 'reels/' . $this->user['id'],
                    $this->user['id']
                ]);
            }
            
            return json_encode([
                'success' => true,
                'message' => 'Reel uploaded successfully'
            ]);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to save reel']);
    }
    
    public function getReels() {
        $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;
        
        // Get reels from followed users and trending
        $stmt = $this->db->prepare("
            SELECT r.*, u.username, u.full_name, u.profile_picture,
                   (SELECT COUNT(*) FROM reactions WHERE reels_id = r.id AND reaction_type = 'like') as likes,
                   (SELECT COUNT(*) FROM comments WHERE reels_id = r.id) as comments,
                   (SELECT COUNT(*) FROM saved_posts WHERE reels_id = r.id) as saves,
                   (SELECT COUNT(*) FROM reactions WHERE reels_id = r.id AND user_id = ?) as user_liked
            FROM reels r
            INNER JOIN users u ON r.user_id = u.id
            WHERE r.is_active = TRUE
            ORDER BY r.views DESC, r.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$this->user['id'], $limit, $offset]);
        $reels = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($reels as &$reel) {
            $reel['video_url'] = BASE_URL . 'assets/uploads/' . $reel['video_path'];
            $reel['thumbnail_url'] = $reel['thumbnail_path'] ? BASE_URL . 'assets/uploads/' . $reel['thumbnail_path'] : null;
            $reel['music_url'] = $reel['music_path'] ? BASE_URL . 'assets/uploads/' . $reel['music_path'] : null;
            $reel['avatar'] = getProfilePicture($reel['user_id']);
            $reel['time_ago'] = $this->timeAgo($reel['created_at']);
            $reel['is_following'] = $this->isFollowing($reel['user_id']);
        }
        
        return json_encode([
            'success' => true,
            'reels' => $reels,
            'has_more' => count($reels) >= $limit
        ]);
    }
    
    public function like() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $reel_id = isset($_POST['reel_id']) ? (int)$_POST['reel_id'] : 0;
        
        // Check if already liked
        $stmt = $this->db->prepare("
            SELECT id FROM reactions WHERE user_id = ? AND reels_id = ? AND reaction_type = 'like'
        ");
        $stmt->execute([$this->user['id'], $reel_id]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // Unlike
            $stmt = $this->db->prepare("DELETE FROM reactions WHERE id = ?");
            $stmt->execute([$existing['id']]);
            $liked = false;
            
            $stmt = $this->db->prepare("UPDATE reels SET likes = likes - 1 WHERE id = ?");
            $stmt->execute([$reel_id]);
        } else {
            // Like
            $stmt = $this->db->prepare("
                INSERT INTO reactions (user_id, reels_id, reaction_type) 
                VALUES (?, ?, 'like')
            ");
            $stmt->execute([$this->user['id'], $reel_id]);
            $liked = true;
            
            $stmt = $this->db->prepare("UPDATE reels SET likes = likes + 1 WHERE id = ?");
            $stmt->execute([$reel_id]);
        }
        
        // Get updated count
        $stmt = $this->db->prepare("SELECT likes FROM reels WHERE id = ?");
        $stmt->execute([$reel_id]);
        $count = $stmt->fetchColumn();
        
        return json_encode([
            'success' => true,
            'liked' => $liked,
            'count' => $count
        ]);
    }
    
    public function comment() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $reel_id = isset($_POST['reel_id']) ? (int)$_POST['reel_id'] : 0;
        $content = isset($_POST['content']) ? trim($_POST['content']) : '';
        
        if (empty($content)) {
            return json_encode(['success' => false, 'message' => 'Comment cannot be empty']);
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO comments (reels_id, user_id, content) 
            VALUES (?, ?, ?)
        ");
        $result = $stmt->execute([$reel_id, $this->user['id'], $content]);
        
        if ($result) {
            $stmt = $this->db->prepare("UPDATE reels SET comments = comments + 1 WHERE id = ?");
            $stmt->execute([$reel_id]);
            
            $comment_id = $this->db->lastInsertId();
            
            // Get comment with user info
            $stmt = $this->db->prepare("
                SELECT c.*, u.username, u.full_name, u.profile_picture 
                FROM comments c
                INNER JOIN users u ON c.user_id = u.id
                WHERE c.id = ?
            ");
            $stmt->execute([$comment_id]);
            $comment = $stmt->fetch(PDO::FETCH_ASSOC);
            $comment['avatar'] = getProfilePicture($comment['user_id']);
            $comment['time_ago'] = $this->timeAgo($comment['created_at']);
            
            return json_encode([
                'success' => true,
                'comment' => $comment
            ]);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to add comment']);
    }
    
    public function share() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $reel_id = isset($_POST['reel_id']) ? (int)$_POST['reel_id'] : 0;
        
        $stmt = $this->db->prepare("UPDATE reels SET shares = shares + 1 WHERE id = ?");
        $result = $stmt->execute([$reel_id]);
        
        if ($result) {
            return json_encode(['success' => true, 'message' => 'Reel shared']);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to share reel']);
    }
    
    public function save() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $reel_id = isset($_POST['reel_id']) ? (int)$_POST['reel_id'] : 0;
        
        // Check if already saved
        $stmt = $this->db->prepare("
            SELECT id FROM saved_posts WHERE user_id = ? AND reels_id = ?
        ");
        $stmt->execute([$this->user['id'], $reel_id]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            // Unsave
            $stmt = $this->db->prepare("DELETE FROM saved_posts WHERE id = ?");
            $stmt->execute([$existing['id']]);
            $saved = false;
            $stmt = $this->db->prepare("UPDATE reels SET saves = saves - 1 WHERE id = ?");
            $stmt->execute([$reel_id]);
        } else {
            // Save
            $stmt = $this->db->prepare("
                INSERT INTO saved_posts (user_id, reels_id) 
                VALUES (?, ?)
            ");
            $stmt->execute([$this->user['id'], $reel_id]);
            $saved = true;
            $stmt = $this->db->prepare("UPDATE reels SET saves = saves + 1 WHERE id = ?");
            $stmt->execute([$reel_id]);
        }
        
        $stmt = $this->db->prepare("SELECT saves FROM reels WHERE id = ?");
        $stmt->execute([$reel_id]);
        $count = $stmt->fetchColumn();
        
        return json_encode([
            'success' => true,
            'saved' => $saved,
            'count' => $count
        ]);
    }
    
    public function delete() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $reel_id = isset($_POST['reel_id']) ? (int)$_POST['reel_id'] : 0;
        
        // Check ownership
        $stmt = $this->db->prepare("
            SELECT video_path, thumbnail_path, music_path FROM reels WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$reel_id, $this->user['id']]);
        $reel = $stmt->fetch();
        
        if (!$reel) {
            return json_encode(['success' => false, 'message' => 'Reel not found or unauthorized']);
        }
        
        // Delete files
        $files = [$reel['video_path'], $reel['thumbnail_path'], $reel['music_path']];
        foreach ($files as $file) {
            if ($file) {
                $full_path = UPLOADS_PATH . $file;
                if (file_exists($full_path)) unlink($full_path);
            }
        }
        
        $stmt = $this->db->prepare("DELETE FROM reels WHERE id = ?");
        $result = $stmt->execute([$reel_id]);
        
        if ($result) {
            return json_encode(['success' => true, 'message' => 'Reel deleted']);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to delete reel']);
    }
    
    private function isFollowing($user_id) {
        $stmt = $this->db->prepare("
            SELECT id FROM followers WHERE follower_id = ? AND following_id = ?
        ");
        $stmt->execute([$this->user['id'], $user_id]);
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