import htmx from 'htmx.org';
import { getFreshCsrfToken, fetchWithCsrf } from './csrf.js';
import { logger } from './logger.js';
import { trans } from './i18n.js';

const initializedNotificationBtns = new WeakSet();
const processedNotificationMessageIds = new Set();

function isCurrentUserBusy() {
    const statusBadge = document.getElementById('mercure-status');
    if (!statusBadge) return false;
    const currentUsername = statusBadge.getAttribute('data-current-username');
    if (!currentUsername) return false;
    const currentUserDot = document.querySelector(`.status-dot[data-username="${currentUsername}"]`);
    return currentUserDot && currentUserDot.classList.contains('busy');
}

function playNotificationSound() {
    const soundEnabled = localStorage.getItem('roquette_notifications_sound') !== 'false';
    if (!soundEnabled) return;
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const now = ctx.currentTime;
        
        // Ascending harmonic chime: D5 (587.33Hz), E5 (659.25Hz), A5 (880.00Hz)
        const notes = [
            { freq: 587.33, delay: 0.00, duration: 0.12 },
            { freq: 659.25, delay: 0.06, duration: 0.12 },
            { freq: 880.00, delay: 0.12, duration: 0.25 }
        ];
        
        notes.forEach(note => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.connect(gain);
            gain.connect(ctx.destination);
            
            osc.type = 'sine';
            osc.frequency.setValueAtTime(note.freq, now + note.delay);
            
            // Prevent popping by fading in and out nicely
            gain.gain.setValueAtTime(0, now);
            gain.gain.linearRampToValueAtTime(0.12, now + note.delay + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.001, now + note.delay + note.duration);
            
            osc.start(now + note.delay);
            osc.stop(now + note.delay + note.duration);
        });
    } catch (e) {
        // Silently ignore audio errors
    }
}

function urlB64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - base64String.length % 4) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

export async function subscribePush() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return;
    }

    try {
        const registration = await navigator.serviceWorker.ready;
        const existing = await registration.pushManager.getSubscription();
        if (existing) {
            return existing;
        }

        const metaTag = document.querySelector('meta[name="vapid-public-key"]');
        if (!metaTag) {
            return;
        }

        const publicKey = metaTag.content;
        if (!publicKey) {
            return;
        }

        const subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlB64ToUint8Array(publicKey),
        });

        const tokenMeta = document.querySelector('meta[name="csrf-token"]');
        const headers = {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (tokenMeta) {
            headers['X-CSRF-Token'] = tokenMeta.content;
        }

        const response = await fetch('/push/subscribe', {
            method: 'POST',
            headers: headers,
            body: JSON.stringify(subscription.toJSON()),
        });

        if (!response.ok) {
            console.error('Failed to register push subscription');
        }

        return subscription;
    } catch (e) {
        console.error('Failed to subscribe to push:', e);
    }
}

export async function unsubscribePush() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return;
    }

    try {
        const registration = await navigator.serviceWorker.ready;
        const subscription = await registration.pushManager.getSubscription();
        if (!subscription) {
            return;
        }

        await subscription.unsubscribe();

        const tokenMeta = document.querySelector('meta[name="csrf-token"]');
        const headers = {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        if (tokenMeta) {
            headers['X-CSRF-Token'] = tokenMeta.content;
        }

        await fetch('/push/unsubscribe', {
            method: 'POST',
            headers: headers,
            body: JSON.stringify({endpoint: subscription.endpoint}),
        });
    } catch (e) {
        console.error('Failed to unsubscribe from push:', e);
    }
}

