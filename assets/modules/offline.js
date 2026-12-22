// assets/offline.js
import htmx from 'htmx.org';
import { Idiomorph } from 'idiomorph';
import { fetchWithCsrf } from './csrf.js';
import { trans } from './i18n.js';

// Array to hold offline messages in memory (also synced to localStorage)
let offlineQueue = [];

function loadOfflineQueue() {
    try {
        const stored = localStorage.getItem('roquette_offline_queue');
        if (stored) {
            offlineQueue = JSON.parse(stored);
        }
    } catch (e) {
        console.error('Failed to load offline queue from localStorage:', e);
    }
}

function saveOfflineQueue() {
    try {
        localStorage.setItem('roquette_offline_queue', JSON.stringify(offlineQueue));
    } catch (e) {
        console.error('Failed to save offline queue to localStorage:', e);
    }
}

// Check if we are offline or if the connection is down
export function isOffline() {
    if (!navigator.onLine) return true;

    // Also consider offline if the Mercure status indicates disconnected/offline banner is active
    const offlineBanner = document.getElementById('mercure-offline-banner');
    return offlineBanner && offlineBanner.style.display !== 'none';

}

// Function to handle queueing of a message
export function queueOfflineMessage(form) {
    const textarea = form.querySelector('textarea');
    if (!textarea) return;

    const messageText = textarea.value;
    if (!messageText.trim()) return;

    // Determine target from form hx-post attribute
    const actionUrl = form.getAttribute('hx-post') || form.getAttribute('data-hx-post') || form.action || '';
    if (!actionUrl) return;

    let channelSlug = null;
    let postUrl = actionUrl;

    const channelMatch = actionUrl.match(/\/channels\/([^\/]+)\/publish/);
    if (channelMatch) {
        channelSlug = channelMatch[1];
    }

    if (!channelSlug) {
        console.error('Could not determine channel for offline message:', actionUrl);
        return;
    }

    // Get current user details from status-badge
    const statusBadge = document.getElementById('mercure-status');
    const username = statusBadge ? statusBadge.getAttribute('data-current-username') : 'moi';

    const offlineId = 'offline-' + Date.now() + '-' + Math.random().toString(36).substr(2, 9);
    const timestamp = new Date();

    const offlineMsg = {
        id: offlineId,
        channelSlug: channelSlug,
        content: messageText,
        postUrl: postUrl,
        timestamp: timestamp.toISOString(),
        username: username
    };

    // Add to queue
    offlineQueue.push(offlineMsg);
    saveOfflineQueue();

    // Render temporary message in feed
    renderOfflineMessage(offlineMsg);

    // Clear textarea
    textarea.value = '';
    textarea.dispatchEvent(new Event('input', {bubbles: true}));


    // Start sync retries
    startSyncInterval();
}

function createOfflineSpinner(borderColor, topColor) {
    const spinner = document.createElement('span');
    spinner.className = 'spinner-small';
    spinner.style.cssText = `border: 2px solid ${borderColor}; border-top-color: ${topColor}; width: 10px; height: 10px; display: inline-block; border-radius: 50%; animation: spin 1s linear infinite;`;
    return spinner;
}

function setOfflineStatusLabel(statusLabel, borderColor, topColor, text) {
    statusLabel.replaceChildren(
        createOfflineSpinner(borderColor, topColor),
        document.createTextNode(` ${text}`),
    );
    statusLabel.style.color = topColor;
}

function renderOfflineMessage(msg) {
    // Check if message is already rendered
    if (document.querySelector(`[data-offline-id="${msg.id}"]`)) return;

    const timeStr = new Date(msg.timestamp).toLocaleTimeString([], {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });

    const feedItem = document.createElement('div');
    feedItem.className = 'feed-item offline-pending fade-in';
    feedItem.setAttribute('data-offline-id', msg.id);
    feedItem.style.opacity = '0.7';
    feedItem.style.borderLeft = '3px solid var(--accent-orange, #f59e0b)';

    const header = document.createElement('div');
    header.className = 'feed-item-header';

    const userContainer = document.createElement('div');
    userContainer.className = 'feed-item-user-container';

    const avatarContainer = document.createElement('div');
    avatarContainer.className = 'avatar-container';
    const avatarSpan = document.createElement('span');
    avatarSpan.className = 'feed-item-avatar';
    avatarSpan.textContent = String(msg.username || '').slice(0, 1).toUpperCase();
    avatarContainer.appendChild(avatarSpan);

    const userSpan = document.createElement('span');
    userSpan.className = 'feed-item-user';
    userSpan.textContent = String(msg.username || '');
    userContainer.append(avatarContainer, userSpan);

    const timeSpan = document.createElement('span');
    timeSpan.className = 'feed-item-time';
    timeSpan.textContent = timeStr;

    const statusLabel = document.createElement('span');
    statusLabel.className = 'offline-status-label';
    statusLabel.style.cssText = 'font-size: 0.75rem; color: var(--accent-orange, #f59e0b); font-weight: 500; margin-left: 0.5rem; display: flex; align-items: center; gap: 4px;';
    setOfflineStatusLabel(statusLabel, 'rgba(245, 158, 11, 0.1)', 'var(--accent-orange, #f59e0b)', trans('En attente de connexion...'));

    header.append(userContainer, timeSpan, statusLabel);

    const body = document.createElement('div');
    body.className = 'feed-item-body';
    const paragraph = document.createElement('p');
    const lines = String(msg.content || '').split('\n');
    lines.forEach((line, index) => {
        if (index > 0) paragraph.appendChild(document.createElement('br'));
        paragraph.appendChild(document.createTextNode(line));
    });
    body.appendChild(paragraph);

    feedItem.append(header, body);

    const activeFeedContainer = document.getElementById('live-feed');
    if (activeFeedContainer) {
        const emptyState = document.getElementById('feed-empty-state');
        if (emptyState) emptyState.remove();
        activeFeedContainer.appendChild(feedItem);
    }
}

