/**
 * Architect hero: play the film in its dialog.
 *
 * The video has no src until someone asks for it, so the 5 MB file never
 * competes with the photograph on page load.
 */
window.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.architect-hero').forEach((hero) => {
        const open = hero.querySelector('[data-architect-film-open]');
        const dialog = hero.querySelector('.architect-hero__dialog');

        if (!open || !dialog) {
            return;
        }

        // No dialog support: hide the button rather than leave it doing nothing.
        if (typeof dialog.showModal !== 'function') {
            open.hidden = true;
            return;
        }

        const video = dialog.querySelector('video');

        open.addEventListener('click', () => {
            if (!video.getAttribute('src')) {
                video.src = video.dataset.src;
            }

            dialog.showModal();
            video.play().catch(() => {});
        });

        dialog.querySelector('[data-architect-film-close]').addEventListener('click', () => dialog.close());

        // A click on the backdrop lands on the dialog itself.
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });

        dialog.addEventListener('close', () => video.pause());
    });
});