export function sendDesktopNotification(title, body, icon = null, tag = null, url = null) {
    if (!('Notification' in window)) return;
    if (Notification.permission !== 'granted') return;
    if (isCurrentUserBusy()) return;

    // Check user preference in localStorage
    const enabled = localStorage.getItem('roquette_notifications_enabled') !== 'false';
    if (!enabled) return;

    playNotificationSound();

    // Use a custom rocket icon if none provided
    const notificationIcon = icon || 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><text y="0.9em" font-size="90">🚀</text></svg>';

    const options = {
        body: body,
        icon: notificationIcon,
        tag: tag,
        renotify: tag ? true : false
    };

    try {
        const n = new Notification(title, options);
        if (url) {
            n.onclick = function (e) {
                e.preventDefault();
                window.focus();
                // Check if we are already on that URL to avoid reloading
                if (window.location.pathname !== url) {
                    htmx.ajax('GET', url, {target: 'body', pushUrl: true});
                }
            };
        }
    } catch (e) {
        console.error('Error displaying notification:', e);
    }
}

export function setupNotificationHeaderButton() {
    let btn = document.getElementById('header-notification-btn');
    if (!btn) return;

    if (!('Notification' in window)) {
        btn.style.display = 'none';
        return;
    }

    btn.style.display = 'inline-flex';

    function updateButtonUI() {
        const permission = Notification.permission;
        const enabled = localStorage.getItem('roquette_notifications_enabled') !== 'false';
        const bell = btn.querySelector('.bell-icon') || document.createElement('span');
        bell.className = 'bell-icon';

        if (btn.querySelector('.bell-icon') === null) {
            btn.appendChild(bell);
        }

        if (permission === 'default') {
            bell.textContent = '🔔';
            bell.classList.add('bell-ring-active');
            let text = btn.querySelector('.btn-text');
            if (!text) {
                text = document.createElement('span');
                text.className = 'btn-text';
                btn.appendChild(text);
            }
            text.textContent = trans('Activer les notifications');
            btn.title = trans('Activer les notifications de bureau');
            btn.style.border = '1px solid var(--accent-cyan)';
            btn.style.boxShadow = '0 0 8px rgba(0, 229, 255, 0.2)';
            btn.style.opacity = '1';
        } else {
            bell.classList.remove('bell-ring-active');
            const text = btn.querySelector('.btn-text');
            if (text) text.remove(); // hide text when authorized to keep it clean

            if (permission === 'granted') {
                if (enabled) {
                    bell.textContent = '🔔';
                    btn.title = trans("Notifications actives (cliquez pour désactiver)");
                    btn.style.border = '1px solid var(--border-glass)';
                    btn.style.boxShadow = 'none';
                    btn.style.opacity = '1';
                } else {
                    bell.textContent = '🔕';
                    btn.title = trans("Notifications désactivées (cliquez pour activer)");
                    btn.style.border = '1px solid var(--border-glass)';
                    btn.style.boxShadow = 'none';
                    btn.style.opacity = '0.6';
                }
            } else if (permission === 'denied') {
                bell.textContent = '🔕';
                btn.title = trans("Notifications bloquées. Modifiez les autorisations de votre navigateur.");
                btn.style.border = '1px solid var(--border-glass)';
                btn.style.boxShadow = 'none';
                btn.style.opacity = '0.4';
                btn.style.cursor = 'not-allowed';
            }
        }
    }

    // Expose updateUI function on the button itself so settings page can update it
    btn.updateUI = updateButtonUI;

    updateButtonUI();

    if (initializedNotificationBtns.has(btn)) {
        return;
    }
    initializedNotificationBtns.add(btn);

    btn.addEventListener('click', (e) => {
        e.preventDefault();
        const permission = Notification.permission;

        if (permission === 'default') {
            Notification.requestPermission().then(newPermission => {
                if (newPermission === 'granted') {
                    localStorage.setItem('roquette_notifications_enabled', 'true');
                    subscribePush();
                    sendDesktopNotification(
                        trans('Notifications activées ! 🚀'),
                        trans('Vous recevrez désormais des alertes pour les nouveaux messages et invitations.')
                    );
                }
                updateButtonUI();
                updateSettingsPageUI();
            });
        } else if (permission === 'granted') {
            const currentlyEnabled = localStorage.getItem('roquette_notifications_enabled') !== 'false';
            localStorage.setItem('roquette_notifications_enabled', (!currentlyEnabled).toString());
            updateButtonUI();
            updateSettingsPageUI();

            if (!currentlyEnabled) {
                subscribePush();
                sendDesktopNotification(
                    trans('Notifications réactivées ! 🔔'),
                    trans('Les alertes de bureau sont à nouveau actives.')
                );
            } else {
                unsubscribePush();
            }
        }
    });
}

