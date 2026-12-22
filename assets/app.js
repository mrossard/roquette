import htmx from 'htmx.org';
import 'htmx-ext-sse';

// Morph extension via Idiomorph
import { initMorphExtension } from './modules/morph-extension.js';

// Side-effect listeners (user status dropdowns, message formatting, etc.)
import './modules/user-status.js';
import './modules/search-builder.js';

// Explicit feature module imports
import { highlightAllCodeBlocks, initCodeBlockCopyButtons } from './modules/code-highlighter.js';
import { initFileUpload, initFileUploadUi } from './modules/file-upload-ui.js';
import { initConfirmModals } from './modules/modal.js';
import {
    initChannelReordering,
    initUnreadFilter,
    initHideCompletedTasks,
    initSidebarToggles,
    initMobileSidebar,
    initSubChannelsSidebar,
    initFilesSidebar,
} from './modules/sidebar.js';
import { initGlobalSearch } from './modules/global-search.js';
import { scrollToMessage } from './modules/message-actions.js';
import { initTypingIndicator } from './modules/mercure.js';
import {
    setupNotificationHeaderButton,
    updateSettingsPageUI,
    initFaviconNotificationBadge,
} from './modules/notifications.js';
import { updateEditButtonsVisibility } from './modules/editor.js';
import { initEmojiPickers } from './modules/emoji.js';
import { initEmojiAutocomplete } from './modules/autocomplete.js';
import { initOfflineQueue, renderChannelOfflineMessages } from './modules/offline.js';
import { tryInitKanban } from './modules/kanban.js';
import { initializeChannelScroll, adjustScrollForLinkPreview } from './modules/scroll.js';
import { getFreshCsrfToken } from './modules/csrf.js';
import { initDraftPersistence, restoreDraftForActiveChannel } from './modules/draft.js';
import { initDialogHelpers } from './modules/dialog.js';
import { initReactionPicker } from './modules/reaction-picker.js';
import { initMetricsCharts } from './modules/metrics-charts.js';
import { initToastNotifications } from './modules/toast.js';
import { initHtmxActions } from './modules/htmx-actions.js';
import { initDirectoryPage } from './modules/directory.js';

// Register Idiomorph extension for HTMX
initMorphExtension(htmx);

// Hot reload in dev environment
if (document.querySelector('meta[name="frankenphp-hot-reload:url"]')) {
    import('frankenphp-hot-reload');
}

// Service Worker for offline / PWA
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => {});

    // Clear SW caches on logout
    document.addEventListener('click', (event) => {
        const logoutLink = event.target.closest('a.logout-option, a[href="/logout"]');
        if (logoutLink && navigator.serviceWorker.controller) {
            navigator.serviceWorker.controller.postMessage({ type: 'CLEAR_CACHE' });
        }
    });
}

// Initialize dedicated feature modules
initDraftPersistence();
initDialogHelpers();
initReactionPicker();
initFileUploadUi();
initMetricsCharts();
initToastNotifications();
initHtmxActions();

function checkJumpToMessage() {
    const urlParams = new URLSearchParams(window.location.search);
    const jumpTo = urlParams.get('jumpTo');
    if (jumpTo) {
        setTimeout(() => {
            scrollToMessage(parseInt(jumpTo, 10));
            const cleanUrl = window.location.pathname;
            window.history.replaceState({}, document.title, cleanUrl);
        }, 300);
    }
}

/**
 * Re-initialise les composants communs du DOM après chargement ou swap HTMX.
 */
function reinitCommonComponents(container = document) {
    updateEditButtonsVisibility();
    highlightAllCodeBlocks(container);
    initCodeBlockCopyButtons(container);
    initEmojiPickers();
    initEmojiAutocomplete();
    initFileUpload();
    setupNotificationHeaderButton();
    updateSettingsPageUI();
    initTypingIndicator();
    initChannelReordering();
    initUnreadFilter();
    initSidebarToggles();
    initHideCompletedTasks();
    initSubChannelsSidebar();
    initFilesSidebar();
    renderChannelOfflineMessages();
    initFaviconNotificationBadge();
    tryInitKanban();
    initMetricsCharts();
    initDirectoryPage();
}

// ── HTMX Global Event Listeners ──────────────────────────────────────────────

// Allow swapping for validation / rate limit error status codes
document.body.addEventListener('htmx:beforeSwap', (evt) => {
    if (evt.detail.xhr.status === 400 || evt.detail.xhr.status === 422 || evt.detail.xhr.status === 429) {
        evt.detail.shouldSwap = true;
        evt.detail.isError = false;
    }
});

// Pass active channel slug in headers and inject CSRF token on non-GET requests
document.addEventListener('htmx:configRequest', (evt) => {
    const statusBadge = document.getElementById('mercure-status');
    if (statusBadge) {
        const activeChannelSlug = statusBadge.getAttribute('data-active-channel-slug');
        if (activeChannelSlug) {
            evt.detail.headers['X-Previous-Channel'] = activeChannelSlug;
        }
    }

    if (evt.detail.elt && evt.detail.elt.id === 'channel-search-input') {
        const query = evt.detail.elt.value.trim();
        if (statusBadge) {
            if (query !== '') {
                statusBadge.setAttribute('data-search-active', 'true');
            } else {
                statusBadge.removeAttribute('data-search-active');
            }
        }
    }

    if (evt.detail.method !== 'GET') {
        const tokenMeta = document.querySelector('meta[name="csrf-token"]');
        if (tokenMeta) {
            evt.detail.headers['X-CSRF-Token'] = tokenMeta.content;
        }
    }
});

