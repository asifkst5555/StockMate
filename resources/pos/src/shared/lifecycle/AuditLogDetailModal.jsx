import React from "react";
import { Alert, Button, Modal } from "react-bootstrap-v5";
import LifecycleJsonViewer from "./LifecycleJsonViewer";
import {
    formatActionLabel,
    formatEntityLabel,
    formatRoleLabel,
    formatTimestamp,
    formatUserDisplay,
    getActionPillClass,
    getApprovalStatusMeta,
} from "./lifecycleGovernanceHelpers";

const AuditLogDetailModal = ({ log, show, onHide }) => {
    if (!log) return null;

    const approval = log.approval_request || null;
    const beforeData = log.before_values ?? log.before_snapshot ?? {};
    const afterData = log.after_values ?? log.after_snapshot ?? {};
    const relatedIds = log.related_transaction_ids ?? null;

    return (
        <Modal show={show} onHide={onHide} size="lg" centered>
            <Modal.Header closeButton>
                <Modal.Title className="fs-4 d-flex align-items-center flex-wrap gap-2">
                    <span>Audit Entry #{log.id}</span>
                    <span className={`sm-lg-pill ${getActionPillClass(log.action)}`}>
                        {formatActionLabel(log.action)}
                    </span>
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                <Alert variant="light" className="border small text-muted mb-3">
                    Immutable Governance Record: Audit entries are append-only, sensitive fields
                    are automatically redacted, and records cannot be edited or deleted.
                </Alert>

                <h6 className="fw-bold text-uppercase small text-muted mb-2">
                    Event Information
                </h6>
                <div className="sm-lg-detail-grid mb-3">
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Entity</div>
                        <div className="sm-lg-detail-item__value">
                            {formatEntityLabel(log.entity_type)} #{log.entity_id}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Entity Reference</div>
                        <div className="sm-lg-detail-item__value">
                            {log.entity_reference || `#${log.entity_id}`}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Timestamp</div>
                        <div className="sm-lg-detail-item__value">
                            {formatTimestamp(log.created_at)}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Store</div>
                        <div className="sm-lg-detail-item__value">
                            {log.store?.name || (log.store_id ? `Store #${log.store_id}` : "Tenant-Wide / Unscoped")}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Correlation ID</div>
                        <div className="sm-lg-detail-item__value font-monospace small">
                            {log.correlation_id || "—"}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Source IP</div>
                        <div className="sm-lg-detail-item__value font-monospace small">
                            {log.ip_address || "—"}
                        </div>
                    </div>
                </div>

                <h6 className="fw-bold text-uppercase small text-muted mb-2">
                    Actor & Approval Information
                </h6>
                <div className="sm-lg-detail-grid mb-3">
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Actor</div>
                        <div className="sm-lg-detail-item__value">
                            {log.actor_name || formatUserDisplay(log.actor, log.actor_user_id)}
                            {log.actor_user_id ? ` (#${log.actor_user_id})` : ""}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Actor Role</div>
                        <div className="sm-lg-detail-item__value">
                            {formatRoleLabel(log.actor_role)}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Approval Request</div>
                        <div className="sm-lg-detail-item__value">
                            {log.approval_request_id ? (
                                <span className="d-inline-flex align-items-center gap-2">
                                    <span>#{log.approval_request_id}</span>
                                    {approval?.status && (
                                        <span
                                            className={`sm-lg-pill ${getApprovalStatusMeta(approval.status).pillClass}`}
                                        >
                                            {getApprovalStatusMeta(approval.status).label}
                                        </span>
                                    )}
                                </span>
                            ) : (
                                "Direct Action (No Queue)"
                            )}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Approved / Reviewed By</div>
                        <div className="sm-lg-detail-item__value">
                            {log.approved_by_user_id || log.approver
                                ? `${formatUserDisplay(log.approver, log.approved_by_user_id)} (${formatRoleLabel(log.approved_by_role)})`
                                : "—"}
                        </div>
                    </div>
                </div>

                {approval?.review_note && (
                    <div className="sm-lg-detail-item mb-3">
                        <div className="sm-lg-detail-item__label">Reviewer Note</div>
                        <div className="sm-lg-detail-item__value fw-normal">
                            {approval.review_note}
                        </div>
                    </div>
                )}

                {log.reason && (
                    <div className="sm-lg-detail-item mb-3">
                        <div className="sm-lg-detail-item__label">Audit Reason</div>
                        <div className="sm-lg-detail-item__value fw-normal">
                            {log.reason}
                        </div>
                    </div>
                )}

                <div className="row g-3">
                    <div className="col-md-6">
                        <LifecycleJsonViewer
                            title="Before Snapshot"
                            data={beforeData}
                            defaultExpanded={true}
                            emptyText="No pre-change snapshot recorded."
                        />
                    </div>
                    <div className="col-md-6">
                        <LifecycleJsonViewer
                            title="After Snapshot"
                            data={afterData}
                            defaultExpanded={true}
                            emptyText="No post-change snapshot recorded."
                        />
                    </div>
                </div>

                {relatedIds && (
                    <div className="mt-3">
                        <LifecycleJsonViewer
                            title="Related Transaction IDs"
                            data={relatedIds}
                            defaultExpanded={false}
                        />
                    </div>
                )}
            </Modal.Body>
            <Modal.Footer>
                <Button variant="secondary" onClick={onHide}>
                    Close
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default AuditLogDetailModal;
