import apiConfig from "../../config/apiConfig";
import { apiBaseURL } from "../../constants";

const BASE = apiBaseURL.LIFECYCLE || "/lifecycle";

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

export const fetchLifecycleApprovals = async (params = {}) => {
    const response = await apiConfig.get(`${BASE}/approvals`, { params });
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

export const fetchLifecycleAuditLogs = async (params = {}) => {
    const response = await apiConfig.get(`${BASE}/audit-logs`, { params });
    return response?.data;
};
