// File: assets/js/main.js
// KOS VIBES - Main JavaScript File

// ============================================
// GLOBAL CONFIGURATION
// ============================================
const KOS = {
    baseUrl: window.location.origin + '/kos-vibes/',
    apiUrl: window.location.origin + '/kos-vibes/api/',
    assetsUrl: window.location.origin + '/kos-vibes/assets/',
    csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',
    currentUser: null,
    theme: localStorage.getItem('kos_theme') || 'light',
    notifications: [],
    unreadCount: 0,
    isMobile: window.innerWidth < 768,
    isTablet: window.innerWidth >= 768 && window.innerWidth < 1024,
    isDesktop: window.innerWidth >= 1024,
    refreshInterval: null,
    activeModal: null,
    socket: null,
    typingTimeout: null,
    currentChatUser: null,
    currentGroupId: null,
    page: 1,
    hasMore: true,
    isLoading: false
};

// ============================================
// INITIALIZATION
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    // Load theme
    if (KOS.theme === 'dark') {
        document.documentElement.setAttribute('data-theme', 'dark');
        document.body.classList.add('dark-theme');
    }
    
    // Set CSRF token for AJAX requests
    if (KOS.csrfToken) {
        document.querySelectorAll('form').forEach(form => {
            if (!form.querySelector('input[name="csrf_token"]')) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'csrf_token';
                input.value = KOS.csrfToken;
                form.appendChild(input);
            }
        });
    }
    
    // Initialize components
    initNavigation();
    initSearch();
    initTooltips();
    initPopovers();
    initScrollToTop();
    initInfiniteScroll();
    initLazyLoading();
    initKeyboardShortcuts();
    initServiceWorker();
    initPushNotifications();
    
    // Start auto-refresh
    startAutoRefresh();
    
    // Handle window resize
    window.addEventListener('resize', debounce(() => {
        KOS.isMobile = window.innerWidth < 768;
        KOS.isTablet = window.innerWidth >= 768 && window.innerWidth < 1024;
        KOS.isDesktop = window.innerWidth >= 1024;
    }, 250));
    
    // Handle visibility change
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            refreshData();
        }
    });
    
    console.log('🚀 KOS VIBES initialized successfully!');
    console.log(`📱 Device: ${KOS.isMobile ? 'Mobile' : KOS.isTablet ? 'Tablet' : 'Desktop'}`);
    console.log(`🎨 Theme: ${KOS.theme}`);
});

// ============================================
// NAVIGATION
// ============================================
function initNavigation() {
    // Mobile menu toggle
    const menuToggle = document.querySelector('.navbar-toggler');
    const navCollapse = document.querySelector('.navbar-collapse');
    
    if (menuToggle && navCollapse) {
        menuToggle.addEventListener('click', function(e) {
            e.preventDefault();
            navCollapse.classList.toggle('show');
            this.classList.toggle('active');
        });
    }
    
    // Close mobile menu on link click
    document.querySelectorAll('.navbar-nav .nav-link').forEach(link => {
        link.addEventListener('click', () => {
            if (navCollapse) {
                navCollapse.classList.remove('show');
                if (menuToggle) menuToggle.classList.remove('active');
            }
        });
    });
    
    // Active link highlighting
    const currentPath = window.location.pathname;
    document.querySelectorAll('.navbar-nav .nav-link').forEach(link => {
        const href = link.getAttribute('href');
        if (href && currentPath.includes(href)) {
            link.classList.add('active');
        }
    });
}

// ============================================
// SEARCH FUNCTIONALITY
// ============================================
function initSearch() {
    const searchInput = document.querySelector('.search-input');
    const searchForm = document.querySelector('.search-form');
    
    if (!searchInput) return;
    
    let searchTimeout = null;
    
    // Live search with debounce
    searchInput.addEventListener('input', debounce(function(e) {
        const query = this.value.trim();
        if (query.length >= 2) {
            performSearch(query);
        }
    }, 500));
    
    // Search form submit
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const query = searchInput.value.trim();
            if (query.length >= 2) {
                window.location.href = KOS.baseUrl + 'search?q=' + encodeURIComponent(query);
            }
        });
    }
    
    // Search focus animation
    searchInput.addEventListener('focus', function() {
        this.parentElement.classList.add('focused');
    });
    
    searchInput.addEventListener('blur', function() {
        this.parentElement.classList.remove('focused');
    });
}

