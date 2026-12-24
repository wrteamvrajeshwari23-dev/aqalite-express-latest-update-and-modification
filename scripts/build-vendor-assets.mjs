// Builds the browser libraries the Blade layouts load from public/assets with asset():
// the Mazer-themed Bootstrap CSS (+ its RTL version) and copies of Bootstrap JS, jQuery and Font Awesome,
// so their versions come from package.json. Run by `npm run build` (or `npm run build:vendor`).
import { cpSync, mkdirSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import * as sass from 'sass';
import rtlcss from 'rtlcss';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const from = (path) => resolve(root, 'node_modules', path);
const to = (path) => resolve(root, 'public/assets', path);

function write(path, contents) {
    mkdirSync(dirname(path), { recursive: true });
    writeFileSync(path, contents);
}

function copy(source, target) {
    mkdirSync(dirname(target), { recursive: true });
    cpSync(source, target, { recursive: true });
}

// Bootstrap 5.3 with the Mazer theme, and the RTL build generated from it.
const bootstrap = sass.compile(resolve(root, 'resources/sass/bootstrap/bootstrap.scss'), {
    loadPaths: [resolve(root, 'node_modules')],
    // Bootstrap 5.3 still uses @import, the global color functions and Sass if(); those warnings come from
    // node_modules, so keep them quiet and only report deprecations in our own theme files.
    quietDeps: true,
    silenceDeprecations: ['import', 'global-builtin', 'color-functions'],
}).css;
write(to('css/bootstrap.css'), bootstrap);
write(to('css/bootstrap.rtl.css'), rtlcss.process(bootstrap));

copy(from('bootstrap/dist/js/bootstrap.bundle.min.js'), to('js/bootstrap.bundle.min.js'));
copy(from('bootstrap/dist/js/bootstrap.bundle.min.js.map'), to('js/bootstrap.bundle.min.js.map'));
copy(from('jquery/dist/jquery.min.js'), to('vendors/jquery/jquery.min.js'));
for (const file of ['all.min.css', 'v4-shims.min.css', 'v4-font-face.min.css']) {
    copy(from(`@fortawesome/fontawesome-free/css/${file}`), to(`vendors/fontawesome/css/${file}`));
}
copy(from('@fortawesome/fontawesome-free/webfonts'), to('vendors/fontawesome/webfonts'));

console.log('vendor assets written to public/assets');
