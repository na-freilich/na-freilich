/**
 * Search fields for the global admin search and the post list search.
 * Scores mirror the core ranking constants (HIGH 500, MIDDLE 250, LOW 80).
 */
const HIGH = 500;
const MIDDLE = 250;
const LOW = 80;

export default {
    _searchable: true,
    title: {
        _searchable: true,
        _score: HIGH,
    },
    slug: {
        _searchable: true,
        _score: MIDDLE,
    },
    teaser: {
        _searchable: true,
        _score: LOW,
    },
};
