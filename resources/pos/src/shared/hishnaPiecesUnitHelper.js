export const HISHNA_TARGET_STORE_IDS = [1062, 1063];

export const HISHNA_TARGET_TENANT_IDS = [
    "7b5237f6-b0b5-4f2b-a554-59a772aeefca",
    "05322b3a-3170-45e2-9ac7-c56ca23ab23f",
];

/**
 * Determine whether the active store or tenant is one of the two Hishna stores
 * (Store 1062: Lounge By Hishna, Store 1063: Hishna Agro Food) that must force Pieces (pc).
 */
export const isHishnaForcedPiecesStore = ({ stores, loginUser } = {}) => {
    if (Array.isArray(stores) && stores.length > 0) {
        const activeStore =
            stores.find((s) => s?.attributes?.active) || stores[0];
        const storeId = Number(activeStore?.id);
        const tenantId = activeStore?.attributes?.tenant_id;

        if (HISHNA_TARGET_STORE_IDS.includes(storeId)) {
            return true;
        }
        if (tenantId && HISHNA_TARGET_TENANT_IDS.includes(String(tenantId))) {
            return true;
        }
        // When stores are loaded and active store is identified as another store, return false
        if (storeId || tenantId) {
            return false;
        }
    }

    const userTenantId =
        loginUser?.tenant_id ||
        loginUser?.user?.tenant_id ||
        (() => {
            try {
                if (typeof window !== "undefined" && window.localStorage) {
                    const raw = window.localStorage.getItem("loginUserArray");
                    if (raw) {
                        const parsed = JSON.parse(raw);
                        return parsed?.tenant_id || null;
                    }
                }
            } catch (e) {
                return null;
            }
            return null;
        })();
    if (userTenantId && HISHNA_TARGET_TENANT_IDS.includes(String(userTenantId))) {
        return true;
    }

    return false;
};

const isPieceLabel = (val) => {
    if (!val) return false;
    const normalized = String(val).trim().toLowerCase();
    return ["piece", "pieces", "pc", "pcs"].includes(normalized);
};

export const findCanonicalPieceBaseUnit = (baseUnits = []) => {
    if (!Array.isArray(baseUnits)) return null;
    return (
        baseUnits.find(
            (u) =>
                String(u?.attributes?.name || "")
                    .trim()
                    .toLowerCase() === "piece"
        ) ||
        baseUnits.find((u) => isPieceLabel(u?.attributes?.name)) ||
        null
    );
};

export const findCanonicalPieceUnit = (units = []) => {
    if (!Array.isArray(units)) return null;
    return (
        units.find(
            (u) =>
                String(u?.attributes?.short_name || "")
                    .trim()
                    .toLowerCase() === "pc" &&
                isPieceLabel(u?.attributes?.name)
        ) ||
        units.find(
            (u) =>
                isPieceLabel(u?.attributes?.short_name) ||
                isPieceLabel(u?.attributes?.name)
        ) ||
        null
    );
};

export const resolveForcedSaleUnitShortName = (
    shortName,
    storeContext = {}
) => {
    if (isHishnaForcedPiecesStore(storeContext)) {
        return "pc";
    }
    return shortName;
};
