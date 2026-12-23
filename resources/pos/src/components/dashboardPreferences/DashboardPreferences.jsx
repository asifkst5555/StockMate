import React, { useEffect, useMemo, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { Link } from "react-router-dom";
import { Button, Form, Modal, Spinner } from "react-bootstrap";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faArrowLeft,
    faCalendarAlt,
    faCheck,
    faEye,
    faFloppyDisk,
    faGaugeHigh,
    faLock,
    faPalette,
    faRotateLeft,
    faSliders,
    faStore,
    faWarehouse,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import ThemedSelect from "../../shared/select/ThemedSelect";
import { Permissions } from "../../constants";
import { getPermission } from "../../shared/sharedMethod";
import {
    DASHBOARD_DATE_RANGE_OPTIONS,
    resolvePresetDateRange,
} from "../../shared/datepicker/dateRangePresets";
import {
    fetchDashboardPreferences,
    resetDashboardPreferences,
    saveDashboardPreferences,
} from "../../store/action/dashboardPreferencesAction";
import {
    DEFAULT_DASHBOARD_PREFERENCES,
    DEFAULT_VISIBLE_WIDGETS,
} from "../../store/reducers/dashboardPreferencesReducer";
import "./DashboardPreferences.css";

const REFRESH_OPTIONS = [
    { value: 0, label: "Off (Manual Refresh Only)" },
    { value: 30, label: "Every 30 Seconds" },
    { value: 60, label: "Every 1 Minute" },
    { value: 300, label: "Every 5 Minutes" },
];

const WIDGET_ITEMS = [
    {
        key: "kpi_cards",
        label: "KPI Summary Cards",
        desc: "Sales, purchases, returns, cash collected, expenses, and profit summary cards.",
        requires: null,
    },
    {
        key: "category_shortcuts",
        label: "Store Banner & Category Shortcuts",
        desc: "Store hero banner and dynamic quick category cards.",
        requires: null,
    },
    {
        key: "profitability_chart",
        label: "Sales, Cost & Profit Analysis",
        desc: "FIFO cost of goods sold, gross profit, and net profit chart.",
        requires: "profit",
    },
    {
        key: "sales_chart",
        label: "Sales & Purchases Performance",
        desc: "Period sales vs. purchases chart and top products breakdown.",
        requires: null,
    },
    {
        key: "top_selling_products",
        label: "Top Selling Products & Customers",
        desc: "Top selling products table and top customers chart.",
        requires: null,
    },
    {
        key: "recent_sales",
        label: "Recent Sales",
        desc: "Latest sales transactions table.",
        requires: "sale",
    },
    {
        key: "stock_alerts",
        label: "Inventory & Low-Stock Alerts",
        desc: "Products at or below their configured stock alert threshold.",
        requires: null,
    },
];

const buildFormState = (prefs) => ({
    default_date_range: prefs?.default_date_range || "today",
    remember_last_date_range: Boolean(prefs?.remember_last_date_range),
    default_warehouse_id:
        prefs?.default_warehouse_id !== undefined && prefs?.default_warehouse_id !== null
            ? String(prefs.default_warehouse_id)
            : "all",
    remember_last_warehouse: Boolean(prefs?.remember_last_warehouse),
    auto_refresh_interval: Number(prefs?.auto_refresh_interval || 0),
    compare_previous_period: Boolean(prefs?.compare_previous_period),
    layout_density: prefs?.layout_density === "compact" ? "compact" : "comfortable",
    visible_widgets: {
        ...DEFAULT_VISIBLE_WIDGETS,
        ...(prefs?.visible_widgets || {}),
    },
});

const DashboardPreferences = () => {
    const dispatch = useDispatch();
    const { dashboardPreferences, allConfigData, loginUser, stores } = useSelector(
        (state) => state
    );

    const prefsState = dashboardPreferences || {};
    const prefs = prefsState.preferences || DEFAULT_DASHBOARD_PREFERENCES;
    const authorizedWarehouses = Array.isArray(prefsState.authorizedWarehouses)
        ? prefsState.authorizedWarehouses
        : [];
    const activeStore =
        prefsState.activeStore ||
        stores?.find((s) => s?.attributes?.active)?.attributes ||
        null;

    const [form, setForm] = useState(() => buildFormState(prefs));
    const [isDirty, setIsDirty] = useState(false);
    const [showResetModal, setShowResetModal] = useState(false);

    useEffect(() => {
        dispatch(fetchDashboardPreferences());
    }, [dispatch]);

    useEffect(() => {
        if (prefsState.isLoaded) {
            setForm(buildFormState(prefs));
            setIsDirty(false);
        }
    }, [prefsState.isLoaded, prefs]);

    const rolesRaw = Array.isArray(allConfigData?.roles)
        ? allConfigData.roles
        : [loginUser?.roles].filter(Boolean);
    const isPrivilegedRole = rolesRaw.some((r) =>
        ["admin", "superadmin"].includes(String(r).toLowerCase())
    );
    const canManageCustomization = Boolean(
        prefsState.capabilities?.can_manage_store_customization ||
            isPrivilegedRole ||
            getPermission(allConfigData?.permissions, Permissions.MANAGE_SETTING)
    );
    const canViewProfit = Boolean(
        prefsState.capabilities?.can_view_profit ||
            isPrivilegedRole ||
            getPermission(allConfigData?.permissions, Permissions.MANAGE_REPORTS)
    );
    const canViewSales = Boolean(
        prefsState.capabilities?.can_view_sales ||
            isPrivilegedRole ||
            getPermission(allConfigData?.permissions, Permissions.MANAGE_SALE)
    );

    const previewRange = useMemo(
        () => resolvePresetDateRange(form.default_date_range, prefsState.serverToday),
        [form.default_date_range, prefsState.serverToday]
    );

    const warehouseSelectOptions = useMemo(
        () => [
            { value: "all", label: "All Warehouses (Permitted)" },
            ...authorizedWarehouses.map((wh) => ({
                value: String(wh.id),
                label: wh.name,
            })),
        ],
        [authorizedWarehouses]
    );

    const updateField = (key, value) => {
        setForm((prev) => ({ ...prev, [key]: value }));
        setIsDirty(true);
    };

    const toggleWidget = (widgetKey) => {
        setForm((prev) => ({
            ...prev,
            visible_widgets: {
                ...prev.visible_widgets,
                [widgetKey]: !prev.visible_widgets[widgetKey],
            },
        }));
        setIsDirty(true);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        const payload = {
            default_date_range: form.default_date_range,
            remember_last_date_range: form.remember_last_date_range,
            default_warehouse_id:
                form.default_warehouse_id === "all" || !form.default_warehouse_id
                    ? "all"
                    : Number(form.default_warehouse_id),
            remember_last_warehouse: form.remember_last_warehouse,
            auto_refresh_interval: Number(form.auto_refresh_interval),
            compare_previous_period: form.compare_previous_period,
            layout_density: form.layout_density,
            visible_widgets: form.visible_widgets,
        };
        const res = await dispatch(saveDashboardPreferences(payload));
        if (res?.ok) {
            setIsDirty(false);
        }
    };

    const handleConfirmReset = async () => {
        const res = await dispatch(resetDashboardPreferences());
        setShowResetModal(false);
        if (res?.ok) {
            setIsDirty(false);
        }
    };

    const isWidgetPermitted = (requires) => {
        if (requires === "profit") return canViewProfit;
        if (requires === "sale") return canViewSales;
        return true;
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Dashboard Preferences | StockMate" />

            <div className="dp-container" data-testid="dashboard-preferences-page">
                {/* Compact Header matching Dashboard Customization */}
                <div className="dp-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div className="d-flex align-items-center gap-3">
                        <div className="p-2 bg-light-primary rounded-3 text-primary">
                            <FontAwesomeIcon icon={faSliders} className="fs-3" />
                        </div>
                        <div>
                            <div className="d-flex flex-wrap align-items-center gap-2">
                                <h4 className="fw-bold text-dark mb-0">Dashboard Preferences</h4>
                                <span className="dp-scope-badge">Personal Account</span>
                            </div>
                            <p className="text-muted small mb-0">
                                Configure your personal default date range, warehouse filter, layout density, and refresh behavior.
                            </p>
                        </div>
                    </div>

                    <div className="d-flex flex-wrap align-items-center gap-2 dp-header__actions">
                        <Link
                            to="/user/dashboard"
                            className="btn btn-outline-secondary btn-sm dp-btn-height px-3"
                            data-testid="back-to-dashboard-link"
                        >
                            <FontAwesomeIcon icon={faArrowLeft} />
                            <span>Back to Dashboard</span>
                        </Link>
                        {canManageCustomization && (
                            <Link
                                to="/user/dashboard-customization"
                                className="btn btn-outline-primary btn-sm dp-btn-height px-3"
                                data-testid="store-customization-link"
                            >
                                <FontAwesomeIcon icon={faPalette} />
                                <span>Store Customization</span>
                            </Link>
                        )}
                    </div>
                </div>

                {prefsState.isLoading && !prefsState.isLoaded ? (
                    <div className="dp-card text-center py-5" data-testid="preferences-loading">
                        <Spinner animation="border" variant="primary" />
                        <p className="text-muted small mt-2 mb-0">Loading dashboard preferences...</p>
                    </div>
                ) : (
                    <Form onSubmit={handleSubmit}>
                        <div className="dp-grid">
                            {/* Left Column: Date Range, Warehouse, Behaviour */}
                            <div className="dp-col-stack">
                                {/* Default Dashboard Date Range */}
                                <section className="dp-card" aria-labelledby="pref-date-range-heading">
                                    <div className="dp-card-header">
                                        <div>
                                            <h5 id="pref-date-range-heading" className="dp-card-title">
                                                <FontAwesomeIcon icon={faCalendarAlt} className="text-primary" />
                                                <span>Default Dashboard Date Range</span>
                                            </h5>
                                            <p className="dp-card-desc">
                                                Select the date range loaded automatically when you open the Dashboard.
                                            </p>
                                        </div>
                                    </div>

                                    <div
                                        className="dp-preset-group"
                                        role="radiogroup"
                                        aria-label="Default dashboard date range"
                                    >
                                        {DASHBOARD_DATE_RANGE_OPTIONS.map((opt) => {
                                            const active = form.default_date_range === opt.key;
                                            return (
                                                <button
                                                    key={opt.key}
                                                    type="button"
                                                    role="radio"
                                                    aria-checked={active}
                                                    data-testid={`pref-date-option-${opt.key}`}
                                                    className={`dp-preset-pill ${active ? "is-active" : ""}`}
                                                    onClick={() => updateField("default_date_range", opt.key)}
                                                >
                                                    <span>{opt.defaultLabel}</span>
                                                    {opt.key === "today" && (
                                                        <span className="dp-preset-default-tag">Default</span>
                                                    )}
                                                    {active && <FontAwesomeIcon icon={faCheck} className="fs-8" />}
                                                </button>
                                            );
                                        })}
                                    </div>

                                    <div className="dp-preview-strip" data-testid="date-range-preview">
                                        <span>
                                            <strong>Active Preview:</strong> {previewRange.start_date}
                                            {previewRange.end_date !== previewRange.start_date
                                                ? ` to ${previewRange.end_date}`
                                                : ""}
                                        </span>
                                        <span className="text-muted">
                                            Timezone: <strong>{prefsState.timezone || "UTC"}</strong>
                                        </span>
                                    </div>

                                    <div className="dp-setting-row dp-divider-top">
                                        <div className="dp-setting-row__info">
                                            <label
                                                htmlFor="pref-remember-date"
                                                className="dp-setting-row__label"
                                            >
                                                Remember last selected date range
                                            </label>
                                            <p className="dp-setting-row__desc">
                                                Restore your most recent preset or custom range instead of the default when reopening the Dashboard.
                                            </p>
                                        </div>
                                        <div className="dp-switch-wrap">
                                            <Form.Check
                                                type="switch"
                                                id="pref-remember-date"
                                                checked={form.remember_last_date_range}
                                                onChange={(e) =>
                                                    updateField("remember_last_date_range", e.target.checked)
                                                }
                                                data-testid="pref-remember-date-switch"
                                            />
                                        </div>
                                    </div>
                                </section>

                                {/* Warehouse Preferences */}
                                <section className="dp-card" aria-labelledby="pref-warehouse-heading">
                                    <div className="dp-card-header">
                                        <div>
                                            <h5 id="pref-warehouse-heading" className="dp-card-title">
                                                <FontAwesomeIcon icon={faWarehouse} className="text-primary" />
                                                <span>Warehouse Preferences</span>
                                            </h5>
                                            <p className="dp-card-desc">
                                                Set your default warehouse filter for the currently active store.
                                            </p>
                                        </div>
                                        {activeStore?.name && (
                                            <span className="dp-store-badge">
                                                <FontAwesomeIcon icon={faStore} />
                                                <span>{activeStore.name}</span>
                                            </span>
                                        )}
                                    </div>

                                    <Form.Group controlId="prefDefaultWarehouse" className="mb-3">
                                        <Form.Label className="fw-semibold small text-dark mb-1">
                                            Default Warehouse
                                        </Form.Label>
                                        <div data-testid="pref-default-warehouse-select">
                                            <ThemedSelect
                                                inputId="prefDefaultWarehouse"
                                                ariaLabel="Default Warehouse"
                                                value={String(form.default_warehouse_id || "all")}
                                                options={warehouseSelectOptions}
                                                isSearchable={warehouseSelectOptions.length > 6}
                                                placeholder="Select default warehouse"
                                                onChange={(val) =>
                                                    updateField("default_warehouse_id", val || "all")
                                                }
                                            />
                                        </div>
                                        <Form.Text className="text-muted">
                                            Scoped to warehouses you are authorized to access in this store.
                                        </Form.Text>
                                    </Form.Group>

                                    <div className="dp-setting-row">
                                        <div className="dp-setting-row__info">
                                            <label
                                                htmlFor="pref-remember-warehouse"
                                                className="dp-setting-row__label"
                                            >
                                                Remember last selected warehouse
                                            </label>
                                            <p className="dp-setting-row__desc">
                                                Keep your last selected warehouse filter for this store across visits.
                                            </p>
                                        </div>
                                        <div className="dp-switch-wrap">
                                            <Form.Check
                                                type="switch"
                                                id="pref-remember-warehouse"
                                                checked={form.remember_last_warehouse}
                                                onChange={(e) =>
                                                    updateField("remember_last_warehouse", e.target.checked)
                                                }
                                                data-testid="pref-remember-warehouse-switch"
                                            />
                                        </div>
                                    </div>
                                </section>

                                {/* Dashboard Behaviour & Layout */}
                                <section className="dp-card" aria-labelledby="pref-behaviour-heading">
                                    <div className="dp-card-header">
                                        <div>
                                            <h5 id="pref-behaviour-heading" className="dp-card-title">
                                                <FontAwesomeIcon icon={faGaugeHigh} className="text-primary" />
                                                <span>Dashboard Behaviour &amp; Layout</span>
                                            </h5>
                                            <p className="dp-card-desc">
                                                Configure live refresh cadence, period comparisons, and card spacing.
                                            </p>
                                        </div>
                                    </div>

                                    <Form.Group controlId="prefAutoRefresh" className="mb-3">
                                        <Form.Label className="fw-semibold small text-dark mb-1">
                                            Auto-Refresh Interval
                                        </Form.Label>
                                        <div data-testid="pref-auto-refresh-select">
                                            <ThemedSelect
                                                inputId="prefAutoRefresh"
                                                ariaLabel="Auto-Refresh Interval"
                                                value={Number(form.auto_refresh_interval)}
                                                options={REFRESH_OPTIONS}
                                                isSearchable={false}
                                                placeholder="Select refresh interval"
                                                onChange={(val) =>
                                                    updateField(
                                                        "auto_refresh_interval",
                                                        Number(val ?? 0)
                                                    )
                                                }
                                            />
                                        </div>
                                        <Form.Text className="text-muted">
                                            Disabled by default. Pauses in background tabs and prevents overlapping requests.
                                        </Form.Text>
                                    </Form.Group>

                                    <div className="dp-setting-row">
                                        <div className="dp-setting-row__info">
                                            <label
                                                htmlFor="pref-compare-previous"
                                                className="dp-setting-row__label"
                                            >
                                                Compare with previous period
                                            </label>
                                            <p className="dp-setting-row__desc">
                                                Display percentage deltas on KPI cards against the preceding equal period.
                                            </p>
                                        </div>
                                        <div className="dp-switch-wrap">
                                            <Form.Check
                                                type="switch"
                                                id="pref-compare-previous"
                                                checked={form.compare_previous_period}
                                                onChange={(e) =>
                                                    updateField(
                                                        "compare_previous_period",
                                                        e.target.checked
                                                    )
                                                }
                                                data-testid="pref-compare-previous-switch"
                                            />
                                        </div>
                                    </div>

                                    <div className="pt-2 border-top">
                                        <div className="fw-semibold small text-dark">Layout Density</div>
                                        <div
                                            className="dp-density-group"
                                            role="radiogroup"
                                            aria-label="Dashboard layout density"
                                        >
                                            <button
                                                type="button"
                                                role="radio"
                                                aria-checked={form.layout_density === "comfortable"}
                                                data-testid="pref-layout-comfortable"
                                                className={`dp-density-option ${
                                                    form.layout_density === "comfortable"
                                                        ? "is-active"
                                                        : ""
                                                }`}
                                                onClick={() =>
                                                    updateField("layout_density", "comfortable")
                                                }
                                            >
                                                <div className="dp-density-option__title">Comfortable</div>
                                                <div className="dp-density-option__desc">
                                                    Standard card padding and spacing.
                                                </div>
                                            </button>
                                            <button
                                                type="button"
                                                role="radio"
                                                aria-checked={form.layout_density === "compact"}
                                                data-testid="pref-layout-compact"
                                                className={`dp-density-option ${
                                                    form.layout_density === "compact" ? "is-active" : ""
                                                }`}
                                                onClick={() => updateField("layout_density", "compact")}
                                            >
                                                <div className="dp-density-option__title">Compact</div>
                                                <div className="dp-density-option__desc">
                                                    Tighter spacing to fit more on screen.
                                                </div>
                                            </button>
                                        </div>
                                    </div>
                                </section>
                            </div>

                            {/* Right Column: Widget Visibility */}
                            <div className="dp-col-stack">
                                <section className="dp-card" aria-labelledby="pref-widgets-heading">
                                    <div className="dp-card-header">
                                        <div>
                                            <h5 id="pref-widgets-heading" className="dp-card-title">
                                                <FontAwesomeIcon icon={faEye} className="text-primary" />
                                                <span>Widget Visibility</span>
                                            </h5>
                                            <p className="dp-card-desc">
                                                Choose which permitted widgets appear on your personal Dashboard. Store customization remains shared across the store.
                                            </p>
                                        </div>
                                    </div>

                                    <div className="dp-row-list">
                                        {WIDGET_ITEMS.map((item) => {
                                            const permitted = isWidgetPermitted(item.requires);
                                            const checked =
                                                permitted && form.visible_widgets[item.key] !== false;
                                            return (
                                                <div
                                                    key={item.key}
                                                    className={`dp-setting-row ${
                                                        !permitted ? "is-disabled" : ""
                                                    }`}
                                                >
                                                    <div className="dp-setting-row__info">
                                                        <label
                                                            htmlFor={`pref-widget-${item.key}`}
                                                            className="dp-setting-row__label"
                                                        >
                                                            <span>{item.label}</span>
                                                            {!permitted && (
                                                                <span className="dp-lock-badge">
                                                                    <FontAwesomeIcon icon={faLock} />
                                                                    <span>Restricted by Role</span>
                                                                </span>
                                                            )}
                                                        </label>
                                                        <p className="dp-setting-row__desc">{item.desc}</p>
                                                    </div>
                                                    <div className="dp-switch-wrap">
                                                        <Form.Check
                                                            type="switch"
                                                            id={`pref-widget-${item.key}`}
                                                            disabled={!permitted}
                                                            checked={checked}
                                                            onChange={() => toggleWidget(item.key)}
                                                            data-testid={`pref-widget-${item.key}`}
                                                        />
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </section>
                            </div>
                        </div>

                        {/* Action Footer */}
                        <div className="dp-footer">
                            <Button
                                type="button"
                                variant="outline-danger"
                                size="sm"
                                className="dp-btn-height px-3"
                                onClick={() => setShowResetModal(true)}
                                disabled={prefsState.isSaving}
                                data-testid="pref-reset-btn"
                            >
                                <FontAwesomeIcon icon={faRotateLeft} />
                                <span>Reset to Defaults</span>
                            </Button>

                            <div className="dp-footer__actions">
                                {isDirty && (
                                    <span className="text-warning fw-semibold small">
                                        Unsaved changes
                                    </span>
                                )}
                                <Button
                                    type="submit"
                                    variant="primary"
                                    size="sm"
                                    className="dp-btn-height px-4"
                                    disabled={prefsState.isSaving}
                                    data-testid="pref-save-btn"
                                >
                                    {prefsState.isSaving ? (
                                        <>
                                            <Spinner animation="border" size="sm" />
                                            <span>Saving...</span>
                                        </>
                                    ) : (
                                        <>
                                            <FontAwesomeIcon icon={faFloppyDisk} />
                                            <span>Save Preferences</span>
                                        </>
                                    )}
                                </Button>
                            </div>
                        </div>
                    </Form>
                )}

                {/* Reset Confirmation Modal */}
                <Modal
                    show={showResetModal}
                    onHide={() => setShowResetModal(false)}
                    centered
                    aria-labelledby="reset-dashboard-prefs-title"
                >
                    <Modal.Header closeButton>
                        <Modal.Title id="reset-dashboard-prefs-title">
                            Reset Dashboard Preferences?
                        </Modal.Title>
                    </Modal.Header>
                    <Modal.Body>
                        <p className="mb-2">
                            This will restore only your personal dashboard preferences to their default values:
                        </p>
                        <ul className="small text-muted mb-2">
                            <li>Default Date Range: <strong>Today</strong></li>
                            <li>Default Warehouse: <strong>All Warehouses</strong></li>
                            <li>Auto-Refresh: <strong>Off</strong></li>
                            <li>Layout Density: <strong>Comfortable</strong></li>
                            <li>All permitted dashboard widgets visible</li>
                        </ul>
                        <p className="small text-muted mb-0">
                            Store Dashboard Customization, other users&apos; preferences, and historical records are not affected.
                        </p>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button
                            variant="secondary"
                            size="sm"
                            onClick={() => setShowResetModal(false)}
                            data-testid="pref-reset-cancel-btn"
                        >
                            Cancel
                        </Button>
                        <Button
                            variant="danger"
                            size="sm"
                            onClick={handleConfirmReset}
                            disabled={prefsState.isSaving}
                            data-testid="pref-reset-confirm-btn"
                        >
                            Yes, Reset Preferences
                        </Button>
                    </Modal.Footer>
                </Modal>
            </div>
        </MasterLayout>
    );
};

export default DashboardPreferences;
