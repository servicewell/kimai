/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/*!
 * [KIMAI] KimaiCalendar: wrapping Fullcalendar.io
 */
import { Popover } from 'bootstrap';
import { Calendar } from '@fullcalendar/core';
import dayGridPlugin from '@fullcalendar/daygrid';
import timeGridPlugin from '@fullcalendar/timegrid';
import bootstrap5Plugin, { BootstrapTheme } from '@fullcalendar/bootstrap5';
import googlePlugin from '@fullcalendar/google-calendar';
import iCalendarPlugin from '@fullcalendar/icalendar';
import interactionPlugin, { Draggable } from '@fullcalendar/interaction';
import arLocale from '@fullcalendar/core/locales/ar';
import csLocale from '@fullcalendar/core/locales/cs';
import daLocale from '@fullcalendar/core/locales/da';
import deLocale from '@fullcalendar/core/locales/de';
import deAtLocale from '@fullcalendar/core/locales/de-at';
import elLocale from '@fullcalendar/core/locales/el';
import esLocale from '@fullcalendar/core/locales/es';
import euLocale from '@fullcalendar/core/locales/eu';
import faLocale from '@fullcalendar/core/locales/fa';
import fiLocale from '@fullcalendar/core/locales/fi';
import frLocale from '@fullcalendar/core/locales/fr';
import heLocale from '@fullcalendar/core/locales/he';
import hrLocale from '@fullcalendar/core/locales/hr';
import huLocale from '@fullcalendar/core/locales/hu';
import itLocale from '@fullcalendar/core/locales/it';
import jaLocale from '@fullcalendar/core/locales/ja';
import koLocale from '@fullcalendar/core/locales/ko';
import nbLocale from '@fullcalendar/core/locales/nb';
import nlLocale from '@fullcalendar/core/locales/nl';
import plLocale from '@fullcalendar/core/locales/pl';
import ptLocale from '@fullcalendar/core/locales/pt';
import ptBrLocale from '@fullcalendar/core/locales/pt-br';
import roLocale from '@fullcalendar/core/locales/ro';
import ruLocale from '@fullcalendar/core/locales/ru';
import skLocale from '@fullcalendar/core/locales/sk';
import srLocale from '@fullcalendar/core/locales/sr';
import svLocale from '@fullcalendar/core/locales/sv';
import trLocale from '@fullcalendar/core/locales/tr';
import zhLocale from '@fullcalendar/core/locales/zh-cn';
import viLocale from '@fullcalendar/core/locales/vi';
import enGbLocale from '@fullcalendar/core/locales/en-gb';
import enUsLocale from '@fullcalendar/core/locales/en-gb';
import KimaiColor from './KimaiColor';
import { layoutCalendarLanes } from './calendarLanes';
import KimaiContextMenu from "./KimaiContextMenu";
import { DateTime } from 'luxon';

export default class KimaiCalendar {

