// Mise en forme des tailles, débits et durées (unités localisées par Intl, sans texte en dur).

const LOCALE = 'fr';
const UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];

function scale(bytes) {
    let value = bytes;
    let index = 0;

    while (value >= 1024 && index < UNITS.length - 1) {
        value /= 1024;
        index++;
    }

    return { value, unit: UNITS[index] };
}

function formatUnit(bytes, suffix = '') {
    if (typeof bytes !== 'number' || !Number.isFinite(bytes) || bytes < 0) {
        return '';
    }

    const { value, unit } = scale(bytes);

    return new Intl.NumberFormat(LOCALE, {
        style: 'unit',
        unit: unit + suffix,
        unitDisplay: 'short',
        maximumFractionDigits: value < 10 && unit !== 'byte' ? 1 : 0,
    }).format(value);
}

export function formatBytes(bytes) {
    return formatUnit(bytes);
}

export function formatSpeed(bytesPerSecond) {
    return formatUnit(bytesPerSecond, '-per-second');
}

// 75 → « 1:15 », 3725 → « 1:02:05 ».
export function formatDuration(seconds) {
    if (typeof seconds !== 'number' || !Number.isFinite(seconds) || seconds < 0) {
        return '';
    }

    const total = Math.round(seconds);
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const secs = String(total % 60).padStart(2, '0');

    return hours > 0 ? `${hours}:${String(minutes).padStart(2, '0')}:${secs}` : `${minutes}:${secs}`;
}

export function formatPercent(percent) {
    return new Intl.NumberFormat(LOCALE, { style: 'percent', maximumFractionDigits: 1 }).format(percent / 100);
}
