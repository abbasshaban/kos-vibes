<?php
// File: api/posts.php
// KOS VIBES - Posts API Endpoints

session_start();
header('Content-Type: application/json');

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../config/security.php';
require_once '../includes/functions.php';

$security = Security::getInstance();
$db = $GLOBALS['db'];

// Check authentication
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Please login first']);
    exit;
}

$user_id = $_SESSION['user_id'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {
    case 'get':
        handleGetPosts();
        break;
        
    case 'create':
        handleCreatePost();
        break;
        
    case 'edit':
        handleEditPost();
        break;
        
    case 'delete':
        handleDeletePost();
        break;
        
    case 'like':
        handleLikePost();
        break;
        
    case 'comment':
        handleCommentPost();
        break;
        
    case 'get_comments':
        handleGetComments();
        break;
        
    case 'save':
        handleSavePost();
        break;
        
    case 'share':
        handleSharePost();
        break;
        
    case 'report':
        handleReportPost();
        break;
        
    case 'poll_vote':
        handlePollVote();
        break;
        
    case 'check_new':
        handleCheckNewPosts();
        break;
        
    case 'new':
        handleNewPosts();
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function handleGetPosts() {
    global $db, $user_id;
    
    $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;
    
    $stmt = $db->prepare("
        SELECT p.*, u.username, u.full_name, u.profile_picture, u.is_verified,
               (SELECT COUNT(*) FROM reactions WHERE post_id = p.id AND reaction_type = 'like') as likes,
               (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comments,
               (SELECT COUNT(*) FROM saved_posts WHERE post_id = p.id) as saves,
               (SELECT COUNT(*) FROM reactions WHERE post_id = p.id AND user_id = ? AND reaction_type = 'like') as user_liked,
               (SELECT COUNT(*) FROM saved_posts WHERE post_id = p.id AND user_id = ?) as user_saved
        FROM posts p
        INNER JOIN users u ON p.user_id = u.id
        WHERE p.visibility IN ('public', 'friends') 
           OR p.user_id = ?
           OR p.user_id IN (SELECT friend_id FROM friends WHERE user_id = ? AND status = 'accepted')
        ORDER BY p.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $limit, $offset]);
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($posts as &$post) {
        // Get media
        $stmt = $db->prepare("SELECT * FROM post_media WHERE post_id = ? ORDER BY order_position");
        $stmt->execute([$post['id']]);
        $post['media'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get comments (latest 5)
        $stmt = $db->prepare("
            SELECT c.*, u.username, u.full_name, u.profile_picture 
            FROM comments c
            INNER JOIN users u ON c.user_id = u.id
            WHERE c.post_id = ? AND c.parent_id IS NULL
            ORDER BY c.created_at DESC
            LIMIT 5
        ");
        $stmt->execute([$post['id']]);
        $post['comments_data'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Parse poll data
        if ($post['post_type'] === 'poll' && $post['poll_data']) {
            $post['poll_data'] = json_decode($post['poll_data'], true);
        }
        
        // Parse event data
        if ($post['post_type'] === 'event' && $post['event_data']) {
            $post['event_data'] = json_decode($post['event_data'], true);
        }
        
        $post['avatar'] = getProfilePicture($post['user_id']);
        $post['time_ago'] = timeAgo($post['created_at']);
    }
    
    // Check if more posts exist
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM posts p
        WHERE p.visibility IN ('public', 'friends') 
           OR p.user_id = ?
           OR p.user_id IN (SELECT friend_id FROM friends WHERE user_id = ? AND status = 'accepted')
    ");
    $stmt->execute([$user_id, $user_id]);
    $total = $stmt->fetchColumn();
    $has_more = ($page * $limit) < $total;
    
    echo json_encode([
        'success' => true,
        'posts' => $posts,
        'has_more' => $has_more,
        'page' => $page
    ]);
}

function handleCreatePost() {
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
    
    $content = isset($_POST['content']) ? trim($_POST['content']) : '';
    $visibility = isset($_POST['visibility']) ? $_POST['visibility'] : 'public';
    $post_type = 'text';
    
    // Check if there are images
    if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
        $post_type = 'image';
    }
    
    $db->beginTransaction();
    
    try {
        $stmt = $db->prepare("INSERT INTO posts (user_id, content, visibility, post_type) VALUES (?, ?, ?, ?)");
        $stmt->execute([$user_id, $content, $visibility, $post_type]);
        $post_id = $db->lastInsertId();
        
        // Handle image uploads
        if ($post_type === 'image' && isset($_FILES['images'])) {
            handleImageUploads($post_id, $_FILES['images']);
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
            
            $stmt = $db->prepare("UPDATE posts SET post_type = 'poll', poll_data = ? WHERE id = ?");
            $stmt->execute([json_encode($poll_data), $post_id]);
        }
        
        // Handle event
        if (isset($_POST['event_title']) && !empty($_POST['event_title'])) {
            $event_data = [
                'title' => $_POST['event_title'],
                'date' => $_POST['event_date'],
                'location' => $_POST['event_location'] ?? ''
            ];
            
            $stmt = $db->prepare("UPDATE posts SET post_type = 'event', event_data = ? WHERE id = ?");
            $stmt->execute([json_encode($event_data), $post_id]);
        }
        
        // Handle hashtags
        if (!empty($content)) {
            extractHashtags($post_id, $content);
        }
        
        $db->commit();
        
        // Get the created post
        $stmt = $db->prepare("
            SELECT p.*, u.username, u.full_name, u.profile_picture, u.is_verified
            FROM posts p
            INNER JOIN users u ON p.user_id = u.id
            WHERE p.id = ?
        ");
        $stmt->execute([$post_id]);
        $post = $stmt->fetch(PDO::FETCH_ASSOC);
        $post['avatar'] = getProfilePicture($post['user_id']);
        $post['time_ago'] = timeAgo($post['created_at']);
        $post['likes'] = 0;
        $post['comments'] = 0;
        $post['saves'] = 0;
        $post['user_liked'] = false;
        $post['user_saved'] = false;
        $post['media'] = [];
        
        echo json_encode([
            'success' => true,
            'message' => 'Post created successfully',
            'post' => $post
        ]);
        
    } catch (Exception $e) {
        $db->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function handleImageUploads($post_id, $images) {
    global $db;
    
    $upload_dir = POST_IMAGES_PATH;
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    foreach ($images['tmp_name'] as $key => $tmp_name) {
        if ($images['error'][$key] === 0) {
            $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($images['name'][$key]);
            $file_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($tmp_name, $file_path)) {
                $media_type = strpos($images['type'][$key], 'video') !== false ? 'video' : 'image';
                $stmt = $db->prepare("INSERT INTO post_media (post_id, file_path, media_type, order_position) VALUES (?, ?, ?, ?)");
                $stmt->execute([$post_id, 'posts/images/' . $file_name, $media_type, $key]);
            }
        }
    }
}

function extractHashtags($post_id, $content) {
    global $db;
    
    preg_match_all('/#(\w+)/', $content, $matches);
    
    foreach ($matches[1] as $tag) {
        $stmt = $db->prepare("INSERT INTO hashtags (tag) VALUES (?) ON DUPLICATE KEY UPDATE usage_count = usage_count + 1");
        $stmt->execute([$tag]);
        
        $hashtag_id = $db->lastInsertId();
        if (!$hashtag_id) {
            $stmt = $db->prepare("SELECT id FROM hashtags WHERE tag = ?");
            $stmt->execute([$tag]);
            $hashtag_id = $stmt->fetchColumn();
        }
        
        $stmt = $db->prepare("INSERT INTO post_hashtags (post_id, hashtag_id) VALUES (?, ?)");
        $stmt->execute([$post_id, $hashtag_id]);
    }
}

function handleEditPost() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    $content = isset($_POST['content']) ? trim($_POST['content']) : '';
    
    // Check ownership
    $stmt = $db->prepare("SELECT user_id FROM posts WHERE id = ?");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch();
    
    if (!$post || $post['user_id'] != $user_id) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        return;
    }
    
    $stmt = $db->prepare("UPDATE posts SET content = ?, is_edited = TRUE WHERE id = ?");
    $result = $stmt->execute([$content, $post_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Post updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update post']);
    }
}

function handleDeletePost() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    
    // Check ownership
    $stmt = $db->prepare("SELECT user_id, media FROM posts WHERE id = ?");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch();
    
    if (!$post || $post['user_id'] != $user_id) {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        return;
    }
    
    // Delete media files
    if ($post['media']) {
        $media = json_decode($post['media'], true);
        foreach ($media as $file) {
            $full_path = UPLOADS_PATH . $file;
            if (file_exists($full_path)) unlink($full_path);
        }
    }
    
    $stmt = $db->prepare("DELETE FROM posts WHERE id = ?");
    $result = $stmt->execute([$post_id]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Post deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete post']);
    }
}

function handleLikePost() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    
    // Check if already liked
    $stmt = $db->prepare("SELECT id FROM reactions WHERE user_id = ? AND post_id = ? AND reaction_type = 'like'");
    $stmt->execute([$user_id, $post_id]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        // Unlike
        $stmt = $db->prepare("DELETE FROM reactions WHERE id = ?");
        $stmt->execute([$existing['id']]);
        $liked = false;
    } else {
        // Like
        $stmt = $db->prepare("INSERT INTO reactions (user_id, post_id, reaction_type) VALUES (?, ?, 'like')");
        $stmt->execute([$user_id, $post_id]);
        $liked = true;
        
        // Create notification for post owner
        $stmt = $db->prepare("SELECT user_id FROM posts WHERE id = ?");
        $stmt->execute([$post_id]);
        $post_owner = $stmt->fetchColumn();
        
        if ($post_owner && $post_owner != $user_id) {
            $stmt = $db->prepare("INSERT INTO notifications (user_id, type, message, link, sender_id) VALUES (?, 'like', ?, ?, ?)");
            $stmt->execute([
                $post_owner,
                'liked your post',
                BASE_URL . 'post/' . $post_id,
                $user_id
            ]);
        }
    }
    
    // Get updated like count
    $stmt = $db->prepare("SELECT COUNT(*) FROM reactions WHERE post_id = ? AND reaction_type = 'like'");
    $stmt->execute([$post_id]);
    $count = $stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'liked' => $liked,
        'count' => (int)$count
    ]);
}

function handleCommentPost() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    $content = isset($_POST['content']) ? trim($_POST['content']) : '';
    $parent_id = isset($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
    
    if (empty($content)) {
        echo json_encode(['success' => false, 'message' => 'Comment cannot be empty']);
        return;
    }
    
    $stmt = $db->prepare("INSERT INTO comments (post_id, user_id, content, parent_id) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$post_id, $user_id, $content, $parent_id]);
    
    if ($result) {
        $comment_id = $db->lastInsertId();
        
        // Get comment with user info
        $stmt = $db->prepare("
            SELECT c.*, u.username, u.full_name, u.profile_picture, u.is_verified
            FROM comments c
            INNER JOIN users u ON c.user_id = u.id
            WHERE c.id = ?
        ");
        $stmt->execute([$comment_id]);
        $comment = $stmt->fetch(PDO::FETCH_ASSOC);
        $comment['avatar'] = getProfilePicture($comment['user_id']);
        $comment['time_ago'] = timeAgo($comment['created_at']);
        $comment['likes'] = 0;
        $comment['replies'] = [];
        
        // Create notification for post owner
        $stmt = $db->prepare("SELECT user_id FROM posts WHERE id = ?");
        $stmt->execute([$post_id]);
        $post_owner = $stmt->fetchColumn();
        
        if ($post_owner && $post_owner != $user_id) {
            $stmt = $db->prepare("INSERT INTO notifications (user_id, type, message, link, sender_id) VALUES (?, 'comment', ?, ?, ?)");
            $stmt->execute([
                $post_owner,
                'commented on your post',
                BASE_URL . 'post/' . $post_id,
                $user_id
            ]);
        }
        
        echo json_encode([
            'success' => true,
            'comment' => $comment,
            'message' => 'Comment added'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to add comment']);
    }
}

function handleGetComments() {
    global $db;
    
    $post_id = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 20;
    $offset = ($page - 1) * $limit;
    
    $stmt = $db->prepare("
        SELECT c.*, u.username, u.full_name, u.profile_picture, u.is_verified
        FROM comments c
        INNER JOIN users u ON c.user_id = u.id
        WHERE c.post_id = ? AND c.parent_id IS NULL
        ORDER BY c.created_at DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$post_id, $limit, $offset]);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($comments as &$comment) {
        $comment['avatar'] = getProfilePicture($comment['user_id']);
        $comment['time_ago'] = timeAgo($comment['created_at']);
        
        // Get replies
        $stmt = $db->prepare("
            SELECT c.*, u.username, u.full_name, u.profile_picture
            FROM comments c
            INNER JOIN users u ON c.user_id = u.id
            WHERE c.parent_id = ?
            ORDER BY c.created_at ASC
        ");
        $stmt->execute([$comment['id']]);
        $comment['replies'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($comment['replies'] as &$reply) {
            $reply['avatar'] = getProfilePicture($reply['user_id']);
            $reply['time_ago'] = timeAgo($reply['created_at']);
        }
    }
    
    echo json_encode([
        'success' => true,
        'comments' => $comments
    ]);
}

function handleSavePost() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    
    // Check if already saved
    $stmt = $db->prepare("SELECT id FROM saved_posts WHERE user_id = ? AND post_id = ?");
    $stmt->execute([$user_id, $post_id]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        $stmt = $db->prepare("DELETE FROM saved_posts WHERE id = ?");
        $stmt->execute([$existing['id']]);
        $saved = false;
    } else {
        $stmt = $db->prepare("INSERT INTO saved_posts (user_id, post_id) VALUES (?, ?)");
        $stmt->execute([$user_id, $post_id]);
        $saved = true;
    }
    
    // Get updated count
    $stmt = $db->prepare("SELECT COUNT(*) FROM saved_posts WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $count = $stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'saved' => $saved,
        'count' => (int)$count
    ]);
}

function handleSharePost() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    
    $stmt = $db->prepare("UPDATE posts SET shares = shares + 1 WHERE id = ?");
    $result = $stmt->execute([$post_id]);
    
    if ($result) {
        $stmt = $db->prepare("SELECT shares FROM posts WHERE id = ?");
        $stmt->execute([$post_id]);
        $count = $stmt->fetchColumn();
        
        echo json_encode([
            'success' => true,
            'count' => (int)$count
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to share post']);
    }
}

function handleReportPost() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    $reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';
    $description = isset($_POST['description']) ? trim($_POST['description']) : '';
    
    if (empty($reason)) {
        echo json_encode(['success' => false, 'message' => 'Please provide a reason for reporting']);
        return;
    }
    
    $stmt = $db->prepare("INSERT INTO reports (reporter_id, post_id, reason, description) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$user_id, $post_id, $reason, $description]);
    
    if ($result) {
        echo json_encode(['success' => true, 'message' => 'Report submitted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to submit report']);
    }
}

function handlePollVote() {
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
    
    $post_id = isset($_POST['post_id']) ? (int)$_POST['post_id'] : 0;
    $option_index = isset($_POST['option_index']) ? (int)$_POST['option_index'] : 0;
    
    // Get poll data
    $stmt = $db->prepare("SELECT poll_data FROM posts WHERE id = ? AND post_type = 'poll'");
    $stmt->execute([$post_id]);
    $poll_data = $stmt->fetchColumn();
    
    if (!$poll_data) {
        echo json_encode(['success' => false, 'message' => 'Poll not found']);
        return;
    }
    
    $poll = json_decode($poll_data, true);
    
    if (!isset($poll['options'][$option_index])) {
        echo json_encode(['success' => false, 'message' => 'Invalid option']);
        return;
    }
    
    // Check if user already voted
    $stmt = $db->prepare("SELECT id FROM reactions WHERE user_id = ? AND post_id = ? AND reaction_type = 'poll'");
    $stmt->execute([$user_id, $post_id]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'You already voted on this poll']);
        return;
    }
    
    // Record vote
    $poll['votes'][$option_index] = ($poll['votes'][$option_index] ?? 0) + 1;
    
    $stmt = $db->prepare("UPDATE posts SET poll_data = ? WHERE id = ?");
    $stmt->execute([json_encode($poll), $post_id]);
    
    // Record that user voted
    $stmt = $db->prepare("INSERT INTO reactions (user_id, post_id, reaction_type) VALUES (?, ?, 'poll')");
    $stmt->execute([$user_id, $post_id]);
    
    echo json_encode([
        'success' => true,
        'poll_data' => $poll,
        'message' => 'Vote recorded'
    ]);
}

function handleCheckNewPosts() {
    global $db, $user_id;
    
    $last_id = isset($_GET['last_id']) ? (int)$_GET['last_id'] : 0;
    
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM posts p
        WHERE p.id > ? AND (
            p.visibility IN ('public', 'friends') 
            OR p.user_id = ?
            OR p.user_id IN (SELECT friend_id FROM friends WHERE user_id = ? AND status = 'accepted')
        )
    ");
    $stmt->execute([$last_id, $user_id, $user_id]);
    $count = $stmt->fetchColumn();
    
    echo json_encode([
        'success' => true,
        'has_new' => $count > 0,
        'count' => (int)$count
    ]);
}

function handleNewPosts() {
    global $db, $user_id;
    
    $limit = 10;
    
    $stmt = $db->prepare("
        SELECT p.*, u.username, u.full_name, u.profile_picture, u.is_verified,
               (SELECT COUNT(*) FROM reactions WHERE post_id = p.id AND reaction_type = 'like') as likes,
               (SELECT COUNT(*) FROM comments WHERE post_id = p.id) as comments,
               (SELECT COUNT(*) FROM saved_posts WHERE post_id = p.id) as saves,
               (SELECT COUNT(*) FROM reactions WHERE post_id = p.id AND user_id = ? AND reaction_type = 'like') as user_liked,
               (SELECT COUNT(*) FROM saved_posts WHERE post_id = p.id AND user_id = ?) as user_saved
        FROM posts p
        INNER JOIN users u ON p.user_id = u.id
        WHERE p.visibility IN ('public', 'friends') 
           OR p.user_id = ?
           OR p.user_id IN (SELECT friend_id FROM friends WHERE user_id = ? AND status = 'accepted')
        ORDER BY p.created_at DESC
        LIMIT ?
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id, $limit]);
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($posts as &$post) {
        $stmt = $db->prepare("SELECT * FROM post_media WHERE post_id = ? ORDER BY order_position");
        $stmt->execute([$post['id']]);
        $post['media'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $post['avatar'] = getProfilePicture($post['user_id']);
        $post['time_ago'] = timeAgo($post['created_at']);
    }
    
    echo json_encode([
        'success' => true,
        'posts' => $posts
    ]);
}
?>