    /**
     * Options is a huge JSON object.
     *
     * @param {KimaiContainer} kimai
     * @param {HTMLElement} element
     * @param {Object} options
     */
    constructor(kimai, element, options) {
        this.kimai = kimai;
        this.options = options;

        /** @type {KimaiAPI} API */
        const API = this.kimai.getPlugin('api');
        /** @type {KimaiDateUtils} DATES */
        const DATES = this.kimai.getPlugin('date');
        /** @type {KimaiAjaxModalForm} MODAL */
        const MODAL = this.kimai.getPlugin('modal');

        // Instead of using "buttonIcons" the theme needs to be adjusted directly
        // https://fullcalendar.io/docs/buttonIcons
        BootstrapTheme.prototype.classes = {
            root: 'fc-theme-bootstrap5',
            tableCellShaded: 'fc-theme-bootstrap5-shaded',
            buttonGroup: 'btn-group',
            button: 'btn btn-primary btn-icon', // required for Tabler
            buttonActive: 'active',
            popover: 'popover',
            popoverHeader: 'popover-header',
            popoverContent: 'popover-body',
        };
        BootstrapTheme.prototype.baseIconClass = '';  // required for Fontawesome
        BootstrapTheme.prototype.iconOverridePrefix = '';  // required for Fontawesome
        BootstrapTheme.prototype.iconClasses = {
            close: 'fa-times',
            prev: this.options['icons']['previous'],
            next: this.options['icons']['next'],
            prevYear: this.options['icons']['previousYear'],
            nextYear: this.options['icons']['nextYear'],
        };
        BootstrapTheme.prototype.rtlIconClasses = {
            prev: this.options['icons']['previous'],
            next: this.options['icons']['next'],
            prevYear: this.options['icons']['previousYear'],
            nextYear: this.options['icons']['nextYear'],
        };
        const outlook = document.getElementById('outlook-visible');
        let layoutFrame;
        const updateLanes = () => {
            if (outlook?.checked && !layoutFrame) {
                layoutFrame = requestAnimationFrame(() => {
                    layoutFrame = null;
                    layoutCalendarLanes(element);
                });
            }
        };
        let calendarOptions = {
            locales: [
                enGbLocale, enUsLocale, arLocale, csLocale, daLocale, deLocale, deAtLocale, elLocale,
                esLocale, euLocale, faLocale, fiLocale, frLocale, heLocale, hrLocale, huLocale, itLocale,
                jaLocale, koLocale, nbLocale, nlLocale, plLocale, ptLocale, ptBrLocale, roLocale, ruLocale,
                skLocale, srLocale, svLocale, trLocale, zhLocale, viLocale
            ],
            plugins: [ bootstrap5Plugin, dayGridPlugin, timeGridPlugin, googlePlugin, iCalendarPlugin, interactionPlugin ],
            initialView: this.toInternalViewName(this.options['initialView']),
            initialDate: this.options['initialDate'],
            // https://fullcalendar.io/docs/theming
            themeSystem: 'bootstrap5',
            // https://fullcalendar.io/docs/headerToolbar
            headerToolbar: {
                start: 'title',
                center: 'dayGridMonth,timeGridWeek,timeGridDay',
                end: 'today prev,next'
            },
            direction: this.kimai.getConfiguration().get('direction'),
            locale: this.kimai.getConfiguration().getLanguage().toLowerCase(),

            // https://fullcalendar.io/docs/height
            // auto makes the calendar too small
            // height: 'auto',
            height: '80vh',

            // allow clicking e.g. week-numbers to change the view to this week
            navLinks: true,
            nowIndicator: true,
            weekends: this.options['showWeekends'],
            weekNumbers: this.options['showWeekNumbers'],
            weekNumberCalculation: 'ISO',
            firstDay: this.kimai.getConfiguration().getFirstDayOfWeek(true),

            now: this.options['now'],
            businessHours: {
                daysOfWeek: [0, 1, 2, 3, 4, 5, 6],
                startTime: this.options['businessTimeBegin'],
                endTime: this.options['businessTimeEnd']
            },
            slotDuration: this.options['slotDuration'],
            slotMinTime: this.options['timeframeBegin'] + ':00',
            slotMaxTime: this.options['timeframeEnd'] === '23:59' ? '24:00:00' : (this.options['timeframeEnd'] + ':59'),

            // deactivate for auto calculation, which does a good job.
            // but 1h seems to be a "normal distance" for calendar apps (like Google and Apple)
            slotLabelInterval: '1:00',

            // how long should entries look like when they don't have an end
            defaultTimedEventDuration: this.options['slotDuration'],

            // https://fullcalendar.io/docs/timeZone
            timeZone: this.options['timezone'],

            // TODO implement me later on
            // https://fullcalendar.io/docs/validRange
            // limit to the users registration date or a configuration for the first day in job

            // https://fullcalendar.io/docs/hiddenDays
            // once we can configure working days
            // hiddenDays: [ 2, 4 ]

            // dropAccept

            dayMaxEventRows: true,
            eventMaxStack: this.options['dayLimit'],
            dayMaxEvents: this.options['dayLimit'],

            // the callbacks "viewDidMount" and "viewWillUnmount" are only called when switching between month and others, not between week and day
            windowResize: updateLanes,
            dayHeaderDidMount: ({el, view}) => {
                if (!outlook || !view.type.startsWith('timeGrid')) {
                    return;
                }
                const labels = document.createElement('div');
                labels.className = 'calendar-lane-labels';
                for (const [label, icon] of [[outlook.dataset.time, 'fa-clock'], [outlook.dataset.bookings, 'fa-calendar-days']]) {
                    const lane = document.createElement('span');
                    lane.title = label;
                    const symbol = document.createElement('i');
                    symbol.className = 'fas ' + icon;
                    symbol.setAttribute('aria-hidden', 'true');
                    const name = document.createElement('span');
                    name.textContent = label;
                    const shortName = document.createElement('span');
                    shortName.className = 'lane-short';
                    shortName.setAttribute('aria-hidden', 'true');
                    shortName.textContent = label === outlook.dataset.time ? outlook.dataset.shortTime : label;
                    lane.append(symbol, name, shortName);
                    labels.appendChild(lane);
                }
                el.appendChild(labels);
            },
            datesSet: (dateInfo) => {
                updateLanes();
                const events = this.getCalendar().getEvents();
                this._renderDayAndWeekSum(dateInfo.view.type, events);
                this.renderCustomerSummary(events, dateInfo.view);
                document.dispatchEvent(new CustomEvent('kimai.calendar.changeDate', {detail: {
                    view: this.toExternalViewName(dateInfo.view.type),
                    date: dateInfo.view.currentStart.toISOString().split('T')[0],
                }}));
            },

            loading: (loading) => {
                this.customerSummary?.setAttribute('aria-busy', String(loading));
            },

            views: {
                dayGrid: {
                    dayMaxEventRows: this.options['dayLimit']
                }
            },

            // ============= POPOVER =============
            viewClassNames: () => {
                document.querySelector('.fc-dayGridMonth-button').classList.remove('btn-icon');
                document.querySelector('.fc-timeGridWeek-button').classList.remove('btn-icon');
                document.querySelector('.fc-timeGridDay-button').classList.remove('btn-icon');
            },

            // DESTROY TO PREVENT MEMORY LEAKS
            eventWillUnmount: (unmountInfo) => {
                updateLanes();
                // this happens when a user drags an external event to the calendar (view: week and day) and moves it around
                // for some reason the "eventWillUnmount" is triggered for this "potential but not yet existing event"
                if (unmountInfo.event.source === null) {
                    return;
                }

                if (!this.isKimaiSource(unmountInfo.event)) {
                    return;
                }
                const popover = Popover.getInstance(unmountInfo.el);
                if (popover !== null) {
                    popover.dispose();
                }
            },

            // SHOW POPOVER FOR TIMESHEETS
            eventMouseEnter: (mouseEnterInfo) => {
                const event = mouseEnterInfo.event;

                if (!this.isKimaiSource(event)) {
                    // TODO allow to copy into kimai
                    return;
                }

                const element = mouseEnterInfo.el;
                const popoverTitle = DATES.getFormattedDate(event.start) + ' | ' + DATES.formatTime(event.start) + ' - ' + (event.end ? DATES.formatTime(event.end) : '');
                const popoverContent = this.renderEventPopoverContent(event);

                let popover = Popover.getInstance(element);
                if (popover !== null) {
                    // see https://github.com/kimai/kimai/issues/4043
                    popover.setContent({
                        '.popover-header': popoverTitle,
                        '.popover-body': popoverContent
                    });
                } else {
                    // https://getbootstrap.com/docs/5.0/components/popovers/#options
                    popover = new Popover(element, {
                        title: popoverTitle,
                        placement: 'top',
                        html: true,
                        content: popoverContent,
                        trigger: 'focus',
                    });
                }

                popover.show();
            },

            // HIDE POPOVER
            eventMouseLeave: (mouseLeaveInfo) => {
                if (!this.isKimaiSource(mouseLeaveInfo.event)) {
                    return;
                }

                this.hidePopover(mouseLeaveInfo.el);
            },

            eventClassNames: ({event}) => event.source && !this.isKimaiSource(event) ? ['calendar-booking'] : [],
            eventContent: ({event, view, timeText}, h) => {
                if (event.source?.id === 'outlook' && view.type.startsWith('timeGrid')) {
                    const info = event.extendedProps;
                    const quick = this.canQuickRecordOutlook(info.quickRecord);
                    const label = quick ? outlook.dataset.record + ' · ' + event.title : event.title;
                    return h('div', {className: 'outlook-tile', title: label}, [
                        h('span', {className: 'fc-event-time'}, timeText),
                        h('span', {className: 'fc-event-title'}, (info.recorded ? '✓ ' : '') + info.subject),
                        quick && h('span', {className: 'visually-hidden'}, label),
                    ]);
                }
            },
            eventDidMount: (arg) => {
                updateLanes();
                if (arg.event.source?.id === 'outlook') {
                    return;
                }
                if (this.canDragCopy(arg.event) && this.hasPermission('edit_begin')) {
                    if (!arg.isMirror) {
                        arg.el.dataset.copySourceId = arg.event.id;
                    }
                    // FullCalendar treats Ctrl+left mousedown as a secondary click. Only normalize
                    // drag initiation on timesheets; the real mouseup selects copy or move.
                    arg.el.addEventListener('mousedown', (down) => {
                        if (down.button === 0 && down.ctrlKey && !down.target.closest('.fc-event-resizer')) {
                            down.stopPropagation();
                            down.preventDefault();
                            down.target.dispatchEvent(new MouseEvent('mousedown', {
                                bubbles: true, cancelable: true, view: window, buttons: down.buttons,
                                clientX: down.clientX, clientY: down.clientY,
                            }));
                        }
                    });
                }
                arg.el.addEventListener('contextmenu', (jsEvent) => {
                    jsEvent.preventDefault();
                    const event = arg.event;
                    if (!event.allDay) {
                        const url = this.options.url.actions(event.extendedProps.timesheet);
                        API.get(url, {}, result => {
                            const contextMenu = new KimaiContextMenu('calendar_contextMenu');
                            contextMenu.createFromApi(jsEvent, result);
                            contextMenu.getContextMenuElement().querySelector('.dd-ts-quick-copy')?.addEventListener('click', (click) => {
                                click.preventDefault();
                                this.quickCopy(click.currentTarget.href, 'original');
                            });
                        }, (e) => { console.log('Failed to load actions for context menu', e); });
                    }
                });
            },

            // called after all events of one source were set, so this can
            // and will be called multiple times before the calendar is initialized
            eventsSet: (events) => {
                updateLanes();
                const view = this.getCalendar().view;
                this._renderDayAndWeekSum(view.type, events);
                this.renderCustomerSummary(events, view);
            }
        };

        this.customerSummary = document.getElementById('calendar-customer-summary');
        this.collapsedCustomers = new Set();
        this.customerSummary?.addEventListener('click', (event) => {
            const button = event.target.closest('[data-calendar-copy]');
            if (button !== null) {
                this.copyDescription(button);
            }
        });

        // ============= DRAG & DROP =============

        if (!this.hasPermission('punch') && this.hasPermission('create') && this.options.dragdrop !== undefined) {
            for (const container of document.querySelectorAll(this.options.dragdrop.container)) {
                new Draggable(container, {
                    itemSelector: this.options.dragdrop.items
                });
            }

            calendarOptions = {...calendarOptions, ...{
                droppable: true,
                // drop function handles external draggable events
                drop: (dropInfo) => {
                    document.dispatchEvent(new CustomEvent('kimai.reloadContent'));
                    const entry = dropInfo.draggedEl;
                    const source = entry.closest(this.options.dragdrop.container);
                    let data = JSON.parse(entry.dataset.entry);

                    const urlReplacer = JSON.parse(source.dataset.routeReplacer);
                    let apiUrl = source.dataset.route;

                    for (const [key, value] of Object.entries(urlReplacer)) {
                        apiUrl = apiUrl.replace(key, data[value]);
                    }

                    let begin = dropInfo.date;

                    if (dropInfo.view.type === 'dayGridMonth') {
                        let defaultStartTime = this.options.defaultStartTime;
                        if (defaultStartTime === null) {
                            const now = new Date();
                            defaultStartTime = (now.getHours() < 10 ? '0' : '') + now.getHours() + ':' + (now.getMinutes() < 10 ? '0' : '') + now.getMinutes();
                        }
                        begin = DATES.addHumanDuration(begin, defaultStartTime);
                    }

                    let end = DATES.addHumanDuration(begin, this.options['slotDuration']);

                    if (!this.hasPermission('punch')) {
                        if (this.hasPermission('edit_begin')) {
                            data.begin = DATES.formatForAPI(begin);
                        }
                        if (this.hasPermission('edit_end')) {
                            data.end = DATES.formatForAPI(end);
                        }
                    }

                    data = this.options.preparePayloadForUpdate(data);

                    if (source.dataset.method === 'PATCH') {
                        API.patch(
                            apiUrl,
                            JSON.stringify(data),
                            (result) => {
                                const newItem = this.convertSourceForCalendar(result);
                                this.getCalendar().addEvent(newItem, true);
                                document.dispatchEvent(new CustomEvent('kimai.reloadedContent'));
                            }
                        );
                    } else {
                        API.post(
                            apiUrl,
                            JSON.stringify(data),
                            (result) => {
                                const newItem = this.convertSourceForCalendar(result);
                                this.getCalendar().addEvent(newItem, true);
                                document.dispatchEvent(new CustomEvent('kimai.reloadedContent'));
                            }
                        );
                    }
                },
            }};
        }

        // ============= CREATE NEW RECORDS =============

        // After click or selection, not allowed for everyone
        if (!this.hasPermission('punch') && this.hasPermission('create')) {
            calendarOptions = {...calendarOptions, ...{
                dateClick: (dateClickInfo) => {
                    // Day-clicks are always triggered, unless a selection was created.
                    // So clicking in a day (month view) or any slot (week and day view) will trigger a dayClick
                    // BEFORE triggering a select - make sure not two create dialogs are requested
                    if (dateClickInfo.view.type !== 'dayGridMonth' || dateClickInfo.jsEvent.target.closest('[data-note-date]')) {
                        return;
                    }

                    const createUrl = this.options.url.create(dateClickInfo.dateStr);
                    MODAL.openUrlInModal(createUrl);
                },
                selectable: true,
                select: (selectionInfo) => {
                    if(selectionInfo.view.type === 'dayGridMonth') {
                        // Multi-day clicks are NOT allowed in the month view, as simple day clicks would also trigger
                        // a select - there is no way to distinguish a simple click and a two-day selection
                        return;
                    }

                    const input = selectionInfo.jsEvent;
                    const pointer = input?.changedTouches?.[0] ?? input;
                    if (outlook?.checked && Number.isFinite(pointer?.clientX) && Number.isFinite(pointer.clientY)) {
                        const bounds = document.elementFromPoint(pointer.clientX, pointer.clientY)?.closest('.fc-timegrid-col')?.getBoundingClientRect();
                        if (bounds && pointer.clientX >= bounds.left + bounds.width / 2) {
                            return;
                        }
                    }
                    const createUrl = this.options.url.create(selectionInfo.startStr, selectionInfo.endStr);
                    MODAL.openUrlInModal(createUrl);
                },
            }};
        }

        // ============= EDIT TIMESHEET =============

        if (this.hasPermission('edit')) {
            calendarOptions = {...calendarOptions, ...{
                eventClick: (eventClickInfo) => {
                    const event = eventClickInfo.event;
                    if (!this.isKimaiSource(event)) {
                        eventClickInfo.jsEvent.preventDefault();
                        return;
                    }
                    this.hidePopover(eventClickInfo.el);

                    if (!event.extendedProps.exported || this.hasPermission('edit_exported')) {
                        MODAL.openUrlInModal(
                            this.options.url.edit(event.id), (reason) => {
                                // 403 = user is not allowed to edit the entry (e.g. lockdown mode)
                                if (reason.status !== 403) {
                                    // keep the log, it might help with debugging
                                    console.log(reason);
                                }
                            }
                        );
                    }
                },
            }};

        }

        if (!this.hasPermission('punch') && (this.hasPermission('edit') || this.hasPermission('create'))) {
            let dragListeners;
            const updateCursor = (event) => element.classList.toggle('calendar-copy-drag', event.ctrlKey);
            calendarOptions = {...calendarOptions, ...{
                dragRevertDuration: 0,
                eventStartEditable: this.hasPermission('edit_begin'),
                eventDurationEditable: this.hasPermission('edit') && (this.hasPermission('edit_end') || this.hasPermission('edit_duration')),
                eventDragStart: (info) => {
                    this.hidePopover(info.el);
                    if (this.canDragCopy(info.event)) {
                        dragListeners = new AbortController();
                        // A multi-day record has a separate element in each visible day.
                        const segments = element.querySelectorAll('[data-copy-source-id="' + CSS.escape(info.event.id) + '"]');
                        const sourceSegments = Array.from(segments).filter((segment) => getComputedStyle(segment).visibility === 'visible');
                        sourceSegments.forEach((segment) => segment.classList.add('calendar-drag-source'));
                        dragListeners.signal.addEventListener('abort', () => {
                            sourceSegments.forEach((segment) => segment.classList.remove('calendar-drag-source'));
                        });
                        document.addEventListener('keydown', updateCursor, {signal: dragListeners.signal});
                        document.addEventListener('keyup', updateCursor, {signal: dragListeners.signal});
                        document.addEventListener('mousemove', updateCursor, {signal: dragListeners.signal});
                        updateCursor(info.jsEvent);
                    }
                },
                eventDragStop: () => {
                    dragListeners?.abort();
                    element.classList.remove('calendar-copy-drag');
                },
                eventDrop: (info) => {
                    if (info.jsEvent.ctrlKey) {
                        const destination = DATES.formatForAPI(info.event.start);
                        info.revert();
                        if (this.canDragCopy(info.oldEvent)) {
                            this.quickCopy(this.options.url.duplicate(info.oldEvent.id), destination);
                        } else {
                            this.kimai.getPlugin('alert').warning(this.options.translations.copyFailed);
                        }
                    } else if (this.hasPermission('edit')) {
                        this.changeHandler(info);
                    } else {
                        info.revert();
                    }
                },
                eventResizeStart: (info) => this.hidePopover(info.el),
                eventResize: (info) => this.changeHandler(info),
            }};
        }

        // ============= GOOGLE CALENDAR =============

        if (this.options['googleCalendarApiKey'] !== undefined) {
            calendarOptions = {...calendarOptions, ...{
                // https://fullcalendar.io/docs/google-calendar
                googleCalendarApiKey: this.options['googleCalendarApiKey'],
            }};
        }

        // ============= EVENT SOURCES =============

        let eventSources = [];
        for (const source of this.options['eventSources']) {
            let calendarSource = {};
            if (source.type === 'timesheet') {
                calendarSource = {...calendarSource, ...{
                    id: 'kimai-' + source.id,
                    events: (fetchInfo, successCallback, failureCallback) => {
                        const targetFrom = DATES.formatForAPI(fetchInfo.start);
                        const targetTo = DATES.formatForAPI(fetchInfo.end);

                        let url = source.url;
                        url = url.replace('{from}', targetFrom);
                        url = url.replace('__FROM__', targetFrom);
                        url = url.replace('{to}', targetTo);
                        url = url.replace('__TO__', targetTo);

                        API.get(url, {}, result => {
                            let apiEvents = [];
                            for (const record of result) {
                                apiEvents.push(this.convertSourceForCalendar(record));
                            }
                            successCallback(apiEvents);
                        }, failureCallback);
                    },
                }};
            } else if (source.type === 'google') {
                calendarSource = {...calendarSource, ...{
                    id: 'google-' + source.id,
                    name: 'google',
                    editable: false,
                }};
            } else if (source.type === 'json') {
                calendarSource = {...calendarSource, ...{
                    id: 'json-' + source.id,
                    editable: false,
                    events: (fetchInfo, successCallback, failureCallback) => {
                        const targetFrom = DATES.formatForAPI(fetchInfo.start);
                        const targetTo = DATES.formatForAPI(fetchInfo.end);

                        let url = source.url;
                        url = url.replace('{from}', targetFrom);
                        url = url.replace('__FROM__', targetFrom);
                        url = url.replace('{to}', targetTo);
                        url = url.replace('__TO__', targetTo);

                        API.get(url, {}, result => {
                            let apiEvents = [];
                            for (const record of result) {
                                apiEvents.push(record);
                            }
                            successCallback(apiEvents);
                        }, failureCallback);
                    },
                }};
            } else if (source.type === 'ical') {
                calendarSource = {...calendarSource, ...{
                    id: 'ical-' + source.id,
                    url: source.url,
                    format: 'ics',
                    editable: false,
                }};
            } else {
                console.log('Unknown source type given, skipping to load events from: ' + source.id);
                continue;
            }
            if (source.options !== undefined) {
                calendarSource = {...calendarSource, ...source.options};
            }
            eventSources.push(calendarSource);
        }

        if (eventSources.length > 0) {
            calendarOptions = {...calendarOptions, ...{
                eventSources: eventSources,
            }};
        }

        // INITIALIZE CALENDAR
        const editTimeEntry = calendarOptions.eventClick;
        calendarOptions.eventClick = (info) => {
            const {event, el, jsEvent} = info;
            if (event.source?.id !== 'outlook') {
                editTimeEntry?.(info);
                return;
            }
            jsEvent.preventDefault();
            if (this.canQuickRecordOutlook(event.extendedProps.quickRecord)) {
                this.recordOutlookMeeting(el, event.url, event.extendedProps.quickRecord.version, outlook.dataset.recordToken);
            } else if (event.url) {
                MODAL.openUrlInModal(event.url);
            }
        };
        if (outlook?.checked) {
            element.classList.add('calendar-split');
            // FullCalendar 5 uses -1 for an unlimited timed-event stack.
            calendarOptions.eventMaxStack = -1;
        }
        this.calendar = new Calendar(element, calendarOptions);
        if (outlook) {
            const warning = document.getElementById('outlook-unavailable');
            const source = this.calendar.addEventSource({
                id: 'outlook', editable: false,
                classNames: ['outlook-booking'],
                events: async (range) => {
                    if (!outlook.checked) {
                        return [];
                    }
                    const url = new URL(outlook.dataset.feed, window.location.origin);
                    // The grid requests whole days in the user's calendar timezone.
                    url.searchParams.set('start', range.startStr.slice(0, 10));
                    url.searchParams.set('end', range.endStr.slice(0, 10));
                    const response = await fetch(url);
                    if (!response.ok) {
                        throw new Error('Outlook calendar unavailable');
                    }
                    return response.json();
                },
                success: () => { warning.hidden = true; },
                failure: () => { warning.hidden = !outlook.checked; },
            });
            outlook.addEventListener('change', () => {
                element.classList.toggle('calendar-split', outlook.checked);
                this.calendar.setOption('eventMaxStack', outlook.checked ? -1 : this.options.dayLimit);
                source.refetch();
                updateLanes();
            });
        }
    }

