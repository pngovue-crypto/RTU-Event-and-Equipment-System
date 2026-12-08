(() => {
    const modal = document.querySelector('[data-account-modal]');
    const form = document.querySelector('[data-account-form]');
    const editModal = document.querySelector('[data-edit-modal]');
    const editForm = document.querySelector('[data-edit-account-form]');
    const toast = document.querySelector('[data-management-toast]');
    const statusModal = document.querySelector('[data-status-modal]');
    const statusForm = document.querySelector('[data-status-form]');
    const deactivatedModal = document.querySelector('[data-deactivated-modal]');

    if (!modal || !form) {
        return;
    }

    const errorPanel = form.querySelector('[data-form-error]');
    const editErrorPanel = editForm?.querySelector('[data-edit-form-error]');
    const submitButton = form.querySelector('[data-account-submit]');
    const submitLabel = form.querySelector('[data-submit-label]');
    const spinner = form.querySelector('[data-submit-spinner]');
    const roleSelect = form.querySelector('[data-identity-role]');
    const studentFields = form.querySelector('[data-student-fields]');
    const departmentInput = form.querySelector('[data-department-input]');
    const departmentRequired = form.querySelector('.department-required');
    const departmentOptional = form.querySelector('.department-optional');
    const editSubmitButton = editForm?.querySelector('[data-edit-submit]');
    const editSubmitLabel = editForm?.querySelector('[data-edit-submit-label]');
    const editSpinner = editForm?.querySelector('[data-edit-submit-spinner]');
    const statusTitle = statusModal?.querySelector('[data-status-title]');
    const statusDescription = statusModal?.querySelector('[data-status-description]');
    const statusSubmit = statusModal?.querySelector('[data-status-submit]');
    const deactivationReasonField = statusModal?.querySelector('[data-deactivation-reason-field]');
    const deactivationReasonInput = statusForm?.elements.namedItem('deactivation_reason');
    const otherDeactivationReasonField = statusModal?.querySelector('[data-other-deactivation-reason-field]');
    const otherDeactivationReasonInput = statusForm?.elements.namedItem('other_reason');
    const deactivatedList = deactivatedModal?.querySelector('[data-deactivated-list]');
    const deactivatedSearchInput = deactivatedModal?.querySelector('[data-deactivated-search]');
    const deactivatedError = deactivatedModal?.querySelector('[data-deactivated-error]');
    const deactivatedPagination = deactivatedModal?.querySelector('[data-deactivated-pagination]');
    const deactivatedPageLabel = deactivatedModal?.querySelector('[data-deactivated-page]');
    const deactivatedPrevious = deactivatedModal?.querySelector('[data-deactivated-previous]');
    const deactivatedNext = deactivatedModal?.querySelector('[data-deactivated-next]');
    let previousFocus = null;
    let previousEditFocus = null;
    let previousStatusFocus = null;
    let previousDeactivatedFocus = null;
    let deactivatedPage = 1;
    let deactivatedSearchTimer = null;

    function clearValidationErrors(targetForm = form, targetErrorPanel = errorPanel) {
        if (!targetForm || !targetErrorPanel) {
            return;
        }

        for (const message of targetForm.querySelectorAll('[data-field-error-message]')) {
            message.remove();
        }
        for (const control of targetForm.querySelectorAll('[aria-invalid="true"]')) {
            control.removeAttribute('aria-invalid');
            control.removeAttribute('aria-describedby');
        }
        targetErrorPanel.hidden = true;
        targetErrorPanel.textContent = '';
    }

    function showValidationErrors(errors, targetForm = form, targetErrorPanel = errorPanel) {
        const unplacedMessages = [];
        for (const [fieldName, messages] of Object.entries(errors)) {
            const field = targetForm.elements.namedItem(fieldName);
            const control = field instanceof HTMLElement ? field : field?.[0];
            const label = control?.closest('label');
            const message = messages.join(' ');

            if (!label || !control) {
                unplacedMessages.push(message);
                continue;
            }

            const error = document.createElement('small');
            error.className = 'account-field-error';
            error.dataset.fieldErrorMessage = '';
            error.id = `${targetForm === editForm ? 'edit' : 'account'}-${fieldName}-error`;
            error.setAttribute('role', 'alert');
            error.textContent = message;
            label.append(error);
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', error.id);
        }

        if (unplacedMessages.length || Object.keys(errors).length === 0) {
            targetErrorPanel.textContent = unplacedMessages.join(' ') || 'The account could not be saved. Please try again.';
            targetErrorPanel.hidden = false;
        }
    }

    function updateIdentityFields() {
        if (!roleSelect) {
            return;
        }

        const isStudent = roleSelect.value === 'Student';
        const requiresDepartment = isStudent || roleSelect.value === 'Dean';
        studentFields.hidden = !isStudent;
        for (const input of studentFields.querySelectorAll('input')) {
            input.disabled = !isStudent;
            input.required = isStudent;
            if (!isStudent) {
                input.value = '';
            }
        }

        departmentInput.required = requiresDepartment;
        departmentRequired.hidden = !requiresDepartment;
        departmentOptional.hidden = requiresDepartment;
    }

    function openModal() {
        previousFocus = document.activeElement;
        clearValidationErrors();
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        form.querySelector('[name="first_name"]')?.focus();
    }

    function closeModal() {
        if (submitButton.disabled) {
            return;
        }
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            form.reset();
            clearValidationErrors();
            updateIdentityFields();
            updateDepartmentRoleFields();
            previousFocus?.focus();
        }, 180);
    }

    function openEditModal(button) {
        if (!editModal || !editForm) {
            return;
        }

        previousEditFocus = button;
        clearValidationErrors(editForm, editErrorPanel);
        editForm.action = button.dataset.editUrl;
        for (const [fieldName, value] of Object.entries({
            employee_id: button.dataset.editEmployeeId || '',
            first_name: button.dataset.editFirstName || '',
            middle_name: button.dataset.editMiddleName || '',
            last_name: button.dataset.editLastName || '',
            email: button.dataset.editEmail || '',
            contact_number: button.dataset.editContactNumber || '',
            account_status: button.dataset.editAccountStatus || 'active',
            user_type: button.dataset.editUserType || '',
            department: button.dataset.editDepartment || '',
        })) {
            const control = editForm.elements.namedItem(fieldName);
            if (control instanceof HTMLInputElement || control instanceof HTMLSelectElement) {
                control.value = value;
            }
        }

        editModal.hidden = false;
        editModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => editModal.classList.add('is-open'));
        editForm.querySelector('[name="first_name"]')?.focus();
    }

    function closeEditModal() {
        if (!editModal || editSubmitButton?.disabled) {
            return;
        }

        editModal.classList.remove('is-open');
        editModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            editModal.hidden = true;
            editForm?.reset();
            clearValidationErrors(editForm, editErrorPanel);
            previousEditFocus?.focus();
        }, 180);
    }

    function setEditSubmitting(submitting) {
        if (!editSubmitButton || !editSubmitLabel || !editSpinner) {
            return;
        }
        editSubmitButton.disabled = submitting;
        editSpinner.hidden = !submitting;
        editSubmitLabel.textContent = submitting ? 'Saving…' : 'Save Changes';
    }

    function openStatusModal(button) {
        if (!statusModal || !statusForm || !statusTitle || !statusDescription || !statusSubmit || !deactivationReasonField || !(deactivationReasonInput instanceof HTMLSelectElement)) {
            return;
        }

        const isDeactivation = button.dataset.statusAction === 'deactivate';
        previousStatusFocus = button;
        statusForm.action = button.dataset.statusUrl;
        statusTitle.textContent = isDeactivation ? 'Deactivate Account' : 'Restore Account';
        statusDescription.textContent = isDeactivation
            ? `Confirm deactivation for ${button.getAttribute('aria-label')?.replace(/^Deactivate\s+/, '')}.`
            : `Restore ${button.getAttribute('aria-label')?.replace(/^Restore\s+/, '')} to active status?`;
        statusSubmit.textContent = isDeactivation ? 'Deactivate Account' : 'Restore Account';
        deactivationReasonField.hidden = !isDeactivation;
        deactivationReasonInput.required = isDeactivation;
        deactivationReasonInput.value = '';
        if (otherDeactivationReasonField) {
            otherDeactivationReasonField.hidden = true;
        }
        if (otherDeactivationReasonInput instanceof HTMLInputElement) {
            otherDeactivationReasonInput.required = false;
            otherDeactivationReasonInput.value = '';
        }
        statusModal.hidden = false;
        statusModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => statusModal.classList.add('is-open'));
        (isDeactivation ? deactivationReasonInput : statusSubmit).focus();
    }

    function closeStatusModal() {
        if (!statusModal || statusModal.hidden) {
            return;
        }

        statusModal.classList.remove('is-open');
        statusModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            statusModal.hidden = true;
            statusForm?.reset();
            if (deactivationReasonField) {
                deactivationReasonField.hidden = false;
            }
            if (deactivationReasonInput instanceof HTMLSelectElement) {
                deactivationReasonInput.required = true;
            }
            if (otherDeactivationReasonField) {
                otherDeactivationReasonField.hidden = true;
            }
            if (otherDeactivationReasonInput instanceof HTMLInputElement) {
                otherDeactivationReasonInput.required = false;
            }
            previousStatusFocus?.focus();
        }, 180);
    }

    function renderDeactivatedAccounts(payload) {
        if (!deactivatedList || !deactivatedPagination || !deactivatedPageLabel || !deactivatedPrevious || !deactivatedNext) {
            return;
        }

        deactivatedList.replaceChildren();
        deactivatedPage = payload.current_page;

        if (payload.total === 0) {
            const emptyMessage = document.createElement('p');
            emptyMessage.className = 'deactivated-accounts-empty';
            emptyMessage.textContent = deactivatedSearchInput?.value.trim()
                ? 'No deactivated accounts match your search.'
                : 'There are no deactivated accounts.';
            deactivatedList.append(emptyMessage);
        }

        for (const account of payload.accounts) {
            const card = document.createElement('article');
            card.className = 'deactivated-account-card';
            const details = document.createElement('div');
            const name = document.createElement('strong');
            name.textContent = account.name;
            const accountId = document.createElement('span');
            accountId.className = 'deactivated-account-id';
            accountId.textContent = account.account_id || 'No ID';
            const reason = document.createElement('p');
            reason.textContent = `Reason: ${account.reason}`;
            details.append(name, accountId, reason);

            const restoreButton = document.createElement('button');
            restoreButton.className = 'button-secondary';
            restoreButton.type = 'button';
            restoreButton.textContent = 'Restore';
            restoreButton.addEventListener('click', () => restoreDeactivatedAccount(restoreButton, account.restore_url));
            card.append(details, restoreButton);
            deactivatedList.append(card);
        }

        deactivatedPageLabel.textContent = `Page ${payload.current_page} of ${payload.last_page} · ${payload.total} accounts`;
        deactivatedPrevious.disabled = payload.current_page <= 1;
        deactivatedNext.disabled = payload.current_page >= payload.last_page;
        deactivatedPagination.hidden = payload.last_page <= 1;
    }

    async function loadDeactivatedAccounts(page = 1) {
        if (!deactivatedModal || !deactivatedList || !deactivatedError || !deactivatedPagination) {
            return;
        }

        deactivatedError.hidden = true;
        deactivatedError.textContent = '';
        deactivatedList.textContent = 'Loading deactivated accounts…';
        deactivatedPagination.hidden = true;
        const url = new URL(deactivatedModal.dataset.deactivatedUrl, window.location.origin);
        url.searchParams.set('page', String(page));
        const search = deactivatedSearchInput?.value.trim();
        if (search) {
            url.searchParams.set('search', search);
        } else {
            url.searchParams.delete('search');
        }

        const response = await fetch(url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message || 'The deactivated accounts could not be loaded.');
        }
        if (page > payload.last_page && payload.last_page > 0) {
            return loadDeactivatedAccounts(payload.last_page);
        }

        renderDeactivatedAccounts(payload);
    }

    async function restoreDeactivatedAccount(button, url) {
        if (!deactivatedModal || !deactivatedError || !(button instanceof HTMLButtonElement)) {
            return;
        }

        deactivatedError.hidden = true;
        deactivatedError.textContent = '';
        button.disabled = true;
        const formData = new FormData();
        formData.append('_token', form.elements.namedItem('_token').value);
        formData.append('_method', 'PATCH');

        let response;
        try {
            response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: formData,
            });
            const payload = await response.json();

            if (!response.ok) {
                throw new Error(payload.message || 'The account could not be restored.');
            }
        } catch (error) {
            button.disabled = false;
            deactivatedError.textContent = error.message || 'The account could not be restored.';
            deactivatedError.hidden = false;
            return;
        }

        closeDeactivatedModal();
        showToast('Account restored. Returning to the account list.');
        const accountListUrl = deactivatedModal.dataset.userListUrl;
        if (!accountListUrl) {
            window.location.reload();

            return;
        }
        window.setTimeout(() => window.location.assign(accountListUrl), 900);
    }

    function openDeactivatedModal(button) {
        if (!deactivatedModal) {
            return;
        }

        previousDeactivatedFocus = button;
        deactivatedModal.hidden = false;
        deactivatedModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => {
            deactivatedModal.classList.add('is-open');
            deactivatedModal.querySelector('[data-deactivated-close]')?.focus();
        });
        loadDeactivatedAccounts().catch((error) => {
            if (deactivatedError) {
                deactivatedError.textContent = error.message || 'The deactivated accounts could not be loaded.';
                deactivatedError.hidden = false;
            }
            if (deactivatedList) {
                deactivatedList.replaceChildren();
            }
        });
    }

    function closeDeactivatedModal() {
        if (!deactivatedModal || deactivatedModal.hidden) {
            return;
        }

        deactivatedModal.classList.remove('is-open');
        deactivatedModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            deactivatedModal.hidden = true;
            previousDeactivatedFocus?.focus();
        }, 180);
    }

    function setSubmitting(submitting) {
        submitButton.disabled = submitting;
        spinner.hidden = !submitting;
        submitLabel.textContent = submitting ? 'Creating…' : 'Create Account';
    }

    function showToast(message) {
        if (!toast) {
            return;
        }
        toast.textContent = message;
        toast.hidden = false;
        toast.classList.add('is-visible');
        window.setTimeout(() => {
            toast.classList.remove('is-visible');
            toast.hidden = true;
        }, 4000);
    }

    const initialToastMessage = toast?.dataset.initialMessage?.trim();
    if (initialToastMessage) {
        showToast(initialToastMessage);
    }

    for (const button of document.querySelectorAll('[data-open-account-modal]')) {
        button.addEventListener('click', openModal);
    }
    for (const button of document.querySelectorAll('[data-open-edit-modal]')) {
        button.addEventListener('click', () => openEditModal(button));
    }
    for (const button of document.querySelectorAll('[data-status-action]')) {
        button.addEventListener('click', () => openStatusModal(button));
    }
    for (const button of document.querySelectorAll('[data-open-deactivated-modal]')) {
        button.addEventListener('click', () => openDeactivatedModal(button));
    }
    for (const button of modal.querySelectorAll('[data-account-close]')) {
        button.addEventListener('click', (event) => {
            if (event.target === button || button.classList.contains('management-modal-backdrop')) {
                closeModal();
            }
        });
    }
    for (const button of editModal?.querySelectorAll('[data-edit-close]') ?? []) {
        button.addEventListener('click', closeEditModal);
    }
    for (const button of statusModal?.querySelectorAll('[data-status-close]') ?? []) {
        button.addEventListener('click', closeStatusModal);
    }
    for (const button of deactivatedModal?.querySelectorAll('[data-deactivated-close]') ?? []) {
        button.addEventListener('click', closeDeactivatedModal);
    }
    deactivationReasonInput?.addEventListener('change', () => {
        const isOtherReason = deactivationReasonInput.value === 'Other';
        if (otherDeactivationReasonField) {
            otherDeactivationReasonField.hidden = !isOtherReason;
        }
        if (otherDeactivationReasonInput instanceof HTMLInputElement) {
            otherDeactivationReasonInput.required = isOtherReason;
            if (isOtherReason) {
                otherDeactivationReasonInput.focus();
            }
        }
    });
    deactivatedPrevious?.addEventListener('click', () => loadDeactivatedAccounts(deactivatedPage - 1).catch((error) => {
        if (deactivatedError) {
            deactivatedError.textContent = error.message || 'The deactivated accounts could not be loaded.';
            deactivatedError.hidden = false;
        }
    }));
    deactivatedNext?.addEventListener('click', () => loadDeactivatedAccounts(deactivatedPage + 1).catch((error) => {
        if (deactivatedError) {
            deactivatedError.textContent = error.message || 'The deactivated accounts could not be loaded.';
            deactivatedError.hidden = false;
        }
    }));
    deactivatedSearchInput?.addEventListener('input', () => {
        window.clearTimeout(deactivatedSearchTimer);
        deactivatedSearchTimer = window.setTimeout(() => loadDeactivatedAccounts(1).catch((error) => {
            if (deactivatedError) {
                deactivatedError.textContent = error.message || 'The deactivated accounts could not be loaded.';
                deactivatedError.hidden = false;
            }
        }), 250);
    });
    roleSelect?.addEventListener('change', updateIdentityFields);
    updateIdentityFields();
    for (const input of document.querySelectorAll('[data-middle-initial]')) {
        input.addEventListener('blur', () => {
            const value = input.value.trim();
            const match = value.match(/^([A-Za-z])\.?$/);
            if (match) {
                input.value = `${match[1].toUpperCase()}.`;
            }
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            if (statusModal && !statusModal.hidden) {
                closeStatusModal();
            } else if (editModal && !editModal.hidden) {
                closeEditModal();
            } else if (deactivatedModal && !deactivatedModal.hidden) {
                closeDeactivatedModal();
            } else if (!modal.hidden) {
                closeModal();
            }
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearValidationErrors();

        if (!form.reportValidity()) {
            return;
        }

        setSubmitting(true);
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: new FormData(form),
            });
            const payload = await response.json();

            if (!response.ok) {
                if (payload.errors) {
                    showValidationErrors(payload.errors);
                    return;
                }
                throw new Error(payload.message || 'The account could not be created.');
            }

            const account = payload.account;
            const signInDetails = payload.temporary_password
                ? `Temporary password: ${payload.temporary_password}`
                : 'The password you set can be used to sign in.';
            showToast(`${payload.message} Login ID: ${account.username}. ${signInDetails}`);
            setSubmitting(false);
            closeModal();
            window.setTimeout(() => window.location.reload(), 1200);
        } catch (error) {
            errorPanel.textContent = error.message || 'The account could not be created. Please try again.';
            errorPanel.hidden = false;
            errorPanel.focus();
        } finally {
            setSubmitting(false);
        }
    });

    editForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearValidationErrors(editForm, editErrorPanel);

        if (!editForm.reportValidity()) {
            return;
        }

        setEditSubmitting(true);
        try {
            const response = await fetch(editForm.action, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: new FormData(editForm),
            });
            const payload = await response.json();

            if (!response.ok) {
                if (payload.errors) {
                    showValidationErrors(payload.errors, editForm, editErrorPanel);
                    return;
                }
                throw new Error(payload.message || 'The account could not be saved.');
            }

            showToast(payload.message || 'Account updated.');
            setEditSubmitting(false);
            closeEditModal();
            window.setTimeout(() => window.location.reload(), 900);
        } catch (error) {
            editErrorPanel.textContent = error.message || 'The account could not be saved. Please try again.';
            editErrorPanel.hidden = false;
            editErrorPanel.focus();
        } finally {
            setEditSubmitting(false);
        }
    });
})();
