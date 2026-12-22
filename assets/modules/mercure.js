import htmx from 'htmx.org';
import { wasAtBottom } from './scroll.js';
import { logger } from './logger.js';

let isRedirecting = false;
let offlineBannerTimer = null;

function isSameOriginUrl(url) {
    if (!url || typeof url !== 'string') return false;
    if (url.startsWith('/') && !url.startsWith('//')) return true;
    try {
        const parsed = new URL(url, window.location.origin);
        return parsed.origin === window.location.origin;
    } catch {
        return false;
    }
}

function safeRedirectToLogin(reason = '') {
    if (isRedirecting) return;
    isRedirecting = true;
    logger.log(`Redirecting to login due to: ${reason}`);
    showOfflineBanner(true, window.trans('Votre session a expiré. Redirection vers la page de connexion dans 5 secondes...'));

    const reconnectBtn = document.querySelector('.offline-reconnect-btn');
    if (reconnectBtn) {
        reconnectBtn.disabled = true;
        reconnectBtn.textContent = window.trans('Session expirée...');
    }

    setTimeout(() => {
        window.location.href = '/login';
    }, 5000);
}

let typingTimeout = null;
let isCurrentlyTyping = false;
let currentInitializedChannelSlug = null;
const typingInitializedInputs = new WeakSet();
const typingInitializedForms = new WeakSet();

function updateMercureStatus(isConnected, text, stateClass = null) {
    const activeStatusBadge = document.getElementById('mercure-status');
    if (!activeStatusBadge) return;

    const dot = activeStatusBadge.querySelector('.status-dot');
    const label = activeStatusBadge.querySelector('.status-text');

    if (dot && label) {
        if (stateClass) {
            dot.className = `status-dot ${stateClass}`;
        } else {
            dot.className = isConnected ? 'status-dot connected' : 'status-dot disconnected';
        }
        label.textContent = text;
    }
}

function isCurrentUserBusy() {
    const statusBadge = document.getElementById('mercure-status');
    if (!statusBadge) return false;
    const currentUsername = statusBadge.getAttribute('data-current-username');
    if (!currentUsername) return false;
    const currentUserDot = document.querySelector(`.status-dot[data-username="${currentUsername}"]`);
    return currentUserDot && currentUserDot.classList.contains('busy');
}

export function handleUserStatusChanged(data) {
    const username = data.username;
    const newStatus = data.status;
    const label = window.trans(data.statusLabel);

    const statusBadge = document.getElementById('mercure-status');
    const currentUsername = statusBadge ? statusBadge.getAttribute('data-current-username') : null;

    if (isCurrentUserBusy() && username !== currentUsername) {
        return;
    }

    const wasBusy = (username === currentUsername) ? isCurrentUserBusy() : false;

    document.querySelectorAll(`[data-username="${username}"]`).forEach(el => {
        if (data.statusOverride !== undefined) {
            el.setAttribute('data-status-override', data.statusOverride || 'auto');
        }
        if (data.lastActive !== undefined) {
            el.setAttribute('data-last-active', data.lastActive || '');
        }
        if (window.updateElementStatus) {
            window.updateElementStatus(el, newStatus, label);
        }
    });

    if (username === currentUsername) {
        const isBusyNow = isCurrentUserBusy();
        if (wasBusy && !isBusyNow) {
            window.location.reload();
        }
    }
}

export function handleModerationCountChanged(data) {
    const count = typeof data.count === 'number' ? data.count : parseInt(data.count, 10) || 0;

    // 1. Header moderation alert button
    const headerAlertContainer = document.getElementById('header-moderation-alert');
    if (headerAlertContainer) {
        headerAlertContainer.textContent = '';
        if (count > 0) {
            const titleText = window.trans ? window.trans('%count% message(s) à modérer', {'%count%': count}) : `${count} message(s) à modérer`;
            const link = document.createElement('a');
            link.href = '/admin/moderation';
            link.className = 'btn-moderation-alert';
            link.title = titleText;
            link.setAttribute('hx-boost', 'false');
            link.appendChild(document.createTextNode('🛡️ '));
            const badge = document.createElement('span');
            badge.className = 'badge-count';
            badge.textContent = String(count);
            link.appendChild(badge);
            headerAlertContainer.appendChild(link);
        }
    }

    // 2. User dropdown menu badge
    const userMenuBadge = document.getElementById('user-menu-mod-badge');
    if (userMenuBadge) {
        if (count > 0) {
            userMenuBadge.textContent = count.toString();
            userMenuBadge.style.display = 'inline-flex';
        } else {
            userMenuBadge.style.display = 'none';
        }
    }

    // 3. Admin navigation badge (if on /admin pages)
    const adminNavBadge = document.getElementById('admin-nav-mod-badge');
    if (adminNavBadge) {
        if (count > 0) {
            adminNavBadge.textContent = count.toString();
            adminNavBadge.style.display = 'inline-flex';
        } else {
            adminNavBadge.style.display = 'none';
        }
    }
}

