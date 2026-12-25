import { downloadProtectedFile } from '../../shared/downloadProtectedFile';
import apiConfig from '../../config/apiConfig';
import {toastType} from '../../constants';
import {addToast} from './toastAction';
import {setLoading} from './loadingAction';

export const totalSaleReportExcel = (dates, setIsWarehouseValue, filter = {}, isLoading = true) => async (dispatch) => {
    if (isLoading) {
        dispatch(setLoading(true));
    }
    const params = new URLSearchParams();
    const startDate = filter.start_date || dates?.start_date;
    const endDate = filter.end_date || dates?.end_date;
    if (startDate && startDate !== 'null') params.set('start_date', startDate);
    if (endDate && endDate !== 'null') params.set('end_date', endDate);
    if (filter.warehouse_id && String(filter.warehouse_id) !== 'all' && String(filter.warehouse_id) !== '0') {
        params.set('warehouse_id', filter.warehouse_id);
    }
    if (filter.customer_id && String(filter.customer_id) !== '0') {
        params.set('customer_id', filter.customer_id);
    }
    if (filter.user_id && String(filter.user_id) !== '0') {
        params.set('user_id', filter.user_id);
    }
    if (filter.terminal_id && String(filter.terminal_id) !== '0') {
        params.set('terminal_id', filter.terminal_id);
    }
    if (filter.shift_id && String(filter.shift_id) !== '0') {
        params.set('shift_id', filter.shift_id);
    }
    if (filter.status && String(filter.status) !== '0') {
        params.set('status', filter.status);
    }
    if (filter.payment_status && String(filter.payment_status) !== '0') {
        params.set('payment_status', filter.payment_status);
    }
    if (filter.search) {
        params.set('search', filter.search);
    }
    const qs = params.toString();
    const url = qs ? `total-sale-report-excel?${qs}` : 'total-sale-report-excel';
    await apiConfig.get(url)
        .then(async (response) => {
            await downloadProtectedFile(response.data.data.total_sale_excel_url);
            setIsWarehouseValue(false);
            if (isLoading) {
                dispatch(setLoading(false));
            }
        })
        .catch(({response}) => {
            setIsWarehouseValue(false);
            dispatch(addToast(
                {text: response?.data?.message || 'Failed to export sales report.', type: toastType.ERROR}));

            if (isLoading) {
                dispatch(setLoading(false));
            }
        });
};
