import {
    posProductActionType,
    productActionType,
    toastType,
} from "../../../constants";
import apiConfig from "../../../config/apiConfig";
import { addToast } from "../toastAction";
import { setLoading } from "../loadingAction";
import { setTotalProductRecord, setTotalRecord } from "../totalRecordAction";
import { loadPaginatedProducts } from "../../../shared/utils/paginatedProductLoader";

let latestPosAllProductActionRequestId = 0;

export const posAllProductAction = () => async (dispatch) => {
    const requestId = ++latestPosAllProductActionRequestId;

    try {
        const products = await loadPaginatedProducts({
            client: apiConfig,
            endpoint: "products",
        });

        if (requestId !== latestPosAllProductActionRequestId) {
            return;
        }

        dispatch({
            type: posProductActionType.POS_ALL_PRODUCT,
            payload: products,
        });
        return products;
    } catch (error) {
        if (requestId !== latestPosAllProductActionRequestId) {
            return;
        }
        dispatch(
            addToast({
                text: error?.response?.data?.message,
                type: toastType.ERROR,
            })
        );
    }
};

let latestPosAllProductRequestId = 0;

export const posAllProduct =
    (warehouse, isLoading = true) =>
        async (dispatch) => {
            const requestId = ++latestPosAllProductRequestId;
            const params = {};
            if (warehouse !== undefined && warehouse !== null) {
                params.warehouse_id = warehouse;
            }

            if (isLoading) {
                dispatch(setLoading(true));
            }

            try {
                const products = await loadPaginatedProducts({
                    client: apiConfig,
                    endpoint: "products",
                    params,
                });

                if (requestId !== latestPosAllProductRequestId) {
                    return;
                }

                dispatch({
                    type: posProductActionType.POS_ALL_PRODUCTS,
                    payload: products,
                });
                if (isLoading) {
                    dispatch(setLoading(false));
                }
                return products;
            } catch (error) {
                if (requestId !== latestPosAllProductRequestId) {
                    return;
                }
                dispatch(
                    addToast({
                        text: error?.response?.data?.message,
                        type: toastType.ERROR,
                    })
                );
            }
        };

export const POS_PRODUCT_PAGE_SIZE = 24;

let latestFetchBrandRequestId = 0;

export const fetchBrandClickable =
    (
        brandId,
        categoryId,
        warehouse,
        pageNumber = 1,
        search = "",
        isProductSearch = false,
        isLoading = true,
        inStockOnly = false,
        pageSize = POS_PRODUCT_PAGE_SIZE
    ) =>
    async (dispatch) => {
        const requestId = ++latestFetchBrandRequestId;
        const normalizedPage = Math.max(1, Number(pageNumber) || 1);
        const normalizedPageSize = Math.max(
            1,
            Math.min(100, Number(pageSize) || POS_PRODUCT_PAGE_SIZE)
        );
        const normalizedSearch = typeof search === "string" ? search : "";

        if (isLoading) {
            dispatch(setLoading(true));
        }

        let url = `products?filter[brand_id]=${brandId ? brandId : ""
            }&filter[product_category_id]=${categoryId ? categoryId : ""
            }&warehouse_id=${warehouse ? warehouse : ""}&filter[search]=${encodeURIComponent(
                normalizedSearch
            )}&pos_sort=1`;
        if (inStockOnly) {
            url += `&in_stock_only=1`;
        }
        url += `&page[size]=${normalizedPageSize}&page[number]=${normalizedPage}`;

        await apiConfig
            .get(url)
            .then((response) => {
                if (requestId !== latestFetchBrandRequestId) {
                    return;
                }
                const payload = Array.isArray(response?.data?.data)
                    ? response.data.data
                    : [];
                dispatch({
                    type: productActionType.FETCH_BRAND_CLICKABLE,
                    payload,
                    meta: {
                        append: normalizedPage > 1,
                        page: normalizedPage,
                    },
                });
                const totalMeta =
                    response?.data?.meta?.total !== undefined &&
                    response.data.meta.total >= 0
                        ? response.data.meta.total
                        : response?.data?.data?.total;
                if (totalMeta !== undefined) {
                    if (!isProductSearch) {
                        dispatch(setTotalRecord(totalMeta));
                    }
                    dispatch(setTotalProductRecord(totalMeta));
                }
                if (isLoading) {
                    dispatch(setLoading(false));
                }
            })
            .catch(({ response }) => {
                if (requestId !== latestFetchBrandRequestId) {
                    return;
                }
                dispatch(
                    addToast({
                        text: response?.data?.message,
                        type: toastType.ERROR,
                    })
                );
                if (isLoading) {
                    dispatch(setLoading(false));
                }
            });
    };
