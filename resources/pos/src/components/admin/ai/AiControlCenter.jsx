import React, { useCallback, useEffect, useState } from "react";
import { useDispatch } from "react-redux";
import { useLocation, useNavigate } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faChartLine,
    faCoins,
    faCube,
    faFileCode,
    faRobot,
    faRoute,
    faServer,
    faShieldHalved,
    faSyncAlt,
    faUserShield,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import { addToast } from "../../../store/action/toastAction";
import { toastType } from "../../../constants";
import "../../AI/ai-design-system.css";
import {
    activateAiPromptVersion,
    createAiModel,
    createAiProvider,
    deleteAiBudgetRule,
    deleteAiModel,
    deleteAiProvider,
    fetchAiBudgets,
    fetchAiDashboard,
    fetchAiLogs,
    fetchAiModels,
    fetchAiPermissions,
    fetchAiPromptsAgents,
    fetchAiProviders,
    fetchAiRouting,
    fetchAiUsage,
    rotateAiProviderKey,
    saveAiBudgetRule,
    saveAiPromptTemplate,
    testAiProviderConnection,
    testAiProviderVoice,
    toggleAiModel,
    toggleAiProvider,
    updateAiAgentConfig,
    updateAiFeatureRoute,
    updateAiGlobalSettings,
    updateAiModel,
    updateAiProvider,
    updateAiRolePermissions,
    updateAiUserAccess,
} from "./aiAdminApi";
import AiDashboardTab from "./tabs/AiDashboardTab";
import AiProvidersTab from "./tabs/AiProvidersTab";
import AiModelsTab from "./tabs/AiModelsTab";
import AiRoutingTab from "./tabs/AiRoutingTab";
import AiPromptsAgentsTab from "./tabs/AiPromptsAgentsTab";
import AiBudgetsUsageTab from "./tabs/AiBudgetsUsageTab";
import AiLogsTab from "./tabs/AiLogsTab";
import AiPermissionsTab from "./tabs/AiPermissionsTab";
import {
    AiAgentModal,
    AiConfirmModal,
    AiModelModal,
    AiProviderModal,
    AiRotateKeyModal,
} from "./components/AiModals";

const TABS = [
    { key: "dashboard", label: "Dashboard", icon: faChartLine },
    { key: "providers", label: "Providers & Keys", icon: faServer },
    { key: "models", label: "Models & Pricing", icon: faCube },
    { key: "routing", label: "Routing & Settings", icon: faRoute },
    { key: "prompts", label: "Prompts & Agents", icon: faFileCode },
    { key: "budgets", label: "Budgets & Usage", icon: faCoins },
    { key: "permissions", label: "Permissions & Access", icon: faUserShield },
    { key: "logs", label: "Error & Audit Logs", icon: faShieldHalved },
];

const emptyProvider = {
    slug: "",
    name: "",
    driver: "openai",
    base_url: "https://api.openai.com/v1",
    api_key: "",
    timeout_seconds: 30,
    max_retries: 1,
    is_active: true,
    is_default: false,
};

const emptyModel = {
    ai_provider_id: "",
    model_key: "",
    display_name: "",
    capabilities: ["chat", "streaming", "tools"],
    context_window: 128000,
    max_output_tokens: 4096,
    input_cost_per_1m: 0.15,
    output_cost_per_1m: 0.60,
    audio_input_cost_per_min: 0,
    audio_output_cost_per_1k_chars: 0,
    is_active: true,
    is_default: false,
};

const emptyBudget = {
    scope_type: "global",
    scope_id: "global",
    monthly_budget_usd: 100,
    monthly_token_limit: 5000000,
    daily_request_limit: 1000,
    daily_voice_minutes_limit: 60,
    alert_threshold_pct: 80,
    hard_stop: true,
    is_active: true,
};

