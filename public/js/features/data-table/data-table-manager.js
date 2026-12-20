import {ClusterRenderer} from "./cluster-renderer";
import {ColumnManager} from "./column-manager";
import {Sorter} from "./sorter";
import {ViewStorage} from "./storage";
import {initFilters} from "./filter-controls";
import {debounce} from "../../utils";
import {HistoryMode} from "../../core/history";
import {LazyMaps} from "../maps/lazy-maps";

export default function initDataTables(rootNode) {
    rootNode.querySelectorAll('div[data-dataTable-settings]').forEach((wrapper) => {
        const table = wrapper.querySelector('table');
        const tbody = table?.querySelector('tbody');
        const scrollElem = wrapper.querySelector('.scroll-area');
        const searchInput = wrapper.querySelector('input[type="search"]');
        const settings = JSON.parse(wrapper.getAttribute('data-dataTable-settings'));

        if (!table || !tbody || !searchInput) return;

        const lazyMaps = new LazyMaps();
        const clusterRenderer = new ClusterRenderer(wrapper, tbody, scrollElem, {
            clusterWillChange: () => lazyMaps.clear(),
            clusterChanged: () => lazyMaps.observe(tbody),
        });
        const sorter = new Sorter(wrapper.querySelectorAll('thead th[data-dataTable-sort]'));

        if (settings.toggleableColumns) {
            new ColumnManager(wrapper, settings.name).init();
        }

        const storedView = ViewStorage.get(settings.name);
        wrapper.querySelectorAll('[data-dataTable-view-option]').forEach((option) => {
            const view = option.getAttribute('data-dataTable-view-option');
            if (view === storedView) {
                option.checked = true;
                wrapper.setAttribute('data-dataTable-view', view);
            }

            option.addEventListener('change', () => {
                wrapper.setAttribute('data-dataTable-view', view);
                ViewStorage.set(settings.name, view);
                clusterRenderer.refresh();
            });
        });

        let unsortedRows = null;
        let dataRows = null;

        const updateState = initFilters({
            wrapper: wrapper,
            getRows: () => dataRows,
            draw: (rows, resetScroll) => clusterRenderer.update(rows, resetScroll),
            getState: () => ({
                search: searchInput.value.trim(),
                sortOn: sorter.sortOn,
                sortAsc: sorter.sortAsc,
            }),
            onUrlState: (state) => {
                searchInput.value = state.search;
                sorter.sortOn = state.sortOn;
                sorter.sortAsc = state.sortAsc;
                if (null !== dataRows) sorter.apply(Object.assign(dataRows, unsortedRows));
            },
            onReset: () => {
                searchInput.value = '';
                sorter.sortOn = null;
                if (null !== dataRows) sorter.apply(Object.assign(dataRows, unsortedRows));
            },
        });

        fetch(settings.url).then(async (response) => {
            unsortedRows = await response.json();
            dataRows = sorter.apply([...unsortedRows]);

            clusterRenderer.init(dataRows);
            updateState(null, false);

            searchInput.addEventListener('input', debounce(() => updateState(HistoryMode.REPLACE)));
            sorter.attachListeners(dataRows, () => updateState(HistoryMode.PUSH));
        });
    });
}