function createNotificationBadge(variant, text) {
    const badge = document.createElement('div');
    badge.className = `notification-status-badge ${variant}`;
    const span = document.createElement('span');
    span.textContent = text;
    badge.appendChild(span);
    return badge;
}

function createNotificationToggleRow(labelText, checkboxId, checked, marginBottom) {
    const row = document.createElement('div');
    row.style.cssText = `display: flex; align-items: center; justify-content: space-between; margin-bottom: ${marginBottom}; padding: 0.75rem 1rem; background: rgba(0, 0, 0, 0.2); border-radius: 0.75rem; border: 1px solid var(--border-glass);`;

    const labelSpan = document.createElement('span');
    labelSpan.style.cssText = 'font-size: 0.9rem; color: var(--text-primary);';
    labelSpan.textContent = labelText;

    const switchLabel = document.createElement('label');
    switchLabel.className = 'switch';
    switchLabel.style.cssText = 'position: relative; display: inline-block; width: 44px; height: 24px;';

    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.id = checkboxId;
    checkbox.checked = checked;
    checkbox.style.cssText = 'opacity: 0; width: 0; height: 0;';

    const slider = document.createElement('span');
    slider.className = 'slider round';
    slider.style.cssText = `position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: ${checked ? 'var(--accent-cyan)' : 'rgba(255, 255, 255, 0.1)'}; transition: .3s; border-radius: 24px; border: 1px solid var(--border-glass);`;

    switchLabel.append(checkbox, slider);
    row.append(labelSpan, switchLabel);

    return { row, checkbox, slider };
}

