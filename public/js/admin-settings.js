(() => {
    const restoreThemeButton = document.querySelector('[data-restore-original-theme]');

    if (restoreThemeButton) {
        const form = restoreThemeButton.closest('form');
        const primaryColor = form?.querySelector('input[name="appearance[primary_color]"]');
        const secondaryColor = form?.querySelector('input[name="appearance[secondary_color]"]');
        const defaultTheme = form?.querySelector('select[name="appearance[default_theme]"]');
        const enabledThemes = [...(form?.querySelectorAll('input[name="appearance[enabled_themes][]"]') || [])];

        if (!primaryColor || !secondaryColor || !defaultTheme || enabledThemes.length === 0) {
            console.error('The original theme controls could not be found.');
            restoreThemeButton.disabled = true;
        } else {
            restoreThemeButton.addEventListener('click', () => {
                primaryColor.value = restoreThemeButton.dataset.primaryColor;
                secondaryColor.value = restoreThemeButton.dataset.secondaryColor;
                defaultTheme.value = restoreThemeButton.dataset.defaultTheme;
                const availableThemes = restoreThemeButton.dataset.enabledThemes.split(',');

                enabledThemes.forEach((theme) => {
                    theme.checked = availableThemes.includes(theme.value);
                });
            });
        }
    }

    const activityModal = document.querySelector('[data-system-activity-logs-modal]');
    const activityOpenButton = document.querySelector('[data-activity-logs-open]');

    if (!activityModal || !activityOpenButton) {
        return;
    }

    const activityCloseButton = activityModal.querySelector('[data-activity-logs-close]');
    const activityRows = activityModal.querySelector('[data-activity-logs-rows]');
    const activityError = activityModal.querySelector('[data-activity-logs-error]');
    const pageStatus = activityModal.querySelector('[data-activity-logs-page-status]');
    const previousButton = activityModal.querySelector('[data-activity-logs-previous]');
    const nextButton = activityModal.querySelector('[data-activity-logs-next]');
    let currentPage = 1;
    let lastPage = 1;
    let previousFocus = null;

    function showRowsMessage(message) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 5;
        cell.textContent = message;
        row.append(cell);
        activityRows.replaceChildren(row);
    }

    function renderActivityRows(logs) {
        activityRows.replaceChildren();

        if (logs.length === 0) {
            showRowsMessage('No activity recorded.');
            return;
        }

        logs.forEach((log) => {
            const row = document.createElement('tr');
            [log.created_at, log.user_name, log.role, log.action, log.description].forEach((value) => {
                const cell = document.createElement('td');
                cell.textContent = value || '—';
                row.append(cell);
            });
            activityRows.append(row);
        });
    }

    async function loadActivityPage(page) {
        previousButton.disabled = true;
        nextButton.disabled = true;
        activityError.hidden = true;
        activityRows.setAttribute('aria-busy', 'true');
        pageStatus.textContent = 'Loading activity logs…';
        showRowsMessage('Loading activity logs…');

        try {
            const endpoint = new URL(activityModal.dataset.endpoint, window.location.href);
            endpoint.searchParams.set('page', String(page));
            const response = await fetch(endpoint, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(`Request failed with status ${response.status}.`);
            }

            const result = await response.json();

            if (!Array.isArray(result.logs)
                || !Number.isInteger(result.current_page)
                || !Number.isInteger(result.last_page)
                || !Number.isInteger(result.total)) {
                throw new Error('The activity log response was invalid.');
            }

            currentPage = result.current_page;
            lastPage = result.last_page;
            renderActivityRows(result.logs);
            pageStatus.textContent = `${result.total} entries · Page ${currentPage} of ${lastPage}`;
            previousButton.disabled = currentPage <= 1;
            nextButton.disabled = currentPage >= lastPage;
        } catch (error) {
            console.error('Unable to load activity logs.', error);
            showRowsMessage('Activity logs could not be loaded.');
            activityError.textContent = 'Could not load activity logs. Check your access or connection, then close and reopen this window to try again.';
            activityError.hidden = false;
            pageStatus.textContent = '';
        } finally {
            activityRows.removeAttribute('aria-busy');
        }
    }

    function openActivityModal() {
        previousFocus = document.activeElement;
        activityModal.hidden = false;
        activityModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        activityCloseButton.focus();
        loadActivityPage(1);
    }

    function closeActivityModal() {
        activityModal.hidden = true;
        activityModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        previousFocus?.focus();
    }

    activityOpenButton.addEventListener('click', openActivityModal);
    activityCloseButton.addEventListener('click', closeActivityModal);
    activityModal.addEventListener('click', (event) => {
        if (event.target === activityModal) {
            closeActivityModal();
        }
    });
    previousButton.addEventListener('click', () => {
        if (currentPage > 1) {
            loadActivityPage(currentPage - 1);
        }
    });
    nextButton.addEventListener('click', () => {
        if (currentPage < lastPage) {
            loadActivityPage(currentPage + 1);
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !activityModal.hidden) {
            closeActivityModal();
        }
    });
})();
