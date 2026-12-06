import React, { useCallback, useEffect, useMemo, useState } from "react";
import { useSelector } from "react-redux";
import MasterLayout from "../MasterLayout";
import HeaderTitle from "../header/HeaderTitle";
import apiBaseURL from "../../config/apiConfig";
import {
    downloadAuthorizedBlob,
    extractApiError,
    resolveActiveStoreId,
} from "./importExportApi";

const FILTER_OPERATORS = [
    { value: "=", label: "Equals (=)" },
    { value: "!=", label: "Not Equals (!=)" },
    { value: ">", label: "Greater Than (>)" },
    { value: ">=", label: "Greater or Equal (>=)" },
    { value: "<", label: "Less Than (<)" },
    { value: "<=", label: "Less or Equal (<=)" },
    { value: "between", label: "Between (a,b)" },
    { value: "in", label: "In List (a,b,c)" },
    { value: "contains", label: "Contains" },
    { value: "is_null", label: "Is Empty / Null" },
];

const parseFilterValue = (operator, rawValue) => {
    if (operator === "is_null") {
        return null;
    }
    if (operator === "between" || operator === "in") {
        return String(rawValue)
            .split(",")
            .map((v) => v.trim())
            .filter(Boolean);
    }
    return rawValue;
};

const CustomExportPage = () => {
    const stores = useSelector((state) => state.stores);
    const activeStoreId = useMemo(() => resolveActiveStoreId(stores), [stores]);

    const [modules, setModules] = useState({});
    const [selectedModule, setSelectedModule] = useState("");
    const [selectedColumns, setSelectedColumns] = useState([]);
    const [filters, setFilters] = useState([]);
    const [sortBy, setSortBy] = useState("");
    const [sortDir, setSortDir] = useState("desc");
    const [recordScope, setRecordScope] = useState("all");
    const [selectedIdsText, setSelectedIdsText] = useState("");
    const [format, setFormat] = useState("xlsx");
    const [queueExport, setQueueExport] = useState(false);

    const [previewData, setPreviewData] = useState(null);
    const [exportHistory, setExportHistory] = useState([]);
    const [loadingModules, setLoadingModules] = useState(false);
    const [loadingAction, setLoadingAction] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const [successMsg, setSuccessMsg] = useState("");

    const currentModuleDef = modules[selectedModule] || null;
    const availableFields = useMemo(
        () => Object.entries(currentModuleDef?.fields || {}),
        [currentModuleDef]
    );
    const supportedFormats = currentModuleDef?.formats || ["xlsx", "csv"];

    const loadExportHistory = useCallback(async () => {
        if (!activeStoreId) return;
        try {
            const res = await apiBaseURL.get(`custom-reports/exports?store_id=${activeStoreId}`);
            setExportHistory(res?.data?.data || []);
        } catch (err) {
            setErrorMsg(extractApiError(err, "Unable to load export history."));
        }
    }, [activeStoreId]);

    useEffect(() => {
        let mounted = true;
        const loadModules = async () => {
            setLoadingModules(true);
            try {
                const res = await apiBaseURL.get("custom-reports/modules");
                const data = res?.data?.data || {};
                if (!mounted) return;
                setModules(data);
                const firstKey = Object.keys(data)[0] || "";
                setSelectedModule(firstKey);
                if (firstKey && data[firstKey]?.fields) {
                    setSelectedColumns(Object.keys(data[firstKey].fields).slice(0, 6));
                }
            } catch (err) {
                if (mounted) {
                    setErrorMsg(extractApiError(err, "Failed to load exportable modules."));
                }
            } finally {
                if (mounted) setLoadingModules(false);
            }
        };
        loadModules();
        return () => {
            mounted = false;
        };
    }, []);

    useEffect(() => {
        loadExportHistory();
    }, [loadExportHistory]);

    const handleModuleChange = (modKey) => {
        setSelectedModule(modKey);
        const mod = modules[modKey];
        const fieldKeys = Object.keys(mod?.fields || {});
        setSelectedColumns(fieldKeys.slice(0, 6));
        setFilters([]);
        setSortBy("");
        setPreviewData(null);
        if (mod?.formats && !mod.formats.includes(format)) {
            setFormat(mod.formats[0] || "xlsx");
        }
    };

    const toggleColumn = (fieldKey) => {
        setSelectedColumns((prev) =>
            prev.includes(fieldKey)
                ? prev.filter((c) => c !== fieldKey)
                : [...prev, fieldKey]
        );
    };

    const addFilterRow = () => {
        const firstFilterable = availableFields.find(([, meta]) => meta.filterable)?.[0] || "";
        if (!firstFilterable) return;
        setFilters((prev) => [
            ...prev,
            { field: firstFilterable, operator: "=", value: "" },
        ]);
    };

    const updateFilterRow = (idx, patch) => {
        setFilters((prev) => prev.map((row, i) => (i === idx ? { ...row, ...patch } : row)));
    };

    const removeFilterRow = (idx) => {
        setFilters((prev) => prev.filter((_, i) => i !== idx));
    };

    const buildConfig = () => {
        const parsedIds =
            recordScope === "selected"
                ? selectedIdsText
                      .split(",")
                      .map((v) => parseInt(v.trim(), 10))
                      .filter((n) => !Number.isNaN(n) && n > 0)
                : [];

        const normalizedFilters = filters
            .filter((f) => f.field)
            .map((f) => ({
                field: f.field,
                operator: f.operator,
                value: parseFilterValue(f.operator, f.value),
            }));

        return {
            columns: selectedColumns,
            filters: normalizedFilters.length > 0 ? { logic: "AND", conditions: normalizedFilters } : [],
            sort_by: sortBy || null,
            sort_dir: sortDir,
            selected_ids: parsedIds,
        };
    };

    const handlePreview = async () => {
        setErrorMsg("");
        setSuccessMsg("");
        if (!activeStoreId) {
            setErrorMsg("No active store selected.");
            return;
        }
        if (selectedColumns.length === 0) {
            setErrorMsg("Select at least one column to preview.");
            return;
        }

        setLoadingAction(true);
        try {
            const res = await apiBaseURL.post("custom-reports/preview", {
                store_id: activeStoreId,
                module: selectedModule,
                config: buildConfig(),
            });
            setPreviewData(res?.data?.data || { columns: [], rows: [] });
        } catch (err) {
            setErrorMsg(extractApiError(err, "Failed to generate export preview."));
        } finally {
            setLoadingAction(false);
        }
    };

    const handleRunExport = async () => {
        setErrorMsg("");
        setSuccessMsg("");
        if (!activeStoreId) {
            setErrorMsg("No active store selected.");
            return;
        }
        if (selectedColumns.length === 0) {
            setErrorMsg("Select at least one column to export.");
            return;
        }
        if (recordScope === "selected" && !selectedIdsText.trim()) {
            setErrorMsg("Enter at least one record ID or switch to All Matching Records.");
            return;
        }

        setLoadingAction(true);
        try {
            const res = await apiBaseURL.post("custom-reports/export", {
                store_id: activeStoreId,
                module: selectedModule,
                format,
                config: buildConfig(),
                queue: queueExport,
            });
            const job = res?.data?.data;
            setSuccessMsg(
                job?.status === "completed"
                    ? `Export #${job.id} (${format.toUpperCase()}) completed and ready to download.`
                    : `Export #${job?.id || ""} queued (${job?.status || "pending"}).`
            );
            await loadExportHistory();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Export request failed."));
        } finally {
            setLoadingAction(false);
        }
    };

    const handleRefreshJob = async (jobId) => {
        try {
            await apiBaseURL.get(`custom-reports/exports/${jobId}`);
            await loadExportHistory();
        } catch (err) {
            setErrorMsg(extractApiError(err, "Unable to refresh export status."));
        }
    };

    const handleDownload = async (job) => {
        setErrorMsg("");
        try {
            const ext = job.format || "xlsx";
            await downloadAuthorizedBlob(
                `custom-reports/exports/${job.id}/download`,
                `${job.module}_export_${job.id}.${ext}`
            );
        } catch (err) {
            setErrorMsg(extractApiError(err, "Download denied or file expired."));
        }
    };

    return (
        <MasterLayout>
            <HeaderTitle title="Custom Data Export" />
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

                <div className="card mb-4">
                    <div className="card-header d-flex justify-content-between align-items-center">
                        <h5 className="mb-0">Configure Custom Export</h5>
                        <span className="badge bg-light text-dark">
                            Store ID: {activeStoreId || "N/A"}
                        </span>
                    </div>
                    <div className="card-body">
                        {loadingModules ? (
                            <p className="text-muted mb-0">Loading export modules...</p>
                        ) : (
                            <>
                                <div className="row g-3 mb-3">
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="export-module">
                                            Module
                                        </label>
                                        <select
                                            id="export-module"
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
                                    <div className="col-md-2">
                                        <label className="form-label fw-semibold" htmlFor="export-format">
                                            Format
                                        </label>
                                        <select
                                            id="export-format"
                                            className="form-select"
                                            value={format}
                                            onChange={(e) => setFormat(e.target.value)}
                                        >
                                            {supportedFormats.map((fmt) => (
                                                <option key={fmt} value={fmt}>
                                                    {fmt.toUpperCase()}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="col-md-3">
                                        <label className="form-label fw-semibold" htmlFor="export-sort-by">
                                            Sort By
                                        </label>
                                        <select
                                            id="export-sort-by"
                                            className="form-select"
                                            value={sortBy}
                                            onChange={(e) => setSortBy(e.target.value)}
                                        >
                                            <option value="">Default (Newest First)</option>
                                            {availableFields
                                                .filter(([, meta]) => meta.sortable)
                                                .map(([key, meta]) => (
                                                    <option key={key} value={key}>
                                                        {meta.label}
                                                    </option>
                                                ))}
                                        </select>
                                    </div>
                                    <div className="col-md-3">
                                        <label className="form-label fw-semibold" htmlFor="export-sort-dir">
                                            Direction
                                        </label>
                                        <select
                                            id="export-sort-dir"
                                            className="form-select"
                                            value={sortDir}
                                            onChange={(e) => setSortDir(e.target.value)}
                                        >
                                            <option value="desc">Descending</option>
                                            <option value="asc">Ascending</option>
                                        </select>
                                    </div>
                                </div>

                                <div className="mb-3">
                                    <div className="d-flex justify-content-between align-items-center mb-2">
                                        <span className="fw-semibold">Columns</span>
                                        <div className="d-flex gap-2">
                                            <button
                                                type="button"
                                                className="btn btn-sm btn-outline-secondary"
                                                onClick={() =>
                                                    setSelectedColumns(availableFields.map(([k]) => k))
                                                }
                                            >
                                                Select All
                                            </button>
                                            <button
                                                type="button"
                                                className="btn btn-sm btn-outline-secondary"
                                                onClick={() => setSelectedColumns([])}
                                            >
                                                Clear
                                            </button>
                                        </div>
                                    </div>
                                    <div className="row g-2">
                                        {availableFields.map(([key, meta]) => (
                                            <div key={key} className="col-6 col-md-3">
                                                <div className="form-check">
                                                    <input
                                                        id={`col-${key}`}
                                                        type="checkbox"
                                                        className="form-check-input"
                                                        checked={selectedColumns.includes(key)}
                                                        onChange={() => toggleColumn(key)}
                                                    />
                                                    <label className="form-check-label" htmlFor={`col-${key}`}>
                                                        {meta.label}
                                                    </label>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>

                                <div className="mb-3">
                                    <div className="d-flex justify-content-between align-items-center mb-2">
                                        <span className="fw-semibold">Filters</span>
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-primary"
                                            onClick={addFilterRow}
                                        >
                                            + Add Filter
                                        </button>
                                    </div>
                                    {filters.length === 0 ? (
                                        <p className="text-muted small mb-0">
                                            No filters applied — exports all store records.
                                        </p>
                                    ) : (
                                        filters.map((row, idx) => (
                                            <div key={idx} className="row g-2 mb-2 align-items-center">
                                                <div className="col-md-4">
                                                    <select
                                                        className="form-select form-select-sm"
                                                        value={row.field}
                                                        onChange={(e) =>
                                                            updateFilterRow(idx, { field: e.target.value })
                                                        }
                                                    >
                                                        {availableFields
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
                                                        value={row.operator}
                                                        onChange={(e) =>
                                                            updateFilterRow(idx, { operator: e.target.value })
                                                        }
                                                    >
                                                        {FILTER_OPERATORS.map((op) => (
                                                            <option key={op.value} value={op.value}>
                                                                {op.label}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                                <div className="col-md-4">
                                                    <input
                                                        type="text"
                                                        className="form-control form-control-sm"
                                                        placeholder="Value"
                                                        disabled={row.operator === "is_null"}
                                                        value={row.value}
                                                        onChange={(e) =>
                                                            updateFilterRow(idx, { value: e.target.value })
                                                        }
                                                    />
                                                </div>
                                                <div className="col-md-1">
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-danger"
                                                        onClick={() => removeFilterRow(idx)}
                                                    >
                                                        ×
                                                    </button>
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>

                                <div className="row g-3 align-items-end mb-3">
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="record-scope">
                                            Record Scope
                                        </label>
                                        <select
                                            id="record-scope"
                                            className="form-select"
                                            value={recordScope}
                                            onChange={(e) => setRecordScope(e.target.value)}
                                        >
                                            <option value="all">All Matching Records</option>
                                            <option value="selected">Selected Record IDs</option>
                                        </select>
                                    </div>
                                    {recordScope === "selected" && (
                                        <div className="col-md-5">
                                            <label className="form-label fw-semibold" htmlFor="selected-ids">
                                                Record IDs (comma-separated)
                                            </label>
                                            <input
                                                id="selected-ids"
                                                type="text"
                                                className="form-control"
                                                placeholder="e.g. 101, 102, 105"
                                                value={selectedIdsText}
                                                onChange={(e) => setSelectedIdsText(e.target.value)}
                                            />
                                        </div>
                                    )}
                                    <div className="col-md-3">
                                        <div className="form-check">
                                            <input
                                                id="queue-export"
                                                type="checkbox"
                                                className="form-check-input"
                                                checked={queueExport}
                                                onChange={(e) => setQueueExport(e.target.checked)}
                                            />
                                            <label className="form-check-label" htmlFor="queue-export">
                                                Run in background queue
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <div className="d-flex gap-2">
                                    <button
                                        type="button"
                                        className="btn btn-outline-primary"
                                        disabled={loadingAction}
                                        onClick={handlePreview}
                                    >
                                        Preview Dataset
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-primary"
                                        disabled={loadingAction}
                                        onClick={handleRunExport}
                                    >
                                        {loadingAction ? "Processing..." : `Export ${format.toUpperCase()}`}
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                </div>

                {previewData && (
                    <div className="card mb-4">
                        <div className="card-header">
                            <h6 className="mb-0">Preview ({previewData.row_count ?? previewData.rows?.length ?? 0} rows)</h6>
                        </div>
                        <div className="table-responsive">
                            <table className="table table-sm table-striped mb-0">
                                <thead>
                                    <tr>
                                        {(previewData.columns || []).map((col) => (
                                            <th key={col}>{col}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {(previewData.rows || []).length === 0 ? (
                                        <tr>
                                            <td colSpan={Math.max(1, (previewData.columns || []).length)} className="text-center text-muted py-3">
                                                No matching records found.
                                            </td>
                                        </tr>
                                    ) : (
                                        previewData.rows.map((r, idx) => (
                                            <tr key={idx}>
                                                {(previewData.columns || []).map((col) => (
                                                    <td key={col}>{r[col] ?? ""}</td>
                                                ))}
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                <div className="card">
                    <div className="card-header d-flex justify-content-between align-items-center">
                        <h6 className="mb-0">Export Job Progress & Download History</h6>
                        <button
                            type="button"
                            className="btn btn-sm btn-outline-secondary"
                            onClick={loadExportHistory}
                        >
                            Refresh
                        </button>
                    </div>
                    <div className="table-responsive">
                        <table className="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Module</th>
                                    <th>Format</th>
                                    <th>Status</th>
                                    <th>Rows</th>
                                    <th>Expires</th>
                                    <th className="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {exportHistory.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="text-center text-muted py-3">
                                            No export jobs yet for this store.
                                        </td>
                                    </tr>
                                ) : (
                                    exportHistory.map((job) => (
                                        <tr key={job.id}>
                                            <td>#{job.id}</td>
                                            <td>{job.module}</td>
                                            <td className="text-uppercase">{job.format}</td>
                                            <td>
                                                <span
                                                    className={`badge ${
                                                        job.status === "completed"
                                                            ? "bg-success"
                                                            : job.status === "failed"
                                                            ? "bg-danger"
                                                            : "bg-warning text-dark"
                                                    }`}
                                                >
                                                    {job.status}
                                                </span>
                                            </td>
                                            <td>{job.row_count ?? "-"}</td>
                                            <td>{job.expires_at ? String(job.expires_at).slice(0, 16) : "-"}</td>
                                            <td className="text-end">
                                                {job.status === "completed" ? (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-primary"
                                                        onClick={() => handleDownload(job)}
                                                    >
                                                        Download
                                                    </button>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-secondary"
                                                        onClick={() => handleRefreshJob(job.id)}
                                                    >
                                                        Check Status
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </MasterLayout>
    );
};

export default CustomExportPage;
