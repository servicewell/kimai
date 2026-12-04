/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/*!
 * [KIMAI] KimaiStorage: simple wrapper to handle localStorage access
 */

export default class KimaiStorage {

    static set(name, values) {
        window.localStorage.setItem(name, JSON.stringify(values));
    }

    static get(name) {
        let value = window.localStorage.getItem(name);
        if (value === undefined || value === null) {
            return null;
        }
        return JSON.parse(value);
    }

    static remove(name) {
        window.localStorage.removeItem(name);
    }

    /** Read a layout switch for the signed-in user, falling back to the configured default. */
    static getLayoutPreference(name, defaultValue) {
        const scope = document.body.dataset.layoutPreferenceScope;
        if (scope) {
            try {
                const value = this.get(`kimai.layout.${scope}.${name}`);
                if (typeof value === 'boolean') {
                    return value;
                }
            } catch {
                // Storage may be disabled or contain an invalid value.
            }
        }

        return defaultValue;
    }

    /** Remember a layout switch when the browser allows persistent storage. */
    static setLayoutPreference(name, value) {
        const scope = document.body.dataset.layoutPreferenceScope;
        if (scope) {
            try {
                this.set(`kimai.layout.${scope}.${name}`, value);
            } catch {
                // The selected layout still applies for the current page.
            }
        }
    }

}
