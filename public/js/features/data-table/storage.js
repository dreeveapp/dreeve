export class DataTableStorage {
    constructor(storageKey) {
        this.storageKey = storageKey;
    }

    get(tableName) {
        const storedJson = localStorage.getItem(this.storageKey);
        if (!storedJson) return null;
        const parsed = JSON.parse(storedJson);
        return parsed[tableName] ?? null;
    }

    set(tableName, value) {
        const storedJson = localStorage.getItem(this.storageKey);
        const existing = storedJson ? JSON.parse(storedJson) : {};
        existing[tableName] = value;
        localStorage.setItem(this.storageKey, JSON.stringify(existing));
    }
}

export const hiddenColumnStorage = new DataTableStorage('hiddenColumns');
export const viewStorage = new DataTableStorage('dataTableView');