export function initTypingIndicator() {
    const messageInput = document.getElementById('message');
    if (!messageInput || typingInitializedInputs.has(messageInput)) return;

    const chatHeader = document.querySelector('.chat-header');
    const statusBadge = document.getElementById('mercure-status');
    const channelSlug = chatHeader?.getAttribute('data-active-channel-slug') || statusBadge?.getAttribute('data-active-channel-slug');
    if (!channelSlug) return;

    if (currentInitializedChannelSlug !== channelSlug) {
        currentInitializedChannelSlug = channelSlug;
    }

    typingInitializedInputs.add(messageInput);

    const getActiveSlug = () => {
        const header = document.querySelector('.chat-header');
        const badge = document.getElementById('mercure-status');
        return header?.getAttribute('data-active-channel-slug') || badge?.getAttribute('data-active-channel-slug') || channelSlug;
    };

    messageInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.altKey) {
            if (isCurrentlyTyping) {
                isCurrentlyTyping = false;
                if (typingTimeout) {
                    clearTimeout(typingTimeout);
                    typingTimeout = null;
                }
                sendTypingStatus(getActiveSlug(), false);
            }
        }
    });

    messageInput.addEventListener('input', () => {
        const hasText = messageInput.value.trim() !== '';

        if (hasText) {
            if (!isCurrentlyTyping) {
                isCurrentlyTyping = true;
                sendTypingStatus(getActiveSlug(), true);
            }

            if (typingTimeout) {
                clearTimeout(typingTimeout);
            }

            typingTimeout = setTimeout(() => {
                isCurrentlyTyping = false;
                sendTypingStatus(getActiveSlug(), false);
            }, 3000);
        } else {
            if (isCurrentlyTyping) {
                isCurrentlyTyping = false;
                if (typingTimeout) {
                    clearTimeout(typingTimeout);
                    typingTimeout = null;
                }
                sendTypingStatus(getActiveSlug(), false);
            }
        }
    });

    const form = messageInput.closest('form');
    if (form && !typingInitializedForms.has(form)) {
        typingInitializedForms.add(form);
        form.addEventListener('submit', () => {
            if (typingTimeout) {
                clearTimeout(typingTimeout);
                typingTimeout = null;
            }
            if (isCurrentlyTyping) {
                isCurrentlyTyping = false;
                sendTypingStatus(getActiveSlug(), false);
            }
        });
    }
}

export function sendTypingStatus(channelSlug, isTyping) {
    const tokenMeta = document.querySelector('meta[name="csrf-token"]');
    const headers = {
        'Content-Type': 'application/x-www-form-urlencoded',
    };
    if (tokenMeta) {
        headers['X-CSRF-Token'] = tokenMeta.content;
    }
    fetch(`/channel/${channelSlug}/typing`, {
        method: 'POST',
        headers,
        body: new URLSearchParams({ isTyping: isTyping ? '1' : '0' }),
    }).catch(() => {});
}


export function showOfflineBanner(show, text = 'Connexion avec le serveur perdue. Tentative de reconnexion...') {
    let banner = document.getElementById('mercure-offline-banner');

    if (show) {
        if (!banner) {
            const feedContainer = document.getElementById('live-feed');
            if (feedContainer) {
                banner = document.createElement('div');
                banner.id = 'mercure-offline-banner';
                banner.className = 'offline-banner';
                feedContainer.parentNode.insertBefore(banner, feedContainer);
            }
        }
        if (banner) {
            banner.textContent = '';

            const content = document.createElement('div');
            content.className = 'offline-banner-content';

            const icon = document.createElement('span');
            icon.className = 'offline-banner-icon';
            icon.textContent = '⚠️';

            const label = document.createElement('span');
            label.className = 'offline-banner-text';
            label.textContent = String(text);

            content.append(icon, label);

            const reconnectBtn = document.createElement('button');
            reconnectBtn.type = 'button';
            reconnectBtn.className = 'offline-reconnect-btn';
            reconnectBtn.textContent = window.trans('Reconnexion');
            reconnectBtn.addEventListener('click', () => manualReconnect(reconnectBtn));

            banner.append(content, reconnectBtn);
            banner.style.display = 'flex';
        }
    } else {
        if (banner) {
            banner.style.display = 'none';
        }
    }
}

