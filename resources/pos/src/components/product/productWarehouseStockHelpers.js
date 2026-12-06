/**
 * Generic, tenant-safe helpers for per-warehouse and total stock calculations
 * across root products (main_products) and child variations/SKUs (products).
 */

export const getSubProductWarehouseStock = (subProduct, warehouse) => {
    const entries = Array.isArray(subProduct?.warehouse) ? subProduct.warehouse : [];
    const match = entries.find(
        (entry) =>
            (entry?.warehouse_id != null &&
                warehouse?.id != null &&
                Number(entry.warehouse_id) === Number(warehouse.id)) ||
            (entry?.name && warehouse?.name && entry.name === warehouse.name)
    );
    return Number(match?.total_quantity ?? 0);
};

export const getRootProductWarehouseStock = (subProducts, warehouse) =>
    (Array.isArray(subProducts) ? subProducts : []).reduce(
        (sum, sub) => sum + getSubProductWarehouseStock(sub, warehouse),
        0
    );

export const getRootProductTotalStock = (subProducts) =>
    (Array.isArray(subProducts) ? subProducts : []).reduce(
        (sum, sub) => sum + Number(sub?.in_stock ?? 0),
        0
    );

export const extractWarehouseList = (warehousesState = [], subProductsList = []) => {
    const byKey = new Map();
    const hasStockForWarehouse = (id, name) =>
        (Array.isArray(subProductsList) ? subProductsList : []).some(
            (sub) => getSubProductWarehouseStock(sub, { id, name }) > 0
        );

    if (Array.isArray(warehousesState)) {
        warehousesState.forEach((wh) => {
            const id = wh?.id != null ? Number(wh.id) : null;
            const name = wh?.attributes?.name ?? wh?.name ?? "";
            if (!name) return;
            const posEnabled = wh?.attributes?.pos_enabled ?? wh?.pos_enabled;
            // Keep enabled warehouses or any warehouse that holds stock
            if (posEnabled === false && !hasStockForWarehouse(id, name)) {
                return;
            }
            const key = id != null ? `id:${id}` : `name:${name}`;
            if (!byKey.has(key)) {
                byKey.set(key, { id, name });
            }
        });
    }

    (Array.isArray(subProductsList) ? subProductsList : []).forEach((sub) => {
        const entries = Array.isArray(sub?.warehouse) ? sub.warehouse : [];
        entries.forEach((entry) => {
            const id = entry?.warehouse_id != null ? Number(entry.warehouse_id) : null;
            const name = entry?.name ?? "";
            if (!name) return;
            const key = id != null ? `id:${id}` : `name:${name}`;
            if (!byKey.has(key)) {
                // Also avoid duplicating by name if warehousesState lacked id or vice versa
                const existsByName = Array.from(byKey.values()).some((w) => w.name === name);
                if (!existsByName) {
                    byKey.set(key, { id, name });
                }
            }
        });
    });

    return Array.from(byKey.values());
};

export const buildWarehouseBreakdownRows = (warehousesList = [], subProducts = []) =>
    (Array.isArray(warehousesList) ? warehousesList : []).map((wh) => ({
        id: wh.id,
        name: wh.name,
        quantity: getRootProductWarehouseStock(subProducts, wh),
    }));

export const PACK_SIZE_UNITS = [
    { value: "g", en: "g", bn: "গ্রাম", label: "Gram (g / গ্রাম)" },
    { value: "kg", en: "kg", bn: "কেজি", label: "Kilogram (kg / কেজি)" },
    { value: "ml", en: "ml", bn: "মিলি", label: "Milliliter (ml / মিলি)" },
    { value: "l", en: "L", bn: "লিটার", label: "Liter (L / লিটার)" },
    { value: "pcs", en: "pcs", bn: "পিস", label: "Piece (pcs / পিস)" },
    { value: "box", en: "box", bn: "বক্স", label: "Box (box / বক্স)" },
    { value: "pack", en: "pack", bn: "প্যাকেট", label: "Pack (pack / প্যাকেট)" },
];

const BANGLA_DIGITS = ["০", "১", "২", "৩", "৪", "৫", "৬", "৭", "৮", "৯"];

export const toBanglaDigits = (value) =>
    String(value ?? "").replace(/\d/g, (d) => BANGLA_DIGITS[Number(d)]);

export const isBanglaLocale = (localeOverride) => {
    if (localeOverride) {
        return String(localeOverride).toLowerCase().startsWith("bn");
    }
    if (typeof window !== "undefined") {
        const stored =
            window.localStorage?.getItem("updated_language") ||
            document.documentElement?.lang ||
            "";
        if (String(stored).toLowerCase().startsWith("bn")) {
            return true;
        }
    }
    return false;
};

export const formatPackSizeLabel = (packSize, packSizeUnit, localeOverride = null) => {
    if (packSize === null || packSize === undefined || packSize === "") {
        return null;
    }
    const num = Number(packSize);
    if (!Number.isFinite(num) || num <= 0) {
        return null;
    }

    const formattedNum = Number.isInteger(num) ? String(num) : String(parseFloat(num.toFixed(3)));
    const unitKey = String(packSizeUnit || "g").trim().toLowerCase();
    const unitDef = PACK_SIZE_UNITS.find((u) => u.value === unitKey);
    const useBangla = isBanglaLocale(localeOverride);

    const numText = useBangla ? toBanglaDigits(formattedNum) : formattedNum;
    const unitText = unitDef
        ? useBangla
            ? unitDef.bn
            : unitDef.en
        : packSizeUnit || "";

    return `${numText} ${unitText}`.trim();
};

/**
 * Canonical Product Name + Variation Name / Pack Size formatter.
 * Never duplicates parent + variation or pack size, and never drops parent name.
 */
export const formatProductVariationLabel = (mainProductOrName, subProduct, localeOverride = null) => {
    const parentName =
        typeof mainProductOrName === "string"
            ? mainProductOrName.trim()
            : String(mainProductOrName?.attributes?.name || mainProductOrName?.name || "").trim();

    const attrs = subProduct?.attributes || subProduct || {};
    const variationName = String(
        attrs?.variation_product?.variation_type_name ||
            attrs?.variation_type_name ||
            attrs?.variation_type?.name ||
            ""
    ).trim();
    const subName = String(attrs?.name || "").trim();

    const packLabel = formatPackSizeLabel(attrs?.pack_size, attrs?.pack_size_unit, localeOverride);

    if (variationName) {
        const base = parentName || subName;
        const varWithPack =
            packLabel && !variationName.toLowerCase().includes(packLabel.toLowerCase())
                ? `${variationName} (${packLabel})`
                : variationName;
        if (!base) {
            return varWithPack;
        }
        return base.includes(variationName) ? base : `${base} — ${varWithPack}`;
    }

    const base = parentName || subName || "-";
    if (packLabel && base !== "-" && !base.includes(packLabel)) {
        return `${base} — ${packLabel}`;
    }

    return base;
};