function performSearch(query) {
    showLoading('search-results');
    
    fetch(KOS.apiUrl + 'search.php?action=live', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': KOS.csrfToken
        },
        body: JSON.stringify({ query: query })
    })
    .then(response => response.json())
    .then(data => {
        hideLoading('search-results');
        if (data.success) {
            displaySearchResults(data.results);
        }
    })
    .catch(error => {
        hideLoading('search-results');
        console.error('Search error:', error);
    });
}

function displaySearchResults(results) {
    const container = document.getElementById('searchResults');
    if (!container) return;
    
    if (!results || results.length === 0) {
        container.innerHTML = `
            <div class="search-empty">
                <i class="fas fa-search"></i>
                <p>No results found</p>
            </div>
        `;
        return;
    }
    
    let html = '<div class="search-results-list">';
    results.forEach(result => {
        html += `
            <div class="search-result-item" onclick="window.location.href='${result.link}'">
                <img src="${result.avatar}" alt="${result.name}" class="search-result-avatar">
                <div class="search-result-info">
                    <div class="search-result-name">${escapeHtml(result.name)}</div>
                    <div class="search-result-desc">${escapeHtml(result.description)}</div>
                </div>
            </div>
        `;
    });
    html += '</div>';
    container.innerHTML = html;
}

// ============================================
// TOOLTIPS AND POPOVERS
// ============================================
function initTooltips() {
    const tooltips = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    if (tooltips.length > 0 && typeof bootstrap !== 'undefined') {
        tooltips.forEach(el => {
            new bootstrap.Tooltip(el);
        });
    }
}

function initPopovers() {
    const popovers = document.querySelectorAll('[data-bs-toggle="popover"]');
    if (popovers.length > 0 && typeof bootstrap !== 'undefined') {
        popovers.forEach(el => {
            new bootstrap.Popover(el);
        });
    }
}

// ============================================
// SCROLL TO TOP
// ============================================
function initScrollToTop() {
    const btn = document.createElement('button');
    btn.className = 'scroll-top-btn';
    btn.innerHTML = '<i class="fas fa-arrow-up"></i>';
    btn.style.cssText = `
        position: fixed;
        bottom: 30px;
        right: 30px;
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background: var(--primary-color);
        color: white;
        border: none;
        box-shadow: 0 4px 15px rgba(108, 92, 231, 0.4);
        cursor: pointer;
        opacity: 0;
        transform: translateY(100px);
        transition: all 0.3s ease;
        z-index: 999;
        display: flex;
        align-items: center;
        justify-content: center;
    `;
    document.body.appendChild(btn);
    
    window.addEventListener('scroll', throttle(() => {
        const scrollY = window.scrollY || window.pageYOffset;
        if (scrollY > 300) {
            btn.style.opacity = '1';
            btn.style.transform = 'translateY(0)';
        } else {
            btn.style.opacity = '0';
            btn.style.transform = 'translateY(100px)';
        }
    }, 200));
    
    btn.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
}

// ============================================
// INFINITE SCROLL
// ============================================
function initInfiniteScroll() {
    const container = document.querySelector('.infinite-scroll-container');
    if (!container) return;
    
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting && !KOS.isLoading && KOS.hasMore) {
                loadMoreContent();
            }
        });
    }, {
        root: null,
        rootMargin: '200px',
        threshold: 0.1
    });
    
    const trigger = document.createElement('div');
    trigger.className = 'infinite-scroll-trigger';
    trigger.style.height = '1px';
    container.appendChild(trigger);
    observer.observe(trigger);
}

