import apiConfig from "../../config/apiConfig";
import { apiBaseURL } from "../../constants";

const BASE = apiBaseURL.LIFECYCLE || "/lifecycle";

const sanitizeParams = (params = {}) => {
    const clean = {};
    Object.entries(params).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== "") {
            clean[key] = value;
        }
    });
    return clean;
};

export const extractLifecyclePaginatedPayload = (res) => {
    const root = res?.data;
    if (Array.isArray(root)) {
        return {
            items: root,
            currentPage: 1,
            lastPage: 1,
            perPage: root.length || 15,
            total: root.length,
            summary: null,
            actors: [],
        };
    }

    const items = Array.isArray(root?.data)
        ? root.data
        : Array.isArray(res)
        ? res
        : [];

    return {
        items,
        currentPage: Number(root?.current_page) || 1,
        lastPage: Math.max(1, Number(root?.last_page) || 1),
        perPage: Number(root?.per_page) || 15,
        total: Number(root?.total ?? items.length),
        from: root?.from ?? (items.length > 0 ? 1 : 0),
        to: root?.to ?? items.length,
        summary: root?.summary || null,
        actors: Array.isArray(root?.actors) ? root.actors : [],
    };
};

export const inspectLifecycle = async (entityType, id) => {
    const response = await apiConfig.get(`${BASE}/${entityType}/${id}/eligibility`);
    return response?.data;
};

export const archiveLifecycleEntity = async (entityType, id, payload = {}) => {
    const response = await apiConfig.post(`${BASE}/${entityType}/${id}/archive`, payload);
    return response?.data;
};

export const restoreLifecycleEntity = async (entityType, id, payload = {}) => {
    const response = await apiConfig.post(`${BASE}/${entityType}/${id}/restore`, payload);
    return response?.data;
};

export const voidLifecycleTransaction = async (entityType, id, payload = {}) => {
    const response = await apiConfig.post(`${BASE}/${entityType}/${id}/void`, payload);
    return response?.data;
};

export const reverseLifecycleTransaction = async (entityType, id, payload = {}) => {
    const response = await apiConfig.post(`${BASE}/${entityType}/${id}/reverse`, payload);
    return response?.data;
};

export const fetchLifecycleApprovals = async (params = {}, config = {}) => {
    const options = {
        params: sanitizeParams(params),
    };
    if (config?.signal) {
        options.signal = config.signal;
    }
    const response = await apiConfig.get(`${BASE}/approvals`, options);
    return response?.data;
};

export const approveLifecycleRequest = async (approvalId, payload = {}) => {
    const response = await apiConfig.post(`${BASE}/approvals/${approvalId}/approve`, payload);
    return response?.data;
};

export const rejectLifecycleRequest = async (approvalId, payload = {}) => {
    const response = await apiConfig.post(`${BASE}/approvals/${approvalId}/reject`, payload);
    return response?.data;
};

export const fetchLifecycleAuditLogs = async (params = {}, config = {}) => {
    const options = {
        params: sanitizeParams(params),
    };
    if (config?.signal) {
        options.signal = config.signal;
    }
    const response = await apiConfig.get(`${BASE}/audit-logs`, options);
    return response?.data;
};
