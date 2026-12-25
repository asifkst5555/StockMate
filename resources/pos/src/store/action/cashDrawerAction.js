import apiConfig from '../../config/apiConfig';
import { apiBaseURL } from '../../constants';

const extractMessage = (error, fallback) => {
    return (
        error?.response?.data?.message ||
        error?.message ||
        fallback
    );
};

const extractValidationErrors = (error) => {
    const errors = error?.response?.data?.errors;
    return errors && typeof errors === 'object' ? errors : {};
};

const unwrapData = (response) => {
    const body = response?.data;
    if (!body || typeof body !== 'object') {
        return null;
    }
    return body.data !== undefined ? body.data : body;
};

export const generateCashDrawerIdempotencyKey = (prefix = 'cd') => {
    if (
        typeof window !== 'undefined' &&
        window.crypto &&
        typeof window.crypto.randomUUID === 'function'
    ) {
        return `${prefix}_${window.crypto.randomUUID()}`;
    }
    return `${prefix}_${Date.now()}_${Math.random().toString(36).slice(2, 11)}`;
};

export const fetchDenominations = async (params = {}) => {
    try {
        const search = new URLSearchParams();
        if (params.currency_id) {
            search.set('currency_id', String(params.currency_id));
        }
        if (params.active_only !== undefined) {
            search.set('active_only', params.active_only ? '1' : '0');
        }
        const qs = search.toString();
        const url = qs ? `${apiBaseURL.DENOMINATIONS}?${qs}` : apiBaseURL.DENOMINATIONS;
        const response = await apiConfig.get(url);
        const data = unwrapData(response);
        if (!data || !Array.isArray(data.denominations)) {
            return {
                ok: false,
                message: 'Invalid denomination catalog response from server.',
                data: { currency: null, denominations: [] },
            };
        }
        return {
            ok: true,
            data: {
                currency: data.currency || null,
                denominations: data.denominations,
            },
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to load currency denominations.'),
            data: { currency: null, denominations: [] },
        };
    }
};

