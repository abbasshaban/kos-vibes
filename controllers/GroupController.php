<?php
// File: controllers/GroupController.php

class GroupController {
    private $db;
    private $user;
    private $security;
    
    public function __construct($db, $user) {
        $this->db = $db;
        $this->user = $user;
        $this->security = Security::getInstance();
    }
    
    public function index() {
        require_once 'views/groups/index.php';
    }
    
    public function create() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
            if (!$this->security->validateCSRFToken($csrf_token)) {
                return json_encode(['success' => false, 'message' => 'Invalid security token']);
            }
            
            $name = isset($_POST['name']) ? trim($_POST['name']) : '';
            $description = isset($_POST['description']) ? trim($_POST['description']) : '';
            $privacy = isset($_POST['privacy']) ? $_POST['privacy'] : 'public';
            $rules = isset($_POST['rules']) ? trim($_POST['rules']) : '';
            
            if (empty($name)) {
                return json_encode(['success' => false, 'message' => 'Group name is required']);
            }
            
            $this->db->beginTransaction();
            
            try {
                // Create group
                $stmt = $this->db->prepare("
                    INSERT INTO groups (name, description, privacy, rules, created_by) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$name, $description, $privacy, $rules, $this->user['id']]);
                $group_id = $this->db->lastInsertId();
                
                // Add creator as admin
                $stmt = $this->db->prepare("
                    INSERT INTO group_members (group_id, user_id, role, status) 
                    VALUES (?, ?, 'admin', 'active')
                ");
                $stmt->execute([$group_id, $this->user['id']]);
                
                // Handle profile picture upload
                if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === 0) {
                    $this->handleGroupPicture($group_id, $_FILES['profile_picture'], 'profile');
                }
                
                // Handle cover photo upload
                if (isset($_FILES['cover_photo']) && $_FILES['cover_photo']['error'] === 0) {
                    $this->handleGroupPicture($group_id, $_FILES['cover_photo'], 'cover');
                }
                
                $this->db->commit();
                
