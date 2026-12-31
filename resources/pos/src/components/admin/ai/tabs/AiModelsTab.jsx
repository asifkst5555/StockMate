import React from "react";
import { Form } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCube, faEdit, faPlus, faStar, faTrash } from "@fortawesome/free-solid-svg-icons";

const DEPRECATED_MODEL_KEYS = new Set([
    "gemini-2.5-flash",
    "gemini-2.0-flash",
    "gemini-1.5-flash",
    "gemini-1.5-pro",
]);

const AiModelsTab = ({
    models = [],
    onAddModel,
    onEditModel,
    onToggleModel,
    onRequestDeleteModel,
}) => (
    <div className="sm-ai-card">
        <div className="sm-ai-card-head">
            <div>
                <h5 className="sm-ai-card-title">
                    <FontAwesomeIcon icon={faCube} style={{ color: "var(--sm-ai-orange)" }} />
                    Model Registry & Configurable Pricing
                </h5>
                <p className="sm-ai-card-sub">
                    Manage supported chat, streaming, tool-calling, and voice models along with per-1M token cost rates.
                </p>
            </div>
            <button type="button" className="sm-ai-btn sm-ai-btn--primary" onClick={onAddModel}>
                <FontAwesomeIcon icon={faPlus} /> Add Model
            </button>
        </div>

        {models.length > 0 ? (
            <div className="sm-ai-table-wrap">
                <table className="sm-ai-table">
                    <thead>
                        <tr>
                            <th>Provider</th>
                            <th>Model</th>
                            <th>Capabilities</th>
                            <th>Limits</th>
                            <th>Input $/1M</th>
                            <th>Output $/1M</th>
                            <th>Active</th>
                            <th style={{ textAlign: "right" }}>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {models.map((m) => (
                            <tr key={m.id}>
                                <td>
                                    <span className="sm-ai-badge sm-ai-badge--navy">
                                        {m.provider?.name || "—"}
                                    </span>
                                </td>
                                <td>
                                    <div className="d-flex align-items-center gap-2">
                                        <span className="fw-semibold" style={{ color: "var(--sm-ai-navy)" }}>
                                            {m.display_name || m.model_key}
                                        </span>
                                        {m.is_default && (
                                            <span className="sm-ai-badge sm-ai-badge--orange">
                                                <FontAwesomeIcon icon={faStar} /> Default
                                            </span>
                                        )}
                                        {DEPRECATED_MODEL_KEYS.has(m.model_key) && (
                                            <span className="sm-ai-badge sm-ai-badge--danger">
                                                Deprecated
                                            </span>
                                        )}
                                    </div>
                                    <div className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                        {m.model_key}
                                    </div>
                                </td>
                                <td>
                                    <div className="d-flex flex-wrap gap-1">
                                        {(m.capabilities || []).map((cap) => (
                                            <span key={cap} className="sm-ai-tool-chip">{cap}</span>
                                        ))}
                                    </div>
                                </td>
                                <td className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                    <div>Ctx: {Number(m.context_window || 0).toLocaleString()}</div>
                                    <div>Out: {Number(m.max_output_tokens || 0).toLocaleString()}</div>
                                </td>
                                <td className="fw-semibold">${Number(m.input_cost_per_1m || 0).toFixed(4)}</td>
                                <td className="fw-semibold">${Number(m.output_cost_per_1m || 0).toFixed(4)}</td>
                                <td>
                                    <Form.Check
                                        type="switch"
                                        aria-label={`Toggle ${m.model_key}`}
                                        checked={Boolean(m.is_active)}
                                        onChange={() => onToggleModel(m)}
                                    />
                                </td>
                                <td>
                                    <div className="d-flex justify-content-end gap-1">
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                            onClick={() => onEditModel(m)}
                                        >
                                            <FontAwesomeIcon icon={faEdit} /> Edit
                                        </button>
                                        <button
                                            type="button"
                                            className="sm-ai-btn sm-ai-btn--danger-outline sm-ai-btn--sm"
                                            onClick={() => onRequestDeleteModel(m)}
                                            aria-label={`Delete ${m.model_key}`}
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
                <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faCube} /></div>
                <div className="sm-ai-empty-title">No Models Registered</div>
                <p className="sm-ai-empty-sub">Add a model under an active provider to enable routing and pricing tracking.</p>
            </div>
        )}
    </div>
);

export default AiModelsTab;
