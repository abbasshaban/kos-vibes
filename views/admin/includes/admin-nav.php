<?php
// File: views/admin/includes/admin-nav.php
// KOS VIBES - Admin Navigation

$current_page = basename($_SERVER['PHP_SELF']);
?>
<nav class="admin-sidebar" id="adminSidebar">
    <div class="admin-sidebar-brand">
        <img src="<?php echo BASE_URL; ?>assets/images/logo-white.png" alt="KOS VIBES">
        <div>
            <h3>KOS VIBES</h3>
            <small>Admin Panel</small>
        </div>
    </div>
    
    <div class="admin-sidebar-nav">
        <div class="nav-section">Main</div>
        <a href="<?php echo BASE_URL; ?>admin/" class="nav-link <?php echo $current_page === 'index.php' ? 'active' : ''; ?>">
            <i class="fas fa-chart-pie"></i> Dashboard
        </a>
        <a href="<?php echo BASE_URL; ?>admin/users.php" class="nav-link <?php echo $current_page === 'users.php' ? 'active' : ''; ?>">
            <i class="fas fa-users"></i> Users
            <span class="badge"><?php echo getTotalUsers(); ?></span>
        </a>
        <a href="<?php echo BASE_URL; ?>admin/posts.php" class="nav-link <?php echo $current_page === 'posts.php' ? 'active' : ''; ?>">
            <i class="fas fa-pen-fancy"></i> Posts
            <span class="badge"><?php echo getTotalPosts(); ?></span>
        </a>
        <a href="<?php echo BASE_URL; ?>admin/comments.php" class="nav-link <?php echo $current_page === 'comments.php' ? 'active' : ''; ?>">
            <i class="fas fa-comments"></i> Comments
            <span class="badge"><?php echo getTotalComments(); ?></span>
        </a>
        
        <div class="nav-section">Content</div>
        <a href="<?php echo BASE_URL; ?>admin/groups.php" class="nav-link <?php echo $current_page === 'groups.php' ? 'active' : ''; ?>">
            <i class="fas fa-users-cog"></i> Groups
            <span class="badge"><?php echo getTotalGroups(); ?></span>
        </a>
        <a href="<?php echo BASE_URL; ?>admin/marketplace.php" class="nav-link <?php echo $current_page === 'marketplace.php' ? 'active' : ''; ?>">
            <i class="fas fa-store"></i> Marketplace
            <span class="badge"><?php echo getTotalProducts(); ?></span>
        </a>
        <a href="<?php echo BASE_URL; ?>admin/reports.php" class="nav-link <?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
            <i class="fas fa-flag"></i> Reports
            <span class="badge bg-danger"><?php echo getPendingReports(); ?></span>
        </a>
        
        <div class="nav-section">System</div>
        <a href="<?php echo BASE_URL; ?>admin/settings.php" class="nav-link <?php echo $current_page === 'settings.php' ? 'active' : ''; ?>">
            <i class="fas fa-cog"></i> Settings
        </a>
        <a href="<?php echo BASE_URL; ?>admin/backup.php" class="nav-link <?php echo $current_page === 'backup.php' ? 'active' : ''; ?>">
            <i class="fas fa-database"></i> Backup
        </a>
        <a href="<?php echo BASE_URL; ?>admin/logs.php" class="nav-link <?php echo $current_page === 'logs.php' ? 'active' : ''; ?>">
            <i class="fas fa-history"></i> Logs
        </a>
        
        <div class="nav-section">Account</div>
        <a href="<?php echo BASE_URL; ?>profile/<?php echo $_SESSION['username']; ?>" class="nav-link">
            <i class="fas fa-user-circle"></i> My Profile
        </a>
        <a href="<?php echo BASE_URL; ?>auth/logout" class="nav-link text-danger">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
</nav>

<!-- Mobile Sidebar Toggle -->
<button class="admin-sidebar-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<style>
.admin-sidebar-toggle {
    display: none;
    position: fixed;
    bottom: 20px;
    left: 20px;
    z-index: 999;
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: var(--primary-color);
    color: white;
    border: none;
    box-shadow: 0 4px 15px rgba(108, 92, 231, 0.4);
    font-size: 1.2rem;
    cursor: pointer;
    transition: all 0.3s ease;
}

.admin-sidebar-toggle:hover {
    transform: scale(1.1);
}

@media (max-width: 992px) {
    .admin-sidebar-toggle {
        display: flex;
        align-items: center;
        justify-content: center;
    }
}
</style>

<script>
function toggleSidebar() {
    const sidebar = document.getElementById('adminSidebar');
    sidebar.classList.toggle('show');
}
</script>

<?php
// Helper functions for navigation badges
function getTotalUsers() {
    global $db;
    $stmt = $db->query("SELECT COUNT(*) FROM users");
    return $stmt->fetchColumn();
}

function getTotalPosts() {
    global $db;
    $stmt = $db->query("SELECT COUNT(*) FROM posts");
    return $stmt->fetchColumn();
}

function getTotalComments() {
    global $db;
    $stmt = $db->query("SELECT COUNT(*) FROM comments");
    return $stmt->fetchColumn();
}

function getTotalGroups() {
    global $db;
    $stmt = $db->query("SELECT COUNT(*) FROM `groups`");
    return $stmt->fetchColumn();
}

function getTotalProducts() {
    global $db;
    $stmt = $db->query("SELECT COUNT(*) FROM products");
    return $stmt->fetchColumn();
}

function getPendingReports() {
    global $db;
    $stmt = $db->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'");
    return $stmt->fetchColumn();
}
?>