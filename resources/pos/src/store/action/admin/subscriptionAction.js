import apiConfig from "../../../config/apiConfig";
import {
    adminActionType,
    adminApiBaseURL,
    toastType,
} from "../../../constants";
import { setLoading } from "../loadingAction";
import { addToast } from "../toastAction";
import { setTotalRecord } from "../totalRecordAction";

const FILTER_KEYS = [
    "search",
    "effective_status",
    "plan_id",
    "payment_type",
    "start_date_from",
    "start_date_to",
    "end_date_from",
    "end_date_to",
    "created_from",
    "created_to",
    "min_amount",
    "max_amount",
    "billing_type",
    "trial_filter",
    "grace_filter",
    "user_id",
    "store_id",
    "sort_by",
    "sort_dir",
];

export const buildSubscriptionQueryString = (filter = {}) => {
    const params = new URLSearchParams();

    if (filter.pageSize) {
        params.set("page[size]", String(filter.pageSize));
        params.set("page_size", String(filter.pageSize));
    }
    if (filter.page) {
        params.set("page[number]", String(filter.page));
    }
    if (filter.order_By && !filter.sort_by) {
        params.set("sort_by", String(filter.order_By));
    }
    if (filter.direction && !filter.sort_dir) {
        params.set("sort_dir", String(filter.direction));
    }

    FILTER_KEYS.forEach((key) => {
        const val = filter[key];
        if (val !== undefined && val !== null && String(val).trim() !== "") {
            params.set(key, String(val).trim());
        }
    });

    const qs = params.toString();
    return qs ? `?${qs}` : "";
};

export const fetchSubscriptions =
    (filter = {}, isLoading = true) =>
    async (dispatch) => {
        if (isLoading) {
            dispatch(setLoading(true));
        }
        const url = `${adminApiBaseURL.SUBSCRIPTIONS}${buildSubscriptionQueryString(filter)}`;

        try {
            const response = await apiConfig.get(url);
            dispatch({
                type: adminActionType.FETCH_SUBSCRIPTIONS,
                payload: response.data.data,
            });
            dispatch(
                setTotalRecord(
                    response.data?.meta?.total !== undefined &&
                        response.data.meta.total >= 0
                        ? response.data.meta.total
                        : response.data?.data?.length || 0
                )
            );
            if (isLoading) {
                dispatch(setLoading(false));
            }
            return response.data;
        } catch ({ response }) {
            dispatch(
                addToast({
                    text: response?.data?.message || "Failed to load subscriptions.",
                    type: toastType.ERROR,
                })
            );
            if (isLoading) {
                dispatch(setLoading(false));
            }
            return null;
        }
    };
