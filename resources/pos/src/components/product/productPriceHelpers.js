import { Permissions } from "../../constants";
import { currencySymbolHandling } from "../../shared/sharedMethod";

/**
 * Determine whether the active user permissions allow viewing/editing purchase cost.
 */
export const canViewProductCost = (permissions) => {
    if (!Array.isArray(permissions) || permissions.length === 0) {
        return false;
    }

    return (
        permissions.includes(Permissions.MANAGE_PRODUCTS) ||
        permissions.includes(Permissions.MANAGE_PURCHASE) ||
        permissions.includes(Permissions.MANAGE_REPORTS)
    );
};

/**
 * Format an optional price value, returning null when unconfigured.
 */
export const formatOptionalPrice = (value, allConfigData, currencySymbol) => {
    if (value === null || value === undefined || value === "") {
        return null;
    }

    const numericValue = Number(value);
    if (Number.isNaN(numericValue)) {
        return null;
    }

    return currencySymbolHandling(allConfigData, currencySymbol, numericValue);
};

/**
 * Format a single price or min-max range across a product's SKUs for a given price tier field.
 */
export const formatPriceTierSummary = (subProducts, field, allConfigData, currencySymbol) => {
    if (!Array.isArray(subProducts) || subProducts.length === 0) {
        return null;
    }

    const values = subProducts
        .map((item) => item?.[field])
        .filter((val) => val !== null && val !== undefined && val !== "")
        .map((val) => Number(val))
        .filter((val) => !Number.isNaN(val));

    if (values.length === 0) {
        return null;
    }

    const min = Math.min(...values);
    const max = Math.max(...values);

    if (min === max) {
        return currencySymbolHandling(allConfigData, currencySymbol, min);
    }

    return `${currencySymbolHandling(allConfigData, currencySymbol, min)} - ${currencySymbolHandling(allConfigData, currencySymbol, max)}`;
};
