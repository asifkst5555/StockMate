import apiConfig from '../../config/apiConfig';
import {apiBaseURL, toastType, recentSaleActionType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from "./loadingAction";
import {buildDashboardFilterUrl} from "./dashboardFilterHelper";

export const recentSales = (filter = {}) => async (dispatch) => {
    dispatch(setLoading(true));
    const url = buildDashboardFilterUrl(apiBaseURL.RECENT_SALES, filter);

    return apiConfig.get(url)
        .then((response) => {
            dispatch({type: recentSaleActionType.RECENT_SALES, payload: response.data.data});
            dispatch(setLoading(false));
        })
        .catch(({response}) => {
            dispatch(addToast(
                {text: response?.data?.message, type: toastType.ERROR}));
            dispatch(setLoading(false));
        });
};
