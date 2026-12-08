(() => {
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

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        [descriptionModal, documentModal, rejectionModal].forEach((activeModal) => {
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
            cell.colSpan = 9;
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
                cell.textContent = item[key] || '—';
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
    modal.querySelector('[data-report-export]').addEventListener('click', () => {
        const query = new URLSearchParams(new FormData(form));
        window.location.assign(`${exportUrl}?${query}`);
    });
    modal.querySelector('[data-report-print]').addEventListener('click', () => window.print());
})();