function loadMoreContent() {
    KOS.isLoading = true;
    KOS.page++;
    
    const loadingEl = document.querySelector('.loading-spinner');
    if (loadingEl) loadingEl.style.display = 'flex';
    
    // Dispatch event for specific content type
    const event = new CustomEvent('loadMore', {
        detail: { page: KOS.page }
    });
    document.dispatchEvent(event);
}

// ============================================
// LAZY LOADING
// ============================================
function initLazyLoading() {
    if ('IntersectionObserver' in window) {
        const lazyImages = document.querySelectorAll('img[data-src]');
        const imageObserver = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const img = entry.target;
                    img.src = img.dataset.src;
                    img.removeAttribute('data-src');
                    imageObserver.unobserve(img);
                }
            });
        });
        
        lazyImages.forEach(img => imageObserver.observe(img));
    } else {
        // Fallback for older browsers
        document.querySelectorAll('img[data-src]').forEach(img => {
            img.src = img.dataset.src;
            img.removeAttribute('data-src');
        });
    }
}

// ============================================
// KEYBOARD SHORTCUTS
// ============================================
function initKeyboardShortcuts() {
    document.addEventListener('keydown', function(e) {
        // Ctrl + / to focus search
        if (e.ctrlKey && e.key === '/') {
            e.preventDefault();
            const searchInput = document.querySelector('.search-input');
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }
        
        // Escape to close modals
        if (e.key === 'Escape') {
            const openModal = document.querySelector('.modal.show');
            if (openModal) {
                const modal = bootstrap.Modal.getInstance(openModal);
                if (modal) modal.hide();
            }
        }
        
        // Ctrl + Enter to submit forms
        if (e.ctrlKey && e.key === 'Enter') {
            const form = document.querySelector('form:focus-within');
            if (form) {
                form.dispatchEvent(new Event('submit'));
            }
        }
        
        // j/k for scrolling posts (Vim-style)
        if (e.key === 'j' || e.key === 'k') {
            const posts = document.querySelectorAll('.post-card');
            if (posts.length > 0) {
                const currentIndex = Array.from(posts).findIndex(p => p.classList.contains('focused'));
                let newIndex = e.key === 'j' ? currentIndex + 1 : currentIndex - 1;
                if (newIndex < 0) newIndex = 0;
                if (newIndex >= posts.length) newIndex = posts.length - 1;
                
                posts.forEach(p => p.classList.remove('focused'));
                posts[newIndex].classList.add('focused');
                posts[newIndex].scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }
    });
}

// ============================================
// SERVICE WORKER
// ============================================
function initServiceWorker() {
    if ('serviceWorker' in navigator && KOS.isDesktop) {
        navigator.serviceWorker.register('/kos-vibes/sw.js')
            .then(registration => {
                console.log('📦 Service Worker registered successfully');
            })
            .catch(error => {
                console.log('📦 Service Worker registration failed:', error);
            });
    }
}

// ============================================
// PUSH NOTIFICATIONS
// ============================================
function initPushNotifications() {
    if (!('Notification' in window)) return;
    
    // Request permission
    if (Notification.permission === 'default') {
        // Only ask if user interacts with the page
        document.addEventListener('click', function requestNotification() {
            if (Notification.permission === 'default') {
                Notification.requestPermission();
            }
            document.removeEventListener('click', requestNotification);
        }, { once: true });
    }
}

// ============================================
// AUTO REFRESH
// ============================================
function startAutoRefresh() {
    if (KOS.refreshInterval) {
        clearInterval(KOS.refreshInterval);
    }
    
    KOS.refreshInterval = setInterval(() => {
        if (!document.hidden) {
            refreshData();
        }
    }, 30000); // Refresh every 30 seconds
}

function refreshData() {
    // Update notifications
    fetch(KOS.apiUrl + 'notifications.php?action=count', {
        method: 'GET',
        headers: {
            'X-CSRF-TOKEN': KOS.csrfToken
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            KOS.unreadCount = data.count;
            updateNotificationBadge(data.count);
        }
    })
    .catch(error => console.error('Refresh error:', error));
    
    // Refresh feed if on feed page
    if (document.querySelector('#feedContainer')) {
        refreshFeed();
    }
    
    // Refresh messages if on messages page
    if (document.querySelector('.chat-container')) {
        refreshMessages();
    }
}

function refreshFeed() {
    fetch(KOS.apiUrl + 'posts.php?action=check_new', {
        method: 'GET',
        headers: {
            'X-CSRF-TOKEN': KOS.csrfToken
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.has_new) {
            showNewPostsIndicator(data.count);
        }
    })
    .catch(error => console.error('Feed refresh error:', error));
}

function refreshMessages() {
    if (KOS.currentChatUser || KOS.currentGroupId) {
        // Refresh messages in current chat
        const event = new CustomEvent('refreshMessages');
        document.dispatchEvent(event);
    }
}

function showNewPostsIndicator(count) {
    const container = document.querySelector('#feedContainer');
    if (!container) return;
    
    const indicator = document.createElement('div');
    indicator.className = 'new-posts-indicator';
    indicator.innerHTML = `
        <button class="btn btn-primary btn-sm" onclick="loadNewPosts()">
            <i class="fas fa-arrow-up"></i> ${count} new ${count === 1 ? 'post' : 'posts'}
        </button>
    `;
    container.prepend(indicator);
}

function loadNewPosts() {
    const event = new CustomEvent('loadNewPosts');
    document.dispatchEvent(event);
}

// ============================================
// NOTIFICATION BADGE
// ============================================
function updateNotificationBadge(count) {
    const badge = document.querySelector('.notification-badge');
    if (badge) {
        if (count > 0) {
            badge.textContent = count > 99 ? '99+' : count;
            badge.style.display = 'inline';
        } else {
            badge.style.display = 'none';
        }
    }
}

// ============================================
// TOAST NOTIFICATIONS
// ============================================
function showToast(message, type = 'success', duration = 3000) {
    const icons = {
        success: 'fa-check-circle',
        error: 'fa-exclamation-circle',
        warning: 'fa-exclamation-triangle',
        info: 'fa-info-circle'
    };
    
    const toast = document.createElement('div');
    toast.className = `toast align-items-center text-white bg-${type} border-0`;
    toast.role = 'alert';
    toast.ariaLive = 'assertive';
    toast.ariaAtomic = 'true';
    
    toast.innerHTML = `
        <div class="d-flex">
            <div class="toast-body">
                <i class="fas ${icons[type] || icons.info} me-2"></i>
                ${message}
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    `;
    
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        document.body.appendChild(container);
    }
    
    container.appendChild(toast);
    
    // Show with animation
    requestAnimationFrame(() => {
        toast.classList.add('show');
    });
    
    // Auto hide
    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 500);
    }, duration);
}

