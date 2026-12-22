/**
 * Parses server-provided translations from the non-executable JSON block
 * `<script type="application/json" id="app-translations">` and exposes `trans()`.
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

const translations = loadAppTranslations();

export function trans(key, placeholders = {}) {
    let translation = translations[key] || key;
    for (const [placeholder, value] of Object.entries(placeholders)) {
        translation = translation.replace(placeholder, value);
    }
    return translation;
}
