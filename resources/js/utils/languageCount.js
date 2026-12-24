import { reactive } from 'vue';

/**
 * How many content languages the system has (the /active_languages list every form loads), shared app-wide so the
 * language tabs can hide themselves when there is only one. null = not known yet (tabs then stay visible).
 * Kept fresh by an axios response interceptor (installLanguageCount), so adding or removing a language shows or
 * hides the tabs on the next form without a page reload.
 */
export const languageState = reactive({ count: null });

export const singleLanguage = () => languageState.count !== null && languageState.count <= 1;

export function installLanguageCount(axios) {
    if (!axios) return;
    axios.interceptors.response.use((response) => {
        const url = (response && response.config && response.config.url) || '';
        const list = response && response.data && response.data.data;
        if (/\/active_languages(\?|$)/.test(url) && Array.isArray(list)) {
            languageState.count = list.length;
        }
        return response;
    });
}
