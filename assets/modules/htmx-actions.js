/**
 * Delegated HTMX action handlers replacing eval-based `hx-on:*` and `hx-vals="js:..."` attributes.
 * Enables `allowEval: false` in HTMX and removal of `'unsafe-eval'` from CSP.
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

export function initHtmxActions() {
    // Delegated click handlers
    document.addEventListener('click', (evt) => {
        const target = evt.target;
        if (!(target instanceof Element)) return;

        // Clear search / unread / thread filters
        if (target.closest('[data-clear-search-filters]')) {
            if (window.clearSearchFilters) {
                window.clearSearchFilters();
            }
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

    // Sync active channel slug and SSE block flag on HTMX loads/swaps
    document.body.addEventListener('htmx:load', (evt) => {
        const root = evt.detail?.elt || document;
        syncChatHeaderSlug(root);
        syncSseBlockState(root);
    });

    document.body.addEventListener('htmx:afterSettle', (evt) => {
        const root = evt.detail?.target || document;
        syncChatHeaderSlug(root);
        syncSseBlockState(root);
    });

    // Initial sync on page load
    syncChatHeaderSlug(document);
    syncSseBlockState(document);
}
