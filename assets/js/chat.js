// File: assets/js/chat.js
// KOS VIBES - Chat JavaScript

(function() {
    'use strict';
    
    // ============================================
    // CHAT STATE
    // ============================================
    const chatState = {
        conversations: [],
        currentChat: null,
        currentUserId: null,
        currentGroupId: null,
        messages: [],
        page: 1,
        hasMore: true,
        isLoading: false,
        isTyping: false,
        typingTimeout: null,
        onlineStatus: {},
        unreadCount: 0,
        lastMessageId: null,
        audioContext: null,
        recording: false,
        mediaRecorder: null,
        audioChunks: []
    };
    
    // ============================================
    // INITIALIZATION
    // ============================================
    function init() {
        loadConversations();
        setupEventListeners();
        setupWebSocket();
        setupFileUpload();
        setupVoiceRecording();
        
        // Check for chat ID in URL
        const params = getUrlParams();
        if (params.user) {
            openChat(params.user, 'user');
        } else if (params.group) {
            openChat(params.group, 'group');
        }
    }
    
    // ============================================
    // LOAD CONVERSATIONS
    // ============================================
    function loadConversations() {
        const container = document.getElementById('conversationList');
        if (!container) return;
        
        container.innerHTML = createSkeleton(5, 'conversation');
        
        fetch(KOS.apiUrl + 'chat.php?action=get_conversations', {
            method: 'GET',
            headers: {
                'X-CSRF-TOKEN': KOS.csrfToken
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                chatState.conversations = data.conversations;
                renderConversations(data.conversations);
            } else {
                container.innerHTML = `
                    <div class="conversation-empty">
                        <i class="fas fa-comment-dots"></i>
                        <p>No conversations yet</p>
                        <small>Start chatting with your friends!</small>
                    </div>
                `;
            }
        })
        .catch(error => {
            console.error('Error loading conversations:', error);
            container.innerHTML = `
                <div class="conversation-empty">
                    <i class="fas fa-exclamation-circle"></i>
                    <p>Failed to load conversations</p>
                    <button class="btn btn-primary btn-sm" onclick="location.reload()">Retry</button>
                </div>
            `;
        });
    }
    
    // ============================================
    // RENDER CONVERSATIONS
    // ============================================
    function renderConversations(conversations) {
        const container = document.getElementById('conversationList');
        if (!container) return;
        
        container.innerHTML = '';
        
        conversations.forEach(conv => {
            const div = document.createElement('div');
            div.className = 'conversation-item';
            div.dataset.userId = conv.user_id;
            div.dataset.type = 'user';
            
            div.innerHTML = `
                <div class="conversation-avatar">
                    <img src="${conv.avatar}" alt="${escapeHtml(conv.username)}">
                    ${conv.is_online ? '<span class="online-indicator"></span>' : ''}
                </div>
                <div class="conversation-info">
                    <div class="conversation-name">${escapeHtml(conv.full_name)}</div>
                    <div class="conversation-last-msg">${escapeHtml(conv.last_message || '')}</div>
                </div>
                <div class="conversation-meta">
                    <span class="conversation-time">${timeAgo(conv.last_message_time)}</span>
                    ${conv.unread_count > 0 ? `<span class="unread-badge">${conv.unread_count}</span>` : ''}
                </div>
            `;
            
            div.addEventListener('click', function() {
                const userId = this.dataset.userId;
                if (userId) openChat(userId, 'user');
            });
            
            container.appendChild(div);
        });
    }
    
    // ============================================
    // OPEN CHAT
    // ============================================
    function openChat(id, type) {
        const chatContainer = document.getElementById('chatContainer');
        const chatHeader = document.getElementById('chatHeader');
        const messagesContainer = document.getElementById('messagesContainer');
        const messageInput = document.getElementById('messageInput');
        const sendBtn = document.getElementById('sendBtn');
        
        if (!chatContainer) return;
        
        chatContainer.style.display = 'flex';
        
        if (type === 'user') {
            chatState.currentUserId = parseInt(id);
            chatState.currentGroupId = null;
            loadUserChat(id);
        } else if (type === 'group') {
            chatState.currentGroupId = parseInt(id);
            chatState.currentUserId = null;
            loadGroupChat(id);
        }
        
        // Focus input
        if (messageInput) {
            setTimeout(() => messageInput.focus(), 300);
        }
        
        // Mark as read
        markAsRead(id, type);
    }
    
    // ============================================
    // LOAD USER CHAT
    // ============================================
    function loadUserChat(userId) {
        const chatHeader = document.getElementById('chatHeader');
        const messagesContainer = document.getElementById('messagesContainer');
        
        // Get user info
        fetch(KOS.apiUrl + 'chat.php?action=get_user&user_id=' + userId, {
            method: 'GET',
            headers: {
                'X-CSRF-TOKEN': KOS.csrfToken
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                chatState.currentUser = data.user;
                chatHeader.innerHTML = `
                    <div class="chat-user-info" onclick="window.location.href='${KOS.baseUrl}profile/${data.user.username}'">
                        <img src="${data.user.avatar}" alt="${escapeHtml(data.user.username)}" class="chat-avatar">
                        <div>
                            <div class="chat-user-name">${escapeHtml(data.user.full_name)}</div>
                            <div class="chat-user-status">${data.user.is_online ? 'Online' : 'Last seen ' + timeAgo(data.user.last_login)}</div>
                        </div>
                    </div>
                    <div class="chat-actions">
                        <button class="btn btn-sm btn-light" onclick="window.location.href='${KOS.baseUrl}profile/${data.user.username}'">
                            <i class="fas fa-user"></i>
                        </button>
                        <button class="btn btn-sm btn-light" onclick="startVideoCall()">
                            <i class="fas fa-video"></i>
                        </button>
                        <button class="btn btn-sm btn-light" onclick="startVoiceCall()">
                            <i class="fas fa-phone"></i>
                        </button>
                    </div>
                `;
                
                chatState.messages = [];
                chatState.page = 1;
                chatState.hasMore = true;
                messagesContainer.innerHTML = '';
                loadMessages('user', userId);
            }
        })
        .catch(error => {
            console.error('Error loading user:', error);
            showToast('Error loading user', 'error');
        });
    }
    
    // ============================================
    // LOAD GROUP CHAT
    // ============================================
    function loadGroupChat(groupId) {
        const chatHeader = document.getElementById('chatHeader');
        const messagesContainer = document.getElementById('messagesContainer');
        
        // Get group info
        fetch(KOS.apiUrl + 'groups.php?action=get_info&group_id=' + groupId, {
            method: 'GET',
            headers: {
                'X-CSRF-TOKEN': KOS.csrfToken
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                chatState.currentGroup = data.group;
                chatHeader.innerHTML = `
                    <div class="chat-user-info" onclick="window.location.href='${KOS.baseUrl}groups/${data.group.id}'">
                        <img src="${data.group.profile_picture}" alt="${escapeHtml(data.group.name)}" class="chat-avatar">
                        <div>
                            <div class="chat-user-name">${escapeHtml(data.group.name)}</div>
                            <div class="chat-user-status">${data.group.member_count} members</div>
                        </div>
                    </div>
                    <div class="chat-actions">
                        <button class="btn btn-sm btn-light" onclick="window.location.href='${KOS.baseUrl}groups/${data.group.id}'">
                            <i class="fas fa-info-circle"></i>
                        </button>
                        <button class="btn btn-sm btn-light" onclick="startGroupCall()">
                            <i class="fas fa-phone"></i>
                        </button>
                    </div>
                `;
                
                chatState.messages = [];
                chatState.page = 1;
                chatState.hasMore = true;
                messagesContainer.innerHTML = '';
                loadMessages('group', groupId);
            }
        })
        .catch(error => {
            console.error('Error loading group:', error);
            showToast('Error loading group', 'error');
        });
    }
    
    // ============================================
    // LOAD MESSAGES
    // ============================================
    function loadMessages(type, id) {
        if (chatState.isLoading || !chatState.hasMore) return;
        
        chatState.isLoading = true;
        const messagesContainer = document.getElementById('messagesContainer');
        
        // Show loading indicator
        const loadingDiv = document.createElement('div');
        loadingDiv.className = 'message-loading text-center';
        loadingDiv.innerHTML = `
            <div class="spinner-border spinner-border-sm text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        `;
        messagesContainer.prepend(loadingDiv);
        
        const data = new FormData();
        data.append('type', type);
        data.append('id', id);
        data.append('page', chatState.page);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'chat.php?action=get_messages', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            chatState.isLoading = false;
            loadingDiv.remove();
            
            if (data.success) {
                if (data.messages && data.messages.length > 0) {
                    const messages = data.messages.reverse();
                    messages.forEach(msg => {
                        appendMessage(msg);
                    });
                    chatState.page++;
                    chatState.hasMore = data.has_more;
                    chatState.lastMessageId = messages[messages.length - 1]?.id;
                } else {
                    chatState.hasMore = false;
                    if (chatState.page === 1) {
                        messagesContainer.innerHTML = `
                            <div class="empty-chat">
                                <i class="fas fa-comment-dots"></i>
                                <p>No messages yet</p>
                                <small>Say hello!</small>
                            </div>
                        `;
                    }
                }
                
                // Scroll to bottom
                scrollToBottom();
            } else {
                showToast(data.message || 'Failed to load messages', 'error');
            }
        })
        .catch(error => {
            chatState.isLoading = false;
            loadingDiv.remove();
            console.error('Error loading messages:', error);
            showToast('Error loading messages', 'error');
        });
    }
    
    // ============================================
    // APPEND MESSAGE
    // ============================================
    function appendMessage(message) {
        const messagesContainer = document.getElementById('messagesContainer');
        if (!messagesContainer) return;
        
        const isMine = message.sender_id === KOS.currentUser?.id;
        const div = document.createElement('div');
        div.className = `message-item ${isMine ? 'message-mine' : 'message-theirs'}`;
        div.dataset.messageId = message.id;
        
        let contentHTML = '';
        
        switch (message.message_type) {
            case 'text':
                contentHTML = `<div class="message-text">${escapeHtml(message.content)}</div>`;
                break;
            case 'image':
                contentHTML = `
                    <div class="message-image">
                        <img src="${KOS.baseUrl}assets/uploads/${message.file_path}" alt="Image" loading="lazy">
                    </div>
                    ${message.content ? `<div class="message-text">${escapeHtml(message.content)}</div>` : ''}
                `;
                break;
            case 'video':
                contentHTML = `
                    <div class="message-video">
                        <video controls>
                            <source src="${KOS.baseUrl}assets/uploads/${message.file_path}" type="video/mp4">
                        </video>
                    </div>
                    ${message.content ? `<div class="message-text">${escapeHtml(message.content)}</div>` : ''}
                `;
                break;
            case 'audio':
                contentHTML = `
                    <div class="message-audio">
                        <audio controls>
                            <source src="${KOS.baseUrl}assets/uploads/${message.file_path}" type="audio/mpeg">
                        </audio>
                    </div>
                    ${message.content ? `<div class="message-text">${escapeHtml(message.content)}</div>` : ''}
                `;
                break;
            case 'file':
                contentHTML = `
                    <div class="message-file">
                        <a href="${KOS.baseUrl}assets/uploads/${message.file_path}" target="_blank" class="file-download">
                            <i class="fas fa-file"></i>
                            <span>${message.file_name || 'File'}</span>
                            <i class="fas fa-download"></i>
                        </a>
                    </div>
                    ${message.content ? `<div class="message-text">${escapeHtml(message.content)}</div>` : ''}
                `;
                break;
            case 'location':
                contentHTML = `
                    <div class="message-location">
                        <a href="https://www.google.com/maps?q=${message.latitude},${message.longitude}" target="_blank">
                            <i class="fas fa-map-marker-alt"></i>
                            <span>${escapeHtml(message.content)}</span>
                        </a>
                    </div>
                `;
                break;
            case 'contact':
                contentHTML = `
                    <div class="message-contact">
                        <div class="contact-card">
                            <img src="${message.contact_avatar || KOS.assetsUrl + 'images/default-avatar.png'}" alt="Contact">
                            <div>
                                <div class="contact-name">${escapeHtml(message.contact_name)}</div>
                                <div class="contact-phone">${escapeHtml(message.contact_phone)}</div>
                            </div>
                        </div>
                    </div>
                    ${message.content ? `<div class="message-text">${escapeHtml(message.content)}</div>` : ''}
                `;
                break;
            default:
                contentHTML = `<div class="message-text">${escapeHtml(message.content)}</div>`;
        }
        
        // Add reactions
        let reactionsHTML = '';
        if (message.reactions && Object.keys(message.reactions).length > 0) {
            reactionsHTML = '<div class="message-reactions">';
            for (const [emoji, count] of Object.entries(message.reactions)) {
                reactionsHTML += `
                    <span class="reaction-emoji" onclick="reactToMessage(${message.id}, '${emoji}')">
                        ${emoji} ${count}
                    </span>
                `;
            }
            reactionsHTML += '</div>';
        }
        
        div.innerHTML = `
            ${!isMine ? `
                <img src="${message.avatar}" alt="${escapeHtml(message.username)}" class="message-avatar">
            ` : ''}
            <div class="message-bubble">
                ${!isMine ? `<div class="message-sender">${escapeHtml(message.full_name)}</div>` : ''}
                ${contentHTML}
                ${reactionsHTML}
                <div class="message-footer">
                    <span class="message-time">${message.time}</span>
                    ${isMine ? `
                        <span class="message-status">
                            <i class="fas fa-${message.is_read ? 'check-double' : 'check'}"></i>
                        </span>
                    ` : ''}
                    <button class="btn btn-sm btn-link message-options-btn" onclick="showMessageOptions(${message.id})">
                        <i class="fas fa-ellipsis-v"></i>
                    </button>
                </div>
            </div>
        `;
        
        messagesContainer.appendChild(div);
        
        // Lazy load images
        const images = div.querySelectorAll('img[data-src]');
        images.forEach(img => {
            img.src = img.dataset.src;
            img.removeAttribute('data-src');
        });
    }
    
    // ============================================
    // SEND MESSAGE
    // ============================================
    function sendMessage() {
        const input = document.getElementById('messageInput');
        const sendBtn = document.getElementById('sendBtn');
        const content = input.value.trim();
        
        if (!content) return;
        
        // Disable input while sending
        input.disabled = true;
        sendBtn.disabled = true;
        
        const data = new FormData();
        data.append('type', chatState.currentUserId ? 'user' : 'group');
        data.append('id', chatState.currentUserId || chatState.currentGroupId);
        data.append('content', content);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'chat.php?action=send', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Clear input
                input.value = '';
                
                // Remove empty chat message if exists
                const emptyChat = document.querySelector('.empty-chat');
                if (emptyChat) emptyChat.remove();
                
                // Append sent message
                appendMessage(data.message);
                scrollToBottom();
                
                // Update conversation list
                updateConversationList(data.message);
            } else {
                showToast(data.message || 'Failed to send message', 'error');
            }
        })
        .catch(error => {
            console.error('Error sending message:', error);
            showToast('Error sending message', 'error');
        })
        .finally(() => {
            input.disabled = false;
            sendBtn.disabled = false;
            input.focus();
        });
    }
    
    // ============================================
    // FILE UPLOAD
    // ============================================
    function setupFileUpload() {
        const fileInput = document.getElementById('fileInput');
        if (!fileInput) return;
        
        fileInput.addEventListener('change', function() {
            if (this.files.length > 0) {
                const file = this.files[0];
                
                // Check file size
                if (file.size > 25 * 1024 * 1024) {
                    showToast('File too large. Max 25MB', 'error');
                    this.value = '';
                    return;
                }
                
                // Send file
                const data = new FormData();
                data.append('type', chatState.currentUserId ? 'user' : 'group');
                data.append('id', chatState.currentUserId || chatState.currentGroupId);
                data.append('file', file);
                data.append('csrf_token', KOS.csrfToken);
                
                const input = document.getElementById('messageInput');
                const sendBtn = document.getElementById('sendBtn');
                input.disabled = true;
                sendBtn.disabled = true;
                
                // Show uploading indicator
                showToast('Uploading...', 'info');
                
                fetch(KOS.apiUrl + 'chat.php?action=send_file', {
                    method: 'POST',
                    body: data
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const emptyChat = document.querySelector('.empty-chat');
                        if (emptyChat) emptyChat.remove();
                        
                        appendMessage(data.message);
                        scrollToBottom();
                        updateConversationList(data.message);
                        showToast('File sent!', 'success');
                    } else {
                        showToast(data.message || 'Failed to send file', 'error');
                    }
                })
                .catch(error => {
                    console.error('Error sending file:', error);
                    showToast('Error sending file', 'error');
                })
                .finally(() => {
                    input.disabled = false;
                    sendBtn.disabled = false;
                    this.value = '';
                });
            }
        });
    }
    
    // ============================================
    // VOICE RECORDING
    // ============================================
    function setupVoiceRecording() {
        const voiceBtn = document.getElementById('voiceBtn');
        if (!voiceBtn) return;
        
        voiceBtn.addEventListener('mousedown', startRecording);
        voiceBtn.addEventListener('mouseup', stopRecording);
        voiceBtn.addEventListener('mouseleave', stopRecording);
        
        // Touch events for mobile
        voiceBtn.addEventListener('touchstart', function(e) {
            e.preventDefault();
            startRecording();
        });
        voiceBtn.addEventListener('touchend', function(e) {
            e.preventDefault();
            stopRecording();
        });
    }
    
    function startRecording() {
        if (chatState.recording) return;
        
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                chatState.recording = true;
                chatState.audioChunks = [];
                chatState.mediaRecorder = new MediaRecorder(stream);
                
                chatState.mediaRecorder.ondataavailable = event => {
                    chatState.audioChunks.push(event.data);
                };
                
                chatState.mediaRecorder.onstop = () => {
                    const audioBlob = new Blob(chatState.audioChunks, { type: 'audio/webm' });
                    if (audioBlob.size > 0) {
                        sendVoiceMessage(audioBlob);
                    }
                    chatState.recording = false;
                    const voiceBtn = document.getElementById('voiceBtn');
                    if (voiceBtn) {
                        voiceBtn.innerHTML = '<i class="fas fa-microphone"></i>';
                        voiceBtn.classList.remove('recording');
                    }
                };
                
                chatState.mediaRecorder.start();
                
                const voiceBtn = document.getElementById('voiceBtn');
                if (voiceBtn) {
                    voiceBtn.innerHTML = '<i class="fas fa-stop"></i>';
                    voiceBtn.classList.add('recording');
                }
                
                showToast('Recording... Release to send', 'info', 5000);
            })
            .catch(error => {
                console.error('Error accessing microphone:', error);
                showToast('Unable to access microphone', 'error');
            });
    }
    
    function stopRecording() {
        if (chatState.recording && chatState.mediaRecorder) {
            chatState.mediaRecorder.stop();
        }
    }
    
    function sendVoiceMessage(blob) {
        const data = new FormData();
        data.append('type', chatState.currentUserId ? 'user' : 'group');
        data.append('id', chatState.currentUserId || chatState.currentGroupId);
        data.append('audio', blob, 'voice.webm');
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'chat.php?action=send_audio', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const emptyChat = document.querySelector('.empty-chat');
                if (emptyChat) emptyChat.remove();
                
                appendMessage(data.message);
                scrollToBottom();
                updateConversationList(data.message);
            } else {
                showToast(data.message || 'Failed to send voice message', 'error');
            }
        })
        .catch(error => {
            console.error('Error sending voice:', error);
            showToast('Error sending voice message', 'error');
        });
    }
    
    // ============================================
    // TYPING INDICATOR
    // ============================================
    function setupTypingIndicator() {
        const input = document.getElementById('messageInput');
        if (!input) return;
        
        let typingTimeout = null;
        
        input.addEventListener('input', function() {
            if (typingTimeout) {
                clearTimeout(typingTimeout);
            }
            
            // Send typing indicator
            sendTypingStatus(true);
            
            typingTimeout = setTimeout(() => {
                sendTypingStatus(false);
            }, 2000);
        });
        
        input.addEventListener('blur', function() {
            sendTypingStatus(false);
            if (typingTimeout) {
                clearTimeout(typingTimeout);
            }
        });
    }
    
    function sendTypingStatus(isTyping) {
        if (!chatState.currentUserId && !chatState.currentGroupId) return;
        
        const data = new FormData();
        data.append('type', chatState.currentUserId ? 'user' : 'group');
        data.append('id', chatState.currentUserId || chatState.currentGroupId);
        data.append('typing', isTyping ? '1' : '0');
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'chat.php?action=typing', {
            method: 'POST',
            body: data
        })
        .catch(error => console.error('Typing indicator error:', error));
    }
    
    // ============================================
    // MARK AS READ
    // ============================================
    function markAsRead(id, type) {
        const data = new FormData();
        data.append('type', type);
        data.append('id', id);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'chat.php?action=mark_read', {
            method: 'POST',
            body: data
        })
        .catch(error => console.error('Mark read error:', error));
    }
    
    // ============================================
    // UPDATE CONVERSATION LIST
    // ============================================
    function updateConversationList(message) {
        // Find conversation in list
        const convItems = document.querySelectorAll('.conversation-item');
        let found = false;
        
        convItems.forEach(item => {
            const userId = item.dataset.userId;
            if (userId && parseInt(userId) === message.sender_id) {
                // Update last message
                const lastMsg = item.querySelector('.conversation-last-msg');
                if (lastMsg) lastMsg.textContent = message.content || 'Media';
                
                // Update time
                const time = item.querySelector('.conversation-time');
                if (time) time.textContent = timeAgo(message.created_at);
                
                // Move to top
                const parent = item.parentElement;
                parent.prepend(item);
                found = true;
            }
        });
        
        if (!found && message.sender_id !== KOS.currentUser?.id) {
            // Reload conversations
            loadConversations();
        }
    }
    
    // ============================================
    // SCROLL TO BOTTOM
    // ============================================
    function scrollToBottom() {
        const container = document.getElementById('messagesContainer');
        if (container) {
            container.scrollTop = container.scrollHeight;
        }
    }
    
    // ============================================
    // REACT TO MESSAGE
    // ============================================
    function reactToMessage(messageId, emoji) {
        const data = new FormData();
        data.append('message_id', messageId);
        data.append('emoji', emoji);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'chat.php?action=react', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Update reactions in UI
                const message = document.querySelector(`.message-item[data-message-id="${messageId}"]`);
                if (message) {
                    const reactionsContainer = message.querySelector('.message-reactions');
                    if (reactionsContainer) {
                        // Update or remove
                        const existing = reactionsContainer.querySelector(`.reaction-emoji[data-emoji="${emoji}"]`);
                        if (existing) {
                            const count = parseInt(existing.textContent.match(/\d+/)?.[0] || 0);
                            if (count > 1) {
                                existing.textContent = `${emoji} ${count - 1}`;
                            } else {
                                existing.remove();
                            }
                            if (reactionsContainer.children.length === 0) {
                                reactionsContainer.remove();
                            }
                        } else {
                            const span = document.createElement('span');
                            span.className = 'reaction-emoji';
                            span.dataset.emoji = emoji;
                            span.textContent = `${emoji} 1`;
                            span.onclick = () => reactToMessage(messageId, emoji);
                            reactionsContainer.appendChild(span);
                        }
                    } else {
                        // Create reactions container
                        const footer = message.querySelector('.message-footer');
                        if (footer) {
                            const reactionsDiv = document.createElement('div');
                            reactionsDiv.className = 'message-reactions';
                            reactionsDiv.innerHTML = `
                                <span class="reaction-emoji" onclick="reactToMessage(${messageId}, '${emoji}')">
                                    ${emoji} 1
                                </span>
                            `;
                            footer.parentElement.insertBefore(reactionsDiv, footer);
                        }
                    }
                }
            } else {
                showToast(data.message || 'Failed to react', 'error');
            }
        })
        .catch(error => {
            console.error('Error reacting to message:', error);
            showToast('Error reacting', 'error');
        });
    }
    
    // ============================================
    // MESSAGE OPTIONS
    // ============================================
    function showMessageOptions(messageId) {
        // Show options modal or dropdown
        const options = [
            { label: 'Reply', action: () => replyToMessage(messageId) },
            { label: 'Forward', action: () => forwardMessage(messageId) },
            { label: 'Delete for me', action: () => deleteMessage(messageId, 'me') },
        ];
        
        if (KOS.currentUser?.id === chatState.currentUserId) {
            options.push({ label: 'Delete for everyone', action: () => deleteMessage(messageId, 'everyone') });
        }
        
        // Create context menu
        const menu = document.createElement('div');
        menu.className = 'message-context-menu';
        menu.style.cssText = `
            position: fixed;
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.2);
            padding: 8px 0;
            z-index: 9999;
            min-width: 150px;
        `;
        
        options.forEach(option => {
            const item = document.createElement('div');
            item.className = 'context-menu-item';
            item.style.cssText = `
                padding: 8px 16px;
                cursor: pointer;
                transition: background 0.2s;
            `;
            item.textContent = option.label;
            item.onmouseover = function() { this.style.background = 'var(--body-bg)'; };
            item.onmouseout = function() { this.style.background = 'transparent'; };
            item.onclick = function() {
                option.action();
                menu.remove();
            };
            menu.appendChild(item);
        });
        
        document.body.appendChild(menu);
        
        // Position menu
        const rect = document.querySelector(`.message-item[data-message-id="${messageId}"]`)?.getBoundingClientRect();
        if (rect) {
            menu.style.top = (rect.top - 20) + 'px';
            menu.style.left = (rect.right - 20) + 'px';
        }
        
        // Close on click outside
        document.addEventListener('click', function closeMenu(e) {
            if (!menu.contains(e.target)) {
                menu.remove();
                document.removeEventListener('click', closeMenu);
            }
        });
    }
    
    function replyToMessage(messageId) {
        const input = document.getElementById('messageInput');
        if (input) {
            input.value = `@${messageId} `;
            input.focus();
        }
    }
    
    function forwardMessage(messageId) {
        // Show contact selector
        showToast('Forward feature coming soon!', 'info');
    }
    
    function deleteMessage(messageId, scope) {
        if (!confirm(`Delete this message${scope === 'everyone' ? ' for everyone' : ''}?`)) return;
        
        const data = new FormData();
        data.append('message_id', messageId);
        data.append('scope', scope);
        data.append('csrf_token', KOS.csrfToken);
        
        fetch(KOS.apiUrl + 'chat.php?action=delete_message', {
            method: 'POST',
            body: data
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const message = document.querySelector(`.message-item[data-message-id="${messageId}"]`);
                if (message) {
                    message.style.transition = 'all 0.3s ease';
                    message.style.opacity = '0';
                    message.style.transform = 'scale(0.9)';
                    setTimeout(() => message.remove(), 300);
                }
                showToast('Message deleted', 'success');
            } else {
                showToast(data.message || 'Failed to delete message', 'error');
            }
        })
        .catch(error => {
            console.error('Error deleting message:', error);
            showToast('Error deleting message', 'error');
        });
    }
    
    // ============================================
    // WEB SOCKET
    // ============================================
    function setupWebSocket() {
        // WebSocket connection for real-time updates
        if (window.WebSocket) {
            const wsUrl = `ws://${window.location.host}/kos-vibes/ws`;
            try {
                const ws = new WebSocket(wsUrl);
                
                ws.onopen = function() {
                    console.log('🔌 WebSocket connected');
                    // Send authentication
                    ws.send(JSON.stringify({
                        type: 'auth',
                        user_id: KOS.currentUser?.id,
                        token: KOS.csrfToken
                    }));
                };
                
                ws.onmessage = function(event) {
                    const data = JSON.parse(event.data);
                    handleWebSocketMessage(data);
                };
                
                ws.onerror = function(error) {
                    console.error('WebSocket error:', error);
                };
                
                ws.onclose = function() {
                    console.log('🔌 WebSocket disconnected');
                    // Reconnect after 5 seconds
                    setTimeout(setupWebSocket, 5000);
                };
                
                chatState.socket = ws;
            } catch (error) {
                console.error('WebSocket connection failed:', error);
                // Fallback to polling
                setupPolling();
            }
        } else {
            // Fallback to polling
            setupPolling();
        }
    }
    
    function handleWebSocketMessage(data) {
        switch (data.type) {
            case 'new_message':
                if (data.sender_id !== KOS.currentUser?.id) {
                    // Check if this message is from the current chat
                    const isCurrentChat = data.receiver_id === KOS.currentUser?.id && 
                                       chatState.currentUserId === data.sender_id;
                    const isGroupChat = data.group_id && chatState.currentGroupId === data.group_id;
                    
                    if (isCurrentChat || isGroupChat) {
                        appendMessage(data.message);
                        scrollToBottom();
                    }
                    
                    // Update conversation list
                    if (data.sender_id !== KOS.currentUser?.id) {
                        updateConversationList(data.message);
                    }
                    
                    // Show notification if not in chat
                    if (!isCurrentChat && !isGroupChat) {
                        showNotification(data.message);
                    }
                }
                break;
                
            case 'typing':
                if (data.user_id !== KOS.currentUser?.id) {
                    showTypingIndicator(data.user_id, data.typing);
                }
                break;
                
            case 'message_deleted':
                const message = document.querySelector(`.message-item[data-message-id="${data.message_id}"]`);
                if (message) {
                    message.style.transition = 'all 0.3s ease';
                    message.style.opacity = '0';
                    message.style.transform = 'scale(0.9)';
                    setTimeout(() => message.remove(), 300);
                }
                break;
                
            case 'online_status':
                updateOnlineStatus(data.user_id, data.status);
                break;
                
            case 'reaction':
                const msg = document.querySelector(`.message-item[data-message-id="${data.message_id}"]`);
                if (msg) {
                    const reactions = msg.querySelector('.message-reactions');
                    if (reactions) {
                        // Update reactions UI
                    }
                }
                break;
                
            case 'read_receipt':
                const readMsgs = document.querySelectorAll(`.message-item[data-message-id]`);
                readMsgs.forEach(msg => {
                    const status = msg.querySelector('.message-status');
                    if (status && parseInt(msg.dataset.messageId) <= data.message_id) {
                        status.innerHTML = '<i class="fas fa-check-double"></i>';
                    }
                });
                break;
        }
    }
    
    function showTypingIndicator(userId, isTyping) {
        const container = document.getElementById('typingIndicator');
        if (!container) return;
        
        if (isTyping && userId === chatState.currentUserId) {
            container.innerHTML = `
                <div class="typing-dots">
                    <span></span><span></span><span></span>
                </div>
                <span class="typing-text">typing...</span>
            `;
            container.style.display = 'flex';
        } else {
            container.style.display = 'none';
        }
    }
    
    function updateOnlineStatus(userId, status) {
        const convItems = document.querySelectorAll('.conversation-item');
        convItems.forEach(item => {
            if (parseInt(item.dataset.userId) === userId) {
                const indicator = item.querySelector('.online-indicator');
                if (indicator) {
                    indicator.style.display = status ? 'inline' : 'none';
                }
            }
        });
    }
    
    function showNotification(message) {
        if (Notification.permission === 'granted') {
            const notification = new Notification('New message on KOS VIBES', {
                body: message.full_name + ': ' + (message.content || 'Media'),
                icon: message.avatar || KOS.assetsUrl + 'images/logo.png',
                tag: 'chat_message'
            });
            
            notification.onclick = function() {
                window.focus();
                if (message.sender_id) {
                    window.location.href = KOS.baseUrl + 'messages?user=' + message.sender_id;
                }
            };
        }
    }
    
    // ============================================
    // POLLING FALLBACK
    // ============================================
    function setupPolling() {
        setInterval(() => {
            if (!document.hidden && (chatState.currentUserId || chatState.currentGroupId)) {
                // Check for new messages
                const data = new FormData();
                data.append('type', chatState.currentUserId ? 'user' : 'group');
                data.append('id', chatState.currentUserId || chatState.currentGroupId);
                data.append('last_id', chatState.lastMessageId || 0);
                data.append('csrf_token', KOS.csrfToken);
                
                fetch(KOS.apiUrl + 'chat.php?action=poll', {
                    method: 'POST',
                    body: data
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.messages && data.messages.length > 0) {
                        data.messages.forEach(msg => {
                            appendMessage(msg);
                        });
                        scrollToBottom();
                        chatState.lastMessageId = data.messages[data.messages.length - 1]?.id;
                    }
                })
                .catch(error => console.error('Polling error:', error));
            }
        }, 3000);
    }
    
    // ============================================
    // SETUP EVENT LISTENERS
    // ============================================
    function setupEventListeners() {
        // Send button
        const sendBtn = document.getElementById('sendBtn');
        if (sendBtn) {
            sendBtn.addEventListener('click', sendMessage);
        }
        
        // Enter to send
        const input = document.getElementById('messageInput');
        if (input) {
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    sendMessage();
                }
            });
        }
        
        // Emoji picker
        const emojiBtn = document.getElementById('emojiBtn');
        const emojiPicker = document.getElementById('emojiPicker');
        
        if (emojiBtn && emojiPicker) {
            emojiBtn.addEventListener('click', function() {
                emojiPicker.style.display = emojiPicker.style.display === 'block' ? 'none' : 'block';
            });
            
            emojiPicker.addEventListener('click', function(e) {
                const emoji = e.target.closest('.emoji-option');
                if (emoji) {
                    const input = document.getElementById('messageInput');
                    if (input) {
                        const cursorPos = input.selectionStart;
                        const text = input.value;
                        input.value = text.slice(0, cursorPos) + emoji.dataset.emoji + text.slice(cursorPos);
                        input.focus();
                        input.selectionStart = input.selectionEnd = cursorPos + emoji.dataset.emoji.length;
                    }
                    emojiPicker.style.display = 'none';
                }
            });
            
            // Close emoji picker on outside click
            document.addEventListener('click', function(e) {
                if (!emojiBtn.contains(e.target) && !emojiPicker.contains(e.target)) {
                    emojiPicker.style.display = 'none';
                }
            });
        }
        
        // Attach file button
        const attachBtn = document.getElementById('attachBtn');
        const fileInput = document.getElementById('fileInput');
        if (attachBtn && fileInput) {
            attachBtn.addEventListener('click', function() {
                fileInput.click();
            });
        }
        
        // Voice button
        const voiceBtn = document.getElementById('voiceBtn');
        if (voiceBtn) {
            // Setup handled in setupVoiceRecording
        }
        
        // Refresh messages event
        document.addEventListener('refreshMessages', function() {
            if (chatState.currentUserId) {
                chatState.page = 1;
                chatState.hasMore = true;
                const messagesContainer = document.getElementById('messagesContainer');
                if (messagesContainer) {
                    messagesContainer.innerHTML = '';
                    loadMessages('user', chatState.currentUserId);
                }
            } else if (chatState.currentGroupId) {
                chatState.page = 1;
                chatState.hasMore = true;
                const messagesContainer = document.getElementById('messagesContainer');
                if (messagesContainer) {
                    messagesContainer.innerHTML = '';
                    loadMessages('group', chatState.currentGroupId);
                }
            }
        });
    }
    
    // ============================================
    // INITIALIZE
    // ============================================
    if (document.querySelector('.chat-container')) {
        init();
    }
    
})();