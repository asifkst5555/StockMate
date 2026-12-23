import apiConfig from "../../config/apiConfig";
import { apiBaseURL, dashboardActionType, toastType } from "../../constants";
import { addToast } from "./toastAction";
import { setLoading } from "./loadingAction";
import { buildDashboardFilterUrl } from "./dashboardFilterHelper";

export const fetchAllSalePurchaseCount = (filter = {}) => async (dispatch) => {
    dispatch(setLoading(true));
    const url = buildDashboardFilterUrl(apiBaseURL.ALL_SALE_PURCHASE, filter);

    return apiConfig
        .get(url)
        .then((response) => {
            dispatch({
                type: dashboardActionType.FETCH_ALL_SALE_PURCHASE,
                payload: response.data.data,
            });
            dispatch(setLoading(false));
            return response.data.data;
        })
        .catch((error) => {
            dispatch({
                type: dashboardActionType.FETCH_ALL_SALE_PURCHASE,
                payload: {
                    __error: error?.response?.data?.message || "Failed to load dashboard summary metrics.",
                },
            });
            dispatch(
                addToast({
                    text: error?.response?.data?.message || "Failed to load dashboard summary metrics.",
                    type: toastType.ERROR,
                })
            );
            dispatch(setLoading(false));
        });
};