    canQuickRecordOutlook(quickRecord, now = Date.now()) {
        return !!quickRecord && now >= quickRecord.from * 1000;
    }

    async recordOutlookMeeting(element, url, version, token) {
        if (element.getAttribute('aria-busy') === 'true') {
            return;
        }
        element.setAttribute('aria-busy', 'true');
        try {
            const saved = await fetch(url, {
                method: 'POST', body: new URLSearchParams({outlook_quick: version, _token: token}),
                headers: {'X-Requested-With': 'XMLHttpRequest'},
            });
            if (saved.status === 204) {
                document.dispatchEvent(new Event('kimai.timesheetUpdate'));
                return;
            }
            const review = new URL(url, window.location.origin);
            if (saved.status === 409) {
                review.searchParams.set('review', '1');
            }
            this.kimai.getPlugin('modal').openUrlInModal(review.href);
        } catch {
            this.kimai.getPlugin('modal').openUrlInModal(url);
        } finally {
            element.removeAttribute('aria-busy');
        }
    }

    /**
     * @param {EventApi} event
     * @return {boolean}
     * @private
     */
    isKimaiSource(event) {
        if (event === null) {
            return false;
        }
        if (event.source === null) {
            return false;
        }
        return (event.source.id.indexOf('kimai-') === 0);
    }

