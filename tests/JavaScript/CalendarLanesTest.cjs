const assert = require('node:assert/strict');
const { test } = require('node:test');

function segment(top, bottom, booking) {
    const position = {};
    return {
        offsetTop: top, offsetHeight: bottom - top, matches: () => true,
        firstElementChild: {classList: {contains: () => booking}},
        style: {setProperty: (key, value) => { position[key] = value; }},
        bounds: () => [position['--lane-left'], position['--lane-width']],
    };
}

test('time and calendar overlaps are packed independently and adjacent meetings regain the full lane', async () => {
    const { layoutCalendarLanes } = await import('../../assets/js/widgets/calendarLanes.js');
    const time = segment(10, 70, false);
    const first = segment(10, 50, true);
    const concurrent = segment(20, 45, true);
    const adjacent = segment(50, 70, true);
    layoutCalendarLanes({querySelectorAll: () => [{children: [adjacent, concurrent, time, first]}]});
    assert.deepEqual(time.bounds(), ['0%', '50%']);
    assert.deepEqual(first.bounds(), ['50%', '25%']);
    assert.deepEqual(concurrent.bounds(), ['75%', '25%']);
    assert.deepEqual(adjacent.bounds(), ['50%', '50%']);
});
