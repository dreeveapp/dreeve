import {viewStorage} from "./storage";

export function initViewSwitch(wrapper, name, onChange = () => {}) {
    const storedView = viewStorage.get(name);
    wrapper.querySelectorAll('[data-dataTable-view-option]').forEach((option) => {
        const view = option.getAttribute('data-dataTable-view-option');
        if (view === storedView) {
            option.checked = true;
            wrapper.setAttribute('data-dataTable-view', view);
        }

        option.addEventListener('change', () => {
            wrapper.setAttribute('data-dataTable-view', view);
            viewStorage.set(name, view);
            onChange();
        });
    });
}
