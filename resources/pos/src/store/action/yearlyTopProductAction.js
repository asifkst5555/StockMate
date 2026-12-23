import apiConfig from '../../config/apiConfig';
import {apiBaseURL, toastType, yearTopProductActionType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from "./loadingAction";
import {buildDashboardFilterUrl} from "./dashboardFilterHelper";

export const yearlyTopProduct = (filter = {}) => async (dispatch) => {
    dispatch(setLoading(true));
    const url = buildDashboardFilterUrl(apiBaseURL.YEAR_TOP_PRODUCT, filter);

    return apiConfig.get(url)
        .then((response) => {
            dispatch({type: yearTopProductActionType.YEAR_TOP_PRODUCT, payload: response.data.data});
            dispatch(setLoading(false));
        })
        .catch(({response}) => {
            dispatch(addToast(
                {text: response?.data?.message, type: toastType.ERROR}));
            dispatch(setLoading(false));
        });
};