// ============================================
// MODAL HELPERS
// ============================================
function openModal(modalId, data = null) {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    
    if (data) {
        // Pass data to modal
        const event = new CustomEvent('modalOpen', { detail: data });
        modal.dispatchEvent(event);
    }
    
    const bsModal = new bootstrap.Modal(modal);
    bsModal.show();
    KOS.activeModal = bsModal;
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    
    const bsModal = bootstrap.Modal.getInstance(modal);
    if (bsModal) {
        bsModal.hide();
        KOS.activeModal = null;
    }
}

// ============================================
// LOADING INDICATORS
// ============================================
function showLoading(containerId) {
    const container = document.getElementById(containerId);
    if (!container) return;
    
    const loader = document.createElement('div');
    loader.className = 'loading-spinner';
    loader.id = 'loader-' + containerId;
    loader.innerHTML = `
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    `;
    container.appendChild(loader);
}

function hideLoading(containerId) {
    const loader = document.getElementById('loader-' + containerId);
    if (loader) {
        loader.remove();
    }
}

// ============================================
// SKELETON LOADER
// ============================================
function createSkeleton(count = 3, type = 'post') {
    let html = '';
    for (let i = 0; i < count; i++) {
        if (type === 'post') {
            html += `
                <div class="card post-card skeleton-post">
                    <div class="card-body">
                        <div class="skeleton-header">
                            <div class="skeleton skeleton-avatar"></div>
                            <div style="flex:1">
                                <div class="skeleton skeleton-line w-50"></div>
                                <div class="skeleton skeleton-line w-25"></div>
                            </div>
                        </div>
                        <div class="skeleton skeleton-line w-100"></div>
                        <div class="skeleton skeleton-line w-75"></div>
                        <div class="skeleton skeleton-line w-50"></div>
                        <div class="skeleton skeleton-line w-100" style="height:200px;margin-top:12px"></div>
                    </div>
                </div>
            `;
        } else if (type === 'comment') {
            html += `
                <div class="skeleton-comment">
                    <div class="skeleton skeleton-avatar" style="width:32px;height:32px"></div>
                    <div style="flex:1">
                        <div class="skeleton skeleton-line w-50"></div>
                        <div class="skeleton skeleton-line w-75"></div>
                    </div>
                </div>
            `;
        } else if (type === 'product') {
            html += `
                <div class="col-md-3 col-sm-6">
                    <div class="card product-card skeleton-product">
                        <div class="skeleton skeleton-line w-100" style="height:200px"></div>
                        <div class="card-body">
                            <div class="skeleton skeleton-line w-75"></div>
                            <div class="skeleton skeleton-line w-50"></div>
                            <div class="skeleton skeleton-line w-25"></div>
                        </div>
                    </div>
                </div>
            `;
        }
    }
    return html;
}

