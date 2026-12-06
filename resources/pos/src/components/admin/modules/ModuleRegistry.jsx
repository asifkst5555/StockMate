import React, { useCallback, useEffect, useMemo, useState } from "react";
import { useDispatch } from "react-redux";
import { Button, Card, Col, Form, Modal, Row } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faCube,
    faEdit,
    faLock,
    faPlus,
    faSearch,
    faSyncAlt,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import { addToast } from "../../../store/action/toastAction";
import { toastType } from "../../../constants";
import ThemedSelect from "../../../shared/select/ThemedSelect";
import {
    createSaasModule,
    fetchSaasModules,
    toggleSaasModule,
    updateSaasModule,
} from "./saasRegistryApi";

const emptyForm = {
    key: "",
    name: "",
    category: "operations",
    description: "",
    is_core: false,
    is_active: true,
    sort_order: 10,
};

const ModuleRegistry = () => {
    const dispatch = useDispatch();
    const [modules, setModules] = useState([]);
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [search, setSearch] = useState("");
    const [categoryFilter, setCategoryFilter] = useState("all");
    const [showModal, setShowModal] = useState(false);
    const [editingModule, setEditingModule] = useState(null);
    const [form, setForm] = useState(emptyForm);

    const loadModules = useCallback(async () => {
        setLoading(true);
        try {
            const res = await fetchSaasModules();
            setModules(res?.data?.data || []);
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to load modules.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setLoading(false);
        }
    }, [dispatch]);

    useEffect(() => {
        loadModules();
    }, [loadModules]);

    const categories = useMemo(() => {
        const set = new Set(modules.map((m) => m.category || "general"));
        return ["all", ...Array.from(set)];
    }, [modules]);

    const filteredModules = useMemo(() => {
        const q = search.trim().toLowerCase();
        return modules.filter((mod) => {
            const matchesCat = categoryFilter === "all" || (mod.category || "general") === categoryFilter;
            if (!matchesCat) return false;
            if (!q) return true;
            return (
                (mod.name || "").toLowerCase().includes(q) ||
                (mod.key || "").toLowerCase().includes(q) ||
                (mod.description || "").toLowerCase().includes(q)
            );
        });
    }, [modules, search, categoryFilter]);

    const stats = useMemo(() => {
        const activeCount = modules.filter((m) => m.is_active).length;
        const coreCount = modules.filter((m) => m.is_core).length;
        const featureCount = modules.reduce((sum, m) => sum + (m.features?.length || 0), 0);
        return {
            total: modules.length,
            active: activeCount,
            core: coreCount,
            features: featureCount,
        };
    }, [modules]);

    const openCreateModal = () => {
        setEditingModule(null);
        setForm({ ...emptyForm, sort_order: (modules.length + 1) * 10 });
        setShowModal(true);
    };

    const openEditModal = (mod) => {
        setEditingModule(mod);
        setForm({
            key: mod.key,
            name: mod.name,
            category: mod.category || "general",
            description: mod.description || "",
            is_core: Boolean(mod.is_core),
            is_active: Boolean(mod.is_active),
            sort_order: mod.sort_order ?? 10,
        });
        setShowModal(true);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            if (editingModule) {
                await updateSaasModule(editingModule.id, {
                    name: form.name,
                    category: form.category,
                    description: form.description,
                    is_core: form.is_core,
                    is_active: form.is_active,
                    sort_order: Number(form.sort_order) || 0,
                });
                dispatch(addToast({ text: "Module updated successfully." }));
            } else {
                await createSaasModule({
                    ...form,
                    sort_order: Number(form.sort_order) || 0,
                });
                dispatch(addToast({ text: "Module created successfully." }));
            }
            setShowModal(false);
            loadModules();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to save module.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSaving(false);
        }
    };

    const handleToggle = async (mod) => {
        try {
            await toggleSaasModule(mod.id);
            dispatch(addToast({ text: `Module "${mod.name}" status updated.` }));
            loadModules();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Unable to toggle module.",
                    type: toastType.ERROR,
                })
            );
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Module Registry" />

            <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 className="fs-2 fw-bold text-gray-900 mb-1">
                        <FontAwesomeIcon icon={faCube} className="me-2 text-primary" />
                        SaaS Module Registry
                    </h1>
                    <p className="text-muted mb-0 fs-6">
                        Configure global platform modules, core locks, and active availability across tenants.
                    </p>
                </div>
                <div className="d-flex gap-2">
                    <Button variant="outline-secondary" onClick={loadModules} disabled={loading}>
                        <FontAwesomeIcon icon={faSyncAlt} className={loading ? "fa-spin me-1" : "me-1"} />
                        Refresh
                    </Button>
                    <Button variant="primary" onClick={openCreateModal}>
                        <FontAwesomeIcon icon={faPlus} className="me-1" />
                        Add Module
                    </Button>
                </div>
            </div>

            <Row className="g-4 mb-4">
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-primary">
                        <div>
                            <h2 className="fw-normal text-white mb-1">Total Modules</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.total}</h2>
                        </div>
                        <FontAwesomeIcon icon={faCube} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-emerald">
                        <div>
                            <h2 className="fw-normal text-white mb-1">Active Modules</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.active}</h2>
                        </div>
                        <FontAwesomeIcon icon={faCube} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-slate">
                        <div>
                            <h2 className="fw-normal text-white mb-1">Core Protected</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.core}</h2>
                        </div>
                        <FontAwesomeIcon icon={faLock} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
                <Col sm={6} xl={3}>
                    <div className="widget-card sm-sadmin-kpi-amber">
                        <div>
                            <h2 className="fw-normal text-white mb-1">Registered Features</h2>
                            <h2 className="fw-bold text-white mb-0">{stats.features}</h2>
                        </div>
                        <FontAwesomeIcon icon={faCube} className="dashboard-widget-icon text-white" />
                    </div>
                </Col>
            </Row>

            <Card>
                <Card.Header className="d-flex flex-wrap justify-content-between align-items-center gap-3 py-4">
                    <div className="position-relative" style={{ minWidth: "260px", flex: "1 1 260px", maxWidth: "380px" }}>
                        <Form.Control
                            type="search"
                            placeholder="Search modules by name or key..."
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
                    <div className="d-flex align-items-center gap-2" style={{ minWidth: "200px" }}>
                        <ThemedSelect
                            value={categoryFilter}
                            onChange={(val) => setCategoryFilter(val)}
                            className="w-100"
                            options={categories.map((cat) => ({
                                value: cat,
                                label: cat === "all" ? "All Categories" : cat,
                            }))}
                        />
                    </div>
                </Card.Header>
                <Card.Body className="p-0">
                    <div className="table-responsive">
                        <table className="table align-middle mb-0 sm-role-matrix-table sm-sticky-action-table">
                            <thead>
                                <tr>
                                    <th>Module</th>
                                    <th>Key</th>
                                    <th>Category</th>
                                    <th>Features</th>
                                    <th>Protection</th>
                                    <th>Status</th>
                                    <th className="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {loading ? (
                                    <tr>
                                        <td colSpan={7} className="text-center py-5 text-muted">
                                            Loading modules...
                                        </td>
                                    </tr>
                                ) : filteredModules.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="text-center py-5 text-muted">
                                            No modules matched your filter.
                                        </td>
                                    </tr>
                                ) : (
                                    filteredModules.map((mod) => (
                                        <tr key={mod.id}>
                                            <td>
                                                <div className="fw-semibold text-gray-900">{mod.name}</div>
                                                {mod.description && (
                                                    <div className="text-muted fs-7">{mod.description}</div>
                                                )}
                                            </td>
                                            <td>
                                                <code className="sm-sadmin-code-pill">{mod.key}</code>
                                            </td>
                                            <td>
                                                <span className="badge bg-light text-dark border text-capitalize">
                                                    {mod.category || "general"}
                                                </span>
                                            </td>
                                            <td>
                                                <span className="badge sm-sadmin-orange-badge">
                                                    {mod.features?.length || 0} features
                                                </span>
                                            </td>
                                            <td>
                                                {mod.is_core ? (
                                                    <span className="badge bg-dark text-white">
                                                        <FontAwesomeIcon icon={faLock} className="me-1" />
                                                        Core
                                                    </span>
                                                ) : (
                                                    <span className="text-muted fs-7">Optional</span>
                                                )}
                                            </td>
                                            <td>
                                                <Form.Check
                                                    type="switch"
                                                    id={`module-toggle-${mod.id}`}
                                                    checked={Boolean(mod.is_active)}
                                                    disabled={Boolean(mod.is_core && mod.is_active)}
                                                    title={
                                                        mod.is_core && mod.is_active
                                                            ? "Core modules cannot be deactivated"
                                                            : "Toggle module availability"
                                                    }
                                                    onChange={() => handleToggle(mod)}
                                                    label={mod.is_active ? "Active" : "Inactive"}
                                                />
                                            </td>
                                            <td className="text-end">
                                                <Button
                                                    variant="light"
                                                    size="sm"
                                                    onClick={() => openEditModal(mod)}
                                                    aria-label={`Edit ${mod.name}`}
                                                >
                                                    <FontAwesomeIcon icon={faEdit} className="me-1" />
                                                    Edit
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

            <Modal show={showModal} onHide={() => setShowModal(false)} centered dialogClassName="sm-sadmin-modal">
                <Form onSubmit={handleSubmit}>
                    <Modal.Header closeButton>
                        <Modal.Title>{editingModule ? "Edit Module" : "Create Module"}</Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <Form.Group className="mb-3">
                            <Form.Label>Module Key</Form.Label>
                            <Form.Control
                                type="text"
                                required
                                disabled={Boolean(editingModule)}
                                placeholder="e.g. multi_warehouse"
                                value={form.key}
                                onChange={(e) => setForm({ ...form, key: e.target.value })}
                            />
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Display Name</Form.Label>
                            <Form.Control
                                type="text"
                                required
                                placeholder="e.g. Multi-Warehouse Management"
                                value={form.name}
                                onChange={(e) => setForm({ ...form, name: e.target.value })}
                            />
                        </Form.Group>
                        <Row className="g-3 mb-3">
                            <Col sm={7}>
                                <Form.Group>
                                    <Form.Label>Category</Form.Label>
                                    <Form.Control
                                        type="text"
                                        value={form.category}
                                        onChange={(e) => setForm({ ...form, category: e.target.value })}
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
                        <div className="d-flex gap-4">
                            <Form.Check
                                type="switch"
                                id="module-form-core"
                                label="Core Module"
                                checked={form.is_core}
                                onChange={(e) => setForm({ ...form, is_core: e.target.checked })}
                            />
                            <Form.Check
                                type="switch"
                                id="module-form-active"
                                label="Active"
                                checked={form.is_active}
                                disabled={Boolean(editingModule?.is_core)}
                                onChange={(e) => setForm({ ...form, is_active: e.target.checked })}
                            />
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowModal(false)}>
                            Cancel
                        </Button>
                        <Button variant="primary" type="submit" disabled={saving}>
                            {saving ? "Saving..." : "Save Module"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </MasterLayout>
    );
};

export default ModuleRegistry;
