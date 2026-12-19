import {initFilters} from "../data-table/filter-controls";
import HeatmapDrawer from "./heatmap-drawer";
import {fetchJson} from "../../utils";

export default class Heatmap {
    constructor(wrapper) {
        this.wrapper = wrapper;
        this.heatmap = wrapper.querySelector('[data-leaflet-routes]');
        this.config = JSON.parse(this.heatmap.getAttribute('data-heatmap-config'));

        this.drawer = new HeatmapDrawer(this.heatmap, this.config);
    }

    async render() {
        const apiUrl = this.heatmap.getAttribute('data-leaflet-routes');
        const allRoutes = await fetchJson(apiUrl);

        const redraw = initFilters({
            wrapper: this.wrapper,
            getRows: () => allRoutes,
            draw: (routes) => this.drawer.redraw(routes),
        });

        redraw(null);
    };

}
