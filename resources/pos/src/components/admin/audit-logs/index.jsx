import React, { useEffect, useState, useCallback } from "react";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import apiConfig from "../../../config/apiConfig";
import { normalizePaginatedResponse } from "../../../shared/utils/paginatedResponse";
import moment from "moment";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faShieldAlt,
    faEye,
    faSearch,
    faCalendarAlt,
    faRedo,
} from "@fortawesome/free-solid-svg-icons";
import { Modal, Button } from "react-bootstrap-v5";
import ThemedSelect from "../../../shared/select/ThemedSelect";
import StockMateDatePicker from "../../../shared/date-picker/StockMateDatePicker";
import ReportCustomizationPanel from "../../../shared/reports/ReportCustomizationPanel";

const ACTION_TYPE_OPTIONS = [
    { value: "trial_extended", label: "Trial Extended" },
    { value: "grace_extended", label: "Grace Extended" },
    { value: "subscription_extended", label: "Subscription Extended" },
    { value: "status_updated", label: "Status Updated" },
    { value: "suspended", label: "Subscription Suspended" },
    { value: "reactivated", label: "Subscription Reactivated" },
    { value: "cancelled", label: "Subscription Cancelled" },
    { value: "plan_assigned", label: "Plan Assigned" },
    { value: "plan_changed", label: "Plan Changed" },
    { value: "offer_assigned", label: "Offer Assigned" },
    { value: "offer_revoked", label: "Offer Revoked" },
    { value: "offer_redeemed", label: "Offer Redeemed" },
    { value: "plan_limit_modified", label: "Plan Limit Modified" },
];

