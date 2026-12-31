import React from "react";
import { Col, Form, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faChartLine, faCoins, faRotateLeft, faSave, faTrash } from "@fortawesome/free-solid-svg-icons";
import AiSelect from "../../../AI/AiSelect";

const SCOPE_OPTIONS = [
    { value: "global", label: "Global (All Tenants)" },
    { value: "plan", label: "Subscription Plan" },
    { value: "tenant", label: "Store / Tenant" },
    { value: "user", label: "Specific User" },
];

const STATUS_FILTER_OPTIONS = [
    { value: "", label: "All Statuses" },
    { value: "success", label: "Success" },
    { value: "fallback", label: "Fallback" },
    { value: "error", label: "Error" },
];

const AiBudgetsUsageTab = ({
    budgets = [],
    usageLogs = [],
    providers = [],
    routes = [],
    budgetForm,
    setBudgetForm,
    emptyBudget,
    usageFilters,
    setUsageFilters,
    onApplyUsageFilters,
    onSaveBudget,
    onRequestDeleteBudget,
}) => {
    const providerFilterOptions = [
        { value: "", label: "All Providers" },
        { value: "stub", label: "stub (local fallback)" },
        ...providers.map((p) => ({ value: p.slug, label: p.name })),
    ];

    const featureFilterOptions = [
        { value: "", label: "All Features" },
        ...routes.map((r) => ({ value: r.feature_key, label: r.feature_key })),
    ];

    return (
        <Row className="g-3">
            <Col xl={4}>
                <div className="sm-ai-card h-100">
                    <div className="sm-ai-card-head">
                        <div>
                            <h5 className="sm-ai-card-title">
                                <FontAwesomeIcon icon={faCoins} style={{ color: "var(--sm-ai-orange)" }} />
                                Budget & Quota Rule
                            </h5>
                            <p className="sm-ai-card-sub">
                                Set spend caps, token ceilings, and hard-stop guardrails.
                            </p>
                        </div>
                    </div>

                    <Form onSubmit={onSaveBudget} className="d-flex flex-column gap-3">
                        <div>
                            <label className="sm-ai-field-label" htmlFor="ai-budget-scope">
                                Scope Level <span className="sm-ai-required">*</span>
                            </label>
                            <AiSelect
                                id="ai-budget-scope"
                                value={budgetForm.scope_type}
                                options={SCOPE_OPTIONS}
                                onChange={(val) =>
                                    setBudgetForm({
                                        ...budgetForm,
                                        scope_type: val,
                                        scope_id: val === "global" ? "global" : "",
                                    })
                                }
                            />
                        </div>
                        <div>
                            <label className="sm-ai-field-label" htmlFor="ai-budget-scope-id">
                                Scope Identifier
                            </label>
                            <input
                                id="ai-budget-scope-id"
                                className="sm-ai-input"
                                placeholder="global, plan_id, tenant_id, or user_id"
                                value={budgetForm.scope_id}
                                disabled={budgetForm.scope_type === "global"}
                                onChange={(e) => setBudgetForm({ ...budgetForm, scope_id: e.target.value })}
                            />
                        </div>
                        <Row className="g-2">
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-budget-usd">Monthly Budget ($)</label>
                                <input
                                    id="ai-budget-usd"
                                    type="number"
                                    step="0.01"
                                    min={0}
                                    className="sm-ai-input"
                                    value={budgetForm.monthly_budget_usd}
                                    onChange={(e) => setBudgetForm({ ...budgetForm, monthly_budget_usd: e.target.value })}
                                />
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-budget-req">Daily Request Limit</label>
                                <input
                                    id="ai-budget-req"
                                    type="number"
                                    min={0}
                                    className="sm-ai-input"
                                    value={budgetForm.daily_request_limit}
                                    onChange={(e) => setBudgetForm({ ...budgetForm, daily_request_limit: e.target.value })}
                                />
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-budget-tok">Monthly Token Limit</label>
                                <input
                                    id="ai-budget-tok"
                                    type="number"
                                    min={0}
                                    className="sm-ai-input"
                                    value={budgetForm.monthly_token_limit}
                                    onChange={(e) => setBudgetForm({ ...budgetForm, monthly_token_limit: e.target.value })}
                                />
                            </Col>
                            <Col xs={6}>
                                <label className="sm-ai-field-label" htmlFor="ai-budget-alert">Alert Threshold (%)</label>
                                <input
                                    id="ai-budget-alert"
                                    type="number"
                                    min={10}
                                    max={100}
                                    className="sm-ai-input"
                                    value={budgetForm.alert_threshold_pct}
                                    onChange={(e) => setBudgetForm({ ...budgetForm, alert_threshold_pct: e.target.value })}
                                />
                            </Col>
                        </Row>
                        <div className="d-flex flex-wrap gap-4">
                            <Form.Check
                                id="ai-budget-hardstop"
                                type="switch"
                                label="Hard Stop at Limit"
                                checked={Boolean(budgetForm.hard_stop)}
                                onChange={(e) => setBudgetForm({ ...budgetForm, hard_stop: e.target.checked })}
                            />
                            <Form.Check
                                id="ai-budget-active"
                                type="switch"
                                label="Rule Active"
                                checked={Boolean(budgetForm.is_active)}
                                onChange={(e) => setBudgetForm({ ...budgetForm, is_active: e.target.checked })}
                            />
                        </div>
                        <div className="d-flex justify-content-end gap-2 pt-1">
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--outline"
                                onClick={() => setBudgetForm(emptyBudget)}
                            >
                                <FontAwesomeIcon icon={faRotateLeft} /> Reset
                            </button>
                            <button type="submit" className="sm-ai-btn sm-ai-btn--primary">
                                <FontAwesomeIcon icon={faSave} /> Save Rule
                            </button>
                        </div>
                    </Form>
                </div>
            </Col>

            <Col xl={8} className="d-flex flex-column gap-3">
                <div className="sm-ai-card">
                    <div className="sm-ai-card-head">
                        <div>
                            <h5 className="sm-ai-card-title">Active Budget Rules</h5>
                            <p className="sm-ai-card-sub">Enforced spend and request thresholds by scope.</p>
                        </div>
                    </div>
                    {budgets.length > 0 ? (
                        <div className="sm-ai-table-wrap">
                            <table className="sm-ai-table">
                                <thead>
                                    <tr>
                                        <th>Scope</th>
                                        <th>Target ID</th>
                                        <th>Monthly USD</th>
                                        <th>Token Limit</th>
                                        <th>Daily Reqs</th>
                                        <th>Alert / Mode</th>
                                        <th style={{ textAlign: "right" }}>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {budgets.map((b) => (
                                        <tr key={b.id}>
                                            <td><span className="sm-ai-badge sm-ai-badge--navy">{b.scope_type}</span></td>
                                            <td className="fw-semibold">{b.scope_id || "—"}</td>
                                            <td>{b.monthly_budget_usd != null ? `$${b.monthly_budget_usd}` : "∞"}</td>
                                            <td>{b.monthly_token_limit != null ? Number(b.monthly_token_limit).toLocaleString() : "∞"}</td>
                                            <td>{b.daily_request_limit ?? "∞"}</td>
                                            <td>
                                                <span className={`sm-ai-badge ${b.hard_stop ? "sm-ai-badge--orange" : "sm-ai-badge--neutral"}`}>
                                                    {b.alert_threshold_pct || 80}% · {b.hard_stop ? "Hard Stop" : "Soft Alert"}
                                                </span>
                                            </td>
                                            <td style={{ textAlign: "right" }}>
                                                <button
                                                    type="button"
                                                    className="sm-ai-btn sm-ai-btn--danger-outline sm-ai-btn--sm"
                                                    onClick={() => onRequestDeleteBudget(b)}
                                                >
                                                    <FontAwesomeIcon icon={faTrash} /> Delete
                                                </button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="sm-ai-empty">
                            <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faCoins} /></div>
                            <div className="sm-ai-empty-title">No Budget Rules Configured</div>
                            <p className="sm-ai-empty-sub">Create a global, plan, or tenant budget rule on the left to enforce AI limits.</p>
                        </div>
                    )}
                </div>

                <div className="sm-ai-card">
                    <div className="sm-ai-card-head">
                        <div>
                            <h5 className="sm-ai-card-title">
                                <FontAwesomeIcon icon={faChartLine} style={{ color: "var(--sm-ai-orange)" }} />
                                Recent AI Usage Logs
                            </h5>
                            <p className="sm-ai-card-sub">Filter token consumption, latency, and costs across requests.</p>
                        </div>
                    </div>

                    <Row className="g-2 mb-3 align-items-end">
                        <Col md={3} sm={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-usage-provider">Provider</label>
                            <AiSelect
                                id="ai-usage-provider"
                                size="sm"
                                value={usageFilters.provider}
                                options={providerFilterOptions}
                                onChange={(val) => setUsageFilters({ ...usageFilters, provider: val })}
                            />
                        </Col>
                        <Col md={3} sm={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-usage-feature">Feature</label>
                            <AiSelect
                                id="ai-usage-feature"
                                size="sm"
                                value={usageFilters.feature_key}
                                options={featureFilterOptions}
                                onChange={(val) => setUsageFilters({ ...usageFilters, feature_key: val })}
                            />
                        </Col>
                        <Col md={3} sm={6}>
                            <label className="sm-ai-field-label" htmlFor="ai-usage-status">Status</label>
                            <AiSelect
                                id="ai-usage-status"
                                size="sm"
                                value={usageFilters.status}
                                options={STATUS_FILTER_OPTIONS}
                                onChange={(val) => setUsageFilters({ ...usageFilters, status: val })}
                            />
                        </Col>
                        <Col md={3} sm={6} className="d-flex gap-2">
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--primary sm-ai-btn--sm flex-grow-1"
                                onClick={() => onApplyUsageFilters(usageFilters)}
                            >
                                Apply
                            </button>
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                onClick={() => {
                                    const reset = { provider: "", feature_key: "", status: "" };
                                    setUsageFilters(reset);
                                    onApplyUsageFilters(reset);
                                }}
                            >
                                Reset
                            </button>
                        </Col>
                    </Row>

                    {usageLogs.length > 0 ? (
                        <div className="sm-ai-table-wrap">
                            <table className="sm-ai-table">
                                <thead>
                                    <tr>
                                        <th>Feature</th>
                                        <th>Provider / Model</th>
                                        <th>Tokens (In / Out)</th>
                                        <th>Duration</th>
                                        <th>Cost</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {usageLogs.map((u) => (
                                        <tr key={u.id}>
                                            <td className="fw-semibold">{u.feature_key}</td>
                                            <td className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                {u.provider} / {u.model}
                                            </td>
                                            <td>{u.tokens_in} / {u.tokens_out}</td>
                                            <td>{u.duration_ms || 0} ms</td>
                                            <td>${Number(u.estimated_cost_usd || 0).toFixed(5)}</td>
                                            <td>
                                                <span
                                                    className={`sm-ai-badge ${
                                                        u.status === "success"
                                                            ? "sm-ai-badge--success"
                                                            : u.status === "error"
                                                                ? "sm-ai-badge--danger"
                                                                : "sm-ai-badge--warning"
                                                    }`}
                                                >
                                                    {u.status}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="sm-ai-empty">
                            <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faChartLine} /></div>
                            <div className="sm-ai-empty-title">No Matching Usage Logs</div>
                            <p className="sm-ai-empty-sub">Adjust filters above or wait for new AI requests.</p>
                        </div>
                    )}
                </div>
            </Col>
        </Row>
    );
};

export default AiBudgetsUsageTab;