export function manualReconnect(button) {
    if (isRedirecting) return;
    if (button) {
        button.disabled = true;
        button.textContent = window.trans('Vérification...');
    }

    const el = document.createElement('div');
    el.style.display = 'none';
    document.body.appendChild(el);

    el.addEventListener('htmx:beforeSwap', function onSwap(e) {
        if (e.detail.elt !== el) return;
        el.removeEventListener('htmx:beforeSwap', onSwap);
        e.detail.shouldSwap = false;
        el.remove();

        const xhr = e.detail.xhr;
        if (xhr.responseURL && xhr.responseURL.includes('/login')) {
            safeRedirectToLogin('Redirected to login');
            return;
        }
        const status = xhr.status;
        if (status === 401 || status === 403) {
            safeRedirectToLogin(`Status ${status}`);
            return;
        }
        if (status >= 200 && status < 300) {
            window.location.reload();
            return;
        }
        if (button) {
            button.disabled = false;
            button.textContent = window.trans('Reconnexion');
        }
        showOfflineBanner(true, window.trans('Le serveur ne répond pas. Veuillez réessayer dans quelques instants.'));
    });

    el.addEventListener('htmx:responseError', function onError(e) {
        if (e.detail.elt !== el) return;
        el.removeEventListener('htmx:responseError', onError);
        el.remove();
        if (button) {
            button.disabled = false;
            button.textContent = window.trans('Reconnexion');
        }
        safeRedirectToLogin('Session invalid');
    });

    htmx.ajax('GET', '/user/ping', {target: el, swap: 'innerHTML'});
}

// HTMX SSE connection event listeners
export const APP_MERCURE_EVENTS = [
    'user_status_changed',
    'moderation_count_changed',
    'personal_notification',
    'channel_notification',
    'invitation_received',
    'channel_deleted',
    'kanban_columns_changed',
    'kanban_card_moved',
    'kanban_card_updated',
    'help_stream_update',
];

export function attachMercureEventSourceListeners(source) {
    if (!source || source._mercureAttached) return;
    source._mercureAttached = true;

    for (const eventName of APP_MERCURE_EVENTS) {
        source.addEventListener(eventName, (event) => {
            handleSseEvent(eventName, event.data);
        });
    }
}

if (htmx) {
    const originalCreateEventSource = htmx.createEventSource || ((url) => new EventSource(url, { withCredentials: true }));
    htmx.createEventSource = function(url) {
        const source = originalCreateEventSource(url);
        attachMercureEventSourceListeners(source);
        return source;
    };
}

document.body.addEventListener('htmx:sseOpen', (event) => {
    if (event.detail?.source) {
        attachMercureEventSourceListeners(event.detail.source);
    }
    if (offlineBannerTimer) {
        window.clearTimeout(offlineBannerTimer);
        offlineBannerTimer = null;
    }
    updateMercureStatus(true, window.AppTranslations?.['Connecté au Hub'] || 'Connecté au Hub');
    showOfflineBanner(false);
});

document.body.addEventListener('htmx:sseError', () => {
    const el = document.createElement('div');
    el.style.display = 'none';
    document.body.appendChild(el);

    const offlineText = window.AppTranslations?.['Connexion au serveur perdue. Tentative de reconnexion...'] || 'Connexion au serveur perdue. Tentative de reconnexion...';
    const showOfflineNow = () => {
        updateMercureStatus(false, window.AppTranslations?.['Connexion interrompue'] || 'Connexion interrompue', 'disconnected');
        showOfflineBanner(true, offlineText);
    };
    // A transient SSE drop (e.g. during navigation) must not flash the banner:
    // when the ping proves the server is still reachable, only show it after a
    // short grace period, cancelled as soon as the connection comes back.
    const scheduleOfflineBanner = () => {
        if (offlineBannerTimer) return;
        offlineBannerTimer = window.setTimeout(() => {
            offlineBannerTimer = null;
            showOfflineNow();
        }, 6000);
    };

    el.addEventListener('htmx:beforeSwap', function onSwap(e) {
        if (e.detail.elt !== el) return;
        el.removeEventListener('htmx:beforeSwap', onSwap);
        e.detail.shouldSwap = false;
        el.remove();

        const xhr = e.detail.xhr;
        if (xhr.responseURL && xhr.responseURL.includes('/login')) {
            safeRedirectToLogin('Redirected to login');
            return;
        }
        if (xhr.status === 401 || xhr.status === 403) {
            safeRedirectToLogin(`Status ${xhr.status}`);
            return;
        }
        scheduleOfflineBanner();
    });

    el.addEventListener('htmx:responseError', function onError(e) {
        if (e.detail.elt !== el) return;
        el.removeEventListener('htmx:responseError', onError);
        el.remove();
        showOfflineNow();
    });

    htmx.ajax('GET', '/user/ping', {target: el, swap: 'innerHTML'});
});

