<?php
// File: views/admin/index.php
// KOS VIBES - Admin Panel Main Entry

session_start();
require_once '../../config/config.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ' . BASE_URL . 'auth/login');
    exit;
}

// Get database connection
global $db;

// Get statistics
$stats = [];

// Total users
$stmt = $db->query("SELECT COUNT(*) FROM users");
$stats['total_users'] = $stmt->fetchColumn();

// Active users (last 24 hours)
$stmt = $db->query("SELECT COUNT(*) FROM users WHERE last_login > DATE_SUB(NOW(), INTERVAL 24 HOUR)");
$stats['active_users'] = $stmt->fetchColumn();

// Total posts
$stmt = $db->query("SELECT COUNT(*) FROM posts");
$stats['total_posts'] = $stmt->fetchColumn();

// Total comments
$stmt = $db->query("SELECT COUNT(*) FROM comments");
$stats['total_comments'] = $stmt->fetchColumn();

// Total products
$stmt = $db->query("SELECT COUNT(*) FROM products");
$stats['total_products'] = $stmt->fetchColumn();

// Total groups
$stmt = $db->query("SELECT COUNT(*) FROM `groups`");
$stats['total_groups'] = $stmt->fetchColumn();

// Pending reports
$stmt = $db->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
$stats['pending_reports'] = $stmt->fetchColumn();

// Pending friend requests
$stmt = $db->query("SELECT COUNT(*) FROM friends WHERE status = 'pending'");
$stats['pending_requests'] = $stmt->fetchColumn();

// New users this week
$stmt = $db->query("SELECT COUNT(*) FROM users WHERE created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)");
$stats['new_users'] = $stmt->fetchColumn();

// Total messages
$stmt = $db->query("SELECT COUNT(*) FROM messages");
$stats['total_messages'] = $stmt->fetchColumn();

// Get recent activities
$stmt = $db->query("
    SELECT * FROM activity_logs 
    ORDER BY created_at DESC 
    LIMIT 10
");
$activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user growth data for chart (last 7 days)
$growthData = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE DATE(created_at) = ?");
    $stmt->execute([$date]);
    $growthData[$date] = (int)$stmt->fetchColumn();
}

// Get post activity data
$postData = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $stmt = $db->prepare("SELECT COUNT(*) FROM posts WHERE DATE(created_at) = ?");
    $stmt->execute([$date]);
    $postData[$date] = (int)$stmt->fetchColumn();
}

