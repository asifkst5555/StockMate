import {permissionActionType, toastType, apiBaseURL} from '../../constants';
import apiConfig from '../../config/apiConfig';
import {addToast} from './toastAction';

export const fetchPermissions = () => async (dispatch) => {
    try {
        const response = await apiConfig.get(`permissions?page[size]=0`);
        dispatch({type: permissionActionType.FETCH_PERMISSIONS, payload: response.data.data});
        return response?.data?.meta?.extra_permissions || [];
    } catch ({response}) {
        dispatch(addToast(
            {text: response?.data?.message, type: toastType.ERROR}));
        return [];
    }
};
