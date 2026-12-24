import React, { useCallback, useEffect, useRef, useState } from "react";
import { Modal, Button, Spinner, Alert } from "react-bootstrap-v5";
import { useDispatch, useSelector } from "react-redux";
import apiConfig from "../../config/apiConfig";
import { toastType } from "../../constants";
import { addToast } from "../../store/action/toastAction";
import { callFetchDataApi } from "../../store/action/updateBrand";
import {
    inspectLifecycle,
    archiveLifecycleEntity,
    restoreLifecycleEntity,
    voidLifecycleTransaction,
    reverseLifecycleTransaction,
} from "./lifecycleApi";
import LifecycleStatusBadge from "./LifecycleStatusBadge";
import DependencySummary from "./DependencySummary";
import ArchiveConfirmationModal from "./ArchiveConfirmationModal";
import RestoreConfirmationModal from "./RestoreConfirmationModal";
import VoidConfirmationModal from "./VoidConfirmationModal";
import ReversalConfirmationModal from "./ReversalConfirmationModal";
import ApprovalRequestModal from "./ApprovalRequestModal";

const LifecycleActionModal = ({
    show,
    onHide,
    entityType,
    entityLabel,
    record,
    deleteUrl,
    onHardDelete,
    onSuccess,
    mode = "auto",
}) => {
    const dispatch = useDispatch();
    const allConfigData = useSelector((state) => state.allConfigData);
    const [loading, setLoading] = useState(false);
    const [inspection, setInspection] = useState(null);
    const [inspectError, setInspectError] = useState(null);
    const [actionError, setActionError] = useState(null);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [confirmHardDelete, setConfirmHardDelete] = useState(false);
    const [subModal, setSubModal] = useState(null); // "archive" | "restore" | "void" | "reverse" | "approval"
    const [approvalData, setApprovalData] = useState(null);
    const submittingRef = useRef(false);

    const recordId = record?.id;
    const plainEntityLabel =
        typeof entityLabel === "string" && entityLabel.trim()
            ? entityLabel
            : entityType;
    const recordName =
        record?.name ||
        record?.reference_code ||
        record?.title ||
        `${plainEntityLabel} #${recordId ?? ""}`;

    const loadInspection = useCallback(async () => {
        if (!show || !entityType || !recordId) return;
        setLoading(true);
        setInspectError(null);
        setActionError(null);
        setConfirmHardDelete(false);
        try {
            const res = await inspectLifecycle(entityType, recordId);
            setInspection(res?.data || null);
        } catch (err) {
            const msg =
                err?.response?.data?.message ||
                err?.message ||
                "Failed to inspect record dependencies.";
            setInspectError(msg);
            setInspection(null);
        } finally {
            setLoading(false);
        }
    }, [show, entityType, recordId]);

    useEffect(() => {
        if (show && recordId) {
            loadInspection();
        } else {
            setInspection(null);
            setInspectError(null);
            setActionError(null);
            setSubModal(null);
            setConfirmHardDelete(false);
        }
    }, [show, recordId, loadInspection]);

    const finishWithSuccess = (message, actionName, resultData = null) => {
        dispatch(
            addToast({
                text: message || "Operation completed successfully.",
            })
        );
        dispatch(callFetchDataApi(true));
        if (typeof onSuccess === "function") {
            onSuccess(resultData, actionName);
        }
        onHide?.();
    };

    const runAction = async (actionName, executor) => {
        if (submittingRef.current) return;
        submittingRef.current = true;
        setIsSubmitting(true);
        setActionError(null);
        try {
            const res = await executor();
            if (res?.data?.pending_approval || res?.pending_approval) {
                setSubModal("approval");
                setApprovalData({
                    ...(res?.data || {}),
                    message: res?.message,
                });
                dispatch(
                    addToast({
                        text: res?.message || "Approval request submitted.",
                    })
                );
                return;
            }
            setSubModal(null);
            finishWithSuccess(res?.message, actionName, res);
        } catch (err) {
            const msg =
                err?.response?.data?.message ||
                err?.message ||
                "Unable to complete lifecycle action.";
            setActionError(msg);
            dispatch(
                addToast({
                    text: msg,
                    type: toastType.ERROR,
                })
            );
        } finally {
            submittingRef.current = false;
            setIsSubmitting(false);
        }
    };

    const handleHardDelete = () =>
        runAction("hard_delete", async () => {
            if (typeof onHardDelete === "function") {
                return await onHardDelete(record);
            }
            if (!deleteUrl) {
                throw new Error("Delete endpoint not configured.");
            }
            const response = await apiConfig.delete(deleteUrl);
            return response?.data;
        });

    const handleArchive = (reason) =>
        runAction("archive", () =>
            archiveLifecycleEntity(entityType, recordId, { reason })
        );

    const handleRestore = () =>
        runAction("restore", () =>
            restoreLifecycleEntity(entityType, recordId, {})
        );

    const handleVoid = (reason) =>
        runAction("void", () =>
            voidLifecycleTransaction(entityType, recordId, { reason })
        );

    const handleReverse = (reason) =>
        runAction("reverse", () =>
            reverseLifecycleTransaction(entityType, recordId, { reason })
        );

    const canDelete = Boolean(inspection?.can_delete);
    const canArchive = Boolean(inspection?.can_archive);
    const canRestore = Boolean(inspection?.can_restore);
    const canVoid = Boolean(inspection?.can_void);
    const canReverse = Boolean(inspection?.can_reverse);
    const requiresApproval = Boolean(
        inspection?.requires_approval || inspection?.requires_approval_for_reverse
    );

    const permissions = Array.isArray(allConfigData?.permissions)
        ? allConfigData.permissions
        : [];
    const hasApprovePerm =
        permissions.includes("approve_sensitive_operations") ||
        permissions.includes("manage_setting");

    return (
        <>
            <Modal
                show={show && !subModal}
                onHide={isSubmitting ? undefined : onHide}
                centered
                size="md"
                data-testid="lifecycle-action-modal"
            >
                <Modal.Header closeButton={!isSubmitting}>
                    <Modal.Title className="fs-4 d-flex align-items-center gap-2">
                        <span>{entityLabel || "Record"} Lifecycle</span>
                        {record && <LifecycleStatusBadge record={record} mode={mode} />}
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <div className="mb-3">
                        <div className="text-muted small">Selected Record</div>
                        <div className="fw-bold fs-5">{recordName}</div>
                    </div>

                    {loading && (
                        <div className="text-center py-4" data-testid="lifecycle-loading">
                            <Spinner animation="border" variant="primary" />
                            <div className="small text-muted mt-2">
                                Inspecting ledger, stock, and transaction dependencies...
                            </div>
                        </div>
                    )}

                    {!loading && inspectError && (
                        <Alert variant="danger" role="alert">
                            <div className="fw-bold">Dependency Check Failed</div>
                            <div className="small">{inspectError}</div>
                            <Button
                                variant="outline-danger"
                                size="sm"
                                className="mt-2"
                                onClick={loadInspection}
                            >
                                Retry Inspection
                            </Button>
                        </Alert>
                    )}

                    {!loading && actionError && (
                        <Alert variant="danger" role="alert">
                            {actionError}
                        </Alert>
                    )}

                    {!loading && inspection && <DependencySummary inspection={inspection} />}

                    {!loading && confirmHardDelete && canDelete && (
                        <Alert variant="danger" className="mb-0">
                            <div className="fw-bold mb-1">Confirm Permanent Deletion</div>
                            <div className="small mb-2">
                                This will permanently erase <strong>{recordName}</strong>. This action cannot be undone.
                            </div>
                            <div className="d-flex gap-2">
                                <Button
                                    variant="danger"
                                    size="sm"
                                    disabled={isSubmitting}
                                    onClick={handleHardDelete}
                                >
                                    {isSubmitting ? "Deleting..." : "Yes, Delete Permanently"}
                                </Button>
                                <Button
                                    variant="secondary"
                                    size="sm"
                                    disabled={isSubmitting}
                                    onClick={() => setConfirmHardDelete(false)}
                                >
                                    Cancel
                                </Button>
                            </div>
                        </Alert>
                    )}
                </Modal.Body>
                <Modal.Footer className="d-flex justify-content-between flex-wrap gap-2">
                    <Button
                        variant="secondary"
                        onClick={onHide}
                        disabled={isSubmitting}
                    >
                        Close
                    </Button>
                    <div className="d-flex flex-wrap gap-2">
                        {!loading && canRestore && (
                            <Button
                                variant="success"
                                onClick={() => setSubModal("restore")}
                                disabled={isSubmitting}
                            >
                                Restore Record
                            </Button>
                        )}
                        {!loading && canArchive && (
                            <Button
                                variant="warning"
                                onClick={() => setSubModal("archive")}
                                disabled={isSubmitting}
                            >
                                {!canDelete ? "Archive Instead" : "Archive"}
                            </Button>
                        )}
                        {!loading && canVoid && (
                            <Button
                                variant="warning"
                                onClick={() => setSubModal("void")}
                                disabled={isSubmitting}
                            >
                                Void Document
                            </Button>
                        )}
                        {!loading && canReverse && (
                            <Button
                                variant="danger"
                                onClick={() => setSubModal("reverse")}
                                disabled={isSubmitting}
                            >
                                {requiresApproval && !hasApprovePerm
                                    ? "Request Reversal Approval"
                                    : "Reverse Transaction"}
                            </Button>
                        )}
                        {!loading && canDelete && !confirmHardDelete && (
                            <Button
                                variant="danger"
                                onClick={() => setConfirmHardDelete(true)}
                                disabled={isSubmitting}
                            >
                                Permanent Delete
                            </Button>
                        )}
                    </div>
                </Modal.Footer>
            </Modal>

            <ArchiveConfirmationModal
                show={show && subModal === "archive"}
                onHide={() => setSubModal(null)}
                entityLabel={entityLabel}
                recordName={recordName}
                onConfirm={handleArchive}
                isSubmitting={isSubmitting}
                error={actionError}
            />

            <RestoreConfirmationModal
                show={show && subModal === "restore"}
                onHide={() => setSubModal(null)}
                entityLabel={entityLabel}
                recordName={recordName}
                onConfirm={handleRestore}
                isSubmitting={isSubmitting}
                error={actionError}
            />

            <VoidConfirmationModal
                show={show && subModal === "void"}
                onHide={() => setSubModal(null)}
                entityLabel={entityLabel}
                recordName={recordName}
                onConfirm={handleVoid}
                isSubmitting={isSubmitting}
                error={actionError}
            />

            <ReversalConfirmationModal
                show={show && subModal === "reverse"}
                onHide={() => setSubModal(null)}
                entityLabel={entityLabel}
                recordName={recordName}
                requiresApproval={requiresApproval}
                onConfirm={handleReverse}
                isSubmitting={isSubmitting}
                error={actionError}
            />

            <ApprovalRequestModal
                show={show && subModal === "approval"}
                onHide={() => {
                    setSubModal(null);
                    onHide?.();
                }}
                approvalData={approvalData}
                entityLabel={entityLabel}
                recordName={recordName}
            />
        </>
    );
};

export default LifecycleActionModal;
