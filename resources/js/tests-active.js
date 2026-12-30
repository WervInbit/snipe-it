import * as bootstrap from 'bootstrap';
import createCheckSaver, {
    CHANGED,
    FAILED,
    INVALID,
    OFFLINE,
    REFUSED,
    SIGNED_OUT,
} from './utils/check-saver.js';
import { newKey, preparePhoto } from './utils/photos.js';
import sendForm from './utils/send-form.js';

if (!window.bootstrap) {
    window.bootstrap = bootstrap;
}

const config = window.TestsActiveConfig || {};
const getBootstrapNamespace = () => window.bootstrap || bootstrap || null;
const getJquery = () => window.jQuery || window.$ || null;

const createModalController = (element) => {
    if (!element) return null;
    const bootstrapNs = getBootstrapNamespace();
    if (bootstrapNs?.Modal && typeof bootstrapNs.Modal === 'function') {
        try {
            return new bootstrapNs.Modal(element);
        } catch (error) {
            console.warn('Failed to instantiate bootstrap.Modal, falling back to jQuery plugin', error);
        }
    }

    const $ = getJquery();
    if ($?.fn?.modal) {
        const $el = $(element);
        return {
            show: () => $el.modal('show'),
            hide: () => $el.modal('hide'),
        };
    }

    return null;
};

const getCollapseController = (element) => {
    if (!element) return null;
    const bootstrapNs = getBootstrapNamespace();
    if (bootstrapNs?.Collapse?.getOrCreateInstance) {
        return bootstrapNs.Collapse.getOrCreateInstance(element, { toggle: false });
    }

    const $ = getJquery();
    if ($?.fn?.collapse) {
        const $el = $(element);
        return {
            toggle: () => $el.collapse('toggle'),
            show: () => $el.collapse('show'),
            hide: () => $el.collapse('hide'),
        };
    }

    return null;
};

