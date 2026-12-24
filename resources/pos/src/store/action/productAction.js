import apiConfig from "../../config/apiConfigWthFormData";
import apiConfigJson from "../../config/apiConfig";
import { apiBaseURL, constants, productActionType, toastType } from "../../constants";
import { addToast } from "./toastAction";
import {
    setTotalRecord,
    addInToTotalRecord,
    removeFromTotalRecord,
} from "./totalRecordAction";
import requestParam from "../../shared/requestParam";
import { setLoading } from "./loadingAction";
import { getFormattedMessage } from "../../shared/sharedMethod";
import { setSavingButton } from "./saveButtonAction";
import { callImportProductApi } from "./importProductApiAction";
import { callFetchDataApi } from "./updateBrand";
import isEmpty from "lodash/isEmpty";
import { loadPaginatedProducts } from "../../shared/utils/paginatedProductLoader";

export const fetchProducts =
    (filter = {}, isLoading = true) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            let url = apiBaseURL.PRODUCTS;
            if (
                !isEmpty(filter) &&
                (filter.page ||
                    filter.pageSize ||
                    filter.search ||
                    filter.order_By ||
                    filter.created_at)
            ) {
                url += requestParam(filter, null, null, null, url);
            }
            apiConfig
                .get(url)
                .then((response) => {
                    dispatch({
                        type: productActionType.FETCH_PRODUCTS,
                        payload: response.data.data,
                    });
                    dispatch(
                        setTotalRecord(
                            response.data.meta.total !== undefined &&
                                response.data.meta.total >= 0
                                ? response.data.meta.total
                                : response.data.data.total
                        )
                    );
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                })
                .catch(({ response }) => {
                    dispatch(
                        addToast({
                            text: response?.data?.message,
                            type: toastType.ERROR,
                        })
                    );
                });
        };

export const fetchProduct =
    (productId, singleProduct, isLoading = true) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            apiConfig
                .get(apiBaseURL.PRODUCTS + "/" + productId, singleProduct)
                .then((response) => {
                    dispatch({
                        type: productActionType.FETCH_PRODUCT,
                        payload: response.data.data,
                    });
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                })
                .catch(({ response }) => {
                    dispatch(
                        addToast({
                            text: response?.data?.message,
                            type: toastType.ERROR,
                        })
                    );
                });
        };

