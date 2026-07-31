<?php
// chat_component.php
?>
<style>
    .chat-container {
        display: flex;
        height: 600px;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 16px;
        overflow: hidden;
        margin-bottom: 22px;
    }
    .chat-sidebar {
        width: 320px;
        border-right: 1px solid var(--border);
        display: flex;
        flex-direction: column;
        background: rgba(0, 0, 0, 0.25);
        flex-shrink: 0;
    }
    .chat-main {
        flex: 1;
        display: flex;
        flex-direction: column;
        background: var(--surface);
        min-width: 0;
    }
    .contact-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 16px;
        border-bottom: 1px solid var(--border);
        cursor: pointer;
        transition: background 0.2s;
    }
    .contact-item:hover {
        background: rgba(0, 229, 255, 0.05);
    }
    .contact-item.active {
        background: rgba(0, 229, 255, 0.12);
        border-left: 4px solid var(--accent);
    }
    .chat-avatar-sm {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--primary), var(--accent));
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 16px;
        flex-shrink: 0;
        overflow: hidden;
    }
    .chat-avatar-sm img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .msg-bubble {
        max-width: 72%;
        padding: 11px 16px;
        border-radius: 16px;
        font-size: 0.9rem;
        line-height: 1.45;
        word-break: break-word;
        position: relative;
    }
    .msg-bubble.mine {
        background: linear-gradient(135deg, var(--primary), #0066FF);
        color: #fff;
        border-bottom-right-radius: 4px;
        box-shadow: 0 4px 12px rgba(18, 0, 255, 0.3);
    }
    .msg-bubble.theirs {
        background: var(--surface2);
        border: 1px solid var(--border);
        color: var(--text);
        border-bottom-left-radius: 4px;
    }
    .msg-time {
        font-size: 0.68rem;
        opacity: 0.75;
        margin-top: 4px;
        text-align: right;
    }
    .unread-pill {
        background: var(--accent);
        color: #000;
        font-weight: 800;
        font-size: 0.72rem;
        padding: 2px 8px;
        border-radius: 10px;
    }
    @media (max-width: 768px) {
        .chat-container { height: 500px; flex-direction: column; }
        .chat-sidebar { width: 100%; height: 180px; border-right: none; border-bottom: 1px solid var(--border); }
    }
</style>

<div class="chat-container">
    <!-- Left Sidebar: Contacts & Rooms -->
    <div class="chat-sidebar">
        <div class="p-3 border-bottom" style="border-color: var(--border) !important;">
            <div class="position-relative">
                <input type="text" id="chat-search" class="search-input w-100" placeholder="Search contacts..." onkeyup="filterContacts()">
            </div>
        </div>
        <div class="flex-grow-1 overflow-y-auto" id="contacts-list">
            <!-- Dynamically populated -->
        </div>
    </div>

    <!-- Right Pane: Active Chat -->
    <div class="chat-main">
        <!-- Header -->
        <div class="p-3 border-bottom d-flex align-items-center justify-content-between" style="border-color: var(--border) !important; background: rgba(0,0,0,0.15);">
            <div class="d-flex align-items-center gap-3">
                <div class="chat-avatar-sm" id="chat-active-avatar">
                    <i class="fas fa-comments"></i>
                </div>
                <div>
                    <h6 class="fw-bold mb-0" id="chat-active-name">General Discussion Room</h6>
                    <small class="text-muted-custom" id="chat-active-role" style="font-size:0.75rem;">Public Room for All Students & Lecturers</small>
                </div>
            </div>
            <button type="button" class="btn-clear py-1 px-3" style="font-size:0.8rem;" onclick="loadMessages()">
                <i class="fas fa-rotate me-1"></i> Refresh
            </button>
        </div>

        <!-- Messages Area -->
        <div class="p-3 flex-grow-1 overflow-y-auto" id="chat-messages-box">
            <div class="text-center text-muted-custom py-5">
                <i class="fas fa-spinner fa-spin fs-4 mb-2"></i>
                <p class="small mb-0">Loading messages…</p>
            </div>
        </div>

        <!-- Input Area -->
        <div class="p-3 border-top" style="border-color: var(--border) !important; background: rgba(0,0,0,0.15);">
            <form id="chat-form" onsubmit="submitChatMessage(event)" class="d-flex gap-2 align-items-center">
                <input type="text" id="chat-input" class="form-control-custom" placeholder="Type your message here..." autocomplete="off" required>
                <button type="submit" class="btn-glow flex-shrink-0 px-4">
                    <i class="fas fa-paper-plane me-1"></i> Send
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    let activeReceiverId = 0; // 0 = General Discussion Room
    let activeReceiverName = 'General Discussion Room';
    let activeReceiverPic = '';
    let activeReceiverRole = 'Public Room for All Students & Lecturers';
    let lastMessagesCount = 0;

    function filterContacts() {
        loadContacts();
    }

    function loadContacts() {
        const search = document.getElementById('chat-search').value.trim();
        fetch('chat_api.php?action=contacts&search=' + encodeURIComponent(search))
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    renderContacts(data.contacts);
                }
            })
            .catch(err => console.error('Error loading contacts:', err));
    }

    function renderContacts(contacts) {
        const container = document.getElementById('contacts-list');
        let html = '';

        // General Discussion Room
        const isGeneralActive = (activeReceiverId === 0);
        html += `
            <div class="contact-item ${isGeneralActive ? 'active' : ''}" onclick="selectContact(0, 'General Discussion Room', '', 'Public Room for All Students & Lecturers')">
                <div class="chat-avatar-sm">
                    <i class="fas fa-comments"></i>
                </div>
                <div class="flex-grow-1 min-w-0">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold text-truncate small">General Discussion</span>
                        <span class="badge bg-primary text-uppercase" style="font-size:0.6rem;">Public</span>
                    </div>
                    <div class="small text-muted-custom text-truncate" style="font-size:0.75rem;">Open room for all users</div>
                </div>
            </div>
        `;

        contacts.forEach(c => {
            const isActive = (activeReceiverId === parseInt(c.id));
            const avatarHtml = c.profile_pic ? `<img src="${escapeHtml(c.profile_pic)}" alt="Pic">` : `<i class="fas fa-user"></i>`;
            const roleBadge = c.role === 'lecturer' ? '<span class="badge bg-info text-dark" style="font-size:0.6rem;">Lecturer</span>' : '<span class="badge bg-secondary" style="font-size:0.6rem;">Student</span>';
            const unreadBadge = c.unread > 0 ? `<span class="unread-pill ms-auto">${c.unread}</span>` : '';

            html += `
                <div class="contact-item ${isActive ? 'active' : ''}" onclick="selectContact(${c.id}, '${escapeJs(c.display_name)}', '${escapeJs(c.profile_pic || '')}', '${escapeJs(c.sub_info)}')">
                    <div class="chat-avatar-sm">
                        ${avatarHtml}
                    </div>
                    <div class="flex-grow-1 min-w-0">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-bold text-truncate small">${escapeHtml(c.display_name)}</span>
                            ${roleBadge}
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small text-muted-custom text-truncate" style="font-size:0.75rem;">${escapeHtml(c.last_message || c.sub_info)}</span>
                            ${unreadBadge}
                        </div>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;
    }

    function selectContact(id, name, pic, role) {
        activeReceiverId = id;
        activeReceiverName = name;
        activeReceiverPic = pic;
        activeReceiverRole = role;

        // Update header
        document.getElementById('chat-active-name').textContent = name;
        document.getElementById('chat-active-role').textContent = role;
        const avatarBox = document.getElementById('chat-active-avatar');
        if (id === 0) {
            avatarBox.innerHTML = '<i class="fas fa-comments"></i>';
        } else if (pic) {
            avatarBox.innerHTML = `<img src="${escapeHtml(pic)}" alt="Pic">`;
        } else {
            avatarBox.innerHTML = '<i class="fas fa-user"></i>';
        }

        loadContacts();
        loadMessages();
    }

    function loadMessages() {
        fetch('chat_api.php?action=fetch&receiver_id=' + activeReceiverId)
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    renderMessages(data.messages);
                }
            })
            .catch(err => console.error('Error fetching messages:', err));
    }

    function renderMessages(messages) {
        const box = document.getElementById('chat-messages-box');

        if (messages.length === 0) {
            box.innerHTML = `
                <div class="text-center text-muted-custom py-5">
                    <i class="fas fa-paper-plane fs-3 mb-2" style="opacity:0.3;"></i>
                    <p class="small mb-0">No messages yet. Send a message to start the conversation!</p>
                </div>
            `;
            return;
        }

        let html = '';
        messages.forEach(m => {
            if (m.is_mine) {
                html += `
                    <div class="d-flex justify-content-end mb-3">
                        <div class="msg-bubble mine">
                            <div>${escapeHtml(m.message)}</div>
                            <div class="msg-time">${m.formatted_time}</div>
                        </div>
                    </div>
                `;
            } else {
                const avatarHtml = m.profile_pic ? `<img src="${escapeHtml(m.profile_pic)}" alt="Pic">` : `<i class="fas fa-user"></i>`;
                html += `
                    <div class="d-flex justify-content-start gap-2 mb-3">
                        <div class="chat-avatar-sm" style="width:32px;height:32px;font-size:12px;">
                            ${avatarHtml}
                        </div>
                        <div class="msg-bubble theirs">
                            <div class="fw-bold mb-1" style="font-size:0.75rem; color:var(--accent);">${escapeHtml(m.sender_name)}</div>
                            <div>${escapeHtml(m.message)}</div>
                            <div class="msg-time">${m.formatted_time}</div>
                        </div>
                    </div>
                `;
            }
        });

        const shouldScroll = box.scrollTop + box.clientHeight >= box.scrollHeight - 100 || messages.length !== lastMessagesCount;
        box.innerHTML = html;
        lastMessagesCount = messages.length;

        if (shouldScroll) {
            box.scrollTop = box.scrollHeight;
        }
    }

    function submitChatMessage(e) {
        e.preventDefault();
        const input = document.getElementById('chat-input');
        const message = input.value.trim();
        if (!message) return;

        const formData = new FormData();
        formData.append('action', 'send');
        formData.append('receiver_id', activeReceiverId);
        formData.append('message', message);

        input.value = '';

        fetch('chat_api.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                loadMessages();
                loadContacts();
            } else if (data.error) {
                alert(data.error);
            }
        })
        .catch(err => console.error('Error sending message:', err));
    }

    function updateUnreadBadge() {
        fetch('chat_api.php?action=unread_count')
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const badge = document.getElementById('chat-unread-badge');
                    if (badge) {
                        if (data.unread > 0) {
                            badge.textContent = data.unread;
                            badge.classList.remove('d-none');
                        } else {
                            badge.classList.add('d-none');
                        }
                    }
                }
            });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

    function escapeJs(str) {
        if (!str) return '';
        return str.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
    }

    // Initial load
    loadContacts();
    loadMessages();
    updateUnreadBadge();

    // Polling intervals
    setInterval(loadMessages, 3000);
    setInterval(loadContacts, 5000);
    setInterval(updateUnreadBadge, 5000);
</script>
