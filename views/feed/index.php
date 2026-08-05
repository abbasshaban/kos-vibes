<?php
// File: views/feed/index.php
session_start();
require_once 'includes/header.php';
require_once 'includes/navbar.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feed - KOS VIBES</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/style.css" rel="stylesheet">
    <link href="<?php echo BASE_URL; ?>assets/css/feed.css" rel="stylesheet">
</head>
<body>
    <div class="feed-container">
        <div class="container-fluid">
            <div class="row">
                <!-- Left Sidebar -->
                <div class="col-lg-3 d-none d-lg-block">
                    <?php require_once 'includes/sidebar-left.php'; ?>
                </div>

                <!-- Main Feed -->
                <div class="col-lg-6 col-md-8 col-12">
                    <!-- Create Post -->
                    <div class="card create-post-card fade-in">
                        <div class="card-body">
                            <div class="create-post-header">
                                <img src="<?php echo getProfilePicture($_SESSION['user_id']); ?>" 
                                     class="rounded-circle post-avatar" alt="Avatar">
                                <input type="text" class="form-control post-input" 
                                       placeholder="What's on your mind, <?php echo $_SESSION['username']; ?>?" 
                                       data-bs-toggle="modal" data-bs-target="#createPostModal">
                            </div>
                            <hr>
                            <div class="create-post-actions">
                                <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#createPostModal">
                                    <i class="fas fa-image text-success"></i> Photo/Video
                                </button>
                                <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#createPostModal">
                                    <i class="fas fa-smile text-warning"></i> Feeling
                                </button>
                                <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#createPostModal">
                                    <i class="fas fa-map-marker-alt text-danger"></i> Check in
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Feed Posts -->
                    <div id="feedContainer">
                        <!-- Posts will be loaded here via AJAX -->
                        <div class="text-center loading-spinner">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                        </div>
                    </div>

                    <!-- Load More Button -->
                    <div class="text-center load-more-container">
                        <button id="loadMoreBtn" class="btn btn-outline-primary load-more-btn">
                            <i class="fas fa-chevron-down"></i> Load More
                        </button>
                    </div>
                </div>

                <!-- Right Sidebar -->
                <div class="col-lg-3 d-none d-lg-block">
                    <?php require_once 'includes/sidebar-right.php'; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Post Modal -->
    <div class="modal fade" id="createPostModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Create Post</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="createPostForm" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                        
                        <div class="post-user-info">
                            <img src="<?php echo getProfilePicture($_SESSION['user_id']); ?>" 
                                 class="rounded-circle" width="40" height="40" alt="Avatar">
                            <div>
                                <strong><?php echo $_SESSION['username']; ?></strong>
                                <span class="text-muted">Public</span>
                            </div>
                        </div>

                        <div class="form-group">
                            <textarea name="content" class="form-control post-textarea" 
                                      rows="3" placeholder="What's on your mind?"></textarea>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Add to your post</label>
                            <div class="post-add-options">
                                <button type="button" class="btn btn-light" onclick="document.getElementById('postImages').click()">
                                    <i class="fas fa-image text-success"></i> Photo/Video
                                </button>
                                <input type="file" id="postImages" name="images[]" multiple accept="image/*,video/*" style="display:none">
                                <button type="button" class="btn btn-light" onclick="document.getElementById('postGif').click()">
                                    <i class="fas fa-file-image text-danger"></i> GIF
                                </button>
                                <input type="file" id="postGif" name="gif" accept="image/gif" style="display:none">
                                <button type="button" class="btn btn-light" onclick="addPoll()">
                                    <i class="fas fa-poll text-info"></i> Poll
                                </button>
                                <button type="button" class="btn btn-light" onclick="addEvent()">
                                    <i class="fas fa-calendar-alt text-primary"></i> Event
                                </button>
                            </div>
                        </div>

                        <div id="mediaPreview" class="mt-2"></div>
                        <div id="pollContainer" style="display:none" class="mt-2">
                            <div class="poll-options">
                                <input type="text" class="form-control mb-1" placeholder="Option 1" name="poll_option_1">
                                <input type="text" class="form-control mb-1" placeholder="Option 2" name="poll_option_2">
                                <input type="text" class="form-control mb-1" placeholder="Option 3 (Optional)" name="poll_option_3">
                            </div>
                        </div>
                        <div id="eventContainer" style="display:none" class="mt-2">
                            <input type="text" class="form-control mb-1" placeholder="Event Title" name="event_title">
                            <input type="datetime-local" class="form-control mb-1" placeholder="Event Date" name="event_date">
                            <input type="text" class="form-control mb-1" placeholder="Event Location" name="event_location">
                        </div>

                        <div class="post-privacy">
                            <label>Privacy</label>
                            <select name="visibility" class="form-select">
                                <option value="public">Public</option>
                                <option value="friends">Friends</option>
                                <option value="only_me">Only Me</option>
                            </select>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 mt-3 post-submit-btn">
                            <i class="fas fa-paper-plane"></i> Post
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="<?php echo BASE_URL; ?>assets/js/feed.js"></script>
    <script>
        let page = 1;
        let loading = false;
        let hasMore = true;

        // Load posts on page load
        $(document).ready(function() {
            loadPosts();
        });

        function loadPosts() {
            if (loading || !hasMore) return;
            loading = true;
            
            $('#feedContainer .loading-spinner').show();
            
            $.ajax({
                url: '<?php echo BASE_URL; ?>api/posts.php?action=get',
                type: 'POST',
                data: {
                    page: page,
                    csrf_token: '<?php echo generateCSRFToken(); ?>'
                },
                dataType: 'json',
                success: function(response) {
                    loading = false;
                    $('#feedContainer .loading-spinner').hide();
                    
                    if (response.success) {
                        if (response.posts.length > 0) {
                            response.posts.forEach(post => {
                                $('#feedContainer').append(createPostHTML(post));
                            });
                            page++;
                            hasMore = response.has_more;
                        } else {
                            hasMore = false;
                            $('#feedContainer').append('<p class="text-center text-muted">No more posts to load</p>');
                        }
                    } else {
                        showToast(response.message, 'error');
                    }
                },
                error: function() {
                    loading = false;
                    $('#feedContainer .loading-spinner').hide();
                    showToast('Error loading posts', 'error');
                }
            });
        }

        function createPostHTML(post) {
            return `
                <div class="card post-card fade-in" data-post-id="${post.id}">
                    <div class="card-body">
                        <div class="post-header">
                            <img src="${post.avatar}" class="rounded-circle post-avatar" alt="Avatar">
                            <div class="post-user-info">
                                <strong>${post.username}</strong>
                                <span class="text-muted">${post.time_ago}</span>
                            </div>
                            <div class="post-options">
                                <button class="btn btn-sm btn-light" onclick="togglePostOptions(${post.id})">
                                    <i class="fas fa-ellipsis-h"></i>
                                </button>
                            </div>
                        </div>
                        <div class="post-content">${post.content}</div>
                        ${post.media ? `<div class="post-media">${post.media}</div>` : ''}
                        <div class="post-actions">
                            <button class="btn btn-sm btn-light like-btn" onclick="toggleLike(${post.id})">
                                <i class="far fa-heart"></i> <span class="like-count">${post.likes}</span>
                            </button>
                            <button class="btn btn-sm btn-light" onclick="showComments(${post.id})">
                                <i class="far fa-comment"></i> <span class="comment-count">${post.comments}</span>
                            </button>
                            <button class="btn btn-sm btn-light" onclick="sharePost(${post.id})">
                                <i class="far fa-share-square"></i> <span class="share-count">${post.shares}</span>
                            </button>
                        </div>
                        <div class="post-comments" id="comments-${post.id}" style="display:none">
                            <div class="comment-input">
                                <input type="text" class="form-control" placeholder="Write a comment..." 
                                       onkeypress="if(event.keyCode==13) addComment(${post.id}, this.value)">
                            </div>
                            <div class="comment-list"></div>
                        </div>
                    </div>
                </div>
            `;
        }

        // Load more posts on scroll
        $(window).scroll(function() {
            if ($(window).scrollTop() + $(window).height() >= $(document).height() - 200) {
                loadPosts();
            }
        });

        // Create post via AJAX
        $('#createPostForm').on('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const submitBtn = $(this).find('.post-submit-btn');
            submitBtn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Posting...');
            
            $.ajax({
                url: '<?php echo BASE_URL; ?>api/posts.php?action=create',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function(response) {
                    if (response.success) {
                        showToast('Post created successfully!', 'success');
                        $('#createPostModal').modal('hide');
                        $('#createPostForm')[0].reset();
                        $('#mediaPreview').empty();
                        // Refresh feed
                        page = 1;
                        hasMore = true;
                        $('#feedContainer').empty();
                        loadPosts();
                    } else {
                        showToast(response.message, 'error');
                    }
                },
                error: function() {
                    showToast('Error creating post', 'error');
                },
                complete: function() {
                    submitBtn.prop('disabled', false).html('<i class="fas fa-paper-plane"></i> Post');
                }
            });
        });

        function addPoll() {
            $('#pollContainer').toggle();
        }

        function addEvent() {
            $('#eventContainer').toggle();
        }

        // Image preview
        $('#postImages').on('change', function() {
            const preview = $('#mediaPreview');
            preview.empty();
            const files = this.files;
            for (let i = 0; i < files.length; i++) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.append(`
                        <div class="media-preview-item">
                            <img src="${e.target.result}" class="img-thumbnail" style="max-width: 100px; max-height: 100px;">
                            <button type="button" class="btn btn-danger btn-sm remove-media" data-index="${i}">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    `);
                };
                reader.readAsDataURL(files[i]);
            }
        });

        $(document).on('click', '.remove-media', function() {
            const index = $(this).data('index');
            const input = document.getElementById('postImages');
            const dt = new DataTransfer();
            for (let i = 0; i < input.files.length; i++) {
                if (i !== index) dt.items.add(input.files[i]);
            }
            input.files = dt.files;
            $(this).closest('.media-preview-item').remove();
        });

        function showToast(message, type = 'success') {
            const toast = $(`
                <div class="toast align-items-center text-white bg-${type}" role="alert" aria-live="assertive" aria-atomic="true">
                    <div class="d-flex">
                        <div class="toast-body">
                            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
                            ${message}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `);
            
            const container = $('#toastContainer');
            if (!container.length) {
                $('body').append('<div id="toastContainer" class="toast-container position-fixed bottom-0 end-0 p-3"></div>');
            }
            
            $('#toastContainer').append(toast);
            const bsToast = new bootstrap.Toast(toast[0], { autohide: true, delay: 3000 });
            bsToast.show();
        }
    </script>
</body>
</html>