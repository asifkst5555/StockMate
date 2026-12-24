import React, { useEffect, useState, useCallback } from "react";
import { useSelector, useDispatch } from "react-redux";
import { Modal, Button, Form, Spinner } from "react-bootstrap";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faSliders,
    faLock,
    faEye,
    faCheck,
    faRotateLeft,
    faFloppyDisk,
    faStore,
    faInfoCircle,
    faDesktop,
    faMobileScreen,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import apiConfig from "../../config/apiConfig";
import ThemedSelect from "../../shared/select/ThemedSelect";
import { fetchStore } from "../../store/action/storeAction";
import { addToast } from "../../store/action/toastAction";
import { toastType } from "../../constants";
import "./FormFieldSetting.css";

const AVAILABLE_FORMS = [
    { key: "customer", name: "Customer Form", category: "People & Parties", status: "active" },
    { key: "supplier", name: "Supplier Form", category: "People & Parties", status: "active" },
    { key: "product", name: "Product Form", category: "Catalog & Inventory", status: "active" },
    { key: "expense", name: "Expense Form", category: "Finance & Operations", status: "active" },
    { key: "warehouse", name: "Warehouse Form", category: "Warehouses & Logistics", status: "active" },
];

const FormFieldSetting = () => {
    const dispatch = useDispatch();
    const { stores } = useSelector((state) => state);

    const activeStore = stores?.find((s) => s?.attributes?.active) || stores?.[0];
    const [selectedStoreId, setSelectedStoreId] = useState("");
    const [activeFormKey, setActiveFormKey] = useState("customer");
    const [isLoading, setIsLoading] = useState(true);
    const [isSaving, setIsSaving] = useState(false);
    const [fields, setFields] = useState({});
    const [storeInfo, setStoreInfo] = useState(null);
    const [previewMode, setPreviewMode] = useState("desktop"); // 'desktop' or 'modal'
    const [showResetConfirm, setShowResetConfirm] = useState(false);

    // Initial store selection
    useEffect(() => {
        if (!stores || stores.length === 0) {
            dispatch(fetchStore(false));
        } else if (!selectedStoreId && activeStore?.id) {
            setSelectedStoreId(String(activeStore.id));
        }
    }, [stores, activeStore, selectedStoreId, dispatch]);

    // Fetch form configuration for selected store
    const loadConfiguration = useCallback(async () => {
        if (!selectedStoreId) return;
        setIsLoading(true);
        try {
            const res = await apiConfig.get(
                `form-field-settings?form_key=${activeFormKey}&store_id=${selectedStoreId}`
            );
            if (res?.data?.success) {
                setFields(res.data.data.fields || {});
                setStoreInfo(res.data.data.store);
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to load field settings",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setIsLoading(false);
        }
    }, [activeFormKey, selectedStoreId, dispatch]);

    useEffect(() => {
        if (selectedStoreId) {
            loadConfiguration();
        }
    }, [selectedStoreId, activeFormKey, loadConfiguration]);

    // Handle field property changes
    const handleToggleVisibility = (fieldKey) => {
        const field = fields[fieldKey];
        if (!field || field.is_protected) return;

        const newVisible = !field.is_visible;
        setFields((prev) => ({
            ...prev,
            [fieldKey]: {
                ...field,
                is_visible: newVisible,
                // If hiding field, auto-unrequire it
                is_required: newVisible ? field.is_required : false,
            },
        }));
    };

    const handleToggleRequired = (fieldKey) => {
        const field = fields[fieldKey];
        if (!field || field.is_protected || !field.is_visible) return;

        setFields((prev) => ({
            ...prev,
            [fieldKey]: {
                ...field,
                is_required: !field.is_required,
            },
        }));
    };

    const handleTextChange = (fieldKey, prop, value) => {
        setFields((prev) => ({
            ...prev,
            [fieldKey]: {
                ...prev[fieldKey],
                [prop]: value,
            },
        }));
    };

    // Save configuration
    const handleSave = async () => {
        if (!selectedStoreId) return;
        setIsSaving(true);
        try {
            const payload = {
                store_id: Number(selectedStoreId),
                form_key: activeFormKey,
                fields: Object.values(fields),
            };

            const res = await apiConfig.post("form-field-settings", payload);
            if (res?.data?.success) {
                setFields(res.data.data.fields || {});
                dispatch(
                    addToast({
                        text: `Form field settings saved successfully for ${storeInfo?.name || "this store"}`,
                        type: toastType.SUCCESS,
                    })
                );
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to save settings",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setIsSaving(false);
        }
    };

    // Reset configuration
    const handleReset = async () => {
        if (!selectedStoreId) return;
        setIsSaving(true);
        try {
            const res = await apiConfig.post("form-field-settings/reset", {
                store_id: Number(selectedStoreId),
                form_key: activeFormKey,
            });
            if (res?.data?.success) {
                setFields(res.data.data.fields || {});
                setShowResetConfirm(false);
                dispatch(
                    addToast({
                        text: "Form field settings reset to system defaults",
                        type: toastType.SUCCESS,
                    })
                );
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to reset settings",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setIsSaving(false);
        }
    };

    const fieldList = Object.values(fields);

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Form Field Settings | StockMate POS" />

            <div className="ffs-container">
                {/* Header Card */}
                <div className="ffs-header">
                    <div className="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <div className="d-flex align-items-center gap-2 mb-1">
                                <h4 className="mb-0 fw-bold text-dark">Dynamic Form Field Settings</h4>
                                <span className="ffs-store-badge">
                                    <FontAwesomeIcon icon={faStore} className="me-1" />
                                    {storeInfo?.name || `Store #${selectedStoreId}`}
                                </span>
                            </div>
                            <p className="text-muted mb-0 fs-6">
                                Configure field visibility, mandatory requirements, and custom labels per store.
                            </p>
                        </div>

                        {/* Store Selector */}
                        <div className="d-flex align-items-center gap-2">
                            <label className="fw-semibold text-secondary mb-0">Store:</label>
                            <div style={{ minWidth: "220px" }}>
                                <ThemedSelect
                                    size="sm"
                                    value={String(selectedStoreId || "")}
                                    onChange={(val) => setSelectedStoreId(val)}
                                    options={
                                        Array.isArray(stores)
                                            ? stores.map((s) => ({
                                                  value: String(s.id),
                                                  label: s?.attributes?.name || `Store #${s.id}`,
                                              }))
                                            : []
                                    }
                                />
                            </div>
                        </div>
                    </div>
                </div>

                {/* Form Navigation Tabs */}
                <div className="ffs-nav-tabs">
                    {AVAILABLE_FORMS.map((form) => {
                        const isActive = activeFormKey === form.key;
                        const isAvailable = form.status === "active";
                        return (
                            <button
                                key={form.key}
                                type="button"
                                className={`ffs-tab-btn ${isActive ? "active" : ""} ${
                                    !isAvailable ? "disabled" : ""
                                }`}
                                onClick={() => isAvailable && setActiveFormKey(form.key)}
                                title={!isAvailable ? "Module coming soon in next phase" : ""}
                            >
                                <FontAwesomeIcon icon={faSliders} />
                                <span>{form.name}</span>
                                {!isAvailable && (
                                    <span className="badge bg-secondary ms-1 fs-8">Planned</span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* Main Content Area */}
                {isLoading ? (
                    <div className="text-center py-5">
                        <Spinner animation="border" variant="warning" />
                        <p className="text-muted mt-2">Loading form configuration...</p>
                    </div>
                ) : (
                    <div className="row g-4">
                        {/* Left: Configuration Table */}
                        <div className="col-lg-7">
                            <div className="ffs-card mb-4">
                                <div className="ffs-card-header">
                                    <div>
                                        <h5 className="mb-0 fw-bold text-dark">
                                            {AVAILABLE_FORMS.find((f) => f.key === activeFormKey)?.name || "Form"} Fields
                                        </h5>
                                        <small className="text-muted">
                                            Manage which fields are displayed and required for this store.
                                        </small>
                                    </div>
                                    <div className="d-flex gap-2">
                                        <Button
                                            variant="outline-secondary"
                                            size="sm"
                                            className="ffs-btn-outline"
                                            onClick={() => setShowResetConfirm(true)}
                                            disabled={isSaving}
                                        >
                                            <FontAwesomeIcon icon={faRotateLeft} className="me-1" />
                                            Reset Defaults
                                        </Button>
                                        <Button
                                            size="sm"
                                            className="ffs-btn-primary"
                                            onClick={handleSave}
                                            disabled={isSaving}
                                        >
                                            {isSaving ? (
                                                <Spinner animation="border" size="sm" className="me-1" />
                                            ) : (
                                                <FontAwesomeIcon icon={faFloppyDisk} className="me-1" />
                                            )}
                                            Save Changes
                                        </Button>
                                    </div>
                                </div>

                                <div className="table-responsive">
                                    <table className="table ffs-table align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th style={{ width: "24%" }}>Field</th>
                                                <th style={{ width: "12%" }} className="text-center">Visible</th>
                                                <th style={{ width: "12%" }} className="text-center">Required</th>
                                                <th style={{ width: "26%" }}>Custom Label</th>
                                                <th style={{ width: "26%" }}>Help Text</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {fieldList.map((field) => {
                                                const isProtected = field.is_protected;
                                                return (
                                                    <tr key={field.field_key}>
                                                        <td>
                                                            <div className="fw-bold text-dark">
                                                                {field.label}
                                                            </div>
                                                            <div className="d-flex align-items-center gap-1 mt-1">
                                                                <span className="ffs-badge-type">{field.type}</span>
                                                                {isProtected && (
                                                                    <span className="ffs-badge-protected">
                                                                        <FontAwesomeIcon icon={faLock} />
                                                                        Protected
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </td>
                                                        <td className="text-center">
                                                            <label
                                                                className={`ffs-toggle-switch ${
                                                                    isProtected ? "disabled" : ""
                                                                }`}
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    checked={field.is_visible}
                                                                    disabled={isProtected}
                                                                    onChange={() =>
                                                                        handleToggleVisibility(field.field_key)
                                                                    }
                                                                />
                                                                <span className="ffs-slider" />
                                                            </label>
                                                        </td>
                                                        <td className="text-center">
                                                            <label
                                                                className={`ffs-toggle-switch ${
                                                                    isProtected || !field.is_visible
                                                                        ? "disabled"
                                                                        : ""
                                                                }`}
                                                            >
                                                                <input
                                                                    type="checkbox"
                                                                    checked={field.is_required}
                                                                    disabled={
                                                                        isProtected || !field.is_visible
                                                                    }
                                                                    onChange={() =>
                                                                        handleToggleRequired(field.field_key)
                                                                    }
                                                                />
                                                                <span className="ffs-slider" />
                                                            </label>
                                                        </td>
                                                        <td>
                                                            <input
                                                                type="text"
                                                                className="form-control form-control-sm"
                                                                placeholder={field.label}
                                                                value={field.custom_label || ""}
                                                                onChange={(e) =>
                                                                    handleTextChange(
                                                                        field.field_key,
                                                                        "custom_label",
                                                                        e.target.value
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                        <td>
                                                            <input
                                                                type="text"
                                                                className="form-control form-control-sm"
                                                                placeholder="Guidance text"
                                                                value={field.help_text || ""}
                                                                onChange={(e) =>
                                                                    handleTextChange(
                                                                        field.field_key,
                                                                        "help_text",
                                                                        e.target.value
                                                                    )
                                                                }
                                                            />
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="ffs-card-header justify-content-end bg-light py-2">
                                    <Button
                                        size="sm"
                                        className="ffs-btn-primary"
                                        onClick={handleSave}
                                        disabled={isSaving}
                                    >
                                        {isSaving ? (
                                            <Spinner animation="border" size="sm" className="me-1" />
                                        ) : (
                                            <FontAwesomeIcon icon={faFloppyDisk} className="me-1" />
                                        )}
                                        Save Changes
                                    </Button>
                                </div>
                            </div>
                        </div>

                        {/* Right: Live Interactive Form Preview */}
                        <div className="col-lg-5">
                            <div className="ffs-card sticky-top" style={{ top: "1rem" }}>
                                <div className="ffs-card-header">
                                    <div className="d-flex align-items-center gap-2">
                                        <FontAwesomeIcon icon={faEye} className="text-warning" />
                                        <h5 className="mb-0 fw-bold text-dark">Live Form Preview</h5>
                                    </div>
                                    <div className="btn-group btn-group-sm">
                                        <button
                                            type="button"
                                            className={`btn ${
                                                previewMode === "desktop"
                                                    ? "btn-dark text-white"
                                                    : "btn-outline-secondary"
                                            }`}
                                            onClick={() => setPreviewMode("desktop")}
                                        >
                                            <FontAwesomeIcon icon={faDesktop} className="me-1" />
                                            Admin
                                        </button>
                                        <button
                                            type="button"
                                            className={`btn ${
                                                previewMode === "modal"
                                                    ? "btn-dark text-white"
                                                    : "btn-outline-secondary"
                                            }`}
                                            onClick={() => setPreviewMode("modal")}
                                        >
                                            <FontAwesomeIcon icon={faMobileScreen} className="me-1" />
                                            {activeFormKey === "expense"
                                                ? "Expense Form"
                                                : activeFormKey === "warehouse"
                                                ? "Warehouse Form"
                                                : "POS Modal"}
                                        </button>
                                    </div>
                                </div>

                                <div className="ffs-card-body">
                                    <div className="alert alert-info py-2 px-3 mb-3 d-flex align-items-center gap-2 fs-7">
                                        <FontAwesomeIcon icon={faInfoCircle} />
                                        <span>
                                            Live preview shows exactly how cashiers in <strong>{storeInfo?.name}</strong> will see this form.
                                        </span>
                                    </div>

                                    <div className="ffs-preview-box">
                                        <div className="ffs-preview-mockup">
                                            <h6 className="fw-bold mb-3 border-bottom pb-2">
                                                {previewMode === "desktop"
                                                    ? `Create ${
                                                          activeFormKey === "supplier"
                                                              ? "Supplier"
                                                              : activeFormKey === "product"
                                                              ? "Product"
                                                              : activeFormKey === "expense"
                                                              ? "Expense"
                                                              : activeFormKey === "warehouse"
                                                              ? "Warehouse"
                                                              : "Customer"
                                                      } (Admin Form)`
                                                    : activeFormKey === "supplier"
                                                    ? "Supplier Preview"
                                                    : activeFormKey === "product"
                                                    ? "Product Preview"
                                                    : activeFormKey === "expense"
                                                    ? "Expense Form Preview"
                                                    : activeFormKey === "warehouse"
                                                    ? "Warehouse Form Preview"
                                                    : "Quick Customer (POS Modal)"}
                                            </h6>

                                            <div className="row g-3">
                                                {fieldList.map((field) => {
                                                    const isVisible = field.is_visible;
                                                    const isRequired = field.is_required;
                                                    const label = field.custom_label || field.label;

                                                    return (
                                                        <div
                                                            key={field.field_key}
                                                            className={`col-12 ${
                                                                !isVisible ? "ffs-preview-field-hidden" : ""
                                                            }`}
                                                        >
                                                            <label className="form-label mb-1 fw-semibold fs-7">
                                                                {label}:
                                                                {isRequired && (
                                                                    <span className="text-danger ms-1">*</span>
                                                                )}
                                                            </label>

                                                            {field.type === "textarea" ? (
                                                                <textarea
                                                                    className="form-control form-control-sm"
                                                                    rows="2"
                                                                    placeholder={`Enter ${label.toLowerCase()}...`}
                                                                    disabled
                                                                />
                                                            ) : field.type === "select" ? (
                                                                <select
                                                                    className="form-select form-select-sm"
                                                                    disabled
                                                                >
                                                                    <option>{`Select ${label.toLowerCase()}...`}</option>
                                                                </select>
                                                            ) : (
                                                                <input
                                                                    type={field.type === "date" ? "date" : field.type === "number" ? "number" : "text"}
                                                                    className="form-control form-control-sm"
                                                                    placeholder={`Enter ${label.toLowerCase()}...`}
                                                                    disabled
                                                                />
                                                            )}

                                                            {field.help_text && (
                                                                <small className="text-muted d-block mt-1 fs-8">
                                                                    {field.help_text}
                                                                </small>
                                                            )}
                                                        </div>
                                                    );
                                                })}

                                                {activeFormKey === "warehouse" && (
                                                    <div className="col-12">
                                                        <div className="p-2 rounded bg-light border fs-8 text-muted">
                                                            System-controlled fields always active: <strong>Parent Store</strong>, <strong>Warehouse Active</strong>, and <strong>POS Checkout Enabled</strong>.
                                                        </div>
                                                    </div>
                                                )}

                                                <div className="col-12 mt-3 pt-2 border-top text-end">
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-secondary me-2"
                                                        disabled
                                                    >
                                                        Cancel
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm ffs-btn-primary"
                                                        disabled
                                                    >
                                                        Save{" "}
                                                        {activeFormKey === "supplier"
                                                            ? "Supplier"
                                                            : activeFormKey === "product"
                                                            ? "Product"
                                                            : activeFormKey === "expense"
                                                            ? "Expense"
                                                            : activeFormKey === "warehouse"
                                                            ? "Warehouse"
                                                            : "Customer"}
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>

            {/* Reset Confirmation Modal */}
            <Modal
                show={showResetConfirm}
                onHide={() => setShowResetConfirm(false)}
                centered
            >
                <Modal.Header closeButton>
                    <Modal.Title className="fw-bold">Reset to System Defaults?</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="mb-0">
                        Are you sure you want to reset all field configurations for{" "}
                        <strong>{storeInfo?.name || "this store"}</strong> back to system defaults?
                        Any custom labels, visibility toggles, or requirements will be reverted.
                    </p>
                </Modal.Body>
                <Modal.Footer>
                    <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => setShowResetConfirm(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        variant="danger"
                        size="sm"
                        onClick={handleReset}
                        disabled={isSaving}
                    >
                        {isSaving ? "Resetting..." : "Confirm Reset"}
                    </Button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

export default FormFieldSetting;
