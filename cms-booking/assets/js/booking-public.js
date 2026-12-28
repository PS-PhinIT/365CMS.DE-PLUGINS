/**
 * CMS Booking – Public JavaScript
 * Kalender-Widget, Slot-Laden, Formular-Stepper
 *
 * @package CMS_Booking
 */
(function () {
    'use strict';

    // Texte für Kalender, Zeitfenster und Zusammenfassung. Sie liegen bewusst außerhalb von initCalendar(),
    // weil loadSlots() und updateSummary() sie ebenfalls brauchen; initCalendar() übernimmt die Übersetzungen.
    const texts = {
        clockLabel: 'Uhr',
        loadingSlots: 'Zeitfenster werden geladen…',
        noSlots: 'Keine freien Zeiten an diesem Tag.',
        slotLoadError: 'Fehler beim Laden der Zeitfenster.',
        summaryAt: 'um',
        calendarPrev: 'Vorheriger Monat',
        calendarNext: 'Nächster Monat',
        timezone: ''
    };

    // Laufende Nummer der Slot-Abfrage: Antworten zu einem inzwischen verworfenen Datum werden ignoriert.
    let slotRequest = 0;

    document.addEventListener('DOMContentLoaded', init);

    function init() {
        initCalendar();
    }

    /* =================================================================== */
    /*  Kalender                                                            */
    /* =================================================================== */

    function initCalendar() {
        const el = document.getElementById('bookingCalendar');
        if (!el) return;

        const providerId    = parseInt(el.dataset.providerId, 10);
        const serviceId     = parseInt(el.dataset.serviceId, 10);
        const apiUrl        = el.dataset.apiUrl || '/api/booking/slots';
        let i18n = {};
        try {
            i18n = JSON.parse(el.dataset.i18n || '{}');
        } catch (error) {
            i18n = {};
        }
        const monthNames = Array.isArray(i18n.monthNames) && i18n.monthNames.length === 12
            ? i18n.monthNames
            : [
                'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
                'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'
            ];
        const dayLabels = Array.isArray(i18n.dayLabels) && i18n.dayLabels.length === 7
            ? i18n.dayLabels
            : ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
        Object.keys(texts).forEach(function (key) {
            if (typeof i18n[key] === 'string' && i18n[key] !== '') {
                texts[key] = i18n[key];
            }
        });
        let availableDates = [];
        try {
            availableDates = JSON.parse(el.dataset.availableDates || '[]');
        } catch (error) {
            availableDates = [];
        }
        const availSet       = new Set(availableDates);

        let currentYear  = new Date().getFullYear();
        let currentMonth = new Date().getMonth();
        let selectedDate = null;

        // Nach einem Fehler (z. B. ungültige E-Mail) kommt das Formular mit den bisherigen Werten zurück:
        // Datum und Uhrzeit wiederherstellen, statt die Auswahl von vorn zu verlangen.
        const dateInput = document.getElementById('bookingDate');
        const timeInput = document.getElementById('startTime');
        const previousDate = dateInput ? dateInput.value : '';
        const previousTime = timeInput ? timeInput.value : '';
        if (availSet.has(previousDate)) {
            const parts = previousDate.split('-');
            selectedDate = previousDate;
            currentYear = parseInt(parts[0], 10);
            currentMonth = parseInt(parts[1], 10) - 1;
            selectDate(previousDate, previousTime);
        } else if (dateInput && timeInput) {
            dateInput.value = '';
            timeInput.value = '';
            if (availableDates.length > 0) {
                // Mit dem ersten buchbaren Monat starten (z. B. bei langem Mindestvorlauf).
                const first = String(availableDates[0]).split('-');
                currentYear = parseInt(first[0], 10);
                currentMonth = parseInt(first[1], 10) - 1;
            }
        }

        render();

        function selectDate(date, time) {
            document.getElementById('bookingDate').value = date;
            // Eine zuvor gewählte Uhrzeit gehört zum alten Datum und darf nicht mit abgeschickt werden.
            document.getElementById('startTime').value = '';
            hideStep('step-contact');
            hideStep('step-submit');
            loadSlots(providerId, serviceId, date, apiUrl, time || '');
            showStep('step-time');
        }

        function createNode(tagName, className, text) {
            const node = document.createElement(tagName);
            if (className) {
                node.className = className;
            }
            if (text !== undefined) {
                node.textContent = String(text);
            }

            return node;
        }

        // render() ersetzt alle Schaltflächen: Fokus für die Tastaturbedienung wieder setzen.
        function focusNode(selector) {
            const node = el.querySelector(selector);
            if (node) node.focus({ preventScroll: true });
        }

        function render() {
            const firstDay  = new Date(currentYear, currentMonth, 1);
            const lastDay   = new Date(currentYear, currentMonth + 1, 0);
            const startDow  = (firstDay.getDay() + 6) % 7; // Mo=0
            const daysInMonth = lastDay.getDate();
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            const header = createNode('div', 'booking-cal-header');
            const prevButton = createNode('button', '', '‹');
            prevButton.type = 'button';
            prevButton.dataset.calPrev = '';
            prevButton.setAttribute('aria-label', texts.calendarPrev);
            const title = createNode('span', '', monthNames[currentMonth] + ' ' + currentYear);
            title.setAttribute('aria-live', 'polite');
            const nextButton = createNode('button', '', '›');
            nextButton.type = 'button';
            nextButton.dataset.calNext = '';
            nextButton.setAttribute('aria-label', texts.calendarNext);
            header.append(prevButton, title, nextButton);

            const grid = createNode('div', 'booking-cal-grid');
            dayLabels.forEach(function (d) {
                grid.appendChild(createNode('div', 'cal-day-label', d));
            });

            // Leere Zellen vor dem 1.
            for (let i = 0; i < startDow; i++) {
                grid.appendChild(createNode('div', 'cal-day empty'));
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const dateStr = currentYear + '-' +
                    String(currentMonth + 1).padStart(2, '0') + '-' +
                    String(d).padStart(2, '0');
                const dateObj = new Date(currentYear, currentMonth, d);
                const isToday = dateObj.getTime() === today.getTime();
                const isAvail = availSet.has(dateStr);
                const isSel   = selectedDate === dateStr;

                let cls = 'cal-day';
                if (isToday) cls += ' today';
                if (isAvail) cls += ' available';
                if (isSel) cls += ' selected';

                const day = createNode('button', cls, d);
                day.type = 'button';
                day.dataset.date = dateStr;
                day.disabled = !isAvail;
                day.setAttribute('aria-label', d + '. ' + monthNames[currentMonth] + ' ' + currentYear);
                if (isAvail) day.setAttribute('aria-pressed', isSel ? 'true' : 'false');
                if (isToday) day.setAttribute('aria-current', 'date');
                grid.appendChild(day);
            }

            el.replaceChildren(header, grid);

            // Events
            prevButton.addEventListener('click', function () {
                currentMonth--;
                if (currentMonth < 0) { currentMonth = 11; currentYear--; }
                render();
                focusNode('[data-cal-prev]');
            });
            nextButton.addEventListener('click', function () {
                currentMonth++;
                if (currentMonth > 11) { currentMonth = 0; currentYear++; }
                render();
                focusNode('[data-cal-next]');
            });

            el.querySelectorAll('.cal-day.available').forEach(function (cell) {
                cell.addEventListener('click', function () {
                    selectedDate = this.dataset.date;
                    render();
                    focusNode('.cal-day.selected');
                    selectDate(selectedDate, '');
                });
            });
        }
    }

    /* =================================================================== */
    /*  Slots laden                                                         */
    /* =================================================================== */

    function loadSlots(providerId, serviceId, date, apiUrl, preselect) {
        const container = document.getElementById('bookingSlots');
        if (!container) return;

        const request = ++slotRequest;
        renderMessage(container, texts.loadingSlots);

        const url = apiUrl + '/' + encodeURIComponent(providerId) + '/' + encodeURIComponent(date)
            + '?service_id=' + encodeURIComponent(serviceId);

        fetch(url)
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (request !== slotRequest) return;
                if (!data.success || !data.slots || data.slots.length === 0) {
                    renderMessage(container, texts.noSlots);
                    return;
                }

                container.replaceChildren();
                data.slots.forEach(function (slot) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'booking-slot-btn';
                    btn.dataset.time = String(slot);
                    btn.textContent = String(slot) + ' ' + texts.clockLabel;
                    btn.setAttribute('aria-pressed', 'false');
                    container.appendChild(btn);
                });

                container.querySelectorAll('.booking-slot-btn').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        container.querySelectorAll('.booking-slot-btn').forEach(function (b) {
                            b.classList.remove('selected');
                            b.setAttribute('aria-pressed', 'false');
                        });
                        this.classList.add('selected');
                        this.setAttribute('aria-pressed', 'true');
                        document.getElementById('startTime').value = this.dataset.time;
                        showStep('step-contact');
                        showStep('step-submit');
                        updateSummary();
                    });
                    if (preselect && btn.dataset.time === preselect) {
                        btn.click();
                    }
                });
            })
            .catch(function () {
                if (request !== slotRequest) return;
                renderMessage(container, texts.slotLoadError);
            });
    }

    function renderMessage(container, message) {
        var note = document.createElement('p');
        note.className = 'text-muted';
        note.textContent = message;
        container.replaceChildren(note);
    }

    /* =================================================================== */
    /*  Step-Steuerung                                                      */
    /* =================================================================== */

    function showStep(stepId) {
        var step = document.getElementById(stepId);
        if (step) step.hidden = false;
    }

    function hideStep(stepId) {
        var step = document.getElementById(stepId);
        if (step) step.hidden = true;
    }

    /* =================================================================== */
    /*  Zusammenfassung                                                     */
    /* =================================================================== */

    function updateSummary() {
        var summary = document.getElementById('bookingSummary');
        if (!summary) return;

        var date = document.getElementById('bookingDate').value;
        var time = document.getElementById('startTime').value;

        if (date && time) {
            var parts = date.split('-');
            var formatted = parts[2] + '.' + parts[1] + '.' + parts[0];
            summary.textContent = formatted + ' ' + texts.summaryAt + ' ' + time + ' ' + texts.clockLabel
                + (texts.timezone ? ' (' + texts.timezone + ')' : '');
        }
    }

})();
