import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

/** Inline Vite plugin: prepend an ESM Leaflet import to leaflet-draw's source
 *  so Rolldown sees it as a real module dependency and evaluates it before
 *  leaflet-draw's IIFE body runs (which reads the bare global `L`).
 */
function leafletDrawGlobalFix() {
    return {
        name: 'leaflet-draw-global-fix',
        transform(code, id) {
            if (!id.includes('leaflet-draw') || !id.endsWith('.js')) return null;
            // Only patch the dist bundle (not the CSS or anything else)
            if (!id.includes('dist')) return null;
            return {
                code: `import _L from 'leaflet';\nwindow.L = _L;\n${code}`,
                map: null,
            };
        },
    };
}

export default defineConfig({
    plugins: [
        leafletDrawGlobalFix(),
        laravel({
            input: ['resources/sass/app.scss', 'resources/js/app.js'],
            refresh: true,
        }),
        vue({
            template: {
                // Leave /images/... and other public URLs in templates as they are.
                transformAssetUrls: { base: null, includeAbsolute: false },
            },
        }),
    ],
    build: {
        // Largest single libraries that cannot be split further: ApexCharts core (~670 kB, loaded only by
        // the dashboards) and bootstrap-vue-next (~575 kB, all components registered globally). App code and
        // the other vendor chunks stay well below; warn if anything grows past this.
        chunkSizeWarningLimit: 700,
        rolldownOptions: {
            output: {
                // Split the libraries out of the app entry into a few stable, separately cached files, so a
                // code change does not make users re-download every library. ApexCharts is imported only
                // by the dashboards, so it stays in its own lazily loaded chunk.
                codeSplitting: {
                    groups: [
                        { name: 'vendor-vue', test: /node_modules[\\/](@vue|vue|vue-router|@vueuse)[\\/]/ },
                        { name: 'vendor-bootstrap', test: /node_modules[\\/](bootstrap-vue-next|bootstrap|@floating-ui|focus-trap)[\\/]/ },
                        { name: 'vendor-ui', test: /node_modules[\\/](sweetalert2|vue-toast-notification|vue-multiselect|vue3-form-wizard|fslightbox-vue)[\\/]/ },
                        // leaflet-draw is a plain script that needs Leaflet's global `L`; it stays next to its importer
                        // (OsmMapPicker) so it runs after Leaflet has set window.L, never at vendor-chunk load.
                        { name: 'vendor-maps', test: /node_modules[\\/](leaflet|vue-google-maps-community-fork|@googlemaps)[\\/]/ },
                        { name: 'vendor-jquery', test: /node_modules[\\/](jquery|select2|vue3-select2-component|toastr)[\\/]/ },
                        { name: 'vendor', test: /node_modules[\\/](?!apexcharts|vue3-apexcharts|leaflet-draw)/ },
                    ],
                },
            },
        },
    },
    resolve: {
        // The views import components without the .vue extension (webpack resolved it).
        extensions: ['.mjs', '.js', '.mts', '.ts', '.jsx', '.tsx', '.json', '.vue'],
        alias: [
            // jQuery 4 ships separate ESM and CommonJS entry points; ESM importers (app.js) and CommonJS
            // ones (vue3-select2-component's build, toastr) otherwise get two jQuery instances, and the
            // select2 plugin installed in app.js is missing on the one the <select2> component uses.
            // Send every 'jquery' import through jQuery's own CommonJS wrapper so there is one instance.
            {
                find: /^jquery$/,
                replacement: fileURLToPath(new URL('./node_modules/jquery/dist/wrappers/jquery.bundler-require-wrapper.js', import.meta.url)),
            },
        ],
    },
    css: {
        // datatables.net-dt ships old IE star hacks (*cursor: hand); browsers ignore them, so the minifier drops them.
        lightningcss: { errorRecovery: true },
        preprocessorOptions: {
            scss: {
                // Deprecations raised inside packages (Bootstrap, SweetAlert2, ...) are theirs to fix; still
                // report the ones in our own SCSS.
                quietDeps: true,
                silenceDeprecations: ['import', 'global-builtin', 'color-functions', 'slash-div'],
            },
        },
    },
});
