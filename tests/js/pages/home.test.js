import { beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError } from '../../../resources/js/lib/http.js';
import { STORAGE_KEY, initHome } from '../../../resources/js/pages/home.js';

// Reprend les hooks data-* des vues resources/views/home.blade.php et components/home/*.
const LABELS = {
    best: 'Meilleure',
    height: ':heightp',
    eta: 'reste :eta',
    network: 'Erreur réseau',
    server: 'Erreur serveur :status',
    cancelled: 'Annulé.',
    failed: 'Échec.',
    status: { queued: 'En attente', running: 'Téléchargement', processing: 'Finalisation', done: 'Terminé' },
};

const FIXTURE = `
<div data-home data-probe-url="/probe" data-downloads-url="/downloads" data-labels='${JSON.stringify(LABELS)}'>
  <form data-states="input probing preview" data-url-form>
    <input data-url-input data-focus="input" name="url"><button type="submit" data-probe-button>Analyser</button>
    <p data-url-error hidden></p>
  </form>
  <div data-states="probing" hidden tabindex="-1" data-focus="probing"></div>
  <section data-states="preview" hidden>
    <img data-preview-thumbnail hidden><h2 data-preview-title tabindex="-1" data-focus="preview"></h2><p data-preview-duration></p>
    <form data-options-form>
      <fieldset data-youtube-options>
        <input type="radio" name="mode" value="video" checked><input type="radio" name="mode" value="audio">
        <div data-mode-fields="video">
          <select name="height" data-height-select></select>
          <select name="container"><option value="mp4">MP4</option><option value="webm">WEBM</option></select>
        </div>
        <div data-mode-fields="audio" hidden>
          <select name="audio_format" data-audio-format-select data-lossless="flac wav">
            <option value="mp3">MP3</option><option value="flac">FLAC</option>
          </select>
          <div data-audio-quality-field><select name="audio_quality"><option value="best">Meilleure</option><option value="192">192</option></select></div>
        </div>
      </fieldset>
      <p data-default-format hidden></p>
      <p data-start-error hidden></p>
      <button type="submit" data-start-button>Télécharger</button>
    </form>
  </section>
  <section data-states="progress" hidden>
    <p data-progress-title></p>
    <div role="progressbar" data-progress-bar><div data-progress-fill></div></div>
    <span data-progress-status></span><span data-progress-details></span>
    <p data-cancel-error hidden></p>
    <button type="button" data-cancel-button data-focus="progress">Annuler</button>
  </section>
  <section data-states="done" hidden>
    <p data-done-file></p><a href="#" data-download-link data-focus="done">Télécharger</a><button type="button" data-new-button>Nouveau</button>
  </section>
  <section data-states="error" hidden>
    <p data-error-message></p><button type="button" data-retry-button data-focus="error">Réessayer</button><button type="button" data-new-button>Nouveau</button>
  </section>
</div>`;

const YOUTUBE = { token: 'tok', title: 'Ma vidéo', thumbnail: 'https://i.ytimg.com/t.jpg', duration: 75, isYoutube: true, heights: [1080, 720] };
const OTHER = { token: 'tok2', title: 'Autre', thumbnail: null, duration: null, isYoutube: false, heights: [] };

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));
const $ = (selector) => document.querySelector(selector);
const visible = () => [...document.querySelectorAll('[data-states]')].filter((el) => !el.hidden).map((el) => el.dataset.states);

let deps;
let watcher;

function setup(stored = null) {
    document.body.innerHTML = FIXTURE;
    const storage = new Map(stored ? [[STORAGE_KEY, JSON.stringify(stored)]] : []);
    watcher = { close: vi.fn() };
    deps = {
        storage: { getItem: (k) => storage.get(k) ?? null, setItem: (k, v) => storage.set(k, v), removeItem: (k) => storage.delete(k), map: storage },
        post: vi.fn(),
        watch: vi.fn(() => watcher),
        reload: vi.fn(),
    };
    initHome($('[data-home]'), deps);
}

const root = () => $('[data-home]');
const handlers = () => deps.watch.mock.calls.at(-1)[1];

async function analyze(url = 'https://youtu.be/x', result = YOUTUBE) {
    deps.post.mockResolvedValueOnce(result);
    $('[data-url-input]').value = `  ${url} `;
    $('[data-url-form]').dispatchEvent(new Event('submit', { cancelable: true }));
    await flush();
}

