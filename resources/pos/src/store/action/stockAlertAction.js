import apiConfig from '../../config/apiConfig';
import {apiBaseURL, toastType, topCustomersActionType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from "./loadingAction";
import {buildDashboardFilterUrl} from "./dashboardFilterHelper";

export const fetchStockAlert = (filter = {}) => async (dispatch) => {
    dispatch(setLoading(true));
    const url = buildDashboardFilterUrl(apiBaseURL.STOCK_ALERT, {
        warehouse_id: filter?.warehouse_id,
    });

    return apiConfig.get(url)
        .then((response) => {
            dispatch({type: topCustomersActionType.FETCH_STOCK_ALERT, payload: response.data.data});
            dispatch(setLoading(false));
        })
        .catch(({response}) => {
            dispatch(addToast(
                {text: response?.data?.message, type: toastType.ERROR}));
            dispatch(setLoading(false));
        });
};
