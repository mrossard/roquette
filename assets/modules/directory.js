import htmx from 'htmx.org';

const boundSearchInputs = new WeakSet();
const boundTabLists = new WeakSet();

export function switchDirectoryTab(tab) {
    const channelsBtn = document.getElementById('tab-btn-channels');
    const membersBtn = document.getElementById('tab-btn-members');
    const searchInput = document.getElementById('directory-search');
    const tabList = document.querySelector('[role="tablist"][data-panel-url-template]');

    if (channelsBtn && membersBtn) {
        if (tab === 'channels') {
            channelsBtn.style.borderBottomColor = 'var(--accent-cyan)';
            channelsBtn.style.color = 'var(--text-primary)';
            channelsBtn.setAttribute('aria-selected', 'true');
            membersBtn.style.borderBottomColor = 'transparent';
            membersBtn.style.color = 'var(--text-muted)';
            membersBtn.setAttribute('aria-selected', 'false');
            if (searchInput && searchInput.dataset.placeholderChannels) {
                searchInput.placeholder = searchInput.dataset.placeholderChannels;
            }
        } else {
            membersBtn.style.borderBottomColor = 'var(--accent-cyan)';
            membersBtn.style.color = 'var(--text-primary)';
            membersBtn.setAttribute('aria-selected', 'true');
            channelsBtn.style.borderBottomColor = 'transparent';
            channelsBtn.style.color = 'var(--text-muted)';
            channelsBtn.setAttribute('aria-selected', 'false');
            if (searchInput && searchInput.dataset.placeholderMembers) {
                searchInput.placeholder = searchInput.dataset.placeholderMembers;
            }
        }
    }

    const urlTemplate = tabList?.dataset.panelUrlTemplate;
    if (urlTemplate) {
        htmx.ajax('GET', urlTemplate.replace('TYPE', tab), {
            target: '#directory-panels',
            swap: 'innerHTML',
        });
    }

    if (searchInput) {
        searchInput.value = '';
        searchInput.dispatchEvent(new Event('input'));
    }
}

export function initDirectoryPage() {
    const searchInput = document.getElementById('directory-search');
    if (searchInput && !boundSearchInputs.has(searchInput)) {
        boundSearchInputs.add(searchInput);
        searchInput.addEventListener('input', (e) => {
            const query = e.target.value.toLowerCase().trim();
            document.querySelectorAll('.directory-card').forEach((card) => {
                const name = card.querySelector('h3')?.textContent.toLowerCase() || '';
                const desc = card.querySelector('p')?.textContent.toLowerCase() || '';
                card.style.display = (name.includes(query) || desc.includes(query)) ? 'flex' : 'none';
            });
            document.querySelectorAll('.member-card').forEach((card) => {
                const name = card.querySelector('h3')?.textContent.toLowerCase() || '';
                const username = card.querySelector('.member-username')?.textContent.toLowerCase() || '';
                card.style.display = (name.includes(query) || username.includes(query)) ? 'flex' : 'none';
            });
        });
    }

    const tabList = document.querySelector('[role="tablist"][data-panel-url-template]');
    if (tabList && !boundTabLists.has(tabList)) {
        boundTabLists.add(tabList);
        tabList.addEventListener('keydown', (e) => {
            const tabs = Array.from(tabList.querySelectorAll('[role="tab"]'));
            const activeIndex = tabs.indexOf(document.activeElement);
            if (activeIndex === -1) return;

            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
                const nextIndex = (activeIndex + 1) % tabs.length;
                tabs[nextIndex].focus();
                tabs[nextIndex].click();
                e.preventDefault();
            } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
                const prevIndex = (activeIndex - 1 + tabs.length) % tabs.length;
                tabs[prevIndex].focus();
                tabs[prevIndex].click();
                e.preventDefault();
            }
        });
    }
}

window.switchTab = switchDirectoryTab;
window.initDirectoryPage = initDirectoryPage;
