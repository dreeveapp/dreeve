import {createLeafletMap} from "./map-manager";

export class LazyMaps {
    constructor() {
        this.nodes = new Map();
        this.observer = new IntersectionObserver((entries) => entries.forEach(
            entry => entry.isIntersecting ? this.enter(entry.target) : this.leave(entry.target)
        ));
    }

    observe(rootNode) {
        rootNode.querySelectorAll('[data-leaflet-lazy]').forEach(mapNode => this.observer.observe(mapNode));
    }

    enter(mapNode) {
        if (this.nodes.has(mapNode)) {
            return;
        }

        const state = {timeout: null, leafletMap: null};
        state.timeout = setTimeout(() => this.draw(mapNode, state), 150);
        this.nodes.set(mapNode, state);
    }

    async draw(mapNode, state) {
        try {
            const data = JSON.parse(mapNode.getAttribute('data-leaflet-lazy'));
            state.leafletMap = await createLeafletMap(mapNode, data, () => this.nodes.get(mapNode) === state);
            await state.leafletMap?.addRoutes();
        } catch (error) {
            console.error('Failed to draw map:', error);
        }
    }

    leave(mapNode) {
        const state = this.nodes.get(mapNode);
        if (!state) {
            return;
        }

        this.nodes.delete(mapNode);
        clearTimeout(state.timeout);
        state.leafletMap?.destroy();
    }

    clear() {
        this.observer.disconnect();
        [...this.nodes.keys()].forEach(mapNode => this.leave(mapNode));
    }
}
