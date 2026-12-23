import React from "react";
import { Modal, Button, Alert } from "react-bootstrap-v5";

const ApprovalRequestModal = ({
    show,
    onHide,
    approvalData,
    entityLabel,
    recordName,
}) => {
    return (
        <Modal show={show} onHide={onHide} centered>
            <Modal.Header closeButton>
                <Modal.Title className="fs-4 text-info">
                    Approval Request Submitted
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                <Alert variant="info" className="mb-3">
                    This sensitive lifecycle operation requires authorization from a second manager or administrator.
                </Alert>
                <div className="small">
                    <div>
                        <strong>Document / Record:</strong> {entityLabel} — {recordName}
                    </div>
                    {approvalData?.approval_request_id && (
                        <div>
                            <strong>Approval Request ID:</strong> #{approvalData.approval_request_id}
                        </div>
                    )}
                    {approvalData?.message && (
                        <div className="mt-2 text-muted">{approvalData.message}</div>
                    )}
                </div>
            </Modal.Body>
            <Modal.Footer>
                <Button variant="primary" onClick={onHide}>
                    OK
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default ApprovalRequestModal;
