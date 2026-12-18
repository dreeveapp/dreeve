import {FilterManager} from "../data-table/filter-manager";
import {serialize} from "../data-table/filter-url";
import {bindFilterControls} from "../data-table/filter-controls";
import {FilterDrawer} from "../data-table/filter-drawer";
import HeatmapDrawer from "./heatmap-drawer";
import {fetchJson} from "../../utils";
import {updateQueryString} from "../../core/history";

export default class Heatmap {
    constructor(wrapper) {
        this.wrapper = wrapper;
        this.heatmap = wrapper.querySelector('[data-leaflet-routes]');
        this.resetBtns = wrapper.querySelectorAll('[data-dataTable-reset]');
        this.config = JSON.parse(this.heatmap.getAttribute('data-heatmap-config'));

        this.filterManager = new FilterManager(wrapper);
        this.drawer = new HeatmapDrawer(this.heatmap, this.config);
    }

    async render() {
        const apiUrl = this.heatmap.getAttribute('data-leaflet-routes');
        const allRoutes = await fetchJson(apiUrl);

        const redraw = (historyMode) => {
            const activeFilters = this.filterManager.getActiveFilters();
            filterDrawer.update();
            if (historyMode) {
                updateQueryString(serialize({filters: this.filterManager.toUrlFilters()}), historyMode);
            }

            const routes = this.filterManager.applyFiltersToRows(allRoutes);
            this.drawer.redraw(routes);

            this.resetBtns.forEach((btn) => btn.classList.toggle('hidden', !(Object.keys(activeFilters).length > 0)));
            const numberOfResults = routes.filter((route) => route.active).length;
            this.wrapper.querySelectorAll('[data-dataTable-result-count]').forEach((el) => el.innerText = numberOfResults);
        };

        const filterDrawer = new FilterDrawer({
            wrapper: this.wrapper,
            filterManager: this.filterManager,
            onChange: redraw,
        });

        bindFilterControls({
            wrapper: this.wrapper,
            filterManager: this.filterManager,
            onChange: redraw,
        });

        redraw(null);
    };

}
