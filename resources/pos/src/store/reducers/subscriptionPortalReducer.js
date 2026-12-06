import { portalActionType } from "../../constants";

const BANNER_DISMISS_STORAGE_KEY = "sm_sub_banner_dismissed";

const readDismissedKey = () => {
    try {
        return typeof sessionStorage !== "undefined"
            ? sessionStorage.getItem(BANNER_DISMISS_STORAGE_KEY)
            : null;
    } catch {
        return null;
    }
};

const writeDismissedKey = (key) => {
    try {
        if (typeof sessionStorage !== "undefined") {
            if (key) {
                sessionStorage.setItem(BANNER_DISMISS_STORAGE_KEY, key);
            } else {
                sessionStorage.removeItem(BANNER_DISMISS_STORAGE_KEY);
            }
        }
    } catch {
        // Ignore storage restrictions
    }
};

export const initialState = {
    subscription: null,   // lifecycle-enriched current subscription
    usage: null,          // quota usage metrics
    plans: [],            // public plan catalog
    history: null,        // paginated subscription history
    payments: null,       // paginated payment history
    offerValidation: null, // validated offer data
    runtimeStatus: {
        accessMode: null,
        lifecycleState: null,
        errorCode: null,
        message: null,
    },
    quotaAlert: null,     // { resource, currentUsage, maxAllowed, message }
    dismissedBannerKey: readDismissedKey(),
    loading: {
        subscription: false,
        usage: false,
        plans: false,
        history: false,
        payments: false,
        offer: false,
        redeem: false,
    },
    errors: {
        subscription: null,
        usage: null,
        plans: null,
        history: null,
        payments: null,
    },
};

const subscriptionPortalReducer = (state = initialState, action) => {
    switch (action.type) {
        case portalActionType.SET_PORTAL_LOADING:
            return {
                ...state,
                loading: {
                    ...state.loading,
                    [action.payload.key]: action.payload.value,
                },
                errors: action.payload.value
                    ? { ...state.errors, [action.payload.key]: null }
                    : state.errors,
            };
        case portalActionType.SET_PORTAL_ERROR:
            return {
                ...state,
                errors: {
                    ...state.errors,
                    [action.payload.key]: action.payload.value,
                },
            };
        case portalActionType.FETCH_PORTAL_SUBSCRIPTION:
            return {
                ...state,
                subscription: action.payload,
                runtimeStatus: action.payload
                    ? {
                          accessMode: action.payload.access_mode || state.runtimeStatus.accessMode,
                          lifecycleState: action.payload.lifecycle_state || state.runtimeStatus.lifecycleState,
                          errorCode: null,
                          message: null,
                      }
                    : state.runtimeStatus,
            };
        case portalActionType.FETCH_PORTAL_USAGE:
            return { ...state, usage: action.payload, errors: { ...state.errors, usage: null } };
        case portalActionType.FETCH_PORTAL_PLANS:
            return { ...state, plans: action.payload, errors: { ...state.errors, plans: null } };
        case portalActionType.FETCH_PORTAL_HISTORY:
            return { ...state, history: action.payload, errors: { ...state.errors, history: null } };
        case portalActionType.FETCH_PORTAL_PAYMENTS:
            return { ...state, payments: action.payload, errors: { ...state.errors, payments: null } };
        case portalActionType.SET_OFFER_VALIDATION:
            return { ...state, offerValidation: action.payload };
        case portalActionType.CLEAR_OFFER_VALIDATION:
            return { ...state, offerValidation: null };
        case portalActionType.SET_RUNTIME_SUBSCRIPTION_STATUS: {
            const next = {
                accessMode: action.payload?.accessMode || state.runtimeStatus.accessMode,
                lifecycleState: action.payload?.lifecycleState || state.runtimeStatus.lifecycleState,
                errorCode: action.payload?.errorCode ?? null,
                message: action.payload?.message ?? null,
            };
            // Avoid redundant state churn if nothing changed
            if (
                next.accessMode === state.runtimeStatus.accessMode &&
                next.lifecycleState === state.runtimeStatus.lifecycleState &&
                next.errorCode === state.runtimeStatus.errorCode &&
                next.message === state.runtimeStatus.message
            ) {
                return state;
            }
            return { ...state, runtimeStatus: next };
        }
        case portalActionType.SET_QUOTA_EXCEEDED_ALERT: {
            const payload = action.payload || {};
            const nextAlert = {
                resource: payload.resource || "resource",
                currentUsage: payload.current_usage ?? payload.currentUsage ?? 0,
                maxAllowed: payload.max_allowed ?? payload.maxAllowed ?? null,
                message: payload.message || "Subscription quota limit reached.",
            };
            if (
                state.quotaAlert &&
                state.quotaAlert.resource === nextAlert.resource &&
                state.quotaAlert.currentUsage === nextAlert.currentUsage &&
                state.quotaAlert.maxAllowed === nextAlert.maxAllowed
            ) {
                return state;
            }
            return { ...state, quotaAlert: nextAlert };
        }
        case portalActionType.CLEAR_QUOTA_EXCEEDED_ALERT:
            return { ...state, quotaAlert: null };
        case portalActionType.DISMISS_SUBSCRIPTION_BANNER:
            writeDismissedKey(action.payload || null);
            return { ...state, dismissedBannerKey: action.payload || null };
        case portalActionType.RESET_SUBSCRIPTION_PORTAL_STATE:
            writeDismissedKey(null);
            return {
                ...initialState,
                dismissedBannerKey: null,
            };
        default:
            return state;
    }
};

export default subscriptionPortalReducer;
