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

const ApprovalRequestDetailModal = ({
    request,
    show,
    onHide,
    isOwn = false,
    canDecide = false,
    onRequestApprove,
    onRequestReject,
}) => {
    if (!request) return null;

    const statusMeta = getApprovalStatusMeta(request.status);
    const isPending = request.status === "pending";

    return (
        <Modal show={show} onHide={onHide} size="lg" centered>
            <Modal.Header closeButton>
                <Modal.Title className="fs-4 d-flex align-items-center flex-wrap gap-2">
                    <span>Approval Request #{request.id}</span>
                    <span className={`sm-lg-pill ${statusMeta.pillClass}`}>
                        {statusMeta.label}
                    </span>
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {isOwn && isPending && (
                    <Alert variant="warning" className="small mb-3">
                        <strong>Maker-Checker Control:</strong> You submitted this request.
                        Self-approval and self-rejection are prohibited. Another authorized
                        supervisor must review this request.
                    </Alert>
                )}

                {!canDecide && isPending && (
                    <Alert variant="info" className="small mb-3">
                        <strong>Read-Only View:</strong> You can inspect approval details,
                        but <code>approve_sensitive_operations</code> permission is required
                        to approve or reject requests.
                    </Alert>
                )}

                <div className="sm-lg-detail-grid mb-3">
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Target Entity</div>
                        <div className="sm-lg-detail-item__value">
                            {formatEntityLabel(request.entity_type)} #{request.entity_id}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Entity Reference</div>
                        <div className="sm-lg-detail-item__value">
                            {request.entity_reference || `#${request.entity_id}`}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Requested Operation</div>
                        <div className="sm-lg-detail-item__value">
                            <span className={`sm-lg-pill ${getActionPillClass(request.action)}`}>
                                {formatActionLabel(request.action)}
                            </span>
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Store</div>
                        <div className="sm-lg-detail-item__value">
                            {request.store?.name || (request.store_id ? `Store #${request.store_id}` : "Tenant-Wide / Unscoped")}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Requester</div>
                        <div className="sm-lg-detail-item__value">
                            {formatUserDisplay(request.requester, request.requested_by)}
                            {request.requester?.email && (
                                <div className="small text-muted fw-normal">
                                    {request.requester.email}
                                </div>
                            )}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Requester Role</div>
                        <div className="sm-lg-detail-item__value">
                            {formatRoleLabel(request.requested_role)}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Requested Date</div>
                        <div className="sm-lg-detail-item__value">
                            {formatTimestamp(request.created_at)}
                        </div>
                    </div>
                    <div className="sm-lg-detail-item">
                        <div className="sm-lg-detail-item__label">Expires At</div>
                        <div className="sm-lg-detail-item__value">
                            {formatTimestamp(request.expires_at)}
                        </div>
                    </div>
                </div>

                <div className="sm-lg-detail-item mb-3">
                    <div className="sm-lg-detail-item__label">Justification / Reason</div>
                    <div className="sm-lg-detail-item__value fw-normal">
                        {request.reason || "—"}
                    </div>
                </div>

                {(request.reviewed_by || request.reviewed_at || request.review_note) && (
                    <div className="sm-lg-detail-grid mb-3">
                        <div className="sm-lg-detail-item">
                            <div className="sm-lg-detail-item__label">Reviewed By</div>
                            <div className="sm-lg-detail-item__value">
                                {formatUserDisplay(request.reviewer, request.reviewed_by)}
                            </div>
                        </div>
                        <div className="sm-lg-detail-item">
                            <div className="sm-lg-detail-item__label">Reviewer Role</div>
                            <div className="sm-lg-detail-item__value">
                                {formatRoleLabel(request.reviewed_role)}
                            </div>
                        </div>
                        <div className="sm-lg-detail-item">
                            <div className="sm-lg-detail-item__label">Reviewed At</div>
                            <div className="sm-lg-detail-item__value">
                                {formatTimestamp(request.reviewed_at)}
                            </div>
                        </div>
                        <div className="sm-lg-detail-item">
                            <div className="sm-lg-detail-item__label">Review Note</div>
                            <div className="sm-lg-detail-item__value fw-normal">
                                {request.review_note || "—"}
                            </div>
                        </div>
                    </div>
                )}

                <LifecycleJsonViewer
                    title="Request Payload & Parameters"
                    data={request.payload_json || {}}
                    defaultExpanded={true}
                    emptyText="No additional request payload parameters."
                />
            </Modal.Body>
            <Modal.Footer className="d-flex justify-content-between flex-wrap gap-2">
                <Button variant="secondary" onClick={onHide}>
                    Close
                </Button>
                {isPending && canDecide && (
                    <div className="d-flex gap-2">
                        <Button
                            variant="outline-danger"
                            disabled={isOwn}
                            title={
                                isOwn
                                    ? "Requesters cannot reject their own approval request"
                                    : "Reject this request"
                            }
                            onClick={() => onRequestReject?.(request)}
                        >
                            Reject Request
                        </Button>
                        <Button
                            className="sm-lg-btn-orange"
                            disabled={isOwn}
                            title={
                                isOwn
                                    ? "Requesters cannot approve their own approval request"
                                    : "Approve and execute request"
                            }
                            onClick={() => onRequestApprove?.(request)}
                        >
                            Approve & Execute
                        </Button>
                    </div>
                )}
            </Modal.Footer>
        </Modal>
    );
};

export default ApprovalRequestDetailModal;
