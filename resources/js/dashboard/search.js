function initializeDashboardSearch() {
    const root = document.getElementById('dashboardSearch');
    const input = document.getElementById('dashboardSearchInput');
    const results = document.getElementById('dashboardSearchResults');
    const status = document.getElementById('dashboardSearchStatus');
    const data = document.getElementById('dashboardSearchData');

    if (!root || !input || !results || !status || !data) {
        return;
    }

    let pages = [];

    try {
        pages = JSON.parse(data.textContent);
    } catch (error) {
        console.error('Unable to initialize dashboard search.', error);
        return;
    }

    let activeIndex = -1;
    let resultLinks = [];

    function normalize(value) {
        return String(value || '')
            .toLowerCase()
            .replace(/[^a-z0-9\s]/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function searchPages(query) {
        const normalizedQuery = normalize(query);
        const terms = normalizedQuery.split(' ').filter(Boolean);

        if (!terms.length) {
            return [];
        }

        return pages
            .map((page) => {
                const title = normalize(page.title);
                const category = normalize(page.category);
                const keywords = normalize(page.keywords);
                const searchable = `${title} ${category} ${keywords}`;

                if (!terms.every((term) => searchable.includes(term))) {
                    return null;
                }

                let score = 0;

                if (title === normalizedQuery) {
                    score += 100;
                }

                if (title.startsWith(normalizedQuery)) {
                    score += 50;
                }

                if (title.includes(normalizedQuery)) {
                    score += 30;
                }

                terms.forEach((term) => {
                    if (title.includes(term)) {
                        score += 15;
                    }

                    if (category.includes(term)) {
                        score += 5;
                    }

                    if (keywords.includes(term)) {
                        score += 2;
                    }
                });

                return { ...page, score };
            })
            .filter(Boolean)
            .sort((a, b) =>
                b.score - a.score || a.title.localeCompare(b.title)
            )
            .slice(0, 12);
    }

    function closeResults() {
        results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');

        activeIndex = -1;
        status.textContent = '';

        resultLinks.forEach((link) => {
            link.classList.remove('is-active');
            link.setAttribute('aria-selected', 'false');
        });
    }

    function setActiveResult(index) {
        if (!resultLinks.length) {
            return;
        }

        activeIndex =
            (index + resultLinks.length) % resultLinks.length;

        resultLinks.forEach((link, linkIndex) => {
            const selected = linkIndex === activeIndex;

            link.classList.toggle('is-active', selected);
            link.setAttribute('aria-selected', String(selected));
        });

        const activeLink = resultLinks[activeIndex];

        input.setAttribute(
            'aria-activedescendant',
            activeLink.id
        );

        activeLink.scrollIntoView({
            block: 'nearest',
        });
    }

    function renderResults() {
        const query = input.value.trim();

        results.replaceChildren();
        resultLinks = [];
        activeIndex = -1;

        input.removeAttribute('aria-activedescendant');

        if (!normalize(query)) {
            closeResults();
            return;
        }

        const matches = searchPages(query);

        results.hidden = false;
        input.setAttribute('aria-expanded', 'true');

        if (!matches.length) {
            const message = document.createElement('div');

            message.className = 'dashboard-search-empty';
            message.textContent = 'No matching pages found.';
            message.setAttribute('role', 'presentation');

            results.appendChild(message);
            status.textContent = 'No matching pages found.';
            return;
        }

        const groups = new Map();

        matches.forEach((page) => {
            if (!groups.has(page.category)) {
                groups.set(page.category, []);
            }

            groups.get(page.category).push(page);
        });

        groups.forEach((groupPages, category) => {
            const group = document.createElement('div');

            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', category);

            const heading = document.createElement('div');

            heading.className = 'dashboard-search-category';
            heading.textContent = category;
            heading.setAttribute('role', 'presentation');

            group.appendChild(heading);

            groupPages.forEach((page) => {
                const link = document.createElement('a');
                const index = resultLinks.length;

                link.id = `dashboardSearchOption${index}`;
                link.className = 'dashboard-search-result';
                link.href = page.url;
                link.textContent = page.title;
                link.tabIndex = -1;

                link.setAttribute('role', 'option');
                link.setAttribute('aria-selected', 'false');

                link.addEventListener('mouseenter', () => {
                    setActiveResult(index);
                });

                resultLinks.push(link);
                group.appendChild(link);
            });

            results.appendChild(group);
        });

        status.textContent =
            `${matches.length} matching pages found.`;
    }

    input.addEventListener('input', renderResults);

    input.addEventListener('focus', () => {
        if (input.value.trim()) {
            renderResults();
        }
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            closeResults();
            return;
        }

        if (event.key === 'Tab') {
            closeResults();
            return;
        }

        if (
            results.hidden &&
            (event.key === 'ArrowDown' || event.key === 'ArrowUp')
        ) {
            renderResults();
        }

        if (results.hidden || !resultLinks.length) {
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveResult(activeIndex + 1);
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();

            setActiveResult(
                activeIndex === -1
                    ? resultLinks.length - 1
                    : activeIndex - 1
            );
        }

        if (event.key === 'Enter') {
            event.preventDefault();

            const selected = resultLinks[
                activeIndex >= 0 ? activeIndex : 0
            ];

            if (selected) {
                window.location.assign(selected.href);
            }
        }
    });

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target)) {
            closeResults();
        }
    });

    root.addEventListener('focusout', (event) => {
        if (!root.contains(event.relatedTarget)) {
            closeResults();
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener(
        'DOMContentLoaded',
        initializeDashboardSearch
    );
} else {
    initializeDashboardSearch();
}
