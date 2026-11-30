const COPIED_DURATION_IN_MS = 2000;

export default function initCopyToClipboard(rootNode) {
    rootNode.querySelectorAll('[data-copy-to-clipboard]:not([data-copy-to-clipboard-bound])').forEach((el) => {
        el.setAttribute('data-copy-to-clipboard-bound', '');

        if (!navigator.clipboard) {
            el.hidden = true;
            return;
        }

        let timeoutId = null;

        el.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(el.dataset.copyToClipboard);
            } catch (error) {
                console.error('Failed to copy to clipboard:', error);
                return;
            }

            clearTimeout(timeoutId);
            el.setAttribute('data-copied', '');
            timeoutId = setTimeout(() => el.removeAttribute('data-copied'), COPIED_DURATION_IN_MS);
        });
    });
}
