// Builds database/data/catalog.json from the prototype content. Run: node scripts/catalog.mjs
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';

const src = readFileSync('prototype/data.js', 'utf8');
const { CATS, BRGY, SERVICES } = new Function(`${src};return { CATS, BRGY, SERVICES }`)();
const LAUNCH = ['tanza-id', 'civil-registry', 'business-permit', 'amilyar', 'file-report'];
const key = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');

const services = SERVICES.map((s) => {
    const fields = s.kind === 'pay' || s.kind === 'browse' ? [] : s.f.map(([label, type, options]) => ({
        key: key(label), label, type, options: Array.isArray(options) ? options : [], required: true,
    }));
    const requirements = s.kind === 'report'
        ? [{ label: 'Photo', optional: true }]
        : s.req.map((label) => ({ label, optional: /if /.test(label) }));
    const feeType = s.id === 'civil-registry' ? 'per_copy' : s.id === 'business-permit' ? 'assessed' : s.fee ? 'fixed' : 'free';
    return {
        slug: s.id, name: s.name, category: s.cat, icon: s.icon, kind: s.kind, description: s.desc, office: s.office,
        processing_days: parseInt(s.time) || 0, fee_type: feeType, fee_centavos: s.fee * 100,
        requirements, fields, account_label: s.kind === 'pay' ? s.f[0] : null, online: LAUNCH.includes(s.id),
    };
});
mkdirSync('database/data', { recursive: true });
writeFileSync('database/data/catalog.json', JSON.stringify({
    categories: Object.fromEntries(CATS), barangays: BRGY, offices: [...new Set(services.map((s) => s.office))].sort(), services,
}, null, 2) + '\n');
console.log(`${services.length} services, ${BRGY.length} barangays`);
