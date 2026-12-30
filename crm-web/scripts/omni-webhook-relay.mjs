// Development only: expose the signed Omni webhook, never the whole PHP server.
import http from 'node:http';
import { pathToFileURL } from 'node:url';

const webhookPath = /^\/api\/crm\/zapi\/webhook\/[a-f0-9]{64}$/;
const maxBody = 262144;
const forwardedHeaders = [
  'content-type', 'content-encoding', 'x-webhook-signature',
  'x-idempotency-key', 'x-webhook-delivery-id', 'x-webhook-attempt',
];

export function createRelay({ backendPort = 8080, upstreamTimeout = 3500, report = () => {} } = {}) {
  let active = 0;
  const reply = (res, status) => {
    if (res.destroyed || res.writableEnded) return;
    res.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
    res.end(JSON.stringify({ ok: status >= 200 && status < 300 }));
  };

  const server = http.createServer({
    maxHeaderSize: 8192,
    headersTimeout: 5000,
    requestTimeout: 5000,
    connectionsCheckingInterval: 1000,
  }, async (req, res) => {
    const reject = status => {
      // Never forward rejected requests or their bodies.
      res.setHeader('Connection', 'close');
      reply(res, status);
      req.resume();
    };
    if (req.method !== 'POST' || !webhookPath.test(req.url ?? '')) return reject(404);
    if (!['x-webhook-signature', 'x-idempotency-key', 'x-webhook-delivery-id'].every(
      name => typeof req.headers[name] === 'string' && req.headers[name].length > 0
    )) return reject(401);
    if (Number(req.headers['content-length']) > maxBody) return reject(413);
    if (active >= 16) return reject(503);

    active++;
    try {
      let size = 0;
      const chunks = [];
      for await (const chunk of req) {
        size += chunk.length;
        if (size > maxBody) {
          res.setHeader('Connection', 'close');
          reply(res, 413);
          return;
        }
        chunks.push(chunk);
      }
      const body = Buffer.concat(chunks, size);
      const headers = Object.fromEntries(forwardedHeaders
        .filter(name => typeof req.headers[name] === 'string')
        .map(name => [name, req.headers[name]]));
      headers['content-length'] = String(body.length);

      // No redirects, arbitrary origins, cookies or response content are forwarded.
      const status = await new Promise(resolve => {
        let timer;
        const done = code => { clearTimeout(timer); resolve(code); };
        const upstream = http.request({
          hostname: '127.0.0.1', port: backendPort,
          path: req.url, method: 'POST', headers,
          agent: false,
        }, response => {
          const code = response.statusCode;
          response.resume();
          // Upstream precisely defines accepted/rejected deliveries. Redirects are not success.
          done(code >= 200 && code < 300 ? code : code >= 400 && code < 600 ? code : 503);
          response.destroy();
        });
        timer = setTimeout(() => { upstream.destroy(); done(503); }, upstreamTimeout);
        upstream.on('error', () => done(503));
        upstream.end(body);
      });
      reply(res, status);
      report(status); // Only a status; never a body, phone, URL or secret.
    } catch {
      reply(res, 503);
    } finally {
      active--;
    }
  });
  server.maxConnections = 64;
  return server;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const server = createRelay({ report: status => console.log('Entrega Omni: HTTP', status) });
  server.on('error', () => {
    console.error('Não foi possível iniciar o receptor local na porta 8788.');
    process.exitCode = 1;
  });
  server.listen(8788, '127.0.0.1', () => {
    console.log('Receptor Omni pronto em http://127.0.0.1:8788');
    console.log('Somente a rota POST assinada do webhook é encaminhada ao backend na porta 8080.');
  });
  for (const signal of ['SIGINT', 'SIGTERM']) {
    process.once(signal, () => { server.close(); server.closeAllConnections(); });
  }
}
