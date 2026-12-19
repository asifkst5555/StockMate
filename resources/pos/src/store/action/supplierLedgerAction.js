import axiosApi from "../../config/apiConfig";

export const generateLedgerIdempotencyKey = (prefix = "sup-ledger") => {
    if (typeof window !== "undefined" && window.crypto && typeof window.crypto.randomUUID === "function") {
        return `${prefix}-${window.crypto.randomUUID()}`;
    }
    if (typeof globalThis !== "undefined" && globalThis.crypto && typeof globalThis.crypto.randomUUID === "function") {
        return `${prefix}-${globalThis.crypto.randomUUID()}`;
    }
    return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
};

export const fetchSupplierLedger = async (supplierId) => {
    const response = await axiosApi.get(`suppliers/${supplierId}/ledger`);
    return response?.data?.data || {};
};

export const fetchPurchaseInfoDetail = async (purchaseId) => {
    const response = await axiosApi.get(`purchase-info/${purchaseId}`);
    return response?.data?.data || {};
};

export const updateSupplierOpeningBalance = async (supplierId, payload) => {
    const response = await axiosApi.put(`suppliers/${supplierId}/opening-balance`, payload);
    return response?.data?.data || {};
};

export const recordSupplierPayment = async (supplierId, payload, idempotencyKey = null) => {
    const key = idempotencyKey || generateLedgerIdempotencyKey("spay");
    const response = await axiosApi.post(`suppliers/${supplierId}/payments`, payload, {
        headers: {
            "Idempotency-Key": key,
        },
    });
    return response?.data?.data || {};
};

export const applySupplierCredit = async (supplierId, payload, idempotencyKey = null) => {
    const key = idempotencyKey || generateLedgerIdempotencyKey("sapply");
    const response = await axiosApi.post(`suppliers/${supplierId}/apply-credit`, payload, {
        headers: {
            "Idempotency-Key": key,
        },
    });
    return response?.data?.data || {};
};

export const reversePurchasePayment = async (paymentId, notes = "", idempotencyKey = null) => {
    const key = idempotencyKey || generateLedgerIdempotencyKey("srevp");
    const response = await axiosApi.post(
        `purchase-payments/${paymentId}/reverse`,
        { notes },
        {
            headers: {
                "Idempotency-Key": key,
            },
        }
    );
    return response?.data?.data || {};
};

export const reversePurchaseAllocation = async (allocationId, notes = "", idempotencyKey = null) => {
    const key = idempotencyKey || generateLedgerIdempotencyKey("sreva");
    const response = await axiosApi.post(
        `purchase-payment-allocations/${allocationId}/reverse`,
        { notes },
        {
            headers: {
                "Idempotency-Key": key,
            },
        }
    );
    return response?.data?.data || {};
};
