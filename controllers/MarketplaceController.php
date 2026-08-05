<?php
// File: controllers/MarketplaceController.php

class MarketplaceController {
    private $db;
    private $user;
    private $security;
    
    public function __construct($db, $user) {
        $this->db = $db;
        $this->user = $user;
        $this->security = Security::getInstance();
    }
    
    public function index() {
        require_once 'views/marketplace/index.php';
    }
    
    public function create() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
            if (!$this->security->validateCSRFToken($csrf_token)) {
                return json_encode(['success' => false, 'message' => 'Invalid security token']);
            }
            
            $title = isset($_POST['title']) ? trim($_POST['title']) : '';
            $description = isset($_POST['description']) ? trim($_POST['description']) : '';
            $price = isset($_POST['price']) ? (float)$_POST['price'] : 0;
            $original_price = isset($_POST['original_price']) ? (float)$_POST['original_price'] : null;
            $category_id = isset($_POST['category_id']) ? (int)$_POST['category_id'] : null;
            $condition = isset($_POST['condition']) ? $_POST['condition'] : 'good';
            $brand = isset($_POST['brand']) ? trim($_POST['brand']) : '';
            $warranty = isset($_POST['warranty']) ? trim($_POST['warranty']) : '';
            $is_negotiable = isset($_POST['is_negotiable']) ? true : false;
            $delivery_available = isset($_POST['delivery_available']) ? true : false;
            $pickup_available = isset($_POST['pickup_available']) ? true : false;
            $location = isset($_POST['location']) ? trim($_POST['location']) : '';
            $latitude = isset($_POST['latitude']) ? (float)$_POST['latitude'] : null;
            $longitude = isset($_POST['longitude']) ? (float)$_POST['longitude'] : null;
            
            if (empty($title) || $price <= 0) {
                return json_encode(['success' => false, 'message' => 'Title and price are required']);
            }
            
            $this->db->beginTransaction();
            
            try {
                $stmt = $this->db->prepare("
                    INSERT INTO products (
                        user_id, title, description, price, original_price, 
                        category_id, condition, brand, warranty, is_negotiable,
                        delivery_available, pickup_available, location, latitude, longitude
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $this->user['id'], $title, $description, $price, $original_price,
                    $category_id, $condition, $brand, $warranty, $is_negotiable,
                    $delivery_available, $pickup_available, $location, $latitude, $longitude
                ]);
                $product_id = $this->db->lastInsertId();
                
                // Handle images
                if (isset($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
                    $this->handleProductImages($product_id, $_FILES['images']);
                }
                
                $this->db->commit();
                
                return json_encode([
                    'success' => true,
                    'message' => 'Product listed successfully',
                    'product_id' => $product_id
                ]);
                
            } catch (Exception $e) {
                $this->db->rollBack();
                return json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
        }
        
        // Get categories
        $stmt = $this->db->query("SELECT * FROM categories WHERE parent_id IS NULL");
        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $csrf_token = $this->security->generateCSRFToken();
        require_once 'views/marketplace/create.php';
    }
    
