(() => {
    const queueValue = document.querySelector('[data-equipment-queue-value]');
    const queueSwitchers = document.querySelectorAll('[data-equipment-queue-switch]');
    const statusFilter = document.querySelector('[data-equipment-status-filter]');
    const filterForm = document.querySelector('[data-equipment-staff-filters]');
    const filterSearch = filterForm?.querySelector('[data-equipment-filter-search]');

    function selectQueue(queue) {
        if (!queueValue) {
            return;
        }

        queueValue.value = queue;
        if (statusFilter?.selectedOptions[0]?.dataset.queueStatus
            && statusFilter.selectedOptions[0].dataset.queueStatus !== queue) {
            statusFilter.value = '';
        }
        queueValue.form?.requestSubmit();
    }

    queueSwitchers.forEach((button) => {
        button.addEventListener('click', () => selectQueue(button.dataset.equipmentQueueSwitch));
    });

    filterForm?.querySelectorAll('select').forEach((select) => {
        select.addEventListener('change', () => {
            if (select === statusFilter && statusFilter.selectedOptions[0]?.dataset.queueStatus) {
                queueValue.value = statusFilter.selectedOptions[0].dataset.queueStatus;
            }
            filterForm.requestSubmit();
        });
    });
    let filterSearchTimeout = null;
    filterSearch?.addEventListener('input', () => {
        window.clearTimeout(filterSearchTimeout);
        filterSearchTimeout = window.setTimeout(() => filterForm.requestSubmit(), 350);
    });

    const modal = document.querySelector('[data-equipment-rejection-modal]');
    const form = modal?.querySelector('[data-equipment-rejection-form]');
    const extensionModal = document.querySelector('[data-equipment-extension-modal]');
    const extensionForm = extensionModal?.querySelector('[data-equipment-extension-form]');
    const extensionViolationButton = extensionModal?.querySelector('[data-extension-violation-open]');
    const extensionReturnNotice = extensionModal?.querySelector('[data-return-requested-note]');
    const extensionSaveButton = extensionModal?.querySelector('[data-extension-save]');
    const lateApprovalModal = document.querySelector('[data-late-approval-modal]');
    const lateApprovalForm = lateApprovalModal?.querySelector('[data-late-approval-form]');
    const returnModal = document.querySelector('[data-equipment-return-modal]');
    const returnForm = returnModal?.querySelector('[data-equipment-return-form]');
    const returnModalNote = returnModal?.querySelector('[data-return-modal-note]');
    const violationModal = document.querySelector('[data-equipment-violation-modal]');
    const violationForm = violationModal?.querySelector('[data-equipment-violation-form]');
    const pickupConfirmModal = document.querySelector('[data-pickup-confirm-modal]');
    const pickupConfirmMessage = pickupConfirmModal?.querySelector('[data-pickup-confirm-message]');
    const pickupConfirmSubmit = pickupConfirmModal?.querySelector('[data-pickup-confirm-submit]');

    let previousFocus = null;
    let activeActionModal = null;
    let pendingPickupConfirmation = null;
    let confirmedPickupForm = null;

    function open(button) {
        if (!modal || !form) {
            return;
        }
        previousFocus = document.activeElement;
        form.action = button.dataset.rejectAction;
        form.reset();
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        form.querySelector('select')?.focus();
    }

    function close() {
        if (!modal) {
            return;
        }
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    if (modal && form) {
        document.querySelectorAll('[data-reject-open]').forEach((button) => {
            button.addEventListener('click', () => open(button));
        });

        modal.querySelectorAll('[data-equipment-rejection-close]').forEach((button) => {
            button.addEventListener('click', close);
        });
    }

    function openExtension(button) {
        if (!extensionModal || !extensionForm) {
            return;
        }
        previousFocus = document.activeElement;
        extensionForm.action = button.dataset.extensionAction;
        extensionForm.reset();
        extensionForm.elements.expected_return_on.value = button.dataset.returnDate || '';
        extensionForm.elements.expected_return_time.value = button.dataset.returnTime || '';
        const returnRequested = button.dataset.returnRequested === 'true';
        if (extensionReturnNotice) {
            extensionReturnNotice.hidden = !returnRequested;
        }
        extensionForm.querySelectorAll('[data-extension-schedule-field]').forEach((field) => {
            field.hidden = returnRequested;
        });
        if (extensionSaveButton) {
            extensionSaveButton.hidden = returnRequested;
        }
        if (extensionViolationButton) {
            extensionViolationButton.dataset.violationAction = button.dataset.violationAction || '';
            extensionViolationButton.hidden = button.dataset.violationAvailable !== 'true';
        }
        extensionModal.hidden = false;
        extensionModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => extensionModal.classList.add('is-open'));
        extensionForm.elements.expected_return_on.focus();
    }

    function closeExtension() {
        if (!extensionModal) {
            return;
        }
        extensionModal.classList.remove('is-open');
        extensionModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            extensionModal.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    document.querySelectorAll('[data-equipment-extension-open]').forEach((button) => {
        button.addEventListener('click', () => openExtension(button));
    });
    extensionModal?.querySelectorAll('[data-equipment-extension-close]').forEach((button) => {
        button.addEventListener('click', closeExtension);
    });

    function openActionModal(target, targetForm, button, action, focusSelector) {
        if (!target || !targetForm) {
            return;
        }
        previousFocus = document.activeElement;
        activeActionModal = target;
        targetForm.action = button.dataset[action];
        targetForm.reset();
        if (target === returnModal && returnModalNote) {
            returnModalNote.textContent = button.dataset.returnRequested === 'true'
                ? 'MISO has a department return request. Verify the condition, then accept the return.'
                : 'Confirm the item has been returned and record its condition.';
        }
        target.hidden = false;
        target.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => target.classList.add('is-open'));
        targetForm.querySelector(focusSelector)?.focus();
    }

    function closeActionModal(target) {
        if (!target) {
            return;
        }
        target.classList.remove('is-open');
        target.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            target.hidden = true;
            if (activeActionModal === target) {
                activeActionModal = null;
            }
            previousFocus?.focus();
        }, 180);
    }

    document.querySelectorAll('[data-late-approval-open]').forEach((button) => {
        button.addEventListener('click', () => openActionModal(
            lateApprovalModal,
            lateApprovalForm,
            button,
            'approvalAction',
            'button[type="submit"]',
        ));
    });
    document.querySelectorAll('[data-return-open]').forEach((button) => {
        button.addEventListener('click', () => openActionModal(
            returnModal,
            returnForm,
            button,
            'returnAction',
            'select',
        ));
    });
    extensionViolationButton?.addEventListener('click', () => {
        closeExtension();
        window.setTimeout(() => openActionModal(
            violationModal,
            violationForm,
            extensionViolationButton,
            'violationAction',
            'textarea',
        ), 180);
    });
    [lateApprovalModal, returnModal, violationModal].forEach((actionModal) => {
        actionModal?.querySelectorAll('[data-action-modal-close]').forEach((button) => {
            button.addEventListener('click', () => closeActionModal(actionModal));
        });
    });

    function closePickupConfirmModal() {
        if (!pickupConfirmModal) {
            return;
        }
        pickupConfirmModal.classList.remove('is-open');
        pickupConfirmModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            pickupConfirmModal.hidden = true;
            previousFocus?.focus();
        }, 180);
        pendingPickupConfirmation = null;
    }

    document.querySelectorAll('form[data-confirm-message]').forEach((confirmationForm) => {
        confirmationForm.addEventListener('submit', (event) => {
            if (confirmedPickupForm === confirmationForm) {
                confirmedPickupForm = null;
                return;
            }
            event.preventDefault();
            if (!pickupConfirmModal || !pickupConfirmMessage) {
                return;
            }
            previousFocus = document.activeElement;
            pendingPickupConfirmation = confirmationForm;
            pickupConfirmMessage.textContent = confirmationForm.dataset.confirmMessage;
            pickupConfirmModal.hidden = false;
            pickupConfirmModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('management-modal-open');
            requestAnimationFrame(() => pickupConfirmModal.classList.add('is-open'));
            pickupConfirmSubmit?.focus();
        });
    });
    pickupConfirmModal?.querySelectorAll('[data-pickup-confirm-close]').forEach((button) => {
        button.addEventListener('click', closePickupConfirmModal);
    });
    pickupConfirmSubmit?.addEventListener('click', () => {
        if (!pendingPickupConfirmation) {
            return;
        }
        const formToSubmit = pendingPickupConfirmation;
        confirmedPickupForm = formToSubmit;
        closePickupConfirmModal();
        formToSubmit.requestSubmit();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activeActionModal) {
            closeActionModal(activeActionModal);
        } else if (event.key === 'Escape' && modal && !modal.hidden) {
            close();
        } else if (event.key === 'Escape' && extensionModal && !extensionModal.hidden) {
            closeExtension();
        } else if (event.key === 'Escape' && pickupConfirmModal && !pickupConfirmModal.hidden) {
            closePickupConfirmModal();
        }
    });

    function updateReturnCountdowns() {
        document.querySelectorAll('[data-return-countdown]').forEach((countdown) => {
            const deadline = Date.parse(countdown.dataset.deadline);
            if (!Number.isFinite(deadline)) {
                countdown.textContent = 'Return deadline unavailable';
                return;
            }
            const remainingSeconds = Math.floor((deadline - Date.now()) / 1000);
            const minutes = Math.floor(Math.abs(remainingSeconds) / 60);
            const days = Math.floor(minutes / 1440);
            const hours = Math.floor((minutes % 1440) / 60);
            const remainder = minutes % 60;
            const duration = `${days ? `${days}d ` : ''}${hours}h ${remainder}m`;
            countdown.textContent = remainingSeconds >= 0
                ? `Return countdown · ${duration}`
                : `Overdue by ${duration}`;
            countdown.classList.toggle('is-overdue', remainingSeconds < 0);
        });
    }

    updateReturnCountdowns();
    window.setInterval(updateReturnCountdowns, 30 * 1000);
})();
