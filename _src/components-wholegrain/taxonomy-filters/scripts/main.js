/**
 * Taxonomy filters (case studies, gallery, applications gallery).
 *
 * The filter buttons fetch ?<taxonomy>=<slug> in the background and swap the
 * filters, results and pagination in place. The address bar never changes and
 * no parameter URL is ever in the markup, so crawlers have nothing to follow
 * (crawl budget, Dec 2026). Pagination inside a filtered view is fetched the
 * same way.
 */

// The filters, then the results (or no-content), then pagination if any:
// the order template-loop and gallery-loop print them in.
const loopNodes = (filters) => {
    const nodes = [filters];
    const results = filters.nextElementSibling;

    if (results) {
        nodes.push(results);

        if (results.nextElementSibling?.classList.contains('pagination')) {
            nodes.push(results.nextElementSibling);
        }
    }

    return nodes;
};

const load = async (filters, url, scroll) => {
    const index = [...document.querySelectorAll('.taxonomy-filters')].indexOf(filters);

    filters.setAttribute('aria-busy', 'true');

    try {
        const response = await fetch(url, { credentials: 'same-origin' });

        if (!response.ok) {
            throw new Error(response.status);
        }

        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fresh = doc.querySelectorAll('.taxonomy-filters')[index];

        if (!fresh) {
            throw new Error('No filters in response');
        }

        const incoming = loopNodes(fresh);
        const outgoing = loopNodes(filters);

        outgoing[0].before(...incoming);
        outgoing.forEach((node) => node.remove());

        // Cards fade in on scroll and Perfmatters lazy-loads images; neither
        // observer saw these, so show the cards and hand images to native lazy loading.
        incoming.forEach((node) => {
            node.querySelectorAll('.animate').forEach((el) => el.classList.add('animate--play'));
            node.querySelectorAll('img[data-src]').forEach((img) => {
                img.loading = 'lazy';
                ['sizes', 'srcset', 'src'].forEach((attr) => {
                    if (img.dataset[attr]) {
                        img.setAttribute(attr, img.dataset[attr]);
                    }
                });
            });
        });

        document.dispatchEvent(new CustomEvent('taxonomy-filters:updated', { detail: { nodes: incoming } }));

        incoming[0].querySelector('[aria-pressed="true"]')?.focus({ preventScroll: true });

        if (scroll) {
            incoming[0].scrollIntoView({ block: 'start' });
        }
    } catch (error) {
        // A person, not a crawler, got here: a full page load is a fair fallback.
        window.location.assign(url);
    }
};

document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const button = event.target.closest('.taxonomy-filters [data-filter-term]');

    if (button) {
        const url = new URL(window.location.pathname.replace(/\/page\/\d+\/?$/, '/'), window.location.origin);

        if (button.dataset.filterTerm) {
            url.searchParams.set(button.dataset.filterTaxonomy, button.dataset.filterTerm);
        }

        load(button.closest('.taxonomy-filters'), url, false);
        return;
    }

    // Pagination of a filtered view carries the parameter, so fetch it too.
    const link = event.target.closest('.pagination a[href*="?"]');
    const filters = link?.closest('.pagination').previousElementSibling?.previousElementSibling;

    if (filters?.classList.contains('taxonomy-filters')) {
        event.preventDefault();
        load(filters, link.href, true);
    }
});

// Arriving pre-filtered, still without a parameter URL: a link carrying
// data-filter-preselect="<taxonomy>:<slug>" leaves the term in sessionStorage for
// its target page, and that page presses the matching filter once on load.
const preselectKey = (pathname) => `taxonomy-filter:${pathname}`;

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-filter-preselect]');

    if (!link) {
        return;
    }

    try {
        window.sessionStorage.setItem(preselectKey(new URL(link.href).pathname), link.dataset.filterPreselect);
    } catch (error) {
        // Storage blocked: the visitor lands on the unfiltered page.
    }
});

const applyPreselect = () => {
    let wanted = null;

    try {
        wanted = window.sessionStorage.getItem(preselectKey(window.location.pathname));
        window.sessionStorage.removeItem(preselectKey(window.location.pathname));
    } catch (error) {
        return;
    }

    const [taxonomy, term] = (wanted || '').split(':');

    if (!term) {
        return;
    }

    [...document.querySelectorAll('.taxonomy-filters [data-filter-term]')]
        .find((button) => button.dataset.filterTaxonomy === taxonomy && button.dataset.filterTerm === term)
        ?.click();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', applyPreselect);
} else {
    applyPreselect();
}
