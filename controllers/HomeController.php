<?php
// File: controllers/HomeController.php

class HomeController {
    private $db;
    private $user;
    
    public function __construct($db, $user = null) {
        $this->db = $db;
        $this->user = $user;
    }
    
    public function index() {
        // If user is logged in, redirect to feed
        if (isset($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . 'feed');
            exit;
        }
        
        // Show landing page
        require_once 'views/home.php';
    }
}