import React, { useState, useEffect } from "react";
import { Modal, Button, Form } from "react-bootstrap-v5";
import apiConfig from "../../../config/apiConfig";
import { normalizePaginatedResponse } from "../../../shared/utils/paginatedResponse";

const AssignTargetModal = ({ show, handleClose, offer, onSuccess }) => {
    const [adminUsers, setAdminUsers] = useState([]);
    const [selectedUserIds, setSelectedUserIds] = useState([]);
    const [reason, setReason] = useState("");
    const [loading, setLoading] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    useEffect(() => {
        if (show && offer) {
            setLoading(true);
            setErrorMsg("");
            setReason("");
            // Pre-populate with existing targets
            const existingIds = (offer.targets || []).map((t) => t.user_id);
            setSelectedUserIds(existingIds);

            apiConfig
                .get("sadmin/admin-users?pageSize=100")
                .then((res) => {
                    setAdminUsers(normalizePaginatedResponse(res).items);
                })
                .catch((err) => {
                    console.error("Failed to load store admins:", err);
                })
                .finally(() => {
                    setLoading(false);
                });
        }
    }, [show, offer]);

    const handleToggle = (userId) => {
        setSelectedUserIds((prev) =>
            prev.includes(userId) ? prev.filter((id) => id !== userId) : [...prev, userId]
        );
    };

    const handleRevoke = (userId) => {
        if (!offer) return;
        setSubmitting(true);
        setErrorMsg("");
        apiConfig
            .post(`sadmin/private-offers/${offer.id}/revoke`, {
                user_id: userId,
                reason: reason.trim().length >= 3 ? reason.trim() : "Revoked via Super Admin console",
            })
            .then(() => {
                setSelectedUserIds((prev) => prev.filter((id) => id !== userId));
                if (onSuccess) onSuccess();
            })
            .catch((err) => {
                setErrorMsg(err.response?.data?.message || "Failed to revoke target access.");
            })
            .finally(() => {
                setSubmitting(false);
            });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!offer) return;
        setErrorMsg("");

        if (selectedUserIds.length === 0) {
            setErrorMsg("Please select at least one Store Admin to assign.");
            return;
        }

        if (!reason.trim()) {
            setErrorMsg("A justification reason (minimum 3 characters) is required.");
            return;
        }

        setSubmitting(true);
        // Backend PrivatePlanOfferAPIController::assignTargets expects:
        // 'user_ids' => 'required|array|min:1', 'reason' => 'required|string|min:3'
        apiConfig
            .post(`sadmin/private-offers/${offer.id}/assign`, {
                user_ids: selectedUserIds,
                reason: reason.trim(),
            })
            .then(() => {
                if (onSuccess) onSuccess();
                handleClose();
            })
            .catch((err) => {
                const message =
                    err.response?.data?.message ||
                    (err.response?.data?.errors
                        ? Object.values(err.response.data.errors).flat().join(" ")
                        : "Failed to assign targets. Note: Sub-users cannot be targeted.");
                setErrorMsg(message);
            })
            .finally(() => {
                setSubmitting(false);
            });
    };

    const offerTitle = offer?.name || offer?.offer_name || "Offer";

    return (
        <Modal show={show} onHide={handleClose} size="md" centered>
            <Modal.Header closeButton>
                <Modal.Title>
                    Assign Tenants: {offerTitle} ({offer?.offer_code})
                </Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {errorMsg && <div className="alert alert-danger py-2">{errorMsg}</div>}
                    {loading ? (
                        <div className="text-center py-4 text-muted">
                            <span className="spinner-border spinner-border-sm me-2" />
                            Loading store admin users...
                        </div>
                    ) : (
                        <div>
                            <p className="text-muted small mb-2">
                                Select Store Admins (Account Owners) eligible to view and redeem this offer.
                                Sub-users and non-admin roles will be automatically rejected.
                            </p>
                            <div
                                className="border rounded p-2 bg-light mb-3"
                                style={{ maxHeight: "200px", overflowY: "auto" }}
                            >
                                {adminUsers.map((u) => {
                                    const userId = u.id;
                                    const userName =
                                        u.attributes?.first_name
                                            ? `${u.attributes.first_name} ${u.attributes.last_name || ""}`
                                            : u.name || `User #${userId}`;
                                    const userEmail = u.attributes?.email || u.email || "";
                                    const isChecked = selectedUserIds.includes(userId);

                                    return (
                                        <div
                                            key={userId}
                                            className="d-flex align-items-center justify-content-between py-1 border-bottom border-light"
                                        >
                                            <div className="form-check">
                                                <input
                                                    type="checkbox"
                                                    className="form-check-input"
                                                    id={`assign_user_${userId}`}
                                                    checked={isChecked}
                                                    onChange={() => handleToggle(userId)}
                                                />
                                                <label
                                                    className="form-check-label fs-7 cursor-pointer"
                                                    htmlFor={`assign_user_${userId}`}
                                                >
                                                    <strong>{userName}</strong>{" "}
                                                    <span className="text-muted">({userEmail})</span>
                                                </label>
                                            </div>
                                            {offer?.targets?.some((t) => t.user_id === userId) && (
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-link text-danger p-0 ms-2"
                                                    onClick={() => handleRevoke(userId)}
                                                    disabled={submitting}
                                                >
                                                    Revoke
                                                </button>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>

                            <div className="mb-2">
                                <label className="form-label">
                                    Mandatory Reason / Notes <span className="text-danger">*</span>
                                </label>
                                <textarea
                                    className="form-control"
                                    rows="2"
                                    placeholder="Enter business reason for assigning or updating targets (minimum 3 characters)..."
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                    required
                                />
                            </div>
                        </div>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={handleClose} disabled={submitting}>
                        Cancel
                    </Button>
                    <Button variant="primary" type="submit" disabled={submitting || loading}>
                        {submitting ? "Saving..." : "Save Assignments"}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default AssignTargetModal;
