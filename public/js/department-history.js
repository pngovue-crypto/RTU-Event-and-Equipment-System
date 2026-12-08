(() => {
    const modal = document.querySelector('[data-history-modal]');
    if (!modal) {
        return;
    }

    const form = modal.querySelector('[data-history-filters]');
    const records = modal.querySelector('[data-history-records]');
    const header = modal.querySelector('[data-history-header]');
    const error = modal.querySelector('[data-history-error]');
    const openButton = document.querySelector('[data-history-open]');
    const requestType = form.elements.namedItem('type');
    const searchInput = form.elements.namedItem('q');
    const columns = {
        event: [
            { label: 'Event ID', key: 'event_id' },
            { label: 'Event Name', key: 'event_name' },
            { label: 'Event Type', key: 'event_type' },
            { label: 'Status', key: 'status' },
            { label: 'Date Requested', key: 'requested_at' },
            { label: 'Venue', key: 'venue' },
            { label: 'Event Schedule', key: 'event_schedule' },
            { label: 'Participants', key: 'expected_participants' },
            { label: 'Equipment Requirements', key: 'equipment_requirements' },
            { label: 'Additional Remarks', key: 'requester_remarks' },
        ],
        equipment: [
            { label: 'Request ID', key: 'request_id' },
            { label: 'Equipment', key: 'equipment' },
            { label: 'Status', key: 'status' },
            { label: 'Date Requested', key: 'requested_at' },
            { label: 'Needed On', key: 'needed_on' },
            { label: 'Quantity', key: 'quantity' },
            { label: 'Purpose', key: 'purpose' },
        ],
    };
    let previouslyFocusedElement = null;

    function renderRows(items, type) {
        const selectedColumns = columns[type] || columns.event;
        const headerRow = document.createElement('tr');
        for (const column of selectedColumns) {
            const cell = document.createElement('th');
            cell.scope = 'col';
            cell.textContent = column.label;
            headerRow.append(cell);
        }
        header.replaceChildren(headerRow);

        records.replaceChildren();
        if (items.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = selectedColumns.length;
            cell.textContent = `No matching ${type} requests were found.`;
            row.append(cell);
            records.append(row);
            return;
        }

        for (const item of items) {
            const row = document.createElement('tr');
            selectedColumns.forEach((column) => {
                const cell = document.createElement('td');
                cell.dataset.label = column.label;
                cell.textContent = item[column.key] ?? '—';
                row.append(cell);
            });
            records.append(row);
        }
    }

    async function loadHistory() {
        error.textContent = '';
        const query = new URLSearchParams(new FormData(form));
        try {
            const response = await fetch(`${modal.dataset.historyUrl}?${query}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message || 'History could not be loaded.');
            }
            renderRows(payload.records || [], payload.type || requestType.value);
        } catch (reason) {
            error.textContent = reason.message || 'History could not be loaded.';
        }
    }

    function updateSearchPlaceholder() {
        searchInput.placeholder = requestType.value === 'event'
            ? 'Search event ID, event name, or venue'
            : 'Search equipment name or purpose';
    }

    modal.dataset.historyUrl = openButton.dataset.historyUrl;
    updateSearchPlaceholder();
    openButton.addEventListener('click', () => {
        previouslyFocusedElement = document.activeElement;
        modal.hidden = false;
        document.body.classList.add('event-modal-open');
        modal.querySelector('[data-history-close]').focus();
        loadHistory();
    });
    function closeModal() {
        modal.hidden = true;
        document.body.classList.remove('event-modal-open');
        previouslyFocusedElement?.focus();
    }

    modal.querySelector('[data-history-close]').addEventListener('click', closeModal);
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
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        loadHistory();
    });
    requestType.addEventListener('change', () => {
        updateSearchPlaceholder();
        loadHistory();
    });
})();
