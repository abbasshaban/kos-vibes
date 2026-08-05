<?php
// File: index.php

// Load configuration
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'config/security.php';
require_once 'includes/functions.php';
require_once 'includes/validation.php';

// Start session
session_start();

// Database connection
try {
    $pdo = new PDO(
        "mysql:host={$dbConfig['host']};dbname={$dbConfig['database']};charset={$dbConfig['charset']}",
        $dbConfig['username'],
        $dbConfig['password'],
        $dbConfig['options']
    );
    $db = $pdo;
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}

// Routing
$url = isset($_GET['url']) ? rtrim($_GET['url'], '/') : '';
$urlParts = explode('/', $url);
$controller = isset($urlParts[0]) && !empty($urlParts[0]) ? $urlParts[0] : 'home';
$action = isset($urlParts[1]) ? $urlParts[1] : 'index';
$params = array_slice($urlParts, 2);

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);
$currentUser = null;

if ($isLoggedIn) {
    $currentUser = getUserById($_SESSION['user_id']);
    if (!$currentUser) {
        session_destroy();
        $isLoggedIn = false;
        header('Location: ' . BASE_URL . 'auth/login');
        exit;
    }
}

// Public routes (no login required)
$publicRoutes = ['auth/login', 'auth/register', 'auth/forgot-password', 'auth/reset-password', 'home'];

$currentRoute = $controller . '/' . $action;
$isPublicRoute = in_array($currentRoute, $publicRoutes) || 
                ($controller === 'auth' && in_array($action, ['login', 'register', 'forgot-password', 'reset-password'])) ||
                $controller === 'home';

// If not logged in and trying to access protected route
if (!$isLoggedIn && !$isPublicRoute) {
    header('Location: ' . BASE_URL . 'auth/login');
    exit;
}

// Load appropriate controller
switch ($controller) {
    case 'auth':
        require_once 'controllers/AuthController.php';
        $controllerObj = new AuthController($db);
        break;
    case 'profile':
        require_once 'controllers/UserController.php';
        $controllerObj = new UserController($db, $currentUser);
        break;
    case 'feed':
        require_once 'controllers/PostController.php';
        $controllerObj = new PostController($db, $currentUser);
        break;
    case 'messages':
        require_once 'controllers/ChatController.php';
        $controllerObj = new ChatController($db, $currentUser);
        break;
    case 'groups':
        require_once 'controllers/GroupController.php';
        $controllerObj = new GroupController($db, $currentUser);
        break;
    case 'stories':
        require_once 'controllers/StoryController.php';
        $controllerObj = new StoryController($db, $currentUser);
        break;
    case 'reels':
        require_once 'controllers/ReelController.php';
        $controllerObj = new ReelController($db, $currentUser);
        break;
    case 'marketplace':
        require_once 'controllers/MarketplaceController.php';
        $controllerObj = new MarketplaceController($db, $currentUser);
        break;
    case 'notifications':
        require_once 'controllers/NotificationController.php';
        $controllerObj = new NotificationController($db, $currentUser);
        break;
    case 'search':
        require_once 'controllers/SearchController.php';
        $controllerObj = new SearchController($db, $currentUser);
        break;
    case 'admin':
        require_once 'controllers/AdminController.php';
        $controllerObj = new AdminController($db, $currentUser);
        break;
    default:
        require_once 'controllers/HomeController.php';
        $controllerObj = new HomeController($db, $currentUser);
        break;
}

// Call the action method
if (method_exists($controllerObj, $action)) {
    $controllerObj->$action($params);
} else {
    // 404 Not Found
    header('HTTP/1.0 404 Not Found');
    require_once 'views/errors/404.php';
}