(() => {
    const requestDateModal = document.querySelector('[data-own-request-date-modal]');
    const requestDateOpen = document.querySelector('[data-own-request-date-open]');
    if (requestDateModal && requestDateOpen) {
        const closeButtons = requestDateModal.querySelectorAll('[data-own-request-date-close]');
        const closeRequestDateModal = () => {
            requestDateModal.hidden = true;
            requestDateOpen.focus();
        };

        requestDateOpen.addEventListener('click', () => {
            requestDateModal.hidden = false;
            requestDateModal.querySelector('[data-own-request-date-close]').focus();
        });
        closeButtons.forEach((button) => button.addEventListener('click', closeRequestDateModal));
        requestDateModal.addEventListener('click', (event) => {
            if (event.target === requestDateModal) {
                closeRequestDateModal();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !requestDateModal.hidden) {
                closeRequestDateModal();
            }
        });
    }

    const datePicker = document.querySelector('[data-schedule-date-picker]');
    const datePickerButton = document.querySelector('[data-open-schedule-date-picker]');

    datePickerButton?.addEventListener('click', () => {
        if (typeof datePicker?.showPicker === 'function') {
            datePicker.showPicker();
            return;
        }

        datePicker?.focus();
        datePicker?.click();
    });
    datePicker?.addEventListener('change', () => datePicker.form?.requestSubmit());

    const successToast = document.querySelector('[data-request-success-toast]');
    if (successToast) {
        const dismissButton = successToast.querySelector('[data-request-toast-close]');
        let dismissTimer;
        const dismissToast = () => {
            window.clearTimeout(dismissTimer);
            successToast.classList.add('is-leaving');
            window.setTimeout(() => {
                successToast.hidden = true;
            }, 240);
        };

        dismissButton?.addEventListener('click', dismissToast);
        dismissTimer = window.setTimeout(dismissToast, 6500);
    }

    const reminderModal = document.querySelector('[data-reminder-limit-modal]');
    if (reminderModal) {
        const countdown = reminderModal.querySelector('[data-reminder-countdown]');
        const countdownValue = reminderModal.querySelector('[data-reminder-countdown-value]');
        const closeButtons = reminderModal.querySelectorAll('[data-reminder-limit-close]');
        let remainingSeconds = Number.parseInt(countdown?.dataset.remainingSeconds || '0', 10);
        let countdownTimer;

        const updateCountdown = () => {
            if (!countdownValue) {
                return;
            }

            const minutes = Math.floor(remainingSeconds / 60);
            const seconds = remainingSeconds % 60;
            countdownValue.textContent = `${minutes}m ${String(seconds).padStart(2, '0')}s`;
            if (remainingSeconds > 0) {
                remainingSeconds -= 1;
            } else if (countdown) {
                countdownValue.textContent = 'complete';
            }
        };

        updateCountdown();
        countdownTimer = window.setInterval(updateCountdown, 1000);
        const closeReminderModal = () => {
            window.clearInterval(countdownTimer);
            reminderModal.remove();
        };
        closeButtons.forEach((button) => button.addEventListener('click', closeReminderModal));
        reminderModal.addEventListener('click', (event) => {
            if (event.target === reminderModal) {
                closeReminderModal();
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && reminderModal.isConnected) {
                closeReminderModal();
            }
        });
    }

    const modal = document.querySelector('[data-create-request-modal]');
    const openButton = document.querySelector('[data-create-request-open]');
    const form = modal?.querySelector('[data-event-request-form]');
    if (!modal || !openButton || !form) {
        return;
    }

    const closeButtons = modal.querySelectorAll('[data-create-request-close]');
    const requestIdInput = form.querySelector('[data-request-id-input]');
    const methodInput = form.querySelector('[data-request-method]');
    const fileInput = form.querySelector('[data-supporting-files]');
    const existingFiles = form.querySelector('[data-existing-supporting-files]');
    const fileHelp = form.querySelector('[data-supporting-files-help]');
    const title = modal.querySelector('[data-request-modal-title]');
    const submitLabel = form.querySelector('[data-request-submit-label]');
    const categorySelect = form.querySelector('[data-event-category]');
    const otherCategory = form.querySelector('[data-other-category]');
    const venueSelect = form.querySelector('[data-event-venue]');
    const otherVenue = form.querySelector('[data-other-venue]');
    let previouslyFocusedElement = null;

    function showModal() {
        previouslyFocusedElement = document.activeElement;
        modal.hidden = false;
        document.body.classList.add('event-modal-open');
        form.querySelector('[name="title"]').focus();
    }

    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove('event-modal-open');
        previouslyFocusedElement?.focus();
    }

    function setCategory(value) {
        const isPredefinedCategory = [...categorySelect.options].some((option) => option.value === value && value !== 'Other');
        categorySelect.value = isPredefinedCategory ? value : 'Other';
        otherCategory.value = isPredefinedCategory ? '' : value;
        categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function setVenue(value) {
        const isPredefinedVenue = [...venueSelect.options].some((option) => option.value === value && value !== '__other');
        venueSelect.value = isPredefinedVenue ? value : '__other';
        otherVenue.value = isPredefinedVenue ? '' : value;
        venueSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function resetForCreate() {
        form.reset();
        form.action = form.dataset.createAction;
        requestIdInput.value = '';
        methodInput.disabled = true;
        methodInput.value = 'PUT';
        title.textContent = 'Create Event Request';
        submitLabel.textContent = 'Submit Event Request';
        fileInput.required = true;
        existingFiles.hidden = true;
        existingFiles.textContent = '';
        fileHelp.textContent = 'Required: at least one PDF, DOC, or DOCX · Up to 5 files, 10 MB each.';

        form.querySelectorAll('input:not([type="hidden"]):not([type="file"]), textarea').forEach((input) => {
            input.value = '';
        });
        form.querySelectorAll('input[type="checkbox"]').forEach((input) => {
            input.checked = false;
        });
        categorySelect.dispatchEvent(new Event('change', { bubbles: true }));
        venueSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function editRequest(button) {
        const requestId = button.dataset.requestId;
        form.action = `${form.dataset.updateRoutePrefix}${requestId}`;
        requestIdInput.value = requestId;
        methodInput.disabled = false;
        methodInput.value = 'PUT';
        const isResubmittingRejectedRequest = button.dataset.requestStatus === 'rejected';
        title.textContent = isResubmittingRejectedRequest ? 'Revise Rejected Request' : 'Edit Event Request';
        submitLabel.textContent = isResubmittingRejectedRequest ? 'Resubmit for MISO Approval' : 'Save Changes';
        fileInput.required = false;
        fileHelp.textContent = 'Leave blank to keep your current documents. New uploads replace the existing documents.';

        form.querySelector('[name="title"]').value = button.dataset.title || '';
        setCategory(button.dataset.category || '');
        form.querySelector('[name="description"]').value = button.dataset.description || '';
        form.querySelector('[name="event_date"]').value = button.dataset.date || '';
        form.querySelector('[name="start_time"]').value = button.dataset.startTime || '';
        form.querySelector('[name="end_time"]').value = button.dataset.endTime || '';
        form.querySelector('[name="expected_participants"]').value = button.dataset.participants || '';
        setVenue(button.dataset.venue || '');
        form.querySelector('[name="requester_remarks"]').value = button.dataset.remarks || '';

        const selectedEquipment = JSON.parse(button.dataset.equipment || '[]');
        form.querySelectorAll('[data-equipment-name]').forEach((input) => {
            input.checked = selectedEquipment.includes(input.dataset.equipmentName);
        });

        const filenames = JSON.parse(button.dataset.existingFiles || '[]');
        existingFiles.textContent = filenames.length > 0
            ? `Current documents: ${filenames.join(', ')}`
            : 'No supporting documents are attached.';
        existingFiles.hidden = false;
        showModal();
    }

    openButton.addEventListener('click', () => {
        resetForCreate();
        showModal();
    });
    document.querySelectorAll('[data-edit-request-open]').forEach((button) => {
        button.addEventListener('click', () => editRequest(button));
    });
    closeButtons.forEach((button) => button.addEventListener('click', closeModal));
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });

    if (!modal.hidden) {
        document.body.classList.add('event-modal-open');
        fileInput.required = requestIdInput.value === '';
        form.querySelector('[name="title"]').focus();
    }
})();
