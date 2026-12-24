import apiConfig from "../../config/apiConfig";
import { purchaseCatalogActionType } from "../../constants";

export const PURCHASE_CATALOG_PAGE_SIZE = 24;

let latestPurchaseCatalogRequestId = 0;

export const buildPurchaseCatalogUrl = ({
    warehouseId = null,
    categoryId = 0,
    brandId = 0,
    productType = 0,
    stockStatus = "all",
    sort = "",
    search = "",
    page = 1,
    pageSize = PURCHASE_CATALOG_PAGE_SIZE,
} = {}) => {
    const normalizedPage = Math.max(1, Number(page) || 1);
    const normalizedPageSize = Math.max(
        1,
        Math.min(100, Number(pageSize) || PURCHASE_CATALOG_PAGE_SIZE)
    );
    const hasWarehouse =
        warehouseId !== null &&
        warehouseId !== undefined &&
        warehouseId !== "" &&
        Number(warehouseId) > 0;

    const params = new URLSearchParams();
    params.set("purchase_catalog", "1");
    params.set("page[size]", String(normalizedPageSize));
    params.set("page[number]", String(normalizedPage));

    if (hasWarehouse) {
        params.set("warehouse_id", String(Number(warehouseId)));
    }
    if (categoryId !== null && categoryId !== undefined && Number(categoryId) > 0) {
        params.set("category_id", String(Number(categoryId)));
    }
    if (brandId !== null && brandId !== undefined && Number(brandId) > 0) {
        params.set("brand_id", String(Number(brandId)));
    }
    if (productType !== null && productType !== undefined && Number(productType) > 0) {
        params.set("product_type", String(Number(productType)));
    }
    if (typeof sort === "string" && sort.trim() !== "") {
        params.set("sort", sort.trim());
    }

    const trimmedSearch = typeof search === "string" ? search.trim() : "";
    if (trimmedSearch !== "") {
        params.set("search", trimmedSearch);
    }

    if (hasWarehouse && (stockStatus === "in_stock" || stockStatus === "out_of_stock")) {
        params.set("stock_status", stockStatus);
    }

    return `main-products?${params.toString()}`;
};

export const fetchPurchaseCatalog =
    (query = {}, options = {}) =>
    async (dispatch) => {
        const requestId = ++latestPurchaseCatalogRequestId;
        const normalizedPage = Math.max(1, Number(query.page) || 1);
        const append = Boolean(options.append ?? normalizedPage > 1);

        dispatch({
            type: purchaseCatalogActionType.FETCH_PURCHASE_CATALOG_REQUEST,
            meta: { append, page: normalizedPage },
        });

        const url = buildPurchaseCatalogUrl({
            ...query,
            page: normalizedPage,
        });

        try {
            const response = await apiConfig.get(url);

            if (requestId !== latestPurchaseCatalogRequestId) {
                return null;
            }

            const items = Array.isArray(response?.data?.data)
                ? response.data.data
                : [];
            const rawMeta = response?.data?.meta || {};
            const meta = {
                current_page: Number(rawMeta.current_page) || normalizedPage,
                last_page: Math.max(1, Number(rawMeta.last_page) || 1),
                per_page:
                    Number(rawMeta.per_page) ||
                    Number(query.pageSize) ||
                    PURCHASE_CATALOG_PAGE_SIZE,
                total:
                    rawMeta.total !== undefined && rawMeta.total !== null
                        ? Number(rawMeta.total)
                        : items.length,
            };

            dispatch({
                type: purchaseCatalogActionType.FETCH_PURCHASE_CATALOG_SUCCESS,
                payload: items,
                meta: {
                    ...meta,
                    append,
                },
            });

            return { items, meta };
        } catch (error) {
            if (requestId !== latestPurchaseCatalogRequestId) {
                return null;
            }

            const message =
                error?.response?.data?.message ||
                error?.message ||
                "Unable to load product catalog.";

            dispatch({
                type: purchaseCatalogActionType.FETCH_PURCHASE_CATALOG_ERROR,
                payload: message,
                meta: { append, page: normalizedPage },
            });

            return null;
        }
    };

export const resetPurchaseCatalog = () => ({
    type: purchaseCatalogActionType.RESET_PURCHASE_CATALOG,
});

export const fetchPurchaseMainProductVariations = async (
    mainProductId,
    warehouseId = null
) => {
    const params = new URLSearchParams({ purchase_catalog: "1", active_children_only: "1" });
    if (warehouseId !== null && warehouseId !== undefined && Number(warehouseId) > 0) {
        params.set("warehouse_id", String(Number(warehouseId)));
    }
    const response = await apiConfig.get(
        `main-products/${mainProductId}?${params.toString()}`
    );
    return response?.data?.data || null;
};

export const lookupPurchaseProductByBarcode = async (
    rawCode,
    warehouseId = null
) => {
    const code = typeof rawCode === "string" ? rawCode.trim() : "";
    if (!code) {
        return { kind: "empty" };
    }

    const barcodeParams = new URLSearchParams({ barcode: code });
    if (warehouseId !== null && warehouseId !== undefined && Number(warehouseId) > 0) {
        barcodeParams.set("warehouse_id", String(Number(warehouseId)));
    }

    try {
        const res = await apiConfig.get(
            `products/by-barcode?${barcodeParams.toString()}`
        );
        const product = res?.data?.data;
        if (product) {
            return { kind: "product", product };
        }
    } catch (err) {
        // Fallback to parent lookup when user scans parent product code or non-404 fails cleanly
        const status = err?.response?.status;
        if (status && status !== 404) {
            throw err;
        }
    }

    const catalogUrl = buildPurchaseCatalogUrl({
        warehouseId,
        search: code,
        page: 1,
        pageSize: 10,
    });
    const catalogRes = await apiConfig.get(catalogUrl);
    const matches = Array.isArray(catalogRes?.data?.data)
        ? catalogRes.data.data
        : [];
    const normalized = code.toLowerCase();

    for (const mainProduct of matches) {
        const children = Array.isArray(mainProduct?.attributes?.products)
            ? mainProduct.attributes.products
            : [];
        const exactChild = children.find((child) => {
            const cCode = String(child?.code || "").trim().toLowerCase();
            const pCode = String(child?.product_code || "").trim().toLowerCase();
            return cCode === normalized || pCode === normalized;
        });
        if (exactChild) {
            return {
                kind: "product",
                product: {
                    id: exactChild.id,
                    attributes: exactChild,
                },
                parentProduct: mainProduct,
            };
        }
        const parentCode = String(mainProduct?.attributes?.code || "")
            .trim()
            .toLowerCase();
        if (parentCode === normalized) {
            if (
                Number(mainProduct?.attributes?.product_type) === 2 ||
                children.length > 1
            ) {
                return { kind: "variable", mainProduct };
            }
            if (children.length === 1) {
                return {
                    kind: "product",
                    product: {
                        id: children[0].id,
                        attributes: children[0],
                    },
                    parentProduct: mainProduct,
                };
            }
        }
    }

    if (matches.length === 1) {
        const singleMatch = matches[0];
        const children = Array.isArray(singleMatch?.attributes?.products)
            ? singleMatch.attributes.products
            : [];
        if (
            Number(singleMatch?.attributes?.product_type) === 2 ||
            children.length > 1
        ) {
            return { kind: "variable", mainProduct: singleMatch };
        }
        if (children.length === 1) {
            return {
                kind: "product",
                product: {
                    id: children[0].id,
                    attributes: children[0],
                },
                parentProduct: singleMatch,
            };
        }
    }

    return { kind: "not_found" };
};