async function startDownload(response = { id: '01abc', status: 'queued' }) {
    deps.post.mockResolvedValueOnce(response);
    $('[data-options-form]').dispatchEvent(new Event('submit', { cancelable: true }));
    await flush();
}

function choose(name, value) {
    const form = $('[data-options-form]');
    if (name === 'mode') {
        form.querySelector(`input[name=mode][value=${value}]`).checked = true;
    } else {
        form.elements[name].value = value;
    }
    form.dispatchEvent(new Event('change', { bubbles: true }));
}

describe('home page', () => {
    beforeEach(() => setup());

    it('starts in the input state', () => {
        expect(root().dataset.currentState).toBe('input');
        expect(visible()).toEqual(['input probing preview']);
    });

    it('shows the spinner and disables the field while probing', () => {
        deps.post.mockReturnValueOnce(new Promise(() => {}));
        $('[data-url-form]').dispatchEvent(new Event('submit', { cancelable: true }));

        expect(root().dataset.currentState).toBe('probing');
        expect(visible()).toEqual(['input probing preview', 'probing']);
        expect($('[data-url-input]').disabled).toBe(true);
    });

    it('probes the trimmed url and shows the preview', async () => {
        await analyze();

        expect(deps.post).toHaveBeenCalledWith('/probe', { url: 'https://youtu.be/x' });
        expect(root().dataset.currentState).toBe('preview');
        expect($('[data-preview-title]').textContent).toBe('Ma vidéo');
        expect($('[data-preview-duration]').textContent).toBe('1:15');
        expect($('[data-preview-thumbnail]').hidden).toBe(false);
        expect($('[data-preview-thumbnail]').getAttribute('src')).toBe(YOUTUBE.thumbnail);
        expect([...$('[data-height-select]').options].map((o) => [o.value, o.text]))
            .toEqual([['best', 'Meilleure'], ['1080', '1080p'], ['720', '720p']]);
        expect($('[data-youtube-options]').hidden).toBe(false);
        expect($('[data-default-format]').hidden).toBe(true);
        expect($('[data-url-input]').disabled).toBe(false);
    });

    it('hides the options for other sites', async () => {
        await analyze('https://vimeo.com/1', OTHER);

        expect($('[data-youtube-options]').hidden).toBe(true);
        expect($('[data-default-format]').hidden).toBe(false);
        expect($('[data-preview-thumbnail]').hidden).toBe(true);
    });

    it('shows the probe error under the field', async () => {
        deps.post.mockRejectedValueOnce(new HttpError(422, 'Lien invalide.', { url: ['Lien invalide.'] }));
        $('[data-url-form]').dispatchEvent(new Event('submit', { cancelable: true }));
        await flush();

        expect(root().dataset.currentState).toBe('input');
        expect($('[data-url-error]').hidden).toBe(false);
        expect($('[data-url-error]').textContent).toBe('Lien invalide.');
    });

    it('shows a network message when the request fails', async () => {
        deps.post.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        $('[data-url-form]').dispatchEvent(new Event('submit', { cancelable: true }));
        await flush();

        expect($('[data-url-error]').textContent).toBe('Erreur réseau');
    });

    it.each([500, 404, 429])('shows a generic message with the code for a non-validation HTTP error (%i)', async (status) => {
        deps.post.mockRejectedValueOnce(new HttpError(status, 'Server Error'));
        $('[data-url-form]').dispatchEvent(new Event('submit', { cancelable: true }));
        await flush();

        expect($('[data-url-error]').textContent).toBe(`Erreur serveur ${status}`);
    });

    it('falls back to the generic message for a validation error without message', async () => {
        await analyze();
        deps.post.mockRejectedValueOnce(new HttpError(422, ''));
        $('[data-options-form]').dispatchEvent(new Event('submit', { cancelable: true }));
        await flush();

        expect($('[data-start-error]').textContent).toBe('Erreur serveur 422');
    });

    it('moves the focus with each state', async () => {
        expect(document.activeElement).toBe($('[data-url-input]'));

        deps.post.mockReturnValueOnce(new Promise(() => {}));
        $('[data-url-form]').dispatchEvent(new Event('submit', { cancelable: true }));
        expect(document.activeElement).toBe($('[data-states=probing]'));

        setup();
        await analyze();
        expect(document.activeElement).toBe($('[data-preview-title]'));

        await startDownload();
        expect(document.activeElement).toBe($('[data-cancel-button]'));

        handlers().onTerminal('failed', { status: 'failed', error: 'x' });
        expect(document.activeElement).toBe($('[data-retry-button]'));

        $('[data-retry-button]').click();
        await startDownload();
        handlers().onTerminal('done', { status: 'done', downloadUrl: '/f', fileName: 'a.mp4', size: 1 });
        expect(document.activeElement).toBe($('[data-download-link]'));

        document.querySelectorAll('[data-new-button]')[0].click();
        expect(document.activeElement).toBe($('[data-url-input]'));
    });

    it('toggles the option fields by mode and hides the quality for lossless formats', async () => {
        await analyze();
        const video = $('[data-mode-fields=video]');
        const audio = $('[data-mode-fields=audio]');
        const quality = $('[data-audio-quality-field]');

        expect([video.hidden, audio.hidden]).toEqual([false, true]);

        choose('mode', 'audio');
        expect([video.hidden, audio.hidden, quality.hidden]).toEqual([true, false, false]);

        choose('audio_format', 'flac');
        expect(quality.hidden).toBe(true);

        choose('mode', 'video');
        expect([video.hidden, audio.hidden]).toEqual([false, true]);
    });

    it.each([
        ['video', () => choose('height', '720'), { mode: 'video', height: '720', container: 'mp4' }],
        ['audio', () => { choose('mode', 'audio'); choose('audio_quality', '192'); }, { mode: 'audio', audio_format: 'mp3', audio_quality: '192' }],
    ])('starts a %s download with the selected options', async (_mode, select, options) => {
        await analyze();
        select();
        await startDownload();

        expect(deps.post).toHaveBeenLastCalledWith('/downloads', { token: 'tok', options });
    });

    it('sends no options for other sites', async () => {
        await analyze('https://vimeo.com/1', OTHER);
        await startDownload();

        expect(deps.post).toHaveBeenLastCalledWith('/downloads', { token: 'tok2', options: {} });
    });

    it('follows the progress after starting and remembers the download', async () => {
        await analyze();
        await startDownload();

        expect(root().dataset.currentState).toBe('progress');
        expect(deps.watch).toHaveBeenCalledWith('/downloads/01abc/events', expect.any(Object));
        expect(JSON.parse(deps.storage.map.get(STORAGE_KEY)))
            .toEqual({ id: '01abc', title: 'Ma vidéo', thumbnail: YOUTUBE.thumbnail, url: 'https://youtu.be/x' });
        expect($('[data-progress-title]').textContent).toBe('Ma vidéo');
        expect($('[data-progress-status]').textContent).toBe('En attente');
        expect($('[data-progress-bar]').hasAttribute('aria-valuenow')).toBe(false);
    });

    it('shows the start error in the preview', async () => {
        await analyze();
        deps.post.mockRejectedValueOnce(new HttpError(422, 'Trop gros', { options: ['Trop gros (2048 Mo)'] }));
        $('[data-options-form]').dispatchEvent(new Event('submit', { cancelable: true }));
        await flush();

        expect(root().dataset.currentState).toBe('preview');
        expect($('[data-start-error]').textContent).toBe('Trop gros (2048 Mo)');
        expect($('[data-start-button]').disabled).toBe(false);
    });

    it('renders progress values', async () => {
        await analyze();
        await startDownload();

        handlers().onProgress({ status: 'running', progress: 42.5, speed: 2 * 1024 * 1024, eta: 75 });

        const details = $('[data-progress-details]').textContent.replace(/[  ]/g, ' ');
        expect($('[data-progress-status]').textContent).toBe('Téléchargement');
        expect($('[data-progress-bar]').getAttribute('aria-valuenow')).toBe('43');
        expect($('[data-progress-fill]').style.width).toBe('42.5%');
        expect(details).toBe('42,5 % · 2 Mo/s · reste 1:15');

        handlers().onProgress({ status: 'processing', progress: null, speed: null, eta: null });
        expect($('[data-progress-status]').textContent).toBe('Finalisation');
        expect($('[data-progress-bar]').hasAttribute('aria-valuenow')).toBe(false);
        expect($('[data-progress-fill]').classList.contains('animate-pulse')).toBe(true);
    });

    it('cancels the download', async () => {
        await analyze();
        await startDownload();
        deps.post.mockResolvedValueOnce({ id: '01abc', status: 'running' });

        $('[data-cancel-button]').click();
        await flush();

        expect(deps.post).toHaveBeenLastCalledWith('/downloads/01abc/cancel');
        expect($('[data-cancel-button]').disabled).toBe(true);

        handlers().onTerminal('cancelled', { status: 'cancelled' });
        expect(root().dataset.currentState).toBe('error');
        expect($('[data-error-message]').textContent).toBe('Annulé.');
    });

    it('re-enables cancel when the request fails', async () => {
        await analyze();
        await startDownload();
        deps.post.mockRejectedValueOnce(new TypeError('offline'));

        $('[data-cancel-button]').click();
        await flush();

        expect($('[data-cancel-button]').disabled).toBe(false);
        expect($('[data-cancel-error]').hidden).toBe(false);
        expect($('[data-cancel-error]').textContent).toBe('Erreur réseau');
    });

    it('clears the cancel error on a new attempt', async () => {
        await analyze();
        await startDownload();
        deps.post.mockRejectedValueOnce(new TypeError('offline'));
        $('[data-cancel-button]').click();
        await flush();

        deps.post.mockReturnValueOnce(new Promise(() => {}));
        $('[data-cancel-button]').click();

        expect($('[data-cancel-error]').hidden).toBe(true);
    });

    it('shows the download button when done', async () => {
        await analyze();
        await startDownload();

        handlers().onTerminal('done', { status: 'done', downloadUrl: '/downloads/01abc/file', fileName: 'Ma vidéo.mp4', size: 42 * 1024 * 1024 });

        expect(root().dataset.currentState).toBe('done');
        expect($('[data-download-link]').getAttribute('href')).toBe('/downloads/01abc/file');
        expect($('[data-done-file]').textContent.replace(/[  ]/g, ' ')).toBe('Ma vidéo.mp4 · 42 Mo');
    });

    it('shows the server error when the download fails, then retries from the preview', async () => {
        await analyze();
        choose('height', '720');
        await startDownload();

        handlers().onTerminal('failed', { status: 'failed', error: 'Vidéo privée.' });
        expect(root().dataset.currentState).toBe('error');
        expect($('[data-error-message]').textContent).toBe('Vidéo privée.');

        $('[data-retry-button]').click();
        expect(root().dataset.currentState).toBe('preview');
        expect($('[data-options-form]').elements.height.value).toBe('720');
    });

    it('uses a generic message for a failure without error', async () => {
        await analyze();
        await startDownload();

        handlers().onTerminal('failed', { status: 'failed', error: null });
        expect($('[data-error-message]').textContent).toBe('Échec.');
    });

    it('starts over with a new download', async () => {
        await analyze();
        await startDownload();
        handlers().onTerminal('done', { status: 'done', downloadUrl: '/f', fileName: 'a.mp4', size: 1 });

        document.querySelectorAll('[data-new-button]')[0].click();

        expect(root().dataset.currentState).toBe('input');
        expect($('[data-url-input]').value).toBe('');
        expect(deps.storage.map.has(STORAGE_KEY)).toBe(false);
    });
});

