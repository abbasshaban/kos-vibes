<?php
// File: views/home.php
// KOS VIBES - Landing Page
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KOS VIBES - Connect. Share. Vibe.</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/style.css" rel="stylesheet">
    <style>
        .hero-section {
            min-height: 100vh;
            background: linear-gradient(135deg, #6c5ce7 0%, #0984e3 100%);
            display: flex;
            align-items: center;
            padding: 80px 0;
            color: white;
        }
        .hero-title {
            font-size: 3.5rem;
            font-weight: 900;
            margin-bottom: 20px;
        }
        .hero-subtitle {
            font-size: 1.2rem;
            opacity: 0.9;
            margin-bottom: 30px;
        }
        .feature-card {
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 16px;
            padding: 30px;
            transition: all 0.3s ease;
            color: white;
        }
        .feature-card:hover {
            transform: translateY(-8px);
            background: rgba(255,255,255,0.2);
        }
        .feature-icon {
            font-size: 2.5rem;
            margin-bottom: 16px;
        }
        .cta-btn {
            padding: 14px 40px;
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: 50px;
            background: white;
            color: #6c5ce7;
            border: none;
            transition: all 0.3s ease;
        }
        .cta-btn:hover {
            transform: scale(1.05);
            box-shadow: 0 8px 30px rgba(0,0,0,0.2);
            color: #6c5ce7;
        }
        .stats-section {
            padding: 60px 0;
            background: var(--body-bg);
        }
        .stat-number {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary-color);
        }
        .stat-label {
            color: var(--text-muted);
            font-size: 1rem;
        }
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.2rem;
            }
            .hero-section {
                padding: 40px 0;
                text-align: center;
            }
            .feature-card {
                margin-bottom: 16px;
            }
        }
    </style>
</head>
<body>
    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-lg-6">
                    <img src="<?php echo BASE_URL; ?>assets/images/logo-white.png" alt="KOS VIBES" height="60" class="mb-4">
                    <h1 class="hero-title">Connect. Share. Vibe.</h1>
                    <p class="hero-subtitle">
                        Welcome to KOS VIBES - the ultimate social media platform where you can connect with friends, 
                        share your moments, and vibe with the community.
                    </p>
                    <div class="d-flex gap-3 flex-wrap">
                        <a href="<?php echo BASE_URL; ?>auth/register" class="btn cta-btn">
                            <i class="fas fa-user-plus"></i> Get Started
                        </a>
                        <a href="<?php echo BASE_URL; ?>auth/login" class="btn btn-outline-light btn-lg rounded-pill px-4">
                            <i class="fas fa-sign-in-alt"></i> Sign In
                        </a>
                    </div>
                </div>
                <div class="col-lg-6 d-none d-lg-block">
                    <div class="row g-4">
                        <div class="col-6">
                            <div class="feature-card">
                                <div class="feature-icon"><i class="fas fa-users"></i></div>
                                <h5>Connect</h5>
                                <p class="small">Connect with friends and family around the world</p>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="feature-card">
                                <div class="feature-icon"><i class="fas fa-share-alt"></i></div>
                                <h5>Share</h5>
                                <p class="small">Share your moments with photos, videos, and stories</p>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="feature-card">
                                <div class="feature-icon"><i class="fas fa-comment-dots"></i></div>
                                <h5>Chat</h5>
                                <p class="small">Real-time messaging with friends and groups</p>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="feature-card">
                                <div class="feature-icon"><i class="fas fa-store"></i></div>
                                <h5>Marketplace</h5>
                                <p class="small">Buy and sell items in your community</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="py-5">
        <div class="container">
            <h2 class="text-center mb-5">Everything you need in one place</h2>
            <div class="row g-4">
                <div class="col-md-3 col-6">
                    <div class="text-center">
                        <i class="fas fa-newspaper text-primary fa-3x mb-3"></i>
                        <h6>Feed</h6>
                        <p class="small text-muted">Stay updated with posts from friends</p>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="text-center">
                        <i class="fas fa-video text-success fa-3x mb-3"></i>
                        <h6>Reels</h6>
                        <p class="small text-muted">Watch and create short videos</p>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="text-center">
                        <i class="fas fa-circle text-warning fa-3x mb-3"></i>
                        <h6>Stories</h6>
                        <p class="small text-muted">Share your day with stories</p>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="text-center">
                        <i class="fas fa-users text-info fa-3x mb-3"></i>
                        <h6>Groups</h6>
                        <p class="small text-muted">Connect with communities</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Stats Section -->
    <section class="stats-section">
        <div class="container">
            <div class="row text-center g-4">
                <div class="col-md-3 col-6">
                    <div class="stat-number">1M+</div>
                    <div class="stat-label">Active Users</div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-number">10M+</div>
                    <div class="stat-label">Posts Shared</div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-number">5M+</div>
                    <div class="stat-label">Messages Sent</div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-number">100K+</div>
                    <div class="stat-label">Groups Created</div>
                </div>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="py-5 bg-primary text-white">
        <div class="container text-center">
            <h2 class="mb-3">Ready to join the community?</h2>
            <p class="mb-4 opacity-75">Create your account today and start connecting with people around the world.</p>
            <a href="<?php echo BASE_URL; ?>auth/register" class="btn btn-light btn-lg rounded-pill px-5">
                <i class="fas fa-user-plus"></i> Sign Up Now
            </a>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg-dark text-white-50 py-4">
        <div class="container text-center">
            <p class="mb-0">&copy; <?php echo date('Y'); ?> KOS VIBES. All rights reserved.</p>
            <div class="mt-2">
                <a href="#" class="text-white-50 me-3">Privacy Policy</a>
                <a href="#" class="text-white-50 me-3">Terms of Service</a>
                <a href="#" class="text-white-50">Contact</a>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>