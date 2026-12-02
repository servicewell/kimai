/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');
const vm = require('node:vm');

test('layout switches belong to the signed-in user and installation in this browser', () => {
    const values = new Map();
    const localStorage = {
        getItem: key => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, value),
    };
    const dataset = { layoutPreferenceScope: '/kimai/users/1' };
    const source = fs.readFileSync(path.join(__dirname, '../../assets/js/widgets/KimaiStorage.js'), 'utf8');
    const storage = vm.runInNewContext(source.replace('export default class', '(class') + ')', {
        document: { body: { dataset } }, window: { localStorage },
    });

    storage.setLayoutPreference('showCalendarWeekends', false);
    for (const scope of ['/kimai/users/2', '/other/users/1']) {
        dataset.layoutPreferenceScope = scope;
        assert.equal(storage.getLayoutPreference('showCalendarWeekends', true), true);
        storage.setLayoutPreference('showCalendarWeekends', true);
    }

    dataset.layoutPreferenceScope = '/kimai/users/1';
    assert.equal(storage.getLayoutPreference('showCalendarWeekends', true), false);
    assert.equal(storage.getLayoutPreference('showCalendarSidebar', true), true);
});
