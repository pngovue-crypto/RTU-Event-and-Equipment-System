(() => {
    const body = document.body;
    if (!body || body.dataset.appTheme !== 'system') {
        return;
    }

    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
    const applyTheme = () => {
        body.dataset.appTheme = systemTheme.matches ? 'dark' : 'light';
    };

    applyTheme();
    systemTheme.addEventListener('change', applyTheme);
})();