// Get top users (most posts)
$stmt = $db->query("
    SELECT u.id, u.username, u.full_name, u.profile_picture, COUNT(p.id) as post_count
    FROM users u
    LEFT JOIN posts p ON u.id = p.user_id
    GROUP BY u.id
    ORDER BY post_count DESC
    LIMIT 5
");
$topUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get server info
$serverInfo = [
    'php_version' => phpversion(),
    'mysql_version' => $db->query("SELECT VERSION()")->fetchColumn(),
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'server_time' => date('Y-m-d H:i:s'),
    'timezone' => date_default_timezone_get(),
    'memory_limit' => ini_get('memory_limit'),
    'upload_max_filesize' => ini_get('upload_max_filesize'),
    'post_max_size' => ini_get('post_max_size'),
    'max_execution_time' => ini_get('max_execution_time'),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - KOS VIBES</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/style.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/admin.css" rel="stylesheet">
    <meta name="csrf-token" content="<?php echo generateCSRFToken(); ?>">
</head>
<body>
    <div class="admin-wrapper">
        <?php require_once 'includes/admin-nav.php'; ?>
        
        <div class="admin-content">
            <div class="container-fluid">
                <!-- Header -->
                <div class="admin-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h1>Dashboard</h1>
                            <p class="text-muted">Welcome back, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Admin'); ?>! Here's what's happening on KOS VIBES.</p>
                        </div>
                        <div class="admin-header-actions">
                            <button class="btn btn-outline-primary" onclick="window.location.reload()">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                            <button class="btn btn-primary" onclick="window.location.href='<?php echo BASE_URL; ?>feed'">
                                <i class="fas fa-globe"></i> View Site
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Stats Cards -->
                <div class="row stats-row g-3 mb-4">
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-primary">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($stats['total_users']); ?></h3>
                                <p>Total Users</p>
                                <span class="stat-change text-success">
                                    <i class="fas fa-arrow-up"></i> <?php echo number_format($stats['active_users']); ?> active today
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
                                <h3><?php echo number_format($stats['total_posts']); ?></h3>
                                <p>Total Posts</p>
                                <span class="stat-change text-success">
                                    <i class="fas fa-comment"></i> <?php echo number_format($stats['total_comments']); ?> comments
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
                                <h3><?php echo number_format($stats['total_products']); ?></h3>
                                <p>Marketplace Items</p>
                                <span class="stat-change text-muted">
                                    <i class="fas fa-tag"></i> Active listings
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6">
                        <div class="stat-card">
                            <div class="stat-icon bg-danger">
                                <i class="fas fa-flag"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($stats['pending_reports']); ?></h3>
                                <p>Pending Reports</p>
                                <span class="stat-change <?php echo $stats['pending_reports'] > 0 ? 'text-danger' : 'text-success'; ?>">
                                    <i class="fas fa-<?php echo $stats['pending_reports'] > 0 ? 'exclamation-circle' : 'check-circle'; ?>"></i> 
                                    <?php echo $stats['pending_reports'] > 0 ? 'Needs attention' : 'All clear'; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Additional Stats -->
                <div class="row stats-row g-3 mb-4">
                    <div class="col-xl-2 col-lg-4 col-md-6">
                        <div class="stat-card stat-card-sm">
                            <div class="stat-icon bg-info">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($stats['new_users']); ?></h3>
                                <p>New Users (7d)</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-2 col-lg-4 col-md-6">
                        <div class="stat-card stat-card-sm">
                            <div class="stat-icon bg-secondary">
                                <i class="fas fa-user-friends"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($stats['pending_requests']); ?></h3>
                                <p>Friend Requests</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-2 col-lg-4 col-md-6">
                        <div class="stat-card stat-card-sm">
                            <div class="stat-icon bg-primary">
                                <i class="fas fa-comment-dots"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($stats['total_messages']); ?></h3>
                                <p>Total Messages</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-2 col-lg-4 col-md-6">
                        <div class="stat-card stat-card-sm">
                            <div class="stat-icon bg-success">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-info">
                                <h3><?php echo number_format($stats['total_groups']); ?></h3>
                                <p>Total Groups</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-4 col-lg-8 col-md-12">
                        <div class="stat-card stat-card-lg">
                            <div class="stat-info w-100">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <p>Server Status</p>
                                        <h6 class="mb-0 text-success"><i class="fas fa-circle"></i> Online</h6>
                                    </div>
                                    <div>
                                        <span class="badge bg-primary">v<?php echo APP_VERSION; ?></span>
                                    </div>
                                </div>
                                <div class="server-stats mt-2">
                                    <small class="text-muted">PHP <?php echo $serverInfo['php_version']; ?></small>
                                    <small class="text-muted">|</small>
                                    <small class="text-muted">MySQL <?php echo $serverInfo['mysql_version']; ?></small>
                                    <small class="text-muted">|</small>
                                    <small class="text-muted">Memory: <?php echo $serverInfo['memory_limit']; ?></small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Charts Row -->
                <div class="row g-3 mb-4">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-chart-line text-primary"></i> Activity Overview
                                </h5>
                                <div class="card-header-actions">
                                    <button class="btn btn-sm btn-outline-secondary" onclick="toggleChartType()">
                                        <i class="fas fa-chart-bar"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <canvas id="activityChart" height="250"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-trophy text-warning"></i> Top Contributors
                                </h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="top-users-list">
                                    <?php foreach ($topUsers as $index => $user): ?>
                                        <div class="top-user-item d-flex align-items-center p-3 border-bottom">
                                            <div class="top-user-rank me-3">
                                                <span class="badge <?php echo $index === 0 ? 'bg-warning' : ($index === 1 ? 'bg-secondary' : ($index === 2 ? 'bg-bronze' : 'bg-light')); ?>">
                                                    #<?php echo $index + 1; ?>
                                                </span>
                                            </div>
                                            <img src="<?php echo getProfilePicture($user['id']); ?>" 
                                                 class="rounded-circle" width="36" height="36" alt="Avatar">
                                            <div class="top-user-info ms-3 flex-grow-1">
                                                <div class="fw-semibold"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                                <small class="text-muted">@<?php echo htmlspecialchars($user['username']); ?></small>
                                            </div>
                                            <div class="top-user-stats">
                                                <span class="badge bg-primary"><?php echo $user['post_count']; ?> posts</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Activities & Quick Actions -->
                <div class="row g-3">
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-clock text-info"></i> Recent Activities
                                </h5>
                                <a href="logs.php" class="btn btn-sm btn-link">View All</a>
                            </div>
                            <div class="card-body activity-feed p-0">
                                <?php if (empty($activities)): ?>
                                    <div class="text-center py-4 text-muted">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                        <p>No recent activities</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($activities as $activity): ?>
                                        <div class="activity-item d-flex align-items-start p-3 border-bottom">
                                            <div class="activity-icon">
                                                <i class="fas fa-circle text-<?php echo $activity['type'] ?? 'primary'; ?>"></i>
                                            </div>
                                            <div class="activity-content flex-grow-1 ms-3">
                                                <p class="mb-0"><?php echo htmlspecialchars($activity['action']); ?></p>
                                                <small class="text-muted">
                                                    <i class="far fa-clock"></i> <?php echo timeAgo($activity['created_at']); ?>
                                                    <?php if (isset($activity['ip_address'])): ?>
                                                        <span class="ms-2"><i class="fas fa-map-pin"></i> <?php echo htmlspecialchars($activity['ip_address']); ?></span>
                                                    <?php endif; ?>
                                                </small>
                                            </div>
                                            <?php if (isset($activity['user_id']) && $activity['user_id']): ?>
                                                <a href="<?php echo BASE_URL; ?>admin/users.php?view=<?php echo $activity['user_id']; ?>" class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-user"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-bolt text-warning"></i> Quick Actions
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="quick-actions-grid">
                                    <a href="users.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-primary">
                                            <i class="fas fa-users"></i>
                                        </div>
                                        <span>Manage Users</span>
                                        <small><?php echo number_format($stats['total_users']); ?> users</small>
                                    </a>
                                    
                                    <a href="posts.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-success">
                                            <i class="fas fa-pen"></i>
                                        </div>
                                        <span>Manage Posts</span>
                                        <small><?php echo number_format($stats['total_posts']); ?> posts</small>
                                    </a>
                                    
                                    <a href="reports.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-danger">
                                            <i class="fas fa-flag"></i>
                                        </div>
                                        <span>View Reports</span>
                                        <small><?php echo number_format($stats['pending_reports']); ?> pending</small>
                                    </a>
                                    
                                    <a href="marketplace.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-warning">
                                            <i class="fas fa-store"></i>
                                        </div>
                                        <span>Marketplace</span>
                                        <small><?php echo number_format($stats['total_products']); ?> items</small>
                                    </a>
                                    
                                    <a href="groups.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-info">
                                            <i class="fas fa-users"></i>
                                        </div>
                                        <span>Groups</span>
                                        <small><?php echo number_format($stats['total_groups']); ?> groups</small>
                                    </a>
                                    
                                    <a href="settings.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-secondary">
                                            <i class="fas fa-cog"></i>
                                        </div>
                                        <span>Settings</span>
                                        <small>System configuration</small>
                                    </a>
                                    
                                    <a href="backup.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-dark">
                                            <i class="fas fa-database"></i>
                                        </div>
                                        <span>Backup</span>
                                        <small>Database backup</small>
                                    </a>
                                    
                                    <a href="analytics.php" class="quick-action-item">
                                        <div class="quick-action-icon bg-purple">
                                            <i class="fas fa-chart-pie"></i>
                                        </div>
                                        <span>Analytics</span>
                                        <small>Site statistics</small>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- System Info -->
                <div class="row mt-3">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-server"></i> System Information
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>PHP Version</label>
                                            <span><?php echo $serverInfo['php_version']; ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>MySQL Version</label>
                                            <span><?php echo $serverInfo['mysql_version']; ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>Server Time</label>
                                            <span><?php echo $serverInfo['server_time']; ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>Timezone</label>
                                            <span><?php echo $serverInfo['timezone']; ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>Memory Limit</label>
                                            <span><?php echo $serverInfo['memory_limit']; ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>Upload Max</label>
                                            <span><?php echo $serverInfo['upload_max_filesize']; ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>Post Max Size</label>
                                            <span><?php echo $serverInfo['post_max_size']; ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-3 col-sm-6">
                                        <div class="system-info-item">
                                            <label>Max Execution</label>
                                            <span><?php echo $serverInfo['max_execution_time']; ?>s</span>
                                        </div>
                                    </div>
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
    <script src="<?php echo BASE_URL; ?>assets/js/admin.js"></script>
    <script>
        // Activity Chart
        const ctx = document.getElementById('activityChart').getContext('2d');
        const labels = <?php echo json_encode(array_keys($growthData)); ?>;
        const userData = <?php echo json_encode(array_values($growthData)); ?>;
        const postData = <?php echo json_encode(array_values($postData)); ?>;
        
        let chartType = 'line';
        
        const chart = new Chart(ctx, {
            type: chartType,
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'New Users',
                        data: userData,
                        borderColor: '#6c5ce7',
                        backgroundColor: 'rgba(108, 92, 231, 0.1)',
                        tension: 0.4,
                        fill: true
                    },
                    {
                        label: 'New Posts',
                        data: postData,
                        borderColor: '#00b894',
                        backgroundColor: 'rgba(0, 184, 148, 0.1)',
                        tension: 0.4,
                        fill: true
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            boxWidth: 12,
                            padding: 20,
                            usePointStyle: true,
                            pointStyle: 'circle'
                        }
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                },
                interaction: {
                    intersect: false,
                    mode: 'index'
                }
            }
        });
        
        function toggleChartType() {
            chartType = chartType === 'line' ? 'bar' : 'line';
            chart.config.type = chartType;
            chart.update();
            
            // Update button icon
            const btn = document.querySelector('.card-header-actions .btn');
            if (btn) {
                btn.innerHTML = `<i class="fas fa-${chartType === 'line' ? 'chart-line' : 'chart-bar'}"></i>`;
            }
        }
        
        // Auto refresh stats every 60 seconds
        setInterval(function() {
            fetch('<?php echo BASE_URL; ?>api/admin.php?action=stats', {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update stats
                    document.querySelectorAll('.stat-card').forEach(card => {
                        const title = card.querySelector('p')?.textContent;
                        if (title === 'Total Users') {
                            const h3 = card.querySelector('h3');
                            if (h3) h3.textContent = formatNumber(data.total_users);
                        }
                        // Add more updates as needed
                    });
                }
            })
            .catch(error => console.error('Error refreshing stats:', error));
        }, 60000);
        
        function formatNumber(num) {
            if (num >= 1000000) return (num / 1000000).toFixed(1) + 'M';
            if (num >= 1000) return (num / 1000).toFixed(1) + 'K';
            return num.toString();
        }
    </script>
</body>
</html>