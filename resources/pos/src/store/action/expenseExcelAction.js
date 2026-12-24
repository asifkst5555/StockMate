import { downloadProtectedFile } from '../../shared/downloadProtectedFile';
import apiConfig from '../../config/apiConfig';
import {toastType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from './loadingAction';

export const expenseExcelAction = (warehouse, setIsWarehouseValue, filter = {}, isLoading = true) => async (dispatch) => {
    if (isLoading) {
        dispatch(setLoading(true))
    }
    const warehouseParam = warehouse !== undefined && warehouse !== null && warehouse !== '' ? warehouse : 'all';
    await apiConfig.get(`expense-report-excel?warehouse_id=${warehouseParam}`)
        .then(async (response) => {
            await downloadProtectedFile(response.data.data.expense_excel_url);
            setIsWarehouseValue(false);
            if (isLoading) {
                dispatch(setLoading(false))
            }
        })
        .catch(({response}) => {
            dispatch(addToast(
                {text: response?.data?.message, type: toastType.ERROR}));

            if (isLoading) {
                dispatch(setLoading(false));
            }
        });
};
