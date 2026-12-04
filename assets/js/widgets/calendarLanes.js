/*
 * This file is part of the Kimai time-tracking app.
 * For the full copyright and license information, please view the LICENSE file.
 */

// FullCalendar positions each visible segment vertically, including clipped multi-day
// events. Pack overlapping segments horizontally within their own half of each day.
function placeGroup(group, columns, start) {
    const width = 50 / columns;
    for (const {element, column} of group) {
        element.style.setProperty('--lane-left', (start + column * width) + '%');
        element.style.setProperty('--lane-width', width + '%');
    }
}

function placeLane(segments, start) {
    segments.sort((a, b) => a.top - b.top || b.bottom - a.bottom);
    let group = [];
    let ends = [];
    let groupEnd = -Infinity;
    for (const segment of segments) {
        if (group.length && segment.top >= groupEnd) {
            placeGroup(group, ends.length, start);
            group = [];
            ends = [];
        }
        let column = ends.findIndex(end => end <= segment.top);
        if (column < 0) {
            column = ends.length;
        }
        ends[column] = segment.bottom;
        group.push({...segment, column});
        groupEnd = Math.max(groupEnd, segment.bottom);
    }
    if (group.length) {
        placeGroup(group, ends.length, start);
    }
}

export function layoutCalendarLanes(calendar) {
    for (const container of calendar.querySelectorAll('.fc-timegrid-col-events')) {
        const times = [];
        const bookings = [];
        for (const element of container.children) {
            if (!element.matches('.fc-timegrid-event-harness')) {
                continue;
            }
            const top = element.offsetTop;
            const lane = element.firstElementChild?.classList.contains('calendar-booking') ? bookings : times;
            lane.push({element, top, bottom: top + element.offsetHeight});
        }
        placeLane(times, 0);
        placeLane(bookings, 50);
    }
}
