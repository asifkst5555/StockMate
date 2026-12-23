import React, { useEffect, useState } from "react";
import { Button, Card, Col, Form, Modal, Row, Spinner } from "react-bootstrap-v5";
import { useDispatch } from "react-redux";
import { Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faClock,
    faShieldHalved,
    faUserCheck,
    faUserTie,
    faExclamationTriangle,
    faInfoCircle,
    faSave,
    faRotateRight,
    faCheckCircle,
} from "@fortawesome/free-solid-svg-icons";
import apiConfig from "../../../config/apiConfig";
import { adminApiBaseURL, toastType } from "../../../constants";
import { addToast } from "../../../store/action/toastAction";
import MasterLayout from "../../MasterLayout";
import SettingSidebar from "./SettingSidebar";
import TabTitle from "../../../shared/tab-title/TabTitle";

const TrialSettings = () => {
    const dispatch = useDispatch();

    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [confirmModalOpen, setConfirmModalOpen] = useState(false);
    const [pendingAction, setPendingAction] = useState(null);

    const [settings, setSettings] = useState({
        trial_self_service_enabled: true,
        trial_admin_assign_enabled: true,
        trial_duration_3_enabled: true,
        trial_duration_5_enabled: true,
        trial_duration_7_enabled: true,
        trial_custom_enabled: true,
        trial_max_custom_days: 60,
        trial_requires_plan: true,
        trial_allow_repeat: false,
    });

    const [initialSettings, setInitialSettings] = useState(null);

    const fetchSettings = async () => {
        setLoading(true);
        try {
            const response = await apiConfig.get(adminApiBaseURL.TRIAL_SETTINGS);
            if (response?.data?.success) {
                const data = response.data.data;
                const normalized = {
                    trial_self_service_enabled: !!data.trial_self_service_enabled,
                    trial_admin_assign_enabled: !!data.trial_admin_assign_enabled,
                    trial_duration_3_enabled: !!data.trial_duration_3_enabled,
                    trial_duration_5_enabled: !!data.trial_duration_5_enabled,
                    trial_duration_7_enabled: !!data.trial_duration_7_enabled,
                    trial_custom_enabled: !!data.trial_custom_enabled,
                    trial_max_custom_days: Number(data.trial_max_custom_days) || 60,
                    trial_requires_plan: !!data.trial_requires_plan,
                    trial_allow_repeat: !!data.trial_allow_repeat,
                };
                setSettings(normalized);
                setInitialSettings(normalized);
            }
        } catch (error) {
            dispatch(
                addToast({
                    text: error?.response?.data?.message || "Failed to load trial settings.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchSettings();
    }, []);

    const handleChange = (field, value) => {
        setSettings((prev) => ({
            ...prev,
            [field]: value,
        }));
    };

    const isDirty = () => {
        if (!initialSettings) return false;
        return (
            settings.trial_self_service_enabled !== initialSettings.trial_self_service_enabled ||
            settings.trial_admin_assign_enabled !== initialSettings.trial_admin_assign_enabled ||
            settings.trial_duration_3_enabled !== initialSettings.trial_duration_3_enabled ||
            settings.trial_duration_5_enabled !== initialSettings.trial_duration_5_enabled ||
            settings.trial_duration_7_enabled !== initialSettings.trial_duration_7_enabled ||
            settings.trial_custom_enabled !== initialSettings.trial_custom_enabled ||
            settings.trial_max_custom_days !== initialSettings.trial_max_custom_days ||
            settings.trial_allow_repeat !== initialSettings.trial_allow_repeat
        );
    };

    const validateForm = () => {
        if (settings.trial_self_service_enabled) {
            if (
                !settings.trial_duration_3_enabled &&
                !settings.trial_duration_5_enabled &&
                !settings.trial_duration_7_enabled
            ) {
                dispatch(
                    addToast({
                        text: "At least one self-service trial duration (3, 5, or 7 days) must be enabled.",
                        type: toastType.ERROR,
                    })
                );
                return false;
            }
        }

        if (settings.trial_custom_enabled) {
            const days = Number(settings.trial_max_custom_days);
            if (isNaN(days) || days < 1 || days > 365) {
                dispatch(
                    addToast({
                        text: "Maximum custom days must be an integer between 1 and 365.",
                        type: toastType.ERROR,
                    })
                );
                return false;
            }
        }

        return true;
    };

    const handlePreSubmit = (e) => {
        e.preventDefault();
        if (!validateForm()) return;

        // If disabling self-service or admin assignment when previously enabled, confirm
        const disablingSelfService =
            initialSettings?.trial_self_service_enabled && !settings.trial_self_service_enabled;
        const disablingAdminAssign =
            initialSettings?.trial_admin_assign_enabled && !settings.trial_admin_assign_enabled;
        const enablingRepeatTrials =
            !initialSettings?.trial_allow_repeat && settings.trial_allow_repeat;

        if (disablingSelfService || disablingAdminAssign || enablingRepeatTrials) {
            let msg = "";
            if (disablingSelfService) {
                msg = "Disabling customer self-service trials will prevent all prospective and existing customers from initiating a free trial from the plan catalog.";
            } else if (disablingAdminAssign) {
                msg = "Disabling admin trial assignment will prevent administrators from manually provisioning free evaluation trials.";
            } else if (enablingRepeatTrials) {
                msg = "Enabling repeat trials will allow accounts that have already completed a free trial to start another self-service trial repeatedly.";
            }
            setPendingAction(msg);
            setConfirmModalOpen(true);
            return;
        }

        executeSave();
    };

    const executeSave = async () => {
        setSaving(true);
        setConfirmModalOpen(false);

        try {
            const payload = {
                trial_self_service_enabled: settings.trial_self_service_enabled,
                trial_admin_assign_enabled: settings.trial_admin_assign_enabled,
                trial_duration_3_enabled: settings.trial_duration_3_enabled,
                trial_duration_5_enabled: settings.trial_duration_5_enabled,
                trial_duration_7_enabled: settings.trial_duration_7_enabled,
                trial_custom_enabled: settings.trial_custom_enabled,
                trial_max_custom_days: Number(settings.trial_max_custom_days),
                trial_requires_plan: settings.trial_requires_plan,
                trial_allow_repeat: settings.trial_allow_repeat,
            };

            const response = await apiConfig.post(adminApiBaseURL.TRIAL_SETTINGS, payload);
            if (response?.data?.success) {
                const updated = response.data.data;
                const normalized = {
                    trial_self_service_enabled: !!updated.trial_self_service_enabled,
                    trial_admin_assign_enabled: !!updated.trial_admin_assign_enabled,
                    trial_duration_3_enabled: !!updated.trial_duration_3_enabled,
                    trial_duration_5_enabled: !!updated.trial_duration_5_enabled,
                    trial_duration_7_enabled: !!updated.trial_duration_7_enabled,
                    trial_custom_enabled: !!updated.trial_custom_enabled,
                    trial_max_custom_days: Number(updated.trial_max_custom_days) || 60,
                    trial_requires_plan: !!updated.trial_requires_plan,
                    trial_allow_repeat: !!updated.trial_allow_repeat,
                };
                setSettings(normalized);
                setInitialSettings(normalized);

                dispatch(
                    addToast({
                        text: "Trial settings saved successfully.",
                        type: toastType.SUCCESS,
                    })
                );
            }
        } catch (error) {
            dispatch(
                addToast({
                    text: error?.response?.data?.message || "Failed to update trial settings.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSaving(false);
        }
    };

    const handleReset = () => {
        if (initialSettings) {
            setSettings({ ...initialSettings });
        }
    };

    return (
        <MasterLayout>
            <TabTitle title="Trial Settings" />
            <div className="sm-settings-page">
                <div className="sm-settings-card">
                    <div className="sm-settings-card__body">
                        <div className="sm-admin-settings-layout">
                            <SettingSidebar />
                            <div className="flex-grow-1 min-w-0">
                                    <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 pb-4 border-bottom mb-4">
                                        <div>
                                            <h3 className="mb-1 text-dark fw-bold">
                                                <FontAwesomeIcon icon={faClock} className="text-primary me-2" />
                                                SaaS Trial Management Settings
                                            </h3>
                                            <p className="text-muted fs-7 mb-0">
                                                Configure global policies for customer self-service trials, administrator manual assignments, duration presets, and anti-abuse enforcement.
                                            </p>
                                        </div>
                                        <div className="d-flex gap-2 flex-shrink-0">
                                            <Button
                                                variant="secondary"
                                                size="sm"
                                                className="text-nowrap"
                                                onClick={handleReset}
                                                disabled={!isDirty() || saving || loading}
                                            >
                                                <FontAwesomeIcon icon={faRotateRight} className="me-1" />
                                                Reset
                                            </Button>
                                            <Button
                                                variant="primary"
                                                size="sm"
                                                className="text-nowrap"
                                                onClick={handlePreSubmit}
                                                disabled={!isDirty() || saving || loading}
                                            >
                                            {saving ? (
                                                <>
                                                    <Spinner animation="border" size="sm" className="me-1" />
                                                    Saving…
                                                </>
                                            ) : (
                                                <>
                                                    <FontAwesomeIcon icon={faSave} className="me-1" />
                                                    Save Changes
                                                </>
                                            )}
                                        </Button>
                                    </div>
                                </div>

                                {loading ? (
                                    <div className="text-center py-5">
                                        <Spinner animation="border" variant="primary" />
                                        <div className="text-muted mt-2">Loading trial settings…</div>
                                    </div>
                                ) : (
                                    <Form onSubmit={handlePreSubmit}>
                                        {/* Section A: Customer Self-Service Trials */}
                                        <Card className="border shadow-none mb-4">
                                            <Card.Header className="bg-light py-3">
                                                <div className="d-flex justify-content-between align-items-center w-100">
                                                    <div>
                                                        <h5 className="mb-0 fw-bold text-dark">
                                                            <FontAwesomeIcon icon={faUserCheck} className="text-success me-2" />
                                                            Customer Self-Service Trials
                                                        </h5>
                                                        <span className="text-muted fs-7">
                                                            Allow eligible customers to initiate free trials directly from the plan catalog.
                                                        </span>
                                                    </div>
                                                    <span className={`badge ${settings.trial_self_service_enabled ? "bg-success" : "bg-secondary"}`}>
                                                        {settings.trial_self_service_enabled ? "Active" : "Disabled"}
                                                    </span>
                                                </div>
                                            </Card.Header>
                                            <Card.Body>
                                                <Form.Check
                                                    type="switch"
                                                    id="trial_self_service_enabled"
                                                    label="Enable Customer Self-Service Free Trials"
                                                    checked={settings.trial_self_service_enabled}
                                                    onChange={(e) => handleChange("trial_self_service_enabled", e.target.checked)}
                                                    className="fw-semibold fs-6 mb-2"
                                                />
                                                <p className="text-muted fs-7 mb-0">
                                                    When enabled, customers can click "Start Free Trial" on plan cards. When disabled, self-service trial initiation endpoints reject customer requests with HTTP 422.
                                                </p>
                                            </Card.Body>
                                        </Card>

                                        {/* Section B: Admin Trial Assignment */}
                                        <Card className="border shadow-none mb-4">
                                            <Card.Header className="bg-light py-3">
                                                <div className="d-flex justify-content-between align-items-center w-100">
                                                    <div>
                                                        <h5 className="mb-0 fw-bold text-dark">
                                                            <FontAwesomeIcon icon={faUserTie} className="text-primary me-2" />
                                                            Administrator Trial Assignment
                                                        </h5>
                                                        <span className="text-muted fs-7">
                                                            Allow Super Admins to manually provision trials on behalf of tenant accounts.
                                                        </span>
                                                    </div>
                                                    <span className={`badge ${settings.trial_admin_assign_enabled ? "bg-primary" : "bg-secondary"}`}>
                                                        {settings.trial_admin_assign_enabled ? "Active" : "Disabled"}
                                                    </span>
                                                </div>
                                            </Card.Header>
                                            <Card.Body>
                                                <Form.Check
                                                    type="switch"
                                                    id="trial_admin_assign_enabled"
                                                    label="Enable Administrative Manual Trial Assignment"
                                                    checked={settings.trial_admin_assign_enabled}
                                                    onChange={(e) => handleChange("trial_admin_assign_enabled", e.target.checked)}
                                                    className="fw-semibold fs-6 mb-2"
                                                />
                                                <p className="text-muted fs-7 mb-0">
                                                    When enabled, Super Admins can assign trials with preset or custom durations from the Subscriptions management screen. When disabled, assignment requests are rejected on both frontend and backend.
                                                </p>
                                            </Card.Body>
                                        </Card>

                                        {/* Section C: Allowed Trial Durations */}
                                        <Card className="border shadow-none mb-4">
                                            <Card.Header className="bg-light py-3">
                                                <h5 className="mb-0 fw-bold text-dark">
                                                    <FontAwesomeIcon icon={faClock} className="text-info me-2" />
                                                    Allowed Trial Durations & Bounds
                                                </h5>
                                                <span className="text-muted fs-7">
                                                    Configure which duration options are offered to customers and bounds for custom administrator trials.
                                                </span>
                                            </Card.Header>
                                            <Card.Body>
                                                <div className="mb-4">
                                                    <label className="form-label fw-bold text-dark mb-2">
                                                        Self-Service Duration Presets (Offered to Customers):
                                                    </label>
                                                    <div className="d-flex flex-wrap gap-4">
                                                        <Form.Check
                                                            type="checkbox"
                                                            id="trial_duration_3_enabled"
                                                            label="3 Days (Short Trial)"
                                                            checked={settings.trial_duration_3_enabled}
                                                            onChange={(e) => handleChange("trial_duration_3_enabled", e.target.checked)}
                                                            disabled={!settings.trial_self_service_enabled}
                                                        />
                                                        <Form.Check
                                                            type="checkbox"
                                                            id="trial_duration_5_enabled"
                                                            label="5 Days (Standard Trial)"
                                                            checked={settings.trial_duration_5_enabled}
                                                            onChange={(e) => handleChange("trial_duration_5_enabled", e.target.checked)}
                                                            disabled={!settings.trial_self_service_enabled}
                                                        />
                                                        <Form.Check
                                                            type="checkbox"
                                                            id="trial_duration_7_enabled"
                                                            label="7 Days (Extended Trial)"
                                                            checked={settings.trial_duration_7_enabled}
                                                            onChange={(e) => handleChange("trial_duration_7_enabled", e.target.checked)}
                                                            disabled={!settings.trial_self_service_enabled}
                                                        />
                                                    </div>
                                                    <span className="text-muted fs-8 d-block mt-2">
                                                        * Existing active trials remain fully valid and will not be truncated if duration options change.
                                                    </span>
                                                </div>

                                                <hr />

                                                <Row className="align-items-center">
                                                    <Col md={6}>
                                                        <Form.Check
                                                            type="switch"
                                                            id="trial_custom_enabled"
                                                            label="Allow Custom Durations for Super Admins"
                                                            checked={settings.trial_custom_enabled}
                                                            onChange={(e) => handleChange("trial_custom_enabled", e.target.checked)}
                                                            className="fw-semibold"
                                                        />
                                                        <span className="text-muted fs-7 d-block mt-1">
                                                            Enables the "Custom Days" input in the Admin Assign Trial modal.
                                                        </span>
                                                    </Col>
                                                    <Col md={6}>
                                                        <Form.Group controlId="trial_max_custom_days">
                                                            <Form.Label className="fw-semibold text-dark">
                                                                Maximum Custom Trial Days Allowed:
                                                            </Form.Label>
                                                            <Form.Control
                                                                type="number"
                                                                min="1"
                                                                max="365"
                                                                value={settings.trial_max_custom_days}
                                                                onChange={(e) => handleChange("trial_max_custom_days", e.target.value)}
                                                                disabled={!settings.trial_custom_enabled}
                                                            />
                                                            <Form.Text className="text-muted fs-8">
                                                                Enforces upper bound on manual admin assignment (Default: 60 days).
                                                            </Form.Text>
                                                        </Form.Group>
                                                    </Col>
                                                </Row>
                                            </Card.Body>
                                        </Card>

                                        {/* Section D: Anti-Abuse & Repeat Trial Policy */}
                                        <Card className="border shadow-none mb-4">
                                            <Card.Header className="bg-light py-3">
                                                <div className="d-flex justify-content-between align-items-center w-100">
                                                    <div>
                                                        <h5 className="mb-0 fw-bold text-dark">
                                                            <FontAwesomeIcon icon={faShieldHalved} className="text-warning me-2" />
                                                            Repeat Trial & Anti-Abuse Policy
                                                        </h5>
                                                        <span className="text-muted fs-7">
                                                            Enforce single-trial limits to prevent SaaS trial cycling abuse.
                                                        </span>
                                                    </div>
                                                    <span className={`badge ${settings.trial_allow_repeat ? "bg-warning text-dark" : "bg-success"}`}>
                                                        {settings.trial_allow_repeat ? "Repeat Allowed" : "Single Trial (Strict)"}
                                                    </span>
                                                </div>
                                            </Card.Header>
                                            <Card.Body>
                                                <Form.Check
                                                    type="switch"
                                                    id="trial_allow_repeat"
                                                    label="Allow Customers to Restart Repeat Free Trials"
                                                    checked={settings.trial_allow_repeat}
                                                    onChange={(e) => handleChange("trial_allow_repeat", e.target.checked)}
                                                    className="fw-semibold fs-6 mb-2"
                                                />
                                                <div className="alert alert-light border d-flex align-items-start mt-3 mb-0 py-3">
                                                    <FontAwesomeIcon
                                                        icon={settings.trial_allow_repeat ? faExclamationTriangle : faCheckCircle}
                                                        className={`me-3 mt-1 ${settings.trial_allow_repeat ? "text-warning" : "text-success"}`}
                                                    />
                                                    <div className="fs-7">
                                                        {settings.trial_allow_repeat ? (
                                                            <strong>Caution:</strong>
                                                        ) : (
                                                            <strong>Recommended Policy:</strong>
                                                        )}{" "}
                                                        {settings.trial_allow_repeat
                                                            ? "Repeat trials are enabled. Customers who have previously expired or used a free trial may start another trial at will."
                                                            : "Strict one-trial-per-account protection is active. Accounts with historical trial records cannot initiate new self-service trials. Super Admins retain the ability to manually override and assign trials when needed."}
                                                    </div>
                                                </div>
                                            </Card.Body>
                                        </Card>

                                        {/* Section E: Registration Trial Integration Notice */}
                                        <Card className="border border-info bg-light-info mb-4">
                                            <Card.Body className="py-3">
                                                <div className="d-flex align-items-center">
                                                    <FontAwesomeIcon icon={faInfoCircle} className="text-info fs-3 me-3" />
                                                    <div className="fs-7">
                                                        <strong className="text-dark">Automatic Registration Trial Notice:</strong>
                                                        <div className="text-muted mt-1">
                                                            Automatic trial assignment upon new user registration is configured per plan. To designate a plan as the default registration trial, navigate to{" "}
                                                            <Link to="/admin/plans" className="fw-bold text-primary">
                                                                Plans Management
                                                            </Link>{" "}
                                                            and enable <em>"Assign while register"</em> on the target plan.
                                                        </div>
                                                    </div>
                                                </div>
                                            </Card.Body>
                                        </Card>

                                        {/* Bottom Action Row */}
                                        <div className="d-flex justify-content-end gap-2 pt-3 border-top">
                                            <Button
                                                variant="secondary"
                                                onClick={handleReset}
                                                disabled={!isDirty() || saving}
                                            >
                                                Reset Changes
                                            </Button>
                                            <Button
                                                variant="primary"
                                                type="submit"
                                                disabled={!isDirty() || saving}
                                            >
                                                {saving ? "Saving Changes…" : "Save Trial Settings"}
                                            </Button>
                                        </div>
                                    </Form>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Confirmation Modal */}
            <Modal show={confirmModalOpen} onHide={() => setConfirmModalOpen(false)} centered>
                <Modal.Header closeButton>
                    <Modal.Title className="fw-bold">
                        <FontAwesomeIcon icon={faExclamationTriangle} className="text-warning me-2" />
                        Confirm Policy Change
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="fs-6 text-dark mb-0">{pendingAction}</p>
                    <div className="alert alert-warning mt-3 mb-0 py-2 fs-7">
                        Are you sure you want to apply these changes to the global SaaS trial configuration?
                    </div>
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setConfirmModalOpen(false)}>
                        Cancel
                    </Button>
                    <Button variant="warning" onClick={executeSave} disabled={saving}>
                        {saving ? "Applying…" : "Confirm & Save"}
                    </Button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

export default TrialSettings;
