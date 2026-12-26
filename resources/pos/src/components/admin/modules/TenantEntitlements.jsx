import React, { useCallback, useEffect, useMemo, useState } from "react";
import { useDispatch } from "react-redux";
import { Button, Card, Col, Form, Modal, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faLayerGroup,
    faPlus,
    faShieldHalved,
    faSyncAlt,
    faTrash,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import { addToast } from "../../../store/action/toastAction";
import { toastType } from "../../../constants";
import ThemedSelect from "../../../shared/select/ThemedSelect";
import ThemedConfirmModal from "../../../shared/components/ThemedConfirmModal";
import StockMateDatePicker from "../../../shared/date-picker/StockMateDatePicker";
import {
    deleteTenantEntitlement,
    fetchEntitlementAuditLogs,
    fetchSaasFeatures,
    fetchTenantEntitlements,
    saveTenantEntitlement,
} from "./saasRegistryApi";

const emptyOverrideForm = {
    owner_user_id: "",
    tenant_id: "",
    feature_id: "",
    override_mode: "enable",
    limit_value: "",
    expires_at: "",
    reason: "",
};

const TenantEntitlements = () => {
    const dispatch = useDispatch();
    const [overrides, setOverrides] = useState([]);
    const [owners, setOwners] = useState([]);
    const [stores, setStores] = useState([]);
    const [features, setFeatures] = useState([]);
    const [auditLogs, setAuditLogs] = useState([]);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [showModal, setShowModal] = useState(false);
    const [form, setForm] = useState(emptyOverrideForm);
    const [confirmDeleteId, setConfirmDeleteId] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const loadAll = useCallback(async () => {
        setLoading(true);
        try {
            const [entRes, featRes, logRes] = await Promise.all([
                fetchTenantEntitlements(),
                fetchSaasFeatures(),
                fetchEntitlementAuditLogs(1, 20),
            ]);
            const entData = entRes?.data?.data || {};
            setOverrides(entData.overrides || []);
            setOwners(entData.owners || []);
            setStores(entData.stores || []);
            setFeatures(featRes?.data?.data || []);
            setAuditLogs(logRes?.data?.data?.data || []);
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to load tenant entitlements.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setLoading(false);
        }
    }, [dispatch]);

    useEffect(() => {
        loadAll();
    }, [loadAll]);

    const filteredStores = useMemo(() => {
        if (!form.owner_user_id) return stores;
        return stores.filter((s) => String(s.user_id) === String(form.owner_user_id));
    }, [stores, form.owner_user_id]);

    const openCreateModal = () => {
        setForm({
            ...emptyOverrideForm,
            owner_user_id: owners[0]?.id || "",
            feature_id: features[0]?.id || "",
        });
        setShowModal(true);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            await saveTenantEntitlement({
                owner_user_id: Number(form.owner_user_id),
                tenant_id: form.tenant_id || null,
                feature_id: Number(form.feature_id),
                override_mode: form.override_mode,
                limit_value: form.override_mode === "limit" && form.limit_value !== ""
                    ? Number(form.limit_value)
                    : null,
                expires_at: form.expires_at || null,
                reason: form.reason || null,
            });
            dispatch(addToast({ text: "Tenant entitlement override saved." }));
            setShowModal(false);
            loadAll();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to save override.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async () => {
        if (!confirmDeleteId) return;
        setDeleting(true);
        try {
            await deleteTenantEntitlement(confirmDeleteId);
            dispatch(addToast({ text: "Override removed." }));
            setConfirmDeleteId(null);
            loadAll();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to remove override.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setDeleting(false);
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Tenant Entitlements" />

            <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 className="fs-2 fw-bold text-gray-900 mb-1">
                        <FontAwesomeIcon icon={faLayerGroup} className="me-2 text-primary" />
                        Tenant Entitlement Overrides
                    </h1>
                    <p className="text-muted mb-0 fs-6">
                        Grant or restrict specific features per tenant owner or store with optional expiration dates.
                    </p>
                </div>
                <div className="d-flex gap-2">
                    <Button variant="outline-secondary" onClick={loadAll} disabled={loading}>
                        <FontAwesomeIcon icon={faSyncAlt} className={loading ? "fa-spin me-1" : "me-1"} />
                        Refresh
                    </Button>
                    <Button
                        variant="primary"
                        onClick={openCreateModal}
                        disabled={owners.length === 0 || features.length === 0}
                    >
                        <FontAwesomeIcon icon={faPlus} className="me-1" />
                        Add Override
                    </Button>
                </div>
            </div>

            <Card className="mb-4">
                <Card.Header className="py-3">
                    <h5 className="mb-0 fw-bold">Active & Scheduled Overrides</h5>
                </Card.Header>
                <Card.Body className="p-0">
                    <div className="table-responsive">
                        <table className="table align-middle mb-0 sm-role-matrix-table sm-sticky-action-table">
                            <thead>
                                <tr>
                                    <th>Tenant Owner</th>
                                    <th>Scope</th>
                                    <th>Feature / Module</th>
                                    <th>Mode</th>
                                    <th>Expires</th>
                                    <th>Reason</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {loading ? (
                                    <tr>
                                        <td colSpan={7} className="text-center py-5 text-muted">
                                            Loading overrides...
                                        </td>
                                    </tr>
                                ) : overrides.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="text-center py-5 text-muted">
                                            No tenant entitlement overrides configured yet.
                                        </td>
                                    </tr>
                                ) : (
                                    overrides.map((ov) => (
                                        <tr key={ov.id}>
                                            <td>
                                                <div className="fw-semibold">
                                                    {ov.owner ? `${ov.owner.first_name} ${ov.owner.last_name}` : `Owner #${ov.owner_user_id}`}
                                                </div>
                                                <div className="text-muted fs-7">{ov.owner?.email}</div>
                                            </td>
                                            <td>
                                                {ov.tenant_id ? (
                                                    <code className="sm-sadmin-code-pill">Store {ov.tenant_id}</code>
                                                ) : (
                                                    <span className="badge bg-light text-dark border">All Stores</span>
                                                )}
                                            </td>
                                            <td>
                                                <div className="fw-semibold">{ov.feature?.name || ov.module?.name}</div>
                                                <code className="sm-sadmin-code-pill">
                                                    {ov.feature?.key || ov.module?.key}
                                                </code>
                                            </td>
                                            <td>
                                                <span
                                                    className={`badge ${
                                                        ov.override_mode === "enable"
                                                            ? "bg-success text-white"
                                                            : ov.override_mode === "disable"
                                                                ? "bg-danger text-white"
                                                                : "bg-info text-white"
                                                    } text-uppercase`}
                                                >
                                                    {ov.override_mode}
                                                </span>
                                            </td>
                                            <td>
                                                {ov.expires_at ? (
                                                    <span>{String(ov.expires_at).slice(0, 10)}</span>
                                                ) : (
                                                    <span className="text-muted fs-7">Never</span>
                                                )}
                                            </td>
                                            <td className="text-muted fs-7">{ov.reason || "—"}</td>
                                            <td className="text-end">
                                                <Button
                                                    variant="outline-danger"
                                                    size="sm"
                                                    onClick={() => setConfirmDeleteId(ov.id)}
                                                    aria-label="Delete override"
                                                >
                                                    <FontAwesomeIcon icon={faTrash} />
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card.Body>
            </Card>

            <Card>
                <Card.Header className="py-3 d-flex align-items-center gap-2">
                    <FontAwesomeIcon icon={faShieldHalved} className="text-primary" />
                    <h5 className="mb-0 fw-bold">Immutable Entitlement Audit Log</h5>
                </Card.Header>
                <Card.Body className="p-0">
                    <div className="table-responsive">
                        <table className="table align-middle mb-0 sm-role-matrix-table">
                            <thead>
                                <tr>
                                    <th>Action</th>
                                    <th>Target</th>
                                    <th>Actor</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                {auditLogs.length === 0 ? (
                                    <tr>
                                        <td colSpan={4} className="text-center py-4 text-muted">
                                            No entitlement audit events recorded yet.
                                        </td>
                                    </tr>
                                ) : (
                                    auditLogs.map((log) => (
                                        <tr key={log.id}>
                                            <td>
                                                <code className="sm-sadmin-code-pill">{log.action}</code>
                                            </td>
                                            <td>
                                                {log.target_type} #{log.target_id}
                                            </td>
                                            <td>
                                                {log.actor
                                                    ? `${log.actor.first_name} ${log.actor.last_name}`
                                                    : `User #${log.actor_user_id || "system"}`}
                                            </td>
                                            <td className="text-muted fs-7">
                                                {log.created_at ? String(log.created_at).replace("T", " ").slice(0, 19) : "—"}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </Card.Body>
            </Card>

            <Modal show={showModal} onHide={() => setShowModal(false)} centered dialogClassName="sm-sadmin-modal">
                <Form onSubmit={handleSubmit}>
                    <Modal.Header closeButton>
                        <Modal.Title>Add Tenant Entitlement Override</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Form.Group className="mb-3">
                            <Form.Label>Tenant Owner</Form.Label>
                            <ThemedSelect
                                value={String(form.owner_user_id)}
                                isSearchable
                                onChange={(val) =>
                                    setForm({ ...form, owner_user_id: val, tenant_id: "" })
                                }
                                options={owners.map((owner) => ({
                                    value: String(owner.id),
                                    label: `${owner.first_name} ${owner.last_name} (${owner.email})`,
                                }))}
                            />
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Store Scope (Optional)</Form.Label>
                            <ThemedSelect
                                value={form.tenant_id}
                                onChange={(val) => setForm({ ...form, tenant_id: val })}
                                options={[
                                    { value: "", label: "All stores owned by tenant" },
                                    ...filteredStores.map((st) => ({
                                        value: String(st.tenant_id),
                                        label: `${st.name} (${st.tenant_id})`,
                                    })),
                                ]}
                            />
                        </Form.Group>
                        <Row className="g-3 mb-3">
                            <Col sm={7}>
                                <Form.Group>
                                    <Form.Label>Feature</Form.Label>
                                    <ThemedSelect
                                        value={String(form.feature_id)}
                                        isSearchable
                                        onChange={(val) => setForm({ ...form, feature_id: val })}
                                        options={features.map((feat) => ({
                                            value: String(feat.id),
                                            label: `${feat.name} (${feat.key})`,
                                        }))}
                                    />
                                </Form.Group>
                            </Col>
                            <Col sm={5}>
                                <Form.Group>
                                    <Form.Label>Mode</Form.Label>
                                    <ThemedSelect
                                        value={form.override_mode}
                                        isSearchable={false}
                                        onChange={(val) => setForm({ ...form, override_mode: val })}
                                        options={[
                                            { value: "enable", label: "Force Enable" },
                                            { value: "disable", label: "Force Disable" },
                                            { value: "limit", label: "Custom Limit" },
                                        ]}
                                    />
                                </Form.Group>
                            </Col>
                        </Row>
                        {form.override_mode === "limit" && (
                            <Form.Group className="mb-3">
                                <Form.Label>Limit Value (-1 for unlimited)</Form.Label>
                                <Form.Control
                                    type="number"
                                    min="-1"
                                    max="100000"
                                    value={form.limit_value}
                                    onChange={(e) => setForm({ ...form, limit_value: e.target.value })}
                                    required
                                />
                            </Form.Group>
                        )}
                        <Form.Group className="mb-3">
                            <Form.Label htmlFor="override-expires-at">Expires At (Optional)</Form.Label>
                            <StockMateDatePicker
                                id="override-expires-at"
                                value={form.expires_at}
                                onChange={(val) => setForm({ ...form, expires_at: val })}
                            />
                        </Form.Group>
                        <Form.Group>
                            <Form.Label>Reason</Form.Label>
                            <Form.Control
                                type="text"
                                placeholder="e.g. Enterprise pilot grant"
                                value={form.reason}
                                onChange={(e) => setForm({ ...form, reason: e.target.value })}
                            />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)}>
                            Cancel
                        </Button>
                        <Button variant="primary" type="submit" disabled={saving}>
                            {saving ? "Saving..." : "Save Override"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <ThemedConfirmModal
                show={Boolean(confirmDeleteId)}
                onHide={() => setConfirmDeleteId(null)}
                onConfirm={handleDelete}
                loading={deleting}
                variant="danger"
                title="Remove Entitlement Override"
                message="Are you sure you want to remove this tenant entitlement override? The tenant will immediately revert to their subscription plan's default entitlement."
                confirmLabel="Remove Override"
            />
        </MasterLayout>
    );
};

export default TenantEntitlements;
