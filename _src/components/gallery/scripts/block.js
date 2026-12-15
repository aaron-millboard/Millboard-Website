import Gallery from './Gallery.js';

window.addEventListener('DOMContentLoaded', () => {
    const items = document.querySelectorAll('.gallery[data-lightbox]');

    [...items].forEach((item) => {
        new Gallery(item);
    });
});

// Filtering the gallery swaps in new image markup; give it a lightbox too.
document.addEventListener('taxonomy-filters:updated', ({ detail }) => {
    detail.nodes.forEach((node) => {
        const selector = '.gallery[data-lightbox]';
        const items = node.matches(selector) ? [node] : node.querySelectorAll(selector);

        items.forEach((item) => new Gallery(item));
    });
});
