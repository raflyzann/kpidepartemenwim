/**
 * Build frontend: menghasilkan dist/index.html dengan inline JS yang
 * di-minify + di-mangle (nama variabel dipendekkan).
 *
 * CATATAN PENTING:
 * Minify/obfuscate HANYA menyulitkan orang membaca kode lewat Inspect.
 * TIDAK melindungi data. Pelindung nyata ada di server (mvc-api/).
 *
 * Jalankan: npm install && npm run build:frontend
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { minify } from 'terser';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const source = path.join(root, 'index.html');
const outputDir = path.join(root, 'dist');
const output = path.join(outputDir, 'index.html');

const html = fs.readFileSync(source, 'utf8');
let count = 0;

const built = await replaceAsync(
    html,
    /(<script(?![^>]*\bsrc=)[^>]*>)([\s\S]*?)(<\/script>)/gi,
    async (full, open, code, close) => {
        // Lewati blok JSON-LD / data bukan JavaScript bila ada.
        if (/application\/(ld\+json|json)/i.test(open)) return full;
        try {
            const result = await minify(code, {
                ecma: 2020,
                compress: { passes: 2, drop_console: false },
                mangle: true,
                format: { comments: false },
            });
            count++;
            if (!result.code) return full;
            return open + result.code + close;
        } catch (error) {
            console.warn('Gagal minify satu blok script, dibiarkan apa adanya:', error.message);
            return full;
        }
    }
);

fs.mkdirSync(outputDir, { recursive: true });
fs.writeFileSync(output, built, 'utf8');

console.log(`Selesai: ${count} blok script di-minify → dist/index.html`);
console.log(`Ukuran: ${(fs.statSync(output).size / 1024).toFixed(1)} KB`);
console.log('Ingat: obfuscation bukan pengamanan. Validasi & logika tetap di server.');

async function replaceAsync(string, regex, replacer) {
    const promises = [];
    string.replace(regex, (...args) => {
        promises.push(replacer(...args));
        return args[0];
    });
    const results = await Promise.all(promises);
    let i = 0;
    return string.replace(regex, () => results[i++]);
}
