import React, { useState } from "react";
import { Modal, Button, Form, Spinner, Alert } from "react-bootstrap-v5";

const VoidConfirmationModal = ({
    show,
    onHide,
    entityLabel,
    recordName,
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
            setLocalError("Please provide a clear reason (at least 3 characters) for voiding this document.");
            return;
        }
        setLocalError(null);
        await onConfirm(trimmed);
    };

    return (
        <Modal show={show} onHide={isSubmitting ? undefined : onHide} centered>
            <Modal.Header closeButton={!isSubmitting}>
                <Modal.Title className="fs-4 text-warning">
                    Void {entityLabel || "Document"}
                </Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {(error || localError) && <Alert variant="danger">{error || localError}</Alert>}
                    <p className="mb-3">
                        Voiding <strong>{recordName}</strong> marks it as voided without deleting its audit record.
                    </p>
                    <Form.Group controlId="voidReasonInput">
                        <Form.Label className="fw-semibold">
                            Reason for Voiding <span className="text-danger">*</span>
                        </Form.Label>
                        <Form.Control
                            as="textarea"
                            rows={3}
                            maxLength={500}
                            placeholder="Explain why this draft/pending document is being voided..."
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
                    <Button variant="warning" type="submit" disabled={isSubmitting}>
                        {isSubmitting ? (
                            <>
                                <Spinner animation="border" size="sm" className="me-2" />
                                Voiding...
                            </>
                        ) : (
                            "Confirm Void"
                        )}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default VoidConfirmationModal;
