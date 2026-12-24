import { purchaseCatalogActionType } from "../../constants";

const initialState = {
    items: [],
    meta: {
        current_page: 1,
        last_page: 1,
        per_page: 24,
        total: 0,
    },
    loading: false,
    loadingMore: false,
    error: null,
};

const mergeDeduplicatedCatalogItems = (existing, incoming) => {
    const seen = new Set();
    const merged = [];

    for (const item of [...existing, ...incoming]) {
        if (!item || item.id === undefined || item.id === null) {
            continue;
        }
        const key = String(item.id);
        if (seen.has(key)) {
            continue;
        }
        seen.add(key);
        merged.push(item);
    }

    return merged;
};

export default (state = initialState, action) => {
    switch (action.type) {
        case purchaseCatalogActionType.FETCH_PURCHASE_CATALOG_REQUEST: {
            const isAppend = Boolean(action?.meta?.append);
            return {
                ...state,
                loading: !isAppend,
                loadingMore: isAppend,
                error: null,
            };
        }
        case purchaseCatalogActionType.FETCH_PURCHASE_CATALOG_SUCCESS: {
            const incoming = Array.isArray(action.payload) ? action.payload : [];
            const meta = action.meta || {};
            const isAppend = Boolean(meta.append);
            const items = isAppend
                ? mergeDeduplicatedCatalogItems(state.items, incoming)
                : mergeDeduplicatedCatalogItems([], incoming);

            return {
                ...state,
                items,
                meta: {
                    current_page: Number(meta.current_page) || 1,
                    last_page: Math.max(1, Number(meta.last_page) || 1),
                    per_page: Number(meta.per_page) || 24,
                    total:
                        meta.total !== undefined && meta.total !== null
                            ? Number(meta.total)
                            : items.length,
                },
                loading: false,
                loadingMore: false,
                error: null,
            };
        }
        case purchaseCatalogActionType.FETCH_PURCHASE_CATALOG_ERROR:
            return {
                ...state,
                loading: false,
                loadingMore: false,
                error: action.payload || "Unable to load product catalog.",
            };
        case purchaseCatalogActionType.RESET_PURCHASE_CATALOG:
            return {
                ...initialState,
            };
        default:
            return state;
    }
};