const recentSseEvents = new Map();

export function handleSseEvent(type, data) {
    if (!type) return;

    // Deduplicate identical SSE events that bubble up from multiple trigger elements in the DOM
    const eventKey = `${type}:${data}`;
    const now = Date.now();
    const lastSeen = recentSseEvents.get(eventKey);
    if (lastSeen && (now - lastSeen) < 1000) {
        return;
    }
    recentSseEvents.set(eventKey, now);

    if (recentSseEvents.size > 100) {
        for (const [key, time] of recentSseEvents.entries()) {
            if (now - time > 5000) {
                recentSseEvents.delete(key);
            }
        }
    }

    logger.log(`[Mercure SSE] Event received: type="${type}"`, data);

    if (type === 'help_stream_update') {
        try {
            const parser = new DOMParser();
            const doc = parser.parseFromString(data, 'text/html');
            const oobElem = doc.querySelector('[hx-swap-oob]');
            if (oobElem) {
                const channelSlug = oobElem.getAttribute('data-channel-slug');
                const statusBadge = document.getElementById('mercure-status');
                const activeChannelSlug = statusBadge ? statusBadge.getAttribute('data-active-channel-slug') : null;
                if (channelSlug && channelSlug !== activeChannelSlug) {
                    const channelLink = document.querySelector(`.channel-link[data-channel-slug="${channelSlug}"]`);
                    if (channelLink) {
                        channelLink.classList.add('unread');
                        let badge = channelLink.querySelector('.unread-badge');
                        if (!badge) {
                            badge = document.createElement('span');
                            badge.className = 'unread-badge';
                            badge.textContent = '0';
                            channelLink.appendChild(badge);
                        }
                        if (!window.processedHelpUnread) {
                            window.processedHelpUnread = new Set();
                        }
                        const id = oobElem.id;
                        if (!window.processedHelpUnread.has(id)) {
                            window.processedHelpUnread.add(id);
                            const currentCount = parseInt(badge.textContent, 10) || 0;
                            badge.textContent = (currentCount + 1).toString();
                        }
                        badge.style.display = 'inline-flex';
                    }
                    return;
                }

                const id = oobElem.id;
                const existing = document.getElementById(id);
                if (existing) {
                    if (window.Idiomorph) {
                        window.Idiomorph.morph(existing, oobElem);
                    } else {
                        existing.replaceWith(oobElem);
                    }
                    if (window.htmx) {
                        window.htmx.process(existing);
                    }
                    if (window.highlightAllCodeBlocks) {
                        window.highlightAllCodeBlocks(existing);
                    }
                    if (window.initCodeBlockCopyButtons) {
                        window.initCodeBlockCopyButtons(existing);
                    }
                } else {
                    const liveFeed = document.getElementById('live-feed');
                    if (liveFeed) {
                        const emptyState = document.getElementById('feed-empty-state');
                        if (emptyState) {
                            emptyState.remove();
                        }
                        oobElem.removeAttribute('hx-swap-oob');
                        liveFeed.appendChild(oobElem);
                        if (window.htmx) {
                            window.htmx.process(oobElem);
                        }
                        if (window.highlightAllCodeBlocks) {
                            window.highlightAllCodeBlocks(oobElem);
                        }
                        if (window.initCodeBlockCopyButtons) {
                            window.initCodeBlockCopyButtons(oobElem);
                        }
                    }
                }

                if (wasAtBottom) {
                    const feed = document.getElementById('live-feed');
                    if (feed) {
                        feed.scrollTop = feed.scrollHeight;
                    }
                }
            }
        } catch (err) {
            logger.error('Error handling help stream update:', err);
        }
        return;
    }

    // Ignore non-JSON payload SSE events (raw HTML for messages or "ping" for typing indicators)
    if (type.startsWith('message_') || type.startsWith('typing_')) {
        logger.log(`[Mercure SSE] Passing raw event "${type}" directly to HTMX handlers`);
        return;
    }

    try {
        const parsed = typeof data === 'string' ? JSON.parse(data) : data;
        if (type === 'user_status_changed') {
            handleUserStatusChanged(parsed);
        } else if (type === 'moderation_count_changed') {
            handleModerationCountChanged(parsed);
        } else if (type === 'personal_notification' || type === 'channel_notification') {
            if (window.handleGlobalNotification) {
                window.handleGlobalNotification(parsed);
            }
            if (window.updateChannelLastMessageDate) {
                window.updateChannelLastMessageDate(parsed.channelSlug);
            }

            // Auto-refresh Kanban board if a new message (task) is added to the active channel
            if (type === 'channel_notification') {
                const board = document.getElementById('kanban-board');
                const statusBadge = document.getElementById('mercure-status');
                const activeChannelSlug = statusBadge ? statusBadge.getAttribute('data-active-channel-slug') : null;
                if (board && activeChannelSlug === parsed.channelSlug) {
                    htmx.ajax('GET', `/channels/${activeChannelSlug}/kanban`, {
                        target: '#live-feed',
                        swap: 'innerHTML transition:false',
                    });
                }
            }
        } else if (type === 'invitation_received') {
            if (window.handleInvitationNotification) {
                window.handleInvitationNotification(parsed);
            }
        } else if (type === 'channel_deleted') {
            const channelLink = document.querySelector(
                `.channel-link[data-channel-slug="${parsed.channelSlug}"]`,
            );
            if (channelLink) {
                channelLink.remove();
            }

            const sidebarItem = document.querySelector(
                `.subchannels-sidebar-item[href*="/${parsed.channelSlug}"]`,
            );
            if (sidebarItem) {
                sidebarItem.remove();
            }

            const statusBadge = document.getElementById('mercure-status');
            if (statusBadge) {
                const activeChannelSlug = statusBadge.getAttribute('data-active-channel-slug');
                if (parsed.channelSlug === activeChannelSlug) {
                    window.location.href = isSameOriginUrl(parsed.redirectUrl) ? parsed.redirectUrl : '/';
                }
            }
        } else if (type === 'kanban_columns_changed') {
            const board = document.getElementById('kanban-board');
            if (board) {
                htmx.ajax('GET', `/channels/${parsed.channelSlug}/kanban`, {
                    target: '#live-feed',
                    swap: 'innerHTML transition:false',
                });
            }
        } else if (type === 'kanban_card_moved' || type === 'kanban_card_updated') {
            if (parsed.htmlOob) {
                const parser = new DOMParser();
                const doc = parser.parseFromString(parsed.htmlOob, 'text/html');
                const oobElem = doc.querySelector('[hx-swap-oob]');
                if (oobElem) {
                    const id = oobElem.id;
                    const existing = document.getElementById(id);
                    if (existing && window.Idiomorph) {
                        window.Idiomorph.morph(existing, oobElem);
                    }
                }
            }

            if (parsed.kanbanCardHtml) {
                const parser = new DOMParser();
                const doc = parser.parseFromString(parsed.kanbanCardHtml, 'text/html');
                const cardElem = doc.querySelector('.kanban-card');
                if (cardElem) {
                    const id = cardElem.id;
                    const existing = document.getElementById(id);
                    if (existing && window.Idiomorph) {
                        window.Idiomorph.morph(existing, cardElem);
                    }
                }
            }

            if (type === 'kanban_card_moved') {
                const board = document.getElementById('kanban-board');
                if (board) {
                    const card = document.getElementById(`kanban-card-${parsed.messageId}`);
                    if (card) {
                        const colId = parsed.columnId !== null && parsed.columnId !== undefined ? parsed.columnId : 'null';
                        const targetCol = board.querySelector(`.kanban-column-body[data-column-id="${colId}"]`);
                        if (targetCol && card.parentElement !== targetCol) {
                            targetCol.appendChild(card);

                            // Recount card numbers for all columns
                            board.querySelectorAll('.kanban-column').forEach(col => {
                                const countEl = col.querySelector('.kanban-column-count');
                                const body = col.querySelector('.kanban-column-body');
                                if (countEl && body) {
                                    countEl.textContent = body.querySelectorAll('.kanban-card:not(.sortable-ghost)').length;
                                }
                            });
                        }
                    }
                }
            }
        }
    } catch (err) {
        // Expected for message HTML payloads
    }
}

document.body.addEventListener('htmx:sseMessage', (event) => {
    const type = event.detail?.type;
    const data = event.detail?.data;
    if (!type) return;
    handleSseEvent(type, data);
});


// Global window binds
window.connectMercure = () => {
}; // No-op, managed by HTMX
window.initTypingIndicator = initTypingIndicator;
window.handlePinChange = () => {
}; // No-op, managed by HTMX OOB
window.showOfflineBanner = showOfflineBanner;
window.manualReconnect = manualReconnect;