    /**
     * @param {string} viewName
     * @returns {string}
     */
    toExternalViewName(viewName) {
        switch(viewName) {
            case 'timeGridDay':
                return 'day';
            case 'timeGridWeek':
                return 'week';
            case 'dayGridMonth':
            default:
                return 'month';
        }
    }

    /**
     * @param {string} viewName
     * @returns {string}
     */
    toInternalViewName(viewName) {
        switch(viewName) {
            case 'day':
            case 'agendaDay':
            case 'timeGridDay':
                return 'timeGridDay';
            case 'week':
            case 'agendaWeek':
            case 'timeGridWeek':
                return 'timeGridWeek';
            case 'month':
            case 'agendaMonth':
            case 'dayGridMonth':
            default:
                return 'dayGridMonth';
        }
    }

    /**
     * @param {string} name
     * @return {boolean}
     * @private
     */
    hasPermission(name) {
        return this.options['permissions'][name];
    }

    /**
     * @return {Calendar}
     */
    getCalendar() {
        return this.calendar;
    }

    render() {
        this.calendar.render();
    }

    reloadEvents() {
        this.calendar.getEventSources().forEach(source => source.refetch());
    }

    renderCustomerSummary(events, view) {
        if (!this.customerSummary) {
            return;
        }

        const groupsElement = this.customerSummary.querySelector('[data-calendar-groups]');
        for (const previous of groupsElement.children) {
            if (previous.open) {
                this.collapsedCustomers.delete(previous.dataset.customer);
            } else {
                this.collapsedCustomers.add(previous.dataset.customer);
            }
        }

        const {groups, worked, registered} = this.getPeriodSummary(events, view);
        const dates = this.kimai.getPlugin('date');
        const summaryCard = this.customerSummary.closest('.card');
        summaryCard.querySelector('[data-calendar-worked]').textContent = dates.formatSeconds(worked);
        summaryCard.querySelector('[data-calendar-registered]').textContent = dates.formatSeconds(registered);
        const groupTemplate = this.customerSummary.querySelector('[data-calendar-group]');
        const cardTemplate = this.customerSummary.querySelector('[data-calendar-card]');
        const canDrag = this.options.dragDropAmount > 0 && this.hasPermission('create') && this.hasPermission('edit_begin') && !this.hasPermission('punch');
        const fragment = document.createDocumentFragment();

        for (const [id, group] of groups) {
            const disclosure = groupTemplate.content.firstElementChild.cloneNode(true);
            disclosure.dataset.customer = id;
            disclosure.open = !this.collapsedCustomers.has(id);
            disclosure.querySelector('[data-customer-name]').textContent = group.name;
            disclosure.querySelector('[data-customer-total]').textContent = dates.formatSeconds(group.duration);
            disclosure.querySelector('.calendar-customer-color').style.backgroundColor = group.color;
            const cardsElement = disclosure.querySelector('[data-customer-cards]');

            for (const card of group.cards.values()) {
                const article = cardTemplate.content.firstElementChild.cloneNode(true);
                article.querySelector('[data-calendar-project]').textContent = card.project;
                article.querySelector('[data-calendar-activity]').textContent = card.activity;
                article.querySelector('[data-calendar-duration]').textContent = dates.formatSeconds(card.duration);

                const description = article.querySelector('[data-calendar-description]');
                const copyButton = article.querySelector('[data-calendar-copy]');
                const tagsElement = article.querySelector('[data-calendar-tags]');
                if (card.description.trim() !== '') {
                    description.textContent = card.description;
                    description.hidden = false;
                    copyButton.hidden = false;
                    tagsElement.classList.add('pe-4');
                } else {
                    copyButton.remove();
                }
                for (const tag of card.tags) {
                    const badge = document.createElement('span');
                    badge.className = 'badge bg-secondary-lt text-wrap text-break';
                    badge.textContent = tag;
                    tagsElement.append(badge);
                }
                if (card.tags.length === 0) {
                    tagsElement.remove();
                }

                if (canDrag) {
                    const body = article.querySelector('[data-calendar-card-body]');
                    body.dataset.entry = JSON.stringify(this.getCardDropData(card, view.type));
                    body.classList.add('external-event', 'draggable');
                }

                cardsElement.append(article);
            }

            fragment.append(disclosure);
        }

        groupsElement.replaceChildren(fragment);
        this.customerSummary.querySelector('[data-calendar-empty]').hidden = groups.length !== 0;
    }