describe('home page resume', () => {
    const stored = { id: '01old', title: 'Reprise', thumbnail: null, url: 'https://youtu.be/old' };

    it('resumes the stored download after a reload', () => {
        setup(stored);

        expect(root().dataset.currentState).toBe('progress');
        expect(deps.watch).toHaveBeenCalledWith('/downloads/01old/events', expect.any(Object));
        expect($('[data-progress-title]').textContent).toBe('Reprise');
    });

    it('retries from the url field when the probe is no longer in memory', () => {
        setup(stored);
        handlers().onTerminal('failed', { status: 'failed', error: 'Erreur' });

        $('[data-retry-button]').click();

        expect(root().dataset.currentState).toBe('input');
        expect($('[data-url-input]').value).toBe('https://youtu.be/old');
    });

    it('forgets the download and reloads when the stream is refused', () => {
        setup(stored);

        handlers().onClosed();

        expect(deps.storage.map.has(STORAGE_KEY)).toBe(false);
        expect(deps.reload).toHaveBeenCalledOnce();
    });

    it('ignores invalid stored data', () => {
        document.body.innerHTML = FIXTURE;
        const storage = { getItem: () => '{oops', setItem: vi.fn(), removeItem: vi.fn() };
        const watch = vi.fn();

        initHome($('[data-home]'), { storage, post: vi.fn(), watch, reload: vi.fn() });

        expect(root().dataset.currentState).toBe('input');
        expect(watch).not.toHaveBeenCalled();
    });
});