// Prevent view transitions for non-boosted requests to avoid page flickering
document.body.addEventListener('htmx:beforeTransition', (event) => {
    if (!event.detail.boosted) {
        event.preventDefault();
    }
});

// Run syntax highlighting and button visibility on code blocks swapped via OOB
document.body.addEventListener('htmx:oobAfterSwap', (evt) => {
    updateEditButtonsVisibility();
    if (evt.detail.target) {
        highlightAllCodeBlocks(evt.detail.target);
    }
});

// Auto-refresh CSRF token on 403 response, then retry the request once
document.body.addEventListener('htmx:responseError', async (evt) => {
    const xhr = evt.detail.xhr;
    const requestConfig = evt.detail.requestConfig;

    if (xhr.status === 403 && requestConfig && requestConfig.verb !== 'GET' && !requestConfig._csrfRetried) {
        requestConfig._csrfRetried = true;

        const freshToken = await getFreshCsrfToken();
        if (freshToken) {
            requestConfig.headers = requestConfig.headers || {};
            requestConfig.headers['X-CSRF-Token'] = freshToken;
            htmx.ajax(requestConfig.verb, requestConfig.path, requestConfig);
        }
    }
});

// ── DOM Initialisation and Settle Handlers ────────────────────────────────────

document.addEventListener('DOMContentLoaded', () => {
    // Initial global setup
    initConfirmModals();
    initOfflineQueue();
    initGlobalSearch();
    initMobileSidebar();

    reinitCommonComponents();

    // Focus message input on load (unless on mobile)
    const messageInput = document.getElementById('message');
    const isMobile = window.matchMedia('(max-width: 1024px)').matches && window.matchMedia('(pointer: coarse)').matches;
    if (messageInput && !isMobile) {
        messageInput.focus();
    }
    checkJumpToMessage();
    initializeChannelScroll();

    document.body.addEventListener('htmx:afterSettle', (evt) => {
        const target = evt.detail.target;
        const isChannelSwitch = target && (target.tagName === 'BODY' || target.classList.contains('app-container'));

        // Skip / early-return cases
        if (target && target.id === 'global-search-results') {
            return;
        }
        if (target && (target.id === 'load-more-trigger' || target.classList.contains('load-more-container'))) {
            return;
        }
        if (target && (target.id === 'typing-indicator' || (target.querySelector && target.querySelector('#typing-indicator') && !target.querySelector('#live-feed'))) || evt.detail.requestConfig?.path?.includes('/typing')) {
            return;
        }

        // SSE message appended to #live-feed
        if (target && target.id === 'live-feed') {
            updateEditButtonsVisibility();
            highlightAllCodeBlocks(target);
            initCodeBlockCopyButtons(target);
            initEmojiPickers();
            return;
        }

        // Form morph after sending a message
        if (target && target.classList.contains('chat-message-form')) {
            initFileUpload();
            initTypingIndicator();
            initEmojiAutocomplete();

            const messageInputAfterSettle = document.getElementById('message');
            if (messageInputAfterSettle) messageInputAfterSettle.focus();
            return;
        }

        // Single feed-item swap (edit/view/reaction)
        if (target && target.classList.contains('feed-item')) {
            updateEditButtonsVisibility();
            highlightAllCodeBlocks(target);
            initCodeBlockCopyButtons(target);
            initEmojiPickers();
            return;
        }

        // Text preview swap
        if (!isChannelSwitch && target && (target.classList.contains('text-preview-container') || target.querySelector('.text-preview-code'))) {
            const activeTarget = target.id ? (document.getElementById(target.id) || target) : target;
            highlightAllCodeBlocks(activeTarget);
            initCodeBlockCopyButtons(activeTarget);
            return;
        }

        // Link preview swap
        if (!isChannelSwitch && target && (target.classList.contains('link-preview-card') || target.querySelector('.link-preview-card'))) {
            const previewCard = target.classList.contains('link-preview-card') ? target : target.querySelector('.link-preview-card');
            adjustScrollForLinkPreview(previewCard);
            return;
        }

        // General reinitialization
        reinitCommonComponents();

        // Refocus input and restore draft after channel switches
        if (isChannelSwitch) {
            const messageInputAfterSettle = document.getElementById('message');
            if (messageInputAfterSettle && !isMobile) {
                messageInputAfterSettle.focus();
            }
            if (messageInputAfterSettle) {
                requestAnimationFrame(() => {
                    restoreDraftForActiveChannel();
                });
            }
            initializeChannelScroll();
        }
        checkJumpToMessage();
    });

    document.documentElement.dataset.appReady = 'true';
});
