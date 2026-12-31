import React, { useMemo, useState } from "react";
import { Col, Modal, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faCheckCircle,
    faClipboardList,
    faEye,
    faSearch,
    faShieldHalved,
} from "@fortawesome/free-solid-svg-icons";
import AiSelect from "../../../AI/AiSelect";

const redactText = (text) =>
    String(text || "").replace(/(sk-[a-zA-Z0-9_-]{8,}|AIza[a-zA-Z0-9_-]{12,}|Bearer\s+[a-zA-Z0-9._-]+)/gi, "[REDACTED]");

const formatTimestamp = (ts) => (ts ? String(ts).slice(0, 19).replace("T", " ") : "—");

const AiLogsTab = ({ errorLogs = [], auditLogs = [] }) => {
    const [searchQuery, setSearchQuery] = useState("");
    const [providerFilter, setProviderFilter] = useState("");
    const [selectedDetail, setSelectedDetail] = useState(null);

    const providerOptions = useMemo(() => {
        const names = Array.from(new Set(errorLogs.map((e) => e.provider).filter(Boolean)));
        return [{ value: "", label: "All Providers" }, ...names.map((n) => ({ value: n, label: n }))];
    }, [errorLogs]);

    const filteredErrors = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return errorLogs.filter((e) => {
            if (providerFilter && e.provider !== providerFilter) return false;
            if (!q) return true;
            return (
                String(e.provider || "").toLowerCase().includes(q) ||
                String(e.error_code || "").toLowerCase().includes(q) ||
                String(e.message || "").toLowerCase().includes(q)
            );
        });
    }, [errorLogs, providerFilter, searchQuery]);

    const filteredAudits = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return auditLogs;
        return auditLogs.filter((a) =>
            String(a.action || "").toLowerCase().includes(q) ||
            String(a.target_type || "").toLowerCase().includes(q) ||
            String(a.target_id || "").toLowerCase().includes(q)
        );
    }, [auditLogs, searchQuery]);

    return (
        <div className="d-flex flex-column gap-3">
            <div className="sm-ai-card">
                <div className="sm-ai-card-head">
                    <div>
                        <h5 className="sm-ai-card-title">
                            <FontAwesomeIcon icon={faShieldHalved} style={{ color: "var(--sm-ai-orange)" }} />
                            Sanitized Error Logs
                        </h5>
                        <p className="sm-ai-card-sub">
                            Provider errors and timeouts with API keys and sensitive tokens stripped.
                        </p>
                    </div>
                </div>

                <Row className="g-2 mb-3">
                    <Col md={6}>
                        <div className="position-relative">
                            <FontAwesomeIcon
                                icon={faSearch}
                                style={{
                                    position: "absolute",
                                    left: "12px",
                                    top: "50%",
                                    transform: "translateY(-50%)",
                                    color: "var(--sm-ai-text-muted)",
                                    fontSize: "0.8rem",
                                }}
                            />
                            <input
                                type="search"
                                className="sm-ai-input sm-ai-input--sm"
                                style={{ paddingLeft: "34px" }}
                                placeholder="Filter error code, provider, or audit action..."
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                            />
                        </div>
                    </Col>
                    <Col md={3}>
                        <AiSelect
                            size="sm"
                            value={providerFilter}
                            options={providerOptions}
                            ariaLabel="Filter error logs by provider"
                            onChange={setProviderFilter}
                        />
                    </Col>
                </Row>

                {filteredErrors.length > 0 ? (
                    <div className="sm-ai-table-wrap">
                        <table className="sm-ai-table">
                            <thead>
                                <tr>
                                    <th>Timestamp</th>
                                    <th>Provider</th>
                                    <th>Severity / Code</th>
                                    <th>Message</th>
                                    <th style={{ textAlign: "right" }}>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                {filteredErrors.map((e) => (
                                    <tr key={e.id}>
                                        <td className="fs-8" style={{ color: "var(--sm-ai-text-muted)", whiteSpace: "nowrap" }}>
                                            {formatTimestamp(e.created_at)}
                                        </td>
                                        <td className="fw-semibold">{e.provider || "—"}</td>
                                        <td>
                                            <span className="sm-ai-badge sm-ai-badge--danger">
                                                {e.error_code || "error"}
                                            </span>
                                        </td>
                                        <td className="fs-8" style={{ maxWidth: "420px" }}>
                                            <div className="text-truncate">{redactText(e.message)}</div>
                                        </td>
                                        <td style={{ textAlign: "right" }}>
                                            <button
                                                type="button"
                                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                                onClick={() => setSelectedDetail({ type: "Error Log", record: e })}
                                            >
                                                <FontAwesomeIcon icon={faEye} /> Inspect
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="sm-ai-empty">
                        <div className="sm-ai-empty-icon" style={{ color: "var(--sm-ai-success)", borderColor: "#A7F3D0", background: "#ECFDF5" }}>
                            <FontAwesomeIcon icon={faCheckCircle} />
                        </div>
                        <div className="sm-ai-empty-title">No AI Error Logs Found</div>
                        <p className="sm-ai-empty-sub">Provider calls and runtime pipelines have not produced matching error entries.</p>
                    </div>
                )}
            </div>

            <div className="sm-ai-card">
                <div className="sm-ai-card-head">
                    <div>
                        <h5 className="sm-ai-card-title">
                            <FontAwesomeIcon icon={faClipboardList} style={{ color: "var(--sm-ai-orange)" }} />
                            Admin Audit Trail ({filteredAudits.length})
                        </h5>
                        <p className="sm-ai-card-sub">
                            Recorded changes to AI providers, rotated keys, routing rules, and global defaults.
                        </p>
                    </div>
                </div>

                {filteredAudits.length > 0 ? (
                    <div className="sm-ai-table-wrap">
                        <table className="sm-ai-table">
                            <thead>
                                <tr>
                                    <th>Timestamp</th>
                                    <th>Action</th>
                                    <th>Target</th>
                                    <th>Actor ID</th>
                                    <th style={{ textAlign: "right" }}>Inspect</th>
                                </tr>
                            </thead>
                            <tbody>
                                {filteredAudits.map((a) => (
                                    <tr key={a.id}>
                                        <td className="fs-8" style={{ color: "var(--sm-ai-text-muted)", whiteSpace: "nowrap" }}>
                                            {formatTimestamp(a.created_at)}
                                        </td>
                                        <td><span className="sm-ai-badge sm-ai-badge--navy">{a.action}</span></td>
                                        <td className="fs-8">
                                            {a.target_type || "—"} {a.target_id ? `(#${a.target_id})` : ""}
                                        </td>
                                        <td className="fs-8" style={{ color: "var(--sm-ai-text-muted)" }}>
                                            {a.actor_user_id || a.user_id || "System"}
                                        </td>
                                        <td style={{ textAlign: "right" }}>
                                            <button
                                                type="button"
                                                className="sm-ai-btn sm-ai-btn--outline sm-ai-btn--sm"
                                                onClick={() => setSelectedDetail({ type: "Audit Event", record: a })}
                                            >
                                                <FontAwesomeIcon icon={faEye} /> View
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="sm-ai-empty">
                        <div className="sm-ai-empty-icon"><FontAwesomeIcon icon={faClipboardList} /></div>
                        <div className="sm-ai-empty-title">No Admin Audit Events Yet</div>
                        <p className="sm-ai-empty-sub">Provider, routing, and key rotation events will appear here.</p>
                    </div>
                )}
            </div>

            <Modal show={Boolean(selectedDetail)} onHide={() => setSelectedDetail(null)} centered className="sm-ai-modal">
                <Modal.Header closeButton>
                    <Modal.Title>{selectedDetail?.type} Details (Sanitized)</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <pre
                        className="p-3 rounded-3 mb-0"
                        style={{
                            background: "#F8FAFC",
                            border: "1px solid var(--sm-ai-border)",
                            fontSize: "0.78rem",
                            maxHeight: "340px",
                            overflow: "auto",
                            color: "var(--sm-ai-navy)",
                        }}
                    >
                        {selectedDetail ? redactText(JSON.stringify(selectedDetail.record, null, 2)) : ""}
                    </pre>
                </Modal.Body>
                <Modal.Footer>
                    <button type="button" className="sm-ai-btn sm-ai-btn--outline" onClick={() => setSelectedDetail(null)}>
                        Close
                    </button>
                </Modal.Footer>
            </Modal>
        </div>
    );
};

export default AiLogsTab;
