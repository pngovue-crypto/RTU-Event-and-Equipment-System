(() => {
    const modal = document.querySelector('[data-equipment-request-modal]');
    const form = document.querySelector('[data-department-equipment-request-form]');
    const listModals = [...document.querySelectorAll('[data-equipment-list-modal]')];
    const equipmentFilters = document.querySelector('[data-department-equipment-filters]');
    const equipmentSearch = equipmentFilters?.querySelector('[data-department-equipment-search]');
    const returnModal = document.querySelector('[data-equipment-return-modal]');
    const returnForm = returnModal?.querySelector('[data-equipment-return-form]');
    const returnEquipmentName = returnModal?.querySelector('[data-return-equipment-name]');
    const pickupReminderModals = [...document.querySelectorAll('[data-equipment-pickup-reminder]')];
    const missedPickupReminder = document.querySelector('[data-missed-pickup-reminder]');
    const overdueBlockToast = document.querySelector('[data-equipment-overdue-toast]');
    let activeListModal = null;
    let listPreviousFocus = null;
    let activePickupReminder = null;
    let activeMissedPickupReminder = null;
    let returnPreviousFocus = null;

    function openListModal(target) {
        if (!target) {
            return;
        }

        listPreviousFocus = document.activeElement;
        activeListModal = target;
        target.hidden = false;
        target.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => target.classList.add('is-open'));
        target.querySelector('button, input, select')?.focus();
    }

    function closeListModal(target) {
        target.classList.remove('is-open');
        target.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            target.hidden = true;
            listPreviousFocus?.focus();
            if (activeListModal === target) {
                activeListModal = null;
            }
        }, 180);
    }

    equipmentFilters?.querySelectorAll('[data-equipment-auto-filter]').forEach((select) => {
        select.addEventListener('change', () => equipmentFilters.requestSubmit());
    });
    let searchTimeout = null;
    equipmentSearch?.addEventListener('input', () => {
        window.clearTimeout(searchTimeout);
        searchTimeout = window.setTimeout(() => equipmentFilters.requestSubmit(), 350);
    });
    document.querySelectorAll('[data-department-equipment-image]').forEach((image) => {
        const showFallback = () => {
            image.hidden = true;
            image.nextElementSibling.hidden = false;
        };
        if (image.complete && image.naturalWidth === 0) {
            showFallback();
        } else {
            image.addEventListener('error', showFallback, { once: true });
        }
    });

    document.querySelectorAll('[data-equipment-list-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = listModals.find((candidate) => candidate.dataset.equipmentListModal === button.dataset.equipmentListOpen);
            openListModal(target);
        });
    });
    listModals.forEach((listModal) => {
        listModal.querySelectorAll('[data-equipment-list-close]').forEach((button) => {
            button.addEventListener('click', () => closeListModal(listModal));
        });
    });

    const ownRequestTabs = [...document.querySelectorAll('[data-own-request-tab]')];
    const ownRequestPanels = [...document.querySelectorAll('[data-own-request-panel]')];
    ownRequestTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            ownRequestTabs.forEach((candidate) => {
                const isActive = candidate === tab;
                candidate.classList.toggle('is-active', isActive);
                candidate.setAttribute('aria-selected', String(isActive));
            });
            ownRequestPanels.forEach((panel) => {
                panel.hidden = panel.dataset.ownRequestPanel !== tab.dataset.ownRequestTab;
                if (!panel.hidden) {
                    panel.animate(
                        [
                            { opacity: 0, transform: 'translateX(12px)' },
                            { opacity: 1, transform: 'translateX(0)' },
                        ],
                        { duration: 220, easing: 'ease-out' },
                    );
                }
            });
        });
    });

    function openReturnModal(button) {
        if (!returnModal || !returnForm) {
            return;
        }
        returnPreviousFocus = document.activeElement;
        returnForm.action = button.dataset.returnUrl;
        if (returnEquipmentName) {
            returnEquipmentName.textContent = button.dataset.equipmentName || 'Equipment';
        }
        returnForm.reset();
        returnModal.hidden = false;
        returnModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => returnModal.classList.add('is-open'));
        returnForm.querySelector('textarea')?.focus();
    }

    function closeReturnModal() {
        if (!returnModal) {
            return;
        }
        returnModal.classList.remove('is-open');
        returnModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            returnModal.hidden = true;
            returnPreviousFocus?.focus();
        }, 180);
    }

    document.querySelectorAll('[data-return-request-open]').forEach((button) => {
        button.addEventListener('click', () => openReturnModal(button));
    });
    returnModal?.querySelectorAll('[data-return-request-close]').forEach((button) => {
        button.addEventListener('click', closeReturnModal);
    });

    function closePickupReminder(reminder) {
        reminder.classList.remove('is-open');
        reminder.setAttribute('aria-hidden', 'true');
        sessionStorage.setItem(`pickup-reminder-${reminder.dataset.requestId}`, 'dismissed');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            reminder.hidden = true;
            if (activePickupReminder === reminder) {
                activePickupReminder = null;
            }
        }, 180);
    }

    function checkPickupReminders() {
        if (activePickupReminder || activeMissedPickupReminder || document.hidden) {
            return;
        }
        const now = Date.now();
        const reminder = pickupReminderModals.find((candidate) => {
            const start = Date.parse(candidate.dataset.startsAt);
            const deadline = Date.parse(candidate.dataset.deadlineAt);
            return Number.isFinite(start)
                && Number.isFinite(deadline)
                && deadline > now
                && start - now <= 30 * 60 * 1000
                && sessionStorage.getItem(`pickup-reminder-${candidate.dataset.requestId}`) !== 'dismissed';
        });
        if (!reminder) {
            return;
        }
        activePickupReminder = reminder;
        reminder.hidden = false;
        reminder.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => reminder.classList.add('is-open'));
        reminder.querySelector('[data-pickup-reminder-close]')?.focus();
    }

    pickupReminderModals.forEach((reminder) => {
        reminder.querySelectorAll('[data-pickup-reminder-close]').forEach((button) => {
            button.addEventListener('click', () => closePickupReminder(reminder));
        });
    });

    function openMissedPickupReminder() {
        if (!missedPickupReminder || document.hidden) {
            return;
        }
        activeMissedPickupReminder = missedPickupReminder;
        missedPickupReminder.hidden = false;
        missedPickupReminder.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => missedPickupReminder.classList.add('is-open'));
        missedPickupReminder.querySelector('[data-missed-pickup-acknowledge]')?.focus();
    }

    openMissedPickupReminder();
    checkPickupReminders();
    window.setInterval(checkPickupReminders, 60 * 1000);
    function updateEquipmentCountdowns() {
        document.querySelectorAll('[data-pickup-countdown]').forEach((countdown) => {
            const deadline = Date.parse(countdown.dataset.deadline);
            const seconds = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
            const minutes = Math.floor(seconds / 60);
            countdown.textContent = seconds > 0
                ? `Pickup window ends in ${minutes} minute${minutes === 1 ? '' : 's'}`
                : 'Pickup window expired · contact MISO staff';
        });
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

    let inspectionAvailabilityReloadScheduled = false;
    function updateInspectionCountdowns() {
        document.querySelectorAll('[data-inspection-countdown]').forEach((countdown) => {
            const deadline = Date.parse(countdown.dataset.deadline);
            if (!Number.isFinite(deadline)) {
                countdown.textContent = 'Inspection availability will refresh shortly';
                return;
            }

            const remainingSeconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            const minutes = Math.floor(remainingSeconds / 60);
            const seconds = remainingSeconds % 60;
            const quantity = Number.parseInt(countdown.dataset.quantity, 10);
            const unitLabel = quantity === 1 ? 'unit' : 'units';
            countdown.textContent = remainingSeconds > 0
                ? `Inspection · ${quantity} returned ${unitLabel} temporarily unavailable · ${minutes}:${String(seconds).padStart(2, '0')} remaining`
                : 'Inspection complete · refreshing availability';

            if (remainingSeconds === 0 && !inspectionAvailabilityReloadScheduled) {
                inspectionAvailabilityReloadScheduled = true;
                window.setTimeout(() => window.location.reload(), 500);
            }
        });
    }

    updateEquipmentCountdowns();
    window.setInterval(updateEquipmentCountdowns, 30 * 1000);
    updateInspectionCountdowns();
    window.setInterval(updateInspectionCountdowns, 1000);

    const initialListModal = new URLSearchParams(window.location.search).get('modal');
    if (initialListModal) {
        openListModal(listModals.find((candidate) => candidate.dataset.equipmentListModal === initialListModal));
    }

    if (!modal || !form) {
        return;
    }

    const equipmentTitle = modal.querySelector('[data-request-equipment-title]');
    const modalTitle = modal.querySelector('[data-request-modal-title]');
    const equipmentIdInput = form.querySelector('[data-request-equipment-id]');
    const quantityInput = form.elements.quantity;
    const requestTypeSelect = form.elements.request_type;
    const neededDate = form.elements.needed_on;
    const startTime = form.elements.start_time;
    const endTime = form.elements.end_time;
    const returnDate = form.elements.expected_return_on;
    const returnTime = form.elements.expected_return_time;
    const neededDateField = form.querySelector('[data-request-date-field]');
    const startTimeLabel = form.querySelector('[data-request-start-label]');
    const endTimeField = form.querySelector('[data-request-end-field]');
    let previousFocus = null;

    function formatDate(date) {
        return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    }

    function formatTime(date) {
        return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    }

    function configureRequestFields(preserveValues) {
        const isReserve = requestTypeSelect.value === 'reserve';
        const today = new Date();
        const todayValue = formatDate(today);
        const tomorrow = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1);

        neededDateField.hidden = !isReserve;
        neededDate.required = isReserve;
        startTimeLabel.textContent = isReserve ? 'Time needed (from)' : 'Time needed';
        endTimeField.hidden = !isReserve;
        endTime.required = isReserve;

        if (isReserve) {
            neededDate.min = formatDate(tomorrow);
            if (!preserveValues || !neededDate.value || neededDate.value <= todayValue) {
                neededDate.value = formatDate(tomorrow);
            }
            if (!preserveValues || !startTime.value) {
                startTime.value = '09:00';
            }
            if (!preserveValues || !endTime.value) {
                endTime.value = '10:00';
            }
            returnDate.min = neededDate.value;
            if (!preserveValues || !returnDate.value || returnDate.value < neededDate.value) {
                returnDate.value = neededDate.value;
            }
            if (!preserveValues || !returnTime.value) {
                returnTime.value = '11:00';
            }
            const reserveReturnMax = new Date(tomorrow);
            reserveReturnMax.setDate(reserveReturnMax.getDate() + 3);
            returnDate.max = formatDate(reserveReturnMax);
        } else {
            neededDate.value = todayValue;
            if (!preserveValues || !startTime.value) {
                startTime.value = formatTime(today);
            }
            endTime.value = '';
            returnDate.min = todayValue;
            if (!preserveValues || !returnDate.value || returnDate.value < todayValue) {
                returnDate.value = todayValue;
            }
            if (!preserveValues || !returnTime.value) {
                const defaultReturn = new Date(today.getTime() + 2 * 60 * 60 * 1000);
                returnDate.value = formatDate(defaultReturn);
                returnTime.value = formatTime(defaultReturn);
            }
            const borrowReturnMax = new Date(today);
            borrowReturnMax.setDate(borrowReturnMax.getDate() + 3);
            returnDate.max = formatDate(borrowReturnMax);
        }
    }

    function openRequest(button, preserveValues = false) {
        if (button.dataset.overdueBlocked === 'true') {
            if (overdueBlockToast) {
                overdueBlockToast.hidden = false;
                overdueBlockToast.classList.add('is-visible');
                window.clearTimeout(overdueBlockToast.dismissTimeout);
                overdueBlockToast.dismissTimeout = window.setTimeout(() => {
                    overdueBlockToast.classList.remove('is-visible');
                    window.setTimeout(() => {
                        overdueBlockToast.hidden = true;
                    }, 180);
                }, 6000);
            }
            return;
        }
        previousFocus = document.activeElement;
        form.action = button.dataset.requestUrl;
        requestTypeSelect.value = button.dataset.requestType || requestTypeSelect.value;
        quantityInput.max = button.dataset.maxQuantity || '';
        quantityInput.value = Math.min(Number(quantityInput.value || 1), Number(quantityInput.max || 1));
        configureRequestFields(preserveValues);
        modalTitle.textContent = requestTypeSelect.value === 'reserve' ? 'Reserve Equipment' : 'Borrow Equipment';
        equipmentTitle.textContent = button.dataset.equipmentName;
        equipmentIdInput.value = button.dataset.equipmentId;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        form.querySelector('select, input, textarea')?.focus();
    }

    function closeRequest() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    document.querySelectorAll('[data-request-open]').forEach((button) => {
        button.addEventListener('click', () => openRequest(button));
    });
    overdueBlockToast?.querySelector('[data-equipment-overdue-toast-close]')?.addEventListener('click', () => {
        window.clearTimeout(overdueBlockToast.dismissTimeout);
        overdueBlockToast.classList.remove('is-visible');
        window.setTimeout(() => {
            overdueBlockToast.hidden = true;
        }, 180);
    });
    modal.querySelectorAll('[data-equipment-request-close]').forEach((button) => {
        button.addEventListener('click', closeRequest);
    });

    neededDate.addEventListener('change', () => {
        returnDate.min = neededDate.value || neededDate.min;
        if (returnDate.value && returnDate.value < returnDate.min) {
            returnDate.value = returnDate.min;
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activeListModal) {
            closeListModal(activeListModal);
        }
        if (event.key === 'Escape' && activePickupReminder) {
            closePickupReminder(activePickupReminder);
        }
        if (event.key === 'Escape' && returnModal && !returnModal.hidden) {
            closeReturnModal();
        }
        if (event.key === 'Escape' && !modal.hidden) {
            closeRequest();
        }
    });

    if (document.querySelector('[data-equipment-request-errors]')) {
        const requestButton = document.querySelector(`[data-equipment-id="${equipmentIdInput.value}"]`)
            || document.querySelector('[data-request-open]');
        if (requestButton) {
            const matchingButton = [...document.querySelectorAll('[data-request-open]')]
                .find((button) => button.dataset.equipmentId === equipmentIdInput.value
                    && button.dataset.requestType === requestTypeSelect.value) || requestButton;
            openRequest(matchingButton, true);
        }
    }
})();
