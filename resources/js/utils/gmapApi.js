import { reactive } from 'vue';

// vue2-google-maps exported gmapApi(), a reactive getter used as `computed: { google: gmapApi }`:
// null until the Maps script has loaded, then window.google. vue-google-maps-community-fork dropped it,
// so this keeps the same behaviour on top of the fork's lazy loader (handed over by app.js).
const state = reactive({ loaded: false });
let loader = null;
let requested = false;

export function setGmapApiLoader(gmapApiPromiseLazy) {
    loader = gmapApiPromiseLazy;
}

export function gmapApi() {
    if (!requested && loader) {
        requested = true;
        loader().then(() => {
            state.loaded = true;
        });
    }
    return state.loaded ? window.google : null;
}
