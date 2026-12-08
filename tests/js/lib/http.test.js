import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError, csrfToken, postJson } from '../../../resources/js/lib/http.js';

function jsonResponse(status, body) {
    return { status, ok: status >= 200 && status < 300, json: () => Promise.resolve(body) };
}

describe('postJson', () => {
    let fetchMock;

    beforeEach(() => {
        document.head.innerHTML = '<meta name="csrf-token" content="tok123">';
        fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
    });

    it('reads the CSRF token from the meta tag', () => {
        expect(csrfToken()).toBe('tok123');
    });

    it('posts JSON with the CSRF header and returns the body', async () => {
        fetchMock.mockResolvedValue(jsonResponse(201, { id: 'abc' }));

        await expect(postJson('/downloads', { token: 't' })).resolves.toEqual({ id: 'abc' });

        const [url, init] = fetchMock.mock.calls[0];
        expect(url).toBe('/downloads');
        expect(init.method).toBe('POST');
        expect(init.headers['X-CSRF-TOKEN']).toBe('tok123');
        expect(init.headers.Accept).toBe('application/json');
        expect(init.headers['Content-Type']).toBe('application/json');
        expect(JSON.parse(init.body)).toEqual({ token: 't' });
    });

    it('throws an HttpError with the validation errors', async () => {
        fetchMock.mockResolvedValue(jsonResponse(422, { message: 'Lien invalide', errors: { url: ['Lien invalide'] } }));

        const error = await postJson('/probe', { url: 'x' }).catch((e) => e);

        expect(error).toBeInstanceOf(HttpError);
        expect(error.status).toBe(422);
        expect(error.message).toBe('Lien invalide');
        expect(error.firstError('options', 'url')).toBe('Lien invalide');
    });

    it('falls back to the general message when no field matches', () => {
        expect(new HttpError(422, 'Général', { other: ['x'] }).firstError('url')).toBe('Général');
    });

    it('tolerates a non JSON error body', async () => {
        fetchMock.mockResolvedValue({ status: 500, ok: false, json: () => Promise.reject(new SyntaxError()) });

        const error = await postJson('/probe').catch((e) => e);

        expect(error).toBeInstanceOf(HttpError);
        expect(error.status).toBe(500);
        expect(error.message).toBe('');
    });

    it.each([401, 419])('reloads the page on %i', async (status) => {
        fetchMock.mockResolvedValue(jsonResponse(status, { message: 'Session expirée' }));
        const reload = vi.fn();

        await expect(postJson('/probe', {}, { reload })).rejects.toBeInstanceOf(HttpError);
        expect(reload).toHaveBeenCalledOnce();
    });

    it('does not reload on other errors', async () => {
        fetchMock.mockResolvedValue(jsonResponse(422, { message: 'x' }));
        const reload = vi.fn();

        await postJson('/probe', {}, { reload }).catch(() => {});
        expect(reload).not.toHaveBeenCalled();
    });

    it('propagates network failures', async () => {
        fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));

        await expect(postJson('/probe')).rejects.toBeInstanceOf(TypeError);
    });
});