    getCardDropData(card, viewType) {
        const data = {project: card.projectId, activity: card.activityId};
        if (viewType === 'timeGridDay') {
            data.description = card.description;
        }
        if (this.options.dragDropCopyData) {
            data.tags = card.tags.length > 0 ? card.tags.join(',') : null;
        }

        return data;
    }

    getPeriodSummary(events, view) {
        const firstDay = view.activeStart.toISOString().slice(0, 10);
        const afterLastDay = view.activeEnd.toISOString().slice(0, 10);
        const showWeekends = this.calendar.getOption('weekends');
        const referenceTime = DateTime.fromISO(this.options.now).toMillis();
        const groups = new Map();
        const workIntervals = [];
        let registered = 0;

        for (const event of events) {
            if (!this.isKimaiSource(event)) {
                continue;
            }
            const date = event.startStr.slice(0, 10);
            if (date < firstDay || date >= afterLastDay || (!showWeekends && DateTime.fromISO(date, {zone: 'UTC'}).weekday > 5)) {
                continue;
            }

            const details = event.extendedProps;
            const customerId = String(details.customerId);
            if (!groups.has(customerId)) {
                groups.set(customerId, {name: details.customer, color: event.backgroundColor, duration: 0, cards: new Map()});
            }
            const group = groups.get(customerId);
            const tags = [...(details.tags ?? [])].sort();
            const description = view.type === 'timeGridDay' ? (details.description ?? '') : '';
            const cardKey = JSON.stringify([details.projectId, details.activityId, description, tags]);
            if (!group.cards.has(cardKey)) {
                group.cards.set(cardKey, {...details, description, tags, duration: 0});
            }
            const duration = this.getTimesheetDuration(details, referenceTime);
            group.duration += duration;
            group.cards.get(cardKey).duration += duration;
            registered += duration;

            const start = DateTime.fromISO(details.begin).toMillis();
            const end = details.running ? referenceTime : DateTime.fromISO(details.timesheetEnd).toMillis();
            // Kimai stores the length of a break without its position in the record.
            const workEnd = end - details.break * 1000;
            if (workEnd > start) {
                workIntervals.push([start, workEnd]);
            }
        }

        let worked = 0;
        let coveredEnd = -Infinity;
        for (const [start, end] of workIntervals.sort((a, b) => a[0] - b[0])) {
            worked += Math.max(0, end - Math.max(start, coveredEnd));
            coveredEnd = Math.max(coveredEnd, end);
        }

        return {
            groups: [...groups.entries()].sort((a, b) => b[1].duration - a[1].duration),
            worked: Math.floor(worked / 1000),
            registered,
        };
    }