export function updateSettingsPageUI() {
    const container = document.getElementById('notification-settings-content');
    if (!container) return;

    if (!('Notification' in window)) {
        container.replaceChildren(
            createNotificationBadge('denied', '⚠️ Les notifications ne sont pas supportées par votre navigateur.'),
        );
        return;
    }

    const permission = Notification.permission;
    const enabled = localStorage.getItem('roquette_notifications_enabled') !== 'false';

    if (permission === 'default') {
        const badge = createNotificationBadge('default', `🔔 ${trans('Les notifications ne sont pas encore configurées.')}`);
        const desc = document.createElement('p');
        desc.style.cssText = 'font-size: 0.85rem; color: var(--text-muted); margin-bottom: 1.25rem;';
        desc.textContent = trans('Pour recevoir des alertes de bureau, vous devez autoriser Roquette à vous envoyer des notifications.');

        const enableBtn = document.createElement('button');
        enableBtn.id = 'enable-notifications-btn';
        enableBtn.type = 'button';
        enableBtn.className = 'btn-submit';
        enableBtn.style.width = '100%';
        enableBtn.textContent = trans('Autoriser les notifications');

        container.replaceChildren(badge, desc, enableBtn);

        enableBtn.addEventListener('click', () => {
            Notification.requestPermission().then(newPermission => {
                if (newPermission === 'granted') {
                    localStorage.setItem('roquette_notifications_enabled', 'true');
                    subscribePush();
                    sendDesktopNotification(
                        trans('Notifications activées ! 🚀'),
                        trans('Vous recevrez désormais des alertes pour les nouveaux messages et invitations.')
                    );
                }
                updateSettingsPageUI();
                const headerBtn = document.getElementById('header-notification-btn');
                if (headerBtn && headerBtn.updateUI) {
                    headerBtn.updateUI();
                }
            });
        });
    } else if (permission === 'granted') {
        const soundEnabled = localStorage.getItem('roquette_notifications_sound') !== 'false';

        const badge = createNotificationBadge('granted', `✅ ${trans('Les notifications sont autorisées dans votre navigateur.')}`);
        const desktopToggle = createNotificationToggleRow(`🔔 ${trans('Notifications de bureau')}`, 'notification-toggle-checkbox', enabled, '0.75rem');
        const soundToggle = createNotificationToggleRow(`🔊 ${trans('Son de notification')}`, 'notification-sound-checkbox', soundEnabled, '1.25rem');

        const actionsRow = document.createElement('div');
        actionsRow.style.cssText = 'display: flex; gap: 0.5rem;';

        const testBtn = document.createElement('button');
        testBtn.id = 'test-notification-btn';
        testBtn.type = 'button';
        testBtn.className = 'btn-submit';
        testBtn.style.cssText = 'flex: 1; background: rgba(255,255,255,0.05); border: 1px solid var(--border-glass); color: var(--text-primary);';
        testBtn.textContent = trans('Envoyer un test');
        if (!enabled) {
            testBtn.disabled = true;
            testBtn.style.opacity = '0.5';
            testBtn.style.cursor = 'not-allowed';
        }
        actionsRow.appendChild(testBtn);

        container.replaceChildren(badge, desktopToggle.row, soundToggle.row, actionsRow);

        desktopToggle.checkbox.addEventListener('change', (e) => {
            const isChecked = e.target.checked;
            localStorage.setItem('roquette_notifications_enabled', isChecked.toString());

            desktopToggle.slider.style.backgroundColor = isChecked ? 'var(--accent-cyan)' : 'rgba(255,255,255,0.1)';

            if (isChecked) {
                testBtn.removeAttribute('disabled');
                testBtn.style.opacity = '1';
                testBtn.style.cursor = 'pointer';
                subscribePush();
            } else {
                testBtn.setAttribute('disabled', 'disabled');
                testBtn.style.opacity = '0.5';
                testBtn.style.cursor = 'not-allowed';
                unsubscribePush();
            }

            const headerBtn = document.getElementById('header-notification-btn');
            if (headerBtn && headerBtn.updateUI) {
                headerBtn.updateUI();
            }
        });

        soundToggle.checkbox.addEventListener('change', (e) => {
            localStorage.setItem('roquette_notifications_sound', e.target.checked.toString());
            soundToggle.slider.style.backgroundColor = e.target.checked ? 'var(--accent-cyan)' : 'rgba(255,255,255,0.1)';
        });

        testBtn.addEventListener('click', () => {
            sendDesktopNotification(
                trans('Test de notification 🚀'),
                trans('Ceci est une notification de test de Roquette.')
            );
        });
    } else if (permission === 'denied') {
        const badge = createNotificationBadge('denied', `❌ ${trans('Les notifications sont bloquées par votre navigateur.')}`);
        const desc = document.createElement('p');
        desc.style.cssText = 'font-size: 0.85rem; color: var(--text-muted); margin-top: 0.5rem; margin-bottom: 0;';
        desc.textContent = trans('Veuillez autoriser les notifications pour ce site dans les paramètres de votre navigateur afin de pouvoir recevoir les alertes.');

        container.replaceChildren(badge, desc);
    }
}