export const createCustomDenomination = async (payload) => {
    try {
        const response = await apiConfig.post(apiBaseURL.DENOMINATIONS, payload);
        const data = unwrapData(response);
        return { ok: true, data, message: response?.data?.message || 'Denomination saved.' };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to save custom denomination.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const updateDenomination = async (id, payload) => {
    try {
        const response = await apiConfig.put(`${apiBaseURL.DENOMINATIONS}/${id}`, payload);
        const data = unwrapData(response);
        return { ok: true, data, message: response?.data?.message || 'Denomination updated.' };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to update denomination.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const resetDenominationDefaults = async (payload = {}) => {
    try {
        const response = await apiConfig.post(`${apiBaseURL.DENOMINATIONS}/reset-defaults`, payload);
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'Currency denomination defaults restored.',
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to restore currency defaults.'),
        };
    }
};

export const fetchPosTerminals = async () => {
    try {
        const response = await apiConfig.get(apiBaseURL.POS_TERMINALS);
        const data = unwrapData(response);
        return { ok: true, data: Array.isArray(data) ? data : [] };
    } catch (error) {
        return {
            ok: false,
            data: [],
            message: extractMessage(error, 'Failed to load register terminals.'),
        };
    }
};

export const createPosTerminal = async (payload) => {
    try {
        const response = await apiConfig.post(apiBaseURL.POS_TERMINALS, payload);
        return { ok: true, data: unwrapData(response), message: response?.data?.message };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to create register terminal.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const fetchCashDrawerDevices = async () => {
    try {
        const response = await apiConfig.get(apiBaseURL.CASH_DRAWER_DEVICE_SETTINGS);
        const data = unwrapData(response);
        return { ok: true, data: Array.isArray(data) ? data : [] };
    } catch (error) {
        return {
            ok: false,
            data: [],
            message: extractMessage(error, 'Failed to load hardware device settings.'),
        };
    }
};

export const saveCashDrawerDevice = async (payload) => {
    try {
        const response = await apiConfig.post(apiBaseURL.CASH_DRAWER_DEVICE_SETTINGS, payload);
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'Cash drawer device configuration saved.',
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to save hardware configuration.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const recordCashDrawerDeviceHealth = async (payload) => {
    try {
        const response = await apiConfig.post(
            `${apiBaseURL.CASH_DRAWER_DEVICE_SETTINGS}/health`,
            payload
        );
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'Device test status recorded.',
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to log device test event.'),
        };
    }
};

export const fetchCurrentPosShift = async () => {
    try {
        const response = await apiConfig.get(`${apiBaseURL.POS_SHIFTS}/current`);
        const data = unwrapData(response);
        if (!data || typeof data !== 'object') {
            return { ok: false, message: 'Invalid shift response.', data: null };
        }
        return { ok: true, data };
    } catch (error) {
        return {
            ok: false,
            data: null,
            message: extractMessage(error, 'Failed to load current POS shift.'),
        };
    }
};

export const fetchPosShifts = async (params = {}) => {
    try {
        const search = new URLSearchParams();
        Object.entries(params).forEach(([key, value]) => {
            if (value !== undefined && value !== null && value !== '') {
                search.set(key, String(value));
            }
        });
        const qs = search.toString();
        const url = qs ? `${apiBaseURL.POS_SHIFTS}?${qs}` : apiBaseURL.POS_SHIFTS;
        const response = await apiConfig.get(url);
        const data = unwrapData(response);
        return { ok: true, data };
    } catch (error) {
        return {
            ok: false,
            data: null,
            message: extractMessage(error, 'Failed to load POS shifts.'),
        };
    }
};

export const fetchPosShiftDetail = async (shiftId) => {
    try {
        const response = await apiConfig.get(`${apiBaseURL.POS_SHIFTS}/${shiftId}`);
        const data = unwrapData(response);
        if (!data || typeof data !== 'object') {
            return { ok: false, message: 'Invalid shift detail payload.', data: null };
        }
        return { ok: true, data };
    } catch (error) {
        return {
            ok: false,
            data: null,
            message: extractMessage(error, 'Failed to load POS shift details.'),
        };
    }
};

export const openPosShift = async (payload) => {
    try {
        const response = await apiConfig.post(`${apiBaseURL.POS_SHIFTS}/open`, payload);
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'POS register shift opened successfully.',
        };
    } catch (error) {
        return {
            ok: false,
            status: error?.response?.status || 500,
            message: extractMessage(error, 'Failed to open POS register shift.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const closePosShift = async (shiftId, payload) => {
    try {
        const response = await apiConfig.post(`${apiBaseURL.POS_SHIFTS}/${shiftId}/close`, payload);
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'POS shift closed successfully.',
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to close POS shift.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const recordShiftCashMovement = async (payload, idempotencyKey = null) => {
    try {
        const headers = idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {};
        const response = await apiConfig.post(
            `${apiBaseURL.POS_SHIFTS}/cash-movement`,
            payload,
            { headers }
        );
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'Cash drawer movement recorded successfully.',
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to record cash movement.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const reconcilePosShift = async (shiftId, payload) => {
    try {
        const response = await apiConfig.post(
            `${apiBaseURL.POS_SHIFTS}/${shiftId}/reconcile`,
            payload
        );
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'POS shift reconciliation updated.',
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to update shift reconciliation.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const recordCashDrawerEvent = async (payload, idempotencyKey = null) => {
    try {
        const headers = idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {};
        const response = await apiConfig.post(
            apiBaseURL.CASH_DRAWER_EVENTS,
            payload,
            { headers }
        );
        const data = unwrapData(response);
        return {
            ok: true,
            data,
            message: response?.data?.message || 'Cash drawer event logged successfully.',
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to log cash drawer event.'),
            errors: extractValidationErrors(error),
        };
    }
};

export const fetchCashDrawerReports = async (params = {}) => {
    try {
        const search = new URLSearchParams();
        Object.entries(params || {}).forEach(([key, value]) => {
            if (value !== undefined && value !== null && String(value) !== '') {
                search.set(key, String(value));
            }
        });
        const qs = search.toString();
        const url = qs ? `${apiBaseURL.CASH_DRAWER_REPORTS}?${qs}` : apiBaseURL.CASH_DRAWER_REPORTS;
        const response = await apiConfig.get(url);
        const data = unwrapData(response);
        return {
            ok: true,
            data: data || {},
        };
    } catch (error) {
        return {
            ok: false,
            status: error?.response?.status || null,
            message: extractMessage(error, 'Failed to load Cash Drawer reports.'),
            data: null,
        };
    }
};

export const fetchPaymentReport = async (params = {}) => {
    try {
        const search = new URLSearchParams();
        Object.entries(params || {}).forEach(([key, value]) => {
            if (value !== undefined && value !== null && String(value) !== '') {
                search.set(key, String(value));
            }
        });
        const qs = search.toString();
        const url = qs ? `${apiBaseURL.PAYMENT_REPORT}?${qs}` : apiBaseURL.PAYMENT_REPORT;
        const response = await apiConfig.get(url);
        const data = unwrapData(response);
        return {
            ok: true,
            data: data || { payments: { data: [], total: 0 }, summary: {} },
        };
    } catch (error) {
        return {
            ok: false,
            status: error?.response?.status || null,
            message: extractMessage(error, 'Failed to load Payment Report.'),
            data: null,
        };
    }
};

export const fetchPaymentReportExcel = async (params = {}) => {
    try {
        const search = new URLSearchParams();
        Object.entries(params || {}).forEach(([key, value]) => {
            if (value !== undefined && value !== null && String(value) !== '') {
                search.set(key, String(value));
            }
        });
        const qs = search.toString();
        const url = qs ? `${apiBaseURL.PAYMENT_REPORT_EXCEL}?${qs}` : apiBaseURL.PAYMENT_REPORT_EXCEL;
        const response = await apiConfig.get(url);
        const data = unwrapData(response);
        return {
            ok: true,
            url: data?.payment_excel_url || null,
        };
    } catch (error) {
        return {
            ok: false,
            message: extractMessage(error, 'Failed to export Payment Report.'),
            url: null,
        };
    }
};
