import apiConfig from "../../config/apiConfig";
import { apiBaseURL, weekSalePurchasesActionType } from "../../constants";
import requestParam from "../../shared/requestParam";

export const fetchProfitabilityChart = (filter = {}) => async (dispatch) => {
    dispatch({
        type: weekSalePurchasesActionType.PROFITABILITY_CHART_LOADING,
        payload: true,
    });

    const params = {};
    const allWarehouses = filter?.warehouse_id === "all";
    if (filter?.start_date) params.start_date = filter.start_date;
    if (filter?.end_date) params.end_date = filter.end_date;
    if (filter?.warehouse_id && !allWarehouses) {
        params.warehouse_id = filter.warehouse_id;
    }
    if (filter?.group_by) params.group_by = filter.group_by;

    let url = apiBaseURL.DASHBOARD_PROFITABILITY_CHART;
    if (Object.keys(params).length > 0) {
        url += requestParam(params, null, null, null, url);
    }
    if (allWarehouses) {
        url += `${url.includes("?") ? "&" : "?"}warehouse_id=all`;
    }

    return apiConfig
        .get(url)
        .then((response) => {
            dispatch({
                type: weekSalePurchasesActionType.PROFITABILITY_CHART,
                payload: response?.data?.data || {},
            });
        })
        .catch((error) => {
            dispatch({
                type: weekSalePurchasesActionType.PROFITABILITY_CHART_ERROR,
                payload:
                    error?.response?.data?.message ||
                    "Unable to load profitability analysis chart.",
            });
        });
};
