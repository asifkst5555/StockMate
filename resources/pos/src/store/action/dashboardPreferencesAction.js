import apiConfig from "../../config/apiConfig";
import { apiBaseURL, dashboardPreferencesActionType, toastType } from "../../constants";
import { addToast } from "./toastAction";

export const fetchDashboardPreferences = () => async (dispatch) => {
    dispatch({
        type: dashboardPreferencesActionType.DASHBOARD_PREFERENCES_LOADING,
        payload: true,
    });

    try {
        const response = await apiConfig.get(apiBaseURL.DASHBOARD_PREFERENCES);
        const payload = response?.data?.data || {};
        dispatch({
            type: dashboardPreferencesActionType.FETCH_DASHBOARD_PREFERENCES,
            payload,
        });
        return { ok: true, data: payload };
    } catch (error) {
        const message =
            error?.response?.data?.message || "Failed to load dashboard preferences.";
        dispatch({
            type: dashboardPreferencesActionType.DASHBOARD_PREFERENCES_ERROR,
            payload: message,
        });
        return { ok: false, message };
    }
};

export const saveDashboardPreferences = (values) => async (dispatch) => {
    dispatch({
        type: dashboardPreferencesActionType.DASHBOARD_PREFERENCES_SAVING,
        payload: true,
    });

    try {
        const response = await apiConfig.put(apiBaseURL.DASHBOARD_PREFERENCES, values);
        const payload = response?.data?.data || {};
        dispatch({
            type: dashboardPreferencesActionType.UPDATE_DASHBOARD_PREFERENCES,
            payload,
        });
        dispatch(
            addToast({
                text: response?.data?.message || "Dashboard preferences saved successfully.",
                type: toastType.SUCCESS,
            })
        );
        return { ok: true, data: payload };
    } catch (error) {
        const message =
            error?.response?.data?.message || "Failed to save dashboard preferences.";
        dispatch({
            type: dashboardPreferencesActionType.DASHBOARD_PREFERENCES_ERROR,
            payload: message,
        });
        dispatch(
            addToast({
                text: message,
                type: toastType.ERROR,
            })
        );
        return { ok: false, message };
    }
};

export const rememberDashboardSessionState = (statePatch) => async (dispatch) => {
    try {
        const response = await apiConfig.patch(
            apiBaseURL.DASHBOARD_PREFERENCES_SESSION,
            statePatch
        );
        const payload = response?.data?.data;
        if (payload) {
            dispatch({
                type: dashboardPreferencesActionType.UPDATE_DASHBOARD_PREFERENCES,
                payload,
            });
        }
        return { ok: true, data: payload };
    } catch {
        return { ok: false };
    }
};

export const resetDashboardPreferences = () => async (dispatch) => {
    dispatch({
        type: dashboardPreferencesActionType.DASHBOARD_PREFERENCES_SAVING,
        payload: true,
    });

    try {
        const response = await apiConfig.post(apiBaseURL.DASHBOARD_PREFERENCES_RESET);
        const payload = response?.data?.data || {};
        dispatch({
            type: dashboardPreferencesActionType.RESET_DASHBOARD_PREFERENCES,
            payload,
        });
        dispatch(
            addToast({
                text:
                    response?.data?.message ||
                    "Dashboard preferences reset to defaults.",
                type: toastType.SUCCESS,
            })
        );
        return { ok: true, data: payload };
    } catch (error) {
        const message =
            error?.response?.data?.message || "Failed to reset dashboard preferences.";
        dispatch({
            type: dashboardPreferencesActionType.DASHBOARD_PREFERENCES_ERROR,
            payload: message,
        });
        dispatch(
            addToast({
                text: message,
                type: toastType.ERROR,
            })
        );
        return { ok: false, message };
    }
};

export const clearDashboardPreferences = () => ({
    type: dashboardPreferencesActionType.CLEAR_DASHBOARD_PREFERENCES,
});
