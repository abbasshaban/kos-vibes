<?php
// File: includes/footer.php
// KOS VIBES - HTML Footer
?>
        </div> <!-- .main-content -->
        
        <!-- Footer -->
        <footer class="footer mt-auto py-4 bg-dark text-white-50">
            <div class="container">
                <div class="row">
                    <div class="col-md-4">
                        <h5>KOS VIBES</h5>
                        <p class="small">Connect. Share. Vibe. Your world, your vibes.</p>
                        <div class="social-links">
                            <a href="#" class="text-white-50 me-2"><i class="fab fa-facebook-f"></i></a>
                            <a href="#" class="text-white-50 me-2"><i class="fab fa-twitter"></i></a>
                            <a href="#" class="text-white-50 me-2"><i class="fab fa-instagram"></i></a>
                            <a href="#" class="text-white-50 me-2"><i class="fab fa-youtube"></i></a>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <h6>Platform</h6>
                        <ul class="list-unstyled small">
                            <li><a href="<?php echo BASE_URL; ?>feed" class="text-white-50 text-decoration-none">Feed</a></li>
                            <li><a href="<?php echo BASE_URL; ?>reels" class="text-white-50 text-decoration-none">Reels</a></li>
                            <li><a href="<?php echo BASE_URL; ?>stories" class="text-white-50 text-decoration-none">Stories</a></li>
                            <li><a href="<?php echo BASE_URL; ?>marketplace" class="text-white-50 text-decoration-none">Marketplace</a></li>
                        </ul>
                    </div>
                    <div class="col-md-2">
                        <h6>Company</h6>
                        <ul class="list-unstyled small">
                            <li><a href="#" class="text-white-50 text-decoration-none">About</a></li>
                            <li><a href="#" class="text-white-50 text-decoration-none">Careers</a></li>
                            <li><a href="#" class="text-white-50 text-decoration-none">Developers</a></li>
                            <li><a href="#" class="text-white-50 text-decoration-none">API</a></li>
                        </ul>
                    </div>
                    <div class="col-md-2">
                        <h6>Support</h6>
                        <ul class="list-unstyled small">
                            <li><a href="#" class="text-white-50 text-decoration-none">Help Center</a></li>
                            <li><a href="#" class="text-white-50 text-decoration-none">Privacy Policy</a></li>
                            <li><a href="#" class="text-white-50 text-decoration-none">Terms of Service</a></li>
                            <li><a href="#" class="text-white-50 text-decoration-none">Contact</a></li>
                        </ul>
                    </div>
                    <div class="col-md-2">
                        <h6>Account</h6>
                        <ul class="list-unstyled small">
                            <?php if (isLoggedIn()): ?>
                                <li><a href="<?php echo BASE_URL; ?>profile/<?php echo $_SESSION['username']; ?>" class="text-white-50 text-decoration-none">Profile</a></li>
                                <li><a href="<?php echo BASE_URL; ?>settings" class="text-white-50 text-decoration-none">Settings</a></li>
                                <li><a href="<?php echo BASE_URL; ?>auth/logout" class="text-white-50 text-decoration-none">Logout</a></li>
                            <?php else: ?>
                                <li><a href="<?php echo BASE_URL; ?>auth/login" class="text-white-50 text-decoration-none">Login</a></li>
                                <li><a href="<?php echo BASE_URL; ?>auth/register" class="text-white-50 text-decoration-none">Register</a></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
                <hr class="border-secondary">
                <div class="text-center small">
                    &copy; <?php echo date('Y'); ?> KOS VIBES. All rights reserved.
                </div>
            </div>
        </footer>
    </div> <!-- .main-wrapper -->
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <!-- Custom JS -->
    <script src="<?php echo BASE_URL; ?>assets/js/main.js"></script>
    
    <?php if (isLoggedIn()): ?>
        <script>
            // Initialize user data
            window.KOS = window.KOS || {};
            window.KOS.currentUser = {
                id: <?php echo $_SESSION['user_id']; ?>,
                username: '<?php echo $_SESSION['username']; ?>',
                full_name: '<?php echo addslashes($_SESSION['full_name'] ?? ''); ?>',
                role: '<?php echo $_SESSION['role'] ?? 'user'; ?>',
                avatar: '<?php echo getProfilePicture($_SESSION['user_id']); ?>'
            };
        </script>
    <?php endif; ?>
</body>
</html>