export function handleGlobalNotification(data) {
    logger.log('[Notification] Handling global notification payload:', data);
    if (!data || !data.channelSlug) return;
    if (isCurrentUserBusy()) return;
    const statusBadge = document.getElementById('mercure-status');
    if (!statusBadge) return;

    const chatHeader = document.querySelector('.chat-header');
    const activeChannelSlug = chatHeader?.getAttribute('data-active-channel-slug') || statusBadge.getAttribute('data-active-channel-slug');
    const currentUsername = statusBadge.getAttribute('data-current-username');
    const isMentionNotificationAllowed = statusBadge.getAttribute('data-mention-notifications-enabled') !== 'false';

    logger.log(`[Notification] Active channel: "${activeChannelSlug}", Message channel: "${data.channelSlug}", Author: "${data.author}", CurrentUser: "${currentUsername}"`);

    if (data.author === currentUsername) {
        // Ignore messages authored by the current user
        return;
    }

    // Deduplicate by messageId to prevent counting the same message multiple times
    if (data.messageId) {
        if (processedNotificationMessageIds.has(data.messageId)) {
            logger.log(`[Notification] Skipping duplicate notification for messageId ${data.messageId}`);
            return;
        }
        processedNotificationMessageIds.add(data.messageId);
        if (processedNotificationMessageIds.size > 500) {
            const oldest = processedNotificationMessageIds.values().next().value;
            processedNotificationMessageIds.delete(oldest);
        }
    }

    // Trigger desktop notification if not looking at the active channel, or if looking but the page is blurred
    const isViewingActiveChannel = (data.channelSlug === activeChannelSlug);
    const isPageActive = (document.visibilityState === 'visible' && document.hasFocus());

    // Mentions are determined server-side (data.isMention) or parsed client-side
    let isMention = data.isMention;
    if (isMention === undefined) {
        const mentionPattern = new RegExp(`@${currentUsername}\\b`, 'i');
        isMention = mentionPattern.test(data.content || '');
    }

    // Notifications enabled for this channel: read from data or DOM or global meta settings
    let notificationsEnabled = data.notificationsEnabled;
    const channelLink = document.querySelector(`.channel-link[data-channel-slug="${data.channelSlug}"]`);
    if (notificationsEnabled === undefined) {
        if (channelLink) {
            notificationsEnabled = channelLink.getAttribute('data-notifications-enabled') !== 'false';
        } else {
            const meta = document.querySelector('meta[name="channel-notifications"]');
            if (meta) {
                try {
                    const map = JSON.parse(meta.getAttribute('content'));
                    if (map[data.channelSlug] !== undefined) {
                        notificationsEnabled = map[data.channelSlug];
                    }
                } catch (e) {
                    console.error('Failed to parse channel-notifications map:', e);
                }
            }
            if (notificationsEnabled === undefined) {
                notificationsEnabled = !!data.isDm;
            }
        }
    }

    // If it's a mention, we notify unless the page is visible and active on the channel or mention notifications are disabled
    const shouldNotify = (!isViewingActiveChannel || !isPageActive) && (
        (isMention && isMentionNotificationAllowed) ||
        notificationsEnabled
    );

    if (shouldNotify) {
        const title = isMention ? trans('Mention dans %channelName%').replace('%channelName%', data.channelName) : (data.channelName || trans('Nouveau message 🚀'));
        const body = isMention 
            ? trans('@%author% vous a mentionné : %content%').replace('%author%', data.authorDisplayName || data.author).replace('%content%', data.content) 
            : `@${data.authorDisplayName || data.author}: ${data.content || trans('Nouveau message')}`;

        sendDesktopNotification(
            title,
            body,
            null,
            `channel-${data.channelSlug}`,
            `/channels/${data.channelSlug}`
        );
    }

    if (data.channelSlug === activeChannelSlug && isPageActive) {
        // We are currently viewing this channel and the page is active, so mark it as read in the DB in background
        fetchWithCsrf(`/channels/${data.channelSlug}/read`, {method: 'POST'}).catch(() => {});
    } else {
        // We are on another channel, show/increment the unread badge
        const channelLinks = document.querySelectorAll(`.channel-link[data-channel-slug="${data.channelSlug}"]`);
        if (channelLinks.length > 0) {
            channelLinks.forEach(link => {
                link.classList.add('unread');
                if (isMention) {
                    link.classList.add('has-mention');
                }
                let badge = link.querySelector('.unread-badge');
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'unread-badge';
                    badge.textContent = '0';
                    link.appendChild(badge);
                }
                const currentCount = parseInt(badge.textContent, 10) || 0;
                badge.textContent = (currentCount + 1).toString();
                badge.style.display = 'inline-flex';
            });
            updateFaviconUnreadCount();
        } else if (data.isSubChannel && data.parentChannelId) {
            const subChannelLink = document.querySelector(`.channel-link[data-channel-slug="${data.channelSlug}"]`);
            if (!subChannelLink) {
                const parentLinks = document.querySelectorAll(`.channel-link[data-channel-id="${data.parentChannelId}"]:not(.subchannel-link)`);
                if (parentLinks.length > 0) {
                    fetchWithCsrf(`/channels/${data.channelSlug}/sidebar-item`)
                        .then(response => response.text())
                        .then(html => {
                            if (!html) return;
                            parentLinks.forEach(parentLink => {
                                const group = parentLink.closest('.channel-group');
                                const container = group?.querySelector('.channel-subchannels');
                                if (container && !container.querySelector(`.channel-link[data-channel-slug="${data.channelSlug}"]`)) {
                                    container.insertAdjacentHTML('beforeend', html);
                                }
                            });
                            htmx.process(document.getElementById('section-channels'));
                            htmx.process(document.getElementById('section-favorites'));
                            htmx.process(document.getElementById('section-dms'));
                        });
                }
            }
        } else if (data.isDm) {
            const dmsList = document.getElementById('section-dms');
            if (dmsList && !document.querySelector(`.channel-link[data-channel-slug="${data.channelSlug}"]`)) {
                const emptyState = dmsList.querySelector('.empty-state, .no-dms, p');
                if (emptyState) {
                    emptyState.remove();
                }
                htmx.ajax('GET', `/channels/${data.channelSlug}/sidebar-item`, {
                    target: '#section-dms',
                    swap: 'beforeend'
                });
            }
        }

        // Workspace-level unread badges are updated server-side
        // via the SSE-triggered HTMX refresh of .sidebar-workspace-selector
    }
}

