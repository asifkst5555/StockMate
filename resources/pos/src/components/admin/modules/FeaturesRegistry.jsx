import React, { useCallback, useEffect, useMemo, useState } from "react";
import { useDispatch } from "react-redux";
import { Button, Card, Col, Form, Modal, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faEdit,
    faLink,
    faPlus,
    faSearch,
    faSliders,
    faSyncAlt,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import { addToast } from "../../../store/action/toastAction";
import { toastType } from "../../../constants";
import ThemedSelect from "../../../shared/select/ThemedSelect";
import {
    createSaasFeature,
    fetchSaasFeatures,
    fetchSaasModules,
    syncSaasFeatureDependencies,
    toggleSaasFeature,
    updateSaasFeature,
} from "./saasRegistryApi";

const emptyFeatureForm = {
    module_id: "",
    key: "",
    name: "",
    description: "",
    legacy_plan_feature_column: "",
    is_active: true,
    sort_order: 10,
};

const FeaturesRegistry = () => {
    const dispatch = useDispatch();
    const [features, setFeatures] = useState([]);
    const [modules, setModules] = useState([]);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [search, setSearch] = useState("");
    const [moduleFilter, setModuleFilter] = useState("all");
    const [showModal, setShowModal] = useState(false);
    const [editingFeature, setEditingFeature] = useState(null);
    const [form, setForm] = useState(emptyFeatureForm);

    const [depModalFeature, setDepModalFeature] = useState(null);
    const [selectedDepIds, setSelectedDepIds] = useState([]);

    const loadAll = useCallback(async () => {
        setLoading(true);
        try {
            const [featRes, modRes] = await Promise.all([
                fetchSaasFeatures(),
                fetchSaasModules(),
            ]);
            setFeatures(featRes?.data?.data || []);
            setModules(modRes?.data?.data || []);
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to load features.",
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

    const filteredFeatures = useMemo(() => {
        const q = search.trim().toLowerCase();
        return features.filter((feat) => {
            if (moduleFilter !== "all" && String(feat.module_id) !== String(moduleFilter)) {
                return false;
            }
            if (!q) return true;
            return (
                (feat.name || "").toLowerCase().includes(q) ||
                (feat.key || "").toLowerCase().includes(q) ||
                (feat.module?.name || "").toLowerCase().includes(q)
            );
        });
    }, [features, search, moduleFilter]);

    const stats = useMemo(() => {
        return {
            total: features.length,
            active: features.filter((f) => f.is_active).length,
            withDeps: features.filter((f) => (f.dependencies?.length || 0) > 0).length,
            legacyMapped: features.filter((f) => Boolean(f.legacy_plan_feature_column)).length,
        };
    }, [features]);

    const openCreateModal = () => {
        setEditingFeature(null);
        setForm({
            ...emptyFeatureForm,
            module_id: modules[0]?.id || "",
            sort_order: (features.length + 1) * 10,
        });
        setShowModal(true);
    };

    const openEditModal = (feat) => {
        setEditingFeature(feat);
        setForm({
            module_id: feat.module_id,
            key: feat.key,
            name: feat.name,
            description: feat.description || "",
            legacy_plan_feature_column: feat.legacy_plan_feature_column || "",
            is_active: Boolean(feat.is_active),
            sort_order: feat.sort_order ?? 10,
        });
        setShowModal(true);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            const payload = {
                module_id: Number(form.module_id),
                name: form.name,
                description: form.description || null,
                legacy_plan_feature_column: form.legacy_plan_feature_column || null,
                is_active: form.is_active,
                sort_order: Number(form.sort_order) || 0,
            };
            if (editingFeature) {
                await updateSaasFeature(editingFeature.id, payload);
                dispatch(addToast({ text: "Feature updated successfully." }));
            } else {
                await createSaasFeature({ ...payload, key: form.key });
                dispatch(addToast({ text: "Feature created successfully." }));
            }
            setShowModal(false);
            loadAll();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to save feature.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSaving(false);
        }
    };

    const handleToggle = async (feat) => {
        try {
            await toggleSaasFeature(feat.id);
            dispatch(addToast({ text: `Feature "${feat.name}" status updated.` }));
            loadAll();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Unable to toggle feature.",
                    type: toastType.ERROR,
                })
            );
        }
    };

    const openDependencyModal = (feat) => {
        setDepModalFeature(feat);
        setSelectedDepIds((feat.dependencies || []).map((d) => d.id));
    };

    const toggleDepId = (id) => {
        setSelectedDepIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    };

    const saveDependencies = async () => {
        if (!depModalFeature) return;
        setSaving(true);
        try {
            await syncSaasFeatureDependencies(depModalFeature.id, selectedDepIds);
            dispatch(addToast({ text: "Dependencies updated successfully." }));
            setDepModalFeature(null);
            loadAll();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Circular or invalid dependency.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSaving(false);
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Feature Registry" />

            <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 className="fs-2 fw-bold text-gray-900 mb-1">
                        <FontAwesomeIcon icon={faSliders} className="me-2 text-primary" />
                        Feature Flags & Dependencies
                    </h1>
                    <p className="text-muted mb-0 fs-6">
                        Manage granular SaaS features, legacy plan flag mappings, and prerequisite dependencies.
                    </p>
                </div>
                <div className="d-flex gap-2">
                    <Button variant="outline-secondary" onClick={loadAll} disabled={loading}>
                        <FontAwesomeIcon icon={faSyncAlt} className={loading ? "fa-spin me-1" : "me-1"} />
                        Refresh
                    </Button>
                    <Button variant="primary" onClick={openCreateModal} disabled={modules.length === 0}>
                        <FontAwesomeIcon icon={faPlus} className="me-1" />
                        Add Feature
                    </Button>
                </div>
            </div>

            <Row className="g-4 mb-4">
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-primary">
                        <div>
                            <h2 className="fw-normal text-white mb-1">Total Features</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.total}</h2>
                        </div>
                        <FontAwesomeIcon icon={faSliders} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-emerald">
                        <div>
                            <h2 className="fw-normal text-white mb-1">Active Flags</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.active}</h2>
                        </div>
                        <FontAwesomeIcon icon={faSliders} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-amber">
                        <div>
                            <h2 className="fw-normal text-white mb-1">With Dependencies</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.withDeps}</h2>
                        </div>
                        <FontAwesomeIcon icon={faLink} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-slate">
                        <div>
                            <h2 className="fw-normal text-white mb-1">Legacy Mapped</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.legacyMapped}</h2>
                        </div>
                        <FontAwesomeIcon icon={faSliders} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
            </Row>

            <Card>
                <Card.Header className="d-flex flex-wrap justify-content-between align-items-center gap-3 py-4">
                    <div className="position-relative" style={{ minWidth: "260px", flex: "1 1 260px", maxWidth: "380px" }}>
                        <Form.Control
                            type="search"
                            placeholder="Search features by name, key, or module..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="ps-8"
                        />
                        <FontAwesomeIcon
                            icon={faSearch}
                            className="position-absolute text-muted"
                            style={{ left: "12px", top: "50%", transform: "translateY(-50%)" }}
                        />
                    </div>
                    <div style={{ minWidth: "220px" }}>
                        <ThemedSelect
                            value={moduleFilter}
                            onChange={(val) => setModuleFilter(val)}
                            options={[
                                { value: "all", label: "All Modules" },
                                ...modules.map((m) => ({ value: String(m.id), label: m.name })),
                            ]}
                        />
                    </div>
                </Card.Header>
                <Card.Body className="p-0">
                    <div className="table-responsive">
                        <table className="table align-middle mb-0 sm-role-matrix-table sm-sticky-action-table">
                            <thead>
                                <tr>
                                    <th>Feature</th>
                                    <th>Module</th>
                                    <th>Legacy Column</th>
                                    <th>Dependencies</th>
                                    <th>Status</th>
                                    <th className="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {loading ? (
                                    <tr>
                                        <td colSpan={6} className="text-center py-5 text-muted">
                                            Loading features...
                                        </td>
                                    </tr>
                                ) : filteredFeatures.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} className="text-center py-5 text-muted">
                                            No features matched your filter.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredFeatures.map((feat) => (
                                        <tr key={feat.id}>
                                            <td>
                                                <div className="fw-semibold text-gray-900">{feat.name}</div>
                                                <code className="sm-sadmin-code-pill">{feat.key}</code>
                                            </td>
                                            <td>
                                                <span className="badge sm-sadmin-orange-badge">
                                                    {feat.module?.name || "Unassigned"}
                                                </span>
                                            </td>
                                            <td>
                                                {feat.legacy_plan_feature_column ? (
                                                    <code className="sm-sadmin-code-pill">
                                                        {feat.legacy_plan_feature_column}
                                                    </code>
                                                ) : (
                                                    <span className="text-muted fs-7">None</span>
                                                )}
                                            </td>
                                            <td>
                                                {(feat.dependencies || []).length > 0 ? (
                                                    <div className="d-flex flex-wrap gap-1">
                                                        {feat.dependencies.map((d) => (
                                                            <span key={d.id} className="badge bg-light text-dark border">
                                                                {d.name}
                                                            </span>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    <span className="text-muted fs-7">None</span>
                                                )}
                                            </td>
                                            <td>
                                                <Form.Check
                                                    type="switch"
                                                    id={`feature-toggle-${feat.id}`}
                                                    checked={Boolean(feat.is_active)}
                                                    onChange={() => handleToggle(feat)}
                                                    label={feat.is_active ? "Active" : "Inactive"}
                                                />
                                            </td>
                                            <td className="text-end">
                                                <div className="d-inline-flex gap-2">
                                                    <Button
                                                        variant="outline-secondary"
                                                        size="sm"
                                                        onClick={() => openDependencyModal(feat)}
                                                    >
                                                        <FontAwesomeIcon icon={faLink} className="me-1" />
                                                        Deps
                                                    </Button>
                                                    <Button
                                                        variant="light"
                                                        size="sm"
                                                        onClick={() => openEditModal(feat)}
                                                    >
                                                        <FontAwesomeIcon icon={faEdit} className="me-1" />
                                                        Edit
                                                    </Button>
                                                </div>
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
                        <Modal.Title>{editingFeature ? "Edit Feature" : "Create Feature"}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Form.Group className="mb-3">
                            <Form.Label>Parent Module</Form.Label>
                            <ThemedSelect
                                value={String(form.module_id)}
                                onChange={(val) => setForm({ ...form, module_id: val })}
                                options={modules.map((m) => ({ value: String(m.id), label: m.name }))}
                            />
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Feature Key</Form.Label>
                            <Form.Control
                                type="text"
                                required
                                disabled={Boolean(editingFeature)}
                                placeholder="e.g. pos_management"
                                value={form.key}
                                onChange={(e) => setForm({ ...form, key: e.target.value })}
                            />
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Display Name</Form.Label>
                            <Form.Control
                                type="text"
                                required
                                value={form.name}
                                onChange={(e) => setForm({ ...form, name: e.target.value })}
                            />
                        </Form.Group>
                        <Row className="g-3 mb-3">
                            <Col sm={7}>
                                <Form.Group>
                                    <Form.Label>Legacy plan_features Column</Form.Label>
                                    <Form.Control
                                        type="text"
                                        placeholder="Optional"
                                        value={form.legacy_plan_feature_column}
                                        onChange={(e) =>
                                            setForm({ ...form, legacy_plan_feature_column: e.target.value })
                                        }
                                    />
                                </Form.Group>
                            </Col>
                            <Col sm={5}>
                                <Form.Group>
                                    <Form.Label>Sort Order</Form.Label>
                                    <Form.Control
                                        type="number"
                                        min={0}
                                        value={form.sort_order}
                                        onChange={(e) => setForm({ ...form, sort_order: e.target.value })}
                                    />
                                </Form.Group>
                            </Col>
                        </Row>
                        <Form.Group className="mb-3">
                            <Form.Label>Description</Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={2}
                                value={form.description}
                                onChange={(e) => setForm({ ...form, description: e.target.value })}
                            />
                        </Form.Group>
                        <Form.Check
                            type="switch"
                            id="feature-form-active"
                            label="Active"
                            checked={form.is_active}
                            onChange={(e) => setForm({ ...form, is_active: e.target.checked })}
                        />
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)}>
                            Cancel
                        </Button>
                        <Button variant="primary" type="submit" disabled={saving}>
                            {saving ? "Saving..." : "Save Feature"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <Modal show={Boolean(depModalFeature)} onHide={() => setDepModalFeature(null)} centered dialogClassName="sm-sadmin-modal">
                <Modal.Header closeButton>
                    <Modal.Title>
                        Dependencies for {depModalFeature?.name}
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="text-muted fs-7 mb-3">
                        Select prerequisite features required for this feature to resolve as enabled. Circular dependencies are rejected automatically.
                    </p>
                    <div className="d-flex flex-column gap-2">
                        {features
                            .filter((f) => f.id !== depModalFeature?.id)
                            .map((f) => (
                                <Form.Check
                                    key={f.id}
                                    type="checkbox"
                                    id={`dep-check-${f.id}`}
                                    checked={selectedDepIds.includes(f.id)}
                                    onChange={() => toggleDepId(f.id)}
                                    label={`${f.name} (${f.key})`}
                                />
                            ))}
                    </div>
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setDepModalFeature(null)}>
                        Cancel
                    </Button>
                    <Button variant="primary" onClick={saveDependencies} disabled={saving}>
                        {saving ? "Saving..." : "Save Dependencies"}
                    </Button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

export default FeaturesRegistry;
