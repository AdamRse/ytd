// Requêtes JSON vers l'application : jeton CSRF, rechargement si la session a expiré.

export class HttpError extends Error {
    constructor(status, message, errors = {}) {
        super(message);
        this.name = 'HttpError';
        this.status = status;
        this.errors = errors;
    }

    // Premier message de validation pour l'un des champs donnés, sinon le message général.
    firstError(...fields) {
        for (const field of fields) {
            const messages = this.errors[field];
            if (Array.isArray(messages) && messages.length > 0) {
                return messages[0];
            }
        }

        return this.message;
    }
}

export function csrfToken(doc = document) {
    return doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

// 401 (session non autorisée) et 419 (jeton CSRF expiré) : la page est rechargée → écran de connexion.
const RELOAD_STATUSES = [401, 419];

export async function postJson(url, body = {}, { reload = () => window.location.reload() } = {}) {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(body),
    });

    const data = await response.json().catch(() => ({}));

    if (RELOAD_STATUSES.includes(response.status)) {
        reload();
    }

    if (!response.ok) {
        throw new HttpError(response.status, data.message ?? '', data.errors ?? {});
    }

    return data;
}
