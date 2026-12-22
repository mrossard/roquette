/**
 * Parses server-provided translations from the non-executable JSON block
 * `<script type="application/json" id="app-translations">` and exposes `window.trans()`.
 * Must be imported before any module that evaluates `window.trans(...)` at load time.
 */
function loadAppTranslations() {
    const el = document.getElementById('app-translations');
    if (!el) return {};
    try {
        const parsed = JSON.parse(el.textContent || '{}');
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

window.AppTranslations = loadAppTranslations();

window.trans = function (key, placeholders = {}) {
    let translation = (window.AppTranslations && window.AppTranslations[key]) || key;
    for (const [placeholder, value] of Object.entries(placeholders)) {
        translation = translation.replace(placeholder, value);
    }
    return translation;
};
