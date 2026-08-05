<?php
// File: views/admin/dashboard.php
session_start();
require_once '../../includes/header.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . BASE_URL);
    exit;
}

// Get statistics
$db = $GLOBALS['db'];

// Total users
$stmt = $db->query("SELECT COUNT(*) FROM users");
$totalUsers = $stmt->fetchColumn();

// Total posts
$stmt = $db->query("SELECT COUNT(*) FROM posts");
$totalPosts = $stmt->fetchColumn();

// Total comments
$stmt = $db->query("SELECT COUNT(*) FROM comments");
$totalComments = $stmt->fetchColumn();

// Total products
$stmt = $db->query("SELECT COUNT(*) FROM products");
$totalProducts = $stmt->fetchColumn();

// Active users today
$stmt = $db->query("SELECT COUNT(*) FROM users WHERE last_login > DATE_SUB(NOW(), INTERVAL 24 HOUR)");
$activeUsers = $stmt->fetchColumn();

// Pending reports
$stmt = $db->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
$pendingReports = $stmt->fetchColumn();

// Recent activities
$stmt = $db->query("
    SELECT * FROM activity_logs 
    ORDER BY created_at DESC 
    LIMIT 10
");
$activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - KOS VIBES</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/style.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/admin.css" rel="stylesheet">
</head>
<body>
    <div class="admin-wrapper">
        <?php require_once 'includes/admin-nav.php'; ?>
        
        <div class="admin-content">
            <div class="container-fluid">
                <div class="admin-header">
                    <h1>Dashboard</h1>
                    <p>Welcome back, <?php echo $_SESSION['username']; ?>! Here's what's happening on KOS VIBES.</p>
                </div>
                
                <!-- Stats Cards -->
                <div class="row stats-row">
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-primary">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($totalUsers); ?></h3>
                                <p>Total Users</p>
                                <span class="stat-change text-success">
                                    <i class="fas fa-arrow-up"></i> <?php echo number_format($activeUsers); ?> active today
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-success">
                                <i class="fas fa-pen-fancy"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($totalPosts); ?></h3>
                                <p>Total Posts</p>
                                <span class="stat-change text-success">
                                    <i class="fas fa-arrow-up"></i> <?php echo number_format($totalComments); ?> comments
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-warning">
                                <i class="fas fa-store"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($totalProducts); ?></h3>
                                <p>Marketplace Items</p>
                                <span class="stat-change text-muted">Active listings</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-danger">
                                <i class="fas fa-flag"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($pendingReports); ?></h3>
                                <p>Pending Reports</p>
                                <span class="stat-change text-danger">
                                    <i class="fas fa-exclamation-circle"></i> Needs attention
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Charts Row -->
                <div class="row mt-4">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">User Activity</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="activityChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Recent Activities</h5>
                            </div>
                            <div class="card-body activity-feed">
                                <?php foreach ($activities as $activity): ?>
                                    <div class="activity-item">
                                        <div class="activity-icon">
                                            <i class="fas fa-circle text-primary"></i>
                                        </div>
                                        <div class="activity-content">
                                            <p><?php echo $activity['action']; ?></p>
                                            <small class="text-muted"><?php echo timeAgo($activity['created_at']); ?></small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title">Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="quick-actions">
                                    <button class="btn btn-primary" onclick="location.href='users.php'">
                                        <i class="fas fa-users"></i> Manage Users
                                    </button>
                                    <button class="btn btn-success" onclick="location.href='posts.php'">
                                        <i class="fas fa-pen"></i> Manage Posts
                                    </button>
                                    <button class="btn btn-warning" onclick="location.href='reports.php'">
                                        <i class="fas fa-flag"></i> View Reports
                                    </button>
                                    <button class="btn btn-info" onclick="location.href='backup.php'">
                                        <i class="fas fa-database"></i> Backup Database
                                    </button>
                                    <button class="btn btn-danger" onclick="location.href='settings.php'">
                                        <i class="fas fa-cog"></i> System Settings
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // Activity Chart
        const ctx = document.getElementById('activityChart').getContext('2d');
        const chart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Active Users',
                    data: [120, 150, 180, 200, 240, 190, 210],
                    borderColor: '#6c5ce7',
                    backgroundColor: 'rgba(108, 92, 231, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'New Posts',
                    data: [45, 60, 55, 70, 85, 65, 75],
                    borderColor: '#00b894',
                    backgroundColor: 'rgba(0, 184, 148, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    </script>
</body>
</html>