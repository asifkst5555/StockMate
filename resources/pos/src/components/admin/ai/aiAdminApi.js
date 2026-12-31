import apiConfig from "../../../config/apiConfig";

export const fetchAiDashboard = () => apiConfig.get("sadmin/ai/dashboard");

export const fetchAiProviders = () => apiConfig.get("sadmin/ai/providers");
export const createAiProvider = (payload) => apiConfig.post("sadmin/ai/providers", payload);
export const updateAiProvider = (id, payload) => apiConfig.put(`sadmin/ai/providers/${id}`, payload);
export const toggleAiProvider = (id) => apiConfig.patch(`sadmin/ai/providers/${id}/toggle`);
export const rotateAiProviderKey = (id, payload) => apiConfig.post(`sadmin/ai/providers/${id}/rotate-key`, payload);
export const testAiProviderConnection = (id, modelId = null) =>
    apiConfig.post(`sadmin/ai/providers/${id}/test`, modelId ? { model_id: modelId } : {});
export const testAiProviderVoice = (id, payload) =>
    apiConfig.post(`sadmin/ai/providers/${id}/test-voice`, payload);
export const deleteAiProvider = (id) => apiConfig.delete(`sadmin/ai/providers/${id}`);

export const fetchAiModels = () => apiConfig.get("sadmin/ai/models");
export const createAiModel = (payload) => apiConfig.post("sadmin/ai/models", payload);
export const updateAiModel = (id, payload) => apiConfig.put(`sadmin/ai/models/${id}`, payload);
export const toggleAiModel = (id) => apiConfig.patch(`sadmin/ai/models/${id}/toggle`);
export const deleteAiModel = (id) => apiConfig.delete(`sadmin/ai/models/${id}`);

export const fetchAiRouting = () => apiConfig.get("sadmin/ai/routing");
export const updateAiFeatureRoute = (payload) => apiConfig.put("sadmin/ai/routing/route", payload);
export const updateAiGlobalSettings = (settings) => apiConfig.put("sadmin/ai/routing/settings", { settings });

export const fetchAiPromptsAgents = () => apiConfig.get("sadmin/ai/prompts-agents");
export const saveAiPromptTemplate = (payload) => apiConfig.post("sadmin/ai/prompts", payload);
export const activateAiPromptVersion = (id) => apiConfig.post(`sadmin/ai/prompts/${id}/activate`);
export const updateAiAgentConfig = (id, payload) => apiConfig.put(`sadmin/ai/agents/${id}`, payload);

export const fetchAiUsage = (params = {}) => apiConfig.get("sadmin/ai/usage", { params });
export const fetchAiBudgets = () => apiConfig.get("sadmin/ai/budgets");
export const saveAiBudgetRule = (payload) => apiConfig.post("sadmin/ai/budgets", payload);
export const deleteAiBudgetRule = (id) => apiConfig.delete(`sadmin/ai/budgets/${id}`);
export const fetchAiLogs = (page = 1) => apiConfig.get("sadmin/ai/logs", { params: { page } });

export const fetchAiPermissions = (params = {}) => apiConfig.get("sadmin/ai/permissions", { params });
export const updateAiRolePermissions = (roleId, payload) =>
    apiConfig.put(`sadmin/ai/permissions/roles/${roleId}`, payload);
export const updateAiUserAccess = (userId, payload) =>
    apiConfig.put(`sadmin/ai/permissions/users/${userId}`, payload);
