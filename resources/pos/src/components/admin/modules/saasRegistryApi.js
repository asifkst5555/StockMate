import apiConfig from "../../../config/apiConfig";

export const fetchSaasModules = () => apiConfig.get("sadmin/modules");
export const createSaasModule = (payload) => apiConfig.post("sadmin/modules", payload);
export const updateSaasModule = (id, payload) => apiConfig.put(`sadmin/modules/${id}`, payload);
export const toggleSaasModule = (id) => apiConfig.patch(`sadmin/modules/${id}/toggle`);

export const fetchSaasFeatures = () => apiConfig.get("sadmin/features");
export const createSaasFeature = (payload) => apiConfig.post("sadmin/features", payload);
export const updateSaasFeature = (id, payload) => apiConfig.put(`sadmin/features/${id}`, payload);
export const toggleSaasFeature = (id) => apiConfig.patch(`sadmin/features/${id}/toggle`);
export const syncSaasFeatureDependencies = (id, dependencyIds) =>
    apiConfig.put(`sadmin/features/${id}/dependencies`, { dependency_ids: dependencyIds });

export const fetchTenantEntitlements = (params = {}) =>
    apiConfig.get("sadmin/tenant-entitlements", { params });
export const saveTenantEntitlement = (payload) =>
    apiConfig.post("sadmin/tenant-entitlements", payload);
export const deleteTenantEntitlement = (id) =>
    apiConfig.delete(`sadmin/tenant-entitlements/${id}`);

export const fetchEntitlementAuditLogs = (page = 1, perPage = 20) =>
    apiConfig.get("sadmin/entitlement-audit-logs", { params: { page, per_page: perPage } });
