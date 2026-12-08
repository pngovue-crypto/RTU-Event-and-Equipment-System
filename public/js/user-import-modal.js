(() => {
    const modal = document.querySelector('[data-import-modal]');
    const form = document.querySelector('[data-roster-import-form]');

    if (!modal || !form) {
        return;
    }

    const dropzone = form.querySelector('[data-roster-dropzone]');
    const fileInput = form.querySelector('[data-roster-file]');
    const fileName = form.querySelector('[data-roster-file-name]');
    const modeSelect = form.querySelector('[name="mode"]');
    const progress = form.querySelector('[data-roster-progress]');
    const progressText = form.querySelector('[data-roster-progress-text]');
    const sheetsContainer = form.querySelector('[data-roster-sheets]');
    const validationPanel = form.querySelector('[data-roster-validation]');
    const summaryContainer = form.querySelector('[data-roster-summary]');
    const resultsContainer = form.querySelector('[data-roster-results]');
    const errorPanel = form.querySelector('[data-import-error]');
    const scanButton = form.querySelector('[data-preview-roster]');
    const validateButton = form.querySelector('[data-validate-roster]');
    const confirmButton = form.querySelector('[data-confirm-roster]');
    const toast = document.querySelector('[data-import-toast]');
    const replaceModal = document.querySelector('[data-replace-import-modal]');
    const replaceContinueButton = replaceModal?.querySelector('[data-replace-import-confirm]');
    const target = form.dataset.importTarget;
    let previousFocus = null;
    let isBusy = false;
    let replacementConfirmed = false;

    function showFile(file) {
        fileName.textContent = file
            ? `${file.name} · ${(file.size / (1024 * 1024)).toFixed(2)} MB`
            : 'No file selected';
    }

    function setBusy(busy, message) {
        isBusy = busy;
        progress.hidden = !busy;
        progressText.textContent = message || 'Checking the workbook with the server…';
        for (const button of [scanButton, validateButton, confirmButton]) {
            button.disabled = busy || (button === confirmButton && !validationPanel.dataset.hasValidRows);
            button.querySelector('.button-spinner').hidden = !busy;
        }
        form.setAttribute('aria-busy', String(busy));
    }

    function invalidateValidation() {
        validationPanel.hidden = true;
        delete validationPanel.dataset.hasValidRows;
        confirmButton.hidden = true;
        confirmButton.disabled = true;
        scanButton.hidden = !sheetsContainer.hidden;
        validateButton.hidden = sheetsContainer.hidden;
    }

    modeSelect.addEventListener('change', () => {
        replacementConfirmed = false;
        form.querySelector('[data-replace-confirmed]').value = '';
        if (sheetsContainer.hidden) {
            return;
        }

        sheetsContainer.replaceChildren();
        sheetsContainer.hidden = true;
        invalidateValidation();
    });

    function openModal() {
        previousFocus = document.activeElement;
        errorPanel.hidden = true;
        errorPanel.textContent = '';
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        fileInput.focus();
    }

    function closeModal() {
        if (isBusy) {
            return;
        }
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            form.reset();
            replacementConfirmed = false;
            form.querySelector('[data-replace-confirmed]').value = '';
            showFile(null);
            sheetsContainer.replaceChildren();
            sheetsContainer.hidden = true;
            invalidateValidation();
            previousFocus?.focus();
        }, 180);
    }

    function showError(message) {
        errorPanel.textContent = message;
        errorPanel.hidden = false;
    }

    async function send(url, includeFile) {
        const data = new FormData(form);
        if (!includeFile) {
            data.delete('file');
        }
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: data,
        });
        const payload = await response.json();

        if (!response.ok) {
            const messages = Object.values(payload.errors || {}).flat();
            throw new Error(messages.join(' ') || payload.message || 'The import request failed.');
        }

        return payload;
    }

    function appendText(parent, tagName, text, className) {
        const element = document.createElement(tagName);
        element.textContent = text ?? '';
        if (className) {
            element.className = className;
        }
        parent.append(element);
        return element;
    }

    function renderSheets(sheets) {
        sheetsContainer.replaceChildren();
        let sheetFilter = null;

        if (target === 'department' && sheets.length > 1) {
            const filterLabel = document.createElement('label');
            filterLabel.className = 'import-mode-field roster-sheet-filter';
            appendText(filterLabel, 'span', 'Show department role');
            sheetFilter = document.createElement('select');
            sheetFilter.className = 'import-mode-select';
            sheetFilter.setAttribute('aria-label', 'Choose department role to preview');
            for (const [index, sheet] of sheets.entries()) {
                const option = document.createElement('option');
                option.value = String(index);
                option.textContent = sheet.name;
                sheetFilter.append(option);
            }
            filterLabel.append(sheetFilter);
            sheetsContainer.append(filterLabel);
        }

        const sections = sheets.map((sheet, index) => {
            const section = document.createElement('section');
            section.className = 'roster-sheet panel';
            section.hidden = index !== 0;
            const header = document.createElement('div');
            header.className = 'panel-header roster-sheet-header';
            appendText(header, 'h3', sheet.name);
            appendText(header, 'span', `${sheet.total_rows} rows`, 'badge');
            section.append(header);

            const tableWrap = document.createElement('div');
            tableWrap.className = 'roster-preview-table-wrap';
            const table = document.createElement('table');
            table.className = 'data-table roster-preview-table';
            const thead = document.createElement('thead');
            const headerRow = document.createElement('tr');
            for (let index = 0; index < sheet.headers.length; index += 1) {
                const cell = document.createElement('th');
                appendText(cell, 'span', sheet.headers[index] || `Column ${index + 1}`);
                headerRow.append(cell);
            }
            thead.append(headerRow);
            table.append(thead);

            const tbody = document.createElement('tbody');
            for (const row of sheet.rows) {
                const tr = document.createElement('tr');
                for (let index = 0; index < sheet.headers.length; index += 1) {
                    appendText(tr, 'td', row.values[index] ?? '');
                }
                tbody.append(tr);
            }
            table.append(tbody);
            tableWrap.append(table);
            section.append(tableWrap);
            sheetsContainer.append(section);
            return section;
        });

        sheetFilter?.addEventListener('change', () => {
            for (const [index, section] of sections.entries()) {
                section.hidden = index !== Number(sheetFilter.value);
            }
        });

        sheetsContainer.hidden = false;
        validateButton.hidden = false;
        scanButton.hidden = true;
        invalidateValidation();
    }

    function renderValidation(payload) {
        const summary = payload.summary;
        summaryContainer.replaceChildren();
        const summaryCards = [
            ['Valid', summary.valid, 'valid'],
            ['Invalid', summary.invalid, 'invalid'],
            ['Duplicate', summary.duplicate, 'duplicate'],
            ['Skipped', summary.skipped, 'skipped'],
        ];
        if (modeSelect.value === 'replace' && summary.replace > 0) {
            summaryCards.push(['Existing to replace', summary.replace, 'duplicate']);
        }
        for (const [label, value, kind] of summaryCards) {
            const card = document.createElement('div');
            card.className = `roster-summary-card roster-summary-${kind}`;
            appendText(card, 'span', label);
            appendText(card, 'strong', String(value));
            summaryContainer.append(card);
        }

        resultsContainer.replaceChildren();
        const table = document.createElement('table');
        table.className = 'data-table roster-results-table';
        const head = document.createElement('thead');
        const headRow = document.createElement('tr');
        for (const label of ['Sheet', 'Row', target === 'staff' ? 'Staff ID' : 'Dep ID', 'Result']) {
            appendText(headRow, 'th', label);
        }
        head.append(headRow);
        table.append(head);
        const body = document.createElement('tbody');
        for (const row of payload.rows.slice(0, 20)) {
            const tr = document.createElement('tr');
            appendText(tr, 'td', row.sheet_name);
            appendText(tr, 'td', String(row.row_number));
            appendText(tr, 'td', row.account_id || '—');
            const resultCell = document.createElement('td');
            appendText(resultCell, 'strong', row.status);
            if (row.errors.length) {
                appendText(resultCell, 'small', row.errors.join('; '));
            }
            tr.append(resultCell);
            body.append(tr);
        }
        table.append(body);
        resultsContainer.append(table);
        if (summary.valid === 0) {
            appendText(resultsContainer, 'p', 'No rows are ready to import. Choose an import mode that includes the existing IDs or resolve the validation conflicts above.', 'roster-results-note');
        }
        if (payload.rows.length > 20) {
            appendText(resultsContainer, 'p', `Showing the first 20 of ${payload.rows.length} scanned rows.`, 'roster-results-note');
        }

        validationPanel.hidden = false;
        validateButton.hidden = true;
        confirmButton.hidden = false;
        validationPanel.dataset.hasValidRows = summary.valid > 0 ? 'true' : '';
        validationPanel.dataset.replaceCount = String(summary.replace || 0);
        confirmButton.disabled = summary.valid < 1;
    }

    function showToast(message) {
        toast.textContent = message;
        toast.hidden = false;
        toast.classList.add('is-visible');
        window.setTimeout(() => {
            toast.classList.remove('is-visible');
            toast.hidden = true;
        }, 5000);
    }

    function openReplaceWarning() {
        replaceModal.hidden = false;
        replaceModal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => replaceModal.classList.add('is-open'));
        replaceContinueButton?.focus();
    }

    function closeReplaceWarning() {
        replaceModal.classList.remove('is-open');
        replaceModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            replaceModal.hidden = true;
        }, 180);
    }

    for (const button of replaceModal?.querySelectorAll('[data-replace-import-cancel]') ?? []) {
        button.addEventListener('click', closeReplaceWarning);
    }
    replaceContinueButton?.addEventListener('click', () => {
        replacementConfirmed = true;
        form.querySelector('[data-replace-confirmed]').value = '1';
        closeReplaceWarning();
        confirmButton.click();
    });

    for (const button of document.querySelectorAll('[data-open-import-modal]')) {
        button.addEventListener('click', openModal);
    }
    for (const button of modal.querySelectorAll('[data-import-close]')) {
        button.addEventListener('click', closeModal);
    }
    fileInput.addEventListener('change', () => {
        replacementConfirmed = false;
        form.querySelector('[data-replace-confirmed]').value = '';
        showFile(fileInput.files[0]);
        sheetsContainer.replaceChildren();
        sheetsContainer.hidden = true;
        invalidateValidation();
    });

    dropzone.addEventListener('dragover', (event) => {
        event.preventDefault();
        dropzone.classList.add('is-dragging');
    });
    dropzone.addEventListener('dragleave', (event) => {
        if (!dropzone.contains(event.relatedTarget)) {
            dropzone.classList.remove('is-dragging');
        }
    });
    dropzone.addEventListener('drop', (event) => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
        const [file] = event.dataTransfer.files;
        if (!file) {
            return;
        }
        const transfer = new DataTransfer();
        transfer.items.add(file);
        fileInput.files = transfer.files;
        fileInput.dispatchEvent(new Event('change', { bubbles: true }));
    });

    sheetsContainer.addEventListener('change', invalidateValidation);

    scanButton.addEventListener('click', async () => {
        errorPanel.hidden = true;
        errorPanel.textContent = '';
        if (!fileInput.files.length) {
            fileInput.reportValidity();
            return;
        }
        sheetsContainer.replaceChildren();
        sheetsContainer.hidden = true;
        invalidateValidation();
        setBusy(true, 'Uploading workbook and waiting for server-side scanning…');
        try {
            const payload = await send(form.action, true);
            renderSheets(payload.sheets);
            validationPanel.hidden = true;
        } catch (error) {
            showError(error.message || 'The workbook could not be scanned.');
        } finally {
            setBusy(false);
        }
    });

    validateButton.addEventListener('click', async () => {
        errorPanel.hidden = true;
        errorPanel.textContent = '';
        setBusy(true, 'Validating roster IDs, emails, roles, and duplicates…');
        try {
            const payload = await send(form.dataset.validationUrl, false);
            renderValidation(payload);
        } catch (error) {
            showError(error.message || 'The records could not be validated.');
        } finally {
            setBusy(false);
        }
    });

    confirmButton.addEventListener('click', async () => {
        errorPanel.hidden = true;
        errorPanel.textContent = '';
        if (!validationPanel.dataset.hasValidRows) {
            return;
        }
        if (modeSelect.value === 'replace'
            && !replacementConfirmed
            && Number(validationPanel.dataset.replaceCount || '0') > 0) {
            openReplaceWarning();
            return;
        }
        setBusy(true, 'Saving validated accounts and import history…');
        try {
            const payload = await send(form.dataset.confirmUrl, false);
            setBusy(false);
            closeModal();
            showToast(payload.message);
            window.setTimeout(() => window.location.reload(), 1200);
        } catch (error) {
            showError(error.message || 'The import could not be completed.');
        } finally {
            setBusy(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });
})();
