(() => {
    const modal = document.querySelector('[data-equipment-modal]');
    const form = document.querySelector('[data-equipment-form]');
    const preview = modal?.querySelector('[data-equipment-preview]');
    const previewImage = modal?.querySelector('[data-equipment-preview-image]');
    const imageInput = modal?.querySelector('[data-equipment-image]');
    const imageTools = modal?.querySelector('[data-equipment-image-tools]');
    const scanButton = modal?.querySelector('[data-equipment-image-scan]');
    const restoreButton = modal?.querySelector('[data-equipment-image-restore]');
    const scanOverlay = modal?.querySelector('[data-image-scan-overlay]');
    const scanStatus = modal?.querySelector('[data-image-scan-status]');
    const categorySelect = modal?.querySelector('[data-equipment-category]');
    const otherCategoryField = modal?.querySelector('[data-other-category-field]');
    const otherCategoryInput = modal?.querySelector('[data-other-category]');
    const editModal = document.querySelector('[data-equipment-edit-modal]');
    const editForm = editModal?.querySelector('[data-equipment-edit-form]');
    const editImage = editForm?.querySelector('[data-edit-image]');
    const editImagePreviewWrap = editForm?.querySelector('[data-edit-image-preview-wrap]');
    const editImagePreview = editForm?.querySelector('[data-edit-image-preview]');
    const voidModal = document.querySelector('[data-void-modal]');
    const voidForm = document.querySelector('[data-void-form]');
    const voidName = document.querySelector('[data-void-equipment-name]');
    const voidedModal = document.querySelector('[data-voided-modal]');
    const categoriesModal = document.querySelector('[data-categories-modal]');
    const conditionReportsModal = document.querySelector('[data-condition-reports-modal]');
    const conditionReportModal = document.querySelector('[data-equipment-condition-report-modal]');
    const conditionReportForm = conditionReportModal?.querySelector('[data-equipment-condition-report-form]');
    const conditionReportEquipmentName = conditionReportModal?.querySelector('[data-condition-report-equipment-name]');
    const returnRequestsModal = document.querySelector('[data-equipment-return-requests-modal]');
    const returnRequestsFilter = document.querySelector('[data-equipment-return-request-filters]');
    const returnRequestsList = document.querySelector('[data-equipment-return-requests-list]');
    const returnRequestsPagination = document.querySelector('[data-equipment-return-requests-pagination]');
    const equipmentPenaltyModal = document.querySelector('[data-equipment-penalty-modal]');
    const equipmentPenaltyForm = equipmentPenaltyModal?.querySelector('[data-equipment-penalty-form]');
    const equipmentPenaltyDetails = equipmentPenaltyModal?.querySelector('[data-equipment-penalty-details]');
    const suspensionDaysSelect = equipmentPenaltyForm?.elements.suspension_days;
    const suspensionUntilInput = equipmentPenaltyForm?.elements.suspension_until;
    let previousFocus = null;
    let previewUrl = null;
    let editPreviewUrl = null;
    let originalFile = null;

    function openModal(target) {
        if (!target) {
            return;
        }

        previousFocus = document.activeElement;
        target.hidden = false;
        target.setAttribute('aria-hidden', 'false');
        document.body.classList.add('management-modal-open');
        requestAnimationFrame(() => target.classList.add('is-open'));
        target.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus();
    }

    function closeModal(target) {
        if (!target) {
            return;
        }

        target.classList.remove('is-open');
        target.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('management-modal-open');
        window.setTimeout(() => {
            target.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    function showPreview(file) {
        if (!preview || !previewImage || !imageTools) {
            return;
        }
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
        if (!file) {
            imageTools.hidden = true;
            previewImage.removeAttribute('src');
            return;
        }

        previewUrl = URL.createObjectURL(file);
        previewImage.src = previewUrl;
        imageTools.hidden = false;
        if (restoreButton) {
            restoreButton.hidden = true;
        }
        if (scanStatus) {
            scanStatus.textContent = 'Local approximate cleanup works best with a plain background. Review the image before saving.';
        }
    }

    function setSelectedFile(file) {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        imageInput.files = transfer.files;
    }

    function loadImage(file) {
        return new Promise((resolve, reject) => {
            const image = new Image();
            const objectUrl = URL.createObjectURL(file);
            image.onload = () => {
                URL.revokeObjectURL(objectUrl);
                resolve(image);
            };
            image.onerror = () => {
                URL.revokeObjectURL(objectUrl);
                reject(new Error('The selected image could not be read.'));
            };
            image.src = objectUrl;
        });
    }

    function createTransparentImage(canvas) {
        return new Promise((resolve, reject) => {
            canvas.toBlob((blob) => {
                if (!blob) {
                    reject(new Error('The cleaned image could not be created.'));
                    return;
                }
                resolve(blob);
            }, 'image/webp', 0.92);
        });
    }

    async function removePlainBackground(file) {
        const image = await loadImage(file);
        const scale = Math.min(1, 2000 / Math.max(image.naturalWidth, image.naturalHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
        const context = canvas.getContext('2d', { willReadFrequently: true });
        if (!context) {
            throw new Error('Image scanning is not supported by this browser.');
        }

        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        const imageData = context.getImageData(0, 0, canvas.width, canvas.height);
        const { data } = imageData;
        const pixelCount = canvas.width * canvas.height;
        const visited = new Uint8Array(pixelCount);
        const queue = new Int32Array(pixelCount);
        let queueLength = 0;
        let removedPixels = 0;
        let red = 0;
        let green = 0;
        let blue = 0;
        let sampleCount = 0;

        for (const [x, y] of [[0, 0], [canvas.width - 1, 0], [0, canvas.height - 1], [canvas.width - 1, canvas.height - 1]]) {
            const offset = (y * canvas.width + x) * 4;
            red += data[offset];
            green += data[offset + 1];
            blue += data[offset + 2];
            sampleCount += 1;
        }

        red /= sampleCount;
        green /= sampleCount;
        blue /= sampleCount;

        const matchesBackground = (pixelIndex) => {
            const offset = pixelIndex * 4;
            const redDifference = data[offset] - red;
            const greenDifference = data[offset + 1] - green;
            const blueDifference = data[offset + 2] - blue;
            return data[offset + 3] > 0
                && (redDifference ** 2 + greenDifference ** 2 + blueDifference ** 2) <= 55 ** 2;
        };
        const addCandidate = (pixelIndex) => {
            if (visited[pixelIndex]) {
                return;
            }
            visited[pixelIndex] = 1;
            if (matchesBackground(pixelIndex)) {
                data[pixelIndex * 4 + 3] = 0;
                queue[queueLength] = pixelIndex;
                queueLength += 1;
                removedPixels += 1;
            }
        };

        for (let x = 0; x < canvas.width; x += 1) {
            addCandidate(x);
            addCandidate((canvas.height - 1) * canvas.width + x);
        }
        for (let y = 1; y < canvas.height - 1; y += 1) {
            addCandidate(y * canvas.width);
            addCandidate(y * canvas.width + canvas.width - 1);
        }

        let cursor = 0;
        while (cursor < queueLength) {
            const pixelIndex = queue[cursor];
            cursor += 1;
            const x = pixelIndex % canvas.width;
            const y = Math.floor(pixelIndex / canvas.width);
            if (x > 0) {
                addCandidate(pixelIndex - 1);
            }
            if (x < canvas.width - 1) {
                addCandidate(pixelIndex + 1);
            }
            if (y > 0) {
                addCandidate(pixelIndex - canvas.width);
            }
            if (y < canvas.height - 1) {
                addCandidate(pixelIndex + canvas.width);
            }
            if (cursor % 25000 === 0) {
                scanStatus.textContent = 'Scanning image edges…';
                await new Promise((resolve) => requestAnimationFrame(resolve));
            }
        }

        if (removedPixels < 20) {
            throw new Error('No plain background was found at the image edges. Use the original photo or try a simpler background.');
        }

        context.putImageData(imageData, 0, 0);
        const blob = await createTransparentImage(canvas);
        if (blob.size > 4096 * 1024) {
            throw new Error('The cleaned image exceeds the 4 MB upload limit. Use the original photo or a smaller image.');
        }

        const extension = blob.type === 'image/webp' ? 'webp' : 'png';

        return new File([blob], `equipment-background-clean.${extension}`, { type: blob.type });
    }

    document.querySelectorAll('[data-open-equipment-modal]').forEach((button) => {
        button.addEventListener('click', () => openModal(modal));
    });
    document.querySelectorAll('[data-equipment-edit-open]').forEach((button) => {
        button.addEventListener('click', () => {
            editForm.action = button.dataset.equipmentUpdateUrl;
            editForm.querySelector('[data-edit-name]').value = button.dataset.equipmentName;
            editForm.querySelector('[data-edit-description]').value = button.dataset.equipmentDescription || '';
            editForm.querySelector('[data-edit-category]').value = button.dataset.equipmentCategory;
            editForm.querySelector('[data-edit-quantity]').value = button.dataset.equipmentQuantity;
            editForm.querySelector('[data-edit-maintenance-quantity]').value = button.dataset.equipmentMaintenanceQuantity || '0';
            editForm.querySelector('[data-edit-condition]').value = button.dataset.equipmentCondition;
            editForm.querySelector('[data-edit-availability]').value = button.dataset.equipmentAvailability;
            editImage.value = '';
            if (editPreviewUrl) {
                URL.revokeObjectURL(editPreviewUrl);
                editPreviewUrl = null;
            }
            if (button.dataset.equipmentImageUrl) {
                editImagePreview.src = button.dataset.equipmentImageUrl;
                editImagePreviewWrap.hidden = false;
            } else {
                editImagePreview.removeAttribute('src');
                editImagePreviewWrap.hidden = true;
            }
            openModal(editModal);
        });
    });
    editImage?.addEventListener('change', () => {
        const file = editImage.files[0];
        if (!file) {
            return;
        }
        if (editPreviewUrl) {
            URL.revokeObjectURL(editPreviewUrl);
        }
        editPreviewUrl = URL.createObjectURL(file);
        editImagePreview.src = editPreviewUrl;
        editImagePreviewWrap.hidden = false;
    });
    editModal?.querySelectorAll('[data-equipment-edit-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(editModal));
    });
    modal?.querySelectorAll('[data-equipment-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(modal));
    });
    imageInput?.addEventListener('change', () => {
        originalFile = imageInput.files[0] || null;
        showPreview(originalFile);
    });
    scanButton?.addEventListener('click', async () => {
        if (!originalFile) {
            return;
        }

        scanButton.disabled = true;
        scanButton.textContent = 'Scanning…';
        scanOverlay.hidden = false;
        scanStatus.textContent = 'Analyzing the image edges locally…';
        try {
            const cleanedFile = await removePlainBackground(originalFile);
            setSelectedFile(cleanedFile);
            showPreview(cleanedFile);
            restoreButton.hidden = false;
            scanStatus.textContent = 'Background cleanup complete. Review the transparent preview before saving.';
        } catch (error) {
            scanStatus.textContent = error.message;
        } finally {
            scanOverlay.hidden = true;
            scanButton.disabled = false;
            scanButton.textContent = 'Scan & remove background';
        }
    });
    restoreButton?.addEventListener('click', () => {
        if (!originalFile) {
            return;
        }
        setSelectedFile(originalFile);
        showPreview(originalFile);
        scanStatus.textContent = 'Original image restored.';
    });
    categorySelect?.addEventListener('change', () => {
        const isOtherCategory = categorySelect.value === '__other__';
        otherCategoryField.hidden = !isOtherCategory;
        otherCategoryInput.required = isOtherCategory;
        if (isOtherCategory) {
            otherCategoryInput.focus();
        } else {
            otherCategoryInput.value = '';
        }
    });

    document.querySelectorAll('[data-void-open]').forEach((button) => {
        button.addEventListener('click', () => {
            voidForm.action = button.dataset.voidUrl;
            voidName.textContent = `Equipment: ${button.dataset.equipmentName}`;
            openModal(voidModal);
        });
    });
    voidModal?.querySelectorAll('[data-void-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(voidModal));
    });
    document.querySelector('[data-voided-open]')?.addEventListener('click', () => openModal(voidedModal));
    voidedModal?.querySelectorAll('[data-voided-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(voidedModal));
    });
    document.querySelector('[data-categories-open]')?.addEventListener('click', () => openModal(categoriesModal));
    categoriesModal?.querySelectorAll('[data-categories-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(categoriesModal));
    });
    document.querySelector('[data-condition-reports-open]')?.addEventListener('click', () => openModal(conditionReportsModal));
    conditionReportsModal?.querySelectorAll('[data-condition-reports-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(conditionReportsModal));
    });
    document.querySelectorAll('[data-equipment-condition-report-open]').forEach((button) => {
        button.addEventListener('click', () => {
            conditionReportForm.action = button.dataset.reportUrl;
            conditionReportEquipmentName.textContent = `Equipment: ${button.dataset.equipmentName}`;
            openModal(conditionReportModal);
        });
    });
    conditionReportModal?.querySelectorAll('[data-equipment-condition-report-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(conditionReportModal));
    });

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let returnRequestsUrl = '';
    let returnRequestsFilters = {};

    function openEquipmentPenaltyModal(record) {
        if (!equipmentPenaltyModal || !equipmentPenaltyForm) {
            return;
        }

        equipmentPenaltyForm.action = record.report_url;
        equipmentPenaltyForm.reset();
        if (equipmentPenaltyDetails) {
            equipmentPenaltyDetails.textContent = `${record.reference} · ${record.equipment} · ${record.requester}`;
        }
        openModal(equipmentPenaltyModal);
    }

    function addReturnRequestActionForm(actions, record) {
        if (record.status === 'fee_due') {
            const feeForm = document.createElement('form');
            feeForm.method = 'POST';
            feeForm.action = record.fee_paid_url;
            feeForm.innerHTML = '<input type="hidden" name="_token" value="">';
            feeForm.querySelector('[name="_token"]').value = csrfToken;
            const feeButton = document.createElement('button');
            feeButton.type = 'submit';
            feeButton.className = 'button-warning equipment-return-action-highlight';
            feeButton.textContent = 'Mark fee paid';
            feeForm.append(feeButton);
            actions.append(feeForm);
            return;
        }

        if (record.status !== 'returned') {
            const acceptForm = document.createElement('form');
            acceptForm.method = 'POST';
            acceptForm.action = record.accept_url;
            acceptForm.className = 'equipment-return-action-form';
            acceptForm.innerHTML = `
                <input type="hidden" name="_token" value="">
                <label>Condition received
                    <select name="condition" required>
                        <option value="Good">Good</option>
                        <option value="Needs Maintenance">Needs Maintenance</option>
                        <option value="Damaged">Damaged</option>
                    </select>
                </label>
                <label>Inspection note <span>Optional</span><input name="remarks" maxlength="1000" placeholder="Return condition note"></label>
                <button class="button-primary" type="submit">Accept return</button>
            `;
            acceptForm.querySelector('[name="_token"]').value = csrfToken;
            actions.append(acceptForm);
        }

        if (record.report_reason) {
            return;
        }

        const penaltyButton = document.createElement('button');
        penaltyButton.type = 'button';
        penaltyButton.className = 'equipment-return-penalty-button';
        penaltyButton.setAttribute('aria-label', `Mark penalty for ${record.reference}`);
        penaltyButton.title = 'Mark penalty';
        penaltyButton.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2.8 20h18.4L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg><span>Mark penalty</span>';
        penaltyButton.addEventListener('click', () => openEquipmentPenaltyModal(record));
        actions.append(penaltyButton);
    }

    async function loadReturnRequests(url = returnRequestsUrl, filters = returnRequestsFilters) {
        if (!returnRequestsList) {
            return;
        }
        returnRequestsUrl = url;
        returnRequestsFilters = filters;
        const params = new URLSearchParams(filters);
        const separator = url.includes('?') ? '&' : '?';
        returnRequestsList.innerHTML = '<p class="equipment-modal-empty">Loading return requests…</p>';

        try {
            const response = await fetch(`${url}${separator}${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) {
                throw new Error('Unable to load return requests.');
            }
            const payload = await response.json();
            returnRequestsList.replaceChildren();

            if (!payload.data.length) {
                const empty = document.createElement('p');
                empty.className = 'equipment-modal-empty';
                empty.textContent = 'No matching equipment returns.';
                returnRequestsList.append(empty);
            } else {
                payload.data.forEach((record) => {
                    const card = document.createElement('article');
                    card.className = 'equipment-return-request-card';
                    const copy = document.createElement('div');
                    copy.className = 'equipment-return-request-card-copy';
                    const heading = document.createElement('div');
                    const title = document.createElement('strong');
                    title.textContent = `${record.reference} · ${record.equipment}`;
                    const status = document.createElement('span');
                    status.className = `badge ${record.status.replace('_', '-')}`;
                    status.textContent = record.status === 'fee_due'
                        ? 'Fee due'
                        : record.status === 'overdue'
                            ? 'Overdue'
                            : record.status === 'returned'
                                ? 'Returned'
                                : 'Return requested';
                    heading.append(title, status);
                    const requester = document.createElement('p');
                    requester.textContent = `${record.requester} · ${record.department} · ${record.quantity} unit${record.quantity === 1 ? '' : 's'}`;
                    const schedule = document.createElement('small');
                    schedule.textContent = record.status === 'returned'
                        ? `Accepted ${record.returned_at || '—'} · Return due ${record.expected_return_at}`
                        : `Requested ${record.requested_at || '—'} · Return due ${record.expected_return_at}`;
                    const note = document.createElement('p');
                    note.textContent = `Note: ${record.return_note}`;
                    copy.append(heading, requester, schedule, note);
                    if (record.condition) {
                        const condition = document.createElement('small');
                        condition.textContent = `Condition received: ${record.condition}`;
                        copy.append(condition);
                    }
                    if (record.inspection_note) {
                        const inspectionNote = document.createElement('small');
                        inspectionNote.textContent = `MISO inspection note: ${record.inspection_note}`;
                        copy.append(inspectionNote);
                    }
                    if (record.report_reason) {
                        const report = document.createElement('small');
                        report.textContent = `Penalty report: ${record.report_reason}`;
                        copy.append(report);
                    }
                    if (record.fee_amount !== null) {
                        const fee = document.createElement('small');
                        fee.textContent = `Penalty fee: ₱${Number(record.fee_amount).toFixed(2)}${record.fee_paid ? ' · Paid' : ' · Due'}`;
                        copy.append(fee);
                    }
                    if (record.suspension_ends_at) {
                        const suspension = document.createElement('small');
                        suspension.textContent = `Suspended until: ${record.suspension_ends_at}`;
                        copy.append(suspension);
                    }
                    const actions = document.createElement('div');
                    actions.className = 'equipment-return-request-actions';
                    card.append(copy, actions);
                    addReturnRequestActionForm(actions, record);
                    returnRequestsList.append(card);
                });
            }

            if (returnRequestsPagination) {
                returnRequestsPagination.replaceChildren();
                if (payload.last_page > 1) {
                    for (let page = 1; page <= payload.last_page; page += 1) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.textContent = String(page);
                        button.disabled = page === payload.current_page;
                        button.addEventListener('click', () => loadReturnRequests(returnRequestsUrl, { ...returnRequestsFilters, page }));
                        returnRequestsPagination.append(button);
                    }
                }
            }
        } catch (error) {
            returnRequestsList.textContent = error.message;
        }
    }

    document.querySelector('[data-equipment-return-requests-open]')?.addEventListener('click', (event) => {
        returnRequestsUrl = event.currentTarget.dataset.equipmentReturnRequestsUrl;
        openModal(returnRequestsModal);
        returnRequestsFilters = {};
        loadReturnRequests();
    });
    returnRequestsModal?.querySelectorAll('[data-equipment-return-requests-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(returnRequestsModal));
    });
    equipmentPenaltyModal?.querySelectorAll('[data-equipment-penalty-close]').forEach((button) => {
        button.addEventListener('click', () => {
            closeModal(equipmentPenaltyModal);
            if (returnRequestsModal && !returnRequestsModal.hidden) {
                document.body.classList.add('management-modal-open');
            }
        });
    });
    suspensionDaysSelect?.addEventListener('change', () => {
        if (!suspensionUntilInput) {
            return;
        }
        if (!suspensionDaysSelect.value) {
            suspensionUntilInput.value = '';
            return;
        }

        const suspensionDate = new Date(Date.now() + Number(suspensionDaysSelect.value) * 24 * 60 * 60 * 1000);
        suspensionUntilInput.value = `${suspensionDate.getFullYear()}-${String(suspensionDate.getMonth() + 1).padStart(2, '0')}-${String(suspensionDate.getDate()).padStart(2, '0')}T${String(suspensionDate.getHours()).padStart(2, '0')}:${String(suspensionDate.getMinutes()).padStart(2, '0')}`;
    });
    returnRequestsFilter?.addEventListener('submit', (event) => {
        event.preventDefault();
        const formData = new FormData(returnRequestsFilter);
        returnRequestsFilters = Object.fromEntries([...formData.entries()].filter(([, value]) => String(value).trim() !== ''));
        loadReturnRequests(returnRequestsUrl, returnRequestsFilters);
    });

    document.querySelectorAll('[data-equipment-record-image]').forEach((image) => {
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

    const searchForm = document.querySelector('[data-equipment-search-form]');
    const searchInput = searchForm?.querySelector('[data-equipment-search-input]');
    let searchTimeout = null;
    searchInput?.addEventListener('input', () => {
        window.clearTimeout(searchTimeout);
        searchTimeout = window.setTimeout(() => searchForm.requestSubmit(), 350);
    });
    searchForm?.querySelectorAll('[data-equipment-auto-filter]').forEach((select) => {
        select.addEventListener('change', () => searchForm.requestSubmit());
    });

    const voidedSearch = document.querySelector('[data-voided-search]');
    const voidedItems = [...document.querySelectorAll('[data-voided-search-item]')];
    const voidedNoMatch = document.querySelector('[data-voided-search-empty]');
    voidedSearch?.addEventListener('input', () => {
        const searchTerm = voidedSearch.value.trim().toLocaleLowerCase();
        let visibleCount = 0;
        voidedItems.forEach((item) => {
            const isVisible = item.textContent.toLocaleLowerCase().includes(searchTerm);
            item.hidden = !isVisible;
            visibleCount += Number(isVisible);
        });
        if (voidedNoMatch) {
            voidedNoMatch.hidden = visibleCount > 0 || searchTerm === '' || voidedItems.length === 0;
        }
    });

    const scheduleModal = document.querySelector('[data-equipment-schedule-modal]');
    const scheduleGrid = scheduleModal?.querySelector('[data-equipment-schedule-grid]');
    const scheduleMonthLabel = scheduleModal?.querySelector('[data-equipment-schedule-month]');
    const scheduleSelectedDate = scheduleModal?.querySelector('[data-equipment-schedule-selected-date]');
    const scheduleEvents = scheduleModal?.querySelector('[data-equipment-schedule-events]');
    const scheduleError = scheduleModal?.querySelector('[data-equipment-schedule-error]');
    let visibleScheduleMonth = new Date(new Date().getFullYear(), new Date().getMonth(), 1);
    let selectedScheduleDate = scheduleDateKey(new Date());
    let scheduleEventsByDate = new Map();
    let scheduleRequestNumber = 0;

    function scheduleDateKey(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');

        return `${year}-${month}-${day}`;
    }

    function scheduleDateFromKey(key) {
        const [year, month, day] = key.split('-').map(Number);

        return new Date(year, month - 1, day);
    }

    function renderScheduleEvents() {
        if (!scheduleSelectedDate || !scheduleEvents || !selectedScheduleDate) {
            return;
        }

        const date = scheduleDateFromKey(selectedScheduleDate);
        scheduleSelectedDate.textContent = date.toLocaleDateString(undefined, {
            weekday: 'long',
            month: 'long',
            day: 'numeric',
            year: 'numeric',
        });
        scheduleEvents.replaceChildren();

        const events = scheduleEventsByDate.get(selectedScheduleDate) || [];
        if (events.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'equipment-reservation-calendar-empty';
            const heading = document.createElement('strong');
            heading.textContent = 'No reservations or borrowings';
            const message = document.createElement('p');
            message.textContent = 'There are no department reservations or active borrowings for this date.';
            empty.append(heading, message);
            scheduleEvents.append(empty);
            return;
        }

        events.forEach((event) => {
            const card = document.createElement('article');
            card.className = 'equipment-reservation-calendar-event';
            card.classList.toggle('is-overdue', event.status === 'overdue');
            const heading = document.createElement('h4');
            heading.textContent = `${event.equipment} · ${event.quantity} unit${event.quantity === 1 ? '' : 's'}`;
            const department = document.createElement('p');
            department.textContent = `${event.department} · ${event.category}`;
            const time = document.createElement('p');
            time.textContent = `${event.start_time} – ${event.end_time}`;
            const returnTime = document.createElement('small');
            returnTime.textContent = `Expected return: ${event.expected_return_at}`;
            const metadata = document.createElement('div');
            metadata.className = 'equipment-reservation-calendar-event-meta';
            const type = document.createElement('span');
            type.className = 'equipment-reservation-calendar-type';
            type.textContent = event.request_type === 'reserve' ? 'Reservation' : 'Borrowing';
            const status = document.createElement('span');
            status.className = `badge ${event.status}`;
            status.textContent = event.status === 'overdue'
                ? 'Overdue'
                : event.status.charAt(0).toUpperCase() + event.status.slice(1);
            metadata.append(type, status);
            card.append(heading, department, time, returnTime, metadata);
            if (event.can_confirm_handover && event.handover_url) {
                const form = document.createElement('form');
                form.className = 'equipment-calendar-handover-form';
                form.method = 'POST';
                form.action = event.handover_url;
                const token = document.createElement('input');
                token.type = 'hidden';
                token.name = '_token';
                token.value = scheduleModal.dataset.csrfToken;
                const button = document.createElement('button');
                button.className = 'button-primary';
                button.type = 'submit';
                button.textContent = 'Confirm pickup';
                form.append(token, button);
                card.append(form);
            }

            if (event.can_mark_no_show && event.no_show_url) {
                const noShowForm = document.createElement('form');
                noShowForm.className = 'equipment-calendar-handover-form';
                noShowForm.method = 'POST';
                noShowForm.action = event.no_show_url;
                const noShowToken = document.createElement('input');
                noShowToken.type = 'hidden';
                noShowToken.name = '_token';
                noShowToken.value = scheduleModal.dataset.csrfToken;
                const noShowButton = document.createElement('button');
                noShowButton.className = 'button-secondary equipment-no-show-button';
                noShowButton.type = 'submit';
                noShowButton.textContent = 'Mark no-show';
                noShowForm.addEventListener('submit', (submission) => {
                    if (!window.confirm('Mark this pickup as missed?')) {
                        submission.preventDefault();
                    }
                });
                noShowForm.append(noShowToken, noShowButton);
                card.append(noShowForm);
            }
            scheduleEvents.append(card);
        });
    }

    function renderScheduleCalendar() {
        if (!scheduleGrid || !scheduleMonthLabel) {
            return;
        }

        scheduleMonthLabel.textContent = visibleScheduleMonth.toLocaleDateString(undefined, {
            month: 'long',
            year: 'numeric',
        });
        scheduleGrid.replaceChildren();
        const firstDay = new Date(visibleScheduleMonth.getFullYear(), visibleScheduleMonth.getMonth(), 1);
        const gridStart = new Date(firstDay.getFullYear(), firstDay.getMonth(), 1 - firstDay.getDay());
        const todayKey = scheduleDateKey(new Date());

        for (let index = 0; index < 42; index += 1) {
            const date = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + index);
            const key = scheduleDateKey(date);
            const events = scheduleEventsByDate.get(key) || [];
            const overdueCount = events.filter((event) => event.status === 'overdue').length;
            const day = document.createElement('button');
            day.type = 'button';
            day.className = 'calendar-day';
            day.textContent = String(date.getDate());
            day.setAttribute('aria-label', `${date.toLocaleDateString(undefined, { dateStyle: 'full' })}${events.length ? `, ${events.length} reservation or borrowing record${events.length === 1 ? '' : 's'}${overdueCount ? `, ${overdueCount} overdue` : ''}` : ''}`);

            if (date.getMonth() !== visibleScheduleMonth.getMonth()) {
                day.classList.add('calendar-day-outside');
            }
            if (key === todayKey) {
                day.classList.add('calendar-day-today');
            }
            if (key === selectedScheduleDate) {
                day.classList.add('calendar-day-selected');
            }
            if (events.length > 0) {
                day.classList.add('calendar-day-has-events');
                const indicator = document.createElement('span');
                indicator.className = 'calendar-day-indicators';
                const dot = document.createElement('span');
                dot.className = `calendar-day-dot ${overdueCount ? 'calendar-dot-overdue' : 'calendar-dot-approved'}`;
                dot.setAttribute('aria-hidden', 'true');
                indicator.append(dot);
                day.append(indicator);
            }

            day.addEventListener('click', () => {
                selectedScheduleDate = key;
                if (date.getMonth() !== visibleScheduleMonth.getMonth()) {
                    visibleScheduleMonth = new Date(date.getFullYear(), date.getMonth(), 1);
                    loadEquipmentSchedule();
                } else {
                    renderScheduleCalendar();
                }
                renderScheduleEvents();
            });
            scheduleGrid.append(day);
        }

        renderScheduleEvents();
    }

    async function loadEquipmentSchedule() {
        const requestNumber = ++scheduleRequestNumber;
        scheduleError.hidden = true;
        scheduleModal.setAttribute('aria-busy', 'true');
        renderScheduleCalendar();
        const month = `${visibleScheduleMonth.getFullYear()}-${String(visibleScheduleMonth.getMonth() + 1).padStart(2, '0')}`;

        try {
            const response = await fetch(`${scheduleModal.dataset.eventsUrl}?month=${month}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                throw new Error('Equipment reservations could not be loaded.');
            }
            const events = await response.json();
            if (requestNumber !== scheduleRequestNumber) {
                return;
            }
            if (!Array.isArray(events)) {
                throw new Error('The equipment reservation response is invalid.');
            }

            scheduleEventsByDate = events.reduce((grouped, event) => {
                if (!grouped.has(event.date)) {
                    grouped.set(event.date, []);
                }
                grouped.get(event.date).push(event);
                return grouped;
            }, new Map());
            renderScheduleCalendar();
        } catch (error) {
            if (requestNumber === scheduleRequestNumber) {
                scheduleEventsByDate = new Map();
                renderScheduleCalendar();
                scheduleError.textContent = 'Reservation dates could not be loaded. Please try again.';
                scheduleError.hidden = false;
                console.error(error);
            }
        } finally {
            if (requestNumber === scheduleRequestNumber) {
                scheduleModal.setAttribute('aria-busy', 'false');
            }
        }
    }

    document.querySelector('[data-equipment-schedule-open]')?.addEventListener('click', () => {
        openModal(scheduleModal);
        loadEquipmentSchedule();
    });
    scheduleModal?.querySelectorAll('[data-equipment-schedule-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(scheduleModal));
    });
    scheduleModal?.querySelectorAll('[data-equipment-schedule-step]').forEach((button) => {
        button.addEventListener('click', () => {
            visibleScheduleMonth = new Date(
                visibleScheduleMonth.getFullYear(),
                visibleScheduleMonth.getMonth() + Number(button.dataset.equipmentScheduleStep),
                1,
            );
            selectedScheduleDate = scheduleDateKey(visibleScheduleMonth);
            loadEquipmentSchedule();
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            [modal, editModal, voidModal, voidedModal, categoriesModal, conditionReportsModal, conditionReportModal, scheduleModal].filter(Boolean).forEach((target) => {
                if (!target.hidden) {
                    closeModal(target);
                }
            });
        }
    });

    categorySelect?.dispatchEvent(new Event('change'));
    if (modal && form && document.querySelector('.equipment-page-heading') && document.querySelector('.alert-danger')
        && (form.querySelector('[name="name"]').value || categorySelect.value)) {
        openModal(modal);
    }
})();
