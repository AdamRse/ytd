// Page d'accueil : lien → analyse → options → progression → fichier (SPEC §Frontend).
import { HttpError, postJson } from '../lib/http.js';
import { watchProgress } from '../lib/progress.js';
import { formatBytes, formatDuration, formatPercent, formatSpeed } from '../lib/format.js';

// Dernier téléchargement lancé {id, title, thumbnail, url} : reprise après rechargement.
export const STORAGE_KEY = 'ytd.download';

export function initHome(root, {
    storage = window.sessionStorage,
    post = postJson,
    watch = watchProgress,
    reload = () => window.location.reload(),
} = {}) {
    const labels = JSON.parse(root.dataset.labels || '{}');
    const one = (selector) => root.querySelector(selector);
    const all = (selector) => [...root.querySelectorAll(selector)];

    const urlForm = one('[data-url-form]');
    const urlInput = one('[data-url-input]');
    const urlError = one('[data-url-error]');
    const probeButton = one('[data-probe-button]');
    const optionsForm = one('[data-options-form]');
    const heightSelect = one('[data-height-select]');
    const audioFormatSelect = one('[data-audio-format-select]');
    const startButton = one('[data-start-button]');
    const startError = one('[data-start-error]');
    const progressBar = one('[data-progress-bar]');
    const progressFill = one('[data-progress-fill]');
    const cancelButton = one('[data-cancel-button]');
    const cancelError = one('[data-cancel-error]');
    const retryButton = one('[data-retry-button]');

    let probe = null;
    let current = null;
    let stream = null;

    function setState(state) {
        root.dataset.currentState = state;

        for (const element of all('[data-states]')) {
            element.hidden = !element.dataset.states.split(' ').includes(state);
        }

        urlInput.disabled = probeButton.disabled = state === 'probing';

        // Clavier et lecteurs d'écran : le focus suit l'état (élément marqué data-focus dans la vue).
        one(`[data-focus~="${state}"]`)?.focus();
    }

    function showMessage(element, message) {
        element.textContent = message;
        element.hidden = message === '';
    }

    // Validation (422) : message du serveur ; autre code HTTP : message générique (celui de Laravel n'est pas traduit).
    function errorMessage(error, ...fields) {
        if (!(error instanceof HttpError)) {
            return labels.network;
        }

        const server = labels.server.replace(':status', error.status);

        return error.status === 422 ? error.firstError(...fields) || server : server;
    }

    function selectedMode() {
        return optionsForm.elements.mode.value || 'video';
    }

    function updateOptionFields() {
        const mode = selectedMode();

        for (const fields of all('[data-mode-fields]')) {
            fields.hidden = fields.dataset.modeFields !== mode;
        }

        const lossless = audioFormatSelect.dataset.lossless.split(' ');
        one('[data-audio-quality-field]').hidden = lossless.includes(audioFormatSelect.value);
    }

    function fillHeights(heights) {
        const options = [['best', labels.best], ...heights.map((height) => [String(height), labels.height.replace(':height', height)])];

        heightSelect.replaceChildren(...options.map(([value, text]) => new Option(text, value)));
    }

    // --- Analyse du lien ---

    async function analyze(event) {
        event.preventDefault();
        showMessage(urlError, '');
        setState('probing');

        try {
            probe = await post(root.dataset.probeUrl, { url: urlInput.value.trim() });
        } catch (error) {
            probe = null;
            showMessage(urlError, errorMessage(error, 'url'));
            setState('input');

            return;
        }

        showPreview();
    }

    function showPreview() {
        const thumbnail = one('[data-preview-thumbnail]');

        one('[data-preview-title]').textContent = probe.title;
        one('[data-preview-duration]').textContent = formatDuration(probe.duration);
        thumbnail.hidden = !probe.thumbnail;
        thumbnail.src = probe.thumbnail ?? '';

        one('[data-youtube-options]').hidden = !probe.isYoutube;
        one('[data-default-format]').hidden = probe.isYoutube;
        fillHeights(probe.heights ?? []);
        updateOptionFields();
        showMessage(startError, '');
        startButton.disabled = false;
        setState('preview');
    }

    // --- Démarrage ---

    function collectOptions() {
        if (!probe.isYoutube) {
            return {};
        }

        const fields = optionsForm.elements;
        const mode = selectedMode();

        return mode === 'audio'
            ? { mode, audio_format: fields.audio_format.value, audio_quality: fields.audio_quality.value }
            : { mode, height: fields.height.value, container: fields.container.value };
    }

    async function start(event) {
        event.preventDefault();
        showMessage(startError, '');
        startButton.disabled = true;

        let download;

        try {
            download = await post(root.dataset.downloadsUrl, { token: probe.token, options: collectOptions() });
        } catch (error) {
            showMessage(startError, errorMessage(error, 'options', 'token'));
            startButton.disabled = false;

            return;
        }

        current = { id: download.id, title: probe.title, thumbnail: probe.thumbnail, url: urlInput.value.trim() };
        storage.setItem(STORAGE_KEY, JSON.stringify(current));
        follow();
    }

    // --- Progression ---

    function downloadUrl(suffix) {
        return `${root.dataset.downloadsUrl}/${current.id}/${suffix}`;
    }

    function follow() {
        one('[data-progress-title]').textContent = current.title ?? '';
        cancelButton.disabled = false;
        showMessage(cancelError, '');
        renderProgress({ status: 'queued', progress: null });
        setState('progress');

        stream?.close();
        stream = watch(downloadUrl('events'), {
            onProgress: renderProgress,
            onTerminal: finish,
            onClosed: () => {
                // Téléchargement inconnu ou session expirée : on repart de zéro.
                storage.removeItem(STORAGE_KEY);
                reload();
            },
        });
    }

    function renderProgress({ status, progress, speed = null, eta = null }) {
        one('[data-progress-status]').textContent = labels.status?.[status] ?? '';

        const indeterminate = progress === null || progress === undefined;
        progressFill.style.width = indeterminate ? '100%' : `${progress}%`;
        progressFill.classList.toggle('animate-pulse', indeterminate);

        if (indeterminate) {
            progressBar.removeAttribute('aria-valuenow');
        } else {
            progressBar.setAttribute('aria-valuenow', String(Math.round(progress)));
        }

        const details = [
            indeterminate ? '' : formatPercent(progress),
            formatSpeed(speed),
            eta === null ? '' : labels.eta.replace(':eta', formatDuration(eta)),
        ];
        one('[data-progress-details]').textContent = details.filter(Boolean).join(' · ');
    }

    function finish(status, data) {
        stream = null;

        if (status === 'done') {
            one('[data-download-link]').setAttribute('href', data.downloadUrl);
            one('[data-done-file]').textContent = [data.fileName, formatBytes(data.size)].filter(Boolean).join(' · ');
            setState('done');

            return;
        }

        showMessage(one('[data-error-message]'), status === 'cancelled' ? labels.cancelled : (data.error || labels.failed));
        setState('error');
    }

    async function cancel() {
        cancelButton.disabled = true;
        showMessage(cancelError, '');

        try {
            // Le flux SSE annonce ensuite l'état « cancelled ».
            await post(downloadUrl('cancel'));
        } catch (error) {
            showMessage(cancelError, errorMessage(error));
            cancelButton.disabled = false;
        }
    }

    // --- Fin ---

    function retry() {
        if (probe !== null) {
            // Même aperçu, options conservées.
            showMessage(startError, '');
            startButton.disabled = false;
            setState('preview');

            return;
        }

        // Après rechargement, l'analyse n'est plus en mémoire : retour au lien.
        urlInput.value = current?.url ?? '';
        setState('input');
    }

    function reset() {
        stream?.close();
        stream = null;
        storage.removeItem(STORAGE_KEY);
        probe = null;
        current = null;
        optionsForm.reset();
        urlInput.value = '';
        showMessage(urlError, '');
        setState('input');
    }

    urlForm.addEventListener('submit', analyze);
    optionsForm.addEventListener('submit', start);
    optionsForm.addEventListener('change', updateOptionFields);
    cancelButton.addEventListener('click', cancel);
    retryButton.addEventListener('click', retry);
    for (const button of all('[data-new-button]')) {
        button.addEventListener('click', reset);
    }

    try {
        current = JSON.parse(storage.getItem(STORAGE_KEY) ?? 'null');
    } catch {
        current = null;
    }

    if (current?.id) {
        follow();
    } else {
        current = null;
        setState('input');
    }
}
