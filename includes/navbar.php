<?php
// File: includes/navbar.php
// KOS VIBES - Navigation Bar

$unread_count = isLoggedIn() ? getUnreadNotificationCount($_SESSION['user_id']) : 0;
$current_page = basename($_SERVER['PHP_SELF']);
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary kos-navbar sticky-top">
    <div class="container-fluid">
        <!-- Brand -->
        <a class="navbar-brand" href="<?php echo BASE_URL; ?>feed">
            <img src="<?php echo BASE_URL; ?>assets/images/logo-white.png" alt="KOS VIBES" height="32">
            <span class="brand-text">KOS VIBES</span>
        </a>

        <!-- Mobile Toggle -->
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarContent">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Navigation -->
        <div class="collapse navbar-collapse" id="navbarContent">
            <!-- Search Bar -->
            <div class="search-wrapper mx-3 d-none d-md-block">
                <form action="<?php echo BASE_URL; ?>search" method="GET" class="search-form">
                    <div class="input-group">
                        <span class="input-group-text bg-transparent border-0 text-light">
                            <i class="fas fa-search"></i>
                        </span>
                        <input type="text" name="q" class="form-control search-input" 
                               placeholder="Search KOS VIBES..." autocomplete="off">
                    </div>
                </form>
            </div>

            <!-- Navigation Links -->
            <ul class="navbar-nav ms-auto navbar-nav-scroll">
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'feed.php' ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>feed" title="Home">
                        <i class="fas fa-home"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'reels.php' ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>reels" title="Reels">
                        <i class="fas fa-video"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'stories.php' ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>stories" title="Stories">
                        <i class="fas fa-circle"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'messages.php' ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>messages" title="Messages">
                        <i class="fas fa-comment-dots"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'groups.php' ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>groups" title="Groups">
                        <i class="fas fa-users"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'marketplace.php' ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>marketplace" title="Marketplace">
                        <i class="fas fa-store"></i>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'notifications.php' ? 'active' : ''; ?>" 
                       href="<?php echo BASE_URL; ?>notifications" title="Notifications">
                        <i class="fas fa-bell"></i>
                        <?php if ($unread_count > 0): ?>
                            <span class="badge bg-danger notification-badge"><?php echo $unread_count > 99 ? '99+' : $unread_count; ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>

            <!-- Profile Dropdown -->
            <div class="dropdown ms-2">
                <button class="btn btn-link dropdown-toggle profile-dropdown p-0" data-bs-toggle="dropdown">
                    <img src="<?php echo getProfilePicture($_SESSION['user_id']); ?>" 
                         class="rounded-circle nav-avatar" alt="Profile" width="36" height="36">
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li>
                        <a class="dropdown-item" href="<?php echo BASE_URL; ?>profile/<?php echo $_SESSION['username']; ?>">
                            <i class="fas fa-user"></i> Profile
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="<?php echo BASE_URL; ?>profile/edit">
                            <i class="fas fa-edit"></i> Edit Profile
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="<?php echo BASE_URL; ?>settings">
                            <i class="fas fa-cog"></i> Settings
                        </a>
                    </li>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="<?php echo BASE_URL; ?>admin/">
                                <i class="fas fa-shield-alt text-primary"></i> Admin Panel
                            </a>
                        </li>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li>
                        <a class="dropdown-item" href="#" onclick="toggleTheme()">
                            <i class="fas fa-moon"></i> <span id="themeText">Dark Mode</span>
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item text-danger" href="<?php echo BASE_URL; ?>auth/logout">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</nav>

<style>
.kos-navbar {
    background: linear-gradient(135deg, #6c5ce7, #0984e3) !important;
    box-shadow: 0 2px 10px rgba(0,0,0,0.2);
    padding: 8px 0;
}

.navbar-brand {
    font-weight: 800;
    font-size: 1.2rem;
    color: white !important;
}

.brand-text {
    margin-left: 6px;
    letter-spacing: -0.5px;
}

.search-input {
    background: rgba(255,255,255,0.15);
    border: none;
    border-radius: 20px;
    color: white !important;
    padding: 6px 16px;
    width: 200px;
    backdrop-filter: blur(5px);
    font-size: 0.9rem;
}

.search-input::placeholder {
    color: rgba(255,255,255,0.7);
}

.search-input:focus {
    background: rgba(255,255,255,0.25);
    box-shadow: none;
}

.nav-link {
    color: rgba(255,255,255,0.8) !important;
    font-size: 1.1rem;
    padding: 6px 12px !important;
    border-radius: 8px;
    transition: all 0.3s ease;
    position: relative;
}

.nav-link:hover {
    color: white !important;
    background: rgba(255,255,255,0.1);
}

.nav-link.active {
    color: white !important;
    background: rgba(255,255,255,0.2);
}

.notification-badge {
    position: absolute;
    top: -2px;
    right: -2px;
    font-size: 0.55rem;
    padding: 2px 6px;
    border-radius: 10px;
    min-width: 18px;
}

.profile-dropdown {
    padding: 0;
    border: none;
}

.nav-avatar {
    border: 2px solid rgba(255,255,255,0.5);
    transition: border-color 0.3s ease;
    object-fit: cover;
}

.nav-avatar:hover {
    border-color: white;
}

.dropdown-item {
    padding: 8px 20px;
    transition: background 0.3s ease;
}

.dropdown-item:hover {
    background: #f0f0f0;
}

.dropdown-item i {
    width: 20px;
    text-align: center;
}

@media (max-width: 991px) {
    .search-wrapper {
        margin: 8px 0 !important;
    }
    .search-input {
        width: 100% !important;
    }
    .nav-link {
        padding: 8px 16px !important;
    }
}
</style>

<script>
function toggleTheme() {
    const body = document.body;
    const themeText = document.getElementById('themeText');
    body.classList.toggle('dark-theme');
    
    if (body.classList.contains('dark-theme')) {
        themeText.textContent = 'Light Mode';
        localStorage.setItem('theme', 'dark');
    } else {
        themeText.textContent = 'Dark Mode';
        localStorage.setItem('theme', 'light');
    }
}

// Load saved theme
document.addEventListener('DOMContentLoaded', function() {
    const savedTheme = localStorage.getItem('theme');
    if (savedTheme === 'dark') {
        document.body.classList.add('dark-theme');
        const themeText = document.getElementById('themeText');
        if (themeText) themeText.textContent = 'Light Mode';
    }
});
</script>