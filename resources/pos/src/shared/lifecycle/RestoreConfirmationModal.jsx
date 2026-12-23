import React from "react";
import { Modal, Button, Spinner, Alert } from "react-bootstrap-v5";

const RestoreConfirmationModal = ({
    show,
    onHide,
    entityLabel,
    recordName,
    onConfirm,
    isSubmitting = false,
    error = null,
}) => {
    return (
        <Modal show={show} onHide={isSubmitting ? undefined : onHide} centered>
            <Modal.Header closeButton={!isSubmitting}>
                <Modal.Title className="fs-4">
                    Restore {entityLabel || "Record"}
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {error && <Alert variant="danger">{error}</Alert>}
                <p className="mb-0">
                    Restore <strong>{recordName}</strong> to active status? It will become available in active POS and transaction workflows again.
                </p>
            </Modal.Body>
            <Modal.Footer>
                <Button variant="secondary" onClick={onHide} disabled={isSubmitting}>
                    Cancel
                </Button>
                <Button
                    variant="success"
                    onClick={() => !isSubmitting && onConfirm()}
                    disabled={isSubmitting}
                >
                    {isSubmitting ? (
                        <>
                            <Spinner animation="border" size="sm" className="me-2" />
                            Restoring...
                        </>
                    ) : (
                        "Confirm Restore"
                    )}
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default RestoreConfirmationModal;
