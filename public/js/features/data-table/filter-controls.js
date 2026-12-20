import {parse, serialize} from "./filter-url";
import {FilterManager} from "./filter-manager";
import {FilterDrawer} from "./filter-drawer";
import {HistoryMode, updateQueryString} from "../../core/history";

export const initFilters = ({wrapper, getRows, draw, getState = () => ({}), onUrlState = () => {}, onReset = () => {}}) => {
    const filterManager = new FilterManager(wrapper);
    const resetBtns = wrapper.querySelectorAll('[data-dataTable-reset]');
    const resultCounts = wrapper.querySelectorAll('[data-dataTable-result-count]');

    const redraw = (historyMode, resetScroll = true) => {
        const rows = getRows();
        if (null === rows) return;

        const state = getState();
        const activeFilters = filterManager.getActiveFilters();

        filterDrawer.update();
        if (historyMode) {
            updateQueryString(serialize({filters: filterManager.toUrlFilters(), ...state}), historyMode);
        }

        filterManager.applyFiltersToRows(rows, activeFilters, state.search);
        draw(rows, resetScroll);

        const isFiltered = Object.keys(activeFilters).length > 0 || Boolean(state.search) || Boolean(state.sortOn);
        resetBtns.forEach(btn => btn.classList.toggle('hidden', !isFiltered));
        const numberOfResults = rows.filter(row => row.active).length;
        resultCounts.forEach(el => el.innerText = numberOfResults);
    };

    const filterDrawer = new FilterDrawer({
        wrapper: wrapper,
        filterManager: filterManager,
        onChange: redraw,
    });

    const applyUrlState = () => {
        const state = parse(new URLSearchParams(location.search));
        filterManager.resetAll();
        filterManager.prefillFromUrl(state.filters);
        onUrlState(state);
    };

    applyUrlState();

    wrapper.querySelectorAll('[data-dataTable-filter]').forEach(el => {
        if (!el.matches('[data-dataTable-filter*="[]"]')) {
            el.addEventListener('input', () => redraw(HistoryMode.PUSH));
            return;
        }

        el.addEventListener('input', () => redraw(null));
        el.addEventListener('change', () => redraw(HistoryMode.PUSH));
    });

    resetBtns.forEach(btn => {
        btn.addEventListener('click', e => {
            e.preventDefault();
            onReset();
            filterManager.resetAll();
            redraw(HistoryMode.PUSH);
        });
    });

    wrapper.addEventListener('click', (e) => {
        const preset = e.target.closest('[data-date-preset]');
        if (!preset) return;
        e.preventDefault();
        const filterName = preset.closest('[data-date-preset-filter]').getAttribute('data-date-preset-filter');
        filterManager.applyDatePreset(preset.getAttribute('data-date-preset'), filterName);
        redraw(HistoryMode.PUSH);
    });

    window.addEventListener('popstate', () => {
        applyUrlState();
        redraw(null);
    });

    return redraw;
};
