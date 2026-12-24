import React, { useCallback, useEffect, useState } from "react";
import { Card, Nav, Tab, Table, Button, Badge, Modal, Form, Alert, Spinner } from "react-bootstrap-v5";
import { useDispatch, useSelector } from "react-redux";
import MasterLayout from "../../components/MasterLayout";
import TabTitle from "../tab-title/TabTitle";
import { toastType } from "../../constants";
import { addToast } from "../../store/action/toastAction";
import {
    fetchLifecycleApprovals,
    approveLifecycleRequest,
    rejectLifecycleRequest,
    fetchLifecycleAuditLogs,
} from "./lifecycleApi";

const LifecycleAuditViewer = () => {
    const dispatch = useDispatch();
    const loginUser = useSelector((state) => state.loginUser);
    const [activeTab, setActiveTab] = useState("approvals");
    const [approvals, setApprovals] = useState([]);
    const [auditLogs, setAuditLogs] = useState([]);
    const [loadingApprovals, setLoadingApprovals] = useState(false);
    const [loadingLogs, setLoadingLogs] = useState(false);
    const [approvalStatusFilter, setApprovalStatusFilter] = useState("pending");
    const [entityFilter, setEntityFilter] = useState("");
    const [actionFilter, setActionFilter] = useState("");

    const [reviewModal, setReviewModal] = useState(null); // { request, mode: 'approve'|'reject' }
    const [reviewNotes, setReviewNotes] = useState("");
    const [reviewing, setReviewing] = useState(false);
    const [reviewError, setReviewError] = useState(null);
    const [selectedLog, setSelectedLog] = useState(null);

    const loadApprovals = useCallback(async () => {
        setLoadingApprovals(true);
        try {
            const res = await fetchLifecycleApprovals({
                status: approvalStatusFilter || undefined,
            });
            setApprovals(res?.data?.data || res?.data || []);
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to load approval requests.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setLoadingApprovals(false);
        }
    }, [approvalStatusFilter, dispatch]);

    const loadAuditLogs = useCallback(async () => {
        setLoadingLogs(true);
        try {
            const res = await fetchLifecycleAuditLogs({
                entity_type: entityFilter || undefined,
                action: actionFilter || undefined,
            });
            setAuditLogs(res?.data?.data || res?.data || []);
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to load lifecycle audit logs.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setLoadingLogs(false);
        }
    }, [entityFilter, actionFilter, dispatch]);

    useEffect(() => {
        loadApprovals();
    }, [loadApprovals]);

    useEffect(() => {
        if (activeTab === "audit") {
            loadAuditLogs();
        }
    }, [activeTab, loadAuditLogs]);

    const submitReview = async (e) => {
        e.preventDefault();
        if (!reviewModal?.request || reviewing) return;
        setReviewing(true);
        setReviewError(null);
        try {
            const { request, mode } = reviewModal;
            const res =
                mode === "approve"
                    ? await approveLifecycleRequest(request.id, { note: reviewNotes })
                    : await rejectLifecycleRequest(request.id, { note: reviewNotes });

            dispatch(
                addToast({
                    text: res?.message || `Request ${mode}d successfully.`,
                })
            );
            setReviewModal(null);
            setReviewNotes("");
            loadApprovals();
        } catch (err) {
            setReviewError(
                err?.response?.data?.message ||
                    err?.message ||
                    "Failed to process approval decision."
            );
        } finally {
            setReviewing(false);
        }
    };

    const currentUserId = loginUser?.id;

    return (
        <MasterLayout>
            <TabTitle title="Data Lifecycle Governance & Audit" />
            <div className="container-fluid py-3">
                <div className="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                    <div>
                        <h3 className="mb-1 fw-bold">Data Lifecycle Governance</h3>
                        <p className="text-muted mb-0 small">
                            Review Maker-Checker reversal approvals and inspect immutable financial & inventory audit logs.
                        </p>
                    </div>
                </div>

                <Card className="shadow-sm border-0">
                    <Card.Body>
                        <Tab.Container activeKey={activeTab} onSelect={(k) => setActiveTab(k || "approvals")}>
                            <Nav variant="tabs" className="mb-3">
                                <Nav.Item>
                                    <Nav.Link eventKey="approvals">
                                        Approval Requests
                                    </Nav.Link>
                                </Nav.Item>
                                <Nav.Item>
                                    <Nav.Link eventKey="audit">
                                        Immutable Audit Trail
                                    </Nav.Link>
                                </Nav.Item>
                            </Nav>

                            <Tab.Content>
                                <Tab.Pane eventKey="approvals">
                                    <div className="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                        <Form.Select
                                            style={{ maxWidth: 220 }}
                                            value={approvalStatusFilter}
                                            onChange={(e) => setApprovalStatusFilter(e.target.value)}
                                        >
                                            <option value="pending">Pending</option>
                                            <option value="approved">Approved</option>
                                            <option value="rejected">Rejected</option>
                                            <option value="">All Statuses</option>
                                        </Form.Select>
                                        <Button variant="outline-primary" size="sm" onClick={loadApprovals}>
                                            Refresh Queue
                                        </Button>
                                    </div>

                                    {loadingApprovals ? (
                                        <div className="text-center py-4">
                                            <Spinner animation="border" />
                                        </div>
                                    ) : approvals.length === 0 ? (
                                        <div className="text-center py-4 text-muted">
                                            No approval requests found for the selected filter.
                                        </div>
                                    ) : (
                                        <div className="table-responsive">
                                            <Table hover className="align-middle small">
                                                <thead>
                                                    <tr>
                                                        <th>ID</th>
                                                        <th>Entity</th>
                                                        <th>Action</th>
                                                        <th>Reason</th>
                                                        <th>Status</th>
                                                        <th>Requested At</th>
                                                        <th className="text-end">Decision</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {approvals.map((req) => {
                                                        const isOwn =
                                                            currentUserId &&
                                                            Number(req.requested_by) === Number(currentUserId);
                                                        return (
                                                            <tr key={req.id}>
                                                                <td>#{req.id}</td>
                                                                <td>
                                                                    <span className="fw-semibold">{req.entity_type}</span> #{req.entity_id}
                                                                </td>
                                                                <td>
                                                                    <Badge bg="warning" text="dark">
                                                                        {req.action}
                                                                    </Badge>
                                                                </td>
                                                                <td>{req.reason}</td>
                                                                <td>
                                                                    <Badge
                                                                        bg={
                                                                            req.status === "approved"
                                                                                ? "success"
                                                                                : req.status === "rejected"
                                                                                ? "danger"
                                                                                : "info"
                                                                        }
                                                                    >
                                                                        {req.status}
                                                                    </Badge>
                                                                </td>
                                                                <td>{req.created_at}</td>
                                                                <td className="text-end">
                                                                    {req.status === "pending" && (
                                                                        <div className="d-inline-flex gap-1">
                                                                            <Button
                                                                                size="sm"
                                                                                variant="success"
                                                                                disabled={isOwn}
                                                                                title={
                                                                                    isOwn
                                                                                        ? "Requesters cannot approve their own request"
                                                                                        : "Approve request"
                                                                                }
                                                                                onClick={() => {
                                                                                    setReviewModal({ request: req, mode: "approve" });
                                                                                    setReviewError(null);
                                                                                    setReviewNotes("");
                                                                                }}
                                                                            >
                                                                                Approve
                                                                            </Button>
                                                                            <Button
                                                                                size="sm"
                                                                                variant="outline-danger"
                                                                                onClick={() => {
                                                                                    setReviewModal({ request: req, mode: "reject" });
                                                                                    setReviewError(null);
                                                                                    setReviewNotes("");
                                                                                }}
                                                                            >
                                                                                Reject
                                                                            </Button>
                                                                        </div>
                                                                    )}
                                                                </td>
                                                            </tr>
                                                        );
                                                    })}
                                                </tbody>
                                            </Table>
                                        </div>
                                    )}
                                </Tab.Pane>

                                <Tab.Pane eventKey="audit">
                                    <div className="d-flex gap-2 mb-3 flex-wrap">
                                        <Form.Control
                                            style={{ maxWidth: 200 }}
                                            placeholder="Filter entity (e.g. sale, product)"
                                            value={entityFilter}
                                            onChange={(e) => setEntityFilter(e.target.value)}
                                        />
                                        <Form.Select
                                            style={{ maxWidth: 200 }}
                                            value={actionFilter}
                                            onChange={(e) => setActionFilter(e.target.value)}
                                        >
                                            <option value="">All Actions</option>
                                            <option value="hard_delete">Hard Delete</option>
                                            <option value="archive">Archive</option>
                                            <option value="restore">Restore</option>
                                            <option value="void">Void</option>
                                            <option value="reverse">Reverse</option>
                                            <option value="correct">Correct</option>
                                        </Form.Select>
                                        <Button variant="outline-primary" size="sm" onClick={loadAuditLogs}>
                                            Apply
                                        </Button>
                                    </div>

                                    {loadingLogs ? (
                                        <div className="text-center py-4">
                                            <Spinner animation="border" />
                                        </div>
                                    ) : auditLogs.length === 0 ? (
                                        <div className="text-center py-4 text-muted">
                                            No lifecycle audit entries found.
                                        </div>
                                    ) : (
                                        <div className="table-responsive">
                                            <Table hover className="align-middle small">
                                                <thead>
                                                    <tr>
                                                        <th>Timestamp</th>
                                                        <th>Entity</th>
                                                        <th>Action</th>
                                                        <th>Reason</th>
                                                        <th>Actor ID</th>
                                                        <th className="text-end">Snapshots</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {auditLogs.map((log) => (
                                                        <tr key={log.id}>
                                                            <td>{log.created_at}</td>
                                                            <td>
                                                                <strong>{log.entity_type}</strong> #{log.entity_id}
                                                            </td>
                                                            <td>
                                                                <Badge bg="secondary">{log.action}</Badge>
                                                            </td>
                                                            <td>{log.reason || "—"}</td>
                                                            <td>#{log.actor_user_id}</td>
                                                            <td className="text-end">
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline-secondary"
                                                                    onClick={() => setSelectedLog(log)}
                                                                >
                                                                    Inspect
                                                                </Button>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </Table>
                                        </div>
                                    )}
                                </Tab.Pane>
                            </Tab.Content>
                        </Tab.Container>
                    </Card.Body>
                </Card>
            </div>

            <Modal show={Boolean(reviewModal)} onHide={() => !reviewing && setReviewModal(null)} centered>
                <Modal.Header closeButton={!reviewing}>
                    <Modal.Title className="fs-4">
                        {reviewModal?.mode === "approve" ? "Approve Sensitive Operation" : "Reject Sensitive Operation"}
                    </Modal.Title>
                </Modal.Header>
                <Form onSubmit={submitReview}>
                    <Modal.Body>
                        {reviewError && <Alert variant="danger">{reviewError}</Alert>}
                        <Form.Group>
                            <Form.Label>Reviewer Notes {reviewModal?.mode === "reject" ? "*" : "(optional)"}</Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={3}
                                value={reviewNotes}
                                onChange={(e) => setReviewNotes(e.target.value)}
                                required={reviewModal?.mode === "reject"}
                                disabled={reviewing}
                            />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setReviewModal(null)} disabled={reviewing}>
                            Cancel
                        </Button>
                        <Button
                            variant={reviewModal?.mode === "approve" ? "success" : "danger"}
                            type="submit"
                            disabled={reviewing}
                        >
                            {reviewing ? "Submitting..." : reviewModal?.mode === "approve" ? "Confirm Approval" : "Confirm Rejection"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <Modal show={Boolean(selectedLog)} onHide={() => setSelectedLog(null)} size="lg" centered>
                <Modal.Header closeButton>
                    <Modal.Title className="fs-5">
                        Audit Record #{selectedLog?.id} ({selectedLog?.entity_type} #{selectedLog?.entity_id})
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {selectedLog && (
                        <div className="mb-3 small text-muted d-flex flex-wrap gap-3">
                            {selectedLog.actor_name && (
                                <span>
                                    <strong>Actor:</strong> {selectedLog.actor_name}
                                    {selectedLog.actor_role ? ` (${selectedLog.actor_role})` : ""}
                                </span>
                            )}
                            {selectedLog.correlation_id && (
                                <span>
                                    <strong>Correlation ID:</strong> {selectedLog.correlation_id}
                                </span>
                            )}
                        </div>
                    )}
                    <div className="row g-3 small">
                        <div className="col-md-6">
                            <div className="fw-bold mb-1">Before Snapshot</div>
                            <pre className="bg-light p-2 rounded" style={{ maxHeight: 280, overflow: "auto" }}>
                                {JSON.stringify(selectedLog?.before_values ?? selectedLog?.before_snapshot ?? {}, null, 2)}
                            </pre>
                        </div>
                        <div className="col-md-6">
                            <div className="fw-bold mb-1">After Snapshot</div>
                            <pre className="bg-light p-2 rounded" style={{ maxHeight: 280, overflow: "auto" }}>
                                {JSON.stringify(selectedLog?.after_values ?? selectedLog?.after_snapshot ?? {}, null, 2)}
                            </pre>
                        </div>
                    </div>
                    {selectedLog?.related_transaction_ids && (
                        <div className="mt-3 small">
                            <div className="fw-bold mb-1">Related Transaction IDs</div>
                            <pre className="bg-light p-2 rounded mb-0" style={{ maxHeight: 160, overflow: "auto" }}>
                                {JSON.stringify(selectedLog.related_transaction_ids, null, 2)}
                            </pre>
                        </div>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setSelectedLog(null)}>
                        Close
                    </Button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

export default LifecycleAuditViewer;
