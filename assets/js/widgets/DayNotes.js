/*
 * This file is part of the Kimai time-tracking app.
 * For the full copyright and license information, please view the LICENSE file.
 */

function dateSlots() {
    const calendar = document.getElementById('timesheet_calendar');
    if (calendar) {
        // FullCalendar puts the date in column headers in time grids and in cells in month view.
        const headers = calendar.querySelectorAll('th.fc-col-header-cell[data-date], td.fc-daygrid-day[data-date]');
        for (const header of headers) {
            const label = header.querySelector('.fc-col-header-cell-cushion, .fc-daygrid-day-number');
            if (label && !header.querySelector('[data-note-date]')) {
                const slot = document.createElement('span');
                slot.dataset.noteDate = header.dataset.date;
                label.after(slot);
            }
        }
    }
    return Array.from(document.querySelectorAll('[data-note-date]'));
}

function initDayNotes() {
    const widget = document.getElementById('day-notes');
    if (!widget || widget.dataset.initialized) return;
    widget.dataset.initialized = 'true';

    const config = widget.dataset;
    const dialog = widget.querySelector('dialog');
    const field = widget.querySelector('textarea');
    const submit = dialog.querySelector('[type=submit]');
    const cancel = dialog.querySelector('[data-cancel]');
    const error = widget.querySelector('[data-note-error]');
    const formatter = new Intl.DateTimeFormat(document.documentElement.lang || undefined, {dateStyle: 'long', timeZone: 'UTC'});
    let activeDate;
    let revision;
    let requestNumber = 0;

    function renderSlot(slot, note) {
        slot.replaceChildren();
        if (!field && !note) return;
        const date = slot.dataset.noteDate;
        const dateLabel = formatter.format(new Date(date + 'T12:00:00Z'));
        const marker = document.createElement('button');
        marker.type = 'button';
        marker.className = 'day-note-marker' + (note ? ' has-note' : '');
        marker.title = config.label + ' · ' + dateLabel + (note ? ' · ' + note.text : '');
        marker.setAttribute('aria-label', marker.title);
        marker.setAttribute('aria-haspopup', 'dialog');
        const icon = document.createElement('i');
        icon.className = 'fa-' + (note ? 'solid' : 'regular') + ' fa-note-sticky';
        icon.setAttribute('aria-hidden', 'true');
        marker.append(icon);
        if (note) {
            const text = document.createElement('span');
            text.className = 'day-note-preview';
            text.textContent = note.text;
            marker.append(text);
        }
        marker.addEventListener('click', event => {
            event.stopPropagation();
            dialog.querySelector('[data-note-person]').textContent = config.person + ' · ' + dateLabel;
            if (field) {
                activeDate = date;
                revision = note?.revision || '';
                dialog.querySelector('[role=alert]').textContent = '';
                submit.disabled = false;
                field.value = note?.text || '';
            } else {
                dialog.querySelector('[data-note-text]').textContent = note.text;
            }
            dialog.showModal();
            (field || cancel).focus();
        });
        slot.append(marker);
    }

    async function refresh() {
        if (!widget.isConnected) return;
        const current = ++requestNumber;
        const slots = dateSlots();
        const months = new Map();
        for (const slot of slots) {
            const date = slot.dataset.noteDate;
            const month = date.slice(0, 7);
            if (!months.has(month)) months.set(month, []);
            months.get(month).push(date);
        }
        try {
            // Paginated timesheets can contain dates many months apart.
            const pages = await Promise.all(Array.from(months.values(), async dates => {
                dates.sort();
                const url = new URL(config.feed, document.baseURI);
                url.searchParams.set('from', dates[0]);
                url.searchParams.set('until', dates[dates.length - 1]);
                const response = await fetch(url);
                if (!response.ok) throw new Error();
                return response.json();
            }));
            if (current !== requestNumber || !widget.isConnected) return;
            const notes = Object.assign({}, ...pages);
            for (const slot of slots) renderSlot(slot, notes[slot.dataset.noteDate]);
            error.textContent = '';
        } catch {
            if (current === requestNumber) error.textContent = config.error;
        }
    }

    cancel.onclick = () => dialog.close();
    if (field) {
        dialog.addEventListener('cancel', event => {
            if (cancel.disabled) event.preventDefault();
        });
        dialog.querySelector('form').onsubmit = async event => {
            event.preventDefault();
            submit.disabled = true;
            cancel.disabled = true;
            const message = dialog.querySelector('[role=alert]');
            try {
                const body = new URLSearchParams({_token: config.token, date: activeDate, text: field.value, revision});
                const response = await fetch(config.feed, {method: 'POST', body});
                if (response.status === 409) {
                    message.textContent = config.conflict;
                    await refresh();
                    return;
                }
                if (response.status !== 204) throw new Error();
                dialog.close();
                await refresh();
            } catch {
                message.textContent = config.error;
                submit.disabled = false;
            } finally {
                cancel.disabled = false;
            }
        };
    }

    if (document.getElementById('timesheet_calendar')) {
        document.addEventListener('kimai.calendar.changeDate', () => requestAnimationFrame(refresh));
    }
    refresh();
}

document.addEventListener('kimai.reloadedContent', initDayNotes);
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDayNotes);
} else {
    initDayNotes();
}
