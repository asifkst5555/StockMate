import React from "react";
import { Col, Form, Modal, Row } from "react-bootstrap-v5";
import AiSelect from "../../../AI/AiSelect";

const DRIVER_OPTIONS = [
    { value: "openai", label: "OpenAI", sublabel: "GPT-4o / GPT-4.1 / Whisper / TTS" },
    { value: "gemini", label: "Google Gemini", sublabel: "Gemini 3.5 Flash Lite & 3.1 Flash Lite" },
    { value: "anthropic", label: "Anthropic Claude", sublabel: "Claude 3.5 Sonnet & Haiku" },
    { value: "openai_compatible", label: "OpenAI-Compatible", sublabel: "Groq, OpenRouter, Together, vLLM" },
    { value: "custom", label: "Custom Endpoint", sublabel: "Self-hosted gateway" },
];

const CAPABILITY_OPTIONS = ["chat", "streaming", "tools", "json_mode", "vision", "stt", "tts", "live_voice"];

export const AiConfirmModal = ({
    show,
    title,
    message,
    confirmLabel = "Confirm",
    destructive = true,
    busy = false,
    onCancel,
    onConfirm,
}) => (
    <Modal show={show} onHide={onCancel} centered className="sm-ai-modal">
        <Modal.Header closeButton>
            <Modal.Title>{title}</Modal.Title>
        </Modal.Header>
        <Modal.Body>
            <p className="mb-0" style={{ color: "var(--sm-ai-text)", fontSize: "0.9rem" }}>
                {message}
            </p>
        </Modal.Body>
        <Modal.Footer>
            <button type="button" className="sm-ai-btn sm-ai-btn--outline" onClick={onCancel} disabled={busy}>
                Cancel
            </button>
            <button
                type="button"
                className={`sm-ai-btn ${destructive ? "sm-ai-btn--danger" : "sm-ai-btn--primary"}`}
                onClick={onConfirm}
                disabled={busy}
            >
                {busy ? "Working..." : confirmLabel}
            </button>
        </Modal.Footer>
    </Modal>
);

