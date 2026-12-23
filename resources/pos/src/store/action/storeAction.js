import apiConfig from "../../config/apiConfig";
import { apiBaseURL, ROLES, storeActionType, toastType } from "../../constants";
import { getFormattedMessage } from "../../shared/sharedMethod";
import { fetchFrontSetting } from "./frontSettingAction";
import { fetchConfig } from "./configAction";
import { setLoading } from "./loadingAction";
import { addToast } from "./toastAction";
import { removeFromTotalRecord } from "./totalRecordAction";
import { callFetchDataApi } from "./updateBrand";
import { clearQuotaExceededAlert, fetchPortalSubscription, fetchPortalUsage } from "./subscriptionPortalAction";
import { fetchDashboardPreferences } from "./dashboardPreferencesAction";

export const fetchStore =
    (isLoading = true) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            let url = apiBaseURL.STORES + '?page[size]=0';

            apiConfig
                .get(url)
                .then((response) => {
                    dispatch({
                        type: storeActionType.FETCH_STORE,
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


export const addStore = (data, handleClose, clearData) => (dispatch) => {
    return apiConfig
        .post(apiBaseURL.STORES, data)
        .then((response) => {
            dispatch(
                addToast({
                    text: getFormattedMessage("store.success.create.message"),
                })
            );
            dispatch({
                type: storeActionType.ADD_STORE,
                payload: response.data.data,
            });
            dispatch(fetchStore());
            handleClose();
            if (typeof clearData === "function") {
                clearData();
            }
            return { ok: true, data: response?.data?.data };
        })
        .catch(({ response }) => {
            dispatch(
                addToast({
                    text: response?.data?.message || "Failed to create store.",
                    type: toastType.ERROR,
                })
            );
            return {
                ok: false,
                message: response?.data?.message || "Failed to create store.",
                errors: response?.data?.errors || {},
            };
        });
};

export const editStore =
    (storeId, store, handleClose) => async (dispatch) => {
        return apiConfig
            .post(apiBaseURL.STORES + "/" + storeId, store)
            .then((response) => {
                dispatch(callFetchDataApi(true));
                dispatch(fetchStore(false));
                dispatch(fetchFrontSetting());
                handleClose(false);
                dispatch(
                    addToast({
                        text: getFormattedMessage("store.success.edit.message"),
                    })
                );
                return { ok: true, data: response?.data?.data };
            })
            .catch(({ response }) => {
                dispatch(
                    addToast({
                        text: response?.data?.message || "Failed to update store.",
                        type: toastType.ERROR,
                    })
                );
                return {
                    ok: false,
                    message: response?.data?.message || "Failed to update store.",
                    errors: response?.data?.errors || {},
                };
            });
    };

export const deleteStore = (storeId) => async (dispatch) => {
    apiConfig
        .delete(apiBaseURL.STORES + "/" + storeId)
        .then((response) => {
            dispatch(removeFromTotalRecord(1));
            dispatch({
                type: storeActionType.DELETE_STORE,
                payload: storeId,
            });
            dispatch(callFetchDataApi(true));
            dispatch(
                addToast({
                    text: getFormattedMessage("store.success.delete.message"),
                })
            );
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

export const changeStore =
    (storeId, store, setSelectedStore, navigate) => async (dispatch, getState) => {
        try {
            const response = await apiConfig.post(
                apiBaseURL.CHANGE_STORES + "/" + storeId,
                store
            );
            if (typeof setSelectedStore === "function") {
                setSelectedStore(store);
            }
            dispatch(
                addToast({
                    text: getFormattedMessage("store.changed.message"),
                })
            );
            if (typeof navigate === "function") {
                navigate('/dashboard');
            }
            dispatch(fetchStore(false));
            dispatch(fetchFrontSetting());
            dispatch(fetchConfig());
            dispatch(clearQuotaExceededAlert());
            const currentState = typeof getState === "function" ? getState() : {};
            const loginUser = currentState?.loginUser;
            const allConfigData = currentState?.allConfigData;
            const isAccountOwner =
                loginUser?.roles === ROLES.ADMIN &&
                !allConfigData?.is_sub_user &&
                allConfigData?.is_account_owner !== false;
            if (isAccountOwner) {
                dispatch(fetchPortalSubscription());
                dispatch(fetchPortalUsage());
            }
            dispatch(fetchDashboardPreferences());
            return { ok: true, data: response?.data };
        } catch (error) {
            const message =
                error?.response?.data?.message ||
                "Failed to switch store.";
            dispatch(
                addToast({
                    text: message,
                    type: toastType.ERROR,
                })
            );
            return { ok: false, message };
        }
    };

export const changeStoreStatus = (storeId) => async (dispatch) => {
    try {
        const response = await apiConfig.post(apiBaseURL.CHANGE_STATUS + "/" + storeId);
        dispatch(fetchStore());
        dispatch(
            addToast({
                text: response?.data?.message,
            })
        );
        return { success: true };
    } catch ({ response }) {
        dispatch(
            addToast({
                text: response?.data?.message,
                type: toastType.ERROR,
            })
        );
        return { success: false };
    }
};
