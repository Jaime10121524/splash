import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { gzipSync } from 'node:zlib';
import { createRelay } from '../scripts/omni-webhook-relay.mjs';

const path = '/api/crm/zapi/webhook/' + 'a'.repeat(64);
const headers = {
  'content-type': 'application/json',
  'content-encoding': 'gzip',
  'x-webhook-signature': 'test-signature',
  'x-idempotency-key': 'test-key',
  'x-webhook-delivery-id': 'test-delivery',
  cookie: 'private=1',
  authorization: 'private',
};
const listen = server => new Promise(resolve => server.listen(0, '127.0.0.1', () => resolve(server.address().port)));
const close = server => new Promise(resolve => { server.close(resolve); server.closeAllConnections(); });
const request = (port, url, options = {}) => new Promise((resolve, reject) => {
  const req = http.request({ hostname: '127.0.0.1', port, path: url, method: options.method || 'POST',
    headers: options.headers || headers, agent: false }, res => {
    let body = '';
    res.on('data', chunk => body += chunk);
    res.on('end', () => resolve({ status: res.statusCode, body }));
  });
  req.on('error', reject);
  req.end(options.body);
});

test('only signed webhook route is forwarded; bytes and signed headers preserved', async t => {
  const data = gzipSync(Buffer.from('{"text":"Olá"}'));
  let calls = 0;
  const backend = http.createServer(async (req, res) => {
    calls++;
    const chunks = [];
    for await (const chunk of req) chunks.push(chunk);
    assert.equal(req.url, path);
    assert.deepEqual(Buffer.concat(chunks), data);
    assert.equal(req.headers['content-length'], String(data.length));
    for (const key of ['content-encoding', 'x-webhook-signature', 'x-idempotency-key', 'x-webhook-delivery-id']) {
      assert.equal(req.headers[key], headers[key]);
    }
    assert.equal(req.headers.authorization, undefined);
    assert.equal(req.headers.cookie, undefined);
    res.end('secret upstream debug');
  });
  const backendPort = await listen(backend);
  const relay = createRelay({ backendPort });
  const port = await listen(relay);
  t.after(async () => { await close(relay); await close(backend); });

  for (const url of ['/', '/api/login', '/api/crm/conversations', path + '?x=1', path + '/', path.replace('/api/', '/%61pi/')]) {
    assert.equal((await request(port, url)).status, 404);
  }
  assert.equal((await request(port, path, { method: 'GET' })).status, 404);
  assert.equal((await request(port, path, { headers: {} })).status, 401);
  assert.equal((await request(port, path, { headers: { ...headers, 'content-length': '262145' } })).status, 413);
  assert.equal(calls, 0);
  const response = await request(port, path, { body: data });
  assert.deepEqual(response, { status: 200, body: '{"ok":true}' });
  assert.equal(calls, 1);
});

test('upstream errors and timeouts return retryable, sanitized statuses', async t => {
  let stall = false;
  const backend = http.createServer((req, res) => {
    req.resume();
    if (!stall) { res.writeHead(503); res.end('private failure'); }
  });
  const backendPort = await listen(backend);
  const relay = createRelay({ backendPort, upstreamTimeout: 100 });
  const port = await listen(relay);
  t.after(async () => { await close(relay); await close(backend); });
  assert.deepEqual(await request(port, path), { status: 503, body: '{"ok":false}' });
  stall = true;
  assert.deepEqual(await request(port, path), { status: 503, body: '{"ok":false}' });
});
