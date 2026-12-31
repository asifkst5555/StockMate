import React from "react";
import { Col, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faBolt,
    faChartLine,
    faCheckCircle,
    faCoins,
    faCube,
    faExclamationTriangle,
    faMicrophone,
    faServer,
    faShieldHalved,
} from "@fortawesome/free-solid-svg-icons";

const AiDashboardTab = ({
    dashboard,
    providers = [],
    usageLogs = [],
    errorLogs = [],
    onNavigateTab,
}) => {
    const kpis = dashboard?.kpis || {};
    const voice = dashboard?.voice_metrics || {};
    const dailyTrend = dashboard?.daily_trend || [];

    // Aggregate model & feature usage purely from real usage logs
    const modelMap = new Map();
    usageLogs.forEach((log) => {
        const key = `${log.provider || "stub"} / ${log.model || "unknown"}`;
        const entry = modelMap.get(key) || { name: key, requests: 0, tokens: 0, cost: 0 };
        entry.requests += 1;
        entry.tokens += Number(log.tokens_in || 0) + Number(log.tokens_out || 0);
        entry.cost += Number(log.estimated_cost_usd || 0);
        modelMap.set(key, entry);
    });
    const modelUsage = Array.from(modelMap.values()).sort((a, b) => b.requests - a.requests);
    const maxModelReqs = modelUsage.length > 0 ? Math.max(...modelUsage.map((m) => m.requests)) : 1;

    return (
        <div className="d-flex flex-column gap-3">
            {/* KPI Summary Row */}
            <Row className="g-3">
                <Col xl={3} sm={6}>
                    <div className="sm-ai-kpi-card">
                        <div className="sm-ai-kpi-top">
                            <span className="sm-ai-kpi-label">Active / Healthy Providers</span>
                            <span className="sm-ai-kpi-icon sm-ai-kpi-icon--navy" aria-hidden="true">
                                <FontAwesomeIcon icon={faServer} />
                            </span>
                        </div>
                        <div className="sm-ai-kpi-value">
                            {kpis.providers_healthy || 0} / {kpis.providers_active || 0}
                        </div>
                        <div className="sm-ai-kpi-foot">
                            Total configured: {kpis.providers_total || 0} · Active models: {kpis.models_active || 0}
                        </div>
                    </div>
                </Col>
                <Col xl={3} sm={6}>
                    <div className="sm-ai-kpi-card">
                        <div className="sm-ai-kpi-top">
                            <span className="sm-ai-kpi-label">Requests (24h / 30d)</span>
                            <span className="sm-ai-kpi-icon sm-ai-kpi-icon--orange" aria-hidden="true">
                                <FontAwesomeIcon icon={faBolt} />
                            </span>
                        </div>
                        <div className="sm-ai-kpi-value sm-ai-kpi-value--orange">
                            {(kpis.requests_24h || 0).toLocaleString()} / {(kpis.requests_30d || 0).toLocaleString()}
                        </div>
                        <div className="sm-ai-kpi-foot">
                            P95 latency: {kpis.p95_latency_ms || 0} ms
                        </div>
                    </div>
                </Col>
                <Col xl={3} sm={6}>
                    <div className="sm-ai-kpi-card">
                        <div className="sm-ai-kpi-top">
                            <span className="sm-ai-kpi-label">30d Tokens (In / Out)</span>
                            <span className="sm-ai-kpi-icon sm-ai-kpi-icon--navy" aria-hidden="true">
                                <FontAwesomeIcon icon={faChartLine} />
                            </span>
                        </div>
                        <div className="sm-ai-kpi-value" style={{ fontSize: "1.35rem" }}>
                            {(kpis.tokens_in_30d || 0).toLocaleString()} / {(kpis.tokens_out_30d || 0).toLocaleString()}
                        </div>
                        <div className="sm-ai-kpi-foot">
                            Fallback rate: {kpis.fallback_rate_30d_pct || 0}%
                        </div>
                    </div>
                </Col>
                <Col xl={3} sm={6}>
                    <div className="sm-ai-kpi-card">
                        <div className="sm-ai-kpi-top">
                            <span className="sm-ai-kpi-label">Estimated Cost (30d)</span>
                            <span className="sm-ai-kpi-icon sm-ai-kpi-icon--green" aria-hidden="true">
                                <FontAwesomeIcon icon={faCoins} />
                            </span>
                        </div>
                        <div className="sm-ai-kpi-value sm-ai-kpi-value--success">
                            ${Number(kpis.estimated_cost_30d_usd || 0).toFixed(4)}
                        </div>
                        <div className="sm-ai-kpi-foot">
                            Error rate: {kpis.error_rate_30d_pct || 0}% · 24h errors: {kpis.recent_errors_24h || 0}
                        </div>
                    </div>
                </Col>
            </Row>

            {/* Voice AI Monitoring Row */}
            <div className="sm-ai-card">
                <div className="sm-ai-card-head">
                    <div>
                        <h5 className="sm-ai-card-title">
                            <FontAwesomeIcon icon={faMicrophone} style={{ color: "var(--sm-ai-orange)" }} />
                            Voice AI Monitoring (30d Telemetry)
                        </h5>
                        <p className="sm-ai-card-sub">
                            Real-time Speech-to-Text, Text-to-Speech, and Live Bidirectional Voice sessions across all tenants.
                        </p>
                    </div>
                    <button
                        type="button"
                        className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                        onClick={() => onNavigateTab("routing")}
                    >
                        Configure Voice AI
                    </button>
                </div>
                <Row className="g-2">
                    <Col xs={6} md={3}>
                        <div className="p-2 rounded border bg-light">
                            <div className="fs-8 text-muted">Voice Requests / Sessions</div>
                            <div className="fw-bold" style={{ color: "var(--sm-ai-navy)", fontSize: "1.05rem" }}>
                                {voice.total_voice_sessions || 0}
                            </div>
                            <div className="fs-8" style={{ color: "var(--sm-ai-success)" }}>
                                {voice.successful_sessions || 0} ok · {voice.failed_sessions || 0} failed
                            </div>
                        </div>
                    </Col>
                    <Col xs={6} md={3}>
                        <div className="p-2 rounded border bg-light">
                            <div className="fs-8 text-muted">Avg Voice Latency</div>
                            <div className="fw-bold" style={{ color: "var(--sm-ai-navy)", fontSize: "1.05rem" }}>
                                {voice.avg_response_latency_ms || 0} ms
                            </div>
                            <div className="fs-8 text-muted">
                                Active Live: {voice.active_live_sessions || 0}
                            </div>
                        </div>
                    </Col>
                    <Col xs={6} md={3}>
                        <div className="p-2 rounded border bg-light">
                            <div className="fs-8 text-muted">STT & TTS Volume</div>
                            <div className="fw-bold" style={{ color: "var(--sm-ai-navy)", fontSize: "1.05rem" }}>
                                {Number(voice.stt_audio_seconds || 0).toFixed(1)}s / {(voice.tts_chars || 0).toLocaleString()} ch
                            </div>
                            <div className="fs-8 text-muted">
                                STT: {voice.stt_requests || 0} · TTS: {voice.tts_requests || 0}
                            </div>
                        </div>
                    </Col>
                    <Col xs={6} md={3}>
                        <div className="p-2 rounded border bg-light">
                            <div className="fs-8 text-muted">Live Duration & Cost</div>
                            <div className="fw-bold" style={{ color: "var(--sm-ai-orange)", fontSize: "1.05rem" }}>
                                {Number(voice.live_duration_seconds || 0).toFixed(0)}s · ${Number(voice.estimated_voice_cost_usd || 0).toFixed(4)}
                            </div>
                            <div className="fs-8 text-muted">
                                Live sessions: {voice.live_sessions || 0}
                            </div>
                        </div>
                    </Col>
                </Row>
            </div>

            {/* Middle Row: Provider Health Overview + Model Usage */}
            <Row className="g-3">
                <Col lg={7}>
                    <div className="sm-ai-card h-100">
                        <div className="sm-ai-card-head">
                            <div>
                                <h5 className="sm-ai-card-title">
                                    <FontAwesomeIcon icon={faServer} style={{ color: "var(--sm-ai-orange)" }} />
                                    Provider Health Overview
                                </h5>
                                <p className="sm-ai-card-sub">Configured drivers, masked key readiness, and connection status.</p>
                            </div>
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                onClick={() => onNavigateTab("providers")}
                            >
                                Manage Providers
                            </button>
                        </div>
                        {providers.length > 0 ? (
                            <div className="d-flex flex-column gap-2">
                                {providers.map((p) => (
                                    <div key={p.id} className="sm-ai-provider-row">
                                        <div>
                                            <div className="d-flex align-items-center gap-2">
                                                <span className="fw-semibold" style={{ color: "var(--sm-ai-navy)" }}>
                                                    {p.name}
                                                </span>
                                                <span className="sm-ai-badge sm-ai-badge--navy">{p.driver}</span>
                                                {p.is_default && (
                                                    <span className="sm-ai-badge sm-ai-badge--orange">Default</span>
                                                )}
                                            </div>
                                            <div className="fs-8 mt-1" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                Models: {(p.models || []).length} · Key:{" "}
                                                {p.api_key_configured ? p.api_key_masked || "Configured" : "Not Set"}
                                            </div>
                                        </div>
                                        <div className="d-flex align-items-center gap-2">
                                            <span
                                                className={`sm-ai-badge ${
                                                    p.health_status === "healthy"
                                                        ? "sm-ai-badge--success"
                                                        : p.health_status === "degraded"
                                                            ? "sm-ai-badge--danger"
                                                            : "sm-ai-badge--neutral"
                                                }`}
                                            >
                                                {p.health_status || "untested"}
                                            </span>
                                            <span
                                                className={`sm-ai-badge ${
                                                    p.is_active ? "sm-ai-badge--success" : "sm-ai-badge--neutral"
                                                }`}
                                            >
                                                {p.is_active ? "Active" : "Inactive"}
                                            </span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="sm-ai-empty">
                                <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faServer} /></div>
                                <div className="sm-ai-empty-title">No AI Providers Configured</div>
                                <p className="sm-ai-empty-sub">Add an OpenAI, Gemini, or Anthropic provider to begin routing requests.</p>
                            </div>
                        )}
                    </div>
                </Col>

                <Col lg={5}>
                    <div className="sm-ai-card h-100">
                        <div className="sm-ai-card-head">
                            <div>
                                <h5 className="sm-ai-card-title">
                                    <FontAwesomeIcon icon={faCube} style={{ color: "var(--sm-ai-orange)" }} />
                                    Model Usage & Daily Trend
                                </h5>
                                <p className="sm-ai-card-sub">Based on recent recorded requests.</p>
                            </div>
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                onClick={() => onNavigateTab("budgets")}
                            >
                                View Usage
                            </button>
                        </div>
                        {modelUsage.length > 0 ? (
                            <div className="d-flex flex-column gap-3">
                                {modelUsage.slice(0, 5).map((item) => (
                                    <div key={item.name}>
                                        <div className="d-flex justify-content-between align-items-center mb-1 fs-8">
                                            <span className="fw-semibold" style={{ color: "var(--sm-ai-navy)" }}>
                                                {item.name}
                                            </span>
                                            <span style={{ color: "var(--sm-ai-text-muted)" }}>
                                                {item.requests} reqs · {item.tokens.toLocaleString()} tok
                                            </span>
                                        </div>
                                        <div className="sm-ai-progress-track">
                                            <div
                                                className="sm-ai-progress-fill"
                                                style={{ width: `${Math.max(8, Math.round((item.requests / maxModelReqs) * 100))}%` }}
                                            />
                                        </div>
                                    </div>
                                ))}

                                {dailyTrend.length > 0 && (
                                    <div className="pt-2 border-top">
                                        <div className="fs-8 fw-semibold mb-2" style={{ color: "var(--sm-ai-navy)" }}>
                                            Recent Daily Volume
                                        </div>
                                        <div className="d-flex flex-column gap-1">
                                            {dailyTrend.slice(-4).map((d) => (
                                                <div key={d.day} className="d-flex justify-content-between fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                    <span>{d.day}</span>
                                                    <span>
                                                        {Number(d.requests || 0)} reqs · {Number(d.tokens || 0).toLocaleString()} tok · ${Number(d.cost_usd || 0).toFixed(4)}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="sm-ai-empty">
                                <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faChartLine} /></div>
                                <div className="sm-ai-empty-title">No Usage Recorded Yet</div>
                                <p className="sm-ai-empty-sub">Model and token distribution will appear here once Copilot requests run.</p>
                            </div>
                        )}
                    </div>
                </Col>
            </Row>

            {/* Bottom Row: Recent Request Activity + Recent Errors */}
            <Row className="g-3">
                <Col lg={7}>
                    <div className="sm-ai-card h-100">
                        <div className="sm-ai-card-head">
                            <div>
                                <h5 className="sm-ai-card-title">
                                    <FontAwesomeIcon icon={faBolt} style={{ color: "var(--sm-ai-orange)" }} />
                                    Recent Request Activity
                                </h5>
                                <p className="sm-ai-card-sub">Latest AI Copilot and Voice executions across tenants.</p>
                            </div>
                        </div>
                        {usageLogs.length > 0 ? (
                            <div className="sm-ai-table-wrap">
                                <table className="sm-ai-table">
                                    <thead>
                                        <tr>
                                            <th>Feature</th>
                                            <th>Model</th>
                                            <th>Tokens</th>
                                            <th>Latency</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {usageLogs.slice(0, 6).map((u) => (
                                            <tr key={u.id}>
                                                <td className="fw-semibold">{u.feature_key}</td>
                                                <td className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                    {u.provider} / {u.model}
                                                </td>
                                                <td>{(u.tokens_in || 0)} / {(u.tokens_out || 0)}</td>
                                                <td>{u.duration_ms || 0} ms</td>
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
                                <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faBolt} /></div>
                                <div className="sm-ai-empty-title">No Recent Requests</div>
                                <p className="sm-ai-empty-sub">Live Copilot and Voice requests will appear here automatically.</p>
                            </div>
                        )}
                    </div>
                </Col>

                <Col lg={5}>
                    <div className="sm-ai-card h-100">
                        <div className="sm-ai-card-head">
                            <div>
                                <h5 className="sm-ai-card-title">
                                    <FontAwesomeIcon icon={faShieldHalved} style={{ color: "var(--sm-ai-orange)" }} />
                                    Recent Errors
                                </h5>
                                <p className="sm-ai-card-sub">Sanitized provider and runtime error logs.</p>
                            </div>
                            <button
                                type="button"
                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                onClick={() => onNavigateTab("logs")}
                            >
                                Open Logs
                            </button>
                        </div>
                        {errorLogs.length > 0 ? (
                            <div className="d-flex flex-column gap-2">
                                {errorLogs.slice(0, 5).map((err) => (
                                    <div key={err.id} className="sm-ai-provider-row">
                                        <div style={{ minWidth: 0 }}>
                                            <div className="d-flex align-items-center gap-2">
                                                <span className="sm-ai-badge sm-ai-badge--danger">
                                                    <FontAwesomeIcon icon={faExclamationTriangle} />
                                                    {err.error_code || "error"}
                                                </span>
                                                <span className="fw-semibold fs-8">{err.provider}</span>
                                            </div>
                                            <div className="fs-8 mt-1 text-truncate" style={{ color: "var(--sm-ai-text-muted)" }}>
                                                {err.message}
                                            </div>
                                        </div>
                                        <span className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                            {err.created_at ? String(err.created_at).slice(0, 16).replace("T", " ") : ""}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="sm-ai-empty">
                                <div className="sm-ai-empty-icon" style={{ color: "var(--sm-ai-success)", borderColor: "#A7F3D0", background: "#ECFDF5" }}>
                                    <FontAwesomeIcon icon={faCheckCircle} />
                                </div>
                                <div className="sm-ai-empty-title">All Systems Clear</div>
                                <p className="sm-ai-empty-sub">No AI provider or runtime errors have been recorded.</p>
                            </div>
                        )}
                    </div>
                </Col>
            </Row>
        </div>
    );
};

export default AiDashboardTab;
