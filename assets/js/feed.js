// File: assets/js/feed.js
// KOS VIBES - Feed JavaScript

(function() {
    'use strict';
    
    // ============================================
    // FEED STATE
    // ============================================
    const feedState = {
        page: 1,
        hasMore: true,
        isLoading: false,
        posts: [],
        lastPostId: null,
        newPostCount: 0
    };
    
    // ============================================
    // INITIALIZATION
    // ============================================
    function init() {
        loadPosts();
        setupEventListeners();
        setupInfiniteScroll();
        setupReactionListeners();
    }
    
    // ============================================
    // LOAD POSTS
    // ============================================
    function loadPosts() {
        if (feedState.isLoading || !feedState.hasMore) return;
        
        feedState.isLoading = true;
        showLoading();
        
        const data = new FormData();
        data.append('page', feedState.page);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'posts.php?action=get', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            feedState.isLoading = false;
            hideLoading();
            
            if (data.success) {
                if (data.posts && data.posts.length > 0) {
                    data.posts.forEach(post => {
                        appendPost(post);
                        feedState.posts.push(post);
                    });
                    feedState.page++;
                    feedState.hasMore = data.has_more;
                    feedState.lastPostId = data.posts[data.posts.length - 1].id;
                } else {
                    feedState.hasMore = false;
                    showNoMorePosts();
                }
            } else {
                showToast(data.message || 'Failed to load posts', 'error');
            }
        })
        .catch(error => {
            feedState.isLoading = false;
            hideLoading();
            console.error('Error loading posts:', error);
            showToast('Error loading posts', 'error');
        });
    }
    
    // ============================================
    // APPEND POST
    // ============================================
    function appendPost(post) {
        const container = document.getElementById('feedContainer');
        if (!container) return;
        
        const postHTML = createPostHTML(post);
        const tempDiv = document.createElement('div');
        tempDiv.innerHTML = postHTML;
        const postElement = tempDiv.firstElementChild;
        
        // Add with animation
        postElement.style.opacity = '0';
        postElement.style.transform = 'translateY(20px)';
        container.appendChild(postElement);
        
        requestAnimationFrame(() => {
            postElement.style.transition = 'all 0.5s ease';
            postElement.style.opacity = '1';
            postElement.style.transform = 'translateY(0)';
        });
        
        // Lazy load images
        const images = postElement.querySelectorAll('img[data-src]');
        images.forEach(img => {
            img.src = img.dataset.src;
            img.removeAttribute('data-src');
        });
    }
    
    // ============================================
    // CREATE POST HTML
    // ============================================
    function createPostHTML(post) {
        const isLiked = post.user_liked ? 'liked' : '';
        const likeIcon = post.user_liked ? 'fas' : 'far';
        
        let mediaHTML = '';
        if (post.media && post.media.length > 0) {
            if (post.media.length === 1) {
                const media = post.media[0];
                if (media.media_type === 'video') {
                    mediaHTML = `
                        <video controls poster="${KOS.assetsUrl}images/video-poster.jpg">
                            <source src="${KOS.baseUrl}assets/uploads/${media.file_path}" type="video/mp4">
                        </video>
                    `;
                } else {
                    mediaHTML = `<img src="${KOS.baseUrl}assets/uploads/${media.file_path}" alt="Post image" loading="lazy">`;
                }
            } else {
                const gridClass = post.media.length <= 2 ? 'grid-2' : 'grid-3';
                mediaHTML = `<div class="media-grid ${gridClass}">`;
                post.media.forEach(media => {
                    if (media.media_type === 'video') {
                        mediaHTML += `
                            <video controls>
                                <source src="${KOS.baseUrl}assets/uploads/${media.file_path}" type="video/mp4">
                            </video>
                        `;
                    } else {
                        mediaHTML += `<img src="${KOS.baseUrl}assets/uploads/${media.file_path}" alt="Post image" loading="lazy">`;
                    }
                });
                mediaHTML += '</div>';
            }
        }
        
        let pollHTML = '';
        if (post.post_type === 'poll' && post.poll_data) {
            const pollData = typeof post.poll_data === 'string' ? JSON.parse(post.poll_data) : post.poll_data;
            const totalVotes = pollData.votes.reduce((a, b) => a + b, 0);
            pollHTML = `<div class="poll-container">`;
            pollData.options.forEach((option, index) => {
                const voteCount = pollData.votes[index] || 0;
                const percentage = totalVotes > 0 ? (voteCount / totalVotes * 100) : 0;
                pollHTML += `
                    <div class="poll-option" data-poll-id="${post.id}" data-option-index="${index}">
                        <button class="poll-btn" onclick="votePoll(${post.id}, ${index})">
                            <span class="poll-text">${escapeHtml(option)}</span>
                            <span class="poll-percentage">${Math.round(percentage)}%</span>
                        </button>
                        <div class="poll-bar" style="width:${percentage}%"></div>
                        <span class="poll-votes">${voteCount} votes</span>
                    </div>
                `;
            });
            pollHTML += `<div class="poll-total">${totalVotes} total votes</div></div>`;
        }
        
        let eventHTML = '';
        if (post.post_type === 'event' && post.event_data) {
            const eventData = typeof post.event_data === 'string' ? JSON.parse(post.event_data) : post.event_data;
            eventHTML = `
                <div class="event-container">
                    <div class="event-icon"><i class="fas fa-calendar-alt"></i></div>
                    <div class="event-details">
                        <h6>${escapeHtml(eventData.title)}</h6>
                        <p><i class="fas fa-clock"></i> ${new Date(eventData.date).toLocaleString()}</p>
                        ${eventData.location ? `<p><i class="fas fa-map-marker-alt"></i> ${escapeHtml(eventData.location)}</p>` : ''}
                    </div>
                </div>
            `;
        }
        
        return `
            <div class="card post-card fade-in" data-post-id="${post.id}" data-user-id="${post.user_id}">
                <div class="card-body">
                    <div class="post-header">
                        <a href="${KOS.baseUrl}profile/${post.username}" class="post-avatar-link">
                            <img src="${post.avatar}" class="rounded-circle post-avatar" alt="${escapeHtml(post.username)}">
                        </a>
                        <div class="post-user-info">
                            <div class="post-user-name">
                                <a href="${KOS.baseUrl}profile/${post.username}">
                                    <strong>${escapeHtml(post.full_name)}</strong>
                                </a>
                                ${post.is_verified ? '<i class="fas fa-check-circle text-primary" title="Verified"></i>' : ''}
                            </div>
                            <div class="post-meta">
                                <span class="text-muted">@${escapeHtml(post.username)}</span>
                                <span class="text-muted">·</span>
                                <span class="text-muted">${timeAgo(post.created_at)}</span>
                                <span class="post-privacy-badge">
                                    <i class="fas fa-${post.visibility === 'public' ? 'globe' : post.visibility === 'friends' ? 'users' : 'lock'}"></i>
                                </span>
                            </div>
                        </div>
                        <div class="post-options-dropdown">
                            <button class="btn btn-sm btn-light" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-ellipsis-h"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="#" onclick="savePost(${post.id})">
                                    <i class="fas fa-bookmark"></i> Save
                                </a></li>
                                <li><a class="dropdown-item" href="#" onclick="copyPostLink(${post.id})">
                                    <i class="fas fa-link"></i> Copy Link
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item text-danger" href="#" onclick="reportPost(${post.id})">
                                    <i class="fas fa-flag"></i> Report
                                </a></li>
                                ${parseInt(post.user_id) === parseInt(KOS.currentUser?.id) ? `
                                    <li><a class="dropdown-item" href="#" onclick="editPost(${post.id})">
                                        <i class="fas fa-edit"></i> Edit
                                    </a></li>
                                    <li><a class="dropdown-item text-danger" href="#" onclick="deletePost(${post.id})">
                                        <i class="fas fa-trash"></i> Delete
                                    </a></li>
                                ` : ''}
                            </ul>
                        </div>
                    </div>
                    
                    <div class="post-content">
                        ${escapeHtml(post.content)}
                    </div>
                    
                    ${mediaHTML ? `<div class="post-media">${mediaHTML}</div>` : ''}
                    
                    ${pollHTML}
                    ${eventHTML}
                    
                    <div class="post-actions">
                        <button class="btn btn-sm btn-light like-btn ${isLiked}" onclick="toggleLike(${post.id})">
                            <i class="${likeIcon} fa-heart"></i>
                            <span class="like-count">${formatNumber(post.likes || 0)}</span>
                        </button>
                        <button class="btn btn-sm btn-light" onclick="toggleComments(${post.id})">
                            <i class="far fa-comment"></i>
                            <span class="comment-count">${formatNumber(post.comments || 0)}</span>
                        </button>
                        <button class="btn btn-sm btn-light" onclick="sharePost(${post.id})">
                            <i class="far fa-share-square"></i>
                            <span class="share-count">${formatNumber(post.shares || 0)}</span>
                        </button>
                        <button class="btn btn-sm btn-light save-btn ${post.saved ? 'saved' : ''}" onclick="savePost(${post.id})">
                            <i class="${post.saved ? 'fas' : 'far'} fa-bookmark"></i>
                            <span class="save-count">${formatNumber(post.saves || 0)}</span>
                        </button>
                    </div>
                    
                    <div class="post-comments" id="comments-${post.id}" style="display:none">
                        <div class="comment-input">
                            <img src="${KOS.currentUser?.avatar || KOS.assetsUrl + 'images/default-avatar.png'}" class="comment-avatar" alt="Your avatar">
                            <input type="text" class="form-control" placeholder="Write a comment..." 
                                   onkeypress="if(event.keyCode==13) addComment(${post.id}, this.value)">
                            <button class="btn btn-primary btn-sm" onclick="addComment(${post.id}, this.previousElementSibling.value)">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                        <div class="comment-list" id="comment-list-${post.id}">
                            ${post.comments_data ? post.comments_data.map(comment => createCommentHTML(comment)).join('') : ''}
                        </div>
                        ${post.comments > 5 ? `
                            <button class="btn btn-sm btn-link load-more-comments" onclick="loadMoreComments(${post.id})">
                                View all ${post.comments} comments
                            </button>
                        ` : ''}
                    </div>
                </div>
            </div>
        `;
    }
    
    // ============================================
    // CREATE COMMENT HTML
    // ============================================
    function createCommentHTML(comment) {
        return `
            <div class="comment-item" data-comment-id="${comment.id}">
                <a href="${KOS.baseUrl}profile/${comment.username}" class="comment-avatar-link">
                    <img src="${comment.profile_picture ? KOS.baseUrl + 'assets/uploads/profiles/' + comment.profile_picture : KOS.assetsUrl + 'images/default-avatar.png'}" 
                         class="comment-avatar" alt="${escapeHtml(comment.username)}">
                </a>
                <div class="comment-content">
                    <div class="comment-header">
                        <a href="${KOS.baseUrl}profile/${comment.username}">
                            <strong>${escapeHtml(comment.username)}</strong>
                        </a>
                        <span class="comment-time">${timeAgo(comment.created_at)}</span>
                    </div>
                    <p>${escapeHtml(comment.content)}</p>
                    <div class="comment-actions">
                        <button class="btn btn-sm btn-link" onclick="likeComment(${comment.id})">
                            <i class="far fa-heart"></i> <span class="like-count">${comment.likes || 0}</span>
                        </button>
                        <button class="btn btn-sm btn-link" onclick="replyComment(${comment.id})">
                            <i class="far fa-reply"></i> Reply
                        </button>
                        ${parseInt(comment.user_id) === parseInt(KOS.currentUser?.id) ? `
                            <button class="btn btn-sm btn-link text-danger" onclick="deleteComment(${comment.id})">
                                <i class="far fa-trash-alt"></i> Delete
                            </button>
                        ` : ''}
                    </div>
                    ${comment.replies && comment.replies.length > 0 ? `
                        <div class="comment-replies">
                            ${comment.replies.map(reply => createCommentHTML(reply)).join('')}
                        </div>
                    ` : ''}
                </div>
            </div>
        `;
    }
    
    // ============================================
    // TOGGLE LIKE
    // ============================================
    window.toggleLike = function(postId) {
        const post = document.querySelector(`.post-card[data-post-id="${postId}"]`);
        if (!post) return;
        
        const likeBtn = post.querySelector('.like-btn');
        const likeCount = post.querySelector('.like-count');
        const isLiked = likeBtn.classList.contains('liked');
        
        // Optimistic update
        likeBtn.classList.toggle('liked');
        const icon = likeBtn.querySelector('i');
        icon.className = isLiked ? 'far fa-heart' : 'fas fa-heart';
        const currentCount = parseInt(likeCount.textContent.replace(/[KMB]/g, '')) || 0;
        likeCount.textContent = formatNumber(isLiked ? currentCount - 1 : currentCount + 1);
        
        const data = new FormData();
        data.append('post_id', postId);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'posts.php?action=like', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                likeCount.textContent = formatNumber(data.count);
            } else {
                // Revert on error
                likeBtn.classList.toggle('liked');
                const icon = likeBtn.querySelector('i');
                icon.className = isLiked ? 'fas fa-heart' : 'far fa-heart';
                likeCount.textContent = formatNumber(currentCount);
                showToast(data.message || 'Failed to like post', 'error');
            }
        })
        .catch(error => {
            console.error('Error toggling like:', error);
            // Revert on error
            likeBtn.classList.toggle('liked');
            const icon = likeBtn.querySelector('i');
            icon.className = isLiked ? 'fas fa-heart' : 'far fa-heart';
            likeCount.textContent = formatNumber(currentCount);
        });
    };
    
    // ============================================
    // TOGGLE COMMENTS
    // ============================================
    window.toggleComments = function(postId) {
        const commentsContainer = document.getElementById(`comments-${postId}`);
        if (!commentsContainer) return;
        
        const isVisible = commentsContainer.style.display !== 'none';
        commentsContainer.style.display = isVisible ? 'none' : 'block';
        
        if (!isVisible) {
            // Load comments if not loaded
            const commentList = document.getElementById(`comment-list-${postId}`);
            if (commentList && commentList.children.length === 0) {
                loadComments(postId);
            }
        }
    };
    
    // ============================================
    // ADD COMMENT
    // ============================================
    window.addComment = function(postId, content) {
        if (!content || !content.trim()) {
            showToast('Please enter a comment', 'warning');
            return;
        }
        
        const data = new FormData();
        data.append('post_id', postId);
        data.append('content', content.trim());
        data.append('csrf_token', KOS.csrfToken);
        
        const commentInput = document.querySelector(`#comments-${postId} .comment-input input`);
        const commentBtn = document.querySelector(`#comments-${postId} .comment-input .btn`);
        if (commentInput) commentInput.disabled = true;
        if (commentBtn) commentBtn.disabled = true;
        
        fetch(KOS.apiUrl + 'posts.php?action=comment', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const commentList = document.getElementById(`comment-list-${postId}`);
                if (commentList) {
                    const commentHTML = createCommentHTML(data.comment);
                    const tempDiv = document.createElement('div');
                    tempDiv.innerHTML = commentHTML;
                    const commentElement = tempDiv.firstElementChild;
                    commentElement.style.opacity = '0';
                    commentElement.style.transform = 'translateY(-20px)';
                    commentList.prepend(commentElement);
                    
                    requestAnimationFrame(() => {
                        commentElement.style.transition = 'all 0.3s ease';
                        commentElement.style.opacity = '1';
                        commentElement.style.transform = 'translateY(0)';
                    });
                }
                
                // Update comment count
                const commentCount = document.querySelector(`.post-card[data-post-id="${postId}"] .comment-count`);
                if (commentCount) {
                    const currentCount = parseInt(commentCount.textContent.replace(/[KMB]/g, '')) || 0;
                    commentCount.textContent = formatNumber(currentCount + 1);
                }
                
                // Clear input
                if (commentInput) {
                    commentInput.value = '';
                    commentInput.disabled = false;
                }
                if (commentBtn) commentBtn.disabled = false;
                
                showToast('Comment added!', 'success');
            } else {
                showToast(data.message || 'Failed to add comment', 'error');
                if (commentInput) commentInput.disabled = false;
                if (commentBtn) commentBtn.disabled = false;
            }
        })
        .catch(error => {
            console.error('Error adding comment:', error);
            showToast('Error adding comment', 'error');
            if (commentInput) commentInput.disabled = false;
            if (commentBtn) commentBtn.disabled = false;
        });
    };
    
    // ============================================
    // LOAD COMMENTS
    // ============================================
    function loadComments(postId) {
        const commentList = document.getElementById(`comment-list-${postId}`);
        if (!commentList) return;
        
        commentList.innerHTML = createSkeleton(3, 'comment');
        
        fetch(KOS.apiUrl + 'posts.php?action=get_comments&post_id=' + postId, {
            method: 'GET',
            headers: {
                'X-CSRF-TOKEN': KOS.csrfToken
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                commentList.innerHTML = '';
                data.comments.forEach(comment => {
                    commentList.innerHTML += createCommentHTML(comment);
                });
            } else {
                commentList.innerHTML = '<p class="text-muted text-center">No comments yet</p>';
            }
        })
        .catch(error => {
            console.error('Error loading comments:', error);
            commentList.innerHTML = '<p class="text-muted text-center">Failed to load comments</p>';
        });
    }
    
    // ============================================
    // LOAD MORE COMMENTS
    // ============================================
    window.loadMoreComments = function(postId) {
        // Implementation for loading more comments
        console.log('Load more comments for post:', postId);
    };
    
    // ============================================
    // SHARE POST
    // ============================================
    window.sharePost = function(postId) {
        const url = `${KOS.baseUrl}post/${postId}`;
        if (navigator.share) {
            navigator.share({
                title: 'Check out this post on KOS VIBES',
                url: url
            }).catch(() => {});
        } else {
            copyToClipboard(url);
        }
    };
    
    // ============================================
    // SAVE POST
    // ============================================
    window.savePost = function(postId) {
        const post = document.querySelector(`.post-card[data-post-id="${postId}"]`);
        if (!post) return;
        
        const saveBtn = post.querySelector('.save-btn');
        const saveCount = post.querySelector('.save-count');
        const isSaved = saveBtn.classList.contains('saved');
        
        const data = new FormData();
        data.append('post_id', postId);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'posts.php?action=save', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                saveBtn.classList.toggle('saved');
                const icon = saveBtn.querySelector('i');
                icon.className = data.saved ? 'fas fa-bookmark' : 'far fa-bookmark';
                const currentCount = parseInt(saveCount.textContent.replace(/[KMB]/g, '')) || 0;
                saveCount.textContent = formatNumber(data.saved ? currentCount + 1 : currentCount - 1);
                showToast(data.saved ? 'Post saved!' : 'Post unsaved', 'success');
            } else {
                showToast(data.message || 'Failed to save post', 'error');
            }
        })
        .catch(error => {
            console.error('Error saving post:', error);
            showToast('Error saving post', 'error');
        });
    };
    
    // ============================================
    // COPY POST LINK
    // ============================================
    window.copyPostLink = function(postId) {
        const url = `${KOS.baseUrl}post/${postId}`;
        copyToClipboard(url);
    };
    
    // ============================================
    // REPORT POST
    // ============================================
    window.reportPost = function(postId) {
        // Show report modal
        const reportModal = document.getElementById('reportModal');
        if (reportModal) {
            document.getElementById('report_post_id').value = postId;
            openModal('reportModal');
        } else {
            // Create a simple prompt
            const reason = prompt('Please describe why you are reporting this post:');
            if (reason) {
                const data = new FormData();
                data.append('post_id', postId);
                data.append('reason', reason);
                data.append('csrf_token', KOS.csrfToken);
                
                fetch(KOS.apiUrl + 'posts.php?action=report', {
                    method: 'POST',
                    body: data
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        showToast('Report submitted. Thank you for helping keep KOS VIBES safe!', 'success');
                    } else {
                        showToast(data.message || 'Failed to submit report', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error reporting post:', error);
                    showToast('Error submitting report', 'error');
                });
            }
        }
    };
    
    // ============================================
    // DELETE POST
    // ============================================
    window.deletePost = function(postId) {
        if (!confirm('Are you sure you want to delete this post? This action cannot be undone.')) return;
        
        const data = new FormData();
        data.append('post_id', postId);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'posts.php?action=delete', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const post = document.querySelector(`.post-card[data-post-id="${postId}"]`);
                if (post) {
                    post.style.transition = 'all 0.5s ease';
                    post.style.opacity = '0';
                    post.style.transform = 'scale(0.8)';
                    setTimeout(() => post.remove(), 500);
                }
                showToast('Post deleted successfully', 'success');
            } else {
                showToast(data.message || 'Failed to delete post', 'error');
            }
        })
        .catch(error => {
            console.error('Error deleting post:', error);
            showToast('Error deleting post', 'error');
        });
    };
    
    // ============================================
    // EDIT POST
    // ============================================
    window.editPost = function(postId) {
        // Show edit modal
        const editModal = document.getElementById('editPostModal');
        if (editModal) {
            document.getElementById('edit_post_id').value = postId;
            
            // Load post content
            fetch(KOS.apiUrl + 'posts.php?action=get&post_id=' + postId, {
                method: 'GET',
                headers: {
                    'X-CSRF-TOKEN': KOS.csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('edit_post_content').value = data.post.content;
                    openModal('editPostModal');
                } else {
                    showToast('Failed to load post', 'error');
                }
            })
            .catch(error => {
                console.error('Error loading post:', error);
                showToast('Error loading post', 'error');
            });
        }
    };
    
    // ============================================
    // VOTE POLL
    // ============================================
    window.votePoll = function(postId, optionIndex) {
        const data = new FormData();
        data.append('post_id', postId);
        data.append('option_index', optionIndex);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'posts.php?action=poll_vote', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Update poll UI
                const pollContainer = document.querySelector(`.post-card[data-post-id="${postId}"] .poll-container`);
                if (pollContainer) {
                    const pollData = data.poll_data;
                    const totalVotes = pollData.votes.reduce((a, b) => a + b, 0);
                    
                    pollContainer.querySelectorAll('.poll-option').forEach((option, index) => {
                        const voteCount = pollData.votes[index] || 0;
                        const percentage = totalVotes > 0 ? (voteCount / totalVotes * 100) : 0;
                        
                        const text = option.querySelector('.poll-text');
                        const percentageSpan = option.querySelector('.poll-percentage');
                        const bar = option.querySelector('.poll-bar');
                        const votesSpan = option.querySelector('.poll-votes');
                        
                        if (text) text.textContent = pollData.options[index];
                        if (percentageSpan) percentageSpan.textContent = Math.round(percentage) + '%';
                        if (bar) bar.style.width = percentage + '%';
                        if (votesSpan) votesSpan.textContent = voteCount + ' votes';
                    });
                    
                    const totalSpan = pollContainer.querySelector('.poll-total');
                    if (totalSpan) totalSpan.textContent = totalVotes + ' total votes';
                    
                    // Disable voting buttons
                    pollContainer.querySelectorAll('.poll-btn').forEach(btn => {
                        btn.disabled = true;
                        btn.style.opacity = '0.6';
                    });
                }
                showToast('Vote recorded!', 'success');
            } else {
                showToast(data.message || 'Failed to vote', 'error');
            }
        })
        .catch(error => {
            console.error('Error voting:', error);
            showToast('Error voting', 'error');
        });
    };
    
    // ============================================
    // SETUP EVENT LISTENERS
    // ============================================
    function setupEventListeners() {
        // Load more event
        document.addEventListener('loadMore', function(e) {
            if (document.querySelector('#feedContainer')) {
                loadPosts();
            }
        });
        
        // Load new posts event
        document.addEventListener('loadNewPosts', function() {
            const indicator = document.querySelector('.new-posts-indicator');
            if (indicator) {
                indicator.innerHTML = `
                    <div class="loading-spinner">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                `;
            }
            
            fetch(KOS.apiUrl + 'posts.php?action=new', {
                method: 'GET',
                headers: {
                    'X-CSRF-TOKEN': KOS.csrfToken
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success && data.posts && data.posts.length > 0) {
                    const indicator = document.querySelector('.new-posts-indicator');
                    if (indicator) indicator.remove();
                    
                    const container = document.getElementById('feedContainer');
                    data.posts.forEach(post => {
                        appendPost(post);
                        feedState.posts.unshift(post);
                    });
                    showToast(`Loaded ${data.posts.length} new posts`, 'success');
                } else {
                    const indicator = document.querySelector('.new-posts-indicator');
                    if (indicator) {
                        indicator.innerHTML = `
                            <button class="btn btn-secondary btn-sm" onclick="loadNewPosts()">
                                No new posts
                            </button>
                        `;
                        setTimeout(() => {
                            if (indicator) indicator.remove();
                        }, 2000);
                    }
                }
            })
            .catch(error => {
                console.error('Error loading new posts:', error);
                const indicator = document.querySelector('.new-posts-indicator');
                if (indicator) {
                    indicator.innerHTML = `
                        <button class="btn btn-danger btn-sm" onclick="loadNewPosts()">
                            <i class="fas fa-redo"></i> Retry
                        </button>
                    `;
                }
            });
        });
        
        // Keyboard shortcuts for feed
        document.addEventListener('keydown', function(e) {
            // 'l' to like focused post
            if (e.key === 'l' && !e.ctrlKey && !e.metaKey) {
                const focused = document.querySelector('.post-card.focused');
                if (focused) {
                    const postId = focused.dataset.postId;
                    if (postId) toggleLike(parseInt(postId));
                }
            }
            
            // 'c' to comment on focused post
            if (e.key === 'c' && !e.ctrlKey && !e.metaKey) {
                const focused = document.querySelector('.post-card.focused');
                if (focused) {
                    const postId = focused.dataset.postId;
                    if (postId) {
                        toggleComments(parseInt(postId));
                        const input = document.querySelector(`#comments-${postId} .comment-input input`);
                        if (input) setTimeout(() => input.focus(), 300);
                    }
                }
            }
        });
    }
    
    // ============================================
    // SETUP INFINITE SCROLL
    // ============================================
    function setupInfiniteScroll() {
        const container = document.querySelector('#feedContainer');
        if (!container) return;
        
        // Create sentinel for infinite scroll
        const sentinel = document.createElement('div');
        sentinel.className = 'infinite-scroll-sentinel';
        sentinel.style.height = '1px';
        container.appendChild(sentinel);
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting && !feedState.isLoading && feedState.hasMore) {
                    loadPosts();
                }
            });
        }, {
            root: null,
            rootMargin: '200px',
            threshold: 0.1
        });
        
        observer.observe(sentinel);
    }
    
    // ============================================
    // SETUP REACTION LISTENERS
    // ============================================
    function setupReactionListeners() {
        // Reaction buttons with ripple effect
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.like-btn, .save-btn, .comment-btn, .share-btn');
            if (btn) {
                // Ripple effect
                const ripple = document.createElement('span');
                ripple.className = 'ripple-effect';
                const rect = btn.getBoundingClientRect();
                const size = Math.max(rect.width, rect.height);
                ripple.style.width = ripple.style.height = size + 'px';
                ripple.style.left = (e.clientX - rect.left - size/2) + 'px';
                ripple.style.top = (e.clientY - rect.top - size/2) + 'px';
                btn.appendChild(ripple);
                setTimeout(() => ripple.remove(), 600);
            }
        });
    }
    
    // ============================================
    // SHOW/HIDE LOADING
    // ============================================
    function showLoading() {
        const container = document.querySelector('#feedContainer');
        if (!container) return;
        
        // Remove existing loading indicators
        const existing = container.querySelector('.feed-loading');
        if (existing) existing.remove();
        
        const loading = document.createElement('div');
        loading.className = 'feed-loading text-center my-4';
        loading.innerHTML = `
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        `;
        container.appendChild(loading);
    }
    
    function hideLoading() {
        const container = document.querySelector('#feedContainer');
        if (!container) return;
        const loading = container.querySelector('.feed-loading');
        if (loading) loading.remove();
    }
    
    function showNoMorePosts() {
        const container = document.querySelector('#feedContainer');
        if (!container) return;
        
        const noMore = document.createElement('div');
        noMore.className = 'text-center my-4 text-muted';
        noMore.innerHTML = `
            <i class="fas fa-check-circle"></i>
            <p>You've seen all posts</p>
            <small>Check back later for more updates</small>
        `;
        container.appendChild(noMore);
    }
    
    // ============================================
    // INITIALIZE
    // ============================================
    if (document.querySelector('#feedContainer')) {
        init();
    }
    
})();