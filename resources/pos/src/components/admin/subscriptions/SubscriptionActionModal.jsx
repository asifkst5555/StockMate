import React, { useState } from "react";
import { Modal, Button, Form } from "react-bootstrap-v5";
import apiConfig from "../../../config/apiConfig";

const SubscriptionActionModal = ({ show, handleClose, subscription, actionType, onSuccess }) => {
    const [days, setDays] = useState(7);
    const [reason, setReason] = useState("");
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    if (!subscription) return null;

    const getActionDetails = () => {
        switch (actionType) {
            case "extend_trial":
                return {
                    title: "Extend Free Trial",
                    endpoint: `sadmin/subscriptions/${subscription.id}/extend-trial`,
                    needsDays: true,
                    daysLabel: "Additional Trial Days",
                    daysMin: 1,
                    daysMax: 365,
                    description: "Add more trial days for this tenant without interrupting service.",
                    confirmBtn: "Extend Trial",
                    btnVariant: "warning",
                };
            case "revoke_trial":
                return {
                    title: "Revoke Free Trial",
                    endpoint: `sadmin/subscriptions/${subscription.id}/revoke-trial`,
                    needsDays: false,
                    description: "Immediately end this tenant's free trial. Subscription status will be set to inactive.",
                    confirmBtn: "Revoke Trial",
                    btnVariant: "danger",
                };
            case "extend_grace":
                return {
                    title: "Extend Grace Period",
                    endpoint: `sadmin/subscriptions/${subscription.id}/extend-grace`,
                    needsDays: true,
                    daysLabel: "Additional Grace Period Days",
                    daysMin: 1,
                    daysMax: 30,
                    description: "Grant extra grace days before subscription enters payment restriction.",
                    confirmBtn: "Extend Grace",
                    btnVariant: "info",
                };
            case "suspend":
                return {
                    title: "Suspend Subscription",
                    endpoint: `sadmin/subscriptions/${subscription.id}/suspend`,
                    needsDays: false,
                    description: "Temporarily freeze tenant access and store operations.",
                    confirmBtn: "Suspend Account",
                    btnVariant: "danger",
                };
            case "reactivate":
                return {
                    title: "Reactivate Subscription",
                    endpoint: `sadmin/subscriptions/${subscription.id}/reactivate`,
                    needsDays: false,
                    description: "Restore active tenant subscription status.",
                    confirmBtn: "Reactivate Account",
                    btnVariant: "success",
                };
            case "cancel":
                return {
                    title: "Cancel Subscription",
                    endpoint: `sadmin/subscriptions/${subscription.id}/cancel`,
                    needsDays: false,
                    description: "Immediately cancel this tenant's subscription. This action will be audited.",
                    confirmBtn: "Cancel Subscription",
                    btnVariant: "danger",
                };
            default:
                return {
                    title: "Subscription Action",
                    endpoint: "",
                    needsDays: false,
                    description: "",
                    confirmBtn: "Submit",
                    btnVariant: "primary",
                };
        }
    };

    const details = getActionDetails();

    const handleSubmit = (e) => {
        e.preventDefault();
        setErrorMsg("");

        if (!reason.trim()) {
            setErrorMsg("A detailed administrative reason is mandatory for all subscription modifications.");
            return;
        }

        const payload = {
            reason: reason.trim(),
        };

        if (details.needsDays) {
            payload.days = Number(days);
        }

        setSubmitting(true);
        apiConfig
            .post(details.endpoint, payload)
            .then((res) => {
                if (onSuccess) onSuccess(res.data?.data);
                handleClose();
            })
            .catch((err) => {
                const msg = err.response?.data?.message || "Operation failed. Please verify conditions.";
                setErrorMsg(msg);
            })
            .finally(() => {
                setSubmitting(false);
            });
    };

    return (
        <Modal show={show} onHide={handleClose} centered>
            <Modal.Header closeButton>
                <Modal.Title>{details.title}</Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {errorMsg && <div className="alert alert-danger py-2">{errorMsg}</div>}

                    <div className="mb-3 p-3 bg-light rounded">
                        <div className="fw-bold fs-6 mb-1 text-dark">
                            Tenant: {subscription.user_name || `User #${subscription.user_id}`}
                        </div>
                        <div className="text-muted fs-7">
                            Plan: <strong>{subscription.plan_name}</strong> | Status:{" "}
                            <span className="badge bg-secondary">{subscription.status}</span>
                        </div>
                    </div>

                    <p className="fs-7 text-muted">{details.description}</p>

                    {details.needsDays && (
                        <div className="mb-3">
                            <label className="form-label">{details.daysLabel}</label>
                            <input
                                type="number"
                                className="form-control"
                                min={details.daysMin}
                                max={details.daysMax}
                                value={days}
                                onChange={(e) => setDays(e.target.value)}
                                required
                            />
                            <div className="text-muted fs-8 mt-1">
                                Allowed range: {details.daysMin} to {details.daysMax} days
                            </div>
                        </div>
                    )}

                    <div className="mb-3">
                        <label className="form-label">
                            Mandatory Justification / Reason <span className="text-danger">*</span>
                        </label>
                        <textarea
                            className="form-control"
                            rows="3"
                            placeholder="State the exact business reason for this modification (stored in immutable audit log)..."
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            required
                        />
                    </div>
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={handleClose} disabled={submitting}>
                        Cancel
                    </Button>
                    <Button variant={details.btnVariant} type="submit" disabled={submitting}>
                        {submitting ? "Processing..." : details.confirmBtn}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default SubscriptionActionModal;