    getTimesheetDuration(details, referenceTime) {
        return details.running
            ? Math.max(0, Math.floor((referenceTime - DateTime.fromISO(details.begin).toMillis()) / 1000) - details.break)
            : (details.timesheetDuration ?? 0);
    }

    async copyDescription(button) {
        const description = button.closest('.calendar-customer-card').querySelector('[data-calendar-description]');
        const alert = this.kimai.getPlugin('alert');

        try {
            await navigator.clipboard.writeText(description.textContent);
            alert.success(this.options.translations.descriptionCopied);
        } catch {
            alert.warning(this.options.translations.descriptionCopyFailed);
        }
    }

    /**
     * Only used on manipulated timesheets!
     *
     * @param {object} apiItem
     * @return {{activity, color: *, start, description, project, end, id, title: *, textColor: *, customer, tags: ([number,number,[],string,string]|*)}}
     * @private
     */
    convertSourceForCalendar(apiItem) {
        const defaultColor = this.kimai.getConfiguration().get('defaultColor');
        const customer = apiItem.project.customer;
        const color = customer.color && customer.color !== defaultColor
            ? customer.color
            : (customer['color-safe'] ?? defaultColor);

        /** @type {KimaiDateUtils} DATES */
        const DATES = this.kimai.getPlugin('date');

        let title = this.options['patterns']['title'];
        title = title.replace('{project}', apiItem.project.name);
        title = title.replace('{customer}', customer.name);
        title = title.replace('{description}', apiItem.description ?? '');
        title = title.replace('{activity}', apiItem.activity.name ?? '');

        if (apiItem.end === null) {
            // duration = 0 and end = null => is a running entry
            title = title.replace('{duration}', '');
        } else {
            title = title.replace('{duration}', DATES.formatDuration(apiItem.duration));
        }

        if (title === '' || title === null) {
            title = apiItem.activity.name;
        }

        return {
            id: apiItem.id,
            timesheet: apiItem.id,
            title: title,
            description: apiItem.description,
            exported: apiItem.exported,
            start: apiItem.begin,
            end: apiItem.end,
            begin: apiItem.begin,
            timesheetEnd: apiItem.end,
            running: apiItem.end === null,
            timesheetDuration: apiItem.duration,
            break: apiItem.break ?? 0,
            activity: apiItem.activity.name,
            activityId: apiItem.activity.id,
            project: apiItem.project.name,
            projectId: apiItem.project.id,
            customer: customer.name,
            customerId: customer.id,
            tags: apiItem.tags,
            color: color,
            textColor: KimaiColor.calculateContrastColor(color),
        };
    }

