/**
 * Delegated DOM & HTMX action handlers replacing all inline `on*`, `hx-on:*`,
 * and `hx-vals="js:..."` attributes. Enables strict CSP (`script-src 'self' 'nonce-...'`)
 * with `allowEval: false` and zero `'unsafe-inline'`.
 */
function syncChatHeaderSlug(root = document) {
    const header = root instanceof Element && root.matches('.chat-header[data-active-channel-slug]')
        ? root
        : root.querySelector?.('.chat-header[data-active-channel-slug]');
    if (!header) return;

    const statusBadge = document.getElementById('mercure-status');
    const slug = header.getAttribute('data-active-channel-slug');
    if (statusBadge && slug) {
        statusBadge.setAttribute('data-active-channel-slug', slug);
    }
}

function syncSseBlockState(root = document) {
    const marker = root instanceof Element && root.matches('[data-sse-block]')
        ? root
        : root.querySelector?.('[data-sse-block]');
    if (!marker) return;

    const feed = document.getElementById('live-feed');
    if (!feed) return;

    if (marker.getAttribute('data-sse-block') === 'true') {
        feed.setAttribute('data-block-sse', 'true');
    } else {
        feed.removeAttribute('data-block-sse');
    }
}

function syncNotificationToggle(root = document) {
    const btn = root instanceof Element && root.matches('[data-notif-sync-slug]')
        ? root
        : root.querySelector?.('[data-notif-sync-slug]');
    if (!btn) return;

    const activeSlug = btn.getAttribute('data-notif-sync-slug');
    const enabled = btn.getAttribute('data-notif-sync-enabled') === 'true';
    if (!activeSlug) return;

    const channelLink = document.querySelector(`.channel-link[data-channel-slug="${activeSlug}"]`);
    if (channelLink) {
        channelLink.setAttribute('data-notifications-enabled', enabled ? 'true' : 'false');
    }

    const meta = document.querySelector('meta[name="channel-notifications"]');
    if (meta) {
        try {
            const map = JSON.parse(meta.getAttribute('content') || '{}');
            map[activeSlug] = enabled;
            meta.setAttribute('content', JSON.stringify(map));
        } catch {
            // Ignore malformed meta content
        }
    }
}

function handleDataAction(actionEl, evt) {
    const action = actionEl.dataset.action;
    switch (action) {
        case 'open-global-search':
            window.openGlobalSearch?.();
            break;
        case 'close-global-search':
            window.closeGlobalSearch?.();
            break;
        case 'toggle-search-builder':
            window.toggleSearchBuilder?.();
            break;
        case 'toggle-subchannels-sidebar':
            window.toggleSubChannelsSidebar?.();
            break;
        case 'toggle-files-sidebar':
            window.toggleFilesSidebar?.();
            break;
        case 'toggle-mobile-channel-details':
            window.toggleMobileChannelDetails?.();
            break;
        case 'refresh-files-sidebar': {
            const container = document.getElementById('files-sidebar-list-container');
            if (container && window.htmx) {
                window.htmx.trigger(container, 'load-files');
            }
            break;
        }
        case 'toggle-formatting': {
            actionEl.closest('.chat-message-form')?.classList.toggle('show-formatting');
            actionEl.classList.toggle('active');
            break;
        }
        case 'remove-poll-option':
            window.removePollOption?.(actionEl);
            break;
        case 'show-kanban-add-column':
            evt.preventDefault();
            window.showKanbanAddColumnModal?.();
            break;
        case 'hide-kanban-add-column':
            window.hideKanbanAddColumnModal?.();
            break;
        case 'toggle-kanban-card-menu':
            window.toggleKanbanCardMenu?.(Number(actionEl.dataset.messageId));
            break;
        case 'enable-kanban-column-rename':
            window.enableKanbanColumnRename?.(Number(actionEl.dataset.columnId));
            break;
        case 'cancel-kanban-column-rename':
            window.cancelKanbanColumnRename?.(Number(actionEl.dataset.columnId));
            break;
        case 'toggle-reminder-dropdown':
            if (window.toggleReminderDropdown) {
                window.toggleReminderDropdown(actionEl, evt);
            } else {
                actionEl.nextElementSibling?.classList.toggle('show');
                evt.stopPropagation();
            }
            break;
        case 'trigger-edit-order':
            document.getElementById('btn-edit-order-trigger')?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
            break;
        default:
            break;
    }
}

