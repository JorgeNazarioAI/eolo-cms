(() => {
    const filters = document.querySelector('[data-catalog-filter-options]');
    if (!filters) return;

    const mobile = window.matchMedia('(max-width: 600px)');
    function updateFilterLayout() {
        filters.open = !mobile.matches;
    }
    updateFilterLayout();
    mobile.addEventListener('change', updateFilterLayout);
})();
