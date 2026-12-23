import apiConfig from '../../config/apiConfig';
import {apiBaseURL, toastType, topSellingActionType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from "./loadingAction";
import {buildDashboardFilterUrl} from "./dashboardFilterHelper";

export const topSellingProduct = (filter = {}) => async (dispatch) => {
    dispatch(setLoading(true));
    const url = buildDashboardFilterUrl(apiBaseURL.TOP_SELLING_PRODUCTS, filter);

    return apiConfig.get(url)
        .then((response) => {
            dispatch({type: topSellingActionType.TOP_SELLING, payload: response.data.data});
            dispatch(setLoading(false));
        })
        .catch(({response}) => {
            dispatch(addToast(
                {text: response?.data?.message, type: toastType.ERROR}));
            dispatch(setLoading(false));
        });
};
