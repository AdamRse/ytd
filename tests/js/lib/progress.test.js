import { beforeEach, describe, expect, it, vi } from 'vitest';
import { watchProgress } from '../../../resources/js/lib/progress.js';
import { FakeEventSource } from '../fakes.js';

describe('watchProgress', () => {
    let handlers;

    beforeEach(() => {
        FakeEventSource.instances = [];
        handlers = { onProgress: vi.fn(), onTerminal: vi.fn(), onClosed: vi.fn() };
    });

    it('opens the stream and forwards progress events', () => {
        watchProgress('/downloads/1/events', handlers, FakeEventSource);
        const source = FakeEventSource.last();

        source.emit('progress', { status: 'running', progress: 42 });

        expect(source.url).toBe('/downloads/1/events');
        expect(handlers.onProgress).toHaveBeenCalledWith({ status: 'running', progress: 42 });
        expect(source.readyState).not.toBe(FakeEventSource.CLOSED);
    });

    it.each(['done', 'failed', 'cancelled'])('closes on the terminal %s event', (status) => {
        watchProgress('/e', handlers, FakeEventSource);
        const source = FakeEventSource.last();

        source.emit(status, { status, downloadUrl: '/f' });

        expect(handlers.onTerminal).toHaveBeenCalledWith(status, { status, downloadUrl: '/f' });
        expect(source.readyState).toBe(FakeEventSource.CLOSED);
    });

    it('ignores errors while the browser reconnects', () => {
        watchProgress('/e', handlers, FakeEventSource);

        FakeEventSource.last().emit('error');

        expect(handlers.onClosed).not.toHaveBeenCalled();
    });

    it('reports a stream refused by the server', () => {
        watchProgress('/e', handlers, FakeEventSource);
        const source = FakeEventSource.last();

        source.readyState = FakeEventSource.CLOSED;
        source.emit('error');

        expect(handlers.onClosed).toHaveBeenCalledOnce();
    });

    it('can be closed by the caller', () => {
        const watcher = watchProgress('/e', handlers, FakeEventSource);

        watcher.close();

        expect(FakeEventSource.last().readyState).toBe(FakeEventSource.CLOSED);
    });
});