const AiControlCenter = () => {
    const dispatch = useDispatch();
    const location = useLocation();
    const navigate = useNavigate();

    const pathTab = location.pathname.split("/").pop();
    const [activeTab, setActiveTab] = useState(
        TABS.some((t) => t.key === pathTab) ? pathTab : "dashboard"
    );

    const [loading, setLoading] = useState(true);
    const [dashboard, setDashboard] = useState(null);
    const [providers, setProviders] = useState([]);
    const [models, setModels] = useState([]);
    const [routes, setRoutes] = useState([]);
    const [globalSettings, setGlobalSettings] = useState({});
    const [prompts, setPrompts] = useState([]);
    const [agents, setAgents] = useState([]);
    const [budgets, setBudgets] = useState([]);
    const [usageLogs, setUsageLogs] = useState([]);
    const [errorLogs, setErrorLogs] = useState([]);
    const [auditLogs, setAuditLogs] = useState([]);
    const [permissionsData, setPermissionsData] = useState(null);

    const [showProviderModal, setShowProviderModal] = useState(false);
    const [editingProvider, setEditingProvider] = useState(null);
    const [providerForm, setProviderForm] = useState(emptyProvider);

    const [rotateProvider, setRotateProvider] = useState(null);
    const [rotateKeyValue, setRotateKeyValue] = useState("");

    const [showModelModal, setShowModelModal] = useState(false);
    const [editingModel, setEditingModel] = useState(null);
    const [modelForm, setModelForm] = useState(emptyModel);

    const [editingAgent, setEditingAgent] = useState(null);
    const [agentForm, setAgentForm] = useState({ name: "", description: "", allowed_tools: [], is_active: true });
    const [availableTools, setAvailableTools] = useState([]);
    const [defaultAgents, setDefaultAgents] = useState({});
    const [agentSaving, setAgentSaving] = useState(false);
    const [agentError, setAgentError] = useState("");
    const [settingsFeedback, setSettingsFeedback] = useState(null);
    const [promptFeedback, setPromptFeedback] = useState(null);
    const [promptSaving, setPromptSaving] = useState(false);
    const [activatingPromptId, setActivatingPromptId] = useState(null);

    const [confirmState, setConfirmState] = useState(null);
    const [confirmBusy, setConfirmBusy] = useState(false);

    const [budgetForm, setBudgetForm] = useState(emptyBudget);
    const [usageFilters, setUsageFilters] = useState({ provider: "", feature_key: "", status: "" });
    const [promptForm, setPromptForm] = useState({
        key: "copilot_system_base",
        agent_key: "",
        system_prompt: "",
    });
    const [testingId, setTestingId] = useState(null);

    const notify = (text, type = toastType.SUCCESS) => {
        dispatch(addToast({ text, type }));
    };

    const loadAll = useCallback(async () => {
        setLoading(true);
        try {
            const [dashRes, provRes, modRes, routeRes, paRes, budRes, usageRes, logRes, permRes] =
                await Promise.all([
                    fetchAiDashboard(),
                    fetchAiProviders(),
                    fetchAiModels(),
                    fetchAiRouting(),
                    fetchAiPromptsAgents(),
                    fetchAiBudgets(),
                    fetchAiUsage({ per_page: 25 }),
                    fetchAiLogs(1),
                    fetchAiPermissions().catch(() => null),
                ]);

            setDashboard(dashRes?.data?.data || null);
            setProviders(provRes?.data?.data || []);
            setModels(modRes?.data?.data || []);
            setRoutes(routeRes?.data?.data?.routes || []);
            setGlobalSettings(routeRes?.data?.data?.settings || {});
            setPrompts(paRes?.data?.data?.prompts || []);
            setAgents(paRes?.data?.data?.agents || []);
            setAvailableTools(paRes?.data?.data?.available_tools || []);
            setDefaultAgents(paRes?.data?.data?.default_agents || {});
            setBudgets(budRes?.data?.data || []);
            setUsageLogs(usageRes?.data?.data?.data || []);
            setErrorLogs(logRes?.data?.data?.error_logs?.data || []);
            setAuditLogs(logRes?.data?.data?.audit_logs || []);
            if (permRes?.data?.data) {
                setPermissionsData(permRes.data.data);
            }
        } catch (err) {
            notify(err?.response?.data?.message || "Failed to load AI Management data.", toastType.ERROR);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadAll();
    }, [loadAll]);

    useEffect(() => {
        const seg = location.pathname.split("/").pop();
        if (TABS.some((t) => t.key === seg)) {
            setActiveTab(seg);
        }
    }, [location.pathname]);

    const handleTabSelect = (key) => {
        setActiveTab(key);
        navigate(`/admin/ai/${key}`);
    };

    const handleSaveProvider = async (e) => {
        e.preventDefault();
        try {
            if (editingProvider) {
                await updateAiProvider(editingProvider.id, providerForm);
                notify("AI provider updated.");
            } else {
                await createAiProvider(providerForm);
                notify("AI provider created.");
            }
            setShowProviderModal(false);
            setEditingProvider(null);
            setProviderForm(emptyProvider);
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Failed to save provider.", toastType.ERROR);
        }
    };

    const handleTestProvider = async (provider) => {
        setTestingId(provider.id);
        try {
            const res = await testAiProviderConnection(provider.id);
            const ok = res?.data?.data?.ok;
            notify(res?.data?.data?.message || "Test finished.", ok ? toastType.SUCCESS : toastType.ERROR);
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Connection test failed.", toastType.ERROR);
        } finally {
            setTestingId(null);
        }
    };

    const handleSetDefaultProvider = async (provider) => {
        try {
            await updateAiProvider(provider.id, {
                name: provider.name,
                driver: provider.driver,
                base_url: provider.base_url || "",
                timeout_seconds: provider.timeout_seconds,
                max_retries: provider.max_retries,
                is_active: provider.is_active,
                is_default: true,
            });
            notify(`${provider.name} set as default provider.`);
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Could not set default provider.", toastType.ERROR);
        }
    };

    const handleSaveRotateKey = async () => {
        if (!rotateProvider || !rotateKeyValue.trim()) return;
        try {
            await rotateAiProviderKey(rotateProvider.id, { api_key: rotateKeyValue.trim() });
            notify("API key rotated securely.");
            setRotateProvider(null);
            setRotateKeyValue("");
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Key rotation failed.", toastType.ERROR);
        }
    };

    const handleClearRotateKey = async () => {
        if (!rotateProvider) return;
        try {
            await rotateAiProviderKey(rotateProvider.id, { clear: true });
            notify("API key cleared.");
            setRotateProvider(null);
            setRotateKeyValue("");
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Failed to clear key.", toastType.ERROR);
        }
    };

    const handleSaveModel = async (e) => {
        e.preventDefault();
        try {
            if (editingModel) {
                await updateAiModel(editingModel.id, modelForm);
                notify("AI model updated.");
            } else {
                await createAiModel(modelForm);
                notify("AI model added.");
            }
            setShowModelModal(false);
            setEditingModel(null);
            setModelForm(emptyModel);
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Failed to save model.", toastType.ERROR);
        }
    };

    const handleUpdateRoute = async (payload) => {
        try {
            await updateAiFeatureRoute(payload);
            notify(`Updated routing for ${payload.feature_key}.`);
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Failed to update route.", toastType.ERROR);
        }
    };

    const handleSaveSettings = async (e) => {
        e.preventDefault();
        setSettingsFeedback(null);
        try {
            await updateAiGlobalSettings(globalSettings);
            const msg = "Global, Voice & Security settings saved.";
            setSettingsFeedback({ type: "success", text: msg });
            notify(msg);
            loadAll();
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to save settings.";
            setSettingsFeedback({ type: "error", text: msg });
            notify(msg, toastType.ERROR);
        }
    };

    const handleSaveAgent = async (e) => {
        e.preventDefault();
        if (!editingAgent) return;
        setAgentSaving(true);
        setAgentError("");
        try {
            await updateAiAgentConfig(editingAgent.id, agentForm);
            notify(`Updated ${agentForm.name}.`);
            setEditingAgent(null);
            loadAll();
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to update agent.";
            setAgentError(msg);
            notify(msg, toastType.ERROR);
        } finally {
            setAgentSaving(false);
        }
    };

    const handleSavePrompt = async (e) => {
        e.preventDefault();
        setPromptSaving(true);
        setPromptFeedback(null);
        try {
            const res = await saveAiPromptTemplate(promptForm);
            const msg = res?.data?.message || "Prompt template saved.";
            setPromptFeedback({ type: "success", text: msg });
            notify(msg);
            setPromptForm((prev) => ({ ...prev, system_prompt: "" }));
            loadAll();
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to save prompt.";
            setPromptFeedback({ type: "error", text: msg });
            notify(msg, toastType.ERROR);
        } finally {
            setPromptSaving(false);
        }
    };

    const handleSaveBudget = async (e) => {
        e.preventDefault();
        try {
            await saveAiBudgetRule(budgetForm);
            notify("Budget rule saved.");
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Failed to save budget.", toastType.ERROR);
        }
    };

    const handleApplyUsageFilters = async (filters) => {
        try {
            const params = { per_page: 25 };
            if (filters.provider) params.provider = filters.provider;
            if (filters.feature_key) params.feature_key = filters.feature_key;
            if (filters.status) params.status = filters.status;
            const res = await fetchAiUsage(params);
            setUsageLogs(res?.data?.data?.data || []);
        } catch (err) {
            notify(err?.response?.data?.message || "Failed to filter usage logs.", toastType.ERROR);
        }
    };

    const runConfirmedAction = async () => {
        if (!confirmState?.action) return;
        setConfirmBusy(true);
        try {
            await confirmState.action();
            setConfirmState(null);
            loadAll();
        } catch (err) {
            notify(err?.response?.data?.message || "Action failed.", toastType.ERROR);
        } finally {
            setConfirmBusy(false);
        }
    };

    return (
        <MasterLayout>
            <TabTitle title="AI Management" />
            <TopProgressBar isLoading={loading} />
            <div className="container-fluid sm-ai-page">
                {/* Page Header */}
                <div className="sm-ai-header">
                    <div className="sm-ai-header-left">
                        <div className="sm-ai-header-icon" aria-hidden="true">
                            <FontAwesomeIcon icon={faRobot} />
                        </div>
                        <div style={{ minWidth: 0 }}>
                            <h1 className="sm-ai-header-title">StockMate AI Control Center</h1>
                            <p className="sm-ai-header-desc">
                                Centralized multi-provider orchestration, encrypted keys, model routing, domain agents, budgets, and audit logs.
                            </p>
                        </div>
                    </div>
                    <div className="sm-ai-header-actions">
                        <span
                            className={`sm-ai-badge ${
                                dashboard?.ai_copilot_enabled !== false ? "sm-ai-badge--success" : "sm-ai-badge--neutral"
                            }`}
                        >
                            ● {dashboard?.ai_copilot_enabled !== false ? "Copilot Active" : "Copilot Paused"}
                        </span>
                        <button
                            type="button"
                            className="sm-ai-btn sm-ai-btn--outline"
                            onClick={loadAll}
                            disabled={loading}
                        >
                            <FontAwesomeIcon icon={faSyncAlt} spin={loading} />
                            Refresh
                        </button>
                    </div>
                </div>

                {/* Unified Navigation Tabs */}
                <div className="sm-ai-tabs-wrap" role="tablist" aria-label="AI Control Center Sections">
                    <div className="sm-ai-tabs">
                        {TABS.map((tab) => {
                            const isActive = activeTab === tab.key;
                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={isActive}
                                    className={`sm-ai-tab ${isActive ? "is-active" : ""}`}
                                    onClick={() => handleTabSelect(tab.key)}
                                >
                                    <FontAwesomeIcon icon={tab.icon} aria-hidden="true" />
                                    <span>{tab.label}</span>
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* Tab Views */}
                {activeTab === "dashboard" && (
                    <AiDashboardTab
                        dashboard={dashboard}
                        providers={providers}
                        usageLogs={usageLogs}
                        errorLogs={errorLogs}
                        onNavigateTab={handleTabSelect}
                    />
                )}

                {activeTab === "providers" && (
                    <AiProvidersTab
                        providers={providers}
                        testingId={testingId}
                        onAddProvider={() => {
                            setEditingProvider(null);
                            setProviderForm(emptyProvider);
                            setShowProviderModal(true);
                        }}
                        onEditProvider={(p) => {
                            setEditingProvider(p);
                            setProviderForm({
                                slug: p.slug,
                                name: p.name,
                                driver: p.driver,
                                base_url: p.base_url || "",
                                api_key: "",
                                timeout_seconds: p.timeout_seconds,
                                max_retries: p.max_retries,
                                is_active: p.is_active,
                                is_default: p.is_default,
                            });
                            setShowProviderModal(true);
                        }}
                        onTestProvider={handleTestProvider}
                        onOpenRotateKey={(p) => {
                            setRotateProvider(p);
                            setRotateKeyValue("");
                        }}
                        onToggleProvider={async (p) => {
                            await toggleAiProvider(p.id);
                            loadAll();
                        }}
                        onSetDefaultProvider={handleSetDefaultProvider}
                        onRequestDeleteProvider={(p) =>
                            setConfirmState({
                                title: "Delete AI Provider",
                                message: `Delete "${p.name}" and its associated provider configuration? Models referencing it may also be removed.`,
                                confirmLabel: "Delete Provider",
                                action: async () => {
                                    await deleteAiProvider(p.id);
                                    notify("AI provider deleted.");
                                },
                            })
                        }
                    />
                )}

                {activeTab === "models" && (
                    <AiModelsTab
                        models={models}
                        onAddModel={() => {
                            setEditingModel(null);
                            setModelForm({
                                ...emptyModel,
                                ai_provider_id: providers[0]?.id || "",
                            });
                            setShowModelModal(true);
                        }}
                        onEditModel={(m) => {
                            setEditingModel(m);
                            setModelForm({
                                ...m,
                                capabilities: Array.isArray(m.capabilities) ? m.capabilities : [],
                            });
                            setShowModelModal(true);
                        }}
                        onToggleModel={async (m) => {
                            await toggleAiModel(m.id);
                            loadAll();
                        }}
                        onRequestDeleteModel={(m) =>
                            setConfirmState({
                                title: "Delete AI Model",
                                message: `Remove model "${m.display_name || m.model_key}" from the model registry?`,
                                confirmLabel: "Delete Model",
                                action: async () => {
                                    await deleteAiModel(m.id);
                                    notify("AI model deleted.");
                                },
                            })
                        }
                    />
                )}

                {activeTab === "routing" && (
                    <AiRoutingTab
                        routes={routes}
                        models={models}
                        providers={providers}
                        globalSettings={globalSettings}
                        setGlobalSettings={setGlobalSettings}
                        settingsFeedback={settingsFeedback}
                        setSettingsFeedback={setSettingsFeedback}
                        onUpdateRoute={handleUpdateRoute}
                        onSaveSettings={handleSaveSettings}
                        onTestVoice={async (providerId, capability, modelId) => {
                            try {
                                const res = await testAiProviderVoice(providerId, {
                                    capability,
                                    model_id: modelId || null,
                                });
                                const ok = res?.data?.data?.ok;
                                notify(
                                    res?.data?.data?.message || "Voice capability check finished.",
                                    ok ? toastType.SUCCESS : toastType.ERROR
                                );
                            } catch (err) {
                                notify(
                                    err?.response?.data?.message || "Voice test failed.",
                                    toastType.ERROR
                                );
                            }
                        }}
                    />
                )}

                {activeTab === "prompts" && (
                    <AiPromptsAgentsTab
                        agents={agents}
                        prompts={prompts}
                        defaultAgents={defaultAgents}
                        promptForm={promptForm}
                        setPromptForm={setPromptForm}
                        promptSaving={promptSaving}
                        activatingPromptId={activatingPromptId}
                        promptFeedback={promptFeedback}
                        onToggleAgent={async (a) => {
                            try {
                                await updateAiAgentConfig(a.id, { is_active: !a.is_active });
                                notify(`${a.name} ${!a.is_active ? "enabled" : "disabled"}.`);
                                loadAll();
                            } catch (err) {
                                notify(err?.response?.data?.message || "Failed to toggle agent.", toastType.ERROR);
                            }
                        }}
                        onEditAgent={(a) => {
                            setEditingAgent(a);
                            setAgentError("");
                            setAgentForm({
                                name: a.name || "",
                                description: a.description || "",
                                allowed_tools: Array.isArray(a.allowed_tools) ? a.allowed_tools : [],
                                is_active: Boolean(a.is_active),
                            });
                        }}
                        onSavePrompt={handleSavePrompt}
                        onActivatePrompt={async (id) => {
                            setActivatingPromptId(id);
                            setPromptFeedback(null);
                            try {
                                const res = await activateAiPromptVersion(id);
                                const msg = res?.data?.message || "Prompt version activated.";
                                setPromptFeedback({ type: "success", text: msg });
                                notify(msg);
                                loadAll();
                            } catch (err) {
                                const msg = err?.response?.data?.message || "Failed to activate prompt version.";
                                setPromptFeedback({ type: "error", text: msg });
                                notify(msg, toastType.ERROR);
                            } finally {
                                setActivatingPromptId(null);
                            }
                        }}
                    />
                )}

                {activeTab === "budgets" && (
                    <AiBudgetsUsageTab
                        budgets={budgets}
                        usageLogs={usageLogs}
                        providers={providers}
                        routes={routes}
                        budgetForm={budgetForm}
                        setBudgetForm={setBudgetForm}
                        emptyBudget={emptyBudget}
                        usageFilters={usageFilters}
                        setUsageFilters={setUsageFilters}
                        onApplyUsageFilters={handleApplyUsageFilters}
                        onSaveBudget={handleSaveBudget}
                        onRequestDeleteBudget={(b) =>
                            setConfirmState({
                                title: "Delete Budget Rule",
                                message: `Delete budget rule for ${b.scope_type} (${b.scope_id || "global"})?`,
                                confirmLabel: "Delete Rule",
                                action: async () => {
                                    await deleteAiBudgetRule(b.id);
                                    notify("Budget rule deleted.");
                                },
                            })
                        }
                    />
                )}

                {activeTab === "permissions" && (
                    <AiPermissionsTab
                        permissionsData={permissionsData}
                        onSaveRolePermissions={async (roleId, payload) => {
                            try {
                                const res = await updateAiRolePermissions(roleId, payload);
                                const msg = res?.data?.message || "Role permissions updated.";
                                notify(msg);
                                await loadAll();
                                return { ok: true, message: msg };
                            } catch (err) {
                                const msg = err?.response?.data?.message || "Failed to update role permissions.";
                                notify(msg, toastType.ERROR);
                                return { ok: false, message: msg };
                            }
                        }}
                        onSaveUserAccess={async (userId, payload) => {
                            try {
                                const res = await updateAiUserAccess(userId, payload);
                                const msg = res?.data?.message || "User AI access updated.";
                                notify(msg);
                                await loadAll();
                                return { ok: true, message: msg };
                            } catch (err) {
                                const msg = err?.response?.data?.message || "Failed to update user AI access.";
                                notify(msg, toastType.ERROR);
                                return { ok: false, message: msg };
                            }
                        }}
                    />
                )}

                {activeTab === "logs" && (
                    <AiLogsTab errorLogs={errorLogs} auditLogs={auditLogs} />
                )}
            </div>

            <AiProviderModal
                show={showProviderModal}
                editingProvider={editingProvider}
                providerForm={providerForm}
                setProviderForm={setProviderForm}
                onClose={() => setShowProviderModal(false)}
                onSubmit={handleSaveProvider}
            />

            <AiRotateKeyModal
                provider={rotateProvider}
                apiKeyValue={rotateKeyValue}
                setApiKeyValue={setRotateKeyValue}
                onClose={() => {
                    setRotateProvider(null);
                    setRotateKeyValue("");
                }}
                onSave={handleSaveRotateKey}
                onClear={handleClearRotateKey}
            />

            <AiModelModal
                show={showModelModal}
                editingModel={editingModel}
                modelForm={modelForm}
                setModelForm={setModelForm}
                providers={providers}
                onClose={() => setShowModelModal(false)}
                onSubmit={handleSaveModel}
            />

            <AiAgentModal
                agent={editingAgent}
                agentForm={agentForm}
                setAgentForm={setAgentForm}
                availableTools={availableTools}
                defaultAllowedTools={editingAgent ? (defaultAgents[editingAgent.agent_key]?.allowed_tools || []) : []}
                saving={agentSaving}
                errorMessage={agentError}
                onReset={() => {
                    if (!editingAgent) return;
                    setAgentError("");
                    setAgentForm({
                        name: editingAgent.name || "",
                        description: editingAgent.description || "",
                        allowed_tools: Array.isArray(editingAgent.allowed_tools) ? editingAgent.allowed_tools : [],
                        is_active: Boolean(editingAgent.is_active),
                    });
                }}
                onClose={() => {
                    setEditingAgent(null);
                    setAgentError("");
                }}
                onSubmit={handleSaveAgent}
            />

            <AiConfirmModal
                show={Boolean(confirmState)}
                title={confirmState?.title || "Confirm Action"}
                message={confirmState?.message || ""}
                confirmLabel={confirmState?.confirmLabel || "Confirm"}
                busy={confirmBusy}
                onCancel={() => setConfirmState(null)}
                onConfirm={runConfirmedAction}
            />
        </MasterLayout>
    );
};

export default AiControlCenter;
