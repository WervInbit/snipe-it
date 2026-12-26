import { FAILED, INVALID, OFFLINE, REFUSED, SIGNED_OUT } from './check-saver.js';

const readCookie = (name) => {
    const entry = document.cookie.split('; ').find((cookie) => cookie.startsWith(`${name}=`));

    return entry ? decodeURIComponent(entry.slice(name.length + 1)) : '';
};

const reasonFor = (response, data) => {
    if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 419) {
        return SIGNED_OUT;
    }
    if (response.status === 413 || response.status === 422) {
        return INVALID;
    }
    if (data === null || response.status === 429 || response.status >= 500) {
        return FAILED;
    }

    return REFUSED;
};

/**
 * Send a form in the background.
 *
 * Only an answer that says `saved: true` counts. Anything else is not saved, no
 * matter how friendly it looks: someone who is signed out gets a perfectly fine
 * web page back.
 */
export default async function sendForm(url, formData, { token = '', timeout = 30000, keepalive = false } = {}) {
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    // The cookie follows a new sign-in in another tab, the token in the page does not.
    const freshToken = readCookie('XSRF-TOKEN');
    if (freshToken) {
        headers['X-XSRF-TOKEN'] = freshToken;
    } else if (token) {
        headers['X-CSRF-TOKEN'] = token;
    }

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeout);
    let response;
    let text;

    try {
        response = await fetch(url, {
            method: 'POST',
            headers,
            body: formData,
            credentials: 'same-origin',
            redirect: 'manual',
            signal: controller.signal,
            keepalive,
        });
        text = await response.text();
    } catch {
        return { ok: false, reason: OFFLINE };
    } finally {
        clearTimeout(timer);
    }

    let data = null;
    try {
        data = JSON.parse(text);
    } catch {
        // Not our answer: a sign-in page, or an error page of a server in between.
    }

    if (response.ok && data?.saved === true) {
        return { ok: true, data };
    }

    // Only these two come with an explanation meant for the person on the page.
    const explained = response.status === 409 || response.status === 422;

    return {
        ok: false,
        reason: reasonFor(response, data),
        message: explained && typeof data?.message === 'string' ? data.message : '',
    };
}
