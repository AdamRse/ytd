import { describe, expect, it } from 'vitest';

describe('js test setup', () => {
    it('provides a DOM', () => {
        document.body.innerHTML = '<div data-test="ok"></div>';
        expect(document.querySelector('[data-test]').dataset.test).toBe('ok');
    });
});