function updateOtherWorkspaceUnreadTotal() {
    const activeWsItem = document.querySelector('.workspace-dropdown-item.active');
    if (!activeWsItem) return;

    let unreadSum = 0;
    const wsItems = document.querySelectorAll('.workspace-dropdown-item');
    wsItems.forEach((item) => {
        if (!item.classList.contains('active')) {
            const countBadge = item.querySelector('.workspace-unread-count');
            if (countBadge) {
                const text = countBadge.textContent.trim();
                const num = parseInt(text, 10);
                if (!isNaN(num)) {
                    unreadSum += num;
                }
            }
        }
    });

    const triggerBadge = document.querySelector('.current-workspace-trigger .workspace-unread-count');
    if (triggerBadge) {
        if (unreadSum > 0) {
            triggerBadge.textContent = unreadSum;
            triggerBadge.style.display = 'inline-flex';
        } else {
            triggerBadge.style.display = 'none';
        }
    }
}

export function updateUnreadBadgeAndFavicon() {
    const channelLinks = document.querySelectorAll('.channel-link[data-channel-slug]');
    const activeChannelSlug = document.getElementById('mercure-status')?.getAttribute('data-active-channel-slug');

    let totalUnread = 0;
    const countedSlugs = new Set();

    channelLinks.forEach(link => {
        const slug = link.getAttribute('data-channel-slug');
        if (slug && countedSlugs.has(slug)) return;
        if (slug) countedSlugs.add(slug);

        const badge = link.querySelector('.unread-badge');

        if (!badge) return;

        const isChannelActive = (slug === activeChannelSlug);
        const isPageActive = (document.visibilityState === 'visible' && document.hasFocus());

        if (badge.style.display !== 'none' && (!isChannelActive || !isPageActive)) {
            const count = parseInt(badge.textContent, 10) || 0;
            totalUnread += count;
        }
    });

    if (totalUnread === lastTotalUnread) {
        return;
    }
    lastTotalUnread = totalUnread;

    // Update document title
    const cleanTitle = document.title.replace(/\s*\(\d+[^)]*\)/gi, '').replace(/^\(\d+\)\s*/, '').trim();
    if (totalUnread > 0) {
        document.title = `(${totalUnread}) ${cleanTitle}`;
    } else {
        document.title = cleanTitle;
    }
    const selector = document.querySelector('.sidebar-workspace-selector');
    const summary = document.querySelector('.workspace-dropdown-trigger');
    if (!summary) return;

    let summaryBadge = summary.querySelector('.other-workspace-unread-badge');

    if (totalUnread > 0) {
        if (!summaryBadge) {
            summaryBadge = document.createElement('span');
            summaryBadge.className = 'other-workspace-unread-badge';
            summary.insertBefore(summaryBadge, summary.querySelector('.workspace-dropdown-arrow'));
        }
        summaryBadge.textContent = totalUnread.toString();
        summaryBadge.style.display = 'inline-flex';
        if (selector) {
            selector.classList.add('has-unread-elsewhere');
        }
    } else {
        if (summaryBadge) {
            summaryBadge.remove();
        }
        if (selector) {
            selector.classList.remove('has-unread-elsewhere');
        }
    }
}

