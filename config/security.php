<?php
// File: config/security.php

class Security {
    private static $instance = null;
    private $csrf_tokens = [];
    
    private function __construct() {
        session_start();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    // CSRF Protection
    public function generateCSRFToken() {
        $token = bin2hex(random_bytes(32));
        $_SESSION['csrf_token'] = $token;
        return $token;
    }
    
    public function validateCSRFToken($token) {
        if (!isset($_SESSION['csrf_token']) || $_SESSION['csrf_token'] !== $token) {
            return false;
        }
        return true;
    }
    
    // XSS Protection
    public function sanitizeInput($input) {
        if (is_array($input)) {
            return array_map([$this, 'sanitizeInput'], $input);
        }
        return htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    
    // Output Sanitization
    public function sanitizeOutput($output) {
        if (is_array($output)) {
            return array_map([$this, 'sanitizeOutput'], $output);
        }
        return htmlspecialchars($output, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    
    // SQL Injection Prevention (using PDO prepared statements)
    public function prepareStatement($query, $params = []) {
        global $db;
        $stmt = $db->prepare($query);
        foreach ($params as $key => $value) {
            $stmt->bindParam($key, $value);
        }
        return $stmt;
    }
    
    // Password Hashing
    public function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
    }
    
    public function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    // Rate Limiting
    public function checkRateLimit($key, $limit = 60, $window = 60) {
        if (!isset($_SESSION['rate_limit'][$key])) {
            $_SESSION['rate_limit'][$key] = [
                'count' => 1,
                'time' => time()
            ];
            return true;
        }
        
        $data = &$_SESSION['rate_limit'][$key];
        if (time() - $data['time'] > $window) {
            $data['count'] = 1;
            $data['time'] = time();
            return true;
        }
        
        if ($data['count'] >= $limit) {
            return false;
        }
        
        $data['count']++;
        return true;
    }
    
    // Input Validation
    public function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    public function validatePhone($phone) {
        return preg_match('/^[\+\d\s\-\(\)]{10,20}$/', $phone);
    }
    
    public function validateUsername($username) {
        return preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username);
    }
    
    public function validatePassword($password) {
        if (strlen($password) < 8) return false;
        if (!preg_match('/[A-Z]/', $password)) return false;
        if (!preg_match('/[a-z]/', $password)) return false;
        if (!preg_match('/[0-9]/', $password)) return false;
        if (!preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) return false;
        return true;
    }
    
    // File Validation
    public function validateImage($file) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (!in_array($file['type'], $allowed_types)) {
            return false;
        }
        
        $image_info = getimagesize($file['tmp_name']);
        if ($image_info === false) {
            return false;
        }
        
        if ($file['size'] > UPLOAD_MAX_SIZE) {
            return false;
        }
        
        return true;
    }
    
    public function validateVideo($file) {
        $allowed_types = ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime'];
        if (!in_array($file['type'], $allowed_types)) {
            return false;
        }
        
        if ($file['size'] > UPLOAD_MAX_SIZE * 10) { // 100MB for videos
            return false;
        }
        
        return true;
    }
    
    // Session Management
    public function regenerateSession() {
        session_regenerate_id(true);
    }
    
    public function destroySession() {
        $_SESSION = [];
        session_unset();
        session_destroy();
        setcookie(session_name(), '', time() - 3600, '/');
    }
    
    // IP Address
    public function getClientIP() {
        $ipaddress = '';
        if (isset($_SERVER['HTTP_CLIENT_IP']))
            $ipaddress = $_SERVER['HTTP_CLIENT_IP'];
        else if(isset($_SERVER['HTTP_X_FORWARDED_FOR']))
            $ipaddress = $_SERVER['HTTP_X_FORWARDED_FOR'];
        else if(isset($_SERVER['HTTP_X_FORWARDED']))
            $ipaddress = $_SERVER['HTTP_X_FORWARDED'];
        else if(isset($_SERVER['HTTP_FORWARDED_FOR']))
            $ipaddress = $_SERVER['HTTP_FORWARDED_FOR'];
        else if(isset($_SERVER['HTTP_FORWARDED']))
            $ipaddress = $_SERVER['HTTP_FORWARDED'];
        else if(isset($_SERVER['REMOTE_ADDR']))
            $ipaddress = $_SERVER['REMOTE_ADDR'];
        else
            $ipaddress = 'UNKNOWN';
        return $ipaddress;
    }
}