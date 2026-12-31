import React from "react";
import { Col, Form, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCheck, faEdit, faFileCode, faRobot, faRotateLeft, faSave } from "@fortawesome/free-solid-svg-icons";
import AiSelect from "../../../AI/AiSelect";

const PROMPT_KEY_OPTIONS = [
    { value: "copilot_system_base", label: "copilot_system_base", sublabel: "Core StockMate Copilot instructions" },
    { value: "copilot_bangla_style", label: "copilot_bangla_style", sublabel: "Bangla tone & formatting guidelines" },
    { value: "copilot_action_guardrails", label: "copilot_action_guardrails", sublabel: "Confirmation-gated draft rules" },
    { value: "agent_persona_override", label: "agent_persona_override", sublabel: "Override selected domain agent persona" },
];

const AiPromptsAgentsTab = ({
    agents = [],
    prompts = [],
    defaultAgents = {},
    promptForm,
    setPromptForm,
    promptSaving = false,
    activatingPromptId = null,
    promptFeedback = null,
    onToggleAgent,
    onEditAgent,
    onSavePrompt,
    onActivatePrompt,
}) => {
    const agentOptions = [
        { value: "", label: "All Agents (Global Base)" },
        ...agents.map((a) => ({
            value: a.agent_key,
            label: a.name,
            sublabel: a.agent_key,
        })),
    ];

    const selectedDefaultAgent = promptForm.agent_key ? defaultAgents[promptForm.agent_key] : null;

    return (
        <Row className="g-3">
            <Col lg={7}>
                <div className="sm-ai-card h-100">
                    <div className="sm-ai-card-head">
                        <div>
                            <h5 className="sm-ai-card-title">
                                <FontAwesomeIcon icon={faRobot} style={{ color: "var(--sm-ai-orange)" }} />
                                Domain Agents ({agents.length})
                            </h5>
                            <p className="sm-ai-card-sub">
                                Manage specialized StockMate store domain agents, allowed tool scopes, and active status.
                            </p>
                        </div>
                    </div>

                    {agents.length > 0 ? (
                        <div className="d-flex flex-column gap-2">
                            {agents.map((a) => (
                                <div key={a.id} className="sm-ai-provider-row align-items-start">
                                    <div style={{ flex: 1, minWidth: "220px" }}>
                                        <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <span className="fw-semibold" style={{ color: "var(--sm-ai-navy)" }}>
                                                {a.name}
                                            </span>
                                            <span className="sm-ai-badge sm-ai-badge--navy">{a.agent_key}</span>
                                            <span
                                                className={`sm-ai-badge ${
                                                    a.is_active ? "sm-ai-badge--success" : "sm-ai-badge--neutral"
                                                }`}
                                            >
                                                {a.is_active ? "Active" : "Disabled"}
                                            </span>
                                        </div>
                                        <p className="fs-8 mb-2" style={{ color: "var(--sm-ai-text-muted)" }}>
                                            {a.description}
                                        </p>
                                        {Array.isArray(a.allowed_tools) && a.allowed_tools.length > 0 ? (
                                            <div className="d-flex flex-wrap gap-1">
                                                {a.allowed_tools.map((tool) => (
                                                    <span key={tool} className="sm-ai-tool-chip">{tool}</span>
                                                ))}
                                            </div>
                                        ) : (
                                            <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                No tools assigned (conversational only)
                                            </div>
                                        )}
                                    </div>
                                    <div className="d-flex align-items-center gap-2 flex-shrink-0">
                                        <Form.Check
                                            type="switch"
                                            aria-label={`Toggle ${a.name}`}
                                            checked={Boolean(a.is_active)}
                                            onChange={() => onToggleAgent(a)}
                                        />
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                            onClick={() => onEditAgent(a)}
                                        >
                                            <FontAwesomeIcon icon={faEdit} /> Edit
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="sm-ai-empty">
                            <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faRobot} /></div>
                            <div className="sm-ai-empty-title">No Domain Agents Found</div>
                            <p className="sm-ai-empty-sub">Domain agents will appear after initial AI seeding.</p>
                        </div>
                    )}
                </div>
            </Col>

            <Col lg={5}>
                <div className="sm-ai-card h-100">
                    <div className="sm-ai-card-head">
                        <div>
                            <h5 className="sm-ai-card-title">
                                <FontAwesomeIcon icon={faFileCode} style={{ color: "var(--sm-ai-orange)" }} />
                                Versioned System Prompts
                            </h5>
                            <p className="sm-ai-card-sub">
                                Create immutable prompt versions and activate or roll back anytime.
                            </p>
                        </div>
                    </div>

                    <Form onSubmit={onSavePrompt} className="d-flex flex-column gap-3 mb-4">
                        <div>
                            <label className="sm-ai-field-label" htmlFor="ai-prompt-key">
                                Prompt Template Key <span className="sm-ai-required">*</span>
                            </label>
                            <AiSelect
                                id="ai-prompt-key"
                                value={promptForm.key}
                                options={PROMPT_KEY_OPTIONS}
                                onChange={(val) => setPromptForm({ ...promptForm, key: val })}
                            />
                        </div>
                        <div>
                            <label className="sm-ai-field-label" htmlFor="ai-prompt-agent">
                                Target Agent Scope
                            </label>
                            <AiSelect
                                id="ai-prompt-agent"
                                value={promptForm.agent_key || ""}
                                options={agentOptions}
                                onChange={(val) => setPromptForm({ ...promptForm, agent_key: val })}
                            />
                            {selectedDefaultAgent?.system_prompt && (
                                <div className="mt-1 d-flex justify-content-between align-items-center gap-2">
                                    <span className="sm-ai-field-help m-0">
                                        Built-in persona available for {selectedDefaultAgent.name}.
                                    </span>
                                    <button
                                        type="button"
                                        className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                        onClick={() =>
                                            setPromptForm({
                                                ...promptForm,
                                                key: `agent_${promptForm.agent_key}`,
                                                system_prompt: selectedDefaultAgent.system_prompt,
                                            })
                                        }
                                    >
                                        Load Default
                                    </button>
                                </div>
                            )}
                        </div>
                        <div>
                            <div className="d-flex justify-content-between align-items-center">
                                <label className="sm-ai-field-label" htmlFor="ai-prompt-body">
                                    System Prompt Content <span className="sm-ai-required">*</span>
                                </label>
                                <span className="sm-ai-field-help m-0">
                                    {(promptForm.system_prompt || "").length} / 15,000
                                </span>
                            </div>
                            <textarea
                                id="ai-prompt-body"
                                rows={5}
                                maxLength={15000}
                                className="sm-ai-textarea"
                                placeholder="Enter instructions, business tone, and safety rules..."
                                value={promptForm.system_prompt}
                                onChange={(e) => setPromptForm({ ...promptForm, system_prompt: e.target.value })}
                                required
                            />
                        </div>

                        {promptFeedback?.text && (
                            <div
                                role="status"
                                className={`sm-ai-alert ${promptFeedback.type === "error" ? "sm-ai-alert--error" : "sm-ai-alert--success"}`}
                            >
                                {promptFeedback.text}
                            </div>
                        )}

                        <div className="d-flex justify-content-end gap-2">
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                disabled={promptSaving}
                                onClick={() => setPromptForm({ key: "copilot_system_base", agent_key: "", system_prompt: "" })}
                            >
                                <FontAwesomeIcon icon={faRotateLeft} /> Reset
                            </button>
                            <button type="submit" className="sm-ai-btn sm-ai-btn--primary sm-ai-btn--sm" disabled={promptSaving}>
                                <FontAwesomeIcon icon={faSave} />
                                {promptSaving ? "Saving..." : "Save New Version"}
                            </button>
                        </div>
                    </Form>

                    <div className="sm-ai-section-divider">Saved Prompt Versions ({prompts.length})</div>
                    {prompts.length > 0 ? (
                        <div className="d-flex flex-column gap-2 mt-2" style={{ maxHeight: "280px", overflowY: "auto" }}>
                            {prompts.map((pt) => (
                                <div key={pt.id} className="sm-ai-provider-row py-2 px-3">
                                    <div style={{ minWidth: 0, flex: 1 }}>
                                        <div className="d-flex flex-wrap align-items-center gap-2">
                                            <span className="fw-semibold fs-8" style={{ color: "var(--sm-ai-navy)" }}>
                                                {pt.key}
                                            </span>
                                            <span className="sm-ai-badge sm-ai-badge--navy">v{pt.version}</span>
                                            {pt.agent_key && (
                                                <span className="sm-ai-tool-chip">{pt.agent_key}</span>
                                            )}
                                        </div>
                                        <div className="fs-8 text-truncate mt-1" style={{ color: "var(--sm-ai-text-muted)" }}>
                                            {pt.system_prompt}
                                        </div>
                                    </div>
                                    <div className="d-flex align-items-center gap-1 flex-shrink-0">
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                            title="Load into editor to create a new version"
                                            onClick={() =>
                                                setPromptForm({
                                                    key: pt.key,
                                                    agent_key: pt.agent_key || "",
                                                    system_prompt: pt.system_prompt || "",
                                                })
                                            }
                                        >
                                            Clone
                                        </button>
                                        {pt.is_active ? (
                                            <span className="sm-ai-badge sm-ai-badge--success">
                                                <FontAwesomeIcon icon={faCheck} /> Active
                                            </span>
                                        ) : (
                                            <button
                                                type="button"
                                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                                disabled={activatingPromptId === pt.id}
                                                onClick={() => onActivatePrompt(pt.id)}
                                            >
                                                {activatingPromptId === pt.id ? "..." : "Activate"}
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="sm-ai-empty mt-2">
                            <div className="sm-ai-empty-title">No Custom Prompt Versions Yet</div>
                            <p className="sm-ai-empty-sub">Save a template above to override default system instructions.</p>
                        </div>
                    )}
                </div>
            </Col>
        </Row>
    );
};

export default AiPromptsAgentsTab;