// ============================================
// FORM VALIDATION
// ============================================
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return false;
    
    const inputs = form.querySelectorAll('input, select, textarea');
    let isValid = true;
    
    inputs.forEach(input => {
        if (input.hasAttribute('required') && !input.value.trim()) {
            input.classList.add('is-invalid');
            isValid = false;
        } else {
            input.classList.remove('is-invalid');
        }
        
        // Email validation
        if (input.type === 'email' && input.value.trim()) {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(input.value.trim())) {
                input.classList.add('is-invalid');
                isValid = false;
            }
        }
        
        // Password validation
        if (input.type === 'password' && input.value.trim()) {
            const password = input.value;
            if (password.length < 8) {
                input.classList.add('is-invalid');
                isValid = false;
            }
        }
    });
    
    return isValid;
}

// ============================================
// FILE UPLOAD PREVIEW
// ============================================
function previewFiles(input, containerId) {
    const container = document.getElementById(containerId);
    if (!container) return;
    
    container.innerHTML = '';
    const files = input.files;
    
    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        const reader = new FileReader();
        
        reader.onload = function(e) {
            const div = document.createElement('div');
            div.className = 'file-preview-item';
            
            if (file.type.startsWith('image/')) {
                div.innerHTML = `
                    <img src="${e.target.result}" alt="${file.name}">
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()">
                        <i class="fas fa-times"></i>
                    </button>
                `;
            } else if (file.type.startsWith('video/')) {
                div.innerHTML = `
                    <video src="${e.target.result}" controls></video>
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()">
                        <i class="fas fa-times"></i>
                    </button>
                `;
            } else {
                div.innerHTML = `
                    <div class="file-icon">
                        <i class="fas fa-file"></i>
                    </div>
                    <span>${file.name}</span>
                    <button type="button" class="btn-remove" onclick="this.parentElement.remove()">
                        <i class="fas fa-times"></i>
                    </button>
                `;
            }
            
            container.appendChild(div);
        };
        
        reader.readAsDataURL(file);
    }
}