const SubscriptionAuditLogs = () => {
    const [logs, setLogs] = useState([]);
    const [adminUsers, setAdminUsers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [errorMsg, setErrorMsg] = useState("");

    const [page, setPage] = useState(1);
    const [pageSize] = useState(25);
    const [totalRecords, setTotalRecords] = useState(0);
    const [lastPage, setLastPage] = useState(1);

    const [search, setSearch] = useState("");
    const [userFilter, setUserFilter] = useState("");
    const [actionFilter, setActionFilter] = useState("");
    const [dateFrom, setDateFrom] = useState("");
    const [dateTo, setDateTo] = useState("");

    const [selectedLog, setSelectedLog] = useState(null);
    const [showDetailModal, setShowDetailModal] = useState(false);

    useEffect(() => {
        apiConfig
            .get("sadmin/admin-users?pageSize=100")
            .then((res) => {
                setAdminUsers(normalizePaginatedResponse(res).items);
            })
            .catch(() => {
                // Non-blocking customer filter hydration
            });
    }, []);

    const loadLogs = useCallback(() => {
        setLoading(true);
        setErrorMsg("");

        const params = new URLSearchParams();
        params.set("page", String(page));
        params.set("pageSize", String(pageSize));
        if (search.trim()) params.set("search", search.trim());
        if (userFilter) params.set("user_id", userFilter);
        if (actionFilter) params.set("action_type", actionFilter);
        if (dateFrom) params.set("date_from", `${dateFrom} 00:00:00`);
        if (dateTo) params.set("date_to", `${dateTo} 23:59:59`);

        apiConfig
            .get(`sadmin/subscription-audit-logs?${params.toString()}`)
            .then((res) => {
                const { items, meta } = normalizePaginatedResponse(res);
                setLogs(items);
                setTotalRecords(meta.total);
                setLastPage(meta.lastPage);
            })
            .catch((err) => {
                setLogs([]);
                setErrorMsg(
                    err?.response?.data?.message ||
                        "Failed to load subscription audit logs. Please try again."
                );
            })
            .finally(() => {
                setLoading(false);
            });
    }, [page, pageSize, search, userFilter, actionFilter, dateFrom, dateTo]);

    useEffect(() => {
        loadLogs();
    }, [loadLogs]);

    const handleResetFilters = () => {
        setSearch("");
        setUserFilter("");
        setActionFilter("");
        setDateFrom("");
        setDateTo("");
        setPage(1);
    };

    const handleViewDetail = (log) => {
        setSelectedLog(log);
        setShowDetailModal(true);
    };

    const getActionBadge = (type) => {
        const t = (type || "").toLowerCase();
        if (t.includes("suspend") || t.includes("cancel") || t.includes("revok")) {
            return <span className="badge bg-light-danger text-danger text-uppercase">{type}</span>;
        }
        if (t.includes("extend") || t.includes("trial") || t.includes("grace")) {
            return <span className="badge bg-light-warning text-warning text-uppercase">{type}</span>;
        }
        if (t.includes("reactivat") || t.includes("assign") || t.includes("creat") || t.includes("redeem")) {
            return <span className="badge bg-light-success text-success text-uppercase">{type}</span>;
        }
        return <span className="badge bg-light-primary text-primary text-uppercase">{type}</span>;
    };

    const getPerformerInfo = (log) => {
        const p = log?.performer || log?.actor || null;
        if (!p) {
            return {
                name: log?.performed_by || log?.actor_user_id ? `User #${log?.performed_by || log?.actor_user_id}` : "System Automated",
                email: "",
            };
        }
        const fullName = [p.first_name, p.last_name].filter(Boolean).join(" ").trim();
        return {
            name: fullName || p.name || `User #${p.id}`,
            email: p.email || "",
        };
    };

    const getTenantInfo = (log) => {
        const u = log?.user || log?.account_owner || null;
        if (!u) {
            return {
                name: log?.user_id ? `Tenant #${log.user_id}` : "Global / System",
                email: "",
                tenantId: "",
            };
        }
        const fullName = [u.first_name, u.last_name].filter(Boolean).join(" ").trim();
        return {
            name: fullName || u.name || `Tenant #${u.id}`,
            email: u.email || "",
            tenantId: u.tenant_id || "",
        };
    };

    const safeLogs = Array.isArray(logs) ? logs : [];
    const hasFilters = Boolean(search || userFilter || actionFilter || dateFrom || dateTo);

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Subscription Audit Trail" />

            <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <h2 className="mb-1 text-dark fw-bold">Subscription Audit Trail</h2>
                    <p className="text-muted mb-0">
                        Immutable, append-only security log tracking all administrative plan, quota, and subscription modifications.
                    </p>
                </div>
                <div>
                    <ReportCustomizationPanel
                        module="audit_logs"
                        title="SUBSCRIPTION AUDIT LOGS"
                        isSuperAdmin={true}
                        defaultFilters={{
                            startDate: dateFrom || "",
                            endDate: dateTo || "",
                            search: search || "",
                        }}
                        columns={[
                            { key: "created_at", label: "Timestamp", type: "date" },
                            { key: "action_type", label: "Action", type: "string" },
                            { key: "actor_email", label: "Actor", type: "string" },
                            { key: "customer_email", label: "Tenant / Customer", type: "string" },
                            { key: "reason", label: "Reason", type: "string" },
                        ]}
                        rows={(safeLogs || []).map((log) => ({
                            created_at: log.created_at ? moment(log.created_at).format("YYYY-MM-DD HH:mm") : "—",
                            action_type: log.action_type || log.action || "—",
                            actor_email: log.actor_email || log.actor_name || "System",
                            customer_email: log.customer_email || log.customer_name || "—",
                            reason: log.reason || "—",
                        }))}
                    />
                </div>
            </div>

            {/* Search & Filters */}
            <div className="card mb-4">
                <div className="card-body py-3">
                    <div className="row g-2 align-items-end">
                        <div className="col-md-3 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="audit-search">
                                Search
                            </label>
                            <div className="input-group input-group-sm">
                                <span className="input-group-text">
                                    <FontAwesomeIcon icon={faSearch} />
                                </span>
                                <input
                                    id="audit-search"
                                    type="text"
                                    className="form-control"
                                    placeholder="Reason, actor, email..."
                                    value={search}
                                    onChange={(e) => {
                                        setSearch(e.target.value);
                                        setPage(1);
                                    }}
                                />
                            </div>
                        </div>
                        <div className="col-md-2 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="audit-customer-filter">
                                Customer / Tenant
                            </label>
                            <ThemedSelect
                                inputId="audit-customer-filter"
                                size="sm"
                                value={userFilter}
                                onChange={(val) => {
                                    setUserFilter(val);
                                    setPage(1);
                                }}
                                options={[
                                    { value: "", label: "All Customers" },
                                    ...adminUsers.map((u) => ({
                                        value: String(u.id),
                                        label: u.attributes?.first_name
                                            ? `${u.attributes.first_name} ${u.attributes.last_name || ""}`.trim()
                                            : u.email || `User #${u.id}`,
                                    })),
                                ]}
                            />
                        </div>
                        <div className="col-md-2 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="audit-action-filter">
                                Action Type
                            </label>
                            <ThemedSelect
                                inputId="audit-action-filter"
                                size="sm"
                                value={actionFilter}
                                onChange={(val) => {
                                    setActionFilter(val);
                                    setPage(1);
                                }}
                                options={[
                                    { value: "", label: "All Event Types" },
                                    ...ACTION_TYPE_OPTIONS,
                                ]}
                            />
                        </div>
                        <div className="col-md-2 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="audit-date-from">
                                From Date
                            </label>
                            <StockMateDatePicker
                                id="audit-date-from"
                                size="sm"
                                value={dateFrom}
                                maxDate={dateTo || undefined}
                                onChange={(val) => {
                                    setDateFrom(val);
                                    setPage(1);
                                }}
                            />
                        </div>
                        <div className="col-md-2 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="audit-date-to">
                                To Date
                            </label>
                            <StockMateDatePicker
                                id="audit-date-to"
                                size="sm"
                                value={dateTo}
                                minDate={dateFrom || undefined}
                                onChange={(val) => {
                                    setDateTo(val);
                                    setPage(1);
                                }}
                            />
                        </div>
                        <div className="col-md-1 col-sm-6">
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-secondary w-100"
                                title="Reset Filters"
                                onClick={handleResetFilters}
                            >
                                <FontAwesomeIcon icon={faRedo} />
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div className="card">
                <div className="card-body p-0">
                    {loading ? (
                        <div className="text-center py-5 text-muted">
                            <span className="spinner-border spinner-border-sm me-2" role="status" />
                            Loading audit records...
                        </div>
                    ) : errorMsg ? (
                        <div className="text-center py-5 text-danger">
                            <p className="mb-2 fw-semibold">{errorMsg}</p>
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-primary"
                                onClick={loadLogs}
                            >
                                Retry
                            </button>
                        </div>
                    ) : safeLogs.length === 0 ? (
                        <div className="text-center py-5 text-muted">
                            <FontAwesomeIcon icon={faShieldAlt} className="fs-1 mb-3 text-secondary" />
                            <h5>No Audit Events Found</h5>
                            <p className="fs-7">
                                {hasFilters
                                    ? "No audit records match the active filters."
                                    : "All future administrative actions will automatically be recorded here."}
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="table-responsive">
                                <table className="table table-row-dashed table-row-gray-300 align-middle gs-4 gy-4 mb-0 sm-sticky-action-table">
                                    <thead className="bg-light">
                                        <tr className="fw-bold fs-7 text-gray-800 border-bottom-2">
                                            <th className="min-w-140px">Timestamp</th>
                                            <th className="min-w-90px">Sub ID</th>
                                            <th className="min-w-130px">Event Type</th>
                                            <th className="min-w-160px">Performed By</th>
                                            <th className="min-w-160px">Customer / Tenant</th>
                                            <th className="min-w-220px">Reason & Changes</th>
                                            <th className="min-w-80px text-end pe-4">Detail</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {safeLogs.map((log) => {
                                            const actor = getPerformerInfo(log);
                                            const tenant = getTenantInfo(log);

                                            return (
                                                <tr key={log.id}>
                                                    <td>
                                                        <div className="fw-semibold text-dark">
                                                            {log.created_at
                                                                ? moment(log.created_at).format("MMM DD, YYYY")
                                                                : "—"}
                                                        </div>
                                                        {log.created_at && (
                                                            <div className="text-muted fs-8">
                                                                <FontAwesomeIcon icon={faCalendarAlt} className="me-1" />
                                                                {moment(log.created_at).format("hh:mm:ss A")}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="fw-semibold text-gray-700">
                                                        {log.subscription_id ? `#${log.subscription_id}` : "—"}
                                                    </td>
                                                    <td>{getActionBadge(log.action_type || log.event_type)}</td>
                                                    <td>
                                                        <div className="fw-bold text-gray-800">{actor.name}</div>
                                                        {actor.email && (
                                                            <div className="text-muted fs-8">{actor.email}</div>
                                                        )}
                                                    </td>
                                                    <td>
                                                        <div className="fw-bold text-gray-800">{tenant.name}</div>
                                                        {tenant.email && (
                                                            <div className="text-muted fs-8">{tenant.email}</div>
                                                        )}
                                                        {tenant.tenantId && (
                                                            <div className="text-muted fs-8">{tenant.tenantId}</div>
                                                        )}
                                                    </td>
                                                    <td>
                                                        <div
                                                            className="text-gray-700 fs-7"
                                                            style={{
                                                                maxWidth: "280px",
                                                                whiteSpace: "normal",
                                                                wordBreak: "break-word",
                                                            }}
                                                        >
                                                            {log.reason ? `"${log.reason}"` : "—"}
                                                        </div>
                                                    </td>
                                                    <td className="text-end pe-4">
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-icon btn-bg-light btn-active-color-primary"
                                                            title="View Payload Details"
                                                            onClick={() => handleViewDetail(log)}
                                                        >
                                                            <FontAwesomeIcon icon={faEye} />
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination */}
                            <div className="d-flex flex-wrap justify-content-between align-items-center px-4 py-3 border-top">
                                <div className="text-muted fs-7">
                                    Showing page {page} of {lastPage} ({totalRecords} total records)
                                </div>
                                <div className="d-flex gap-2">
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-outline-secondary"
                                        disabled={page <= 1}
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                    >
                                        Previous
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-outline-secondary"
                                        disabled={page >= lastPage}
                                        onClick={() => setPage((p) => p + 1)}
                                    >
                                        Next
                                    </button>
                                </div>
                            </div>
                        </>
                    )}
                </div>
            </div>

            {/* Detail Modal */}
            <Modal
                show={showDetailModal}
                onHide={() => {
                    setShowDetailModal(false);
                    setSelectedLog(null);
                }}
                size="lg"
                centered
            >
                <Modal.Header closeButton>
                    <Modal.Title className="d-flex align-items-center gap-2">
                        <FontAwesomeIcon icon={faShieldAlt} className="text-primary" />
                        <span>Audit Log Entry #{selectedLog?.id}</span>
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {selectedLog && (() => {
                        const actor = getPerformerInfo(selectedLog);
                        const tenant = getTenantInfo(selectedLog);
                        const previousState = selectedLog.previous_state ?? selectedLog.old_values ?? null;
                        const newState = selectedLog.new_state ?? selectedLog.new_values ?? null;

                        return (
                            <div>
                                <div className="row g-3 mb-4">
                                    <div className="col-md-6">
                                        <div className="p-3 bg-light rounded">
                                            <div className="fs-7 text-muted">Event Type</div>
                                            <div className="fw-bold mt-1">
                                                {selectedLog.action_type || selectedLog.event_type}
                                            </div>
                                        </div>
                                    </div>
                                    <div className="col-md-6">
                                        <div className="p-3 bg-light rounded">
                                            <div className="fs-7 text-muted">Recorded Timestamp</div>
                                            <div className="fw-bold mt-1">
                                                {selectedLog.created_at
                                                    ? moment(selectedLog.created_at).format("YYYY-MM-DD HH:mm:ss")
                                                    : "—"}
                                            </div>
                                        </div>
                                    </div>
                                    <div className="col-md-6">
                                        <div className="p-3 bg-light rounded">
                                            <div className="fs-7 text-muted">Administrative Actor</div>
                                            <div className="fw-bold mt-1">{actor.name}</div>
                                            {actor.email && <div className="text-muted fs-8">{actor.email}</div>}
                                        </div>
                                    </div>
                                    <div className="col-md-6">
                                        <div className="p-3 bg-light rounded">
                                            <div className="fs-7 text-muted">Account Owner / Tenant</div>
                                            <div className="fw-bold mt-1">{tenant.name}</div>
                                            {tenant.email && <div className="text-muted fs-8">{tenant.email}</div>}
                                        </div>
                                    </div>
                                    <div className="col-12">
                                        <div className="p-3 bg-light rounded">
                                            <div className="fs-7 text-muted">Mandatory Reason</div>
                                            <div className="fw-semibold mt-1">
                                                {selectedLog.reason || "None recorded"}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div className="row g-3">
                                    <div className="col-md-6">
                                        <h6 className="text-muted fw-bold">Previous State</h6>
                                        <pre className="p-3 bg-dark text-light rounded fs-8" style={{ maxHeight: "250px" }}>
                                            {previousState && Object.keys(previousState).length > 0
                                                ? JSON.stringify(previousState, null, 2)
                                                : "No previous state (New record)"}
                                        </pre>
                                    </div>
                                    <div className="col-md-6">
                                        <h6 className="text-muted fw-bold">Applied Changes</h6>
                                        <pre className="p-3 bg-dark text-light rounded fs-8" style={{ maxHeight: "250px" }}>
                                            {newState && Object.keys(newState).length > 0
                                                ? JSON.stringify(newState, null, 2)
                                                : "No changes recorded"}
                                        </pre>
                                    </div>
                                </div>
                            </div>
                        );
                    })()}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setShowDetailModal(false)}>
                        Close
                    </Button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

export default SubscriptionAuditLogs;
