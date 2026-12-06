import React, { useCallback, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { Button, Card, Form, Spinner, Table } from "react-bootstrap-v5";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import apiConfig from "../../config/apiConfig";
import { useInteraction } from "../../shared/interaction/InteractionProvider";
import ThemedSelect from "../../shared/select/ThemedSelect";

const NotificationSettingsPage = () => {
    const { showNotification } = useInteraction();
    const [preferences, setPreferences] = useState([]);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);

    const loadPreferences = useCallback(async () => {
        setLoading(true);
        try {
            const res = await apiConfig.get("notification-preferences");
            setPreferences(res?.data?.data?.preferences || []);
        } catch (err) {
            showNotification({
                type: "error",
                message: err?.response?.data?.message || "Failed to load notification preferences.",
            });
        } finally {
            setLoading(false);
        }
    }, [showNotification]);

    useEffect(() => {
        loadPreferences();
    }, [loadPreferences]);

    const handleToggle = (category, field, checked) => {
        if (field === "push_enabled") {
            return;
        }
        setPreferences((prev) =>
            prev.map((p) => {
                if (p.category !== category) return p;
                if (field === "in_app_enabled" && p.locked) return p;
                return { ...p, [field]: checked };
            })
        );
    };

    const handleDigestChange = (category, value) => {
        setPreferences((prev) =>
            prev.map((p) => (p.category === category ? { ...p, digest_frequency: value } : p))
        );
    };

    const handleSave = async () => {
        setSaving(true);
        try {
            const res = await apiConfig.put("notification-preferences", { preferences });
            setPreferences(res?.data?.data?.preferences || preferences);
            showNotification({
                type: "success",
                message: "Notification preferences saved.",
            });
        } catch (err) {
            showNotification({
                type: "error",
                message: err?.response?.data?.message || "Failed to save notification preferences.",
            });
        } finally {
            setSaving(false);
        }
    };

    return (
        <MasterLayout>
            <TabTitle title="Notification Preferences" />
            <div className="container-fluid py-3">
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <div>
                        <h3 className="fw-bold mb-1">Notification Preferences</h3>
                        <p className="text-muted mb-0 fs-7">
                            Choose how you receive alerts across In-App, Email, and Browser Push channels.
                        </p>
                    </div>
                    <div className="d-flex gap-2">
                        <Link to="/user/notifications" className="btn btn-light btn-sm border">
                            Back to Notification Center
                        </Link>
                        <Button variant="primary" size="sm" disabled={saving || loading} onClick={handleSave}>
                            {saving ? "Saving..." : "Save Preferences"}
                        </Button>
                    </div>
                </div>

                <Card className="shadow-sm border-0">
                    <Card.Body className="p-0">
                        {loading ? (
                            <div className="p-5 text-center text-muted">
                                <Spinner animation="border" className="me-2" />
                                Loading preferences...
                            </div>
                        ) : (
                            <div className="table-responsive">
                                <Table hover className="mb-0 align-middle">
                                    <thead className="bg-light">
                                        <tr>
                                            <th className="ps-4">Category</th>
                                            <th className="text-center">In-App</th>
                                            <th className="text-center">Email</th>
                                            <th className="text-center">
                                                Browser Push{" "}
                                                <span className="badge bg-light text-muted border fw-normal ms-1">
                                                    Coming Soon
                                                </span>
                                            </th>
                                            <th>Delivery Frequency</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {preferences.map((pref) => (
                                            <tr key={pref.category}>
                                                <td className="ps-4">
                                                    <div className="fw-semibold text-gray-900">
                                                        {pref.label}
                                                        {pref.locked && (
                                                            <span className="badge bg-light-primary text-primary ms-2">
                                                                Required
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="text-muted fs-8">{pref.description}</div>
                                                </td>
                                                <td className="text-center">
                                                    <Form.Check
                                                        type="switch"
                                                        id={`inapp-${pref.category}`}
                                                        checked={Boolean(pref.in_app_enabled)}
                                                        disabled={Boolean(pref.locked)}
                                                        onChange={(e) =>
                                                            handleToggle(pref.category, "in_app_enabled", e.target.checked)
                                                        }
                                                    />
                                                </td>
                                                <td className="text-center">
                                                    <Form.Check
                                                        type="switch"
                                                        id={`email-${pref.category}`}
                                                        checked={Boolean(pref.email_enabled)}
                                                        onChange={(e) =>
                                                            handleToggle(pref.category, "email_enabled", e.target.checked)
                                                        }
                                                    />
                                                </td>
                                                <td className="text-center">
                                                    <Form.Check
                                                        type="switch"
                                                        id={`push-${pref.category}`}
                                                        checked={false}
                                                        disabled={true}
                                                        title="Browser Push delivery is coming soon"
                                                        onChange={() => {}}
                                                    />
                                                </td>
                                                <td style={{ width: 190 }}>
                                                    <ThemedSelect
                                                        size="sm"
                                                        isSearchable={false}
                                                        value="instant"
                                                        onChange={(val) =>
                                                            handleDigestChange(pref.category, val)
                                                        }
                                                        options={[
                                                            { value: "instant", label: "Instant" },
                                                            { value: "daily", label: "Daily Digest (Coming Soon)", isDisabled: true },
                                                            { value: "weekly", label: "Weekly Digest (Coming Soon)", isDisabled: true },
                                                        ]}
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>
                        )}
                    </Card.Body>
                </Card>
            </div>
        </MasterLayout>
    );
};

export default NotificationSettingsPage;