const bootTestsActiveUI = () => {
    if (window.TestsActiveUIBootstrapped || !config.runId) {
        return;
    }

    const grid = document.getElementById('testGrid');
    if (!grid) {
        return;
    }

    window.TestsActiveUIBootstrapped = true;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    let openDrawerId = null;

    const photoDeleteModalEl = document.getElementById('photoDeleteModal');
    const photoDeleteModal = createModalController(photoDeleteModalEl);
    const photoViewerModalEl = document.getElementById('photoViewerModal');
    const photoViewerModal = createModalController(photoViewerModalEl);
    const viewerImg = document.getElementById('viewerImg');
    const deleteConfirmBtn = document.getElementById('confirmPhotoDeleteBtn');
    const deleteError = photoDeleteModalEl?.querySelector('[data-photo-delete-error]');
    let deleteContext = null;

    const completeBtn = document.getElementById('tests-complete-btn');
    const completeHelp = document.getElementById('tests-complete-help');
    const completeConfirmModalEl = document.getElementById('testsCompleteConfirmModal');
    const completeConfirmModal = createModalController(completeConfirmModalEl);
    const completeConfirmContinue = document.getElementById('testsCompleteConfirmContinue');
    const completeConfirmFailedBlock = completeConfirmModalEl?.querySelector('[data-tests-complete-failed-block]');
    const completeConfirmFailedList = completeConfirmModalEl?.querySelector('[data-tests-complete-failed]');
    const completeConfirmIncompleteBlock = completeConfirmModalEl?.querySelector('[data-tests-complete-incomplete-block]');
    const completeConfirmIncompleteList = completeConfirmModalEl?.querySelector('[data-tests-complete-incomplete]');

    const messages = config.messages || {};
    const confirmPrompt = messages.completeConfirmPrompt ?? '';
    const confirmFailedLabel = messages.completeConfirmFailed ?? '';
    const confirmIncompleteLabel = messages.completeConfirmIncomplete ?? '';

    const cards = Array.from(grid.querySelectorAll('[data-result-id]'));
    const cardFor = (id) => cards.find((card) => card.dataset.resultId === id);
    const noteFieldOf = (card) => card.querySelector('textarea[data-bind="note"]');

    const sendUpdate = (resultId, fields, options = {}) => {
        const formData = new FormData();
        Object.entries(fields).forEach(([name, value]) => formData.set(name, value));
        formData.set('entered_by', config.userId ?? '');

        return sendForm(config.endpoints.partialUpdate.replace('RESULT_ID', resultId), formData, {
            token: csrfToken,
            ...options,
        });
    };

    // Per person and per tab: a colleague on the same device must not send these.
    const storeKey = `tests.unsaved.${config.userId}.${config.runId}`;
    const readStore = () => {
        try {
            return JSON.parse(window.sessionStorage.getItem(storeKey)) || {};
        } catch {
            return {};
        }
    };
    const store = {
        read: (id) => readStore()[id],
        write: (id, value) => {
            const all = readStore();
            if (!value && !(id in all)) return;
            if (value) {
                all[id] = value;
            } else {
                delete all[id];
            }
            try {
                window.sessionStorage.setItem(storeKey, JSON.stringify(all));
            } catch {
                // Without storage everything still stays on the page itself.
            }
        },
    };

    let preparingPhotos = 0;
    const saver = createCheckSaver({
        send: (id, job) => (job.photo
            ? sendUpdate(id, { photo: job.photo.file, photo_key: job.photo.key }, { timeout: 120000 })
            // Also goes through when the page is closed right after a tap.
            : sendUpdate(id, job.fields, { keepalive: true })),
        onChange: (id) => {
            renderCard(cardFor(id));
            renderUnsaved();
            refreshCompletionState();
        },
        onSaved: (id, job, data) => {
            const card = cardFor(id);
            if (job.photo && data.photo) {
                const gallery = card.querySelector('[data-photo-gallery]');
                gallery?.appendChild(createPhotoThumb(data.photo));
                setPhotoIndicator(card, ensurePhotoEmptyState(gallery));
            } else if (job.fields && 'note' in job.fields) {
                applyNoteSavedTimestamp(noteFieldOf(card));
            }
        },
        store,
    });

    const applyLayout = (enabled) => {
        if (!grid) return;
        if (enabled) {
            grid.classList.add('compact-2col');
            grid.dataset.mode = 'two';
        } else {
            grid.classList.remove('compact-2col');
            grid.dataset.mode = 'one';
        }
    };

    const layoutKey = config.layoutKey || 'tests.layout.twoCol';
    const readLayoutPref = () => {
        try {
            return window.localStorage.getItem(layoutKey) === '1';
        } catch {
            return false;
        }
    };
    const writeLayoutPref = (enabled) => {
        try {
            window.localStorage.setItem(layoutKey, enabled ? '1' : '0');
        } catch {
            // ignore storage failures
        }
    };

    const twoColChk = document.getElementById('twoColChk');
    const toggleTwoColBtn = document.getElementById('toggleTwoCol');
    const initialTwoCol = readLayoutPref();
    if (twoColChk) {
        twoColChk.checked = initialTwoCol;
    }
    applyLayout(initialTwoCol);

    toggleTwoColBtn?.addEventListener('click', () => {
        const enabled = !(twoColChk?.checked ?? false);
        if (twoColChk) {
            twoColChk.checked = enabled;
        }
        applyLayout(enabled);
        writeLayoutPref(enabled);
    });

    function refreshCompletionState() {
        if (!completeBtn) return;
        const states = cards.map((card) => saver.state(card.dataset.resultId));
        const open = cards.some((card, index) => card.dataset.counts === '1' && states[index].saved.status === 'nvt');
        let help = open ? messages.completeRequiredFirst : messages.completeReady;
        if (states.some((state) => state.unsaved && state.reason !== null)) {
            help = messages.completeUnsaved;
        } else if (preparingPhotos > 0 || states.some((state) => state.unsaved)) {
            help = messages.completeWaitingForSaves;
        }
        const ready = help === messages.completeReady;
        completeBtn.disabled = !ready;
        completeBtn.classList.toggle('disabled', !ready);
        if (completeHelp) {
            completeHelp.textContent = help;
        }
    }

    const renderCard = (card) => {
        const state = saver.state(card.dataset.resultId);
        const status = state.current.status;
        const confirmed = state.isSaved('status');

        // An answer only gets its colour once it is really saved.
        [['pass', 'set-pass'], ['fail', 'set-fail']].forEach(([value, action]) => {
            card.querySelector(`[data-action="${action}"]`)
                ?.setAttribute('aria-pressed', status === value ? (confirmed ? 'true' : 'mixed') : 'false');
        });
        card.dataset.currentStatus = status;
        card.classList.toggle('testing-card--completed', confirmed && status === 'pass');

        const stuck = state.unsaved && state.reason !== null;
        const problem = (stuck && messages.notSaved) || (state.lostPhotos > 0 && messages.photoLost) || '';
        card.classList.toggle('testing-card--unsaved', problem !== '');
        const line = card.querySelector('[data-unsaved]');
        if (line) {
            line.hidden = problem === '';
            line.textContent = problem;
            line.classList.toggle('testing-card__unsaved--edge', stuck);
        }

        const noteStatus = card.querySelector('[data-note-saved]');
        if (noteStatus) {
            noteStatus.dataset.savedText ??= noteStatus.textContent.trim();
            noteStatus.textContent = state.isSaved('note') ? noteStatus.dataset.savedText : messages.notSaved;
        }

        renderWaitingPhotos(card, state.photos, stuck);
    };

    const renderWaitingPhotos = (card, photos, stuck) => {
        const gallery = card.querySelector('[data-photo-gallery]');
        if (!gallery) return;
        gallery.querySelectorAll('[data-waiting-photo]').forEach((node) => {
            if (!photos.some((photo) => photo.key === node.dataset.waitingPhoto)) {
                node.remove();
            }
        });
        photos.forEach((photo) => {
            let node = gallery.querySelector(`[data-waiting-photo="${photo.key}"]`);
            if (!node) {
                node = document.createElement('div');
                node.className = 'testing-photos-thumb testing-photos-thumb--waiting';
                node.dataset.waitingPhoto = photo.key;
                node.dataset.photoNode = 'true';
                const text = document.createElement('div');
                text.className = 'small';
                text.dataset.waitingPhotoText = 'true';
                const drop = document.createElement('button');
                drop.type = 'button';
                drop.className = 'btn btn-link text-danger p-0 small';
                drop.dataset.action = 'drop-photo';
                drop.textContent = removePhotoLabel;
                node.append(...(photo.thumbnail ? [photo.thumbnail] : []), text, drop);
                gallery.appendChild(node);
            }
            node.querySelector('[data-waiting-photo-text]').textContent = photo.refused
                ? photo.message || messages.photoRefused
                : messages.notSaved;
            // While it is on its way it can still arrive.
            node.querySelector('[data-action="drop-photo"]').hidden = !stuck;
        });
        setPhotoIndicator(card, ensurePhotoEmptyState(gallery));
    };

    const unsavedBar = document.getElementById('tests-unsaved');
    const signInBtn = unsavedBar?.querySelector('[data-unsaved-sign-in]');
    const retryBtn = unsavedBar?.querySelector('[data-unsaved-retry]');
    const removePhotoLabel = messages.removePhoto ?? '';
    const photoEmptyTemplate = messages.photoDrawerEmpty ?? '';

    const renderUnsaved = () => {
        if (!unsavedBar) return;
        const stuck = cards
            .map((card) => ({ label: card.dataset.testLabel, state: saver.state(card.dataset.resultId) }))
            .filter(({ state }) => state.unsaved && state.reason !== null);
        unsavedBar.hidden = stuck.length === 0;
        document.body.classList.toggle('testing-has-unsaved', stuck.length > 0);
        if (stuck.length === 0) return;

        // What needs a person goes first.
        const reason = [SIGNED_OUT, REFUSED, CHANGED, INVALID, FAILED, OFFLINE]
            .find((candidate) => stuck.some(({ state }) => state.reason === candidate));
        const affected = stuck.filter(({ state }) => state.reason === reason);
        const names = affected.map(({ label }) => label);
        const listed = names.slice(0, 3).join(', ') + (names.length > 3 ? ` +${names.length - 3}` : '');
        const text = {
            [SIGNED_OUT]: messages.unsavedSignedOut,
            [REFUSED]: affected.find(({ state }) => state.message)?.state.message || messages.unsavedRefused,
            [CHANGED]: messages.unsavedChanged,
            [INVALID]: messages.unsavedPhoto,
            [FAILED]: messages.unsavedFailed,
            [OFFLINE]: messages.unsavedOffline,
        }[reason] ?? '';
        unsavedBar.querySelector('[data-unsaved-text]').textContent = text.replace(':checks', listed);
        signInBtn.hidden = reason !== SIGNED_OUT;
        // Such a photo can only be taken away.
        retryBtn.hidden = reason === INVALID;
        retryBtn.disabled = affected.every(({ state }) => state.saving);
    };

    retryBtn?.addEventListener('click', () => saver.retry({ byHand: true }));
    // In a new tab, so everything on this page stays as it is.
    signInBtn?.addEventListener('click', () => window.open(config.actions?.signInUrl, 'snipeit-sign-in'));
    if ('BroadcastChannel' in window) {
        new BroadcastChannel('snipeit-session').addEventListener('message', () => saver.retry());
    }
    window.addEventListener('online', () => saver.retry());
    window.addEventListener('focus', () => saver.retry());
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            saver.flush();
        } else {
            saver.retry();
        }
    });

    let leavingOnPurpose = false;
    window.addEventListener('session:idle-logout', () => {
        leavingOnPurpose = true;
    });
    window.addEventListener('beforeunload', (event) => {
        saver.flush();
        const losing = preparingPhotos > 0 || cards.some((card) => {
            const state = saver.state(card.dataset.resultId);
            return state.unsaved && (state.reason !== null || state.photos.length > 0);
        });
        if (losing && !leavingOnPurpose) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    const applyNoteSavedTimestamp = (textarea) => {
        if (!textarea) return;
        const target = textarea.closest('.collapse')?.querySelector('[data-note-saved]');
        if (!target) return;
        target.dataset.savedText = (messages.noteSaved || ':time').replace(':time', new Date().toLocaleString());
    };

    const setNoteIndicator = (card, hasNote) => {
        const indicator = card?.querySelector('[data-note-indicator]');
        if (!indicator) return;
        indicator.classList.toggle('is-active', !!hasNote);
    };

    const setPhotoIndicator = (card, hasPhoto) => {
        const indicator = card?.querySelector('[data-photo-indicator]');
        if (!indicator) return;
        indicator.classList.toggle('is-active', !!hasPhoto);
    };

    const ensurePhotoEmptyState = (gallery) => {
        if (!gallery) return false;
        const hasThumb = gallery.querySelector('[data-photo-node="true"]');
        let empty = gallery.querySelector('[data-photo-empty]');
        if (hasThumb) {
            empty?.remove();
            return true;
        }
        if (!empty) {
            empty = document.createElement('span');
            empty.dataset.photoEmpty = 'true';
            empty.className = 'text-muted small';
            empty.textContent = photoEmptyTemplate || '';
            gallery.prepend(empty);
        }
        return false;
    };

    const createPhotoThumb = (photo) => {
        const normalized = typeof photo === 'string' ? { url: photo } : photo || {};
        const wrapper = document.createElement('div');
        wrapper.className = 'testing-photos-thumb';
        wrapper.dataset.photoNode = 'true';
        if (normalized.id) {
            wrapper.dataset.photoId = normalized.id;
        }

        const img = document.createElement('img');
        img.src = normalized.url || '';
        img.alt = '';
        img.dataset.action = 'open-photo';
        if (normalized.id) {
            img.dataset.photoId = normalized.id;
        }
        wrapper.appendChild(img);

        if (config.canUpdate) {
            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn btn-link text-danger p-0 small mt-1';
            removeBtn.dataset.action = 'confirm-remove-photo';
            if (normalized.id) {
                removeBtn.dataset.photoId = normalized.id;
            }
            removeBtn.textContent = removePhotoLabel;
            wrapper.appendChild(removeBtn);
        }

        return wrapper;
    };

    cards.forEach((card) => {
        const noteField = noteFieldOf(card);
        if (card.dataset.locked === '1') {
            // Nothing can be saved here any more, so do not keep offering it.
            store.write(card.dataset.resultId, null);
        }
        saver.add(card.dataset.resultId, {
            status: card.dataset.initialStatus || 'nvt',
            note: noteField?.value ?? '',
        });
        const state = saver.state(card.dataset.resultId);
        if (noteField && !state.isSaved('note')) {
            noteField.value = state.current.note;
        }
        setNoteIndicator(card, state.current.note.trim().length > 0);
        setPhotoIndicator(card, !!card.querySelector('[data-photo-node="true"]'));
        renderCard(card);
    });
    renderUnsaved();
    refreshCompletionState();
    // Something from before a reload may still be waiting.
    saver.retry();

    const getCompletionIssues = () => {
        const failed = [];
        const incomplete = [];
        cards.filter((card) => card.dataset.locked !== '1').forEach((card) => {
            const status = card.dataset.currentStatus || 'nvt';
            const isRequired = card.dataset.isRequired !== '0';
            const label = card.dataset.testLabel || '';
            if (status === 'fail') {
                failed.push(label || card.id || 'Unknown');
            }
            if (isRequired && status === 'nvt') {
                incomplete.push(label || card.id || 'Unknown');
            }
        });
        return { failed, incomplete };
    };

    const renderCompletionIssues = (issues) => {
        if (!completeConfirmModalEl) return;
        const renderList = (items, block, list) => {
            if (!block || !list) return;
            if (!items.length) {
                block.style.display = 'none';
                list.innerHTML = '';
                return;
            }
            block.style.display = '';
            list.innerHTML = '';
            items.forEach((item) => {
                const li = document.createElement('li');
                li.textContent = item;
                list.appendChild(li);
            });
        };

        renderList(issues.failed, completeConfirmFailedBlock, completeConfirmFailedList);
        renderList(issues.incomplete, completeConfirmIncompleteBlock, completeConfirmIncompleteList);
    };

    const buildCompletionPrompt = (issues) => {
        const lines = [];
        if (confirmPrompt) {
            lines.push(confirmPrompt);
        }
        if (issues.failed.length) {
            lines.push(`${confirmFailedLabel || 'Failed'}: ${issues.failed.join(', ')}`);
        }
        if (issues.incomplete.length) {
            lines.push(`${confirmIncompleteLabel || 'Not executed'}: ${issues.incomplete.join(', ')}`);
        }
        return lines.join('\n');
    };

    const maybeCloseOtherDrawer = (targetId) => {
        if (openDrawerId && openDrawerId !== targetId) {
            const current = document.getElementById(openDrawerId);
            if (current) {
                const instance = getCollapseController(current);
                instance?.hide();
            }
        }
        openDrawerId = targetId;
    };

    grid.addEventListener('shown.bs.collapse', (event) => {
        openDrawerId = event.target.id;
    });

    grid.addEventListener('hidden.bs.collapse', (event) => {
        if (openDrawerId === event.target.id) {
            openDrawerId = null;
        }
    });

    grid.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-action]');
        if (!trigger) return;

        const card = trigger.closest('[data-result-id]');
        const action = trigger.dataset.action;

        if (!card && !['open-photo'].includes(action)) {
            return;
        }

        switch (action) {
            case 'toggle-help': {
                const targetId = trigger.getAttribute('aria-controls');
                if (!targetId) return;
                const element = document.getElementById(targetId);
                if (!element) return;
                const instance = getCollapseController(element);
                instance?.toggle();
                break;
            }
            case 'toggle-note':
            case 'toggle-photos': {
                const targetId = trigger.getAttribute('aria-controls');
                if (!targetId) return;
                const element = document.getElementById(targetId);
                if (!element) return;
                maybeCloseOtherDrawer(targetId);
                const instance = getCollapseController(element);
                instance?.toggle();
                break;
            }
            case 'set-pass':
            case 'set-fail': {
                if (!config.canUpdate) return;
                const desired = action === 'set-pass' ? 'pass' : 'fail';
                const { current } = saver.state(card.dataset.resultId);
                saver.set(card.dataset.resultId, 'status', current.status === desired ? 'nvt' : desired);
                break;
            }
            case 'drop-photo': {
                const key = trigger.closest('[data-waiting-photo]')?.dataset.waitingPhoto;
                saver.dropPhoto(card.dataset.resultId, key);
                break;
            }
            case 'open-photo': {
                if (!photoViewerModal || !viewerImg) return;
                const src = trigger.getAttribute('src') || trigger.dataset.photoUrl;
                if (!src) return;
                viewerImg.src = src;
                photoViewerModal.show();
                break;
            }
            case 'confirm-remove-photo': {
                if (!photoDeleteModal) return;
                const photoId = trigger.dataset.photoId;
                if (!photoId) return;
                deleteContext = {
                    resultId: card?.dataset.resultId,
                    gallery: card?.querySelector('[data-photo-gallery]'),
                    photoId,
                };
                if (deleteError) deleteError.hidden = true;
                photoDeleteModal.show();
                break;
            }
            default:
                break;
        }
    });

    deleteConfirmBtn?.addEventListener('click', async () => {
        if (!deleteContext || !deleteContext.resultId) return;

        deleteConfirmBtn.disabled = true;
        const response = await sendUpdate(deleteContext.resultId, { remove_photo_id: deleteContext.photoId });
        deleteConfirmBtn.disabled = false;
        if (!response.ok) {
            if (deleteError) deleteError.hidden = false;
            return;
        }

        const { gallery, photoId } = deleteContext;
        gallery?.querySelector(`[data-photo-node="true"][data-photo-id="${photoId}"]`)?.remove();
        setPhotoIndicator(gallery?.closest('[data-result-id]'), ensurePhotoEmptyState(gallery));
        photoDeleteModal?.hide();
        deleteContext = null;
    });

    grid.addEventListener('change', async (event) => {
        const input = event.target.closest('input[type="file"][data-action="upload-photo"]');
        const card = input?.closest('[data-result-id]');
        if (!card || !input.files?.length) return;
        const files = Array.from(input.files);
        input.value = '';
        preparingPhotos += files.length;
        refreshCompletionState();

        for (const file of files) {
            const photo = await preparePhoto(file).catch(() => ({ refused: true }));
            preparingPhotos -= 1;
            saver.addPhoto(card.dataset.resultId, { key: newKey(), ...photo });
        }
    });

    grid.addEventListener('input', (event) => {
        const textarea = event.target.closest('textarea[data-bind="note"]');
        const card = textarea?.closest('[data-result-id]');
        if (!card || !config.canUpdate) return;
        setNoteIndicator(card, textarea.value.trim().length > 0);
        saver.set(card.dataset.resultId, 'note', textarea.value, 700);
    });

    completeConfirmContinue?.addEventListener('click', () => {
        if (config.actions?.completeUrl) {
            window.location.href = config.actions.completeUrl;
        }
    });

    completeBtn?.addEventListener('click', () => {
        if (!config.actions?.completeUrl) {
            return;
        }

        const issues = getCompletionIssues();
        if (!issues.failed.length && !issues.incomplete.length) {
            window.location.href = config.actions.completeUrl;
            return;
        }

        if (completeConfirmModal) {
            renderCompletionIssues(issues);
            completeConfirmModal.show();
            return;
        }

        const message = buildCompletionPrompt(issues);
        if (!message || window.confirm(message)) {
            window.location.href = config.actions.completeUrl;
        }
    });

    photoViewerModalEl?.addEventListener('hidden.bs.modal', () => {
        if (viewerImg) {
            viewerImg.src = '';
        }
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootTestsActiveUI);
} else {
    bootTestsActiveUI();
}
