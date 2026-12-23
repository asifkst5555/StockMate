import React, { useState } from "react";
import { Modal, Button, Form, Spinner, Alert } from "react-bootstrap-v5";

const ArchiveConfirmationModal = ({
    show,
    onHide,
    entityLabel,
    recordName,
    onConfirm,
    isSubmitting = false,
    error = null,
}) => {
    const [reason, setReason] = useState("");

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (isSubmitting) return;
        await onConfirm(reason.trim());
    };

    return (
        <Modal show={show} onHide={isSubmitting ? undefined : onHide} centered>
            <Modal.Header closeButton={!isSubmitting}>
                <Modal.Title className="fs-4">
                    Archive {entityLabel || "Record"}
                </Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {error && <Alert variant="danger">{error}</Alert>}
                    <p className="mb-3">
                        Archiving <strong>{recordName}</strong> removes it from active POS and transaction selection while preserving all historical invoices, stock movements, and reports.
                    </p>
                    <Form.Group controlId="archiveReasonInput">
                        <Form.Label className="fw-semibold">
                            Archive Reason (optional)
                        </Form.Label>
                        <Form.Control
                            as="textarea"
                            rows={2}
                            maxLength={500}
                            placeholder="e.g. Discontinued supplier SKU or seasonal item"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            disabled={isSubmitting}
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
                                Archiving...
                            </>
                        ) : (
                            "Confirm Archive"
                        )}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default ArchiveConfirmationModal;
