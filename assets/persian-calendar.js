'use strict';

(() => {
    const format = new Intl.DateTimeFormat('fa-IR-u-ca-persian-nu-latn', {
        year: 'numeric', month: 'numeric', day: 'numeric', timeZone: 'UTC',
    });
    const months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
        'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    const persianNumber = new Intl.NumberFormat('fa-IR', { useGrouping: false });
    const dayMs = 86_400_000;
    const monthStarts = new Map();
    const toAscii = value => value.replace(/[۰-۹٠-٩]/g, digit => String(digit.charCodeAt(0) & 15));
    const pad = number => String(number).padStart(2, '0');
    const dateText = ({ year, month, day }) => String(year).padStart(4, '0') + '/' + pad(month) + '/' + pad(day);

    function monthStart(year, month) {
        const key = year * 12 + month;
        if (monthStarts.has(key)) {
            return monthStarts.get(key);
        }

        // Find the Gregorian day matching the first day of this Persian month.
        // Intl supplies the same Persian calendar rules used by the PHP formatter.
        let low = Math.floor(Date.UTC(year + 621, 2, 1) / dayMs);
        let high = low + 400;
        while (low < high) {
            const middle = Math.floor((low + high) / 2);
            const parts = format.formatToParts(middle * dayMs);
            const actualYear = Number(parts.find(part => part.type === 'year').value);
            const actualMonth = Number(parts.find(part => part.type === 'month').value);
            if (actualYear * 12 + actualMonth < key) {
                low = middle + 1;
            } else {
                high = middle;
            }
        }
        monthStarts.set(key, low);
        return low;
    }

    function offsetMonth(year, month, offset) {
        const index = year * 12 + month - 1 + offset;
        return { year: Math.floor(index / 12), month: index % 12 + 1 };
    }

    function monthLength(year, month) {
        const next = offsetMonth(year, month, 1);
        return monthStart(next.year, next.month) - monthStart(year, month);
    }

    function parse(value) {
        const match = /^(\d{1,4})\/(\d{1,2})\/(\d{1,2})(?:\s+([01]\d|2[0-3]):([0-5]\d))?$/.exec(toAscii(value.trim()));
        if (!match) {
            return null;
        }
        const [year, month, day] = match.slice(1, 4).map(Number);
        if (year < 1 || year > 3000 || month < 1 || month > 12 || day < 1 || day > monthLength(year, month)) {
            return null;
        }
        return { year, month, day, time: match[4] ? match[4] + ':' + match[5] : null };
    }

    for (const field of document.querySelectorAll('[data-persian-picker]')) {
        const today = parse(field.dataset.today);
        if (!today) {
            continue;
        }
        const input = field.querySelector('.date-input input');
        const trigger = field.querySelector('[data-calendar-trigger]');
        const panel = field.querySelector('[data-calendar]');
        const days = field.querySelector('[data-calendar-days]');
        const monthInput = field.querySelector('[data-calendar-month]');
        const yearInput = field.querySelector('[data-calendar-year]');
        const timeInput = field.querySelector('[data-calendar-time]');
        let draft;
        let visible;
        let focusDay;

        months.forEach((name, index) => monthInput.add(new Option(name, String(index + 1))));
        trigger.hidden = false;
        field.classList.add('calendar-enabled');

        function render(focus = false) {
            const { year, month } = visible;
            const count = monthLength(year, month);
            focusDay = Math.max(1, Math.min(count, focusDay));
            const weekday = (new Date(monthStart(year, month) * dayMs).getUTCDay() + 1) % 7;
            monthInput.value = String(month);
            yearInput.value = String(year);
            field.querySelector('[data-calendar-step="-1"]').disabled = year === 1 && month === 1;
            field.querySelector('[data-calendar-step="1"]').disabled = year === 3000 && month === 12;

            const cells = document.createDocumentFragment();
            for (let index = 0; index < weekday; index++) {
                const space = document.createElement('span');
                space.setAttribute('aria-hidden', 'true');
                cells.append(space);
            }
            for (let day = 1; day <= count; day++) {
                const button = document.createElement('button');
                const date = { year, month, day };
                button.type = 'button';
                button.dataset.day = String(day);
                button.textContent = persianNumber.format(day);
                button.setAttribute('aria-label', persianNumber.format(day) + ' ' + months[month - 1] + ' ' + persianNumber.format(year));
                button.setAttribute('aria-pressed', String(dateText(date) === dateText(draft)));
                if (dateText(date) === dateText(today)) {
                    button.setAttribute('aria-current', 'date');
                }
                button.tabIndex = day === focusDay ? 0 : -1;
                cells.append(button);
            }
            days.replaceChildren(cells);
            if (focus) {
                days.querySelector('[tabindex="0"]').focus();
            }
        }

        function close(restoreFocus = false) {
            panel.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                trigger.focus();
            }
        }

        trigger.addEventListener('click', () => {
            if (!panel.hidden) {
                close();
                return;
            }
            const current = parse(input.value);
            draft = current ?? { ...today };
            visible = { year: draft.year, month: draft.month };
            focusDay = draft.day;
            if (timeInput) timeInput.value = current?.time ?? (input.name === 'to' ? '23:59' : '00:00');
            panel.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            render(true);
        });

        panel.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button) {
                return;
            }
            if (button.dataset.day) {
                focusDay = Number(button.dataset.day);
                draft = { ...visible, day: focusDay };
                render(true);
            } else if (button.dataset.calendarStep) {
                visible = offsetMonth(visible.year, visible.month, Number(button.dataset.calendarStep));
                render();
            } else if (button.hasAttribute('data-calendar-today')) {
                draft = { ...today };
                visible = { year: today.year, month: today.month };
                focusDay = today.day;
                render(true);
            } else if (button.hasAttribute('data-calendar-apply')) {
                input.value = dateText(draft) + (timeInput ? ' ' + (timeInput.value || (input.name === 'to' ? '23:59' : '00:00')) : '');
                input.dispatchEvent(new Event('change', { bubbles: true }));
                close(true);
            }
        });

        function readYear() {
            return Math.max(1, Math.min(3000, Math.trunc(yearInput.valueAsNumber || visible.year)));
        }

        monthInput.addEventListener('change', () => {
            visible.year = readYear();
            visible.month = Number(monthInput.value);
            render();
        });
        yearInput.addEventListener('change', () => {
            visible.year = readYear();
            render();
        });
        days.addEventListener('keydown', event => {
            const shifts = { ArrowRight: -1, ArrowLeft: 1, ArrowUp: -7, ArrowDown: 7 };
            if (!Object.hasOwn(shifts, event.key)) {
                return;
            }
            event.preventDefault();
            let day = focusDay + shifts[event.key];
            const length = monthLength(visible.year, visible.month);
            if (day < 1 || day > length) {
                const next = offsetMonth(visible.year, visible.month, day < 1 ? -1 : 1);
                if (next.year < 1 || next.year > 3000) {
                    return;
                }
                visible = next;
                day = day < 1 ? monthLength(next.year, next.month) + day : day - length;
            }
            focusDay = day;
            render(true);
        });
        field.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !panel.hidden) {
                event.preventDefault();
                close(true);
            }
            if (event.key === 'Enter' && (event.target === yearInput || event.target === timeInput)) {
                event.preventDefault();
                event.target.blur();
                panel.querySelector('[data-calendar-apply]').focus();
            }
        });
        document.addEventListener('pointerdown', event => {
            if (!field.contains(event.target) && !panel.hidden) {
                close();
            }
        });
        field.addEventListener('focusout', event => {
            if (event.relatedTarget && !field.contains(event.relatedTarget) && !panel.hidden) {
                close();
            }
        });
    }
})();
