/**
 * Icons for script-built markup. The SVGs live in <template id="toast-icons"> (rendered by the
 * toast-region component from the same icon set as the Blade views), so there is a single source.
 */
export const icon = (name, className = '') => {
    const source = document.querySelector(`#toast-icons`)?.content.querySelector(`[data-toast-icon="${name}"] svg`);

    if (!source) {
        return document.createComment('');
    }

    const svg = source.cloneNode(true);

    if (className) {
        svg.setAttribute('class', className);
    }

    return svg;
};
