import {initFilters} from "../data-table/filter-controls";

export default class PhotoWall {
    constructor(wrapper) {
        this.wrapper = wrapper;
        this.allImages = Array.from(this.wrapper.querySelectorAll('[data-image]')).map(el => ({
            element: el,
            filterables: JSON.parse(el.getAttribute('data-filterables')),
            active: true
        }));
    }

    render() {
        const redraw = initFilters({
            wrapper: this.wrapper,
            getRows: () => this.allImages,
            draw: (images) => {
                for (const {element, active} of images) {
                    element.classList.toggle('hidden', !active);
                }
            },
        });

        redraw(null);
    }
}
