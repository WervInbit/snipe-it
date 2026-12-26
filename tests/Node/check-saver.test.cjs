'use strict'

const assert = require('node:assert/strict')
const path = require('node:path')
const test = require('node:test')
const { pathToFileURL } = require('node:url')

const load = (name) => import(
  pathToFileURL(path.resolve(__dirname, '..', '..', 'resources', 'js', 'utils', name)).href
)

const clocks = new WeakSet()
const tick = () => new Promise((resolve) => setImmediate(resolve))

/** A saver whose requests are answered by hand, on a clock that is moved by hand. */
async function start (context, options = {}) {
  const { default: createCheckSaver } = await load('check-saver.js')
  if (!clocks.has(context)) {
    clocks.add(context)
    context.mock.timers.enable({ apis: ['setTimeout'] })
  }
  const requests = []
  const saved = []
  const saver = createCheckSaver({
    send: (id, job) => new Promise((resolve) => requests.push({ id, job, answer: resolve })),
    onSaved: (id, job) => saved.push([id, job]),
    ...options
  })

  return {
    saver,
    requests,
    saved,
    async answer (reply) {
      requests.shift().answer(reply)
      await tick()
    }
  }
}

const memory = () => {
  const values = {}
  return { read: (id) => values[id], write: (id, value) => { values[id] = structuredClone(value) }, values }
}

