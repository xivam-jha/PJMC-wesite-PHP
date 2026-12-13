(function () {
    'use strict';

    const DAY = 86400;
    const IST = 19800;
    const COLOR = /^#[0-9a-f]{6}$/i;
    const ORIGIN = 'https://shivamonline.gt.tc';

    function toEpoch(date, time) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !/^\d{2}:\d{2}$/.test(time)) return null;
        const [y, m, d] = date.split('-').map(Number);
        const [h, min] = time.split(':').map(Number);
        const ms = Date.UTC(y, m - 1, d, h, min);
        const check = new Date(ms);
        if (y < 2000 || y > 2099 || check.getUTCFullYear() !== y ||
            check.getUTCMonth() !== m - 1 || check.getUTCDate() !== d ||
            check.getUTCHours() !== h || check.getUTCMinutes() !== min) return null;
        return ms / 1000 - IST;
    }

    function format(seconds) {
        const total = Math.max(0, Math.ceil(seconds));
        const pad = n => String(n).padStart(2, '0');
        const hours = Math.floor(total / 3600);
        return [hours, Math.floor(total / 60) % 60, total % 60].map(pad).join(' : ');
    }

    function safeColor(value, fallback) {
        return COLOR.test(value) ? value.toUpperCase() : fallback;
    }

    function safeLink(value) {
        try {
            const url = new URL(value.trim());
            return url.origin === ORIGIN && !url.username && !url.password &&
                !/[\x00-\x20\x7f\\]/.test(value.trim()) && value.trim().length <= 1024;
        } catch (_) {
            return false;
        }
    }

    function mount(form, options = {}) {
        const field = name => form.elements.namedItem(name);
        const enabled = field('timer_enabled');
        const date = field('timer_date');
        const time = field('timer_time');
        const label = field('timer_final_text');
        const link = field('timer_final_url');
        const preview = options.preview;
        if (!enabled || !date || !time || !label || !link || !preview) return null;

        const value = name => String(field(name)?.value ?? '').trim();
        const panel = options.panel;
        const mode = options.mode;
        const normal = options.normalButton;
        const now = () => Math.floor(Date.now() / 1000);
        const originalEnd = Number(options.originalEnd || 0);
        const createdAt = Number(options.createdAt || 0);
        const expiresAt = Number(options.expiresAt || 0);
        let disposed = false;

        function validate() {
            date.setCustomValidity('');
            time.setCustomValidity('');
            label.setCustomValidity('');
            link.setCustomValidity('');
            if (!enabled.checked) return true;
            const end = toEpoch(date.value, time.value);
            const start = createdAt || now();
            const limit = Math.min(expiresAt || start + 5 * DAY, start + 5 * DAY);
            const unchanged = originalEnd > 0 && end === originalEnd;
            if (end === null || end <= start || end >= limit || (!unchanged && end <= now())) {
                time.setCustomValidity('Choose a valid IST time before notification expiry.');
            }
            if (!value('timer_final_text') || Array.from(value('timer_final_text')).length > 60) {
                label.setCustomValidity('Enter a button label of up to 60 characters.');
            }
            if (!safeLink(value('timer_final_url'))) {
                link.setCustomValidity('Enter a valid PJMC HTTPS page URL.');
            }
            return date.validity.valid && time.validity.valid && label.validity.valid && link.validity.valid;
        }

        function render() {
            if (disposed) return;
            const active = enabled.checked;
            if (panel) panel.hidden = !active;
            preview.hidden = !active;
            if (normal) normal.hidden = active || !value('main_button_text') || !value('main_button_url');
            if (!active) return;
            const end = toEpoch(date.value, time.value);
            const completed = mode?.value === 'completed' || (end !== null && end <= now());
            preview.textContent = completed ? value('timer_final_text') || 'View result' :
                end === null ? '00 : 00 : 00' : format(end - now());
            preview.style.color = completed ?
                safeColor(value('timer_final_text_color'), '#FFFFFF') :
                safeColor(value('timer_text_color'), '#FFFFFF');
            preview.style.background = completed ?
                safeColor(value('timer_final_background'), '#15803D') :
                safeColor(value('timer_background'), '#DC2626');
            preview.style.minHeight = '40px';
            preview.style.borderRadius = '8px';
            preview.style.fontVariantNumeric = 'tabular-nums';
            preview.style.fontWeight = '700';
            preview.style.textAlign = 'center';
            preview.style.alignContent = 'center';
        }

        function refresh() {
            validate();
            render();
        }

        function submit(event) {
            if (!validate()) {
                event.preventDefault();
                form.reportValidity();
            }
        }

        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        form.addEventListener('submit', submit);
        if (mode) mode.addEventListener('change', render);
        const ticker = setInterval(() => {
            if (!document.hidden) render();
        }, 1000);
        refresh();

        return {
            refresh,
            destroy() {
                disposed = true;
                clearInterval(ticker);
                form.removeEventListener('input', refresh);
                form.removeEventListener('change', refresh);
                form.removeEventListener('submit', submit);
                if (mode) mode.removeEventListener('change', render);
            }
        };
    }

    window.PjmcTimerStudio = Object.freeze({ mount, toEpoch, format, safeColor, safeLink });
}());