// ============================================
// AJAX HELPERS
// ============================================
function ajaxRequest(url, method = 'GET', data = null) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open(method, url, true);
        
        // Set CSRF token
        xhr.setRequestHeader('X-CSRF-TOKEN', KOS.csrfToken);
        
        if (data && !(data instanceof FormData)) {
            xhr.setRequestHeader('Content-Type', 'application/json');
            data = JSON.stringify(data);
        }
        
        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 300) {
                try {
                    resolve(JSON.parse(xhr.responseText));
                } catch (e) {
                    resolve(xhr.responseText);
                }
            } else {
                reject(new Error(`Request failed with status ${xhr.status}`));
            }
        };
        
        xhr.onerror = function() {
            reject(new Error('Network error'));
        };
        
        xhr.send(data);
    });
}

// ============================================
// UTILITY FUNCTIONS
// ============================================
function escapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

function unescapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.innerHTML = str;
    return div.textContent;
}

function timeAgo(timestamp) {
    const now = new Date();
    const time = new Date(timestamp);
    const diff = Math.floor((now - time) / 1000);
    
    const intervals = {
        year: 31536000,
        month: 2592000,
        week: 604800,
        day: 86400,
        hour: 3600,
        minute: 60,
        second: 1
    };
    
    for (const [unit, seconds] of Object.entries(intervals)) {
        const count = Math.floor(diff / seconds);
        if (count >= 1) {
            const unitMap = {
                year: 'y',
                month: 'mo',
                week: 'w',
                day: 'd',
                hour: 'h',
                minute: 'm',
                second: 's'
            };
            return `${count}${unitMap[unit]}`;
        }
    }
    
    return 'Just now';
}

function formatNumber(num) {
    if (num >= 1000000) {
        return (num / 1000000).toFixed(1) + 'M';
    }
    if (num >= 1000) {
        return (num / 1000).toFixed(1) + 'K';
    }
    return num.toString();
}

function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func.apply(this, args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

function throttle(func, limit) {
    let inThrottle;
    return function executedFunction(...args) {
        if (!inThrottle) {
            func.apply(this, args);
            inThrottle = true;
            setTimeout(() => inThrottle = false, limit);
        }
    };
}

function getUrlParams() {
    const params = new URLSearchParams(window.location.search);
    const result = {};
    for (const [key, value] of params) {
        result[key] = value;
    }
    return result;
}

function setUrlParams(params) {
    const url = new URL(window.location.href);
    for (const [key, value] of Object.entries(params)) {
        url.searchParams.set(key, value);
    }
    window.history.pushState({}, '', url.toString());
}

function copyToClipboard(text) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(() => {
            showToast('Copied to clipboard!', 'success');
        }).catch(() => {
            fallbackCopy(text);
        });
    } else {
        fallbackCopy(text);
    }
}

function fallbackCopy(text) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
        document.execCommand('copy');
        showToast('Copied to clipboard!', 'success');
    } catch (err) {
        showToast('Failed to copy', 'error');
    }
    document.body.removeChild(textarea);
}

function getCookie(name) {
    const value = `; ${document.cookie}`;
    const parts = value.split(`; ${name}=`);
    if (parts.length === 2) return parts.pop().split(';').shift();
    return null;
}

function setCookie(name, value, days = 7) {
    const date = new Date();
    date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
    document.cookie = `${name}=${value}; expires=${date.toUTCString()}; path=/`;
}

function deleteCookie(name) {
    document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/`;
}

// ============================================
// DOM READY EVENT HELPER
// ============================================
function domReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback);
    } else {
        callback();
    }
}

// ============================================
// EXPOSE GLOBALS
// ============================================
window.KOS = KOS;
window.showToast = showToast;
window.openModal = openModal;
window.closeModal = closeModal;
window.ajaxRequest = ajaxRequest;
window.copyToClipboard = copyToClipboard;
window.timeAgo = timeAgo;
window.formatNumber = formatNumber;
window.escapeHtml = escapeHtml;
window.createSkeleton = createSkeleton;
window.previewFiles = previewFiles;
window.validateForm = validateForm;
window.loadNewPosts = loadNewPosts;
window.updateNotificationBadge = updateNotificationBadge;