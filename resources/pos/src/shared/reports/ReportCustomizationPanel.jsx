import React, { useContext, useMemo, useRef, useState } from "react";
import { ReactReduxContext } from "react-redux";
import apiConfig from "../../config/apiConfig";
import ReportColumnSelector from "./ReportColumnSelector";
import ReportFilterBuilder from "./ReportFilterBuilder";
import ReportSortingControl from "./ReportSortingControl";
import ReportGroupingControl from "./ReportGroupingControl";
import SavedReportTemplates from "./SavedReportTemplates";
import ReportPreview from "./ReportPreview";
import ReportExportMenu from "./ReportExportMenu";
import A4PrintLayout from "../documents/A4PrintLayout";
import { PRINT_FORMATS, openIsolatedPrintWindow } from "../documents/PrintSettings";

/**
 * Centralized StockMate Orange Report Customization & Multi-Format Export Panel.
 * Supports column show/hide/reorder, filters, sorting, grouping, saved templates,
 * live preview, Direct Print, and full-dataset PDF / XLSX / CSV exports.
 */
const ReportCustomizationPanel = ({
    module,
    title = "REPORT",
    columns = [],
    rows = [],
    defaultFilters = {},
    currencySymbol = "৳",
    isSuperAdmin = false,
    storeId = null,
}) => {
    const reduxCtx = useContext(ReactReduxContext);
    const frontSettingVal = reduxCtx?.store?.getState()?.frontSetting?.value || {};

    const defaultSelectedColumns = useMemo(() => columns.map((c) => c.key), [columns]);
    const [expanded, setExpanded] = useState(false);
    const [selectedColumns, setSelectedColumns] = useState(defaultSelectedColumns);
    const [startDate, setStartDate] = useState(defaultFilters.startDate || "");
    const [endDate, setEndDate] = useState(defaultFilters.endDate || "");
    const [search, setSearch] = useState(defaultFilters.search || "");
    const [sortBy, setSortBy] = useState("");
    const [sortDir, setSortDir] = useState("desc");
    const [groupBy, setGroupBy] = useState("");
    const [previewOpen, setPreviewOpen] = useState(false);
    const [previewData, setPreviewData] = useState(null);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [exportingFormat, setExportingFormat] = useState("");
    const [errorMsg, setErrorMsg] = useState("");
    const hiddenPrintRef = useRef(null);

    const apiPrefix = isSuperAdmin ? "sadmin/reports" : "reports";

    const buildRequestPayload = (format = null) => ({
        module,
        title,
        ...(format ? { format } : {}),
        start_date: startDate || null,
        end_date: endDate || null,
        warehouse_id: defaultFilters.warehouseId || null,
        store_id: storeId || null,
        search: search || null,
        selected_columns: selectedColumns,
        sort_by: sortBy || null,
        sort_dir: sortDir,
        group_by: groupBy || null,
        filters: [
            ...(startDate || endDate ? [{ label: "Date Range", value: `${startDate || "..."} to ${endDate || "..."}` }] : []),
            ...(search ? [{ label: "Search", value: search }] : []),
        ],
        columns,
        rows,
    });

    const visibleColumns = useMemo(
        () =>
            selectedColumns
                .map((k) => columns.find((c) => c.key === k))
                .filter(Boolean),
        [columns, selectedColumns]
    );

    const handlePreview = async () => {
        setPreviewOpen(true);
        setPreviewLoading(true);
        setErrorMsg("");
        try {
            const res = await apiConfig.post(`${apiPrefix}/preview`, buildRequestPayload());
            setPreviewData(res?.data?.data || { title, columns: visibleColumns, rows });
        } catch (_) {
            setPreviewData({
                title,
                columns: visibleColumns,
                rows,
                total_rows: rows.length,
                store: {
                    name: frontSettingVal.company_name || frontSettingVal.store_name || "Store",
                    logo: frontSettingVal.store_logo || "",
                },
            });
        } finally {
            setPreviewLoading(false);
        }
    };

    const handleDirectPrint = () => {
        const html = hiddenPrintRef.current?.innerHTML || "";
        openIsolatedPrintWindow(title, html, PRINT_FORMATS.A4);
    };

    const handleExport = async (format) => {
        setExportingFormat(format);
        setErrorMsg("");
        try {
            const res = await apiConfig.post(`${apiPrefix}/export`, buildRequestPayload(format));
            const url = res?.data?.data?.download_url;
            if (!url) {
                throw new Error("Download URL missing.");
            }
            const link = document.createElement("a");
            link.href = url;
            link.setAttribute("download", `${module}-${format}.${format}`);
            link.setAttribute("target", "_blank");
            link.setAttribute("rel", "noopener noreferrer");
            document.body.appendChild(link);
            link.click();
            link.remove();
        } catch (err) {
            setErrorMsg(err?.response?.data?.message || err?.message || "Export failed.");
        } finally {
            setExportingFormat("");
        }
    };

    const handleApplyTemplate = (cfg) => {
        if (Array.isArray(cfg.selectedColumns) && cfg.selectedColumns.length > 0) {
            setSelectedColumns(cfg.selectedColumns);
        }
        if (cfg.startDate !== undefined) setStartDate(cfg.startDate);
        if (cfg.endDate !== undefined) setEndDate(cfg.endDate);
        if (cfg.search !== undefined) setSearch(cfg.search);
        if (cfg.sortBy !== undefined) setSortBy(cfg.sortBy);
        if (cfg.sortDir !== undefined) setSortDir(cfg.sortDir);
        if (cfg.groupBy !== undefined) setGroupBy(cfg.groupBy);
    };

    const handleResetDefault = () => {
        setSelectedColumns(defaultSelectedColumns);
        setStartDate(defaultFilters.startDate || "");
        setEndDate(defaultFilters.endDate || "");
        setSearch(defaultFilters.search || "");
        setSortBy("");
        setSortDir("desc");
        setGroupBy("");
    };

    return (
        <div className="mt-3" data-testid="report-customization-panel">
            <div className="d-flex justify-content-end">
                <ReportExportMenu
                    isExpanded={expanded}
                    onToggleCustomize={() => setExpanded((v) => !v)}
                    onPreview={handlePreview}
                    onDirectPrint={handleDirectPrint}
                    onExport={handleExport}
                    exportingFormat={exportingFormat}
                />
            </div>

            {errorMsg && (
                <div className="alert alert-danger py-2 px-3 small mt-2 mb-0" role="alert">
                    {errorMsg}
                </div>
            )}

            {expanded && (
                <div className="card border mt-2 shadow-sm">
                    <div className="card-body p-3">
                        <div className="row g-3">
                            <div className="col-lg-4">
                                <ReportColumnSelector
                                    columns={columns}
                                    selectedColumns={selectedColumns}
                                    onChange={setSelectedColumns}
                                />
                            </div>
                            <div className="col-lg-8 d-flex flex-column gap-3">
                                <ReportFilterBuilder
                                    startDate={startDate}
                                    endDate={endDate}
                                    search={search}
                                    onChange={(patch) => {
                                        if (patch.startDate !== undefined) setStartDate(patch.startDate);
                                        if (patch.endDate !== undefined) setEndDate(patch.endDate);
                                        if (patch.search !== undefined) setSearch(patch.search);
                                    }}
                                />
                                <div className="row g-2">
                                    <div className="col-md-7">
                                        <ReportSortingControl
                                            columns={columns}
                                            sortBy={sortBy}
                                            sortDir={sortDir}
                                            onChange={(patch) => {
                                                if (patch.sortBy !== undefined) setSortBy(patch.sortBy);
                                                if (patch.sortDir !== undefined) setSortDir(patch.sortDir);
                                            }}
                                        />
                                    </div>
                                    <div className="col-md-5">
                                        <ReportGroupingControl
                                            columns={columns}
                                            groupBy={groupBy}
                                            onChange={(patch) => {
                                                if (patch.groupBy !== undefined) setGroupBy(patch.groupBy);
                                            }}
                                        />
                                    </div>
                                </div>
                                <SavedReportTemplates
                                    module={module}
                                    templatesEndpoint={`${apiPrefix}/templates`}
                                    currentConfig={{
                                        selectedColumns,
                                        startDate,
                                        endDate,
                                        search,
                                        sortBy,
                                        sortDir,
                                        groupBy,
                                    }}
                                    onApplyTemplate={handleApplyTemplate}
                                    onResetDefault={handleResetDefault}
                                />
                            </div>
                        </div>
                    </div>
                </div>
            )}

            <div
                ref={hiddenPrintRef}
                aria-hidden="true"
                style={{ position: "fixed", left: "-99999px", top: 0, width: "210mm", visibility: "hidden" }}
            >
                <A4PrintLayout
                    currencySymbol={currencySymbol}
                    documentData={{
                        title,
                        date: new Date().toISOString().slice(0, 10),
                        store: {
                            name: frontSettingVal.company_name || frontSettingVal.store_name || "Store",
                            address: frontSettingVal.address || "",
                            phone: frontSettingVal.phone || "",
                            email: frontSettingVal.email || "",
                            logo: frontSettingVal.store_logo || "",
                        },
                        columns: visibleColumns,
                        rows,
                    }}
                />
            </div>

            <ReportPreview
                show={previewOpen}
                onHide={() => setPreviewOpen(false)}
                previewData={previewData}
                loading={previewLoading}
                currencySymbol={currencySymbol}
                onExport={handleExport}
                exportingFormat={exportingFormat}
            />
        </div>
    );
};

export default ReportCustomizationPanel;
