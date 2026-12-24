// Screen-reader label shared by the skeleton components ("Loading...", translated when available).
export function loadingLabel() {
    const text = typeof window.__ === 'function' ? window.__('loading') : 'Loading';
    return (text || 'Loading') + '...';
}
