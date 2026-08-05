<?php
// File: config/config.php

// Application Configuration
define('APP_NAME', 'KOS VIBES');
define('APP_VERSION', '1.0.0');
define('APP_ENV', 'development'); // development, production

// URLs
define('BASE_URL', 'http://localhost/kos-vibes/');
define('ASSETS_URL', BASE_URL . 'assets/');
define('UPLOADS_URL', BASE_URL . 'assets/uploads/');

// Paths
define('ROOT_PATH', dirname(__DIR__) . '/');
define('ASSETS_PATH', ROOT_PATH . 'assets/');
define('UPLOADS_PATH', ASSETS_PATH . 'uploads/');
define('UPLOAD_MAX_SIZE', 10485760); // 10MB

// File Upload Paths
define('PROFILE_PICTURES_PATH', UPLOADS_PATH . 'profiles/');
define('POST_IMAGES_PATH', UPLOADS_PATH . 'posts/images/');
define('POST_VIDEOS_PATH', UPLOADS_PATH . 'posts/videos/');
define('STORY_PATH', UPLOADS_PATH . 'stories/');
define('REEL_PATH', UPLOADS_PATH . 'reels/');
define('MARKETPLACE_PATH', UPLOADS_PATH . 'marketplace/');
define('MESSAGES_PATH', UPLOADS_PATH . 'messages/');

// Security
define('CSRF_TOKEN_LENGTH', 32);
define('SESSION_LIFETIME', 3600 * 24 * 7); // 7 days
define('PASSWORD_MIN_LENGTH', 8);
define('PASSWORD_MAX_LENGTH', 255);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 minutes

// Email
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-email@gmail.com');
define('SMTP_PASSWORD', 'your-app-password');
define('SMTP_FROM_EMAIL', 'noreply@kosvibes.com');
define('SMTP_FROM_NAME', 'KOS VIBES');

// Features
define('ENABLE_DARK_MODE', true);
define('ENABLE_REELS', true);
define('ENABLE_STORIES', true);
define('ENABLE_MARKETPLACE', true);
define('ENABLE_GROUPS', true);
define('ENABLE_VIDEO_CALLS', false);
define('ENABLE_VOICE_CALLS', false);
define('ENABLE_2FA', false);
define('ENABLE_SOCIAL_LOGIN', false);

// Rate Limiting
define('RATE_LIMIT_REQUESTS', 60);
define('RATE_LIMIT_WINDOW', 60); // seconds

// Cache
define('CACHE_ENABLED', true);
define('CACHE_LIFETIME', 3600); // 1 hour
define('CACHE_PATH', ROOT_PATH . 'cache/');

// Debug
define('DEBUG_MODE', true);
define('DISPLAY_ERRORS', true);
define('LOG_ERRORS', true);
define('ERROR_LOG_PATH', ROOT_PATH . 'logs/error.log');

// Timezone
date_default_timezone_set('UTC');

// Session Configuration
ini_set('session.cookie_secure', APP_ENV === 'production' ? 1 : 0);
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Lax');
