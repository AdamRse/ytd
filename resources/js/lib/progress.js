// Suivi d'un téléchargement via le flux SSE /downloads/{id}/events (SPEC §SSE).

export const TERMINAL_EVENTS = ['done', 'failed', 'cancelled'];

/**
 * onProgress(data) à chaque changement ; onTerminal(status, data) puis fermeture ;
 * onClosed() si le serveur refuse le flux (401, 404…) : le navigateur ne se reconnectera pas.
 */
export function watchProgress(url, { onProgress = () => {}, onTerminal = () => {}, onClosed = () => {} } = {}, EventSourceImpl = globalThis.EventSource) {
    const source = new EventSourceImpl(url);
    const parse = (event) => JSON.parse(event.data);

    source.addEventListener('progress', (event) => onProgress(parse(event)));

    for (const status of TERMINAL_EVENTS) {
        source.addEventListener(status, (event) => {
            source.close();
            onTerminal(status, parse(event));
        });
    }

    // Fin de connexion normale (limite de durée) : le navigateur se reconnecte seul (état CONNECTING).
    source.addEventListener('error', () => {
        if (source.readyState === EventSourceImpl.CLOSED) {
            onClosed();
        }
    });

    return { close: () => source.close() };
}
