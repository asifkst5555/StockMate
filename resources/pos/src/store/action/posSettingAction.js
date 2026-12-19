import apiConfig from "../../config/apiConfig";
import { apiBaseURL, posSettingActionType, toastType } from "../../constants";
import { setLoading } from "./loadingAction";
import { addToast } from "./toastAction";
import { fetchSetting } from "./settingAction";


export const fetchPosSetting =
    (isLoading = true) =>
        async (dispatch) => {
            if (isLoading) {
                dispatch(setLoading(true));
            }
            const url = apiBaseURL.POS_SETTINGS;

            return apiConfig
                .get(url)
                .then((response) => {
                    dispatch({
                        type: posSettingActionType.FETCH_POS_SETTING,
                        payload: response.data.data,
                    });
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                    return { ok: true, data: response.data.data };
                })
                .catch((error) => {
                    if (isLoading) {
                        dispatch(setLoading(false));
                    }
                    const message =
                        error?.response?.data?.message ||
                        'Failed to load POS settings.';
                    dispatch(
                        addToast({
                            text: message,
                            type: toastType.ERROR,
                        })
                    );
                    return { ok: false, message };
                });
        };


export const editPosSetting = (data) => (dispatch) => {
    return apiConfig
        .post(apiBaseURL.POS_SETTINGS + '/update', data)
        .then((response) => {
            dispatch(
                addToast({
                    text: response.data.message,
                    type: toastType.ADD_TOAST,
                })
            );
            dispatch(fetchPosSetting(false));
            dispatch(fetchSetting({}, false));
            return { ok: true, data: response.data };
        })
        .catch((error) => {
            const responseData = error?.response?.data;
            const message =
                responseData?.message ||
                'Failed to update POS settings.';
            dispatch(
                addToast({
                    text: message,
                    type: toastType.ERROR,
                })
            );
            return {
                ok: false,
                message,
                errors: responseData?.errors || {},
            };
        });
};