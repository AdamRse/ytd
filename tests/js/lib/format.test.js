import { describe, expect, it } from 'vitest';
import { formatBytes, formatDuration, formatPercent, formatSpeed } from '../../../resources/js/lib/format.js';

// Intl insère des espaces insécables : on les normalise pour comparer.
const plain = (text) => text.replace(/[  ]/g, ' ');

describe('format', () => {
    it.each([
        [512, '512 o'],
        [1536, '1,5 ko'],
        [42 * 1024 * 1024, '42 Mo'],
        [1.5 * 1024 ** 3, '1,5 Go'],
    ])('formats %i bytes', (bytes, expected) => {
        expect(plain(formatBytes(bytes))).toBe(expected);
    });

    it('formats a speed', () => {
        expect(plain(formatSpeed(3.4 * 1024 * 1024))).toBe('3,4 Mo/s');
    });

    it.each([null, undefined, NaN, -1])('returns an empty string for %s', (value) => {
        expect(formatBytes(value)).toBe('');
        expect(formatSpeed(value)).toBe('');
        expect(formatDuration(value)).toBe('');
    });

    it.each([
        [0, '0:00'],
        [19, '0:19'],
        [75, '1:15'],
        [3725, '1:02:05'],
    ])('formats %i seconds', (seconds, expected) => {
        expect(formatDuration(seconds)).toBe(expected);
    });

    it('formats a percentage', () => {
        expect(plain(formatPercent(42.57))).toBe('42,6 %');
    });
});