export function initHtmxActions() {
    // Delegated click handlers
    document.addEventListener('click', (evt) => {
        const target = evt.target;
        if (!(target instanceof Element)) return;

        // Propagation / default guards (can be combined with other behaviors or HTMX triggers)
        const guardEl = target.closest('[data-stop-propagation], [data-prevent-default]');
        if (guardEl) {
            if (guardEl.hasAttribute('data-prevent-default')) {
                evt.preventDefault();
            }
            if (guardEl.hasAttribute('data-stop-propagation')) {
                evt.stopPropagation();
            }
        }

        // Select text on click (e.g. readonly webhook URL input)
        const selectEl = target.closest('[data-select-on-click]');
        if (selectEl && typeof selectEl.select === 'function') {
            selectEl.select();
            return;
        }

        // Copy text to clipboard with brief visual feedback
        const copyBtn = target.closest('[data-copy-text]');
        if (copyBtn) {
            const text = copyBtn.getAttribute('data-copy-text') || '';
            navigator.clipboard?.writeText(text);
            const original = copyBtn.dataset.copyOriginal || copyBtn.textContent;
            copyBtn.dataset.copyOriginal = original;
            copyBtn.textContent = copyBtn.dataset.copySuccess || 'Copié !';
            setTimeout(() => {
                copyBtn.textContent = original;
            }, 1500);
            return;
        }

        // External / inline image lightbox
        const lightboxImg = target.closest('.message-inline-image, [data-open-lightbox]');
        if (lightboxImg && lightboxImg.getAttribute('src')) {
            window.openExternalImageLightbox?.(lightboxImg.getAttribute('src'));
            return;
        }

        // Close modal dialog
        const closeModalBtn = target.closest('[data-close-modal]');
        if (closeModalBtn) {
            const modalId = closeModalBtn.getAttribute('data-close-modal');
            if (modalId) {
                if (window.closeModal) {
                    window.closeModal(modalId);
                } else {
                    document.getElementById(modalId)?.close?.();
                }
            }
            return;
        }

        // Scroll to message by ID (pinned banner)
        const scrollMsgBtn = target.closest('[data-scroll-to-message]');
        if (scrollMsgBtn) {
            window.scrollToMessage?.(Number(scrollMsgBtn.getAttribute('data-scroll-to-message')));
            return;
        }

        // Smooth scroll to DOM element ID (quoted reply jump)
        const scrollElBtn = target.closest('[data-scroll-to-element]');
        if (scrollElBtn) {
            evt.preventDefault();
            const el = document.getElementById(scrollElBtn.getAttribute('data-scroll-to-element') || '');
            el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        // Directory tabs
        const directoryTabBtn = target.closest('[data-directory-tab]');
        if (directoryTabBtn) {
            window.switchTab?.(directoryTabBtn.getAttribute('data-directory-tab'));
            return;
        }

        // Files sidebar filter tabs
        const filesTabBtn = target.closest('[data-files-tab]');
        if (filesTabBtn) {
            window.filterFiles?.(filesTabBtn.getAttribute('data-files-tab'));
            return;
        }

        // Clear search / unread / thread filters
        if (target.closest('[data-clear-search-filters]')) {
            window.clearSearchFilters?.();
            return;
        }

        // Composer write / preview tab switch
        const composerModeBtn = target.closest('[data-composer-mode]');
        if (composerModeBtn) {
            const form = composerModeBtn.closest('.chat-message-form');
            if (form) {
                const isPreview = composerModeBtn.getAttribute('data-composer-mode') === 'preview';
                form.classList.toggle('show-preview', isPreview);
            }
            return;
        }

        // Admin group member autocomplete selection (safe data-* attributes, no eval/XSS)
        const memberPickBtn = target.closest('[data-select-member-id]');
        if (memberPickBtn) {
            const idInput = document.getElementById('member-user-id');
            const searchInput = document.getElementById('member-search-input-field');
            const suggestions = document.getElementById('member-autocomplete-suggestions');
            if (idInput) idInput.value = memberPickBtn.getAttribute('data-select-member-id') || '';
            if (searchInput) searchInput.value = memberPickBtn.getAttribute('data-select-member-label') || '';
            if (suggestions) suggestions.style.display = 'none';
            return;
        }

        // Channel admin chip autocomplete selection
        if (target.closest('[data-admin-chip-pick]')) {
            const suggestions = document.getElementById('admin-autocomplete-suggestions');
            const input = document.getElementById('admin-autocomplete-input');
            if (suggestions) suggestions.style.display = 'none';
            if (input) input.value = '';
            return;
        }

        // Named UI actions
        const actionEl = target.closest('[data-action]');
        if (actionEl) {
            handleDataAction(actionEl, evt);
        }
    });

    // Delegated keydown handlers
    document.addEventListener('keydown', (evt) => {
        const target = evt.target;
        if (!(target instanceof Element)) return;

        if (evt.key === 'Enter' && target.hasAttribute('data-prevent-enter')) {
            evt.preventDefault();
        }
    });

    // Delegated change handlers
    document.addEventListener('change', (evt) => {
        const target = evt.target;
        if (!(target instanceof Element)) return;

        if (target.hasAttribute('data-auto-submit') && target.form) {
            target.form.requestSubmit();
            return;
        }

        if (target.hasAttribute('data-search-builder-field')) {
            window.updateSearchQueryFromBuilder?.();
            return;
        }

        if (target.id === 'statusOverride' && target instanceof HTMLSelectElement) {
            if (target.value === 'busy') {
                if (window.openBusyStatusModal) {
                    window.openBusyStatusModal(
                        () => {
                            target.setAttribute('data-prev-value', 'busy');
                        },
                        () => {
                            target.value = target.getAttribute('data-prev-value') || 'auto';
                        },
                    );
                }
            } else {
                target.setAttribute('data-prev-value', target.value);
            }
        }
    });

    // Delegated input handlers
    document.addEventListener('input', (evt) => {
        const target = evt.target;
        if (!(target instanceof Element)) return;

        if (target.hasAttribute('data-search-builder-field')) {
            window.updateSearchQueryFromBuilder?.();
            return;
        }

        if (target.hasAttribute('data-hue-slider') && target instanceof HTMLInputElement) {
            const previewRow = target.previousElementSibling;
            const avatar = previewRow?.firstElementChild;
            const name = previewRow?.lastElementChild;
            avatar?.style.setProperty('--user-hue', target.value);
            name?.style.setProperty('--user-hue', target.value);
            document.documentElement.style.setProperty('--user-hue-primary', target.value);
        }
    });

    // Dynamic HTMX request parameters (replaces hx-vals="js:...")
    document.addEventListener('htmx:configRequest', (evt) => {
        const elt = evt.detail?.elt;
        if (!(elt instanceof Element)) return;

        if (elt.dataset.pollOptionsContainer) {
            const count = window.getPollOptionCount ? window.getPollOptionCount(elt.dataset.pollOptionsContainer) : 0;
            evt.detail.parameters.count = count;
            evt.detail.parameters.inputClass = elt.dataset.pollInputClass || 'poll-option-input';
            evt.detail.parameters.isRequired = Number(elt.dataset.pollIsRequired || 0);
        }

        if (elt.dataset.includeActiveChannel === 'true') {
            const statusBadge = document.getElementById('mercure-status');
            evt.detail.parameters.channel = statusBadge?.getAttribute('data-active-channel-slug') || '';
        }
    });

    // Sync active channel slug, SSE block flag, and channel notification toggle on HTMX loads/swaps
    document.body.addEventListener('htmx:load', (evt) => {
        const root = evt.detail?.elt || document;
        syncChatHeaderSlug(root);
        syncSseBlockState(root);
        syncNotificationToggle(root);
    });

    document.body.addEventListener('htmx:afterSettle', (evt) => {
        const root = evt.detail?.target || document;
        syncChatHeaderSlug(root);
        syncSseBlockState(root);
        syncNotificationToggle(root);
    });

    // Initial sync on page load
    syncChatHeaderSlug(document);
    syncSseBlockState(document);
}