// Sync queue to server
let isSyncing = false;
let syncInterval = null;

export function syncOfflineMessages() {
    if (isSyncing || offlineQueue.length === 0) return;
    isSyncing = true;

    // Process messages sequentially
    const sendNext = () => {
        if (offlineQueue.length === 0) {
            isSyncing = false;
            stopSyncInterval();
            return;
        }

        const msg = offlineQueue[0];

        // Update status in UI for current message
        const tempEl = document.querySelector(`[data-offline-id="${msg.id}"]`);
        if (tempEl) {
            const statusLabel = tempEl.querySelector('.offline-status-label');
            if (statusLabel) {
                setOfflineStatusLabel(statusLabel, 'rgba(24, 119, 242, 0.1)', '#1877f2', trans('Envoi en cours...'));
            }
        }

        fetchWithCsrf(msg.postUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams({message: msg.content})
        })
            .then(res => {
                if (!res.ok) {
                    throw new Error(`Sync failed: ${res.status}`);
                }
                return res.text();
            })
            .then(html => {
                // Remove from queue
                offlineQueue.shift();
                saveOfflineQueue();

                // Replace temporary message in the feed with actual HTML returned (if we are in the correct channel)
                const tempEl = document.querySelector(`[data-offline-id="${msg.id}"]`);
                if (tempEl) {
                    const parsedDoc = new DOMParser().parseFromString(html.trim(), 'text/html');
                    const actualItem = parsedDoc.body.firstElementChild;

                    if (actualItem && tempEl.parentNode) {
                        Idiomorph.morph(tempEl, actualItem);
                        htmx.process(tempEl);
                    } else {
                        tempEl.remove();
                    }
                }

                // Continue with next message
                sendNext();
            })
            .catch(err => {
                console.error('Failed to sync offline message:', err);
                isSyncing = false;

                // Revert status label back to waiting
                const tempEl = document.querySelector(`[data-offline-id="${msg.id}"]`);
                if (tempEl) {
                    const statusLabel = tempEl.querySelector('.offline-status-label');
                    if (statusLabel) {
                        setOfflineStatusLabel(statusLabel, 'rgba(245, 158, 11, 0.1)', 'var(--accent-orange, #f59e0b)', trans('Connexion perdue. Nouvel essai...'));
                    }
                }
            });
    };

    sendNext();
}

export function startSyncInterval() {
    if (syncInterval) return;
    syncInterval = setInterval(() => {
        if (!isOffline() && offlineQueue.length > 0) {
            syncOfflineMessages();
        }
    }, 5000);
}

export function stopSyncInterval() {
    if (syncInterval) {
        clearInterval(syncInterval);
        syncInterval = null;
    }
}

export function renderChannelOfflineMessages() {
    const statusBadge = document.getElementById('mercure-status');
    const activeChannelSlug = statusBadge ? statusBadge.getAttribute('data-active-channel-slug') : null;
    if (!activeChannelSlug) return;

    offlineQueue.forEach(msg => {
        if (msg.channelSlug === activeChannelSlug) {
            renderOfflineMessage(msg);
        }
    });
}

// Setup listeners
export function initOfflineQueue() {
    loadOfflineQueue();

    // Render any saved offline messages on page load
    renderChannelOfflineMessages();

    if (offlineQueue.length > 0) {
        startSyncInterval();
    }

    // Monitor online/offline status
    window.addEventListener('online', () => {
        syncOfflineMessages();
    });

    // Intercept submit
    document.addEventListener('submit', (evt) => {
        const form = evt.target;
        if (form && form.classList.contains('chat-message-form')) {
            // Check if we have files. Offline support for file uploads is skipped (needs network)
            const fileInput = form.querySelector('input[type="file"]');
            const hasFiles = fileInput && fileInput.files && fileInput.files.length > 0;

            if (isOffline() && !hasFiles) {
                evt.preventDefault();
                evt.stopImmediatePropagation();
                queueOfflineMessage(form);
            }
        }
    }, true); // Capture phase
}
