const REPLACEMENTS = {
    ä: 'ae',
    ö: 'oe',
    ü: 'ue',
    ß: 'ss',
};

/**
 * Turns a title into a URL-friendly slug.
 * German umlauts are transliterated (ä → ae, ö → oe, ü → ue, ß → ss),
 * other accents are stripped (é → e).
 *
 * @param {string|null|undefined} value
 * @returns {string}
 */
export default function slugify(value) {
    if (!value) {
        return '';
    }

    return String(value)
        .trim()
        .toLowerCase()
        .replace(/[äöüß]/g, (char) => REPLACEMENTS[char])
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/&/g, '-und-')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .replace(/-{2,}/g, '-');
}