export function handleInvitationNotification(data) {
    const statusBadge = document.getElementById('mercure-status');
    if (!statusBadge) return;

    const currentUsername = statusBadge.getAttribute('data-current-username');
    if (data.invitedUsername !== currentUsername) {
        return; // Invitation is not for us
    }

    // Show desktop notification
    const sender = data.senderName || 'Quelqu\'un';
    sendDesktopNotification(
        trans('Nouvelle invitation 🔒'),
        trans('%sender% vous a invité à rejoindre le canal #%channelName%')
            .replace('%sender%', sender)
            .replace('%channelName%', data.channelName),
        null,
        `invitation-${data.invitationId}`,
        `/channels/${data.channelSlug}`
    );

    // Check if channel is already present in sidebar
    const existingLink = document.querySelector(`.channel-link[data-channel-slug="${data.channelSlug}"]`);
    if (existingLink) {
        return;
    }

    // Check if invitation is already present in sidebar
    const existingInvite = document.getElementById(`invite-${data.invitationId}`);
    if (existingInvite) {
        return;
    }

    // Find the invitations list
    const invitationsSection = document.getElementById('invitations-section');
    const invitationsList = document.querySelector('.invitations-list');
    if (!invitationsSection || !invitationsList) return;

    // Parse the server-rendered HTML fragment via DOMParser
    const parsedDoc = new DOMParser().parseFromString(data.html.trim(), 'text/html');
    const newInviteItem = parsedDoc.body.firstElementChild;
    if (!newInviteItem) return;

    // Append to invitations list
    invitationsList.appendChild(newInviteItem);

    // Make sure section is visible
    invitationsSection.style.display = 'block';

    // Process with HTMX so it works when clicked
    htmx.process(newInviteItem);
}

export function handleChannelDeletedNotification(data) {
    // Remove the channel from the sidebar list
    const channelLink = document.querySelector(`.channel-link[data-channel-slug="${data.channelSlug}"]`);
    if (channelLink) {
        channelLink.remove();
    }

    // If the user is currently viewing the deleted channel, redirect them to '/'
    const statusBadge = document.getElementById('mercure-status');
    if (statusBadge) {
        const activeChannelSlug = statusBadge.getAttribute('data-active-channel-slug');
        if (data.channelSlug === activeChannelSlug) {
            window.location.href = '/';
        }
    }
}

let originalFaviconHref = null;
let faviconImage = null;
let faviconObserver = null;
let observedTarget = null;
let lastTotalUnread = null;
let focusListenersInitialized = false;

export function markActiveChannelAsReadIfFocused() {
    const isPageActive = (document.visibilityState === 'visible' && document.hasFocus());
    if (!isPageActive) return;

    const statusBadge = document.getElementById('mercure-status');
    if (!statusBadge) return;

    const activeChannelSlug = statusBadge.getAttribute('data-active-channel-slug');
    if (!activeChannelSlug) return;

    const channelLinks = document.querySelectorAll(`.channel-link[data-channel-slug="${activeChannelSlug}"]`);
    if (channelLinks.length === 0) return;

    let wasUnread = false;
    channelLinks.forEach(channelLink => {
        const badge = channelLink.querySelector('.unread-badge');
        const isUnread = channelLink.classList.contains('unread') || (badge && badge.style.display !== 'none');

        if (isUnread) {
            wasUnread = true;
            channelLink.classList.remove('unread');
            channelLink.classList.remove('has-mention');
            if (badge) {
                badge.textContent = '0';
                badge.style.display = 'none';
            }
        }
    });

    if (wasUnread) {
        fetchWithCsrf(`/channels/${activeChannelSlug}/read`, {method: 'POST'}).catch(() => {});
        updateFaviconUnreadCount();
    }
}

