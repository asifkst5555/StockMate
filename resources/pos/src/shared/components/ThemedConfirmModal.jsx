import React from "react";
import { Button, Modal } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faExclamationTriangle,
    faInfoCircle,
    faTrashAlt,
} from "@fortawesome/free-solid-svg-icons";

const VARIANT_CONFIG = {
    danger: {
        icon: faTrashAlt,
        badgeClass: "sm-confirm-icon-danger",
        btnVariant: "danger",
    },
    warning: {
        icon: faExclamationTriangle,
        badgeClass: "sm-confirm-icon-warning",
        btnVariant: "warning",
    },
    primary: {
        icon: faInfoCircle,
        badgeClass: "sm-confirm-icon-primary",
        btnVariant: "primary",
    },
};

const ThemedConfirmModal = ({
    show,
    onHide,
    onConfirm,
    title = "Confirm Action",
    message = "Are you sure you want to proceed?",
    confirmLabel = "Confirm",
    cancelLabel = "Cancel",
    variant = "danger",
    loading = false,
}) => {
    const cfg = VARIANT_CONFIG[variant] || VARIANT_CONFIG.danger;

    return (
        <Modal show={show} onHide={loading ? undefined : onHide} centered dialogClassName="sm-sadmin-modal">
            <Modal.Header closeButton={!loading} className="border-bottom-0 pb-1">
                <Modal.Title className="d-flex align-items-center gap-2 fs-5 fw-bold text-gray-900">
                    <span className={`sm-confirm-icon-wrap ${cfg.badgeClass}`}>
                        <FontAwesomeIcon icon={cfg.icon} />
                    </span>
                    <span>{title}</span>
                </Modal.Title>
            </Modal.Header>
            <Modal.Body className="pt-2 pb-4 text-gray-700 fs-6">{message}</Modal.Body>
            <Modal.Footer className="border-top bg-light bg-opacity-50">
                <Button variant="outline-secondary" onClick={onHide} disabled={loading}>
                    {cancelLabel}
                </Button>
                <Button variant={cfg.btnVariant} onClick={onConfirm} disabled={loading}>
                    {loading ? "Processing..." : confirmLabel}
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default ThemedConfirmModal;
