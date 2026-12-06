import apiConfig from "../../config/apiConfig";
import { apiBaseURL, portalActionType, toastType } from "../../constants";
import { addToast } from "./toastAction";

export const buildPortalQuery = (params = {}) => {
    const search = new URLSearchParams();
    Object.entries(params).forEach(([key, val]) => {
        if (val !== undefined && val !== null && val !== "") {
            search.append(key, String(val));
        }
    });
    const str = search.toString();
    return str ? `?${str}` : "";
};

// ── 1. Fetch current subscription (lifecycle-enriched) ──────────────────────
export const fetchPortalSubscription = () => async (dispatch) => {
    dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "subscription", value: true } });
    await apiConfig
        .get(apiBaseURL.ACCOUNT_SUBSCRIPTION)
        .then((response) => {
            if (response.data?.success) {
                dispatch({ type: portalActionType.FETCH_PORTAL_SUBSCRIPTION, payload: response.data.data });
            } else {
                dispatch({
                    type: portalActionType.SET_PORTAL_ERROR,
                    payload: { key: "subscription", value: response.data?.message || "Failed to load subscription data." },
                });
            }
        })
        .catch((err) => {
            const msg = err?.response?.data?.message || "Failed to load subscription data.";
            dispatch({ type: portalActionType.SET_PORTAL_ERROR, payload: { key: "subscription", value: msg } });
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        })
        .finally(() => {
            dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "subscription", value: false } });
        });
};

// ── 2. Fetch usage quota metrics ─────────────────────────────────────────────
export const fetchPortalUsage = () => async (dispatch) => {
    dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "usage", value: true } });
    await apiConfig
        .get(apiBaseURL.ACCOUNT_SUBSCRIPTION_USAGE)
        .then((response) => {
            if (response.data?.success) {
                dispatch({ type: portalActionType.FETCH_PORTAL_USAGE, payload: response.data.data });
            } else {
                dispatch({
                    type: portalActionType.SET_PORTAL_ERROR,
                    payload: { key: "usage", value: response.data?.message || "Failed to load usage metrics." },
                });
            }
        })
        .catch((err) => {
            const msg = err?.response?.data?.message || "Failed to load usage metrics.";
            dispatch({ type: portalActionType.SET_PORTAL_ERROR, payload: { key: "usage", value: msg } });
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        })
        .finally(() => {
            dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "usage", value: false } });
        });
};

// ── 3. Fetch public plan catalog ─────────────────────────────────────────────
export const fetchPortalPlans = () => async (dispatch) => {
    dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "plans", value: true } });
    await apiConfig
        .get(apiBaseURL.ACCOUNT_SUBSCRIPTION_PLANS)
        .then((response) => {
            if (response.data.success) {
                dispatch({ type: portalActionType.FETCH_PORTAL_PLANS, payload: response.data.data });
            }
        })
        .catch(() => {
            dispatch(addToast({ text: "Failed to load plan catalog.", type: toastType.ERROR }));
        })
        .finally(() => {
            dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "plans", value: false } });
        });
};

// ── 4. Validate private offer code ───────────────────────────────────────────
export const validateOfferCode = (offerCode, callBack) => async (dispatch) => {
    dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "offer", value: true } });
    await apiConfig
        .post(apiBaseURL.ACCOUNT_SUBSCRIPTION_VALIDATE_OFFER, { offer_code: offerCode })
        .then((response) => {
            if (response.data.success) {
                dispatch({ type: portalActionType.SET_OFFER_VALIDATION, payload: response.data.data });
                if (callBack) callBack(null, response.data.data);
            }
        })
        .catch((error) => {
            const msg = error?.response?.data?.message || "Invalid or expired offer code.";
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
            dispatch({ type: portalActionType.CLEAR_OFFER_VALIDATION });
            if (callBack) callBack(msg, null);
        })
        .finally(() => {
            dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "offer", value: false } });
        });
};

// ── 5. Clear offer validation state ─────────────────────────────────────────
export const clearOfferValidation = () => ({
    type: portalActionType.CLEAR_OFFER_VALIDATION,
});

// ── 6. Redeem private offer ──────────────────────────────────────────────────
export const redeemPrivateOffer = (payload, callBack) => async (dispatch) => {
    dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "redeem", value: true } });
    await apiConfig
        .post(apiBaseURL.ACCOUNT_SUBSCRIPTION_REDEEM_OFFER, payload)
        .then((response) => {
            if (response.data.success) {
                dispatch(addToast({ text: response.data.message || "Offer redeemed successfully.", type: toastType.SUCCESS }));
                if (callBack) callBack(null);
            }
        })
        .catch((error) => {
            const msg = error?.response?.data?.message || "Failed to redeem offer.";
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
            if (callBack) callBack(msg);
        })
        .finally(() => {
            dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "redeem", value: false } });
        });
};

// ── 7. Fetch subscription history ────────────────────────────────────────────
export const fetchPortalHistory = (params = {}) => async (dispatch) => {
    dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "history", value: true } });
    const query = buildPortalQuery(params);
    await apiConfig
        .get(`${apiBaseURL.ACCOUNT_SUBSCRIPTION_HISTORY}${query}`)
        .then((response) => {
            if (response.data.success) {
                dispatch({ type: portalActionType.FETCH_PORTAL_HISTORY, payload: response.data.data });
            }
        })
        .catch(() => {
            dispatch(addToast({ text: "Failed to load subscription history.", type: toastType.ERROR }));
        })
        .finally(() => {
            dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "history", value: false } });
        });
};

// ── 8. Fetch payment history ─────────────────────────────────────────────────
export const fetchPortalPayments = (params = {}) => async (dispatch) => {
    dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "payments", value: true } });
    const query = buildPortalQuery(params);
    await apiConfig
        .get(`${apiBaseURL.ACCOUNT_SUBSCRIPTION_PAYMENTS}${query}`)
        .then((response) => {
            if (response.data.success) {
                dispatch({ type: portalActionType.FETCH_PORTAL_PAYMENTS, payload: response.data.data });
            }
        })
        .catch(() => {
            dispatch(addToast({ text: "Failed to load payment history.", type: toastType.ERROR }));
        })
        .finally(() => {
            dispatch({ type: portalActionType.SET_PORTAL_LOADING, payload: { key: "payments", value: false } });
        });
};

// ── 9. Phase 5D: Global runtime subscription & quota state actions ───────────
export const setRuntimeSubscriptionStatus = (statusPayload) => ({
    type: portalActionType.SET_RUNTIME_SUBSCRIPTION_STATUS,
    payload: statusPayload,
});

export const setQuotaExceededAlert = (quotaPayload) => ({
    type: portalActionType.SET_QUOTA_EXCEEDED_ALERT,
    payload: quotaPayload,
});

export const clearQuotaExceededAlert = () => ({
    type: portalActionType.CLEAR_QUOTA_EXCEEDED_ALERT,
});

export const dismissSubscriptionBanner = (bannerKey) => ({
    type: portalActionType.DISMISS_SUBSCRIPTION_BANNER,
    payload: bannerKey,
});

export const resetSubscriptionPortalState = () => ({
    type: portalActionType.RESET_SUBSCRIPTION_PORTAL_STATE,
});
