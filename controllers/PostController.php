<?php
// File: controllers/PostController.php

class PostController {
    private $db;
    private $user;
    private $security;
    
    public function __construct($db, $user) {
        $this->db = $db;
        $this->user = $user;
        $this->security = Security::getInstance();
    }
    
    public function index() {
        require_once 'views/feed/index.php';
    }
    
    public function create() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $content = isset($_POST['content']) ? trim($_POST['content']) : '';
        $visibility = isset($_POST['visibility']) ? $_POST['visibility'] : 'public';
        $post_type = 'text';
        
        // Check if there are images
        if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
            $post_type = 'image';
        }
        
        // Start transaction
        $this->db->beginTransaction();
        
        try {
            // Insert post
            $stmt = $this->db->prepare("INSERT INTO posts (user_id, content, visibility, post_type) VALUES (?, ?, ?, ?)");
            $stmt->execute([$this->user['id'], $content, $visibility, $post_type]);
            $post_id = $this->db->lastInsertId();
            
            // Handle image uploads
            if ($post_type === 'image' && isset($_FILES['images'])) {
                $this->handleImageUploads($post_id, $_FILES['images']);
            }
            
            // Handle poll
            if (isset($_POST['poll_option_1']) && !empty($_POST['poll_option_1'])) {
                $poll_data = [
                    'options' => [
                        $_POST['poll_option_1'],
                        $_POST['poll_option_2']
                    ],
                    'votes' => [0, 0]
                ];
                if (isset($_POST['poll_option_3']) && !empty($_POST['poll_option_3'])) {
                    $poll_data['options'][] = $_POST['poll_option_3'];
                    $poll_data['votes'][] = 0;
                }
                
                $stmt = $this->db->prepare("UPDATE posts SET post_type = 'poll', poll_data = ? WHERE id = ?");
                $stmt->execute([json_encode($poll_data), $post_id]);
            }
            
            // Handle event
            if (isset($_POST['event_title']) && !empty($_POST['event_title'])) {
                $event_data = [
                    'title' => $_POST['event_title'],
                    'date' => $_POST['event_date'],
                    'location' => $_POST['event_location']
                ];
                
                $stmt = $this->db->prepare("UPDATE posts SET post_type = 'event', event_data = ? WHERE id = ?");
                $stmt->execute([json_encode($event_data), $post_id]);
            }
            
            // Handle hashtags
            if (!empty($content)) {
                $this->extractHashtags($post_id, $content);
            }
            
            $this->db->commit();
            
            return json_encode([
                'success' => true,
                'message' => 'Post created successfully',
                'post_id' => $post_id
            ]);
            
        } catch (Exception $e) {
            $this->db->rollBack();
            return json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
    }
    
    private function handleImageUploads($post_id, $images) {
        $upload_dir = POST_IMAGES_PATH;
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        foreach ($images['tmp_name'] as $key => $tmp_name) {
            if ($images['error'][$key] === 0) {
                $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($images['name'][$key]);
                $file_path = $upload_dir . $file_name;
                
                if (move_uploaded_file($tmp_name, $file_path)) {
                    $stmt = $this->db->prepare("INSERT INTO post_media (post_id, file_path, media_type, order_position) VALUES (?, ?, ?, ?)");
                    $media_type = strpos($images['type'][$key], 'video') !== false ? 'video' : 'image';
                    $stmt->execute([$post_id, 'posts/images/' . $file_name, $media_type, $key]);
                }
            }
        }
    }
    
    private function extractHashtags($post_id, $content) {
        preg_match_all('/#(\w+)/', $content, $matches);
        
        foreach ($matches[1] as $tag) {
            $stmt = $this->db->prepare("INSERT INTO hashtags (tag) VALUES (?) ON DUPLICATE KEY UPDATE usage_count = usage_count + 1");
            $stmt->execute([$tag]);
            
            $hashtag_id = $this->db->lastInsertId();
            if (!$hashtag_id) {
                $stmt = $this->db->prepare("SELECT id FROM hashtags WHERE tag = ?");
                $stmt->execute([$tag]);
                $hashtag_id = $stmt->fetchColumn();
            }
            
            $stmt = $this->db->prepare("INSERT INTO post_hashtags (post_id, hashtag_id) VALUES (?, ?)");
            $stmt->execute([$post_id, $hashtag_id]);
        }
    }
    
    public function getPosts() {
        $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
        $limit = 10;
        $offset = ($page - 1) * $limit;
        
        // Get posts from friends and user
        $stmt = $this->db->prepare("
            SELECT p.*, u.username, u.full_name, u.profile_picture,
                   (SELECT COUNT(*) FROM reactions WHERE post_id = p.id) as likes,
                   (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comments,
                   (SELECT COUNT(*) FROM saved_posts WHERE post_id = p.id) as saves,
                   (SELECT COUNT(*) FROM reactions WHERE post_id = p.id AND user_id = ? AND reaction_type = 'like') as user_liked
            FROM posts p
            INNER JOIN users u ON p.user_id = u.id
            WHERE p.visibility IN ('public', 'friends') 
               OR p.user_id = ?
               OR p.user_id IN (SELECT friend_id FROM friends WHERE user_id = ? AND status = 'accepted')
            ORDER BY p.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$this->user['id'], $this->user['id'], $this->user['id'], $limit, $offset]);
        $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($posts as &$post) {
            // Get media
            $stmt = $this->db->prepare("SELECT * FROM post_media WHERE post_id = ? ORDER BY order_position");
            $stmt->execute([$post['id']]);
            $post['media'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get comments (latest 5)
            $stmt = $this->db->prepare("
                SELECT c.*, u.username, u.profile_picture 
                FROM comments c
                INNER JOIN users u ON c.user_id = u.id
                WHERE c.post_id = ? AND c.parent_id IS NULL
                ORDER BY c.created_at DESC
                LIMIT 5
            ");
            $stmt->execute([$post['id']]);
            $post['comments_data'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get poll data if exists
            if ($post['post_type'] === 'poll' && $post['poll_data']) {
                $post['poll_data'] = json_decode($post['poll_data'], true);
            }
            
            // Get event data if exists
            if ($post['post_type'] === 'event' && $post['event_data']) {
                $post['event_data'] = json_decode($post['event_data'], true);
            }
            
            // Format time
            $post['time_ago'] = $this->timeAgo($post['created_at']);
            $post['avatar'] = getProfilePicture($post['user_id']);
        }
        
        // Check if there are more posts
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM posts p WHERE p.visibility IN ('public', 'friends') OR p.user_id = ?");
        $stmt->execute([$this->user['id']]);
        $total = $stmt->fetchColumn();
        $has_more = ($page * $limit) < $total;
        
        return json_encode([
            'success' => true,
            'posts' => $posts,
            'has_more' => $has_more,
            'page' => $page
        ]);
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
        } elseif ($diff < 2592000) {
            $weeks = floor($diff / 604800);
            return $weeks . 'w ago';
        } else {
            return date('M d, Y', $time);
        }
    }
}