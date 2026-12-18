import {HistoryMode} from "../../core/history";

export class FilterDrawer {
    constructor({wrapper, filterManager, onChange}) {
        this.filterManager = filterManager;
        this.onChange = onChange;

        this.dialog = wrapper.querySelector('dialog[data-filter-drawer]');
        this.filters = [...this.dialog.querySelectorAll('[data-filter]')];
        this.openBtns = wrapper.querySelectorAll('[data-filter-drawer-open]');
        this.badges = wrapper.querySelectorAll('[data-filter-drawer-count]');
        this.chips = wrapper.querySelector('[data-filter-chips]');
        this.chipTemplate = wrapper.querySelector('template[data-filter-chip-template]');

        this.defaultRowValue = this.dialog.querySelector('[data-filter-row-value]')?.textContent;

        this._attachListeners();
    }

    open(filter = null) {
        this.filters.forEach(el => el.open = el === filter);
        if (!this.dialog.open) this.dialog.showModal();
        filter?.scrollIntoView({block: 'nearest'});
    }

    update() {
        const chips = [];
        let numberOfActiveFilters = 0;

        this.filters.forEach(filter => {
            const selections = this._getSelections(filter);
            if (selections.length > 0) numberOfActiveFilters++;

            filter.toggleAttribute('data-active', selections.length > 0);
            filter.querySelector('[data-filter-row-value]').textContent = selections.length > 0
                ? selections.map(selection => selection.rowText).join(', ')
                : this.defaultRowValue;

            chips.push(...selections.map(selection => this._createChip(filter, selection)));
        });

        this.chips.replaceChildren(...chips);
        this.openBtns.forEach(btn => btn.toggleAttribute('data-active', numberOfActiveFilters > 0));
        this.badges.forEach(badge => {
            badge.textContent = numberOfActiveFilters;
            badge.hidden = 0 === numberOfActiveFilters;
        });
    }

    _attachListeners() {
        this.openBtns.forEach(btn => btn.addEventListener('click', () => this.open()));

        this.filters.forEach(filter => {
            filter.querySelector('[data-filter-clear]').addEventListener('click', () => {
                this.filterManager.resetAll(filter);
                this.onChange(HistoryMode.PUSH);
                filter.querySelector('[data-filter-row]').focus();
            });
        });

        this.dialog.querySelectorAll('[data-filter-drawer-close]').forEach(btn => {
            btn.addEventListener('click', () => this.dialog.close());
        });

        this.dialog.addEventListener('click', e => {
            if (e.target === this.dialog) this.dialog.close();
        });
    }

    _getSelections(filter) {
        const options = [...filter.querySelectorAll('[data-dataTable-filter]:checked')].map(input => ({
            rowText: input.dataset.filterLabel,
            chipText: input.dataset.filterLabel,
            clear: () => input.checked = false,
        }));

        const rangeGroups = [...filter.querySelectorAll('[data-dataTable-filter$="[]"]')];
        const ranges = rangeGroups.flatMap(group => {
            const [from, to] = ['from', 'to'].map(bound => group.querySelector(`input[name$="[${bound}]"]`).value);
            if ('' === from && '' === to) return [];

            let range = `${from} – ${to}`;
            if ('' === to) range = `≥ ${from}`;
            if ('' === from) range = `≤ ${to}`;
            if (group.dataset.filterUnit) range = `${range} ${group.dataset.filterUnit}`;

            const labelledRange = `${group.dataset.filterLabel}: ${range}`;

            return [{
                rowText: rangeGroups.length > 1 ? labelledRange : range,
                chipText: labelledRange,
                clear: () => this.filterManager.resetAll(group),
            }];
        });

        return [...options, ...ranges];
    }

    _createChip(filter, {chipText, clear}) {
        const chip = this.chipTemplate.content.firstElementChild.cloneNode(true);
        const editBtn = chip.querySelector('[data-filter-chip-edit]');

        editBtn.textContent = chipText;
        editBtn.addEventListener('click', () => this.open(filter));
        chip.querySelector('[data-filter-chip-remove]').addEventListener('click', () => {
            clear();
            this.onChange(HistoryMode.PUSH);
        });

        return chip;
    }
}