                return json_encode([
                    'success' => true,
                    'message' => 'Group created successfully',
                    'group_id' => $group_id
                ]);
                
            } catch (Exception $e) {
                $this->db->rollBack();
                return json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
        }
        
        $csrf_token = $this->security->generateCSRFToken();
        require_once 'views/groups/create.php';
    }
    
    public function view() {
        $group_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        
        // Get group details
        $stmt = $this->db->prepare("
            SELECT g.*, u.username as creator_username, u.full_name as creator_name,
                   (SELECT COUNT(*) FROM group_members WHERE group_id = g.id AND status = 'active') as member_count
            FROM groups g
            INNER JOIN users u ON g.created_by = u.id
            WHERE g.id = ? AND g.is_active = TRUE
        ");
        $stmt->execute([$group_id]);
        $group = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$group) {
            header('Location: ' . BASE_URL . 'groups');
            exit;
        }
        
        // Check if user is a member
        $stmt = $this->db->prepare("
            SELECT role, status FROM group_members 
            WHERE group_id = ? AND user_id = ?
        ");
        $stmt->execute([$group_id, $this->user['id']]);
        $membership = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $is_member = $membership && $membership['status'] === 'active';
        $is_admin = $membership && $membership['role'] === 'admin';
        $is_moderator = $membership && $membership['role'] === 'moderator';
        $is_pending = $membership && $membership['status'] === 'pending';
        
        require_once 'views/groups/view.php';
    }
    
    public function join() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
        
        // Check if group exists
        $stmt = $this->db->prepare("SELECT privacy FROM groups WHERE id = ? AND is_active = TRUE");
        $stmt->execute([$group_id]);
        $group = $stmt->fetch();
        
        if (!$group) {
            return json_encode(['success' => false, 'message' => 'Group not found']);
        }
        
        // Check if already a member
        $stmt = $this->db->prepare("SELECT id FROM group_members WHERE group_id = ? AND user_id = ?");
        $stmt->execute([$group_id, $this->user['id']]);
        if ($stmt->fetch()) {
            return json_encode(['success' => false, 'message' => 'Already a member or pending']);
        }
        
        $status = $group['privacy'] === 'private' ? 'pending' : 'active';
        $role = 'member';
        
        $stmt = $this->db->prepare("
            INSERT INTO group_members (group_id, user_id, role, status) 
            VALUES (?, ?, ?, ?)
        ");
        $result = $stmt->execute([$group_id, $this->user['id'], $role, $status]);
        
        if ($result) {
            // If public, send notification to admins? Or just join
            if ($status === 'pending') {
                // Notify admins
                $stmt = $this->db->prepare("
                    SELECT user_id FROM group_members 
                    WHERE group_id = ? AND role IN ('admin', 'moderator')
                ");
                $stmt->execute([$group_id]);
                $admins = $stmt->fetchAll(PDO::FETCH_COLUMN);
                
                foreach ($admins as $admin_id) {
                    $stmt = $this->db->prepare("
                        INSERT INTO notifications (user_id, type, message, link, sender_id) 
                        VALUES (?, 'group_invite', ?, ?, ?)
                    ");
                    $stmt->execute([
                        $admin_id,
                        $this->user['username'] . ' wants to join your group',
                        BASE_URL . 'groups/' . $group_id . '/requests',
                        $this->user['id']
                    ]);
                }
            }
            
            return json_encode([
                'success' => true,
                'message' => $status === 'pending' ? 'Join request sent' : 'Joined group successfully'
            ]);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to join group']);
    }
    
    public function leave() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
        
        // Check if user is the creator
        $stmt = $this->db->prepare("SELECT created_by FROM groups WHERE id = ?");
        $stmt->execute([$group_id]);
        $group = $stmt->fetch();
        
        if ($group && $group['created_by'] == $this->user['id']) {
            return json_encode(['success' => false, 'message' => 'You cannot leave a group you created']);
        }
        
        $stmt = $this->db->prepare("DELETE FROM group_members WHERE group_id = ? AND user_id = ?");
        $result = $stmt->execute([$group_id, $this->user['id']]);
        
        if ($result) {
            return json_encode(['success' => true, 'message' => 'Left group successfully']);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to leave group']);
    }
    
    public function getMembers() {
        $group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
        $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
        $limit = 20;
        $offset = ($page - 1) * $limit;
        
        $stmt = $this->db->prepare("
            SELECT u.id, u.username, u.full_name, u.profile_picture, 
                   gm.role, gm.joined_at, u.is_online, u.last_login
            FROM group_members gm
            INNER JOIN users u ON gm.user_id = u.id
            WHERE gm.group_id = ? AND gm.status = 'active'
            ORDER BY gm.role = 'admin' DESC, gm.joined_at ASC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$group_id, $limit, $offset]);
        $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($members as &$member) {
            $member['avatar'] = getProfilePicture($member['id']);
            $member['is_online'] = $this->isOnline($member['last_login']);
            $member['joined'] = date('M d, Y', strtotime($member['joined_at']));
        }
        
        return json_encode([
            'success' => true,
            'members' => $members
        ]);
    }
    
    public function getMessages() {
        $group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
        $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
        $limit = 20;
        $offset = ($page - 1) * $limit;
        
        $stmt = $this->db->prepare("
            SELECT gm.*, u.username, u.full_name, u.profile_picture
            FROM group_messages gm
            INNER JOIN users u ON gm.sender_id = u.id
            WHERE gm.group_id = ? AND gm.is_deleted = FALSE
            ORDER BY gm.created_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$group_id, $limit, $offset]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $messages = array_reverse($messages);
        
        foreach ($messages as &$msg) {
            $msg['avatar'] = getProfilePicture($msg['sender_id']);
            $msg['time'] = date('h:i A', strtotime($msg['created_at']));
            $msg['is_mine'] = $msg['sender_id'] == $this->user['id'];
            
            if ($msg['message_type'] !== 'text') {
                $msg['file_url'] = BASE_URL . 'assets/uploads/groups/' . $msg['file_path'];
            }
            
            if ($msg['is_pinned']) {
                $msg['pinned'] = true;
            }
            
            if ($msg['is_announcement']) {
                $msg['announcement'] = true;
            }
        }
        
        // Mark messages as read (update group_member last_read)
        $stmt = $this->db->prepare("
            UPDATE group_members 
            SET last_read = NOW() 
            WHERE group_id = ? AND user_id = ?
        ");
        $stmt->execute([$group_id, $this->user['id']]);
        
        return json_encode([
            'success' => true,
            'messages' => $messages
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
        
        $group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
        $content = isset($_POST['content']) ? trim($_POST['content']) : '';
        $is_announcement = isset($_POST['is_announcement']) ? true : false;
        $message_type = 'text';
        
        // Check if user is a member
        $stmt = $this->db->prepare("
            SELECT role FROM group_members 
            WHERE group_id = ? AND user_id = ? AND status = 'active'
        ");
        $stmt->execute([$group_id, $this->user['id']]);
        $membership = $stmt->fetch();
        
        if (!$membership) {
            return json_encode(['success' => false, 'message' => 'You are not a member of this group']);
        }
        
        // Only admins and moderators can make announcements
        if ($is_announcement && !in_array($membership['role'], ['admin', 'moderator'])) {
            return json_encode(['success' => false, 'message' => 'Only admins can make announcements']);
        }
        
        $file_path = null;
        if (isset($_FILES['file']) && $_FILES['file']['error'] === 0) {
            $upload_dir = GROUP_UPLOADS_PATH;
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($_FILES['file']['name']);
            $file_path = 'groups/' . $file_name;
            
            if (move_uploaded_file($_FILES['file']['tmp_name'], $upload_dir . $file_name)) {
                $message_type = 'file';
            }
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO group_messages (group_id, sender_id, content, message_type, file_path, is_announcement) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $result = $stmt->execute([
            $group_id, 
            $this->user['id'], 
            $content, 
            $message_type, 
            $file_path, 
            $is_announcement ? 1 : 0
        ]);
        
        if ($result) {
            $message_id = $this->db->lastInsertId();
            
            // Notify other members
            $stmt = $this->db->prepare("
                SELECT user_id FROM group_members 
                WHERE group_id = ? AND user_id != ? AND status = 'active'
            ");
            $stmt->execute([$group_id, $this->user['id']]);
            $members = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($members as $member_id) {
                $stmt = $this->db->prepare("
                    INSERT INTO notifications (user_id, type, message, link, sender_id) 
                    VALUES (?, 'message', ?, ?, ?)
                ");
                $stmt->execute([
                    $member_id,
                    'New message in ' . $this->getGroupName($group_id),
                    BASE_URL . 'groups/' . $group_id,
                    $this->user['id']
                ]);
            }
            
            return json_encode([
                'success' => true,
                'message_id' => $message_id
            ]);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to send message']);
    }
    
    public function pinMessage() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $message_id = isset($_POST['message_id']) ? (int)$_POST['message_id'] : 0;
        
        // Check if user is admin or moderator
        $stmt = $this->db->prepare("
            SELECT gm.role, gm.group_id 
            FROM group_messages gm
            INNER JOIN group_members gmm ON gm.group_id = gmm.group_id
            WHERE gm.id = ? AND gmm.user_id = ? AND gmm.status = 'active'
        ");
        $stmt->execute([$message_id, $this->user['id']]);
        $result = $stmt->fetch();
        
        if (!$result || !in_array($result['role'], ['admin', 'moderator'])) {
            return json_encode(['success' => false, 'message' => 'Unauthorized']);
        }
        
        // Toggle pin status
        $stmt = $this->db->prepare("
            UPDATE group_messages 
            SET is_pinned = NOT is_pinned 
            WHERE id = ?
        ");
        $stmt->execute([$message_id]);
        
        return json_encode(['success' => true]);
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
        
        // Check if user is the sender or admin/moderator
        $stmt = $this->db->prepare("
            SELECT gm.sender_id, gm.group_id, gmm.role 
            FROM group_messages gm
            INNER JOIN group_members gmm ON gm.group_id = gmm.group_id
            WHERE gm.id = ? AND gmm.user_id = ? AND gmm.status = 'active'
        ");
        $stmt->execute([$message_id, $this->user['id']]);
        $result = $stmt->fetch();
        
        if (!$result) {
            return json_encode(['success' => false, 'message' => 'Message not found']);
        }
        
        if ($result['sender_id'] != $this->user['id'] && !in_array($result['role'], ['admin', 'moderator'])) {
            return json_encode(['success' => false, 'message' => 'Unauthorized']);
        }
        
        $stmt = $this->db->prepare("UPDATE group_messages SET is_deleted = TRUE WHERE id = ?");
        $stmt->execute([$message_id]);
        
        return json_encode(['success' => true]);
    }
    
    public function manageMembers() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $action = isset($_POST['action_type']) ? $_POST['action_type'] : '';
        $group_id = isset($_POST['group_id']) ? (int)$_POST['group_id'] : 0;
        $target_user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        
        // Check if user is admin
        $stmt = $this->db->prepare("
            SELECT role FROM group_members 
            WHERE group_id = ? AND user_id = ? AND status = 'active'
        ");
        $stmt->execute([$group_id, $this->user['id']]);
        $membership = $stmt->fetch();
        
        if (!$membership || $membership['role'] !== 'admin') {
            return json_encode(['success' => false, 'message' => 'Unauthorized']);
        }
        
        switch ($action) {
            case 'approve':
                $stmt = $this->db->prepare("
                    UPDATE group_members 
                    SET status = 'active', role = 'member' 
                    WHERE group_id = ? AND user_id = ?
                ");
                $result = $stmt->execute([$group_id, $target_user_id]);
                break;
                
            case 'reject':
                $stmt = $this->db->prepare("
                    DELETE FROM group_members 
                    WHERE group_id = ? AND user_id = ?
                ");
                $result = $stmt->execute([$group_id, $target_user_id]);
                break;
                
            case 'remove':
                $stmt = $this->db->prepare("
                    DELETE FROM group_members 
                    WHERE group_id = ? AND user_id = ? AND role != 'admin'
                ");
                $result = $stmt->execute([$group_id, $target_user_id]);
                break;
                
            case 'promote':
                $stmt = $this->db->prepare("
                    UPDATE group_members 
                    SET role = 'admin' 
                    WHERE group_id = ? AND user_id = ?
                ");
                $result = $stmt->execute([$group_id, $target_user_id]);
                break;
                
            case 'demote':
                $stmt = $this->db->prepare("
                    UPDATE group_members 
                    SET role = 'member' 
                    WHERE group_id = ? AND user_id = ? AND role != 'admin'
                ");
                $result = $stmt->execute([$group_id, $target_user_id]);
                break;
                
            default:
                return json_encode(['success' => false, 'message' => 'Invalid action']);
        }
        
        if ($result) {
            return json_encode(['success' => true]);
        }
        
        return json_encode(['success' => false, 'message' => 'Action failed']);
    }
    
    private function handleGroupPicture($group_id, $file, $type) {
        $upload_dir = $type === 'profile' ? GROUP_PROFILE_PATH : GROUP_COVER_PATH;
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($file['name']);
        $file_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($file['tmp_name'], $file_path)) {
            $column = $type === 'profile' ? 'profile_picture' : 'cover_photo';
            $stmt = $this->db->prepare("UPDATE groups SET $column = ? WHERE id = ?");
            $stmt->execute([$file_name, $group_id]);
        }
    }
    
    private function getGroupName($group_id) {
        $stmt = $this->db->prepare("SELECT name FROM groups WHERE id = ?");
        $stmt->execute([$group_id]);
        return $stmt->fetchColumn();
    }
    
    private function isOnline($last_login) {
        $time = strtotime($last_login);
        return (time() - $time) < 300;
    }
}