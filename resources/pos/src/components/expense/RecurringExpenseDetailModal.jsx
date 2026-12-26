import React from "react";
import { Link } from "react-router-dom";
import { Alert, Button, Col, Modal, Row, Spinner, Table } from "react-bootstrap-v5";
import { formatFrequencySummary } from "../../shared/recurringExpenses/recurringExpenseApi";
import { currencySymbolHandling } from "../../shared/sharedMethod";

const RecurringExpenseDetailModal = ({
    show,
    onHide,
    loading,
    error,
    detail,
    allConfigData,
    currencySymbol = "",
    canEdit = false,
    actionBusy = false,
    onEdit,
    onPause,
    onResume,
    onCancel,
    onRetryOccurrence,
}) => {
    const schedule = detail?.schedule || null;
    const occurrences = Array.isArray(detail?.occurrences) ? detail.occurrences : [];

    return (
        <Modal show={show} onHide={onHide} size="xl" centered>
            <Modal.Header closeButton>
                <Modal.Title className="fw-bold">
                    {schedule ? schedule.title : "Recurring Expense Details"}
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {loading && (
                    <div className="text-center py-4">
                        <Spinner animation="border" style={{ color: "#f97316" }} />
                        <div className="text-muted small mt-2">Loading schedule details...</div>
                    </div>
                )}
                {error && !loading && (
                    <Alert variant="danger" className="mb-0">
                        {error}
                    </Alert>
                )}
                {!loading && !error && schedule && (
                    <>
                        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <div className="d-flex align-items-center gap-2">
                                <span className={`sm-re-badge sm-re-badge--${schedule.status}`}>
                                    {schedule.status}
                                </span>
                                <span className="text-muted small">
                                    {formatFrequencySummary(schedule)} • {schedule.timezone}
                                </span>
                            </div>
                            {canEdit && (
                                <div className="d-flex flex-wrap gap-2">
                                    {schedule.status !== "cancelled" && (
                                        <Button
                                            size="sm"
                                            className="sm-btn-outline-orange"
                                            disabled={actionBusy}
                                            onClick={() => onEdit?.(schedule)}
                                        >
                                            Edit Future Schedule
                                        </Button>
                                    )}
                                    {schedule.status === "active" && (
                                        <Button
                                            size="sm"
                                            variant="outline-warning"
                                            disabled={actionBusy}
                                            onClick={() => onPause?.(schedule)}
                                        >
                                            Pause
                                        </Button>
                                    )}
                                    {schedule.status === "paused" && (
                                        <Button
                                            size="sm"
                                            variant="outline-success"
                                            disabled={actionBusy}
                                            onClick={() => onResume?.(schedule)}
                                        >
                                            Resume
                                        </Button>
                                    )}
                                    {schedule.status !== "cancelled" && (
                                        <Button
                                            size="sm"
                                            variant="outline-danger"
                                            disabled={actionBusy}
                                            onClick={() => onCancel?.(schedule)}
                                        >
                                            Cancel Schedule
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>

                        <Row className="g-3 mb-4 small">
                            <Col md={3} sm={6}>
                                <div className="text-muted">Amount</div>
                                <div className="fw-bold fs-6">
                                    {currencySymbolHandling(allConfigData, currencySymbol, schedule.amount)}
                                </div>
                            </Col>
                            <Col md={3} sm={6}>
                                <div className="text-muted">Category</div>
                                <div className="fw-semibold">{schedule.expense_category_name || "-"}</div>
                            </Col>
                            <Col md={3} sm={6}>
                                <div className="text-muted">Store / Warehouse</div>
                                <div className="fw-semibold">
                                    {schedule.store_name || `Store #${schedule.store_id || "-"}`} /{" "}
                                    {schedule.warehouse_name || "Store-level"}
                                </div>
                            </Col>
                            <Col md={3} sm={6}>
                                <div className="text-muted">Next Occurrence</div>
                                <div className="fw-semibold">
                                    {schedule.next_occurrence_date || "None"}
                                </div>
                            </Col>
                            <Col md={3} sm={6}>
                                <div className="text-muted">Start Date</div>
                                <div>{schedule.start_date}</div>
                            </Col>
                            <Col md={3} sm={6}>
                                <div className="text-muted">End Date</div>
                                <div>{schedule.end_date || "No end date"}</div>
                            </Col>
                            <Col md={3} sm={6}>
                                <div className="text-muted">Last Generated</div>
                                <div>{schedule.last_generated_date || "Not yet"}</div>
                            </Col>
                            <Col md={3} sm={6}>
                                <div className="text-muted">Generated / Failed</div>
                                <div>
                                    {schedule.generated_count || 0} generated /{" "}
                                    <span className={schedule.failed_count > 0 ? "text-danger fw-bold" : ""}>
                                        {schedule.failed_count || 0} failed
                                    </span>
                                </div>
                            </Col>
                            {schedule.description && (
                                <Col md={6}>
                                    <div className="text-muted">Description</div>
                                    <div>{schedule.description}</div>
                                </Col>
                            )}
                            {schedule.notes && (
                                <Col md={6}>
                                    <div className="text-muted">Notes</div>
                                    <div>{schedule.notes}</div>
                                </Col>
                            )}
                        </Row>

                        {schedule.last_error_message && (
                            <Alert variant="danger" className="py-2 small">
                                <strong>Last Error:</strong> {schedule.last_error_message}
                            </Alert>
                        )}

                        <h6 className="fw-bold mb-2">Execution &amp; Generated Expense History</h6>
                        {occurrences.length === 0 ? (
                            <div className="text-muted small py-3 border rounded text-center">
                                No occurrences have been processed for this schedule yet.
                            </div>
                        ) : (
                            <div className="table-responsive">
                                <Table size="sm" hover className="align-middle mb-0">
                                    <thead className="table-light">
                                        <tr>
                                            <th>Scheduled Date</th>
                                            <th>Status</th>
                                            <th>Expense Reference</th>
                                            <th>Amount</th>
                                            <th>Attempts</th>
                                            <th>Error</th>
                                            {canEdit && <th className="text-end">Action</th>}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {occurrences.map((occ) => (
                                            <tr key={occ.id}>
                                                <td>{occ.occurrence_date}</td>
                                                <td>
                                                    <span className={`sm-re-badge sm-re-badge--${occ.status}`}>
                                                        {occ.status}
                                                    </span>
                                                </td>
                                                <td>
                                                    {occ.expense_reference_code ? (
                                                        <Link
                                                            to="/user/expenses"
                                                            className="badge bg-light text-dark border text-decoration-none"
                                                            title="View in All Expenses"
                                                        >
                                                            {occ.expense_reference_code}
                                                        </Link>
                                                    ) : (
                                                        "-"
                                                    )}
                                                </td>
                                                <td>
                                                    {currencySymbolHandling(
                                                        allConfigData,
                                                        currencySymbol,
                                                        occ.amount_snapshot
                                                    )}
                                                </td>
                                                <td>{occ.attempt_count}</td>
                                                <td
                                                    className={`small ${
                                                        occ.status === "failed"
                                                            ? "text-danger"
                                                            : "text-muted"
                                                    }`}
                                                >
                                                    {occ.error_message || "-"}
                                                </td>
                                                {canEdit && (
                                                    <td className="text-end">
                                                        {occ.status === "failed" && (
                                                            <Button
                                                                size="sm"
                                                                className="sm-btn-outline-orange sm-re-action-btn"
                                                                disabled={actionBusy}
                                                                onClick={() => onRetryOccurrence?.(occ)}
                                                            >
                                                                Retry
                                                            </Button>
                                                        )}
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>
                        )}
                    </>
                )}
            </Modal.Body>
            <Modal.Footer className="border-top bg-light bg-opacity-50">
                <Button variant="outline-secondary" onClick={onHide}>
                    Close
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default RecurringExpenseDetailModal;
