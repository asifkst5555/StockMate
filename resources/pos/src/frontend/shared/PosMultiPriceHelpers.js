export const PRICE_TYPES = {
    MRP: "mrp",
    SHOWROOM: "showroom",
    WHOLESALE: "wholesale",
};

export const PRICE_TYPE_LABELS = {
    [PRICE_TYPES.MRP]: "MRP",
    [PRICE_TYPES.SHOWROOM]: "Showroom",
    [PRICE_TYPES.WHOLESALE]: "Wholesale",
};

export const normalizeOptionalPrice = (value) => {
    if (value === null || value === undefined || value === "") {
        return null;
    }
    const parsed = Number(value);
    return Number.isFinite(parsed) && parsed >= 0 ? parsed : null;
};

export const formatPriceTypeLabel = (priceType) => {
    if (!priceType) {
        return null;
    }
    const key = String(priceType).toLowerCase().trim();
    return PRICE_TYPE_LABELS[key] || null;
};

export const getAvailablePriceOptions = (item) => {
    const mrp = normalizeOptionalPrice(item?.mrp_price ?? item?.product_price);
    const showroom = normalizeOptionalPrice(item?.showroom_price);
    const wholesale = normalizeOptionalPrice(item?.wholesale_price);

    return [
        {
            type: PRICE_TYPES.MRP,
            label: PRICE_TYPE_LABELS[PRICE_TYPES.MRP],
            price: mrp,
            available: mrp !== null,
        },
        {
            type: PRICE_TYPES.SHOWROOM,
            label: PRICE_TYPE_LABELS[PRICE_TYPES.SHOWROOM],
            price: showroom,
            available: showroom !== null,
        },
        {
            type: PRICE_TYPES.WHOLESALE,
            label: PRICE_TYPE_LABELS[PRICE_TYPES.WHOLESALE],
            price: wholesale,
            available: wholesale !== null,
        },
    ];
};

const computeDiscountAmount = (unitPrice, discountType, discountValue) => {
    const price = Number(unitPrice) || 0;
    const value = Number(discountValue) || 0;
    if (value <= 0) {
        return 0;
    }
    if (Number(discountType) === 2) {
        return parseFloat(value.toFixed(2));
    }
    if (Number(discountType) === 1) {
        return parseFloat(((price * value) / 100).toFixed(2));
    }
    return 0;
};

const computeTaxAmount = (unitPrice, discountAmount, taxType, taxValue) => {
    const price = Number(unitPrice) || 0;
    const taxRate = Number(taxValue) || 0;
    if (taxRate <= 0) {
        return 0;
    }
    const discountedPrice = Math.max(0, price - discountAmount);
    if (Number(taxType) === 1) {
        return parseFloat(((discountedPrice * taxRate) / 100).toFixed(2));
    }
    if (Number(taxType) === 2) {
        return parseFloat((discountedPrice - discountedPrice / (1 + taxRate / 100)).toFixed(2));
    }
    return 0;
};

export const applyPriceTypeToCartItem = (item, nextPriceType) => {
    const normalizedType = String(nextPriceType || "").toLowerCase().trim();
    const options = getAvailablePriceOptions(item);
    const selected = options.find((opt) => opt.type === normalizedType);

    if (!selected) {
        return {
            ok: false,
            error: "Invalid price type selected.",
            item,
        };
    }

    if (!selected.available || selected.price === null) {
        return {
            ok: false,
            error: `${selected.label} price is not configured for ${item?.name || "this product"}.`,
            item,
        };
    }

    const mrpPrice = normalizeOptionalPrice(item?.mrp_price ?? item?.product_price);
    const resolvedPrice = selected.price;
    const discountAmount = computeDiscountAmount(resolvedPrice, item?.discount_type, item?.discount_value);
    const taxAmount = computeTaxAmount(resolvedPrice, discountAmount, item?.tax_type, item?.tax_value);

    return {
        ok: true,
        error: null,
        item: {
            ...item,
            mrp_price: mrpPrice,
            price_type: normalizedType,
            product_price: resolvedPrice,
            net_unit_cost: resolvedPrice,
            discount_amount: discountAmount,
            tax_amount: taxAmount,
        },
    };
};
