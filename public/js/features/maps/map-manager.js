const mapStates = new Map();
const observer = new IntersectionObserver((entries) => entries.forEach(
    entry => entry.isIntersecting ? enter(entry.target) : leave(entry.target)
));

async function createLeafletMap(mapNode, data, isStillWanted) {
    const {default: LeafletMap} = await import(
        /* webpackChunkName: "leaflet" */ './leaflet-map'
        );

    if (!isStillWanted()) {
        return null;
    }

    const config = window.dreeve.leafletConfig;
    if (config.enableGreyScale) {
        mapNode.classList.add('enable-grey-scale');
    }

    return new LeafletMap(mapNode, data, config);
}

async function draw(mapNode, data, state) {
    try {
        state.leafletMap = await createLeafletMap(
            mapNode,
            data,
            () => mapStates.get(mapNode) === state,
        );
        await state.leafletMap?.addRoutes();
        state.leafletMap?.connectToEChart();
    } catch (error) {
        console.error('Failed to draw map:', error);
    }
}

function enter(mapNode) {
    if (null !== mapStates.get(mapNode)) {
        return;
    }

    try {
        const data = JSON.parse(mapNode.getAttribute('data-leaflet'));
        const state = {destroyWhenHidden: data.destroyWhenHidden, timeout: null, leafletMap: null};
        mapStates.set(mapNode, state);

        if (state.destroyWhenHidden) {
            state.timeout = setTimeout(() => draw(mapNode, data, state), 150);
            return;
        }

        observer.unobserve(mapNode);
        draw(mapNode, data, state);
    } catch (error) {
        console.error('Failed to draw map:', error);
    }
}

function leave(mapNode) {
    const state = mapStates.get(mapNode);
    if (!state?.destroyWhenHidden) {
        return;
    }

    discard(state);
    mapStates.set(mapNode, null);
}

function discard(state) {
    clearTimeout(state?.timeout);
    state?.leafletMap?.destroy();
}

export default function initLeafletMaps(rootNode) {
    rootNode.querySelectorAll('[data-leaflet]').forEach(mapNode => {
        if (mapStates.has(mapNode)) {
            return;
        }

        mapStates.set(mapNode, null);
        observer.observe(mapNode);
    });
}

export function destroyLeafletMaps(rootNode) {
    mapStates.forEach((state, mapNode) => {
        if (!rootNode.contains(mapNode)) {
            return;
        }

        observer.unobserve(mapNode);
        mapStates.delete(mapNode);
        discard(state);
    });
}