test('a check is not saved before the server says so', async (context) => {
  const { saver, requests, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.set('1', 'status', 'pass')

  assert.equal(saver.state('1').isSaved('status'), false)
  assert.equal(saver.state('1').saved.status, 'nvt')
  assert.equal(saver.state('1').current.status, 'pass')
  assert.equal(saver.state('1').saving, true)
  assert.deepEqual(requests[0].job.fields, { status: 'pass' })

  await answer({ ok: true, data: {} })
  assert.equal(saver.state('1').isSaved('status'), true)
  assert.equal(saver.state('1').saved.status, 'pass')
  assert.equal(saver.state('1').unsaved, false)
})

test('the answer that was given last is the one that stays', async (context) => {
  const { saver, requests, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.set('1', 'status', 'pass')
  saver.set('1', 'status', 'fail')
  saver.set('1', 'status', 'nvt')
  assert.equal(requests.length, 1, 'one request at a time')

  await answer({ ok: true, data: {} })
  assert.deepEqual(requests[0].job.fields, { status: 'nvt' })
  await answer({ ok: true, data: {} })
  assert.equal(saver.state('1').saved.status, 'nvt')
  assert.equal(requests.length, 0)
})

test('without a connection everything is kept and sent again by itself', async (context) => {
  const { saver, requests, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.add('2', { status: 'nvt', note: '' })
  saver.set('1', 'status', 'pass')
  saver.set('2', 'status', 'fail')
  await answer({ ok: false, reason: 'offline' })
  await answer({ ok: false, reason: 'offline' })

  assert.equal(saver.state('1').reason, 'offline')
  assert.equal(saver.state('1').current.status, 'pass')
  assert.equal(saver.state('1').saving, false)
  assert.equal(requests.length, 0)

  context.mock.timers.tick(5000)
  assert.equal(requests.length, 2)
  await answer({ ok: true, data: {} })
  await answer({ ok: true, data: {} })
  assert.equal(saver.state('1').saved.status, 'pass')
  assert.equal(saver.state('2').saved.status, 'fail')
  assert.equal(saver.state('2').reason, null)
})

test('one success sends everything that was waiting', async (context) => {
  const { saver, requests, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.add('2', { status: 'nvt', note: '' })
  saver.set('1', 'status', 'pass')
  await answer({ ok: false, reason: 'signed-out' })
  assert.equal(requests.length, 0, 'signing in is up to the person')

  saver.set('2', 'status', 'pass')
  await answer({ ok: true, data: {} })
  assert.equal(requests.length, 1)
  assert.equal(requests[0].id, '1')
})

test('taking back an answer that may have arrived is sent as well', async (context) => {
  const { saver, requests, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.set('1', 'status', 'pass')
  await answer({ ok: false, reason: 'offline' })
  saver.set('1', 'status', 'nvt')

  assert.deepEqual(requests[0].job.fields, { status: 'nvt' })
  await answer({ ok: true, data: {} })
  assert.equal(saver.state('1').unsaved, false)
})

test('a refused answer waits until someone sends it again', async (context) => {
  const { saver, requests, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.set('1', 'status', 'pass')
  await answer({ ok: false, reason: 'refused', message: 'Why' })

  assert.equal(saver.state('1').reason, 'refused')
  assert.equal(saver.state('1').message, 'Why')
  saver.retry()
  assert.equal(requests.length, 0)
  saver.retry({ byHand: true })
  assert.equal(requests.length, 1)
})

test('a note waits for the end of the sentence, or for leaving the page', async (context) => {
  const { saver, requests } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.set('1', 'note', 'K', 700)
  saver.set('1', 'note', 'Kr', 700)
  context.mock.timers.tick(600)
  assert.equal(requests.length, 0)
  assert.equal(saver.state('1').isSaved('note'), false)
  saver.flush()
  assert.deepEqual(requests[0].job.fields, { note: 'Kr' })
})

test('typing the old text again leaves nothing to save', async (context) => {
  const { saver, requests } = await start(context)
  saver.add('1', { status: 'nvt', note: 'Kras' })
  saver.set('1', 'note', 'Kras!', 700)
  saver.set('1', 'note', 'Kras', 700)
  context.mock.timers.tick(700)
  assert.equal(requests.length, 0)
  assert.equal(saver.state('1').isSaved('note'), true)
})

test('a photo that cannot be stored does not hold up the others', async (context) => {
  const { saver, requests, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.addPhoto('1', { key: 'a', file: {} })
  saver.addPhoto('1', { key: 'b', file: {} })
  await answer({ ok: false, reason: 'invalid', message: 'Too many' })

  assert.equal(requests[0].job.photo.key, 'b')
  await answer({ ok: true, data: {} })
  const state = saver.state('1')
  assert.deepEqual(state.photos.map((photo) => [photo.key, photo.message]), [['a', 'Too many']])
  assert.equal(state.reason, 'invalid')
  assert.equal(state.saving, false)

  saver.dropPhoto('1', 'a')
  assert.equal(saver.state('1').unsaved, false)
  assert.equal(saver.state('1').reason, null)
})

test('a photo is kept and sent again after the connection was lost', async (context) => {
  const { saver, requests, saved, answer } = await start(context)
  saver.add('1', { status: 'nvt', note: '' })
  saver.addPhoto('1', { key: 'a', file: {} })
  await answer({ ok: false, reason: 'offline' })
  assert.equal(saver.state('1').photos.length, 1)
  saver.retry()
  assert.equal(requests[0].job.photo.key, 'a', 'with the same key, so it is stored once')
  await answer({ ok: true, data: {} })
  assert.equal(saver.state('1').photos.length, 0)
  assert.equal(saved.length, 1)
})

test('answers survive a reload and a lost photo is mentioned once', async (context) => {
  const store = memory()
  const first = await start(context, { store })
  first.saver.add('1', { status: 'nvt', note: '' })
  first.saver.set('1', 'status', 'pass')
  first.saver.addPhoto('1', { key: 'a', file: {} })
  await first.answer({ ok: false, reason: 'offline' })

  const second = await start(context, { store })
  second.saver.add('1', { status: 'nvt', note: '' })
  assert.equal(second.saver.state('1').current.status, 'pass')
  assert.equal(second.saver.state('1').lostPhotos, 1)
  second.saver.retry()
  await second.answer({ ok: true, data: {} })
  assert.equal(second.saver.state('1').saved.status, 'pass')

  const third = await start(context, { store })
  third.saver.add('1', { status: 'pass', note: '' })
  assert.equal(third.saver.state('1').unsaved, false)
  assert.equal(third.saver.state('1').lostPhotos, 0)
})

test('an answer that something else replaced meanwhile is left to the person', async (context) => {
  const store = memory()
  const first = await start(context, { store })
  first.saver.add('1', { status: 'nvt', note: '' })
  first.saver.set('1', 'status', 'pass')
  await first.answer({ ok: false, reason: 'offline' })

  const second = await start(context, { store })
  second.saver.add('1', { status: 'fail', note: '' })
  assert.equal(second.saver.state('1').reason, 'changed')
  second.saver.retry()
  assert.equal(second.requests.length, 0)
  second.saver.set('1', 'status', 'fail')
  assert.equal(second.saver.state('1').unsaved, false)
  assert.equal(second.requests.length, 0)
})

test('an unexpected error while sending counts as not saved', async (context) => {
  const { saver } = await start(context, { send: () => Promise.reject(new Error('broken')) })
  saver.add('1', { status: 'nvt', note: '' })
  saver.set('1', 'status', 'pass')
  await tick()
  assert.equal(saver.state('1').reason, 'failed')
  assert.equal(saver.state('1').isSaved('status'), false)
})
