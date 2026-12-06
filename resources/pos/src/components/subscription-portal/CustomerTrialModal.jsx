import React, { useState } from "react";
import { Modal, Button } from "react-bootstrap-v5";
import apiConfig from "../../config/apiConfig";
import { apiBaseURL } from "../../constants";

const CustomerTrialModal = ({ show, handleClose, plan, onSuccess }) => {
    const [selectedDays, setSelectedDays] = useState(7);
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    if (!plan) return null;

    const handleConfirm = () => {
        setErrorMsg("");
        setSubmitting(true);

        apiConfig
            .post(apiBaseURL.ACCOUNT_SUBSCRIPTION_START_TRIAL, {
                plan_id: plan.id,
                trial_days: selectedDays,
            })
            .then((res) => {
                handleClose();
                if (onSuccess) onSuccess(res.data?.data);
            })
            .catch((err) => {
                const msg =
                    err.response?.data?.message ||
                    err.message ||
                    "Failed to start free trial.";
                setErrorMsg(msg);
            })
            .finally(() => {
                setSubmitting(false);
            });
    };

    return (
        <Modal show={show} onHide={handleClose} centered backdrop="static">
            <Modal.Header closeButton>
                <Modal.Title className="fs-5 fw-bold d-flex align-items-center gap-2">
                    <i className="fa fa-flask text-primary" />
                    Start Free Trial — {plan.name}
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {errorMsg && (
                    <div className="alert alert-danger py-2 fs-7 mb-3">
                        {errorMsg}
                    </div>
                )}

                <div className="p-3 bg-light rounded mb-3">
                    <div className="d-flex justify-content-between align-items-center mb-1">
                        <span className="fw-bold fs-6">{plan.name}</span>
                        <span className="badge badge-light-primary text-uppercase">
                            {plan.tier || "Plan"}
                        </span>
                    </div>
                    <div className="text-muted fs-7">
                        Normal price: {plan.currency_symbol || "$"}{parseFloat(plan.price || 0).toFixed(2)}
                    </div>
                </div>

                <div className="mb-4">
                    <label className="fw-semibold fs-7 mb-2 d-block">
                        Choose Trial Duration:
                    </label>
                    <div className="d-flex gap-2">
                        {[3, 5, 7].map((days) => (
                            <Button
                                key={days}
                                type="button"
                                size="sm"
                                variant={selectedDays === days ? "primary" : "outline-secondary"}
                                className="flex-fill py-2"
                                onClick={() => setSelectedDays(days)}
                            >
                                <span className="fw-bold d-block">{days} Days</span>
                                <span className="fs-8 text-opacity-75">
                                    {days === 3 ? "Short" : days === 5 ? "Standard" : "Extended"}
                                </span>
                            </Button>
                        ))}
                    </div>
                </div>

                <div className="alert alert-info py-2 px-3 fs-8 mb-0">
                    <div className="fw-bold mb-1">
                        <i className="fa fa-info-circle me-1" /> Trial Terms & Conditions
                    </div>
                    <ul className="mb-0 ps-3">
                        <li>Enjoy full unrestricted system access during your {selectedDays}-day trial.</li>
                        <li>No credit card or payment commitment required.</li>
                        <li>All customer, store, and inventory data is preserved upon trial expiration.</li>
                        <li>Limited to one free trial per account.</li>
                    </ul>
                </div>
            </Modal.Body>
            <Modal.Footer>
                <Button
                    variant="secondary"
                    size="sm"
                    onClick={handleClose}
                    disabled={submitting}
                >
                    Cancel
                </Button>
                <Button
                    variant="primary"
                    size="sm"
                    onClick={handleConfirm}
                    disabled={submitting}
                >
                    {submitting ? (
                        <>
                            <span className="spinner-border spinner-border-sm me-2" />
                            Starting Trial...
                        </>
                    ) : (
                        `Start ${selectedDays}-Day Free Trial`
                    )}
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default CustomerTrialModal;
