import apiConfig from "../../config/apiConfig";
import { apiBaseURL, dashboardActionType, toastType } from "../../constants";
import { addToast } from "./toastAction";
import { setLoading } from "./loadingAction";
import requestParam from "../../shared/requestParam";
import isEmpty from "lodash/isEmpty";

export const fetchAllSalePurchaseCount = (filter) => async (dispatch) => {
    dispatch(setLoading(true));
    const cleaned = {};
    if (filter?.start_date) cleaned.start_date = filter.start_date;
    if (filter?.end_date) cleaned.end_date = filter.end_date;
    if (filter?.warehouse_id && filter.warehouse_id !== "all") {
        cleaned.warehouse_id = filter.warehouse_id;
    }
    if (filter?.search) cleaned.search = filter.search;

    let url = apiBaseURL.ALL_SALE_PURCHASE;
    if (!isEmpty(cleaned)) {
        url += requestParam(cleaned, null, null, null, url);
    }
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
