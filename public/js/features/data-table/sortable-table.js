import {Sorter} from "./sorter";

export function initSortableTables(rootNode) {
    rootNode.querySelectorAll('[data-sortable-table]').forEach((table) => {
        const tbody = table.querySelector('tbody');
        const sorter = new Sorter(table.querySelectorAll('thead th[data-dataTable-sort]'));
        const dataRows = [...tbody.rows].map((element) => ({
            element,
            sort: JSON.parse(element.getAttribute('data-sort-values')),
        }));

        sorter.attachListeners(dataRows, () => tbody.append(...dataRows.map((row) => row.element)));
    });
}
