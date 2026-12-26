import apiConfig from "../../config/apiConfig";
import { apiBaseURL, taxActionType, toastType } from "../../constants";
import { getFormattedMessage } from "../../shared/sharedMethod";
import { setLoading } from "./loadingAction";
import { addToast } from "./toastAction";
import { addInToTotalRecord, removeFromTotalRecord, setTotalRecord } from "./totalRecordAction";

export const fetchTax =
    (isLoading = true, options = {}) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            let url = apiBaseURL.TAXES + "?page[size]=0";

            apiConfig
                .get(url)
                .then((response) => {
                    const payload = Array.isArray(response?.data?.data) ? response.data.data : [];
                    dispatch({
                        type: taxActionType.FETCH_TAX,
                        payload,
                    });
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                    if (options?.updateTotalRecord !== false) {
                        const metaTotal = response?.data?.meta?.total;
                        dispatch(
                            setTotalRecord(
                                metaTotal !== undefined && metaTotal >= 0
                                    ? metaTotal
                                    : payload.length
                            )
                        );
                    }
                })
                .catch((error) => {
                    const message =
                        error?.response?.data?.message ||
                        error?.message ||
                        "Failed to load taxes.";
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

export const addTax = (data, handleClose, clearData) => (dispatch) => {
    apiConfig
        .post(apiBaseURL.TAXES, data)
        .then((response) => {
            dispatch(
                addToast({
                    text: getFormattedMessage("tax.save.success.message"),
                })
            );
            dispatch({
                type: taxActionType.ADD_TAX,
                payload: response.data.data,
            });
            handleClose();
            clearData();
        })
        .catch(({ response }) => {
            dispatch(
                addToast({
                    text: response.data.message,
                    type: toastType.ERROR,
                })
            );
        });
};

export const editTax =
    (taxes, taxId, handleClose) => async (dispatch) => {
        apiConfig
            .post(apiBaseURL.TAXES + "/" + taxId, taxes)
            .then((response) => {
                handleClose(false);
                dispatch({
                    type: taxActionType.EDIT_TAXES,
                    payload: response.data.data,
                });
                dispatch(
                    addToast({
                        text: getFormattedMessage("tax.edit.success.message"),
                    })
                );
                dispatch(addInToTotalRecord(1));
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


export const deleteTax = (taxId) => async (dispatch) => {
    apiConfig
        .delete(apiBaseURL.TAXES + "/" + taxId)
        .then((response) => {
            dispatch(
                addToast({
                    text: getFormattedMessage("tax.deleted.success.message"),
                })
            );
            dispatch(removeFromTotalRecord(1));
            dispatch({
                type: taxActionType.DELETE_TAXES,
                payload: taxId,
            });
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response.data.message, type: toastType.ERROR })
            );
        });
};

export const changeTaxStatus =
    (storeId) =>
        async (dispatch) => {
            apiConfig
                .get(apiBaseURL.TAXES + "/status-change" + "/" + storeId)
                .then((response) => {
                    dispatch(fetchTax());
                    dispatch(
                        addToast({
                            text: response.data.message,
                        })
                    );
                })
                .catch(({ response }) => {
                    dispatch(
                        addToast({
                            text: response.data.message,
                            type: toastType.ERROR,
                        })
                    );
                });
        };