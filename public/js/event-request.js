(() => {
    const form = document.querySelector('[data-event-request-form]');
    if (!form) {
        return;
    }

    const venueSelect = form.querySelector('[data-event-venue]');
    const otherVenue = form.querySelector('[data-other-venue]');
    const categorySelect = form.querySelector('[data-event-category]');
    const otherCategory = form.querySelector('[data-other-category]');
    const eventDate = form.querySelector('[data-event-date]');
    const startsAt = form.querySelector('[data-event-start]');
    const endsAt = form.querySelector('[data-event-end]');
    const schedulePanel = form.querySelector('[data-schedule-panel]');
    const scheduleList = form.querySelector('[data-schedule-list]');
    const availabilityMessage = form.querySelector('[data-venue-availability]');
    let activeController = null;

    function updateOtherVenue() {
        const isOther = venueSelect.value === '__other';
        otherVenue.hidden = !isOther;
        otherVenue.required = isOther;
        if (!isOther) {
            otherVenue.value = '';
        }
    }

    function updateOtherCategory() {
        const isOther = categorySelect.value === 'Other';
        otherCategory.hidden = !isOther;
        otherCategory.required = isOther;
        if (!isOther) {
            otherCategory.value = '';
        }
    }

    async function updateSchedule() {
        const venue = venueSelect.value === '__other' ? otherVenue.value.trim() : venueSelect.value;
        const date = eventDate.value;
        scheduleList.replaceChildren();
        availabilityMessage.textContent = '';
        schedulePanel.hidden = true;

        if (!venue || venue === '__other' || !date) {
            return;
        }

        activeController?.abort();
        activeController = new AbortController();
        const query = new URLSearchParams({ venue, date });
        const requestId = form.querySelector('[data-request-id-input]')?.value;
        if (requestId) {
            query.set('event_request_id', requestId);
        }
        try {
            const response = await fetch(`${form.dataset.availabilityUrl}?${query}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: activeController.signal,
            });
            const payload = await response.json();
            if (!response.ok) {
                throw new Error(payload.message || 'The venue schedule could not be loaded.');
            }

            schedulePanel.hidden = false;
            if (payload.schedule.length === 0) {
                const item = document.createElement('li');
                item.className = 'venue-schedule-empty';
                const icon = document.createElement('span');
                icon.className = 'venue-schedule-empty-icon';
                icon.setAttribute('aria-hidden', 'true');
                icon.textContent = '✓';
                const copy = document.createElement('span');
                copy.className = 'venue-schedule-empty-copy';
                const heading = document.createElement('strong');
                heading.textContent = 'This venue is open';
                const description = document.createElement('small');
                description.textContent = 'No pending requests or approved bookings for the selected date.';
                copy.append(heading, description);
                item.append(icon, copy);
                scheduleList.append(item);
                return;
            }

            for (const reservation of payload.schedule) {
                const item = document.createElement('li');
                item.className = `venue-schedule-item is-${reservation.status}`;
                const time = document.createElement('span');
                time.className = 'venue-schedule-time';
                time.textContent = `${reservation.starts_at} – ${reservation.ends_at}`;
                const event = document.createElement('strong');
                event.textContent = reservation.title || 'Reserved event';
                const details = document.createElement('small');
                details.textContent = `${reservation.department} · ${reservation.status === 'approved' ? 'Approved' : 'Pending approval'}`;
                item.append(time, event, details);
                scheduleList.append(item);
            }

            const start = startsAt.value ? new Date(`${date}T${startsAt.value}`) : null;
            const end = endsAt.value ? new Date(`${date}T${endsAt.value}`) : null;
            if (start && end && payload.schedule.some((reservation) => (
                start < new Date(reservation.ends_at_iso) && end > new Date(reservation.starts_at_iso)
            ))) {
                availabilityMessage.textContent = 'Check the listed schedule. Overlapping times at this venue cannot be submitted.';
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                availabilityMessage.textContent = error.message || 'The venue schedule could not be loaded.';
            }
        }
    }

    venueSelect.addEventListener('change', () => {
        updateOtherVenue();
        updateSchedule();
    });
    otherVenue.addEventListener('input', updateSchedule);
    categorySelect.addEventListener('change', updateOtherCategory);
    eventDate.addEventListener('change', updateSchedule);
    startsAt.addEventListener('change', updateSchedule);
    endsAt.addEventListener('change', updateSchedule);

    updateOtherVenue();
    updateOtherCategory();
    updateSchedule();
})();
