import apiConfig from '../../config/apiConfig';
import {apiBaseURL, toastType, topCustomersActionType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from "./loadingAction";
import {buildDashboardFilterUrl} from "./dashboardFilterHelper";

export const fetchTopCustomers = (filter = {}) => async (dispatch) => {
    dispatch(setLoading(true));
    const url = buildDashboardFilterUrl(apiBaseURL.TOP_CUSTOMERS, filter);

    return apiConfig.get(url)
        .then((response) => {
            dispatch({type: topCustomersActionType.TOP_CUSTOMERS, payload: response.data.data});
            dispatch(setLoading(false));
        })
        .catch(({response}) => {
            dispatch(addToast(
                {text: response?.data?.message, type: toastType.ERROR}));
            dispatch(setLoading(false));
        });
};
