// Builds public/icons.svg from the Lucide icons used in views and the catalog. Run: node scripts/icons.mjs
import { readFileSync, writeFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const walk = (d) => readdirSync(d, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(join(d, e.name)) : [join(d, e.name)]));
const names = new Set(JSON.parse(readFileSync('database/data/catalog.json')).services.map((s) => s.icon));
for (const file of walk('resources/views')) {
    const text = readFileSync(file, 'utf8');
    for (const m of text.matchAll(/<x-icon name="([a-z0-9-]+)"/g)) names.add(m[1]);
    for (const m of text.matchAll(/'icon:([a-z0-9-]+)'/g)) names.add(m[1]);
}
const symbols = [...names].sort().map((n) => {
    const svg = readFileSync(`node_modules/lucide-static/icons/${n}.svg`, 'utf8');
    const inner = svg.match(/<svg[^>]*>([\s\S]*)<\/svg>/)[1].replace(/\s+/g, ' ').trim();
    return `<symbol id="${n}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${inner}</symbol>`;
});
writeFileSync('public/icons.svg', `<svg xmlns="http://www.w3.org/2000/svg">${symbols.join('')}</svg>\n`);
console.log(`${symbols.length} icons`);
