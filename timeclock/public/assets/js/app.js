document.addEventListener('DOMContentLoaded', () => {
    const clock = document.querySelector('[data-current-time]');
    const date = document.querySelector('[data-current-date]');
    const timeFormat = document.body?.dataset.timeFormat === '24' ? '24' : '12';
    const timeOptions = {
        hour: 'numeric',
        minute: '2-digit',
        second: '2-digit',
        hour12: timeFormat === '12',
    };

    if (timeFormat === '24') {
        timeOptions.hourCycle = 'h23';
    }

    if (!clock && !date) {
        return;
    }

    const render = () => {
        const now = new Date();
        if (clock) {
            clock.textContent = now.toLocaleTimeString([], timeOptions);
        }
        if (date) {
            date.textContent = now.toLocaleDateString('en-US', {
                weekday: 'long',
                month: 'long',
                day: 'numeric',
                year: 'numeric',
            });
        }
    };

    render();
    setInterval(render, 1000);
});

document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('[data-pto-request-partial-toggle]');
    const form = toggle?.closest('form');
    const startInput = form?.querySelector('input[name="start_date"]');
    const endInput = form?.querySelector('[data-pto-request-end-input]');
    const hoursField = form?.querySelector('[data-pto-request-partial-hours-field]');
    const hoursInput = form?.querySelector('[data-pto-request-partial-hours-input]');

    if (!toggle || !startInput || !endInput || !hoursField || !hoursInput) {
        return;
    }

    const syncPartialDay = () => {
        if (toggle.checked) {
            if (!endInput.dataset.fullDayValue) {
                endInput.dataset.fullDayValue = endInput.value;
            }

            endInput.value = startInput.value;
            endInput.disabled = true;
            endInput.classList.add('bg-light');
            hoursField.hidden = false;
            hoursInput.disabled = false;
            hoursInput.required = true;
            return;
        }

        endInput.disabled = false;
        endInput.classList.remove('bg-light');
        if (endInput.dataset.fullDayValue) {
            endInput.value = endInput.dataset.fullDayValue;
        }
        hoursField.hidden = true;
        hoursInput.disabled = true;
        hoursInput.required = false;
    };

    startInput.addEventListener('change', () => {
        if (toggle.checked) {
            endInput.value = startInput.value;
        }
    });

    endInput.addEventListener('change', () => {
        if (!toggle.checked) {
            endInput.dataset.fullDayValue = endInput.value;
        }
    });

    toggle.addEventListener('change', syncPartialDay);
    syncPartialDay();
});
