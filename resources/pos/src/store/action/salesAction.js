import apiConfig from "../../config/apiConfig";
import { apiBaseURL, saleActionType, toastType } from "../../constants";
import { addToast } from "./toastAction";
import {
    addInToTotalRecord,
    removeFromTotalRecord,
    setTotalRecord,
} from "./totalRecordAction";
import { setLoading } from "./loadingAction";
import requestParam from "../../shared/requestParam";
import { getFormattedMessage } from "../../shared/sharedMethod";
import { callSaleApi } from "./saleApiAction";
import { setSavingButton } from "./saveButtonAction";
import { callFetchDataApi } from "./updateBrand";
import isEmpty from "lodash/isEmpty";

export const fetchSales =
    (filter = {}, isLoading = true, shouldAppend = false, options = {}) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            const admin = true;
            let url = apiBaseURL.SALES;
            if (
                !isEmpty(filter) &&
                (filter.page ||
                    filter.pageSize ||
                    filter.search ||
                    filter.order_By ||
                    filter.created_at ||
                    filter.customer_id ||
                    filter.user_id ||
                    filter.terminal_id ||
                    filter.shift_id ||
                    filter.warehouse_id ||
                    filter.start_date ||
                    filter.end_date ||
                    filter.status ||
                    filter.payment_status ||
                    filter.payment_type ||
                    filter.lifecycle_filter ||
                    filter.include_summary)
            ) {
                url += requestParam(filter, admin, null, null, url);
            }
            await apiConfig
                .get(url)
                .then((response) => {
                    const payload = response?.data?.data;
                    if (!Array.isArray(payload)) {
                        throw new Error("Invalid sales report response payload.");
                    }
                    const total =
                        response?.data?.meta?.total !== undefined &&
                        response.data.meta.total >= 0
                            ? response.data.meta.total
                            : payload.length;
                    dispatch({
                        type: saleActionType.FETCH_SALES,
                        payload,
                        meta: { append: shouldAppend },
                    });
                    dispatch(setTotalRecord(total));
                    if (typeof options?.onSummary === "function") {
                        options.onSummary(response?.data?.report_summary || null);
                    }
                    if (typeof options?.onSuccess === "function") {
                        options.onSuccess(response.data);
                    }
                    dispatch(callSaleApi(false));
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                })
                .catch((error) => {
                    const message =
                        error?.response?.data?.message ||
                        error?.message ||
                        getFormattedMessage("globally.error-message") ||
                        "Failed to load sales records.";
                    if (typeof options?.onError === "function") {
                        options.onError(message);
                    }
                    dispatch(
                        addToast({
                            text: message,
                            type: toastType.ERROR,
                        })
                    );
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                });
        };

export const fetchSale =
    (saleId, singleSale, isLoading = true) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            await apiConfig
                .get(apiBaseURL.SALES + "/" + saleId + "/edit", singleSale)
                .then((response) => {
                    dispatch({
                        type: saleActionType.FETCH_SALE,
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

export const addSale = (sale, navigate) => async (dispatch) => {
    dispatch(setSavingButton(true));
    await apiConfig
        .post(apiBaseURL.SALES, sale)
        .then((response) => {
            dispatch({
                type: saleActionType.ADD_SALE,
                payload: response.data.data,
            });
            dispatch(
                addToast({
                    text: getFormattedMessage("sale.success.create.message"),
                })
            );
            dispatch(addInToTotalRecord(1));
            navigate("/user/sales");
            dispatch(setSavingButton(false));
        })
        .catch(({ response }) => {
            dispatch(setSavingButton(false));
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const editSale = (saleId, sale, navigate) => async (dispatch) => {
    dispatch(setSavingButton(true));
    await apiConfig
        .patch(apiBaseURL.SALES + "/" + saleId, sale)
        .then((response) => {
            dispatch(
                addToast({
                    text: getFormattedMessage("sale.success.edit.message"),
                })
            );
            navigate("/user/sales");
            dispatch(setSavingButton(false));
        })
        .catch(({ response }) => {
            dispatch(setSavingButton(false));
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const deleteSale = (userId, onError) => async (dispatch) => {
    let success = false;
    await apiConfig
        .delete(apiBaseURL.SALES + "/" + userId)
        .then(() => {
            dispatch(callFetchDataApi(true));
            dispatch(removeFromTotalRecord(1));
            dispatch({ type: saleActionType.DELETE_SALE, payload: userId });
            dispatch(
                addToast({
                    text: getFormattedMessage("sale.success.delete.message"),
                })
            );
            success = true;
        })
        .catch((error) => {
            const message =
                error?.response?.data?.message ||
                error?.message ||
                "Failed to delete sale. Please try again.";
            dispatch(
                addToast({
                    text: message,
                    type: toastType.ERROR,
                })
            );
            if (typeof onError === "function") {
                onError(message);
            }
        });
    return success;
};
