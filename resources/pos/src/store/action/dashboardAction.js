import apiConfig from '../../config/apiConfig';
import {apiBaseURL, toastType, todaySalePurchaseCountActionType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from "./loadingAction";
import requestParam from "../../shared/requestParam";

export const todaySalePurchaseCount = (filter = {}) => async (dispatch) => {
    dispatch(setLoading(true));
    let url = apiBaseURL.TODAY_SALE_COUNT;
    const cleaned = {};
    if (filter?.start_date) cleaned.start_date = filter.start_date;
    if (filter?.end_date) cleaned.end_date = filter.end_date;
    const allWarehouses = filter?.warehouse_id === 'all';
    if (filter?.warehouse_id && !allWarehouses) cleaned.warehouse_id = filter.warehouse_id;
    if (Object.keys(cleaned).length > 0) {
        url += requestParam(cleaned, null, null, null, url);
    }
    if (allWarehouses) {
        url += `${url.includes('?') ? '&' : '?'}warehouse_id=all`;
    }

    return apiConfig.get(url)
        .then((response) => {
            dispatch({type: todaySalePurchaseCountActionType.TODAY_SALE_COUNT, payload: response.data.data});
            dispatch(setLoading(false));
        })
        .catch(({response}) => {
            dispatch(addToast({text: response?.data?.message || 'Unable to load summary metrics.', type: toastType.ERROR}));
            dispatch(setLoading(false));
        });
};