export const AiProviderModal = ({
    show,
    editingProvider,
    providerForm,
    setProviderForm,
    onClose,
    onSubmit,
}) => (
    <Modal show={show} onHide={onClose} centered className="sm-ai-modal">
        <Form onSubmit={onSubmit}>
            <Modal.Header closeButton>
                <Modal.Title>{editingProvider ? "Edit AI Provider" : "Add AI Provider"}</Modal.Title>
            </Modal.Header>
            <Modal.Body className="d-flex flex-column gap-3">
                {!editingProvider && (
                    <div>
                        <label className="sm-ai-field-label" htmlFor="ai-prov-slug">
                            Slug <span className="sm-ai-required">*</span>
                        </label>
                        <input
                            id="ai-prov-slug"
                            className="sm-ai-input"
                            placeholder="e.g. openai-main"
                            value={providerForm.slug}
                            onChange={(e) => setProviderForm({ ...providerForm, slug: e.target.value })}
                            required
                        />
                    </div>
                )}
                <div>
                    <label className="sm-ai-field-label" htmlFor="ai-prov-name">
                        Display Name <span className="sm-ai-required">*</span>
                    </label>
                    <input
                        id="ai-prov-name"
                        className="sm-ai-input"
                        placeholder="e.g. OpenAI Production"
                        value={providerForm.name}
                        onChange={(e) => setProviderForm({ ...providerForm, name: e.target.value })}
                        required
                    />
                </div>
                <div>
                    <label className="sm-ai-field-label" htmlFor="ai-prov-driver">
                        Driver <span className="sm-ai-required">*</span>
                    </label>
                    <AiSelect
                        id="ai-prov-driver"
                        value={providerForm.driver}
                        options={DRIVER_OPTIONS}
                        onChange={(val) => setProviderForm({ ...providerForm, driver: val })}
                    />
                </div>
                <div>
                    <label className="sm-ai-field-label" htmlFor="ai-prov-url">Base URL</label>
                    <input
                        id="ai-prov-url"
                        className="sm-ai-input"
                        placeholder="https://api.openai.com/v1"
                        value={providerForm.base_url}
                        onChange={(e) => setProviderForm({ ...providerForm, base_url: e.target.value })}
                    />
                </div>
                <div>
                    <label className="sm-ai-field-label" htmlFor="ai-prov-key">
                        API Key (Encrypted at Rest)
                    </label>
                    <input
                        id="ai-prov-key"
                        type="password"
                        autoComplete="new-password"
                        className="sm-ai-input"
                        placeholder={editingProvider ? "Leave blank to keep existing key" : "Enter provider secret key"}
                        value={providerForm.api_key}
                        onChange={(e) => setProviderForm({ ...providerForm, api_key: e.target.value })}
                    />
                </div>
                <Row className="g-2">
                    <Col xs={6}>
                        <label className="sm-ai-field-label" htmlFor="ai-prov-timeout">Timeout (sec)</label>
                        <input
                            id="ai-prov-timeout"
                            type="number"
                            min={5}
                            max={120}
                            className="sm-ai-input"
                            value={providerForm.timeout_seconds}
                            onChange={(e) => setProviderForm({ ...providerForm, timeout_seconds: Number(e.target.value) })}
                        />
                    </Col>
                    <Col xs={6}>
                        <label className="sm-ai-field-label" htmlFor="ai-prov-retries">Max Retries</label>
                        <input
                            id="ai-prov-retries"
                            type="number"
                            min={0}
                            max={5}
                            className="sm-ai-input"
                            value={providerForm.max_retries}
                            onChange={(e) => setProviderForm({ ...providerForm, max_retries: Number(e.target.value) })}
                        />
                    </Col>
                </Row>
                <div className="d-flex flex-wrap gap-4 pt-1">
                    <Form.Check
                        id="ai-prov-active"
                        type="switch"
                        label="Active"
                        checked={Boolean(providerForm.is_active)}
                        onChange={(e) => setProviderForm({ ...providerForm, is_active: e.target.checked })}
                    />
                    <Form.Check
                        id="ai-prov-default"
                        type="switch"
                        label="Default Provider"
                        checked={Boolean(providerForm.is_default)}
                        onChange={(e) => setProviderForm({ ...providerForm, is_default: e.target.checked })}
                    />
                </div>
            </Modal.Body>
            <Modal.Footer>
                <button type="button" className="sm-ai-btn sm-ai-btn--outline" onClick={onClose}>
                    Cancel
                </button>
                <button type="submit" className="sm-ai-btn sm-ai-btn--primary">
                    Save Provider
                </button>
            </Modal.Footer>
        </Form>
    </Modal>
);

export const AiRotateKeyModal = ({
    provider,
    apiKeyValue,
    setApiKeyValue,
    onClose,
    onSave,
    onClear,
}) => (
    <Modal show={Boolean(provider)} onHide={onClose} centered className="sm-ai-modal">
        <Form
            onSubmit={(e) => {
                e.preventDefault();
                onSave();
            }}
        >
            <Modal.Header closeButton>
                <Modal.Title>Rotate API Key — {provider?.name}</Modal.Title>
            </Modal.Header>
            <Modal.Body className="d-flex flex-column gap-3">
                <p className="mb-0 fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                    Keys are encrypted at rest and masked in all responses. Raw secrets are never logged or displayed.
                </p>
                <div>
                    <label className="sm-ai-field-label" htmlFor="ai-rotate-key-input">
                        New API Key <span className="sm-ai-required">*</span>
                    </label>
                    <input
                        id="ai-rotate-key-input"
                        type="password"
                        autoComplete="new-password"
                        className="sm-ai-input"
                        placeholder="Paste new secret key..."
                        value={apiKeyValue}
                        onChange={(e) => setApiKeyValue(e.target.value)}
                    />
                </div>
            </Modal.Body>
            <Modal.Footer className="justify-content-between">
                {provider?.api_key_configured ? (
                    <button type="button" className="sm-ai-btn sm-ai-btn--danger-outline" onClick={onClear}>
                        Clear Existing Key
                    </button>
                ) : (
                    <span />
                )}
                <div className="d-flex gap-2">
                    <button type="button" className="sm-ai-btn sm-ai-btn--outline" onClick={onClose}>
                        Cancel
                    </button>
                    <button type="submit" className="sm-ai-btn sm-ai-btn--primary" disabled={!apiKeyValue.trim()}>
                        Save Key
                    </button>
                </div>
            </Modal.Footer>
        </Form>
    </Modal>
);

