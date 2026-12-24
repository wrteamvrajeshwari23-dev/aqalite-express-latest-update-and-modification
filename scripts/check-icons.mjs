// Build check: every Bootstrap Icons class used by the panel must exist in the bundled icon font
// (public/assets/vendors/bootstrap-icons, an older 1.x release). A newer icon name (bi-send, bi-trash3, bi-x-lg ...)
// renders as an empty box with no error, so `npm run build` stops here and lists them instead.
// Fix: pick an icon from public/assets/vendors/bootstrap-icons (or a Font Awesome one: far / fas fa-*).
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';

const root = process.cwd();
const css = readFileSync(join(root, 'public/assets/vendors/bootstrap-icons/bootstrap-icons.css'), 'utf8');
const have = new Set([...css.matchAll(/\.(bi-[a-z0-9-]+)::?before/g)].map(m => m[1]));

// bi-* classes that are not icons.
const NOT_ICONS = new Set(['bi-middle']);

const files = [];
const walk = dir => {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) walk(path);
        else if (/\.(vue|js|blade\.php)$/.test(name)) files.push(path);
    }
};
walk(join(root, 'resources/js'));
walk(join(root, 'resources/views'));

const missing = [];
for (const file of files) {
    const lines = readFileSync(file, 'utf8').split('\n');
    let inStyle = false;
    lines.forEach((line, i) => {
        if (/<style[\s>]/.test(line)) inStyle = true;
        if (/<\/style>/.test(line)) { inStyle = false; return; }
        if (inStyle) return; // selectors like .bi-plus-lg in CSS are not icons on the page
        for (const m of line.matchAll(/(?<![\w.-])(bi-[a-z0-9]+(?:-[a-z0-9]+)*)(?![\w-])/g)) {
            const name = m[1];
            if (!have.has(name) && !NOT_ICONS.has(name)) missing.push(`${relative(root, file)}:${i + 1}  ${name}`);
        }
    });
}

if (missing.length) {
    console.error('\nBootstrap Icons classes missing from public/assets/vendors/bootstrap-icons (they render as empty boxes):');
    missing.forEach(m => console.error('  ' + m));
    console.error('Use an icon that exists there, or a Font Awesome icon (far / fas fa-*).\n');
    process.exit(1);
}
console.log(`Icons OK (${have.size} Bootstrap Icons available).`);
