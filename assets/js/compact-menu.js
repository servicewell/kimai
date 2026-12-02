/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import KimaiStorage from './widgets/KimaiStorage';

document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.getElementById('compact-menu-toggle');
    if (!toggle) {
        return;
    }

    const menu = toggle.closest('.navbar-vertical');
    const setCompact = (compact) => {
        menu.classList.toggle('compact-menu', compact);
        toggle.setAttribute('aria-pressed', String(compact));
    };

    setCompact(KimaiStorage.getLayoutPreference('compactMenu', false));
    toggle.addEventListener('click', () => {
        const compact = !menu.classList.contains('compact-menu');
        setCompact(compact);
        document.dispatchEvent(new Event('kimai.navigation.resize'));
        KimaiStorage.setLayoutPreference('compactMenu', compact);
    });

    // Tabler renders submenu controls as anchors without an href.
    for (const link of menu.querySelectorAll('a[data-bs-toggle="dropdown"]:not([href]):not(.disabled)')) {
        link.tabIndex = 0;
        link.setAttribute('aria-expanded', String(link.nextElementSibling?.classList.contains('show') === true));
        link.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                link.click();
            }
        });
    }
});
