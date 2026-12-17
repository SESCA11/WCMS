(() => {
    'use strict';

    const filterForm = document.querySelector('[data-history-filter]');
    const searchInput = document.querySelector('[data-history-search]');
    const filterButton = filterForm?.querySelector('button[type="submit"]');
    const filterLabel = filterButton?.querySelector('[data-history-filter-label]');
    const exportLink = document.querySelector('.pl-history-page .wcms-3pl-history-export[href]');

    if (filterForm && filterButton) {
        filterForm.addEventListener('submit', () => {
            if (filterForm.dataset.submitting === '1') return;
            filterForm.dataset.submitting = '1';
            filterButton.disabled = true;
            filterButton.setAttribute('aria-busy', 'true');
            filterButton.querySelector('i')?.classList.replace('bi-funnel', 'bi-arrow-repeat');
            filterButton.querySelector('i')?.classList.add('spin');
            if (filterLabel) filterLabel.textContent = 'Memuat...';
        });
    }

    exportLink?.addEventListener('click', () => {
        exportLink.setAttribute('aria-busy', 'true');
        exportLink.classList.add('is-loading');
        exportLink.querySelector('i')?.classList.replace('bi-file-earmark-spreadsheet', 'bi-arrow-repeat');
        exportLink.querySelector('i')?.classList.add('spin');
        const label = exportLink.querySelector('span');
        if (label) label.textContent = 'Menyiapkan Excel...';
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            searchInput?.focus();
            searchInput?.select();
        }
    });

    window.addEventListener('pageshow', () => {
        if (!filterForm || !filterButton) return;
        filterForm.dataset.submitting = '';
        filterButton.disabled = false;
        filterButton.removeAttribute('aria-busy');
        filterButton.querySelector('i')?.classList.remove('spin');
        filterButton.querySelector('i')?.classList.replace('bi-arrow-repeat', 'bi-funnel');
        if (filterLabel) filterLabel.textContent = 'Filter';
    });
})();
