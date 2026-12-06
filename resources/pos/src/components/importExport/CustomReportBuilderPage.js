import React, { useCallback, useEffect, useMemo, useState } from "react";
import { useSelector } from "react-redux";
import MasterLayout from "../MasterLayout";
import HeaderTitle from "../header/HeaderTitle";
import apiBaseURL from "../../config/apiConfig";
import { extractApiError, resolveActiveStoreId } from "./importExportApi";

const AGG_FUNCTIONS = ["sum", "count", "avg", "min", "max"];
const DATE_GROUPINGS = [
    { value: "", label: "None" },
    { value: "day", label: "Daily" },
    { value: "week", label: "Weekly" },
    { value: "month", label: "Monthly" },
    { value: "year", label: "Yearly" },
];

const METRIC_LABELS = {
    revenue: "Revenue",
    actual_cost: "Actual Cost (Sale-Time)",
    estimated_cost: "Estimated Cost (Current Product Fallback)",
    gross_profit: "Gross Profit",
    profit_margin: "Profit Margin (%)",
};

const CustomReportBuilderPage = () => {
    const stores = useSelector((state) => state.stores);
    const activeStoreId = useMemo(() => resolveActiveStoreId(stores), [stores]);

    const [activeTab, setActiveTab] = useState("builder");
    const [modules, setModules] = useState({});
    const [selectedModule, setSelectedModule] = useState("");
    const [selectedColumns, setSelectedColumns] = useState([]);
    const [filterLogic, setFilterLogic] = useState("AND");
    const [filters, setFilters] = useState([]);
    const [groupBy, setGroupBy] = useState([]);
    const [dateGrouping, setDateGrouping] = useState("");
    const [aggregations, setAggregations] = useState([]);
    const [selectedMetrics, setSelectedMetrics] = useState([]);

    const [previewResult, setPreviewResult] = useState(null);
    const [templates, setTemplates] = useState([]);
    const [schedules, setSchedules] = useState([]);

    const [templateName, setTemplateName] = useState("");
    const [templateVisibility, setTemplateVisibility] = useState("private");
    const [editingTemplateId, setEditingTemplateId] = useState(null);

    const [scheduleTemplateId, setScheduleTemplateId] = useState("");
    const [scheduleFrequency, setScheduleFrequency] = useState("daily");
    const [scheduleRunAt, setScheduleRunAt] = useState("08:00");
    const [scheduleFormat, setScheduleFormat] = useState("xlsx");

    const [loading, setLoading] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const [successMsg, setSuccessMsg] = useState("");

    const currentMod = modules[selectedModule] || null;
    const fieldEntries = useMemo(
        () => Object.entries(currentMod?.fields || {}),
        [currentMod]
    );
    const availableMetrics = useMemo(
        () => Object.keys(currentMod?.calculated_metrics || {}),
        [currentMod]
    );

    const loadTemplatesAndSchedules = useCallback(async () => {
        if (!activeStoreId) return;
        try {
            const [tplRes, schRes] = await Promise.all([
                apiBaseURL.get(`custom-reports/templates?store_id=${activeStoreId}`),
                apiBaseURL.get(`custom-reports/schedules?store_id=${activeStoreId}`),
            ]);
            const tpls = tplRes?.data?.data || [];
            setTemplates(tpls);
            setSchedules(schRes?.data?.data || []);
            if (tpls.length > 0 && !scheduleTemplateId) {
                setScheduleTemplateId(String(tpls[0].id));
            }
        } catch (err) {
            setErrorMsg(extractApiError(err, "Unable to load saved templates or schedules."));
        }
    }, [activeStoreId, scheduleTemplateId]);

    useEffect(() => {
        let mounted = true;
        const loadModules = async () => {
            try {
                const res = await apiBaseURL.get("custom-reports/modules");
                const data = res?.data?.data || {};
                if (!mounted) return;
                setModules(data);
                const firstKey = Object.keys(data)[0] || "";
                setSelectedModule(firstKey);
                if (firstKey && data[firstKey]?.fields) {
                    setSelectedColumns(Object.keys(data[firstKey].fields).slice(0, 5));
                }
            } catch (err) {
                if (mounted) {
                    setErrorMsg(extractApiError(err, "Failed to load report modules."));
                }
            }
        };
        loadModules();
        return () => {
            mounted = false;
        };
    }, []);

    useEffect(() => {
        loadTemplatesAndSchedules();
    }, [loadTemplatesAndSchedules]);

    const handleModuleChange = (modKey) => {
        setSelectedModule(modKey);
        const mod = modules[modKey];
        setSelectedColumns(Object.keys(mod?.fields || {}).slice(0, 5));
        setFilters([]);
        setGroupBy([]);
        setDateGrouping("");
        setAggregations([]);
        setSelectedMetrics([]);
        setPreviewResult(null);
    };

    const toggleListItem = (setter, value) => {
        setter((prev) =>
            prev.includes(value) ? prev.filter((item) => item !== value) : [...prev, value]
        );
    };

    const addFilter = () => {
        const firstFilterable = fieldEntries.find(([, meta]) => meta.filterable)?.[0] || "";
        if (!firstFilterable) return;
        setFilters((prev) => [...prev, { field: firstFilterable, operator: "=", value: "" }]);
    };

    const addAggregation = () => {
        const firstAgg = fieldEntries.find(([, meta]) => meta.aggregatable)?.[0] || "*";
        setAggregations((prev) => [...prev, { function: "sum", field: firstAgg }]);
    };

    const buildConfig = () => ({
        columns: selectedColumns,
        filters:
            filters.length > 0
                ? {
                      logic: filterLogic,
                      conditions: filters.map((f) => ({
                          field: f.field,
                          operator: f.operator,
                          value:
                              f.operator === "between" || f.operator === "in"
                                  ? String(f.value)
                                        .split(",")
                                        .map((v) => v.trim())
                                        .filter(Boolean)
                                  : f.value,
                      })),
                  }
                : [],
        group_by: groupBy,
        date_grouping: dateGrouping || null,
        aggregations,
        metrics: selectedMetrics,
    });

    const handlePreview = async () => {
        setErrorMsg("");
        setSuccessMsg("");
        if (!activeStoreId) {
            setErrorMsg("No active store selected.");
            return;
        }
        setLoading(true);
        try {
            const res = await apiBaseURL.post("custom-reports/preview", {
                store_id: activeStoreId,
                module: selectedModule,
                config: buildConfig(),
            });
            setPreviewResult(res?.data?.data || { columns: [], rows: [] });
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to run report preview."));
        } finally {
            setLoading(false);
        }
    };

    const handleSaveTemplate = async () => {
        setErrorMsg("");
        setSuccessMsg("");
        if (!activeStoreId) {
            setErrorMsg("No active store selected.");
            return;
        }
        if (!templateName.trim()) {
            setErrorMsg("Please enter a template name.");
            return;
        }
        setLoading(true);
        try {
            if (editingTemplateId) {
                await apiBaseURL.put(`custom-reports/templates/${editingTemplateId}`, {
                    name: templateName.trim(),
                    config_json: buildConfig(),
                    visibility: templateVisibility,
                });
                setSuccessMsg("Report template updated.");
                setEditingTemplateId(null);
            } else {
                await apiBaseURL.post("custom-reports/templates", {
                    store_id: activeStoreId,
                    name: templateName.trim(),
                    module: selectedModule,
                    config_json: buildConfig(),
                    visibility: templateVisibility,
                });
                setSuccessMsg("Report template saved.");
            }
            setTemplateName("");
            await loadTemplatesAndSchedules();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to save template."));
        } finally {
            setLoading(false);
        }
    };

    const handleLoadTemplate = (tpl, forEdit = false) => {
        const cfg = tpl.config_json || {};
        setSelectedModule(tpl.module);
        setSelectedColumns(cfg.columns || []);
        setGroupBy(cfg.group_by || []);
        setDateGrouping(cfg.date_grouping || "");
        setAggregations(cfg.aggregations || []);
        setSelectedMetrics(cfg.metrics || []);
        if (cfg.filters?.conditions) {
            setFilterLogic(cfg.filters.logic || "AND");
            setFilters(
                cfg.filters.conditions.map((c) => ({
                    field: c.field,
                    operator: c.operator,
                    value: Array.isArray(c.value) ? c.value.join(", ") : c.value ?? "",
                }))
            );
        } else {
            setFilters([]);
        }
        if (forEdit) {
            setEditingTemplateId(tpl.id);
            setTemplateName(tpl.name);
            setTemplateVisibility(tpl.visibility || "private");
        }
        setActiveTab("builder");
    };

    const handleDuplicateTemplate = async (id) => {
        setErrorMsg("");
        try {
            await apiBaseURL.post(`custom-reports/templates/${id}/duplicate`);
            setSuccessMsg("Template duplicated.");
            await loadTemplatesAndSchedules();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to duplicate template."));
        }
    };

    const handleDeleteTemplate = async (id) => {
        setErrorMsg("");
        try {
            await apiBaseURL.delete(`custom-reports/templates/${id}`);
            setSuccessMsg("Template deleted.");
            await loadTemplatesAndSchedules();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to delete template."));
        }
    };

    const handleCreateSchedule = async (e) => {
        e.preventDefault();
        setErrorMsg("");
        setSuccessMsg("");
        if (!activeStoreId || !scheduleTemplateId) {
            setErrorMsg("Select a saved template to schedule.");
            return;
        }
        try {
            await apiBaseURL.post("custom-reports/schedules", {
                store_id: activeStoreId,
                report_template_id: Number(scheduleTemplateId),
                frequency: scheduleFrequency,
                run_at: scheduleRunAt,
                format: scheduleFormat,
            });
            setSuccessMsg("Report schedule created.");
            await loadTemplatesAndSchedules();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to create schedule."));
        }
    };

    const handleDeleteSchedule = async (id) => {
        setErrorMsg("");
        try {
            await apiBaseURL.delete(`custom-reports/schedules/${id}`);
            setSuccessMsg("Schedule deleted.");
            await loadTemplatesAndSchedules();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to delete schedule."));
        }
    };

    return (
        <MasterLayout>
            <HeaderTitle title="Custom Report Builder & Saved Reports" />
            <div className="container-fluid py-3">
                {errorMsg && (
                    <div className="alert alert-danger" role="alert">
                        {errorMsg}
                    </div>
                )}
                {successMsg && (
                    <div className="alert alert-success" role="alert">
                        {successMsg}
                    </div>
                )}

                <ul className="nav nav-tabs mb-3">
                    <li className="nav-item">
                        <button
                            type="button"
                            className={`nav-link ${activeTab === "builder" ? "active" : ""}`}
                            onClick={() => setActiveTab("builder")}
                        >
                            Report Builder
                        </button>
                    </li>
                    <li className="nav-item">
                        <button
                            type="button"
                            className={`nav-link ${activeTab === "templates" ? "active" : ""}`}
                            onClick={() => setActiveTab("templates")}
                        >
                            Saved Templates ({templates.length})
                        </button>
                    </li>
                    <li className="nav-item">
                        <button
                            type="button"
                            className={`nav-link ${activeTab === "schedules" ? "active" : ""}`}
                            onClick={() => setActiveTab("schedules")}
                        >
                            Scheduled Reports ({schedules.length})
                        </button>
                    </li>
                </ul>

                {activeTab === "builder" && (
                    <>
                        <div className="card mb-4">
                            <div className="card-body">
                                <div className="row g-3 mb-3">
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="builder-module">
                                            Data Source
                                        </label>
                                        <select
                                            id="builder-module"
                                            className="form-select"
                                            value={selectedModule}
                                            onChange={(e) => handleModuleChange(e.target.value)}
                                        >
                                            {Object.entries(modules).map(([key, mod]) => (
                                                <option key={key} value={key}>
                                                    {mod.label || key}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="builder-date-group">
                                            Date Grouping
                                        </label>
                                        <select
                                            id="builder-date-group"
                                            className="form-select"
                                            value={dateGrouping}
                                            onChange={(e) => setDateGrouping(e.target.value)}
                                        >
                                            {DATE_GROUPINGS.map((d) => (
                                                <option key={d.value} value={d.value}>
                                                    {d.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="builder-filter-logic">
                                            Filter Logic
                                        </label>
                                        <select
                                            id="builder-filter-logic"
                                            className="form-select"
                                            value={filterLogic}
                                            onChange={(e) => setFilterLogic(e.target.value)}
                                        >
                                            <option value="AND">Match ALL (AND)</option>
                                            <option value="OR">Match ANY (OR)</option>
                                        </select>
                                    </div>
                                </div>

                                <div className="mb-3">
                                    <span className="fw-semibold d-block mb-2">Fields</span>
                                    <div className="row g-2">
                                        {fieldEntries.map(([key, meta]) => (
                                            <div key={key} className="col-6 col-md-3">
                                                <div className="form-check">
                                                    <input
                                                        id={`b-col-${key}`}
                                                        type="checkbox"
                                                        className="form-check-input"
                                                        checked={selectedColumns.includes(key)}
                                                        onChange={() =>
                                                            toggleListItem(setSelectedColumns, key)
                                                        }
                                                    />
                                                    <label className="form-check-label" htmlFor={`b-col-${key}`}>
                                                        {meta.label}
                                                    </label>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="mb-3">
                                    <span className="fw-semibold d-block mb-2">Group By Dimensions</span>
                                    <div className="d-flex flex-wrap gap-3">
                                        {fieldEntries
                                            .filter(([, meta]) => meta.groupable)
                                            .map(([key, meta]) => (
                                                <div key={key} className="form-check">
                                                    <input
                                                        id={`grp-${key}`}
                                                        type="checkbox"
                                                        className="form-check-input"
                                                        checked={groupBy.includes(key)}
                                                        onChange={() => toggleListItem(setGroupBy, key)}
                                                    />
                                                    <label className="form-check-label" htmlFor={`grp-${key}`}>
                                                        {meta.label}
                                                    </label>
                                                </div>
                                            ))}
                                    </div>
                                </div>

                                {availableMetrics.length > 0 && (
                                    <div className="mb-3">
                                        <span className="fw-semibold d-block mb-2">
                                            Calculated Financial Metrics
                                        </span>
                                        <div className="d-flex flex-wrap gap-3">
                                            {availableMetrics.map((m) => (
                                                <div key={m} className="form-check">
                                                    <input
                                                        id={`metric-${m}`}
                                                        type="checkbox"
                                                        className="form-check-input"
                                                        checked={selectedMetrics.includes(m)}
                                                        onChange={() =>
                                                            toggleListItem(setSelectedMetrics, m)
                                                        }
                                                    />
                                                    <label className="form-check-label" htmlFor={`metric-${m}`}>
                                                        {METRIC_LABELS[m] || m}
                                                    </label>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}

                                <div className="mb-3">
                                    <div className="d-flex justify-content-between align-items-center mb-2">
                                        <span className="fw-semibold">Aggregations (SUM / COUNT / AVG / MIN / MAX)</span>
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-primary"
                                            onClick={addAggregation}
                                        >
                                            + Add Aggregation
                                        </button>
                                    </div>
                                    {aggregations.map((agg, idx) => (
                                        <div key={idx} className="row g-2 mb-2 align-items-center">
                                            <div className="col-md-4">
                                                <select
                                                    className="form-select form-select-sm"
                                                    value={agg.function}
                                                    onChange={(e) =>
                                                        setAggregations((prev) =>
                                                            prev.map((a, i) =>
                                                                i === idx ? { ...a, function: e.target.value } : a
                                                            )
                                                        )
                                                    }
                                                >
                                                    {AGG_FUNCTIONS.map((fn) => (
                                                        <option key={fn} value={fn}>
                                                            {fn.toUpperCase()}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                            <div className="col-md-6">
                                                <select
                                                    className="form-select form-select-sm"
                                                    value={agg.field}
                                                    onChange={(e) =>
                                                        setAggregations((prev) =>
                                                            prev.map((a, i) =>
                                                                i === idx ? { ...a, field: e.target.value } : a
                                                            )
                                                        )
                                                    }
                                                >
                                                    <option value="*">All Rows (*)</option>
                                                    {fieldEntries
                                                        .filter(([, meta]) => meta.aggregatable)
                                                        .map(([k, meta]) => (
                                                            <option key={k} value={k}>
                                                                {meta.label}
                                                            </option>
                                                        ))}
                                                </select>
                                            </div>
                                            <div className="col-md-2">
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-danger"
                                                    onClick={() =>
                                                        setAggregations((prev) =>
                                                            prev.filter((_, i) => i !== idx)
                                                        )
                                                    }
                                                >
                                                    Remove
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                <div className="mb-3">
                                    <div className="d-flex justify-content-between align-items-center mb-2">
                                        <span className="fw-semibold">Filters ({filterLogic})</span>
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-primary"
                                            onClick={addFilter}
                                        >
                                            + Add Filter
                                        </button>
                                    </div>
                                    {filters.map((f, idx) => (
                                        <div key={idx} className="row g-2 mb-2 align-items-center">
                                            <div className="col-md-4">
                                                <select
                                                    className="form-select form-select-sm"
                                                    value={f.field}
                                                    onChange={(e) =>
                                                        setFilters((prev) =>
                                                            prev.map((row, i) =>
                                                                i === idx ? { ...row, field: e.target.value } : row
                                                            )
                                                        )
                                                    }
                                                >
                                                    {fieldEntries
                                                        .filter(([, meta]) => meta.filterable)
                                                        .map(([k, meta]) => (
                                                            <option key={k} value={k}>
                                                                {meta.label}
                                                            </option>
                                                        ))}
                                                </select>
                                            </div>
                                            <div className="col-md-3">
                                                <select
                                                    className="form-select form-select-sm"
                                                    value={f.operator}
                                                    onChange={(e) =>
                                                        setFilters((prev) =>
                                                            prev.map((row, i) =>
                                                                i === idx ? { ...row, operator: e.target.value } : row
                                                            )
                                                        )
                                                    }
                                                >
                                                    <option value="=">=</option>
                                                    <option value="!=">!=</option>
                                                    <option value=">">&gt;</option>
                                                    <option value=">=">&gt;=</option>
                                                    <option value="<">&lt;</option>
                                                    <option value="<=">&lt;=</option>
                                                    <option value="contains">Contains</option>
                                                    <option value="between">Between</option>
                                                </select>
                                            </div>
                                            <div className="col-md-4">
                                                <input
                                                    type="text"
                                                    className="form-control form-control-sm"
                                                    placeholder="Value"
                                                    value={f.value}
                                                    onChange={(e) =>
                                                        setFilters((prev) =>
                                                            prev.map((row, i) =>
                                                                i === idx ? { ...row, value: e.target.value } : row
                                                            )
                                                        )
                                                    }
                                                />
                                            </div>
                                            <div className="col-md-1">
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-outline-danger"
                                                    onClick={() =>
                                                        setFilters((prev) => prev.filter((_, i) => i !== idx))
                                                    }
                                                >
                                                    ×
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                <hr />
                                <div className="row g-2 align-items-end">
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="tpl-name">
                                            Template Name
                                        </label>
                                        <input
                                            id="tpl-name"
                                            type="text"
                                            className="form-control"
                                            placeholder="e.g. Monthly Margin by Category"
                                            value={templateName}
                                            onChange={(e) => setTemplateName(e.target.value)}
                                        />
                                    </div>
                                    <div className="col-md-3">
                                        <label className="form-label fw-semibold" htmlFor="tpl-visibility">
                                            Visibility
                                        </label>
                                        <select
                                            id="tpl-visibility"
                                            className="form-select"
                                            value={templateVisibility}
                                            onChange={(e) => setTemplateVisibility(e.target.value)}
                                        >
                                            <option value="private">Private (Only Me)</option>
                                            <option value="store_shared">Store Shared</option>
                                        </select>
                                    </div>
                                    <div className="col-md-5 d-flex gap-2">
                                        <button
                                            type="button"
                                            className="btn btn-outline-primary"
                                            disabled={loading}
                                            onClick={handlePreview}
                                        >
                                            {loading ? "Running..." : "Live Preview"}
                                        </button>
                                        <button
                                            type="button"
                                            className="btn btn-primary"
                                            disabled={loading}
                                            onClick={handleSaveTemplate}
                                        >
                                            {editingTemplateId ? "Update Template" : "Save Template"}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {previewResult && (
                            <div className="card">
                                <div className="card-header">
                                    <h6 className="mb-0">
                                        Live Preview ({previewResult.row_count ?? previewResult.rows?.length ?? 0} rows)
                                    </h6>
                                </div>
                                <div className="table-responsive">
                                    <table className="table table-sm table-striped mb-0">
                                        <thead>
                                            <tr>
                                                {(previewResult.columns || []).map((col) => (
                                                    <th key={col}>{col}</th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {(previewResult.rows || []).length === 0 ? (
                                                <tr>
                                                    <td
                                                        colSpan={Math.max(1, (previewResult.columns || []).length)}
                                                        className="text-center text-muted py-3"
                                                    >
                                                        No rows returned for this configuration.
                                                    </td>
                                                </tr>
                                            ) : (
                                                previewResult.rows.map((row, idx) => (
                                                    <tr key={idx}>
                                                        {(previewResult.columns || []).map((col) => (
                                                            <td key={col}>{row[col] ?? ""}</td>
                                                        ))}
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </>
                )}

                {activeTab === "templates" && (
                    <div className="card">
                        <div className="card-header">
                            <h6 className="mb-0">Saved Report Templates</h6>
                        </div>
                        <div className="table-responsive">
                            <table className="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Module</th>
                                        <th>Visibility</th>
                                        <th className="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {templates.length === 0 ? (
                                        <tr>
                                            <td colSpan={4} className="text-center text-muted py-3">
                                                No saved templates yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        templates.map((tpl) => (
                                            <tr key={tpl.id}>
                                                <td>{tpl.name}</td>
                                                <td>{tpl.module}</td>
                                                <td>
                                                    <span
                                                        className={`badge ${
                                                            tpl.visibility === "store_shared"
                                                                ? "bg-info text-dark"
                                                                : "bg-secondary"
                                                        }`}
                                                    >
                                                        {tpl.visibility === "store_shared"
                                                            ? "Store Shared"
                                                            : "Private"}
                                                    </span>
                                                </td>
                                                <td className="text-end d-flex justify-content-end gap-2">
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-primary"
                                                        onClick={() => handleLoadTemplate(tpl, false)}
                                                    >
                                                        Load
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-secondary"
                                                        onClick={() => handleLoadTemplate(tpl, true)}
                                                    >
                                                        Edit
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-info"
                                                        onClick={() => handleDuplicateTemplate(tpl.id)}
                                                    >
                                                        Duplicate
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-danger"
                                                        onClick={() => handleDeleteTemplate(tpl.id)}
                                                    >
                                                        Delete
                                                    </button>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {activeTab === "schedules" && (
                    <div className="row g-3">
                        <div className="col-md-5">
                            <div className="card">
                                <div className="card-header">
                                    <h6 className="mb-0">Create Scheduled Report</h6>
                                </div>
                                <div className="card-body">
                                    <form onSubmit={handleCreateSchedule}>
                                        <div className="mb-3">
                                            <label className="form-label" htmlFor="sch-template">
                                                Report Template
                                            </label>
                                            <select
                                                id="sch-template"
                                                className="form-select"
                                                value={scheduleTemplateId}
                                                onChange={(e) => setScheduleTemplateId(e.target.value)}
                                            >
                                                <option value="">Select template...</option>
                                                {templates.map((tpl) => (
                                                    <option key={tpl.id} value={tpl.id}>
                                                        {tpl.name} ({tpl.module})
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="mb-3">
                                            <label className="form-label" htmlFor="sch-frequency">
                                                Frequency
                                            </label>
                                            <select
                                                id="sch-frequency"
                                                className="form-select"
                                                value={scheduleFrequency}
                                                onChange={(e) => setScheduleFrequency(e.target.value)}
                                            >
                                                <option value="daily">Daily</option>
                                                <option value="weekly">Weekly</option>
                                                <option value="monthly">Monthly</option>
                                            </select>
                                        </div>
                                        <div className="row g-2 mb-3">
                                            <div className="col-6">
                                                <label className="form-label" htmlFor="sch-time">
                                                    Run At
                                                </label>
                                                <input
                                                    id="sch-time"
                                                    type="time"
                                                    className="form-control"
                                                    value={scheduleRunAt}
                                                    onChange={(e) => setScheduleRunAt(e.target.value)}
                                                />
                                            </div>
                                            <div className="col-6">
                                                <label className="form-label" htmlFor="sch-format">
                                                    Format
                                                </label>
                                                <select
                                                    id="sch-format"
                                                    className="form-select"
                                                    value={scheduleFormat}
                                                    onChange={(e) => setScheduleFormat(e.target.value)}
                                                >
                                                    <option value="xlsx">XLSX</option>
                                                    <option value="csv">CSV</option>
                                                    <option value="pdf">PDF</option>
                                                </select>
                                            </div>
                                        </div>
                                        <button type="submit" className="btn btn-primary w-100">
                                            Create Schedule
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div className="col-md-7">
                            <div className="card">
                                <div className="card-header">
                                    <h6 className="mb-0">Active Schedules</h6>
                                </div>
                                <div className="table-responsive">
                                    <table className="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Template ID</th>
                                                <th>Frequency</th>
                                                <th>Time</th>
                                                <th>Format</th>
                                                <th>Next Run</th>
                                                <th className="text-end">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {schedules.length === 0 ? (
                                                <tr>
                                                    <td colSpan={6} className="text-center text-muted py-3">
                                                        No scheduled reports configured.
                                                    </td>
                                                </tr>
                                            ) : (
                                                schedules.map((sch) => (
                                                    <tr key={sch.id}>
                                                        <td>#{sch.report_template_id}</td>
                                                        <td className="text-capitalize">{sch.frequency}</td>
                                                        <td>{sch.run_at || "08:00"}</td>
                                                        <td className="text-uppercase">{sch.format || "xlsx"}</td>
                                                        <td>
                                                            {sch.next_run_at
                                                                ? String(sch.next_run_at).slice(0, 16)
                                                                : "-"}
                                                        </td>
                                                        <td className="text-end">
                                                            <button
                                                                type="button"
                                                                className="btn btn-sm btn-outline-danger"
                                                                onClick={() => handleDeleteSchedule(sch.id)}
                                                            >
                                                                Delete
                                                            </button>
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </MasterLayout>
    );
};

export default CustomReportBuilderPage;
