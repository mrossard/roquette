import hljs from 'highlight.js';

/**
 * Applique la coloration syntaxique dynamique via highlight.js sur tous les blocs de code.
 *
 * @param {HTMLElement|Document} container
 */
export function highlightAllCodeBlocks(container = document) {
    if (!container) return;

    const blocks = [];
    if (container.matches && container.matches('pre code:not([data-highlighted="yes"])')) {
        blocks.push(container);
    }
    if (container.querySelectorAll) {
        blocks.push(...container.querySelectorAll('pre code:not([data-highlighted="yes"])'));
    }

    if (blocks.length === 0) return;

    blocks.forEach(block => {
        if (block.dataset.highlighted === 'yes') return;
        hljs.highlightElement(block);
    });
}

function createSvgIcon(paths) {
    const svgNs = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNs, 'svg');
    svg.setAttribute('width', '16');
    svg.setAttribute('height', '16');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    for (const [tag, attrs] of paths) {
        const el = document.createElementNS(svgNs, tag);
        for (const [k, v] of Object.entries(attrs)) {
            el.setAttribute(k, v);
        }
        svg.appendChild(el);
    }
    return svg;
}

const COPY_ICON_SPEC = [
    ['rect', { x: '9', y: '9', width: '13', height: '13', rx: '2', ry: '2' }],
    ['path', { d: 'M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1' }],
];
const DONE_ICON_SPEC = [
    ['polyline', { points: '20 6 9 17 4 12' }],
];

/**
 * Initialise les boutons de copie pour chaque bloc de code Markdown / prévisualisation texte.
 *
 * @param {HTMLElement|Document} container
 */
export function initCodeBlockCopyButtons(container = document) {
    if (!container) return;

    const pres = [];
    const selector = 'pre.message-code-block, pre:has(.text-preview-code)';
    if (container.matches && container.matches(selector)) {
        pres.push(container);
    }
    if (container.querySelectorAll) {
        pres.push(...container.querySelectorAll(selector));
    }

    pres.forEach(pre => {
        if (pre.closest('.code-block-wrapper')) return;

        const wrapper = document.createElement('div');
        wrapper.className = 'code-block-wrapper';
        pre.parentNode.insertBefore(wrapper, pre);
        wrapper.appendChild(pre);

        const btn = document.createElement('button');
        btn.className = 'code-copy-btn';
        btn.type = 'button';
        btn.replaceChildren(createSvgIcon(COPY_ICON_SPEC));
        btn.title = 'Copier';
        btn.addEventListener('click', () => {
            const code = pre.querySelector('code');
            const text = code ? code.textContent : pre.textContent;
            navigator.clipboard.writeText(text).then(() => {
                btn.replaceChildren(createSvgIcon(DONE_ICON_SPEC));
                btn.classList.add('copied');
                setTimeout(() => {
                    btn.replaceChildren(createSvgIcon(COPY_ICON_SPEC));
                    btn.classList.remove('copied');
                }, 2000);
            });
        });
        wrapper.appendChild(btn);
    });
}
