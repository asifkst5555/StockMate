import React, { useCallback, useEffect, useMemo, useRef, useState } from "react";
import {
    Alert,
    Button,
    Card,
    Col,
    Form,
    Modal,
    Nav,
    Row,
    Spinner,
    Tab,
    Table,
} from "react-bootstrap-v5";
import { useDispatch, useSelector } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faClipboardCheck,
    faHistory,
    faRotateRight,
    faScaleBalanced,
    faShieldHalved,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../../components/MasterLayout";
import TabTitle from "../tab-title/TabTitle";
import { toastType } from "../../constants";
import { addToast } from "../../store/action/toastAction";
import {
    approveLifecycleRequest,
    extractLifecyclePaginatedPayload,
    fetchLifecycleApprovals,
    fetchLifecycleAuditLogs,
    rejectLifecycleRequest,
} from "./lifecycleApi";
import ApprovalRequestDetailModal from "./ApprovalRequestDetailModal";
import AuditLogDetailModal from "./AuditLogDetailModal";
import LifecyclePagination from "./LifecyclePagination";
import ThemedSelect from "../select/ThemedSelect";
import StockMateDatePicker from "../date-picker/StockMateDatePicker";
import {
    formatActionLabel,
    formatEntityLabel,
    formatRoleLabel,
    formatTimestamp,
    formatUserDisplay,
    getActionPillClass,
    getApprovalStatusMeta,
    LIFECYCLE_AUDIT_ACTION_OPTIONS,
    LIFECYCLE_ENTITY_OPTIONS,
    resolveCanDecideApprovals,
    resolveCurrentUserId,
} from "./lifecycleGovernanceHelpers";
import "./LifecycleGovernance.css";

const DEFAULT_APPROVAL_FILTERS = {
    search: "",
    status: "pending",
    entityType: "",
    startDate: "",
    endDate: "",
};

const DEFAULT_AUDIT_FILTERS = {
    search: "",
    entityType: "",
    entityId: "",
    action: "",
    actorUserId: "",
    startDate: "",
    endDate: "",
};

const SEARCH_DEBOUNCE_MS = 280;

const useDebouncedValue = (value, delay = SEARCH_DEBOUNCE_MS) => {
    const [debouncedValue, setDebouncedValue] = useState(value);

    useEffect(() => {
        if (value === debouncedValue) {
            return undefined;
        }
        if (value === "") {
            setDebouncedValue("");
            return undefined;
        }
        const timer = setTimeout(() => {
            setDebouncedValue(value);
        }, delay);

        return () => clearTimeout(timer);
    }, [value, debouncedValue, delay]);

    return debouncedValue;
};

const isCanceledRequestError = (err) =>
    err?.code === "ERR_CANCELED" ||
    err?.name === "CanceledError" ||
    err?.name === "AbortError";

const resolveApiErrorMessage = (err, fallbackMessage) => {
    const validationErrors = err?.response?.data?.errors;
    if (validationErrors && typeof validationErrors === "object") {
        const firstMsg = Object.values(validationErrors).flat().find(Boolean);
        if (firstMsg) return String(firstMsg);
    }
    return err?.response?.data?.message || err?.message || fallbackMessage;
};

