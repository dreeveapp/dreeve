import {Sorter} from "./sorter";

export function initSortableTables(rootNode) {
    rootNode.querySelectorAll('[data-sortable-table]').forEach((container) => {
        const sorter = new Sorter(container.querySelectorAll('[data-dataTable-sort]'));
        const dataRows = [...container.querySelectorAll('[data-sort-values]')].map((element) => ({
            element,
            sort: JSON.parse(element.getAttribute('data-sort-values')),
        }));

        sorter.attachListeners(dataRows, () => dataRows.forEach(({element}) => element.parentNode.append(element)));
    });
}