export const AiModelModal = ({
    show,
    editingModel,
    modelForm,
    setModelForm,
    providers,
    onClose,
    onSubmit,
}) => {
    const providerOptions = providers.map((p) => ({
        value: p.id,
        label: p.name,
        sublabel: p.driver,
    }));

    const toggleCapability = (cap) => {
        const current = Array.isArray(modelForm.capabilities) ? modelForm.capabilities : [];
        const next = current.includes(cap)
            ? current.filter((item) => item !== cap)
            : [...current, cap];
        setModelForm({ ...modelForm, capabilities: next });
    };

    return (
        <Modal show={show} onHide={onClose} centered className="sm-ai-modal">
            <Form onSubmit={onSubmit}>
                <Modal.Header closeButton>
                    <Modal.Title>{editingModel ? "Edit AI Model & Pricing" : "Add AI Model"}</Modal.Title>
                </Modal.Header>
                <Modal.Body className="d-flex flex-column gap-3">
                    {!editingModel && (
                        <div>
                            <label className="sm-ai-field-label" htmlFor="ai-model-provider">
                                Provider <span className="sm-ai-required">*</span>
                            </label>
                            <AiSelect
                                id="ai-model-provider"
                                value={modelForm.ai_provider_id}
                                options={providerOptions}
                                placeholder="Choose provider..."
                                onChange={(val) => setModelForm({ ...modelForm, ai_provider_id: Number(val) })}
                            />
                        </div>
                    )}
                    <Row className="g-2">
                        <Col sm={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-model-key">
                                Model Key <span className="sm-ai-required">*</span>
                            </label>
                            <input
                                id="ai-model-key"
                                className="sm-ai-input"
                                placeholder="e.g. gpt-4o-mini"
                                value={modelForm.model_key}
                                onChange={(e) => setModelForm({ ...modelForm, model_key: e.target.value })}
                                required
                            />
                        </Col>
                        <Col sm={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-model-name">
                                Display Name <span className="sm-ai-required">*</span>
                            </label>
                            <input
                                id="ai-model-name"
                                className="sm-ai-input"
                                placeholder="e.g. GPT-4o Mini"
                                value={modelForm.display_name}
                                onChange={(e) => setModelForm({ ...modelForm, display_name: e.target.value })}
                                required
                            />
                        </Col>
                    </Row>
                    <div>
                        <span className="sm-ai-field-label">Capabilities</span>
                        <div className="d-flex flex-wrap gap-2">
                            {CAPABILITY_OPTIONS.map((cap) => {
                                const active = (modelForm.capabilities || []).includes(cap);
                                return (
                                    <button
                                        key={cap}
                                        type="button"
                                        className={`sm-ai-btn sm-ai-btn--sm ${active ? "sm-ai-btn--navy" : "sm-ai-btn--outline"}`}
                                        onClick={() => toggleCapability(cap)}
                                    >
                                        {cap}
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                    <Row className="g-2">
                        <Col xs={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-model-ctx">Context Window</label>
                            <input
                                id="ai-model-ctx"
                                type="number"
                                className="sm-ai-input"
                                value={modelForm.context_window}
                                onChange={(e) => setModelForm({ ...modelForm, context_window: Number(e.target.value) })}
                            />
                        </Col>
                        <Col xs={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-model-maxout">Max Output Tokens</label>
                            <input
                                id="ai-model-maxout"
                                type="number"
                                className="sm-ai-input"
                                value={modelForm.max_output_tokens}
                                onChange={(e) => setModelForm({ ...modelForm, max_output_tokens: Number(e.target.value) })}
                            />
                        </Col>
                    </Row>
                    <Row className="g-2">
                        <Col xs={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-model-in-cost">Input Cost / 1M ($)</label>
                            <input
                                id="ai-model-in-cost"
                                type="number"
                                step="0.0001"
                                min={0}
                                className="sm-ai-input"
                                value={modelForm.input_cost_per_1m}
                                onChange={(e) => setModelForm({ ...modelForm, input_cost_per_1m: Number(e.target.value) })}
                            />
                        </Col>
                        <Col xs={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-model-out-cost">Output Cost / 1M ($)</label>
                            <input
                                id="ai-model-out-cost"
                                type="number"
                                step="0.0001"
                                min={0}
                                className="sm-ai-input"
                                value={modelForm.output_cost_per_1m}
                                onChange={(e) => setModelForm({ ...modelForm, output_cost_per_1m: Number(e.target.value) })}
                            />
                        </Col>
                    </Row>
                    <div className="d-flex flex-wrap gap-4 pt-1">
                        <Form.Check
                            id="ai-model-active"
                            type="switch"
                            label="Active"
                            checked={Boolean(modelForm.is_active)}
                            onChange={(e) => setModelForm({ ...modelForm, is_active: e.target.checked })}
                        />
                        <Form.Check
                            id="ai-model-default"
                            type="switch"
                            label="Default for Provider"
                            checked={Boolean(modelForm.is_default)}
                            onChange={(e) => setModelForm({ ...modelForm, is_default: e.target.checked })}
                        />
                    </div>
                </Modal.Body>
                <Modal.Footer>
                    <button type="button" className="sm-ai-btn sm-ai-btn--outline" onClick={onClose}>
                        Cancel
                    </button>
                    <button type="submit" className="sm-ai-btn sm-ai-btn--primary">
                        Save Model
                    </button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export const AiAgentModal = ({
    agent,
    agentForm,
    setAgentForm,
    availableTools = [],
    defaultAllowedTools = [],
    saving = false,
    errorMessage = "",
    onReset,
    onClose,
    onSubmit,
}) => {
    const selectedTools = Array.isArray(agentForm.allowed_tools) ? agentForm.allowed_tools : [];

    const toggleTool = (toolName) => {
        const next = selectedTools.includes(toolName)
            ? selectedTools.filter((item) => item !== toolName)
            : [...selectedTools, toolName];
        setAgentForm({ ...agentForm, allowed_tools: next });
    };

    const selectReadOnlyTools = () => {
        const readOnly = availableTools
            .filter((t) => !t.is_mutating)
            .map((t) => t.name);
        setAgentForm({ ...agentForm, allowed_tools: readOnly });
    };

    return (
        <Modal show={Boolean(agent)} onHide={onClose} centered size="lg" className="sm-ai-modal">
            <Form onSubmit={onSubmit}>
                <Modal.Header closeButton>
                    <Modal.Title>Configure Agent — {agent?.agent_key}</Modal.Title>
                </Modal.Header>
                <Modal.Body className="d-flex flex-column gap-3">
                    {errorMessage && (
                        <div role="alert" className="sm-ai-alert sm-ai-alert--error">
                            {errorMessage}
                        </div>
                    )}
                    <div>
                        <label className="sm-ai-field-label" htmlFor="ai-agent-name">
                            Agent Name <span className="sm-ai-required">*</span>
                        </label>
                        <input
                            id="ai-agent-name"
                            className="sm-ai-input"
                            value={agentForm.name}
                            onChange={(e) => setAgentForm({ ...agentForm, name: e.target.value })}
                            required
                        />
                    </div>
                    <div>
                        <label className="sm-ai-field-label" htmlFor="ai-agent-desc">Description</label>
                        <textarea
                            id="ai-agent-desc"
                            rows={2}
                            className="sm-ai-textarea"
                            value={agentForm.description}
                            onChange={(e) => setAgentForm({ ...agentForm, description: e.target.value })}
                        />
                    </div>
                    <div>
                        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div>
                                <span className="sm-ai-field-label mb-0">
                                    Allowed Business Tools ({selectedTools.length} / {availableTools.length})
                                </span>
                                <div className="sm-ai-field-help m-0">
                                    Runtime RBAC permissions are still enforced per user on every tool call.
                                </div>
                            </div>
                            <div className="d-flex flex-wrap gap-1">
                                <button
                                    type="button"
                                    className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                    onClick={selectReadOnlyTools}
                                >
                                    Read-Only Only
                                </button>
                                {defaultAllowedTools.length > 0 && (
                                    <button
                                        type="button"
                                        className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                        onClick={() => setAgentForm({ ...agentForm, allowed_tools: [...defaultAllowedTools] })}
                                    >
                                        Default Set
                                    </button>
                                )}
                            </div>
                        </div>
                        {availableTools.length > 0 ? (
                            <div className="sm-ai-tool-picker" role="group" aria-label="Agent allowed tools">
                                {availableTools.map((tool) => {
                                    const checked = selectedTools.includes(tool.name);
                                    return (
                                        <label
                                            key={tool.name}
                                            className={`sm-ai-tool-option ${checked ? "is-selected" : ""}`}
                                        >
                                            <Form.Check
                                                type="checkbox"
                                                aria-label={`Allow tool ${tool.name}`}
                                                checked={checked}
                                                onChange={() => toggleTool(tool.name)}
                                            />
                                            <div style={{ minWidth: 0, flex: 1 }}>
                                                <div className="d-flex flex-wrap align-items-center gap-2">
                                                    <span className="sm-ai-tool-chip">{tool.name}</span>
                                                    <span
                                                        className={`sm-ai-badge ${
                                                            tool.is_mutating ? "sm-ai-badge--warning" : "sm-ai-badge--success"
                                                        }`}
                                                    >
                                                        {tool.is_mutating ? "Draft / Confirm" : "Read-Only"}
                                                    </span>
                                                </div>
                                                <div className="fs-8 mt-1" style={{ color: "var(--sm-ai-text)" }}>
                                                    {tool.description}
                                                </div>
                                                {Array.isArray(tool.required_permissions) && tool.required_permissions.length > 0 && (
                                                    <div className="sm-ai-field-help">
                                                        User permissions (any): {tool.required_permissions.join(", ")}
                                                    </div>
                                                )}
                                            </div>
                                        </label>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="sm-ai-field-help">
                                Tool catalog unavailable. Existing tools: {selectedTools.join(", ") || "None"}
                            </div>
                        )}
                    </div>
                    <Form.Check
                        id="ai-agent-active"
                        type="switch"
                        label="Agent Enabled"
                        checked={Boolean(agentForm.is_active)}
                        onChange={(e) => setAgentForm({ ...agentForm, is_active: e.target.checked })}
                    />
                </Modal.Body>
                <Modal.Footer className="justify-content-between">
                    <button type="button" className="sm-ai-btn sm-ai-btn--outline" onClick={onReset} disabled={saving}>
                        Reset Changes
                    </button>
                    <div className="d-flex gap-2">
                        <button type="button" className="sm-ai-btn sm-ai-btn--outline" onClick={onClose} disabled={saving}>
                            Cancel
                        </button>
                        <button type="submit" className="sm-ai-btn sm-ai-btn--primary" disabled={saving}>
                            {saving ? "Saving..." : "Save Agent"}
                        </button>
                    </div>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};