const LifecycleAuditViewer = () => {
    const dispatch = useDispatch();
    const { allConfigData, loginUser } = useSelector((state) => state);

    const currentUserId = useMemo(
        () => resolveCurrentUserId(loginUser),
        [loginUser]
    );
    const canDecide = useMemo(
        () => resolveCanDecideApprovals(allConfigData, loginUser),
        [allConfigData, loginUser]
    );

    const [activeTab, setActiveTab] = useState("approvals");

    // Approvals state
    const [approvals, setApprovals] = useState([]);
    const [approvalsMeta, setApprovalsMeta] = useState({
        currentPage: 1,
        lastPage: 1,
        perPage: 15,
        total: 0,
    });
    const [approvalSummary, setApprovalSummary] = useState({
        total: 0,
        pending: 0,
        approved: 0,
        rejected: 0,
        expired: 0,
    });
    const [approvalFilters, setApprovalFilters] = useState(DEFAULT_APPROVAL_FILTERS);
    const [approvalPage, setApprovalPage] = useState(1);
    const [approvalPerPage, setApprovalPerPage] = useState(15);
    const [loadingApprovals, setLoadingApprovals] = useState(false);
    const [approvalsError, setApprovalsError] = useState(null);

    // Audit trail state
    const [auditLogs, setAuditLogs] = useState([]);
    const [auditMeta, setAuditMeta] = useState({
        currentPage: 1,
        lastPage: 1,
        perPage: 15,
        total: 0,
    });
    const [auditSummary, setAuditSummary] = useState({
        total: 0,
        reversals: 0,
        voids: 0,
        archives_restores: 0,
        approvals: 0,
        hard_deletes: 0,
    });
    const [auditActors, setAuditActors] = useState([]);
    const [auditFilters, setAuditFilters] = useState(DEFAULT_AUDIT_FILTERS);
    const [auditPage, setAuditPage] = useState(1);
    const [auditPerPage, setAuditPerPage] = useState(15);
    const [loadingLogs, setLoadingLogs] = useState(false);
    const [auditError, setAuditError] = useState(null);

    const debouncedApprovalSearch = useDebouncedValue(approvalFilters.search, SEARCH_DEBOUNCE_MS);
    const debouncedAuditSearch = useDebouncedValue(auditFilters.search, SEARCH_DEBOUNCE_MS);
    const debouncedAuditEntityId = useDebouncedValue(auditFilters.entityId, SEARCH_DEBOUNCE_MS);

    const approvalsReqIdRef = useRef(0);
    const approvalsAbortRef = useRef(null);
    const auditReqIdRef = useRef(0);
    const auditAbortRef = useRef(null);

    // Modals
    const [selectedRequest, setSelectedRequest] = useState(null);
    const [reviewModal, setReviewModal] = useState(null); // { request, mode: 'approve'|'reject' }
    const [reviewNotes, setReviewNotes] = useState("");
    const [reviewing, setReviewing] = useState(false);
    const [reviewError, setReviewError] = useState(null);
    const [selectedLog, setSelectedLog] = useState(null);

    const loadApprovals = useCallback(async () => {
        if (approvalsAbortRef.current) {
            approvalsAbortRef.current.abort();
        }
        const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
        approvalsAbortRef.current = controller;
        const requestId = ++approvalsReqIdRef.current;

        setLoadingApprovals(true);
        setApprovalsError(null);
        try {
            const res = await fetchLifecycleApprovals(
                {
                    search: debouncedApprovalSearch.trim() || undefined,
                    status: approvalFilters.status || undefined,
                    entity_type: approvalFilters.entityType || undefined,
                    start_date: approvalFilters.startDate || undefined,
                    end_date: approvalFilters.endDate || undefined,
                    page: approvalPage,
                    per_page: approvalPerPage,
                },
                controller ? { signal: controller.signal } : {}
            );
            if (requestId !== approvalsReqIdRef.current) {
                return;
            }

            const parsed = extractLifecyclePaginatedPayload(res);
            setApprovals(parsed.items);
            setApprovalsMeta({
                currentPage: parsed.currentPage,
                lastPage: parsed.lastPage,
                perPage: parsed.perPage,
                total: parsed.total,
            });
            if (parsed.summary) {
                setApprovalSummary(parsed.summary);
            } else {
                const counts = parsed.items.reduce(
                    (acc, item) => {
                        acc.total += 1;
                        const st = String(item?.status || "pending").toLowerCase();
                        if (acc[st] !== undefined) acc[st] += 1;
                        return acc;
                    },
                    { total: 0, pending: 0, approved: 0, rejected: 0, expired: 0 }
                );
                setApprovalSummary(counts);
            }
        } catch (err) {
            if (isCanceledRequestError(err) || requestId !== approvalsReqIdRef.current) {
                return;
            }
            const msg = resolveApiErrorMessage(err, "Failed to load approval requests.");
            setApprovalsError(msg);
            dispatch(
                addToast({
                    text: msg,
                    type: toastType.ERROR,
                })
            );
        } finally {
            if (requestId === approvalsReqIdRef.current) {
                setLoadingApprovals(false);
            }
        }
    }, [
        debouncedApprovalSearch,
        approvalFilters.status,
        approvalFilters.entityType,
        approvalFilters.startDate,
        approvalFilters.endDate,
        approvalPage,
        approvalPerPage,
        dispatch,
    ]);

    const loadAuditLogs = useCallback(async () => {
        if (auditAbortRef.current) {
            auditAbortRef.current.abort();
        }
        const controller = typeof AbortController !== "undefined" ? new AbortController() : null;
        auditAbortRef.current = controller;
        const requestId = ++auditReqIdRef.current;

        setLoadingLogs(true);
        setAuditError(null);
        try {
            const res = await fetchLifecycleAuditLogs(
                {
                    search: debouncedAuditSearch.trim() || undefined,
                    entity_type: auditFilters.entityType || undefined,
                    entity_id: debouncedAuditEntityId.trim() || undefined,
                    action: auditFilters.action || undefined,
                    actor_user_id: auditFilters.actorUserId || undefined,
                    start_date: auditFilters.startDate || undefined,
                    end_date: auditFilters.endDate || undefined,
                    page: auditPage,
                    per_page: auditPerPage,
                },
                controller ? { signal: controller.signal } : {}
            );
            if (requestId !== auditReqIdRef.current) {
                return;
            }

            const parsed = extractLifecyclePaginatedPayload(res);
            setAuditLogs(parsed.items);
            setAuditMeta({
                currentPage: parsed.currentPage,
                lastPage: parsed.lastPage,
                perPage: parsed.perPage,
                total: parsed.total,
            });
            if (parsed.summary) {
                setAuditSummary(parsed.summary);
            } else {
                setAuditSummary({
                    total: parsed.total,
                    reversals: parsed.items.filter((i) => i.action === "reverse").length,
                    voids: parsed.items.filter((i) => i.action === "void").length,
                    archives_restores: parsed.items.filter((i) =>
                        ["archive", "restore"].includes(i.action)
                    ).length,
                    approvals: parsed.items.filter((i) =>
                        ["approval_requested", "approval_approved", "approval_rejected"].includes(i.action)
                    ).length,
                    hard_deletes: parsed.items.filter((i) => i.action === "hard_delete").length,
                });
            }
            if (Array.isArray(parsed.actors)) {
                setAuditActors(parsed.actors);
            }
        } catch (err) {
            if (isCanceledRequestError(err) || requestId !== auditReqIdRef.current) {
                return;
            }
            const msg = resolveApiErrorMessage(err, "Failed to load lifecycle audit logs.");
            setAuditError(msg);
            dispatch(
                addToast({
                    text: msg,
                    type: toastType.ERROR,
                })
            );
        } finally {
            if (requestId === auditReqIdRef.current) {
                setLoadingLogs(false);
            }
        }
    }, [
        debouncedAuditSearch,
        auditFilters.entityType,
        debouncedAuditEntityId,
        auditFilters.action,
        auditFilters.actorUserId,
        auditFilters.startDate,
        auditFilters.endDate,
        auditPage,
        auditPerPage,
        dispatch,
    ]);

    useEffect(() => {
        loadApprovals();
    }, [loadApprovals]);

    useEffect(() => {
        if (activeTab === "audit") {
            loadAuditLogs();
        }
    }, [activeTab, loadAuditLogs]);

    useEffect(() => {
        return () => {
            approvalsAbortRef.current?.abort();
            auditAbortRef.current?.abort();
        };
    }, []);

    const openReviewDecision = (request, mode) => {
        setSelectedRequest(null);
        setReviewModal({ request, mode });
        setReviewError(null);
        setReviewNotes("");
    };

    const submitReview = async (e) => {
        e.preventDefault();
        if (!reviewModal?.request || reviewing) return;

        const { request, mode } = reviewModal;
        const trimmedNote = reviewNotes.trim();
        if (mode === "reject" && trimmedNote.length < 2) {
            setReviewError("Please provide a rejection reason (at least 2 characters).");
            return;
        }

        setReviewing(true);
        setReviewError(null);
        try {
            const res =
                mode === "approve"
                    ? await approveLifecycleRequest(request.id, { note: trimmedNote || undefined })
                    : await rejectLifecycleRequest(request.id, { note: trimmedNote });

            dispatch(
                addToast({
                    text: res?.message || `Request ${mode}d successfully.`,
                })
            );
            setReviewModal(null);
            setReviewNotes("");
            loadApprovals();
            if (activeTab === "audit") {
                loadAuditLogs();
            }
        } catch (err) {
            setReviewError(
                err?.response?.data?.message ||
                    err?.message ||
                    "Failed to process approval decision."
            );
        } finally {
            setReviewing(false);
        }
    };

    const handleApprovalFilterChange = (field, value) => {
        setApprovalFilters((prev) => ({ ...prev, [field]: value }));
        setApprovalPage(1);
    };

    const handleAuditFilterChange = (field, value) => {
        setAuditFilters((prev) => ({ ...prev, [field]: value }));
        setAuditPage(1);
    };

    const approvalStatusOptions = useMemo(
        () => [
            { value: "pending", label: "Pending" },
            { value: "approved", label: "Approved" },
            { value: "rejected", label: "Rejected" },
            { value: "expired", label: "Expired" },
            { value: "", label: "All Statuses" },
        ],
        []
    );

    const entityOptions = useMemo(
        () => [{ value: "", label: "All Entities" }, ...LIFECYCLE_ENTITY_OPTIONS],
        []
    );

    const auditActionOptions = useMemo(
        () => [{ value: "", label: "All Actions" }, ...LIFECYCLE_AUDIT_ACTION_OPTIONS],
        []
    );

    const auditActorOptions = useMemo(
        () => [
            { value: "", label: "All Actors" },
            ...auditActors.map((actor) => ({
                value: String(actor.id),
                label: `${actor.name} (#${actor.id})`,
            })),
        ],
        [auditActors]
    );

    const approvalKpiCards = [
        { key: "", label: "Total Requests", value: approvalSummary.total, cls: "sm-lg-kpi-card--total" },
        { key: "pending", label: "Pending Requests", value: approvalSummary.pending, cls: "sm-lg-kpi-card--pending" },
        { key: "approved", label: "Approved Requests", value: approvalSummary.approved, cls: "sm-lg-kpi-card--approved" },
        { key: "rejected", label: "Rejected Requests", value: approvalSummary.rejected, cls: "sm-lg-kpi-card--rejected" },
        { key: "expired", label: "Expired Requests", value: approvalSummary.expired, cls: "sm-lg-kpi-card--expired" },
    ];

    return (
        <MasterLayout>
            <TabTitle title="Data Lifecycle Governance & Approvals" />
            <div className="container-fluid py-3 sm-lg-page">
                <div className="sm-lg-header d-flex justify-content-between align-items-center mb-3 flex-wrap gap-3">
                    <div className="d-flex align-items-center gap-3">
                        <div className="sm-lg-header__icon">
                            <FontAwesomeIcon icon={faScaleBalanced} />
                        </div>
                        <div>
                            <h3 className="sm-lg-header__title">
                                Data Lifecycle Governance & Approvals
                            </h3>
                            <p className="sm-lg-header__subtitle">
                                Enforce Maker-Checker reversal controls and inspect StockMate's immutable financial & inventory audit trail.
                            </p>
                        </div>
                    </div>
                    <div className="d-flex align-items-center gap-2">
                        <span
                            className={`sm-lg-pill ${
                                canDecide ? "sm-lg-pill--pending" : "sm-lg-pill--entity"
                            }`}
                        >
                            <FontAwesomeIcon icon={faShieldHalved} />
                            {canDecide ? "Supervisor Reviewer" : "Read-Only Audit Access"}
                        </span>
                    </div>
                </div>

                <Card className="sm-lg-card">
                    <Card.Body>
                        <Tab.Container
                            activeKey={activeTab}
                            onSelect={(k) => setActiveTab(k || "approvals")}
                        >
                            <Nav variant="tabs" className="mb-3 sm-lg-tabs">
                                <Nav.Item>
                                    <Nav.Link eventKey="approvals">
                                        <FontAwesomeIcon
                                            icon={faClipboardCheck}
                                            className="sm-lg-tab-icon"
                                        />
                                        <span>Approval Requests</span>
                                        {approvalSummary.pending > 0 && (
                                            <span className="ms-1 sm-lg-pill sm-lg-pill--pending">
                                                {approvalSummary.pending}
                                            </span>
                                        )}
                                    </Nav.Link>
                                </Nav.Item>
                                <Nav.Item>
                                    <Nav.Link eventKey="audit">
                                        <FontAwesomeIcon
                                            icon={faHistory}
                                            className="sm-lg-tab-icon"
                                        />
                                        <span>Immutable Audit Trail</span>
                                    </Nav.Link>
                                </Nav.Item>
                            </Nav>

                            <Tab.Content>
                                <Tab.Pane eventKey="approvals">
                                    <div className="sm-lg-kpi-grid">
                                        {approvalKpiCards.map((kpi) => {
                                            const active = approvalFilters.status === kpi.key;
                                            return (
                                                <button
                                                    key={kpi.label}
                                                    type="button"
                                                    className={`sm-lg-kpi-card sm-lg-kpi-card--interactive ${kpi.cls} ${
                                                        active ? "sm-lg-kpi-card--active" : ""
                                                    }`}
                                                    onClick={() =>
                                                        handleApprovalFilterChange("status", kpi.key)
                                                    }
                                                >
                                                    <div className="sm-lg-kpi-card__label">
                                                        {kpi.label}
                                                    </div>
                                                    <div className="sm-lg-kpi-card__value">
                                                        {kpi.value}
                                                    </div>
                                                </button>
                                            );
                                        })}
                                    </div>

                                    <div className="sm-lg-filter-bar">
                                        <Row className="g-2 align-items-end">
                                            <Col xl={2} lg={4} md={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Search
                                                </Form.Label>
                                                <Form.Control
                                                    type="search"
                                                    size="sm"
                                                    className="sm-lg-filter-input"
                                                    placeholder="ID, entity, reference, requester..."
                                                    value={approvalFilters.search}
                                                    onChange={(e) =>
                                                        handleApprovalFilterChange("search", e.target.value)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={4} md={3} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Status
                                                </Form.Label>
                                                <ThemedSelect
                                                    size="sm"
                                                    ariaLabel="Approval status filter"
                                                    options={approvalStatusOptions}
                                                    value={approvalFilters.status}
                                                    isSearchable={false}
                                                    onChange={(val) =>
                                                        handleApprovalFilterChange("status", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={4} md={3} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Entity Type
                                                </Form.Label>
                                                <ThemedSelect
                                                    size="sm"
                                                    ariaLabel="Approval entity filter"
                                                    options={entityOptions}
                                                    value={approvalFilters.entityType}
                                                    onChange={(val) =>
                                                        handleApprovalFilterChange("entityType", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={4} md={4} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    From Date
                                                </Form.Label>
                                                <StockMateDatePicker
                                                    size="sm"
                                                    ariaLabel="Approval from date"
                                                    placeholder="YYYY-MM-DD"
                                                    value={approvalFilters.startDate}
                                                    maxDate={approvalFilters.endDate || undefined}
                                                    onChange={(val) =>
                                                        handleApprovalFilterChange("startDate", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={4} md={4} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    To Date
                                                </Form.Label>
                                                <StockMateDatePicker
                                                    size="sm"
                                                    ariaLabel="Approval to date"
                                                    placeholder="YYYY-MM-DD"
                                                    value={approvalFilters.endDate}
                                                    minDate={approvalFilters.startDate || undefined}
                                                    onChange={(val) =>
                                                        handleApprovalFilterChange("endDate", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={4} md={4} className="d-flex gap-2 justify-content-lg-end">
                                                <Button
                                                    variant="outline-secondary"
                                                    size="sm"
                                                    className="sm-lg-filter-btn"
                                                    title="Reset filters"
                                                    onClick={() => {
                                                        setApprovalFilters(DEFAULT_APPROVAL_FILTERS);
                                                        setApprovalPage(1);
                                                    }}
                                                >
                                                    Reset
                                                </Button>
                                                <Button
                                                    className="sm-lg-btn-outline-orange sm-lg-filter-btn"
                                                    size="sm"
                                                    onClick={loadApprovals}
                                                    title="Refresh queue"
                                                >
                                                    <FontAwesomeIcon icon={faRotateRight} />
                                                    <span className="visually-hidden">Refresh Queue</span>
                                                </Button>
                                            </Col>
                                        </Row>
                                    </div>

                                    {loadingApprovals ? (
                                        <div className="text-center py-5">
                                            <Spinner animation="border" style={{ color: "#f97316" }} />
                                            <div className="small text-muted mt-2">
                                                Loading approval queue...
                                            </div>
                                        </div>
                                    ) : approvalsError ? (
                                        <Alert
                                            variant="danger"
                                            role="alert"
                                            className="d-flex justify-content-between align-items-center flex-wrap gap-2"
                                        >
                                            <div>
                                                <strong>Unable to Load Approval Queue:</strong>{" "}
                                                {approvalsError}
                                            </div>
                                            <Button
                                                size="sm"
                                                variant="outline-danger"
                                                onClick={loadApprovals}
                                            >
                                                Retry
                                            </Button>
                                        </Alert>
                                    ) : approvals.length === 0 ? (
                                        <div className="text-center py-5 text-muted">
                                            No approval requests found for the selected criteria.
                                        </div>
                                    ) : (
                                        <div className="table-responsive">
                                            <Table hover className="align-middle sm-lg-table mb-0">
                                                <thead>
                                                    <tr>
                                                        <th>Request ID</th>
                                                        <th>Entity / Reference</th>
                                                        <th>Operation</th>
                                                        <th>Requester</th>
                                                        <th>Requester Role</th>
                                                        <th>Reason</th>
                                                        <th>Requested Date</th>
                                                        <th>Status</th>
                                                        <th className="text-end">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {approvals.map((req) => {
                                                        const isOwn = Boolean(
                                                            currentUserId &&
                                                                Number(req.requested_by) === Number(currentUserId)
                                                        );
                                                        const statusMeta = getApprovalStatusMeta(req.status);
                                                        const isPending = req.status === "pending";

                                                        return (
                                                            <tr key={req.id}>
                                                                <td className="fw-bold text-nowrap">
                                                                    #{req.id}
                                                                </td>
                                                                <td>
                                                                    <div className="d-flex flex-column">
                                                                        <span className="fw-semibold text-dark">
                                                                            {formatEntityLabel(req.entity_type)} #{req.entity_id}
                                                                        </span>
                                                                        {req.entity_reference && (
                                                                            <span className="small text-muted">
                                                                                {req.entity_reference}
                                                                            </span>
                                                                        )}
                                                                    </div>
                                                                </td>
                                                                <td>
                                                                    <span
                                                                        className={`sm-lg-pill ${getActionPillClass(
                                                                            req.action
                                                                        )}`}
                                                                    >
                                                                        {formatActionLabel(req.action)}
                                                                    </span>
                                                                </td>
                                                                <td>
                                                                    {formatUserDisplay(req.requester, req.requested_by)}
                                                                </td>
                                                                <td>
                                                                    <span className="sm-lg-pill sm-lg-pill--entity">
                                                                        {formatRoleLabel(req.requested_role)}
                                                                    </span>
                                                                </td>
                                                                <td>
                                                                    <div
                                                                        className="sm-lg-truncate"
                                                                        title={req.reason || ""}
                                                                    >
                                                                        {req.reason || "—"}
                                                                    </div>
                                                                </td>
                                                                <td className="text-nowrap small text-muted">
                                                                    {formatTimestamp(req.created_at)}
                                                                </td>
                                                                <td>
                                                                    <span className={`sm-lg-pill ${statusMeta.pillClass}`}>
                                                                        {statusMeta.label}
                                                                    </span>
                                                                </td>
                                                                <td className="text-end">
                                                                    <div className="d-inline-flex gap-1 align-items-center">
                                                                        <Button
                                                                            size="sm"
                                                                            variant="outline-secondary"
                                                                            onClick={() => setSelectedRequest(req)}
                                                                        >
                                                                            Details
                                                                        </Button>
                                                                        {isPending && canDecide && (
                                                                            <>
                                                                                <Button
                                                                                    size="sm"
                                                                                    variant="success"
                                                                                    disabled={isOwn}
                                                                                    title={
                                                                                        isOwn
                                                                                            ? "Requesters cannot approve their own request"
                                                                                            : "Approve request"
                                                                                    }
                                                                                    onClick={() =>
                                                                                        openReviewDecision(req, "approve")
                                                                                    }
                                                                                >
                                                                                    Approve
                                                                                </Button>
                                                                                <Button
                                                                                    size="sm"
                                                                                    variant="outline-danger"
                                                                                    disabled={isOwn}
                                                                                    title={
                                                                                        isOwn
                                                                                            ? "Requesters cannot reject their own request"
                                                                                            : "Reject request"
                                                                                    }
                                                                                    onClick={() =>
                                                                                        openReviewDecision(req, "reject")
                                                                                    }
                                                                                >
                                                                                    Reject
                                                                                </Button>
                                                                            </>
                                                                        )}
                                                                    </div>
                                                                </td>
                                                            </tr>
                                                        );
                                                    })}
                                                </tbody>
                                            </Table>
                                        </div>
                                    )}

                                    <LifecyclePagination
                                        currentPage={approvalsMeta.currentPage}
                                        lastPage={approvalsMeta.lastPage}
                                        perPage={approvalsMeta.perPage}
                                        total={approvalsMeta.total}
                                        disabled={loadingApprovals}
                                        onPageChange={(page) => setApprovalPage(page)}
                                        onPerPageChange={(size) => {
                                            setApprovalPerPage(size);
                                            setApprovalPage(1);
                                        }}
                                    />
                                </Tab.Pane>

                                <Tab.Pane eventKey="audit">
                                    <div className="sm-lg-kpi-grid">
                                        <div className="sm-lg-kpi-card sm-lg-kpi-card--total">
                                            <div className="sm-lg-kpi-card__label">Total Audit Events</div>
                                            <div className="sm-lg-kpi-card__value">{auditSummary.total}</div>
                                        </div>
                                        <div className="sm-lg-kpi-card sm-lg-kpi-card--pending">
                                            <div className="sm-lg-kpi-card__label">Reversals</div>
                                            <div className="sm-lg-kpi-card__value">{auditSummary.reversals}</div>
                                        </div>
                                        <div className="sm-lg-kpi-card sm-lg-kpi-card--rejected">
                                            <div className="sm-lg-kpi-card__label">Voids</div>
                                            <div className="sm-lg-kpi-card__value">{auditSummary.voids}</div>
                                        </div>
                                        <div className="sm-lg-kpi-card sm-lg-kpi-card--approved">
                                            <div className="sm-lg-kpi-card__label">Archives & Restores</div>
                                            <div className="sm-lg-kpi-card__value">{auditSummary.archives_restores}</div>
                                        </div>
                                        <div className="sm-lg-kpi-card sm-lg-kpi-card--expired">
                                            <div className="sm-lg-kpi-card__label">Approval Events</div>
                                            <div className="sm-lg-kpi-card__value">{auditSummary.approvals}</div>
                                        </div>
                                    </div>

                                    <div className="sm-lg-filter-bar">
                                        <Row className="g-2 align-items-end">
                                            <Col xl={3} lg={4} md={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Search
                                                </Form.Label>
                                                <Form.Control
                                                    type="search"
                                                    size="sm"
                                                    className="sm-lg-filter-input"
                                                    placeholder="Audit ID, ref, actor, reason, correlation..."
                                                    value={auditFilters.search}
                                                    onChange={(e) =>
                                                        handleAuditFilterChange("search", e.target.value)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={4} md={3} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Entity Type
                                                </Form.Label>
                                                <ThemedSelect
                                                    size="sm"
                                                    ariaLabel="Audit entity filter"
                                                    options={entityOptions}
                                                    value={auditFilters.entityType}
                                                    onChange={(val) =>
                                                        handleAuditFilterChange("entityType", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={1} lg={2} md={3} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Entity ID
                                                </Form.Label>
                                                <Form.Control
                                                    type="search"
                                                    size="sm"
                                                    className="sm-lg-filter-input"
                                                    placeholder="ID"
                                                    value={auditFilters.entityId}
                                                    onChange={(e) =>
                                                        handleAuditFilterChange("entityId", e.target.value)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={3} md={4} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Action
                                                </Form.Label>
                                                <ThemedSelect
                                                    size="sm"
                                                    ariaLabel="Audit action filter"
                                                    options={auditActionOptions}
                                                    value={auditFilters.action}
                                                    onChange={(val) =>
                                                        handleAuditFilterChange("action", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={3} md={4} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    Actor
                                                </Form.Label>
                                                <ThemedSelect
                                                    size="sm"
                                                    ariaLabel="Audit actor filter"
                                                    options={auditActorOptions}
                                                    value={auditFilters.actorUserId}
                                                    onChange={(val) =>
                                                        handleAuditFilterChange("actorUserId", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={3} md={4} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    From Date
                                                </Form.Label>
                                                <StockMateDatePicker
                                                    size="sm"
                                                    ariaLabel="Audit from date"
                                                    placeholder="YYYY-MM-DD"
                                                    value={auditFilters.startDate}
                                                    maxDate={auditFilters.endDate || undefined}
                                                    onChange={(val) =>
                                                        handleAuditFilterChange("startDate", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={2} lg={3} md={4} sm={6}>
                                                <Form.Label className="small fw-semibold mb-1">
                                                    To Date
                                                </Form.Label>
                                                <StockMateDatePicker
                                                    size="sm"
                                                    ariaLabel="Audit to date"
                                                    placeholder="YYYY-MM-DD"
                                                    value={auditFilters.endDate}
                                                    minDate={auditFilters.startDate || undefined}
                                                    onChange={(val) =>
                                                        handleAuditFilterChange("endDate", val)
                                                    }
                                                />
                                            </Col>
                                            <Col xl={10} lg={12} md={8} className="d-flex justify-content-end gap-2">
                                                <Button
                                                    variant="outline-secondary"
                                                    size="sm"
                                                    className="sm-lg-filter-btn"
                                                    onClick={() => {
                                                        setAuditFilters(DEFAULT_AUDIT_FILTERS);
                                                        setAuditPage(1);
                                                    }}
                                                >
                                                    Reset Filters
                                                </Button>
                                                <Button
                                                    className="sm-lg-btn-outline-orange sm-lg-filter-btn"
                                                    size="sm"
                                                    onClick={loadAuditLogs}
                                                >
                                                    Apply &amp; Refresh
                                                </Button>
                                            </Col>
                                        </Row>
                                    </div>

                                    {loadingLogs ? (
                                        <div className="text-center py-5">
                                            <Spinner animation="border" style={{ color: "#f97316" }} />
                                            <div className="small text-muted mt-2">
                                                Loading immutable audit trail...
                                            </div>
                                        </div>
                                    ) : auditError ? (
                                        <Alert
                                            variant="danger"
                                            role="alert"
                                            className="d-flex justify-content-between align-items-center flex-wrap gap-2"
                                        >
                                            <div>
                                                <strong>Unable to Load Audit Trail:</strong>{" "}
                                                {auditError}
                                            </div>
                                            <Button
                                                size="sm"
                                                variant="outline-danger"
                                                onClick={loadAuditLogs}
                                            >
                                                Retry
                                            </Button>
                                        </Alert>
                                    ) : auditLogs.length === 0 ? (
                                        <div className="text-center py-5 text-muted">
                                            No lifecycle audit entries found for the selected criteria.
                                        </div>
                                    ) : (
                                        <div className="table-responsive">
                                            <Table hover className="align-middle sm-lg-table mb-0">
                                                <thead>
                                                    <tr>
                                                        <th>Timestamp</th>
                                                        <th>Audit ID</th>
                                                        <th>Entity</th>
                                                        <th>Entity Reference</th>
                                                        <th>Action</th>
                                                        <th>Actor</th>
                                                        <th>Actor Role</th>
                                                        <th>Reason</th>
                                                        <th className="text-end">Details</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {auditLogs.map((log) => (
                                                        <tr key={log.id}>
                                                            <td className="text-nowrap small text-muted">
                                                                {formatTimestamp(log.created_at)}
                                                            </td>
                                                            <td className="fw-bold text-nowrap">
                                                                #{log.id}
                                                            </td>
                                                            <td className="text-nowrap">
                                                                <strong>{formatEntityLabel(log.entity_type)}</strong> #{log.entity_id}
                                                            </td>
                                                            <td>
                                                                {log.entity_reference || `#${log.entity_id}`}
                                                            </td>
                                                            <td>
                                                                <span
                                                                    className={`sm-lg-pill ${getActionPillClass(
                                                                        log.action
                                                                    )}`}
                                                                >
                                                                    {formatActionLabel(log.action)}
                                                                </span>
                                                            </td>
                                                            <td className="text-nowrap">
                                                                {log.actor_name || "System"}
                                                                {log.actor_user_id ? (
                                                                    <span className="text-muted small">
                                                                        {" "}
                                                                        (#{log.actor_user_id})
                                                                    </span>
                                                                ) : null}
                                                            </td>
                                                            <td>
                                                                <span className="sm-lg-pill sm-lg-pill--entity">
                                                                    {formatRoleLabel(log.actor_role)}
                                                                </span>
                                                            </td>
                                                            <td>
                                                                <div
                                                                    className="sm-lg-truncate"
                                                                    title={log.reason || ""}
                                                                >
                                                                    {log.reason || "—"}
                                                                </div>
                                                            </td>
                                                            <td className="text-end">
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline-secondary"
                                                                    onClick={() => setSelectedLog(log)}
                                                                >
                                                                    Inspect
                                                                </Button>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </Table>
                                        </div>
                                    )}

                                    <LifecyclePagination
                                        currentPage={auditMeta.currentPage}
                                        lastPage={auditMeta.lastPage}
                                        perPage={auditMeta.perPage}
                                        total={auditMeta.total}
                                        disabled={loadingLogs}
                                        onPageChange={(page) => setAuditPage(page)}
                                        onPerPageChange={(size) => {
                                            setAuditPerPage(size);
                                            setAuditPage(1);
                                        }}
                                    />
                                </Tab.Pane>
                            </Tab.Content>
                        </Tab.Container>
                    </Card.Body>
                </Card>
            </div>

            <ApprovalRequestDetailModal
                request={selectedRequest}
                show={Boolean(selectedRequest)}
                onHide={() => setSelectedRequest(null)}
                isOwn={Boolean(
                    selectedRequest &&
                        currentUserId &&
                        Number(selectedRequest.requested_by) === Number(currentUserId)
                )}
                canDecide={canDecide}
                onRequestApprove={(req) => openReviewDecision(req, "approve")}
                onRequestReject={(req) => openReviewDecision(req, "reject")}
            />

            <Modal
                show={Boolean(reviewModal)}
                onHide={() => !reviewing && setReviewModal(null)}
                centered
            >
                <Modal.Header closeButton={!reviewing}>
                    <Modal.Title className="fs-4">
                        {reviewModal?.mode === "approve"
                            ? "Approve Sensitive Operation"
                            : "Reject Sensitive Operation"}
                    </Modal.Title>
                </Modal.Header>
                <Form onSubmit={submitReview}>
                    <Modal.Body>
                        {reviewError && <Alert variant="danger">{reviewError}</Alert>}
                        {reviewModal?.request && (
                            <Alert
                                variant={reviewModal.mode === "approve" ? "warning" : "light"}
                                className="border small mb-3"
                            >
                                <div>
                                    <strong>Request #{reviewModal.request.id}:</strong>{" "}
                                    {formatActionLabel(reviewModal.request.action)}{" "}
                                    {formatEntityLabel(reviewModal.request.entity_type)} #
                                    {reviewModal.request.entity_id}
                                    {reviewModal.request.entity_reference
                                        ? ` (${reviewModal.request.entity_reference})`
                                        : ""}
                                </div>
                                <div className="text-muted mt-1">
                                    Requester:{" "}
                                    {formatUserDisplay(
                                        reviewModal.request.requester,
                                        reviewModal.request.requested_by
                                    )}
                                </div>
                            </Alert>
                        )}
                        <Form.Group>
                            <Form.Label className="fw-semibold">
                                Reviewer Notes{" "}
                                {reviewModal?.mode === "reject" ? (
                                    <span className="text-danger">*</span>
                                ) : (
                                    "(optional)"
                                )}
                            </Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={3}
                                maxLength={500}
                                minLength={reviewModal?.mode === "reject" ? 2 : undefined}
                                placeholder={
                                    reviewModal?.mode === "approve"
                                        ? "Optional verification note..."
                                        : "Provide a clear rejection reason (minimum 2 characters)..."
                                }
                                value={reviewNotes}
                                onChange={(e) => {
                                    setReviewNotes(e.target.value);
                                    setReviewError(null);
                                }}
                                required={reviewModal?.mode === "reject"}
                                disabled={reviewing}
                            />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button
                            variant="outline-secondary"
                            onClick={() => setReviewModal(null)}
                            disabled={reviewing}
                        >
                            Cancel
                        </Button>
                        <Button
                            variant={reviewModal?.mode === "approve" ? "success" : "danger"}
                            type="submit"
                            disabled={reviewing}
                        >
                            {reviewing
                                ? "Submitting..."
                                : reviewModal?.mode === "approve"
                                ? "Confirm Approval"
                                : "Confirm Rejection"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            <AuditLogDetailModal
                log={selectedLog}
                show={Boolean(selectedLog)}
                onHide={() => setSelectedLog(null)}
            />
        </MasterLayout>
    );
};

export default LifecycleAuditViewer;
