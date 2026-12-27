import "./core/public-path";
import {eventBus, Events} from "./core/event-bus";
import {fetchAvailableUpdate, showLatestVersion, showReleaseAnnouncement} from "./services/latest-release";
import initSidebar from "./layout/sidebar";
import ChartManager from "./features/charts/chart-manager";
import {registerEchartsCallbacks} from "./features/charts/echarts-callbacks";
import PhotoWall from "./features/photos/photo-wall";
import initLeafletMaps from "./features/maps/map-manager";
import initTabs from "./components/tabs";
import LazyLoad from "../libraries/lazyload.min";
import initDataTables from "./features/data-table/data-table-manager";
import {initViewSwitch} from "./features/data-table/view-switch";
import {initSortableTables} from "./features/data-table/sortable-table";
import initFullscreen from "./components/fullscreen";
import initCopyToClipboard from "./components/copy-to-clipboard";
import initLightGalleries from "./components/light-gallery";
import initAsyncContent from "./components/async-content";
import initKeyboardShortcuts from "./components/keyboard-shortcut";
import ScrollTo from "./components/scroll-to";
import MilestoneFilter from "./features/milestones/milestone-filter";
import DarkModeManager, {isDarkModeEnabled} from "./layout/dark-mode";
import initDropdowns from "./components/overlay/dropdown";
import initPopovers from "./components/overlay/popover";
import initDrawers from "./components/overlay/drawer";

registerEchartsCallbacks();
initDrawers();

const chartManager = new ChartManager();
const scrollTo = new ScrollTo();
const darkModeManager = new DarkModeManager();
const lazyLoad = new LazyLoad({
    thresholds: "50px",
    callback_error: (img) => {
        img.setAttribute("src", window.dreeve.placeholderBrokenImage);
    }
});

const initElements = (rootNode) => {
    lazyLoad.update();

    initTabs(rootNode);
    initDropdowns(rootNode);
    initPopovers(rootNode);

    initDataTables(rootNode);
    rootNode.querySelectorAll('[data-view-switch]').forEach((wrapper) => {
        initViewSwitch(wrapper, wrapper.dataset.viewSwitch);
    });
    initSortableTables(rootNode);
    chartManager.init(rootNode, isDarkModeEnabled());
    initLeafletMaps(rootNode);
    initFullscreen(rootNode);
    initCopyToClipboard(rootNode);
    initLightGalleries(rootNode);
    scrollTo.init(rootNode);
    initAsyncContent(rootNode);
}

initSidebar();
initKeyboardShortcuts();
darkModeManager.attachEventListeners();

eventBus.on(Events.DARK_MODE_TOGGLED, ({darkModeEnabled}) => {
    chartManager.toggleDarkTheme(darkModeEnabled);
});

eventBus.on(Events.ASYNC_CONTENT_LOADED, ({node}) => {
    initElements(node);
});

initElements(document);

new MilestoneFilter(document).init();

const $heatmapWrapper = document.querySelector('.heatmap-wrapper');
if ($heatmapWrapper) {
    import(/* webpackChunkName: "leaflet" */ './features/heatmap/heatmap')
        .then(({default: Heatmap}) => new Heatmap($heatmapWrapper).render());
}

const $photoWallWrapper = document.querySelector('.photo-wall-wrapper');
if ($photoWallWrapper) {
    new PhotoWall($photoWallWrapper).render();
}

if (document.querySelector('.chat--wrapper')) {
    import(/* webpackChunkName: "chat" */ './features/chat/chat')
        .then(({default: Chat}) => new Chat(document).render());
}

(async () => {
    try {
        const latestVersion = await fetchAvailableUpdate();
        if (!latestVersion) return;

        showLatestVersion(latestVersion);
        await showReleaseAnnouncement(latestVersion);
    } catch (err) {
        console.error('Error checking latest release:', err);
    }
})();
