import React, { useState } from "react";
import { Modal, Button, Form, Spinner, Alert } from "react-bootstrap-v5";

const ReversalConfirmationModal = ({
    show,
    onHide,
    entityLabel,
    recordName,
    requiresApproval = false,
    onConfirm,
    isSubmitting = false,
    error = null,
}) => {
    const [reason, setReason] = useState("");
    const [localError, setLocalError] = useState(null);

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (isSubmitting) return;
        const trimmed = reason.trim();
        if (trimmed.length < 3) {
            setLocalError("Please provide a clear audit reason (at least 3 characters) before reversing a posted transaction.");
            return;
        }
        setLocalError(null);
        await onConfirm(trimmed);
    };

    return (
        <Modal show={show} onHide={isSubmitting ? undefined : onHide} centered>
            <Modal.Header closeButton={!isSubmitting}>
                <Modal.Title className="fs-4 text-danger">
                    Reverse Posted {entityLabel || "Transaction"}
                </Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {(error || localError) && <Alert variant="danger">{error || localError}</Alert>}
                    <Alert variant={requiresApproval ? "info" : "warning"} className="small">
                        {requiresApproval
                            ? "This transaction belongs to a closed POS register or high-value threshold. Submitting will create a Maker-Checker approval request."
                            : "Reversing creates compensating inventory, FIFO cost-layer, and payment ledger entries while preserving the original document permanently."}
                    </Alert>
                    <p className="mb-3">
                        Document: <strong>{recordName}</strong>
                    </p>
                    <Form.Group controlId="reversalReasonInput">
                        <Form.Label className="fw-semibold">
                            Audit Reason for Reversal <span className="text-danger">*</span>
                        </Form.Label>
                        <Form.Control
                            as="textarea"
                            rows={3}
                            maxLength={500}
                            placeholder="Explain why this posted transaction is being reversed..."
                            value={reason}
                            onChange={(e) => {
                                setReason(e.target.value);
                                setLocalError(null);
                            }}
                            disabled={isSubmitting}
                            required
                        />
                    </Form.Group>
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={onHide} disabled={isSubmitting}>
                        Cancel
                    </Button>
                    <Button variant="danger" type="submit" disabled={isSubmitting}>
                        {isSubmitting ? (
                            <>
                                <Spinner animation="border" size="sm" className="me-2" />
                                Reversing...
                            </>
                        ) : requiresApproval ? (
                            "Submit Approval Request"
                        ) : (
                            "Confirm Reversal"
                        )}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default ReversalConfirmationModal;
