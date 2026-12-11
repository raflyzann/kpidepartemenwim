/**
 * Dev server frontend (port 8899).
 * Menyajikan index.html dengan API_URL diarahkan ke API MVC lokal (8787),
 * tanpa mengubah file sumber index.html.
 *
 * Jalankan: node tools/dev-server.mjs
 */
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = path.join(root, 'index.html');
const PORT = Number(process.env.KPI_DEV_PORT || 8899);
const API = process.env.KPI_DEV_API || 'http://127.0.0.1:8787/';

const html = fs.readFileSync(source, 'utf8').replace(
    /const API_URL\s*=\s*"[^"]*";/,
    `const API_URL = "${API}";`
);

http.createServer((req, res) => {
    const url = (req.url || '/').split('?')[0];
    if (url === '/' || url === '/index.html') {
        res.writeHead(200, {
            'Content-Type': 'text/html; charset=UTF-8',
            'Cache-Control': 'no-store',
        });
        res.end(html);
        return;
    }
    res.writeHead(404, { 'Content-Type': 'text/plain; charset=UTF-8' });
    res.end('Not found');
}).listen(PORT, '127.0.0.1', () => {
    console.log(`Frontend dev: http://127.0.0.1:${PORT}/ → API ${API}`);
});
