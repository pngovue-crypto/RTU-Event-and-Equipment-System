(() => {
    const photoForm = document.querySelector('[data-profile-photo-form]');
    const photoInput = photoForm?.querySelector('[data-profile-photo-input]');
    const photoPreview = photoForm?.querySelector('[data-profile-photo-preview]');
    const photoPending = photoForm?.querySelector('[data-profile-photo-pending]');
    const photoError = photoForm?.querySelector('[data-profile-photo-error]');
    let previewUrl = null;
    const originalAvatar = photoPreview?.firstElementChild?.cloneNode(true);

    function restorePhotoPreview() {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        if (photoPreview && originalAvatar) {
            photoPreview.replaceChildren(originalAvatar.cloneNode(true));
        }

        if (photoInput) {
            photoInput.value = '';
        }

        if (photoPending) {
            photoPending.hidden = true;
        }
    }

    photoForm?.querySelectorAll('[data-profile-photo-trigger]').forEach((button) => {
        button.addEventListener('click', () => photoInput?.click());
    });

    photoInput?.addEventListener('change', () => {
        const [file] = photoInput.files || [];

        if (!file) {
            return;
        }

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 4 * 1024 * 1024) {
            photoError.textContent = 'Choose a JPG, PNG, or WebP image no larger than 4 MB.';
            photoInput.value = '';
            return;
        }

        photoError.textContent = '';
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = URL.createObjectURL(file);
        const image = document.createElement('img');
        image.src = previewUrl;
        image.alt = '';
        photoPreview.replaceChildren(image);
        photoPending.hidden = false;
    });

    photoForm?.querySelector('[data-profile-photo-cancel]')?.addEventListener('click', () => {
        photoError.textContent = '';
        restorePhotoPreview();
    });

    const dialogs = {
        edit: document.querySelector('[data-profile-edit-dialog]'),
        activity: document.querySelector('[data-profile-activity-dialog]'),
        sessions: document.querySelector('[data-profile-sessions-dialog]'),
        logoutAll: document.querySelector('[data-profile-logout-all-dialog]'),
    };

    function openDialog(dialog) {
        if (dialog && !dialog.open) {
            dialog.showModal();
        }
    }

    document.querySelector('[data-profile-edit-open]')?.addEventListener('click', () => openDialog(dialogs.edit));
    document.querySelector('[data-profile-activity-open]')?.addEventListener('click', () => {
        openDialog(dialogs.activity);
        loadActivityLogs(1);
    });
    document.querySelector('[data-profile-sessions-open]')?.addEventListener('click', () => openDialog(dialogs.sessions));
    document.querySelector('[data-profile-logout-all-open]')?.addEventListener('click', () => openDialog(dialogs.logoutAll));

    Object.values(dialogs).filter(Boolean).forEach((dialog) => {
        dialog.querySelectorAll('[data-profile-dialog-close]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                dialog.close();
            }
        });

        if (dialog.dataset.openOnLoad === 'true') {
            openDialog(dialog);
        }
    });

    document.querySelectorAll('[data-profile-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.profilePasswordToggle);

            if (!input) {
                return;
            }

            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(showPassword));
            button.setAttribute('aria-label', `${showPassword ? 'Hide' : 'Show'} ${input.labels?.[0]?.textContent?.toLowerCase() || 'password'}`);
            button.querySelector('[data-eye-open]')?.toggleAttribute('hidden', showPassword);
            button.querySelector('[data-eye-closed]')?.toggleAttribute('hidden', !showPassword);
        });
    });

    const activityForm = dialogs.activity?.querySelector('[data-profile-activity-form]');
    const activityRows = dialogs.activity?.querySelector('[data-activity-rows]');
    const activitySummary = dialogs.activity?.querySelector('[data-activity-summary]');
    const activityPageLabel = dialogs.activity?.querySelector('[data-activity-page]');
    const activityPrevious = dialogs.activity?.querySelector('[data-activity-prev]');
    const activityNext = dialogs.activity?.querySelector('[data-activity-next]');
    let activityRequestSequence = 0;

    function appendTextCell(row, value, className = '') {
        const cell = document.createElement('td');
        if (className) {
            cell.className = className;
        }
        cell.textContent = value || '—';
        row.append(cell);

        return cell;
    }

    function renderActivityRows(records) {
        if (!activityRows) {
            return;
        }

        activityRows.replaceChildren();

        if (records.length === 0) {
            const row = document.createElement('tr');
            const cell = appendTextCell(row, 'No activity matches your filters.', 'profile-log-empty');
            cell.colSpan = 4;
            activityRows.append(row);

            return;
        }

        records.forEach((record) => {
            const row = document.createElement('tr');
            const description = appendTextCell(row, record.description);
            const descriptionText = document.createElement('strong');
            descriptionText.textContent = record.description || record.action;
            description.replaceChildren(descriptionText);

            const category = document.createElement('td');
            const categoryLabel = document.createElement('span');
            categoryLabel.className = 'profile-log-category';
            categoryLabel.textContent = record.action;
            category.append(categoryLabel);
            row.append(category);

            const dateCell = document.createElement('td');
            const date = document.createElement('time');
            date.dateTime = record.datetime;
            date.append(document.createTextNode(record.date));
            const time = document.createElement('small');
            time.textContent = record.time;
            date.append(time);
            dateCell.append(date);
            row.append(dateCell);

            appendTextCell(row, record.related);
            activityRows.append(row);
        });
    }

    async function loadActivityLogs(page) {
        if (!dialogs.activity || !activityForm || !activityRows) {
            return;
        }

        const requestSequence = ++activityRequestSequence;
        const requestUrl = new URL(dialogs.activity.dataset.activityUrl, window.location.href);
        const formData = new FormData(activityForm);
        formData.forEach((value, key) => {
            if (typeof value === 'string' && value.trim() !== '') {
                requestUrl.searchParams.set(key, value);
            }
        });
        requestUrl.searchParams.set('page', String(page));
        activityRows.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(requestUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                throw new Error(`Activity logs could not be loaded (HTTP ${response.status}).`);
            }

            const payload = await response.json();
            if (requestSequence !== activityRequestSequence) {
                return;
            }

            renderActivityRows(payload.data);
            const categorySelect = activityForm.querySelector('[data-activity-category]');
            const selectedCategory = categorySelect?.value || '';
            if (categorySelect) {
                const options = [new Option('All categories', '')];
                payload.categories.forEach((category) => options.push(new Option(category, category)));
                categorySelect.replaceChildren(...options);
                categorySelect.value = selectedCategory;
            }

            const pagination = payload.pagination;
            const firstRecord = pagination.from ?? 0;
            const lastRecord = pagination.to ?? 0;
            activitySummary.textContent = pagination.total === 0
                ? '0 records · Latest first'
                : `Showing ${firstRecord}–${lastRecord} of ${pagination.total} records · Latest first`;
            activityPageLabel.textContent = `Page ${pagination.current_page} of ${pagination.last_page}`;
            activityPrevious.disabled = pagination.current_page <= 1;
            activityNext.disabled = pagination.current_page >= pagination.last_page;
        } catch (error) {
            if (requestSequence !== activityRequestSequence) {
                return;
            }

            activityRows.replaceChildren();
            const errorRow = document.createElement('tr');
            const errorCell = appendTextCell(errorRow, 'Activity logs could not be loaded. Close and reopen this window to retry.', 'profile-log-empty');
            errorCell.colSpan = 4;
            activityRows.append(errorRow);
            activitySummary.textContent = error instanceof Error
                ? error.message
                : 'Activity logs could not be loaded. Close and reopen this window to try again.';
            activityPageLabel.textContent = 'Activity unavailable';
            activityPrevious.disabled = true;
            activityNext.disabled = true;
        } finally {
            if (requestSequence === activityRequestSequence) {
                activityRows.removeAttribute('aria-busy');
            }
        }
    }

    activityForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        loadActivityLogs(1);
    });
    dialogs.activity?.querySelector('[data-activity-clear]')?.addEventListener('click', () => {
        activityForm?.reset();
        loadActivityLogs(1);
    });
    activityPrevious?.addEventListener('click', () => {
        const currentPage = Number(activityPageLabel?.textContent.match(/\d+/)?.[0] || 1);
        loadActivityLogs(Math.max(1, currentPage - 1));
    });
    activityNext?.addEventListener('click', () => {
        const currentPage = Number(activityPageLabel?.textContent.match(/\d+/)?.[0] || 1);
        loadActivityLogs(currentPage + 1);
    });

    const strengthInput = document.querySelector('[data-profile-password-strength]');
    const strengthIndicator = document.querySelector('[data-profile-strength-indicator]');

    if (strengthInput && strengthIndicator) {
        const strengthLabel = strengthIndicator.querySelector('[data-profile-strength-label]');
        const strengthMeter = strengthIndicator.querySelector('[data-profile-strength-meter]');

        const updateStrength = () => {
            const password = strengthInput.value;
            const checks = [
                password.length >= 12,
                /[a-z]/.test(password) && /[A-Z]/.test(password),
                /\d/.test(password),
                /[^A-Za-z0-9]/.test(password),
            ];
            const score = checks.filter(Boolean).length;
            const strength = password.length === 0 ? 'empty' : score <= 1 ? 'simple' : score < 4 ? 'good' : 'strong';

            strengthIndicator.dataset.strength = strength;
            strengthLabel.textContent = strength === 'empty'
                ? '—'
                : `${strength[0].toUpperCase()}${strength.slice(1)}`;
            strengthMeter.style.width = `${score * 25}%`;
        };

        strengthInput.addEventListener('input', updateStrength);
        updateStrength();
    }
})();
