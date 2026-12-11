(() => {
    const queueButtons = document.querySelectorAll('[data-staff-event-queue-switch]');
    const queuePanels = document.querySelectorAll('[data-staff-event-queue-panel]');
    queueButtons.forEach((button) => {
        button.addEventListener('click', () => {
            queueButtons.forEach((candidate) => {
                const selected = candidate === button;
                candidate.classList.toggle('is-active', selected);
                candidate.setAttribute('aria-selected', String(selected));
            });
            queuePanels.forEach((panel) => {
                const selected = panel.dataset.staffEventQueuePanel === button.dataset.staffEventQueueSwitch;
                panel.hidden = !selected;
                panel.classList.toggle('is-active', selected);
                panel.classList.toggle('is-entering', selected);
            });
        });
    });
    const initialQueue = document.querySelector('.staff-event-queue-switcher')?.dataset.initialQueue;
    if (initialQueue === 'approved') {
        [...queueButtons].find((button) => button.dataset.staffEventQueueSwitch === initialQueue)?.click();
    }

    const historyModal = document.querySelector('[data-staff-event-history-modal]');
    const historyButton = document.querySelector('[data-staff-event-history-open]');
    if (historyModal && historyButton) {
        const historyForm = historyModal.querySelector('[data-staff-event-history-filters]');
        const historyRecords = historyModal.querySelector('[data-staff-event-history-records]');
        const historyPagination = historyModal.querySelector('[data-staff-event-history-pagination]');
        const historyError = historyModal.querySelector('[data-staff-event-history-error]');
        let historyRequest = null;

        const closeHistory = () => {
            historyModal.classList.remove('is-open');
            historyModal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('management-modal-open');
            window.setTimeout(() => {
                historyModal.hidden = true;
                historyRequest?.abort();
            }, 180);
        };
        const renderHistoryRows = (items) => {
            historyRecords.replaceChildren();
            if (items.length === 0) {
                const row = document.createElement('tr');
                const cell = document.createElement('td');
                cell.colSpan = 6;
                cell.textContent = 'No completed events match this search.';
                row.append(cell);
                historyRecords.append(row);
                return;
            }
            items.forEach((item) => {
                const row = document.createElement('tr');
                [
                    item.reference,
                    item.title,
                    item.department,
                    item.category,
                    `${item.starts_at} – ${item.ends_at}`,
                    item.venue,
                ].forEach((value) => {
                    const cell = document.createElement('td');
                    cell.textContent = value || '—';
                    row.append(cell);
                });
                historyRecords.append(row);
            });
        };
        const loadHistory = async (page = 1) => {
            historyRequest?.abort();
            historyRequest = new AbortController();
            historyError.classList.remove('has-error');
            historyError.textContent = 'Loading completed events…';
            const params = new URLSearchParams(new FormData(historyForm));
            params.set('page', String(page));
            try {
                const response = await fetch(`${historyModal.dataset.historyUrl}?${params.toString()}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: historyRequest.signal,
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload.message || 'Completed events could not be loaded.');
                }
                renderHistoryRows(payload.data);
                historyPagination.replaceChildren();
                for (let currentPage = 1; currentPage <= payload.last_page; currentPage += 1) {
                    const pageButton = document.createElement('button');
                    pageButton.type = 'button';
                    pageButton.textContent = String(currentPage);
                    pageButton.disabled = currentPage === payload.current_page;
                    pageButton.addEventListener('click', () => loadHistory(currentPage));
                    historyPagination.append(pageButton);
                }
                historyError.textContent = `${payload.total} completed event${payload.total === 1 ? '' : 's'}`;
            } catch (reason) {
                if (reason.name !== 'AbortError') {
                    historyError.classList.add('has-error');
                    historyError.textContent = reason.message || 'Completed events could not be loaded.';
                }
            }
        };
        historyButton.addEventListener('click', () => {
            historyModal.hidden = false;
            historyModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('management-modal-open');
            requestAnimationFrame(() => historyModal.classList.add('is-open'));
            loadHistory();
        });
        historyModal.querySelectorAll('[data-staff-event-history-close]').forEach((button) => button.addEventListener('click', closeHistory));
        historyModal.addEventListener('click', (event) => {
            if (event.target === historyModal) {
                closeHistory();
            }
        });
        historyForm.addEventListener('submit', (event) => {
            event.preventDefault();
            loadHistory();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !historyModal.hidden) {
                closeHistory();
            }
        });
    }

    const notifyModal = document.querySelector('[data-staff-event-notify-modal]');
    const notifyForm = notifyModal?.querySelector('[data-staff-event-notify-form]');
    const notifyCopy = notifyModal?.querySelector('[data-staff-event-notify-copy]');
    const closeNotify = () => {
        if (!notifyModal) {
            return;
        }
        notifyModal.classList.remove('is-open');
        notifyModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            notifyModal.hidden = true;
        }, 180);
    };
    document.querySelectorAll('[data-staff-event-notify-open]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!notifyModal || !notifyForm || !notifyCopy) {
                return;
            }
            notifyForm.action = button.dataset.notifyAction;
            notifyCopy.textContent = `Send an announcement for “${button.dataset.eventName}” to all active department users?`;
            notifyModal.hidden = false;
            notifyModal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('management-modal-open');
            requestAnimationFrame(() => notifyModal.classList.add('is-open'));
            notifyForm.querySelector('button[type="submit"]')?.focus();
        });
    });
    notifyModal?.querySelectorAll('[data-staff-event-notify-close]').forEach((button) => button.addEventListener('click', closeNotify));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && notifyModal && !notifyModal.hidden) {
            closeNotify();
        }
    });

    function wireModal(modal, closeSelector, onClose = () => {}) {
        if (!modal) {
            return;
        }

        const close = () => {
            modal.hidden = true;
            onClose();
        };
        modal.querySelectorAll(closeSelector).forEach((button) => button.addEventListener('click', close));
        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                close();
            }
        });

        return {
            close,
            open: () => {
                modal.hidden = false;
            },
        };
    }

    const descriptionModal = document.querySelector('[data-description-modal]');
    const descriptionDialog = wireModal(descriptionModal, '[data-description-close]');
    const descriptionTitle = descriptionModal?.querySelector('[data-description-title]');
    const descriptionContent = descriptionModal?.querySelector('[data-description-content]');
    document.querySelectorAll('[data-description-open]').forEach((button) => {
        button.addEventListener('click', () => {
            descriptionTitle.textContent = `${button.dataset.eventName} — Description`;
            descriptionContent.textContent = button.dataset.eventDescription || 'No description was provided.';
            descriptionDialog.open();
        });
    });

    const documentModal = document.querySelector('[data-document-modal]');
    const documentFrame = documentModal?.querySelector('[data-document-frame]');
    const documentTitle = documentModal?.querySelector('[data-document-title]');
    const documentDownload = documentModal?.querySelector('[data-document-download]');
    const documentDialog = wireModal(documentModal, '[data-document-close]', () => {
        documentFrame.src = 'about:blank';
    });
    document.querySelectorAll('[data-document-open]').forEach((button) => {
        button.addEventListener('click', () => {
            documentTitle.textContent = button.dataset.documentName || 'Supporting Document';
            documentFrame.src = button.dataset.previewUrl;
            documentDownload.href = button.dataset.downloadUrl;
            documentDialog.open();
        });
    });

    const rejectionModal = document.querySelector('[data-rejection-modal]');
    const rejectionForm = rejectionModal?.querySelector('[data-rejection-form]');
    const rejectionRequestId = rejectionForm?.querySelector('[data-rejection-request-id]');
    const rejectionTitle = rejectionModal?.querySelector('[data-rejection-title]');
    const rejectionReason = rejectionForm?.querySelector('[data-rejection-reason]');
    const otherReason = rejectionForm?.querySelector('[data-other-reason]');
    const otherReasonLabel = rejectionForm?.querySelector('[data-other-reason-label]');
    const rejectionDialog = wireModal(rejectionModal, '[data-rejection-close]');
    const updateOtherReason = () => {
        const isOther = rejectionReason.value === 'Other';
        otherReasonLabel.hidden = !isOther;
        otherReason.required = isOther;
        if (!isOther) {
            otherReason.value = '';
        }
    };
    rejectionReason?.addEventListener('change', updateOtherReason);
    if (rejectionReason) {
        updateOtherReason();
    }
    document.querySelectorAll('[data-reject-open]').forEach((button) => {
        button.addEventListener('click', () => {
            rejectionForm.action = button.dataset.rejectUrl;
            rejectionRequestId.value = button.dataset.requestId;
            rejectionTitle.textContent = `Reject ${button.dataset.eventId}`;
            rejectionForm.reset();
            rejectionRequestId.value = button.dataset.requestId;
            rejectionReason.value = '';
            otherReason.value = '';
            rejectionForm.querySelector('[name="remarks"]').value = '';
            updateOtherReason();
            rejectionDialog.open();
        });
    });
    if (rejectionModal && !rejectionModal.hidden) {
        rejectionDialog.open();
        updateOtherReason();
    }

    const approvalModal = document.querySelector('[data-approval-modal]');
    const approvalForm = approvalModal?.querySelector('[data-approval-form]');
    const approvalName = approvalModal?.querySelector('[data-approval-event-name]');
    const approvalId = approvalModal?.querySelector('[data-approval-event-id]');
    const approvalDialog = wireModal(approvalModal, '[data-approval-close]');
    document.querySelectorAll('[data-approval-open]').forEach((button) => {
        button.addEventListener('click', (event) => {
            event.preventDefault();
            approvalForm.action = button.dataset.approvalUrl;
            approvalName.textContent = button.dataset.eventName || 'this event';
            approvalId.textContent = button.dataset.eventId || '';
            approvalDialog.open();
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        [descriptionModal, documentModal, rejectionModal, approvalModal].forEach((activeModal) => {
            if (activeModal && !activeModal.hidden) {
                activeModal.hidden = true;
                if (activeModal === documentModal) {
                    documentFrame.src = 'about:blank';
                }
            }
        });
    });

    const reportButton = document.querySelector('[data-report-open]');
    const modal = document.querySelector('[data-report-modal]');
    if (!reportButton || !modal) {
        return;
    }

    const form = modal.querySelector('[data-report-filters]');
    const tbody = modal.querySelector('[data-report-records]');
    const error = modal.querySelector('[data-report-error]');
    const reportUrl = reportButton.dataset.reportUrl;
    const exportUrl = reportButton.dataset.exportUrl;
    const reportColumns = [
        ['requester_id', 'Requester ID'],
        ['requester_name', 'Requester Name'],
        ['requester_role', 'Role'],
        ['processor', 'MISO Staff Details'],
        ['event_type', 'Event Type'],
        ['event_name', 'Event'],
        ['status', 'Status'],
        ['event_date', 'Event Date'],
        ['time_in', 'Time In'],
        ['time_out', 'Time Out'],
    ];

    function renderRows(items) {
        tbody.replaceChildren();
        if (items.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 10;
            cell.textContent = 'No decisions match these filters.';
            row.append(cell);
            tbody.append(row);
            return;
        }

        for (const item of items) {
            const row = document.createElement('tr');
            for (const [key, label] of reportColumns) {
                const cell = document.createElement('td');
                cell.dataset.label = label;
                if (key === 'status') {
                    const badge = document.createElement('span');
                    badge.className = `badge ${item[key]?.toLowerCase() === 'approved' ? 'approved' : 'rejected'}`;
                    badge.textContent = item[key] || 'Unknown';
                    cell.append(badge);
                } else if (key === 'processor') {
                    const name = document.createElement('strong');
                    name.textContent = item.processor_name || 'Unknown';
                    const id = document.createElement('small');
                    id.className = 'event-report-staff-id';
                    id.textContent = `ID: ${item.processor_id || '—'}`;
                    cell.append(name, id);
                } else {
                    cell.textContent = item[key] || '—';
                }
                row.append(cell);
            }
            tbody.append(row);
        }
    }

    async function loadReport() {
        error.textContent = '';
        const query = new URLSearchParams(new FormData(form));
        try {
            const response = await fetch(`${reportUrl}?${query}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message || 'The report could not be loaded. Check the date range.');
            }
            modal.querySelector('[data-report-approved]').textContent = payload.counts.approved;
            modal.querySelector('[data-report-rejected]').textContent = payload.counts.rejected;
            window.EventReportCharts.update(modal, payload.analytics);
            renderRows(payload.records || []);
        } catch (reason) {
            error.textContent = reason.message || 'The report could not be loaded.';
        }
    }

    reportButton.addEventListener('click', () => {
        modal.hidden = false;
        loadReport();
    });
    modal.querySelector('[data-report-close]').addEventListener('click', () => {
        modal.hidden = true;
    });
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            modal.hidden = true;
        }
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        loadReport();
    });
    const chartToggle = modal.querySelector('[data-report-charts-toggle]');
    const charts = modal.querySelector('[data-report-charts]');
    chartToggle.addEventListener('click', () => {
        charts.hidden = !charts.hidden;
        chartToggle.setAttribute('aria-expanded', String(!charts.hidden));
        chartToggle.setAttribute('aria-label', charts.hidden ? 'Show report graphs' : 'Hide report graphs');
    });
    modal.querySelector('[data-report-export]').addEventListener('click', () => {
        const query = new URLSearchParams(new FormData(form));
        window.location.assign(`${exportUrl}?${query}`);
    });
    modal.querySelector('[data-report-print]').addEventListener('click', () => window.print());
})();
