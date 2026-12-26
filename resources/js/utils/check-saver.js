/** Why the server did not confirm something. */
export const OFFLINE = 'offline'; // no answer: no connection, or it took too long
export const FAILED = 'failed'; // the server had a problem
export const SIGNED_OUT = 'signed-out';
export const REFUSED = 'refused'; // sending the same thing again will not help
export const INVALID = 'invalid'; // this photo cannot be stored, the rest can
export const CHANGED = 'changed'; // something else was filled in while this waited

const RETRY_DELAYS = [5000, 15000, 30000, 60000];

/**
 * Saves the answers, notes and photos of a checklist.
 *
 * Nothing counts as saved until the server confirmed it. What was not confirmed
 * is kept and can be sent again. Every check has one request at a time, so the
 * answer that was given last is also the one that stays.
 *
 * - send(id, { fields } or { photo }) resolves to { ok, data } or { ok: false, reason, message }
 * - onChange(id) is called whenever the state of a check changed
 * - onSaved(id, job, data) is called with every confirmed request
 * - store (optional) keeps answers and notes when the page is reloaded
 */
export default function createCheckSaver({ send, onChange = () => {}, onSaved = () => {}, store = null }) {
    const checks = new Map();
    let retryTimer = null;
    let failedAttempts = 0;

    const hasWork = (check) => Object.keys(check.wanted).length > 0 || check.photos.length > 0;
    const nextJob = (check) => {
        if (Object.keys(check.wanted).length > 0) {
            return { fields: { ...check.wanted } };
        }

        const photo = check.photos.find((candidate) => !candidate.refused);

        return photo ? { photo } : null;
    };
    const clearProblem = (check) => {
        check.reason = null;
        check.message = '';
    };

    const remember = (id) => {
        const check = checks.get(id);
        store?.write(id, hasWork(check)
            ? {
                wanted: check.wanted,
                saved: check.saved,
                photos: check.photos.filter((photo) => !photo.refused).length,
            }
            : null);
    };

    const changed = (id) => {
        remember(id);
        onChange(id);
    };

    const confirm = (check, job) => {
        failedAttempts = 0;
        clearProblem(check);

        if (job.photo) {
            check.photos = check.photos.filter((photo) => photo !== job.photo);
            return;
        }

        Object.entries(job.fields).forEach(([field, value]) => {
            check.saved[field] = value;
            check.uncertain.delete(field);
            if (check.wanted[field] === value) {
                delete check.wanted[field];
            }
        });
    };

    const reject = (check, job, { reason, message = '' }) => {
        if (job.photo && reason === INVALID) {
            // Only this photo is the problem, so the rest can go on.
            job.photo.refused = true;
            job.photo.message = message;
            return;
        }

        check.reason = reason === INVALID ? REFUSED : reason;
        check.message = message;
        check.onHold = true;

        if (job.fields && (reason === OFFLINE || reason === FAILED)) {
            // It may have been stored after all, so going back to the previous
            // answer has to be sent as well.
            Object.keys(job.fields).forEach((field) => check.uncertain.add(field));
        }
    };

    const pump = async (id) => {
        const check = checks.get(id);
        clearTimeout(check.timer);
        if (check.sending || check.onHold) return;

        const job = nextJob(check);
        if (!job) return;

        check.sending = job;
        changed(id);
        const answer = await send(id, job).catch(() => ({ ok: false, reason: FAILED }));
        check.sending = null;

        if (answer.ok) {
            confirm(check, job);
            onSaved(id, job, answer.data);
        } else {
            reject(check, job, answer);
        }
        changed(id);

        if (answer.ok) {
            // It works again, so everything that was waiting can go too.
            retry();
        } else if (check.onHold && (check.reason === OFFLINE || check.reason === FAILED)) {
            scheduleRetry();
        }
        pump(id);
    };

    const scheduleRetry = () => {
        if (retryTimer) return;
        const delay = RETRY_DELAYS[Math.min(failedAttempts, RETRY_DELAYS.length - 1)];
        failedAttempts += 1;
        retryTimer = setTimeout(() => {
            retryTimer = null;
            retry();
        }, delay);
    };

    /**
     * Send what is waiting again. What was refused, or what would replace
     * someone else's answer, only goes when a person asks for it.
     */
    const retry = ({ byHand = false } = {}) => {
        checks.forEach((check, id) => {
            const needsPerson = check.reason === REFUSED || check.reason === CHANGED;
            if (!check.onHold || (needsPerson && !byHand)) return;
            check.onHold = false;
            pump(id);
        });
    };

    const sendSoon = (id, delay = 0) => {
        const check = checks.get(id);
        check.onHold = false;
        clearTimeout(check.timer);
        changed(id);
        if (delay > 0) {
            check.timer = setTimeout(() => pump(id), delay);
        } else {
            pump(id);
        }
    };

    return {
        add(id, saved) {
            const check = {
                saved: { ...saved },
                wanted: {},
                photos: [],
                lostPhotos: 0,
                uncertain: new Set(),
                sending: null,
                onHold: false,
                timer: null,
                reason: null,
                message: '',
            };
            const kept = store?.read(id);
            checks.set(id, check);

            if (!kept) return;

            check.lostPhotos = kept.photos || 0;
            Object.entries(kept.wanted || {}).forEach(([field, value]) => {
                if (value !== saved[field]) {
                    check.wanted[field] = value;
                }
            });
            const waiting = Object.keys(check.wanted);
            if (waiting.length > 0) {
                const untouched = waiting.every((field) => kept.saved?.[field] === saved[field]);
                check.reason = untouched ? OFFLINE : CHANGED;
                check.onHold = true;
            }
            // Photos cannot be kept, so this forgets them after telling it once.
            remember(id);
        },

        set(id, field, value, delay = 0) {
            const check = checks.get(id);
            const beingSent = check.sending?.fields && field in check.sending.fields;
            if (value === check.saved[field] && !beingSent && !check.uncertain.has(field)) {
                delete check.wanted[field];
                if (!hasWork(check)) {
                    clearProblem(check);
                }
            } else {
                check.wanted[field] = value;
            }
            sendSoon(id, delay);
        },

        addPhoto(id, photo) {
            const check = checks.get(id);
            check.lostPhotos = 0;
            check.photos.push({ refused: false, message: '', ...photo });
            sendSoon(id);
        },

        dropPhoto(id, key) {
            const check = checks.get(id);
            check.photos = check.photos.filter((photo) => photo.key !== key);
            if (!hasWork(check)) {
                clearProblem(check);
            }
            changed(id);
        },

        retry,

        /** Send notes now that were still waiting for the next letter. */
        flush() {
            checks.forEach((check, id) => pump(id));
        },

        state(id) {
            const check = checks.get(id);

            return {
                saved: { ...check.saved },
                current: { ...check.saved, ...check.wanted },
                isSaved: (field) => !(field in check.wanted),
                photos: check.photos,
                lostPhotos: check.lostPhotos,
                unsaved: hasWork(check),
                saving: check.sending !== null || (!check.onHold && nextJob(check) !== null),
                reason: check.reason ?? (check.photos.some((photo) => photo.refused) ? INVALID : null),
                message: check.message,
            };
        },
    };
}
