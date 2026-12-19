export const ALLOWED_GRID_COLUMNS = [2, 3, 4, 5, 6];

export const POS_DISPLAY_DEFAULTS = {
    pos_grid_columns: 6,
    pos_show_product_image: true,
    pos_show_product_name: true,
    pos_show_product_price: true,
    pos_show_stock_badge: true,
    pos_show_sku: false,
    pos_show_brand: true,
    pos_show_category_filter: true,
    pos_show_brand_filter: true,
    pos_use_default_warehouse: true,
};

export const parseBoolSetting = (value, fallback) => {
    if (value === undefined || value === null || value === "") {
        return fallback;
    }
    if (typeof value === "boolean") {
        return value;
    }
    const normalized = String(value).trim().toLowerCase();
    if (normalized === "true" || normalized === "1") {
        return true;
    }
    if (normalized === "false" || normalized === "0") {
        return false;
    }
    return fallback;
};

export const parseGridColumns = (value) => {
    const parsed = parseInt(value, 10);
    return ALLOWED_GRID_COLUMNS.includes(parsed)
        ? parsed
        : POS_DISPLAY_DEFAULTS.pos_grid_columns;
};

export const resolvePosDisplayOptions = (settings) => {
    const attrs = settings?.attributes || {};

    return {
        gridColumns: parseGridColumns(attrs.pos_grid_columns),
        showProductImage: parseBoolSetting(
            attrs.pos_show_product_image,
            POS_DISPLAY_DEFAULTS.pos_show_product_image
        ),
        showProductName: parseBoolSetting(
            attrs.pos_show_product_name,
            POS_DISPLAY_DEFAULTS.pos_show_product_name
        ),
        showProductPrice: parseBoolSetting(
            attrs.pos_show_product_price,
            POS_DISPLAY_DEFAULTS.pos_show_product_price
        ),
        showStockBadge: parseBoolSetting(
            attrs.pos_show_stock_badge,
            POS_DISPLAY_DEFAULTS.pos_show_stock_badge
        ),
        showSku: parseBoolSetting(
            attrs.pos_show_sku,
            POS_DISPLAY_DEFAULTS.pos_show_sku
        ),
        showBrand: parseBoolSetting(
            attrs.pos_show_brand,
            POS_DISPLAY_DEFAULTS.pos_show_brand
        ),
        showCategoryFilter: parseBoolSetting(
            attrs.pos_show_category_filter,
            POS_DISPLAY_DEFAULTS.pos_show_category_filter
        ),
        showBrandFilter: parseBoolSetting(
            attrs.pos_show_brand_filter,
            POS_DISPLAY_DEFAULTS.pos_show_brand_filter
        ),
    };
};
