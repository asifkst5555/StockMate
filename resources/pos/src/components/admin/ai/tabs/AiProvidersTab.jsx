import React from "react";
import { Form } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faBolt,
    faEdit,
    faKey,
    faPlus,
    faServer,
    faStar,
    faTrash,
} from "@fortawesome/free-solid-svg-icons";

const AiProvidersTab = ({
    providers = [],
    testingId,
    onAddProvider,
    onEditProvider,
    onTestProvider,
    onOpenRotateKey,
    onToggleProvider,
    onSetDefaultProvider,
    onRequestDeleteProvider,
}) => (
    <div className="sm-ai-card">
        <div className="sm-ai-card-head">
            <div>
                <h5 className="sm-ai-card-title">
                    <FontAwesomeIcon icon={faServer} style={{ color: "var(--sm-ai-orange)" }} />
                    Providers & Encrypted API Keys
                </h5>
                <p className="sm-ai-card-sub">
                    Configure multi-provider credentials, test live connectivity, and designate the default provider. Keys remain masked.
                </p>
            </div>
            <button type="button" className="sm-ai-btn sm-ai-btn--primary" onClick={onAddProvider}>
                <FontAwesomeIcon icon={faPlus} /> Add Provider
            </button>
        </div>

        {providers.length > 0 ? (
            <div className="sm-ai-table-wrap">
                <table className="sm-ai-table">
                    <thead>
                        <tr>
                            <th>Provider</th>
                            <th>Driver</th>
                            <th>Endpoint</th>
                            <th>API Key</th>
                            <th>Health</th>
                            <th>Active</th>
                            <th style={{ textAlign: "right" }}>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {providers.map((p) => (
                            <tr key={p.id}>
                                <td>
                                    <div className="d-flex align-items-center gap-2">
                                        <span className="fw-semibold" style={{ color: "var(--sm-ai-navy)" }}>
                                            {p.name}
                                        </span>
                                        {p.is_default && (
                                            <span className="sm-ai-badge sm-ai-badge--orange">
                                                <FontAwesomeIcon icon={faStar} /> Default
                                            </span>
                                        )}
                                    </div>
                                    <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                        {(p.models || []).length} models · {p.timeout_seconds || 30}s timeout
                                    </div>
                                </td>
                                <td>
                                    <span className="sm-ai-badge sm-ai-badge--navy">{p.driver}</span>
                                </td>
                                <td>
                                    <span
                                        className="fs-8 d-inline-block text-truncate"
                                        style={{ maxWidth: "155px", color: "var(--sm-ai-text-muted)" }}
                                        title={p.base_url || ""}
                                    >
                                        {p.base_url || "—"}
                                    </span>
                                </td>
                                <td>
                                    {p.api_key_configured ? (
                                        <span className="sm-ai-badge sm-ai-badge--success">
                                            {p.api_key_masked || "Configured"}
                                        </span>
                                    ) : (
                                        <span className="sm-ai-badge sm-ai-badge--warning">Not Set</span>
                                    )}
                                </td>
                                <td>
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
                                </td>
                                <td>
                                    <Form.Check
                                        type="switch"
                                        aria-label={`Toggle ${p.name}`}
                                        checked={Boolean(p.is_active)}
                                        onChange={() => onToggleProvider(p)}
                                    />
                                </td>
                                <td>
                                    <div className="d-flex justify-content-end gap-1 flex-wrap">
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                            disabled={testingId === p.id}
                                            onClick={() => onTestProvider(p)}
                                            title="Test provider connection"
                                        >
                                            <FontAwesomeIcon icon={faBolt} />
                                            {testingId === p.id ? "Testing..." : "Test"}
                                        </button>
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                            onClick={() => onOpenRotateKey(p)}
                                            title="Rotate or clear API key"
                                        >
                                            <FontAwesomeIcon icon={faKey} /> Key
                                        </button>
                                        {!p.is_default && (
                                            <button
                                                type="button"
                                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                                onClick={() => onSetDefaultProvider(p)}
                                                title="Set as default provider"
                                            >
                                                <FontAwesomeIcon icon={faStar} /> Default
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                            onClick={() => onEditProvider(p)}
                                            title="Edit provider"
                                        >
                                            <FontAwesomeIcon icon={faEdit} /> Edit
                                        </button>
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--danger-outline sm-ai-btn--sm"
                                            onClick={() => onRequestDeleteProvider(p)}
                                            title="Delete provider"
                                            aria-label={`Delete ${p.name}`}
                                        >
                                            <FontAwesomeIcon icon={faTrash} />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        ) : (
            <div className="sm-ai-empty">
                <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faServer} /></div>
                <div className="sm-ai-empty-title">No Providers Configured</div>
                <p className="sm-ai-empty-sub">Click "Add Provider" to configure OpenAI, Gemini, Anthropic, or a compatible gateway.</p>
            </div>
        )}
    </div>
);

export default AiProvidersTab;
