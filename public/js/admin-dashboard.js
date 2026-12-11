(() => {
    const dashboard = document.querySelector('.admin-dashboard, .staff-dashboard');
    const calendarWidget = document.querySelector('[data-calendar-widget]');
    const modal = document.querySelector('[data-calendar-modal]');

    if (!dashboard || !calendarWidget || !modal) {
        return;
    }

    const dataElement = document.querySelector('#dashboard-calendar-data');
    const initialEvents = dataElement ? JSON.parse(dataElement.textContent) : [];
    const eventsUrl = calendarWidget.dataset.eventsUrl;
    const defaultView = calendarWidget.dataset.defaultView;
    let calendarView = ['month', 'week', 'day'].includes(defaultView) ? defaultView : 'month';
    const errorMessage = modal.querySelector('[data-calendar-error]');
    const monthValue = calendarWidget.dataset.initialMonth;
    const monthParts = (monthValue || '').split('-').map(Number);
    let visibleMonth = monthParts.length === 2 && monthParts[0] && monthParts[1]
        ? new Date(monthParts[0], monthParts[1] - 1, 1)
        : new Date(new Date().getFullYear(), new Date().getMonth(), 1);
    let selectedDate = dateKey(new Date());
    let eventsByDate = groupEvents(initialEvents);
    let requestNumber = 0;
    let previousFocus = null;

    function pad(value) {
        return String(value).padStart(2, '0');
    }

    function dateKey(date) {
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    }

    function parseDate(value) {
        const [year, month, day] = value.split('-').map(Number);
        return new Date(year, month - 1, day);
    }

    function groupEvents(events) {
        return events.reduce((grouped, event) => {
            if (!grouped.has(event.date)) {
                grouped.set(event.date, []);
            }
            grouped.get(event.date).push(event);
            return grouped;
        }, new Map());
    }

    function monthTitle(date) {
        return date.toLocaleDateString(undefined, { month: 'long', year: 'numeric' });
    }

    function calendarTitle() {
        const selected = parseDate(selectedDate);
        if (calendarView === 'day') {
            return selected.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
        }
        if (calendarView === 'week') {
            const start = new Date(selected.getFullYear(), selected.getMonth(), selected.getDate() - selected.getDay());
            const end = new Date(start.getFullYear(), start.getMonth(), start.getDate() + 6);
            return `${start.toLocaleDateString(undefined, { month: 'short', day: 'numeric' })} – ${end.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })}`;
        }

        return monthTitle(visibleMonth);
    }

    function calendarPanels() {
        return [...document.querySelectorAll('[data-calendar-grid]')].map((grid) => ({
            grid,
            name: grid.dataset.calendarGrid,
            title: document.querySelector(`[data-month-label="${grid.dataset.calendarGrid}"]`),
        }));
    }

    function renderCalendar() {
        const today = dateKey(new Date());
        calendarWidget.dataset.view = calendarView;

        for (const panel of calendarPanels()) {
            panel.title.textContent = calendarTitle();
            panel.grid.replaceChildren();
            panel.grid.dataset.view = calendarView;
            const weekdayLabels = panel.grid.previousElementSibling;
            if (weekdayLabels?.classList.contains('calendar-weekdays')) {
                weekdayLabels.hidden = calendarView === 'day';
            }
            const selected = parseDate(selectedDate);
            let gridStart;
            let dayCount;
            if (calendarView === 'day') {
                gridStart = selected;
                dayCount = 1;
            } else if (calendarView === 'week') {
                gridStart = new Date(selected.getFullYear(), selected.getMonth(), selected.getDate() - selected.getDay());
                dayCount = 7;
            } else {
                const firstDay = new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1);
                gridStart = new Date(firstDay.getFullYear(), firstDay.getMonth(), 1 - firstDay.getDay());
                dayCount = 42;
            }

            for (let index = 0; index < dayCount; index++) {
                const date = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + index);
                const key = dateKey(date);
                const events = eventsByDate.get(key) || [];
                const approvedCount = events.filter((event) => event.status === 'approved' || event.status === 'ongoing').length;
                const ongoingCount = events.filter((event) => event.status === 'ongoing').length;
                const pendingCount = events.filter((event) => event.status === 'pending').length;
                const day = document.createElement('button');
                day.type = 'button';
                day.className = 'calendar-day';
                day.textContent = String(date.getDate());
                const eventSummary = [
                    approvedCount ? `${approvedCount} approved event${approvedCount === 1 ? '' : 's'}` : '',
                    ongoingCount ? `${ongoingCount} ongoing` : '',
                    pendingCount ? `${pendingCount} pending request${pendingCount === 1 ? '' : 's'}` : '',
                ].filter(Boolean).join(', ');
                day.setAttribute('aria-label', `${date.toLocaleDateString(undefined, { dateStyle: 'full' })}${eventSummary ? `, ${eventSummary}` : ''}`);

                if (calendarView === 'month' && date.getMonth() !== visibleMonth.getMonth()) {
                    day.classList.add('calendar-day-outside');
                }
                if (key === today) {
                    day.classList.add('calendar-day-today');
                }
                if (key === selectedDate) {
                    day.classList.add('calendar-day-selected');
                }
                if (events.length) {
                    day.classList.add('calendar-day-has-events');
                    const indicators = document.createElement('span');
                    indicators.className = 'calendar-day-indicators';
                    for (const status of ['approved', 'ongoing', 'pending']) {
                        if (events.some((event) => event.status === status)) {
                            const dot = document.createElement('span');
                            dot.className = `calendar-day-dot calendar-dot-${status}`;
                            dot.setAttribute('aria-hidden', 'true');
                            indicators.append(dot);
                        }
                    }
                    day.append(indicators);
                }

                day.addEventListener('click', () => {
                    selectedDate = key;
                    if (date.getMonth() !== visibleMonth.getMonth()) {
                        visibleMonth = new Date(date.getFullYear(), date.getMonth(), 1);
                        loadMonthEvents();
                    } else {
                        renderCalendar();
                        renderSelectedEvents();
                    }
                    if (panel.name === 'mini') {
                        openModal();
                    }
                });

                panel.grid.append(day);
            }
        }

        renderSelectedEvents();
    }

    function renderSelectedEvents() {
        const title = document.querySelector('[data-selected-date]');
        const list = document.querySelector('[data-selected-events]');
        if (!title || !list) {
            return;
        }

        title.textContent = parseDate(selectedDate).toLocaleDateString(undefined, {
            weekday: 'long', month: 'long', day: 'numeric', year: 'numeric',
        });
        list.replaceChildren();
        const events = eventsByDate.get(selectedDate) || [];

        if (!events.length) {
            const empty = document.createElement('div');
            empty.className = 'calendar-events-empty';
            const heading = document.createElement('strong');
            heading.textContent = 'No events scheduled';
            const message = document.createElement('p');
            message.textContent = 'There are no event records scheduled for this date.';
            empty.append(heading, message);
            list.append(empty);
            return;
        }

        for (const event of events) {
            const card = document.createElement('article');
            card.className = 'calendar-event-card';
            const heading = document.createElement('h4');
            heading.textContent = event.title;
            const time = document.createElement('p');
            time.className = 'calendar-event-time';
            time.textContent = `${event.start_time} – ${event.end_time}`;
            const venue = document.createElement('p');
            venue.className = 'calendar-event-venue';
            venue.textContent = event.venue;
            const badge = document.createElement('span');
            badge.className = `badge ${event.status}`;
            badge.textContent = event.status === 'pending'
                ? 'Pending Request'
                : event.status === 'ongoing'
                    ? 'Ongoing'
                    : 'Approved';
            card.append(heading, time, venue, badge);
            list.append(card);
        }
    }

    async function loadMonthEvents() {
        const currentRequest = ++requestNumber;
        if (errorMessage) {
            errorMessage.hidden = true;
            errorMessage.textContent = '';
        }
        modal.setAttribute('aria-busy', 'true');
        renderCalendar();

        try {
            const response = await fetch(`${eventsUrl}?month=${dateKey(new Date(visibleMonth.getFullYear(), visibleMonth.getMonth(), 1)).slice(0, 7)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                throw new Error('Calendar events could not be loaded.');
            }
            const events = await response.json();
            if (currentRequest !== requestNumber) {
                return;
            }
            eventsByDate = groupEvents(events);
            renderCalendar();
        } catch (error) {
            if (currentRequest === requestNumber) {
                eventsByDate = new Map();
                renderCalendar();
                if (errorMessage) {
                    errorMessage.textContent = 'Calendar events could not be loaded. Please try another month or reload the page.';
                    errorMessage.hidden = false;
                }
                console.error(error);
            }
        } finally {
            if (currentRequest === requestNumber) {
                modal.setAttribute('aria-busy', 'false');
            }
        }
    }

    function stepCalendar(amount) {
        const selected = parseDate(selectedDate);
        const nextDate = calendarView === 'month'
            ? new Date(selected.getFullYear(), selected.getMonth() + amount, 1)
            : new Date(selected.getFullYear(), selected.getMonth(), selected.getDate() + amount * (calendarView === 'week' ? 7 : 1));
        selectedDate = dateKey(nextDate);
        visibleMonth = new Date(nextDate.getFullYear(), nextDate.getMonth(), 1);
        loadMonthEvents();
    }

    function openModal() {
        previousFocus = document.activeElement;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('calendar-modal-open');
        requestAnimationFrame(() => modal.classList.add('is-open'));
        modal.querySelector('.calendar-close-button')?.focus();
        renderCalendar();
    }

    function closeModal() {
        modal.classList.remove('is-open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('calendar-modal-open');
        window.setTimeout(() => {
            modal.hidden = true;
            previousFocus?.focus();
        }, 180);
    }

    for (const button of document.querySelectorAll('[data-month-step]')) {
        button.addEventListener('click', () => stepCalendar(Number(button.dataset.monthStep)));
    }
    document.querySelector('[data-calendar-open]')?.addEventListener('click', openModal);
    calendarWidget.addEventListener('click', (event) => {
        if (!event.target.closest('button')) {
            openModal();
        }
    });
    for (const button of modal.querySelectorAll('[data-calendar-close]')) {
        button.addEventListener('click', closeModal);
    }
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.hidden) {
            closeModal();
        }
    });

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    for (const counter of document.querySelectorAll('[data-count]')) {
        const target = Number(counter.dataset.count);
        if (reducedMotion || target === 0) {
            continue;
        }
        const duration = 720;
        const start = performance.now();
        const animate = (now) => {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            counter.textContent = new Intl.NumberFormat().format(Math.round(target * eased));
            if (progress < 1) {
                requestAnimationFrame(animate);
            }
        };
        counter.textContent = '0';
        requestAnimationFrame(animate);
    }

    renderCalendar();

    if (document.querySelector('[data-default-dashboard-view]')?.dataset.defaultDashboardView === 'calendar') {
        calendarWidget.scrollIntoView({
            behavior: reducedMotion ? 'auto' : 'smooth',
            block: 'start',
        });
    }
})();
