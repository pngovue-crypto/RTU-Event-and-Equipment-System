(() => {
    const shell = document.querySelector('.admin-shell');
    const sidebar = document.querySelector('.admin-sidebar');
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const backdrop = document.querySelector('[data-sidebar-close]');

    if (!shell || !sidebar || !toggle || !backdrop) {
        return;
    }

    const mobileNavigation = window.matchMedia('(max-width: 850px)');

    try {
        if (localStorage.getItem('eventora-admin-sidebar-collapsed') === 'true') {
            shell.classList.add('is-collapsed');
        }
    } catch (error) {
        // Sidebar navigation remains available when browser storage is disabled.
    }

    function updateToggle() {
        const isMobile = mobileNavigation.matches;
        const isExpanded = isMobile
            ? shell.classList.contains('is-mobile-open')
            : !shell.classList.contains('is-collapsed');
        const action = isMobile
            ? (isExpanded ? 'Close navigation' : 'Open navigation')
            : (isExpanded ? 'Collapse navigation' : 'Expand navigation');

        toggle.setAttribute('aria-expanded', String(isExpanded));
        toggle.setAttribute('aria-label', action);
        toggle.setAttribute('title', action);
        toggle.setAttribute('aria-controls', sidebar.id);
        backdrop.hidden = !isMobile || !isExpanded;
        document.body.classList.toggle('mobile-navigation-open', isMobile && isExpanded);
    }

    function closeMobileNavigation(restoreFocus = true) {
        shell.classList.remove('is-mobile-open');
        updateToggle();
        if (restoreFocus) {
            toggle.focus();
        }
    }

    toggle.addEventListener('click', () => {
        if (mobileNavigation.matches) {
            shell.classList.toggle('is-mobile-open');
            updateToggle();
            if (shell.classList.contains('is-mobile-open')) {
                sidebar.querySelector('.admin-nav a')?.focus();
            }
            return;
        }

        shell.classList.toggle('is-collapsed');
        updateToggle();
        try {
            localStorage.setItem('eventora-admin-sidebar-collapsed', String(shell.classList.contains('is-collapsed')));
        } catch (error) {
            return;
        }
    });

    backdrop.addEventListener('click', () => closeMobileNavigation());
    sidebar.querySelectorAll('.admin-nav a').forEach((link) => {
        link.addEventListener('click', () => closeMobileNavigation(false));
    });

    const logoutDialog = document.querySelector('[data-nav-logout-dialog]');
    document.querySelectorAll('[data-nav-logout-open]').forEach((button) => {
        button.addEventListener('click', () => logoutDialog?.showModal());
    });
    logoutDialog?.querySelector('[data-nav-logout-cancel]')?.addEventListener('click', () => logoutDialog.close());
    logoutDialog?.addEventListener('click', (event) => {
        if (event.target === logoutDialog) {
            logoutDialog.close();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && shell.classList.contains('is-mobile-open')) {
            closeMobileNavigation();
        }
        if (event.key === 'Escape' && notificationPanel && !notificationPanel.hidden) {
            closeNotificationPanel();
        }
    });

    mobileNavigation.addEventListener('change', () => {
        shell.classList.remove('is-mobile-open');
        updateToggle();
    });

    document.querySelectorAll('.data-table').forEach((table) => {
        const labels = [...table.querySelectorAll('thead th')].map((heading) => heading.textContent.trim());

        if (labels.length === 0) {
            return;
        }

        table.querySelectorAll('tbody tr').forEach((row) => {
            [...row.cells].forEach((cell, index) => {
                if (cell.tagName === 'TD' && !cell.hasAttribute('colspan') && labels[index]) {
                    cell.dataset.label = labels[index];
                }
            });
        });
    });

    document.querySelectorAll('form[data-live-search]').forEach((form) => {
        const searchInput = form.querySelector('[data-live-search-input]');
        let searchTimer;

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(() => form.requestSubmit(), 350);
            });

            searchInput.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    window.clearTimeout(searchTimer);
                    event.preventDefault();
                    form.requestSubmit();
                }
            });
        }

        form.querySelectorAll('select').forEach((select) => {
            select.addEventListener('change', () => form.requestSubmit());
        });
    });

    const notificationContainer = document.querySelector('[data-notification-container]');
    const notificationToggle = notificationContainer?.querySelector('[data-notification-toggle]');
    const notificationPanel = notificationContainer?.querySelector('[data-notification-panel]');
    const notificationClose = notificationContainer?.querySelector('[data-notification-close]');

    function closeNotificationPanel(restoreFocus = true) {
        if (!notificationPanel || !notificationToggle) {
            return;
        }

        notificationPanel.hidden = true;
        notificationToggle.setAttribute('aria-expanded', 'false');
        if (restoreFocus) {
            notificationToggle.focus();
        }
    }

    notificationToggle?.addEventListener('click', () => {
        if (!notificationPanel) {
            return;
        }

        const shouldOpen = notificationPanel.hidden;
        notificationPanel.hidden = !shouldOpen;
        notificationToggle.setAttribute('aria-expanded', String(shouldOpen));
    });
    notificationClose?.addEventListener('click', () => closeNotificationPanel());
    document.addEventListener('click', (event) => {
        if (notificationContainer && !notificationContainer.contains(event.target) && notificationPanel && !notificationPanel.hidden) {
            closeNotificationPanel(false);
        }
    });

    const feedbackToast = document.querySelector('[data-admin-feedback-toast]');
    if (feedbackToast) {
        const dismissButton = feedbackToast.querySelector('[data-admin-feedback-toast-close]');
        let dismissTimer;
        const dismissToast = () => {
            window.clearTimeout(dismissTimer);
            feedbackToast.classList.add('is-leaving');
            window.setTimeout(() => {
                feedbackToast.remove();
            }, 240);
        };

        dismissButton?.addEventListener('click', dismissToast);
        dismissTimer = window.setTimeout(dismissToast, 6500);
    }

    updateToggle();
})();