export const addProduct = (product, navigate) => async (dispatch) => {
    dispatch(setSavingButton(true));
    await apiConfig
        .post(apiBaseURL.PRODUCTS, product)
        .then((response) => {
            dispatch(fetchMainProduct(product.get('main_product_id'), false));
            dispatch(
                addToast({
                    text: getFormattedMessage("product.success.create.message"),
                })
            );
            dispatch(setSavingButton(false));
        })
        .catch(({ response }) => {
            dispatch(setSavingButton(false));
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const editProduct =
    (productId, product, navigate) => async (dispatch) => {
        dispatch(setSavingButton(true));
        apiConfig
            .post(apiBaseURL.PRODUCTS + "/" + productId, product)
            .then((response) => {

                dispatch(fetchMainProduct(product.get('main_product_id'), false));
                dispatch(
                    addToast({
                        text: getFormattedMessage(
                            "product.success.edit.message"
                        ),
                    })
                );
                dispatch(setSavingButton(false));
            })
            .catch(({ response }) => {
                dispatch(setSavingButton(false));
                dispatch(
                    addToast({
                        text: response?.data?.message,
                        type: toastType.ERROR,
                    })
                );
            });
    };

export const deleteProduct = (productId, mainProductId) => async (dispatch) => {
    apiConfig
        .delete(apiBaseURL.PRODUCTS + "/" + productId)
        .then((response) => {
            dispatch(fetchMainProduct(mainProductId, false));
            dispatch(
                addToast({
                    text: getFormattedMessage("product.success.delete.message"),
                })
            );
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

let latestFetchAllProductsRequestId = 0;

export const fetchAllProducts = () => async (dispatch) => {
    const requestId = ++latestFetchAllProductsRequestId;

    try {
        const products = await loadPaginatedProducts({
            client: apiConfig,
            endpoint: "products",
        });

        if (requestId !== latestFetchAllProductsRequestId) {
            return;
        }

        dispatch({
            type: productActionType.FETCH_ALL_PRODUCTS,
            payload: products,
        });
        return products;
    } catch (error) {
        if (requestId !== latestFetchAllProductsRequestId) {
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

let latestFetchProductsByWarehouseRequestId = 0;

export const fetchProductsByWarehouse = (id) => async (dispatch) => {
    const requestId = ++latestFetchProductsByWarehouseRequestId;
    const params = {};

    if (id !== undefined && id !== null) {
        params.warehouse_id = id;
    }

    try {
        const products = await loadPaginatedProducts({
            client: apiConfig,
            endpoint: "products",
            params,
        });

        if (requestId !== latestFetchProductsByWarehouseRequestId) {
            return;
        }

        dispatch({
            type: productActionType.FETCH_PRODUCTS_BY_WAREHOUSE,
            payload: products,
        });
        return products;
    } catch (error) {
        if (requestId !== latestFetchProductsByWarehouseRequestId) {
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

export const addImportProduct = (importProduct, onSuccess = null) => async (dispatch) => {
    return apiConfig
        .post(apiBaseURL.IMPORT_PRODUCT, importProduct)
        .then((response) => {
            dispatch(setLoading(false));
            const data = response?.data?.data;
            if (data?.queued) {
                dispatch(setActiveProductImport(data));
                dispatch(setProductImportStatus(data));
                dispatch(addToast({ text: response?.data?.message || 'Product import queued successfully' }));
                if (onSuccess) {
                    onSuccess(data);
                }
                return data;
            } else {
                dispatch(callImportProductApi(true));
                dispatch(addToast({ text: response?.data?.message }));
                dispatch(addInToTotalRecord(1));
                if (onSuccess) {
                    onSuccess(null);
                }
                return null;
            }
        })
        .catch(({ response }) => {
            dispatch(setLoading(false));
            dispatch(
                addToast({ text: response?.data?.message || 'Failed to upload import file', type: toastType.ERROR })
            );
            throw response;
        });
};

export const setActiveProductImport = (importData) => ({
    type: constants.SET_ACTIVE_PRODUCT_IMPORT,
    payload: importData,
});

export const setProductImportStatus = (statusData) => ({
    type: constants.SET_PRODUCT_IMPORT_STATUS,
    payload: statusData,
});

export const setProductImportPolling = (isPolling) => ({
    type: constants.SET_PRODUCT_IMPORT_POLLING,
    payload: isPolling,
});

export const fetchActiveProductImport = (storeId = null) => async (dispatch) => {
    try {
        const response = await apiConfigJson.get(apiBaseURL.IMPORT_PRODUCT_ACTIVE, {
            params: storeId ? { store_id: storeId } : {},
        });
        const data = response?.data?.data;
        dispatch(setActiveProductImport(data));
        if (data) {
            dispatch(setProductImportStatus(data));
        }
        return data;
    } catch (err) {
        return null;
    }
};

export const fetchProductImportStatus = (importId) => async (dispatch) => {
    try {
        const response = await apiConfigJson.get(`/import-products/${importId}/status`);
        const data = response?.data?.data;
        dispatch(setProductImportStatus(data));
        return data;
    } catch (err) {
        return null;
    }
};

export const cancelProductImport = (importId) => async (dispatch) => {
    try {
        const response = await apiConfigJson.post(`/import-products/${importId}/cancel`);
        dispatch(addToast({ text: response?.data?.message || 'Import cancelled successfully.' }));
        const status = await dispatch(fetchProductImportStatus(importId));
        return status;
    } catch (err) {
        dispatch(addToast({ text: err?.response?.data?.message || 'Failed to cancel import', type: toastType.ERROR }));
        return null;
    }
};

export const fetchProductImportErrors = (importId, page = 1, perPage = 25) => async (dispatch) => {
    try {
        const response = await apiConfigJson.get(`/import-products/${importId}/errors`, {
            params: { page, per_page: perPage },
        });
        const data = response?.data?.data;
        dispatch({
            type: constants.SET_PRODUCT_IMPORT_ERRORS,
            payload: data,
        });
        return data;
    } catch (err) {
        return null;
    }
};

export const fetchProductImportHistory = (storeId = null, page = 1, perPage = 10) => async (dispatch) => {
    try {
        const params = { page, per_page: perPage };
        if (storeId) {
            params.store_id = storeId;
        }
        const response = await apiConfigJson.get(apiBaseURL.IMPORT_PRODUCT_HISTORY, { params });
        const data = response?.data?.data;
        dispatch({
            type: constants.SET_PRODUCT_IMPORT_HISTORY,
            payload: data,
        });
        return data;
    } catch (err) {
        return null;
    }
};

export const downloadProductImportErrorCsv = (importId) => async (dispatch) => {
    try {
        const response = await apiConfigJson.get(`/import-products/${importId}/export-errors`, {
            responseType: 'blob',
        });
        const blob = new Blob([response.data], { type: 'text/csv;charset=utf-8;' });
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', `failed_products_import_${importId}.csv`);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
    } catch (err) {
        dispatch(addToast({ text: 'Failed to download failed rows CSV.', type: toastType.ERROR }));
    }
};
export const fetchAllMainProducts = (filter = {}, isLoading = true) => async (dispatch) => {
    if (isLoading) {
        dispatch(setLoading(true));
    }
    let url = apiBaseURL.MAIN_PRODUCTS;
    if (
        !isEmpty(filter) &&
        (filter.page ||
            filter.pageSize ||
            filter.search ||
            filter.order_By ||
            filter.created_at)
    ) {
        url += requestParam(filter, null, null, null, url);
    }

    apiConfig
        .get(url)
        .then((response) => {
            dispatch({
                type: productActionType.FETCH_ALL_MAIN_PRODUCTS,
                payload: response.data.data,
            });

            dispatch(
                setTotalRecord(
                    response.data.meta.total !== undefined &&
                        response.data.meta.total >= 0
                        ? response.data.meta.total
                        : response.data.data.total
                )
            );
            if (isLoading) {
                dispatch(setLoading(false));
            }
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
}

export const deleteMainProduct = (productId) => async (dispatch) => {
    apiConfig
        .delete(apiBaseURL.MAIN_PRODUCTS + "/" + productId)
        .then((response) => {
            dispatch(removeFromTotalRecord(1));
            dispatch({
                type: productActionType.DELETE_MAIN_PRODUCT,
                payload: productId,
            });
            dispatch(callFetchDataApi(true));
            dispatch(
                addToast({
                    text: getFormattedMessage("product.success.delete.message"),
                })
            );
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const fetchMainProduct =
    (productId, isLoading = true) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            return apiConfig
                .get(apiBaseURL.MAIN_PRODUCTS + "/" + productId)
                .then((response) => {
                    dispatch({
                        type: productActionType.FETCH_MAIN_PRODUCT,
                        payload: response.data.data,
                    });
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                    return response.data.data;
                })
                .catch(({ response }) => {
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                    dispatch(
                        addToast({
                            text: response?.data?.message || "Failed to load product details.",
                            type: toastType.ERROR,
                        })
                    );
                    throw response;
                });
        };

const extractFirstValidationError = (errorsObj) => {
    if (!errorsObj || typeof errorsObj !== "object") {
        return null;
    }
    const vals = Object.values(errorsObj).flat();
    return vals.length > 0 ? String(vals[0]) : null;
};

export const addMainProduct = (product, navigate) => async (dispatch) => {
    dispatch(setSavingButton(true));
    try {
        const response = await apiConfig.post(apiBaseURL.MAIN_PRODUCTS, product);
        dispatch({
            type: productActionType.ADD_MAIN_PRODUCT,
            payload: response.data.data,
        });
        dispatch(
            addToast({
                text: getFormattedMessage("product.success.create.message"),
            })
        );
        navigate("/user/products");
        dispatch(addInToTotalRecord(1));
        dispatch(setSavingButton(false));
        return { ok: true, data: response?.data?.data };
    } catch (error) {
        dispatch(setSavingButton(false));
        const responseData = error?.response?.data;
        const errors = responseData?.errors && typeof responseData.errors === "object"
            ? responseData.errors
            : null;
        const message =
            responseData?.message ||
            extractFirstValidationError(errors) ||
            "Failed to save product. Please verify your entries and try again.";
        dispatch(addToast({ text: message, type: toastType.ERROR }));
        return { ok: false, message, errors };
    }
};

export const editMainProduct = (productId, product, navigate) => async (dispatch) => {
    dispatch(setSavingButton(true));
    try {
        const response = await apiConfig.post(apiBaseURL.MAIN_PRODUCTS + "/" + productId, product);
        navigate("/user/products");
        dispatch(
            addToast({
                text: getFormattedMessage("product.success.edit.message"),
            })
        );
        dispatch(setSavingButton(false));
        return { ok: true, data: response?.data?.data };
    } catch (error) {
        dispatch(setSavingButton(false));
        const responseData = error?.response?.data;
        const errors = responseData?.errors && typeof responseData.errors === "object"
            ? responseData.errors
            : null;
        const message =
            responseData?.message ||
            extractFirstValidationError(errors) ||
            "Failed to update product. Please verify your entries and try again.";
        dispatch(
            addToast({
                text: message,
                type: toastType.ERROR,
            })
        );
        return { ok: false, message, errors };
    }
};

export const generateBarcode = async (data) => {
    const response = await apiConfig.post(
        apiBaseURL.PRODUCTS + "/generate-barcode",
        data
    );
    return response?.data?.data;
};