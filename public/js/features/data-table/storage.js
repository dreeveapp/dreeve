export class HiddenColumnStorage {
    static storageKey = 'hiddenColumns';

    static get(tableName) {
        const storedJson = localStorage.getItem(HiddenColumnStorage.storageKey);
        if (!storedJson) return [];
        const parsed = JSON.parse(storedJson);
        return parsed[tableName] || [];
    }

    static set(tableName, columnKeys) {
        const storedJson = localStorage.getItem(HiddenColumnStorage.storageKey);
        const existing = storedJson ? JSON.parse(storedJson) : {};
        existing[tableName] = columnKeys;
        localStorage.setItem(HiddenColumnStorage.storageKey, JSON.stringify(existing));
    }
}

export class ViewStorage {
    static storageKey = 'dataTableView';

    static get(tableName) {
        const storedJson = localStorage.getItem(ViewStorage.storageKey);
        if (!storedJson) return null;
        const parsed = JSON.parse(storedJson);
        return parsed[tableName] || null;
    }

    static set(tableName, view) {
        const storedJson = localStorage.getItem(ViewStorage.storageKey);
        const existing = storedJson ? JSON.parse(storedJson) : {};
        existing[tableName] = view;
        localStorage.setItem(ViewStorage.storageKey, JSON.stringify(existing));
    }
}
