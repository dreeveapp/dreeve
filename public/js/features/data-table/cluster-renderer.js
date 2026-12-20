import Clusterize from '../../../libraries/clusterize/clusterize.min';
import {SummableCalculator} from "./summable-calculator";

export class ClusterRenderer {
    constructor(wrapper, tbody, scrollElem, callbacks) {
        this.wrapper = wrapper;
        this.tbody = tbody;
        this.scrollElem = scrollElem;
        this.cluster = null;
        this.callbacks = callbacks;
    }

    init(dataRows) {
        this.cluster = new Clusterize({
            rows: dataRows.filter(r => r.active).map(r => r.markup),
            scrollElem: this.scrollElem,
            contentElem: this.tbody,
            no_data_class: 'clusterize-data-empty',
            no_data_text: 'No data found',
            callbacks: this.callbacks
        });
    }

    update(dataRows, resetScroll = true) {
        if (!this.cluster) return;
        const activeRows = dataRows.filter(r => r.active);
        this.cluster.update(activeRows.map(r => r.markup));
        SummableCalculator.render(this.wrapper, dataRows);
        if (resetScroll) {
            this.scrollElem.scrollTop = 0;
        }
    }

    refresh() {
        if (!this.cluster) return;
        this.scrollElem.scrollTop = 0;
        this.cluster.refresh(true);
    }
}
