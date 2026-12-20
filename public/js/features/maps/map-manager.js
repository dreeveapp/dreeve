export async function createLeafletMap(mapNode, data, isStillWanted = () => true) {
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

export default function initLeafletMaps(rootNode) {
    rootNode.querySelectorAll('[data-leaflet]').forEach(async mapNode => {
        const data = JSON.parse(mapNode.getAttribute('data-leaflet'));
        const leafletMap = await createLeafletMap(mapNode, data);

        await leafletMap.addRoutes();
        leafletMap.connectToEChart();
    });
}
