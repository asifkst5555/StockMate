import React, { useState, useEffect } from "react";
import { Modal, Button, Form } from "react-bootstrap-v5";
import apiConfig from "../../../config/apiConfig";
import ThemedSelect from "../../../shared/select/ThemedSelect";

const AssignTrialModal = ({ show, handleClose, onSuccess }) => {
    const [users, setUsers] = useState([]);
    const [plans, setPlans] = useState([]);
    const [selectedUserId, setSelectedUserId] = useState("");
    const [selectedPlanId, setSelectedPlanId] = useState("");
    const [durationType, setDurationType] = useState("7");
    const [customDays, setCustomDays] = useState(14);
    const [reason, setReason] = useState("");
    const [loadingData, setLoadingData] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    useEffect(() => {
        if (show) {
            setErrorMsg("");
            setReason("");
            setDurationType("7");
            setCustomDays(14);
            setLoadingData(true);

            Promise.all([
                apiConfig.get("users").catch(() => ({ data: { data: [] } })),
                apiConfig.get("sadmin/plans").catch(() => ({ data: { data: [] } })),
            ])
                .then(([usersRes, plansRes]) => {
                    const uList = usersRes.data?.data || [];
                    const pList = plansRes.data?.data || [];
                    setUsers(uList);
                    setPlans(pList.filter((p) => p.is_active !== false));
                    if (uList.length > 0) setSelectedUserId(uList[0].id);
                    if (pList.length > 0) setSelectedPlanId(pList[0].id);
                })
                .finally(() => setLoadingData(false));
        }
    }, [show]);

    const handleSubmit = (e) => {
        e.preventDefault();
        setErrorMsg("");

        if (!selectedUserId) {
            setErrorMsg("Please select a target customer/account.");
            return;
        }

        if (!selectedPlanId) {
            setErrorMsg("Please select a subscription plan.");
            return;
        }

        if (!reason.trim()) {
            setErrorMsg("An administrative reason is mandatory for manual trial assignment.");
            return;
        }

        const payload = {
            user_id: Number(selectedUserId),
            plan_id: Number(selectedPlanId),
            duration_type: durationType,
            reason: reason.trim(),
        };

        if (durationType === "custom") {
            const daysNum = Number(customDays);
            if (!daysNum || daysNum < 1 || daysNum > 365) {
                setErrorMsg("Custom trial duration must be between 1 and 365 days.");
                return;
            }
            payload.custom_days = daysNum;
        }

        setSubmitting(true);
        apiConfig
            .post("sadmin/subscriptions/assign-trial", payload)
            .then(() => {
                handleClose();
                if (onSuccess) onSuccess();
            })
            .catch((err) => {
                const msg =
                    err.response?.data?.message ||
                    err.message ||
                    "Failed to assign trial.";
                setErrorMsg(msg);
            })
            .finally(() => {
                setSubmitting(false);
            });
    };

    return (
        <Modal show={show} onHide={handleClose} centered backdrop="static">
            <Form onSubmit={handleSubmit}>
                <Modal.Header closeButton>
                    <Modal.Title className="fs-5 fw-bold">
                        Assign Free Trial
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {errorMsg && (
                        <div className="alert alert-danger py-2 fs-7 mb-3">
                            {errorMsg}
                        </div>
                    )}

                    {loadingData ? (
                        <div className="text-center py-4 text-muted">
                            <span className="spinner-border spinner-border-sm me-2" />
                            Loading customers and plans...
                        </div>
                    ) : (
                        <>
                            {/* Customer Selector */}
                            <Form.Group className="mb-3">
                                <Form.Label className="fw-semibold fs-7">
                                    Target Customer / Tenant Account{" "}
                                    <span className="text-danger">*</span>
                                </Form.Label>
                                <ThemedSelect
                                    value={selectedUserId}
                                    onChange={(val) => setSelectedUserId(val)}
                                    placeholder="Select customer..."
                                    isSearchable
                                    options={users.map((u) => ({
                                        value: String(u.id),
                                        label: `${u.attributes?.first_name || u.first_name || "User"} ${
                                            u.attributes?.last_name || u.last_name || ""
                                        } (${u.attributes?.email || u.email})`.trim(),
                                    }))}
                                />
                            </Form.Group>

                            {/* Plan Selector */}
                            <Form.Group className="mb-3">
                                <Form.Label className="fw-semibold fs-7">
                                    Plan <span className="text-danger">*</span>
                                </Form.Label>
                                <ThemedSelect
                                    value={selectedPlanId}
                                    onChange={(val) => setSelectedPlanId(val)}
                                    placeholder="Select plan..."
                                    options={plans.map((p) => ({
                                        value: String(p.id),
                                        label: `${p.name || p.attributes?.name} (${
                                            p.currency_symbol || p.currency?.symbol || "$"
                                        }${p.price || p.attributes?.price})`,
                                    }))}
                                />
                            </Form.Group>

                            {/* Duration Selector */}
                            <Form.Group className="mb-3">
                                <Form.Label className="fw-semibold fs-7">
                                    Trial Duration <span className="text-danger">*</span>
                                </Form.Label>
                                <div className="d-flex flex-wrap gap-2 mb-2">
                                    {["3", "5", "7", "custom"].map((type) => (
                                        <Button
                                            key={type}
                                            type="button"
                                            size="sm"
                                            variant={durationType === type ? "primary" : "outline-secondary"}
                                            onClick={() => setDurationType(type)}
                                        >
                                            {type === "custom" ? "Custom Days" : `${type} Days`}
                                        </Button>
                                    ))}
                                </div>

                                {durationType === "custom" && (
                                    <Form.Control
                                        type="number"
                                        min={1}
                                        max={365}
                                        value={customDays}
                                        onChange={(e) => setCustomDays(e.target.value)}
                                        placeholder="Enter number of days (e.g. 14, 30)"
                                        required
                                        className="mt-2"
                                    />
                                )}
                            </Form.Group>

                            {/* Administrative Reason */}
                            <Form.Group className="mb-3">
                                <Form.Label className="fw-semibold fs-7">
                                    Administrative Justification Reason{" "}
                                    <span className="text-danger">*</span>
                                </Form.Label>
                                <Form.Control
                                    as="textarea"
                                    rows={3}
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                    placeholder="Explain why this trial is being assigned (audited)"
                                    required
                                />
                                <Form.Text className="text-muted fs-8">
                                    Required for compliance and immutable audit logging.
                                </Form.Text>
                            </Form.Group>
                        </>
                    )}
                </Modal.Body>
                <Modal.Header as={Modal.Footer}>
                    <Button
                        variant="secondary"
                        size="sm"
                        onClick={handleClose}
                        disabled={submitting}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        size="sm"
                        disabled={submitting || loadingData}
                    >
                        {submitting ? "Assigning..." : "Assign Trial"}
                    </Button>
                </Modal.Header>
            </Form>
        </Modal>
    );
};

export default AssignTrialModal;