    /**
     * @param {EventApi} event
     * @return {string}
     * @private
     */
    renderEventPopoverContent(event) {
        const eventObj = event.extendedProps;
        /** @type {KimaiEscape} escaper */
        const escaper = this.kimai.getPlugin('escape');

        let tags = '';
        if (eventObj.tags !== null && eventObj.tags.length > 0) {
            for (let tag of eventObj.tags) {
                tags += '<span class="badge bg-green">' + escaper.escapeForHtml(tag) + '</span>';
            }
        }

        return escaper.sanitize(`
            <div class="calendar-entry">
                <ul>
                    <li>` + this.options['translations']['customer'] + `: ` + escaper.escapeForHtml(eventObj.customer) + `</li>
                    <li>` + this.options['translations']['project'] + `: ` + escaper.escapeForHtml(eventObj.project) + `</li>
                    <li>` + this.options['translations']['activity'] + `: ` + escaper.escapeForHtml(eventObj.activity) + `</li>
                </ul>` +
                (eventObj.description !== null || eventObj.tags.length > 0 ? '<hr>' : '') +
                (eventObj.description ? '<div>' + escaper.escapeForHtml(eventObj.description) + '</div>' : '') + tags + `
            </div>`);
    }

    /**
     * @param {HTMLElement} element
     * @private
     */
    hidePopover(element) {
        let popover = Popover.getInstance(element);

        if (popover !== null) {
            popover.hide();
        }
    }