    public function getProducts() {
        $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
        $limit = 12;
        $offset = ($page - 1) * $limit;
        
        $filters = [];
        $where = ["p.status = 'active'"];
        $params = [];
        
        if (isset($_POST['category_id']) && !empty($_POST['category_id'])) {
            $where[] = "p.category_id = ?";
            $params[] = (int)$_POST['category_id'];
        }
        
        if (isset($_POST['min_price']) && !empty($_POST['min_price'])) {
            $where[] = "p.price >= ?";
            $params[] = (float)$_POST['min_price'];
        }
        
        if (isset($_POST['max_price']) && !empty($_POST['max_price'])) {
            $where[] = "p.price <= ?";
            $params[] = (float)$_POST['max_price'];
        }
        
        if (isset($_POST['search']) && !empty($_POST['search'])) {
            $where[] = "(p.title LIKE ? OR p.description LIKE ?)";
            $search = '%' . $_POST['search'] . '%';
            $params[] = $search;
            $params[] = $search;
        }
        
        $where_clause = implode(' AND ', $where);
        $query = "
            SELECT p.*, u.username, u.full_name, u.profile_picture,
                   (SELECT COUNT(*) FROM product_images WHERE product_id = p.id AND is_primary = TRUE) as has_primary,
                   (SELECT image_path FROM product_images WHERE product_id = p.id ORDER BY is_primary DESC, order_position LIMIT 1) as primary_image,
                   (SELECT COUNT(*) FROM saved_products WHERE product_id = p.id) as saves,
                   (SELECT COUNT(*) FROM saved_products WHERE product_id = p.id AND user_id = ?) as user_saved
            FROM products p
            INNER JOIN users u ON p.user_id = u.id
            WHERE {$where_clause}
            ORDER BY p.created_at DESC
            LIMIT ? OFFSET ?
        ";
        
        $params = array_merge([$this->user['id']], $params, [$limit, $offset]);
        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($products as &$product) {
            $product['primary_image_url'] = $product['primary_image'] 
                ? BASE_URL . 'assets/uploads/marketplace/' . $product['primary_image'] 
                : BASE_URL . 'assets/images/no-image.png';
            $product['avatar'] = getProfilePicture($product['user_id']);
            $product['time_ago'] = $this->timeAgo($product['created_at']);
            $product['price_formatted'] = '$' . number_format($product['price'], 2);
            
            // Get all images
            $stmt = $this->db->prepare("
                SELECT image_path FROM product_images 
                WHERE product_id = ? 
                ORDER BY is_primary DESC, order_position
            ");
            $stmt->execute([$product['id']]);
            $product['images'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
        
        return json_encode([
            'success' => true,
            'products' => $products
        ]);
    }
    
    public function getProduct() {
        $product_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        
        $stmt = $this->db->prepare("
            SELECT p.*, u.username, u.full_name, u.profile_picture, u.is_verified,
                   (SELECT COUNT(*) FROM saved_products WHERE product_id = p.id) as saves,
                   (SELECT COUNT(*) FROM saved_products WHERE product_id = p.id AND user_id = ?) as user_saved,
                   (SELECT AVG(rating) FROM reviews WHERE product_id = p.id) as avg_rating,
                   (SELECT COUNT(*) FROM reviews WHERE product_id = p.id) as review_count
            FROM products p
            INNER JOIN users u ON p.user_id = u.id
            WHERE p.id = ?
        ");
        $stmt->execute([$this->user['id'], $product_id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$product) {
            return json_encode(['success' => false, 'message' => 'Product not found']);
        }
        
        // Get images
        $stmt = $this->db->prepare("
            SELECT image_path FROM product_images 
            WHERE product_id = ? 
            ORDER BY is_primary DESC, order_position
        ");
        $stmt->execute([$product_id]);
        $product['images'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $product['primary_image_url'] = !empty($product['images']) 
            ? BASE_URL . 'assets/uploads/marketplace/' . $product['images'][0] 
            : BASE_URL . 'assets/images/no-image.png';
        
        // Get reviews
        $stmt = $this->db->prepare("
            SELECT r.*, u.username, u.full_name, u.profile_picture 
            FROM reviews r
            INNER JOIN users u ON r.user_id = u.id
            WHERE r.product_id = ?
            ORDER BY r.created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$product_id]);
        $product['reviews'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($product['reviews'] as &$review) {
            $review['avatar'] = getProfilePicture($review['user_id']);
            $review['time_ago'] = $this->timeAgo($review['created_at']);
        }
        
        $product['avatar'] = getProfilePicture($product['user_id']);
        $product['price_formatted'] = '$' . number_format($product['price'], 2);
        $product['original_price_formatted'] = $product['original_price'] ? '$' . number_format($product['original_price'], 2) : null;
        $product['time_ago'] = $this->timeAgo($product['created_at']);
        $product['avg_rating'] = $product['avg_rating'] ? round($product['avg_rating'], 1) : 0;
        
        return json_encode([
            'success' => true,
            'product' => $product
        ]);
    }
    
    public function saveProduct() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
        
        // Check if already saved
        $stmt = $this->db->prepare("
            SELECT id FROM saved_products WHERE user_id = ? AND product_id = ?
        ");
        $stmt->execute([$this->user['id'], $product_id]);
        $existing = $stmt->fetch();
        
        if ($existing) {
            $stmt = $this->db->prepare("DELETE FROM saved_products WHERE id = ?");
            $stmt->execute([$existing['id']]);
            $saved = false;
        } else {
            $stmt = $this->db->prepare("
                INSERT INTO saved_products (user_id, product_id) 
                VALUES (?, ?)
            ");
            $stmt->execute([$this->user['id'], $product_id]);
            $saved = true;
            
            // Update favorites count
            $stmt = $this->db->prepare("UPDATE products SET favorites = favorites + 1 WHERE id = ?");
            $stmt->execute([$product_id]);
        }
        
        return json_encode([
            'success' => true,
            'saved' => $saved
        ]);
    }
    
    public function review() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
        $rating = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;
        $review_text = isset($_POST['review_text']) ? trim($_POST['review_text']) : '';
        
        if ($rating < 1 || $rating > 5) {
            return json_encode(['success' => false, 'message' => 'Invalid rating']);
        }
        
        // Check if user has purchased this product
        $stmt = $this->db->prepare("
            SELECT id FROM orders 
            WHERE product_id = ? AND buyer_id = ? AND status = 'delivered'
        ");
        $stmt->execute([$product_id, $this->user['id']]);
        
        if (!$stmt->fetch()) {
            return json_encode(['success' => false, 'message' => 'You can only review products you have purchased']);
        }
        
        // Check if already reviewed
        $stmt = $this->db->prepare("
            SELECT id FROM reviews WHERE product_id = ? AND user_id = ?
        ");
        $stmt->execute([$product_id, $this->user['id']]);
        
        if ($stmt->fetch()) {
            return json_encode(['success' => false, 'message' => 'You already reviewed this product']);
        }
        
        $stmt = $this->db->prepare("
            INSERT INTO reviews (product_id, user_id, rating, review_text) 
            VALUES (?, ?, ?, ?)
        ");
        $result = $stmt->execute([$product_id, $this->user['id'], $rating, $review_text]);
        
        if ($result) {
            return json_encode(['success' => true, 'message' => 'Review added successfully']);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to add review']);
    }
    
    public function purchase() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return json_encode(['success' => false, 'message' => 'Invalid request method']);
        }
        
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        if (!$this->security->validateCSRFToken($csrf_token)) {
            return json_encode(['success' => false, 'message' => 'Invalid security token']);
        }
        
        $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
        $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;
        $shipping_address = isset($_POST['shipping_address']) ? trim($_POST['shipping_address']) : '';
        $notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
        
        // Get product details
        $stmt = $this->db->prepare("
            SELECT user_id, price, title FROM products WHERE id = ? AND status = 'active'
        ");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();
        
        if (!$product) {
            return json_encode(['success' => false, 'message' => 'Product not found or unavailable']);
        }
        
        if ($product['user_id'] == $this->user['id']) {
            return json_encode(['success' => false, 'message' => 'You cannot buy your own product']);
        }
        
        $total_price = $product['price'] * $quantity;
        
        $stmt = $this->db->prepare("
            INSERT INTO orders (
                product_id, buyer_id, seller_id, quantity, total_price, 
                shipping_address, payment_status, notes
            ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
        ");
        $result = $stmt->execute([
            $product_id,
            $this->user['id'],
            $product['user_id'],
            $quantity,
            $total_price,
            $shipping_address,
            $notes
        ]);
        
        if ($result) {
            // Notify seller
            $stmt = $this->db->prepare("
                INSERT INTO notifications (user_id, type, message, link, sender_id) 
                VALUES (?, 'marketplace', ?, ?, ?)
            ");
            $stmt->execute([
                $product['user_id'],
                $this->user['username'] . ' wants to purchase your product: ' . $product['title'],
                BASE_URL . 'marketplace/orders',
                $this->user['id']
            ]);
            
            return json_encode([
                'success' => true,
                'message' => 'Order placed successfully! The seller will contact you shortly.'
            ]);
        }
        
        return json_encode(['success' => false, 'message' => 'Failed to place order']);
    }
    
    public function getOrders() {
        $type = isset($_GET['type']) ? $_GET['type'] : 'buying'; // buying or selling
        
        if ($type === 'buying') {
            $stmt = $this->db->prepare("
                SELECT o.*, p.title, p.price, u.username, u.full_name, u.profile_picture
                FROM orders o
                INNER JOIN products p ON o.product_id = p.id
                INNER JOIN users u ON o.seller_id = u.id
                WHERE o.buyer_id = ?
                ORDER BY o.created_at DESC
            ");
        } else {
            $stmt = $this->db->prepare("
                SELECT o.*, p.title, p.price, u.username, u.full_name, u.profile_picture
                FROM orders o
                INNER JOIN products p ON o.product_id = p.id
                INNER JOIN users u ON o.buyer_id = u.id
                WHERE o.seller_id = ?
                ORDER BY o.created_at DESC
            ");
        }
        
        $stmt->execute([$this->user['id']]);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($orders as &$order) {
            $order['avatar'] = getProfilePicture($type === 'buying' ? $order['seller_id'] : $order['buyer_id']);
            $order['time_ago'] = $this->timeAgo($order['created_at']);
            $order['total_price_formatted'] = '$' . number_format($order['total_price'], 2);
            
            $status_classes = [
                'pending' => 'warning',
                'confirmed' => 'info',
                'shipped' => 'primary',
                'delivered' => 'success',
                'cancelled' => 'danger',
                'refunded' => 'secondary'
            ];
            $order['status_class'] = $status_classes[$order['status']] ?? 'secondary';
        }
        
        return json_encode([
            'success' => true,
            'orders' => $orders
        ]);
    }
    
    private function handleProductImages($product_id, $images) {
        $upload_dir = MARKETPLACE_PATH;
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        foreach ($images['tmp_name'] as $key => $tmp_name) {
            if ($images['error'][$key] === 0) {
                $file_name = time() . '_' . rand(1000, 9999) . '_' . basename($images['name'][$key]);
                $file_path = $upload_dir . $file_name;
                
                if (move_uploaded_file($tmp_name, $file_path)) {
                    $is_primary = $key === 0 ? 1 : 0;
                    $stmt = $this->db->prepare("
                        INSERT INTO product_images (product_id, image_path, is_primary, order_position) 
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt->execute([$product_id, $file_name, $is_primary, $key]);
                }
            }
        }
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