export function updateFaviconUnreadCount() {
    const faviconLink = document.querySelector('link[rel="icon"]') || document.querySelector('link[rel="shortcut icon"]');
    if (!faviconLink) return;

    if (!originalFaviconHref) {
        originalFaviconHref = faviconLink.getAttribute('href');
    }

    let totalUnread = 0;
    const countedSlugs = new Set();
    document.querySelectorAll('.channel-link .unread-badge').forEach(badge => {
        const channelLink = badge.closest('.channel-link');
        if (!channelLink) return;

        const slug = channelLink.getAttribute('data-channel-slug');
        if (slug && countedSlugs.has(slug)) return;
        if (slug) countedSlugs.add(slug);

        const isChannelActive = channelLink.classList.contains('active');
        const isPageActive = (document.visibilityState === 'visible' && document.hasFocus());

        if (badge.style.display !== 'none' && (!isChannelActive || !isPageActive)) {
            const count = parseInt(badge.textContent, 10) || 0;
            totalUnread += count;
        }
    });

    if (totalUnread === lastTotalUnread) {
        return;
    }
    lastTotalUnread = totalUnread;

    // Update document title
    const cleanTitle = document.title.replace(/\s*\(\d+\s*messages?\s*non\s*lus\)/gi, '').replace(/^\(\d+\)\s*/, '');
    if (totalUnread > 0) {
        document.title = `(${totalUnread}) ${cleanTitle} (${totalUnread} message${totalUnread > 1 ? 's' : ''} non lus)`;
    } else {
        document.title = cleanTitle;
    }

    if (totalUnread <= 0) {
        faviconLink.href = originalFaviconHref;
        return;
    }

    const drawBadge = (img) => {
        const canvas = document.createElement('canvas');
        canvas.width = 64;
        canvas.height = 64;
        const ctx = canvas.getContext('2d');

        // Draw original favicon
        ctx.drawImage(img, 0, 0, 64, 64);

        // Draw a clean, bright red notification dot in the bottom-right corner (empty space)
        const badgeRadius = 10;
        const centerX = 50;
        const centerY = 50;

        ctx.beginPath();
        ctx.arc(centerX, centerY, badgeRadius, 0, 2 * Math.PI, false);
        ctx.fillStyle = '#ef4444'; // Red-500
        ctx.fill();

        // Dark/white border
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#1e1b4b'; // matching the dark background color of Roquette
        ctx.stroke();

        faviconLink.href = canvas.toDataURL('image/png');
    };

    if (faviconImage) {
        drawBadge(faviconImage);
    } else {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.src = originalFaviconHref;
        img.onload = () => {
            faviconImage = img;
            drawBadge(img);
        };
        img.onerror = () => {
            console.error('Failed to load favicon image');
        };
    }
}

export function initFaviconNotificationBadge() {
    lastTotalUnread = null; // Force refresh on initialization
    updateFaviconUnreadCount();

    if (!focusListenersInitialized) {
        window.addEventListener('focus', markActiveChannelAsReadIfFocused);
        document.addEventListener('visibilitychange', markActiveChannelAsReadIfFocused);
        focusListenersInitialized = true;
    }

    const currentTarget = document.getElementById('sidebar-panel') || document.body;

    // Check if the observer is already watching the correct element and it's still in the DOM
    if (faviconObserver && observedTarget && observedTarget.isConnected && observedTarget === currentTarget) {
        return;
    }

    if (faviconObserver) {
        faviconObserver.disconnect();
    }

    const observer = new MutationObserver(() => {
        updateFaviconUnreadCount();
    });
    observer.observe(currentTarget, {
        childList: true,
        subtree: true,
        characterData: true,
        attributes: true,
        attributeFilter: ['style', 'class']
    });
    faviconObserver = observer;
    observedTarget = currentTarget;
}