    /**
     * @param {EventDropArg} eventArg
     * @private
     */
    changeHandler(eventArg) {
        /** @type {EventApi} event */
        const event = eventArg.event;

        if (event.extendedProps.exported && !this.hasPermission('edit_exported')) {
            eventArg.revert();
            return;
        }

        /** @type {KimaiAPI} API */
        const API = this.kimai.getPlugin('api');
        /** @type {KimaiDateUtils} DATE */
        const DATES = this.kimai.getPlugin('date');

        let payload = {'begin': DATES.formatForAPI(event.start)};

        if (event.end !== null && event.end !== undefined) {
            payload.end = DATES.formatForAPI(event.end);
        } else {
            payload.end = null;
        }

        document.dispatchEvent(new CustomEvent('kimai.reloadContent'));

        const updateUrl = this.options.url.update(event.id);
        API.patch(updateUrl, JSON.stringify(payload), () => {
            event.source?.refetch();
            document.dispatchEvent(new CustomEvent('kimai.reloadedContent'));
        }, (error) => {
            eventArg.revert();
            document.dispatchEvent(new CustomEvent('kimai.reloadedContent'));
            API.handleError('action.update.error', error);
        });
    }

    canDragCopy(event) {
        return this.hasPermission('create') && this.isKimaiSource(event) && !event.extendedProps.running;
    }

    quickCopy(url, begin) {
        const api = this.kimai.getPlugin('api');
        const alert = this.kimai.getPlugin('alert');
        api.patch(url, {begin}, () => {
            document.dispatchEvent(new CustomEvent('kimai.timesheetUpdate'));
            alert.success(this.options.translations.copyCreated);
        }, (error) => {
            if (error.headers) {
                api.handleError(this.options.translations.copyFailed, error);
            } else {
                alert.error(this.options.translations.copyFailed);
            }
        });
    }

    /**
     * @param {string} view
     * @param {EventApi[]} events
     * @private
     */
    _renderDayAndWeekSum(view, events) {
        if (view === 'dayGridMonth') {
            // currently we do not display totals in month view
            return;
        }

        /** @type {KimaiDateUtils} DATES */
        const DATES = this.kimai.getPlugin('date');

        const durations = {};
        const referenceTime = DateTime.fromISO(this.options.now).toMillis();

        if (view === 'timeGridWeek') {
            // make sure we have an entry for every day of the week, even days without timesheets
            document.querySelectorAll(`th.fc-col-header-cell[data-date]`).forEach(cell => {
                durations[cell.dataset.date] = 0;
            });
        }

        events.forEach(item => {
            if (item.source?.id === 'outlook') {
                return;
            }
            const start = DateTime.fromJSDate(item.start).toUTC();
            const timesheet = this.isKimaiSource(item);
            const details = item.extendedProps;
            const dateStr = timesheet ? item.startStr.slice(0, 10) : start.toFormat('yyyy-MM-dd');

            if (!durations[dateStr]) {
                durations[dateStr] = 0;
            }

            if (timesheet) {
                durations[dateStr] += this.getTimesheetDuration(details, referenceTime);
            } else if (item.end !== null) {
                const end = DateTime.fromJSDate(item.end).toUTC();
                const duration = end.diff(start, 'hours').as('seconds');
                durations[dateStr] += duration;
            }
        });

        const dailyTotals = document.querySelectorAll('.fc-dailytotal');
        dailyTotals.forEach(element => element.remove());
        for (const dateValue in durations) {
            const durationValue = durations[dateValue];

            if (view === 'timeGridWeek') { // this is the week view
                const headerCells = document.querySelectorAll(`th.fc-col-header-cell[data-date="${dateValue}"]`);

                headerCells.forEach(cell => {
                    const newElement = document.createElement('div');
                    newElement.classList.add('fc-dailytotal');
                    newElement.textContent = DATES.formatSeconds(durationValue);
                    cell.insertBefore(newElement, cell.querySelector('.calendar-lane-labels'));
                });
            }
        }

        // this is the day view
        if (view === 'timeGridDay') {
            const dayEl = document.querySelector('th.fc-day');
            const dayDate = dayEl.dataset.date;
            const dayTotal = document.querySelectorAll('.fc-dailytotal');
            dayTotal.forEach(element => element.remove());

            const newElement = document.createElement('div');
            newElement.classList.add('fc-dailytotal');
            newElement.textContent = DATES.formatSeconds(durations[dayDate] ?? 0);
            dayEl.insertBefore(newElement, dayEl.querySelector('.calendar-lane-labels'));
        }
    }
}
