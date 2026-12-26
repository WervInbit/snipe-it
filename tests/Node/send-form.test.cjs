'use strict'

const assert = require('node:assert/strict')
const path = require('node:path')
const test = require('node:test')
const { pathToFileURL } = require('node:url')

const file = path.resolve(__dirname, '..', '..', 'resources', 'js', 'utils', 'send-form.js')

/** Send something to a server that gives this answer. */
async function send (answer, { cookie = '', token = 'from-the-page', ...options } = {}) {
  const { default: sendForm } = await import(pathToFileURL(file).href)
  let request
  const original = { fetch: global.fetch, document: global.document }
  global.document = { cookie }
  global.fetch = async (url, init) => {
    request = { url, ...init }
    return typeof answer === 'function' ? answer(init) : answer
  }
  try {
    return { result: await sendForm('/check/1', new FormData(), { token, ...options }), request }
  } finally {
    Object.assign(global, original)
  }
}

const json = (data, status = 200) => new Response(JSON.stringify(data), { status })

test('only a clear yes counts as saved', async () => {
  assert.deepEqual((await send(json({ saved: true, status: 'pass' }))).result, {
    ok: true,
    data: { saved: true, status: 'pass' }
  })

  for (const [answer, reason] of [
    [json({ saved: false }), 'refused'],
    [json({ status: 'error', messages: 'TestRun not found' }), 'refused'],
    [new Response('<html>Inloggen</html>', { status: 200 }), 'failed'],
    [json({ error: 'Unauthorized or unauthenticated.' }, 401), 'signed-out'],
    [json({ message: 'Je sessie is verlopen.' }, 419), 'signed-out'],
    [{ type: 'opaqueredirect', ok: false, status: 0, text: async () => '' }, 'signed-out'],
    [json({ message: 'This action is unauthorized.' }, 403), 'refused'],
    [new Response('<html>Request Entity Too Large</html>', { status: 413 }), 'invalid'],
    [new Response('<html>Bad Gateway</html>', { status: 502 }), 'failed'],
    [json({ message: 'Server Error' }, 500), 'failed'],
    [json({ message: 'Too Many Attempts.' }, 429), 'failed']
  ]) {
    assert.deepEqual((await send(answer)).result, { ok: false, reason, message: '' })
  }
})

test('only explanations meant for the person are passed on', async () => {
  assert.deepEqual((await send(json({ message: 'Hooguit 20 foto\'s' }, 422))).result, {
    ok: false,
    reason: 'invalid',
    message: 'Hooguit 20 foto\'s'
  })
  assert.deepEqual((await send(json({ message: 'Door iemand anders ingevuld' }, 409))).result, {
    ok: false,
    reason: 'refused',
    message: 'Door iemand anders ingevuld'
  })
})

test('no answer means no connection', async () => {
  const broken = () => { throw new TypeError('Failed to fetch') }
  assert.deepEqual((await send(broken)).result, { ok: false, reason: 'offline' })

  const silent = (init) => new Promise((resolve, reject) => {
    init.signal.addEventListener('abort', () => reject(init.signal.reason))
  })
  assert.deepEqual((await send(silent, { timeout: 20 })).result, { ok: false, reason: 'offline' })
})

test('the token of a new sign-in in another tab is used', async () => {
  const fresh = await send(json({ saved: true }), { cookie: 'a=1; XSRF-TOKEN=new%3D%3D' })
  assert.equal(fresh.request.headers['X-XSRF-TOKEN'], 'new==')
  assert.equal(fresh.request.headers['X-CSRF-TOKEN'], undefined)

  const page = await send(json({ saved: true }))
  assert.equal(page.request.headers['X-CSRF-TOKEN'], 'from-the-page')
  assert.equal(page.request.headers.Accept, 'application/json')
  assert.equal(page.request.redirect, 'manual')
})
