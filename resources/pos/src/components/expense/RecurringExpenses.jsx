import React, { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { connect, useDispatch } from "react-redux";
import { Link } from "react-router-dom";
import { Alert, Button, Col, Form, Modal, Row, Spinner, Table } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPlus, faRotateRight } from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import TabTitle from "../../shared/tab-title/TabTitle";
import { Permissions } from "../../constants";
import { currencySymbolHandling, getPermission } from "../../shared/sharedMethod";
import { addToast } from "../../store/action/toastAction";
import { fetchAllExpenseCategories } from "../../store/action/expenseCategoryAction";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import { fetchUsers } from "../../store/action/userAction";
import { fetchStore } from "../../store/action/storeAction";
import ExpensesSecondaryNav from "./ExpensesSecondaryNav";
import RecurringExpenseFormModal from "./RecurringExpenseFormModal";
import RecurringExpenseDetailModal from "./RecurringExpenseDetailModal";
import ThemedSelect from "../../shared/select/ThemedSelect";
import { faExclamationTriangle } from "@fortawesome/free-solid-svg-icons";
import {
    cancelRecurringExpense,
    fetchRecurringExpenseDetail,
    fetchRecurringExpenseOptions,
    fetchRecurringExpenses,
    formatFrequencySummary,
    pauseRecurringExpense,
    resumeRecurringExpense,
    retryRecurringOccurrence,
} from "../../shared/recurringExpenses/recurringExpenseApi";
import "./RecurringExpenses.css";

const RecurringExpenses = (props) => {
    const {
        allConfigData,
        frontSetting,
        expenseCategories,
        warehouses,
        stores,
        users,
        fetchAllExpenseCategories,
        fetchAllWarehouses,
        fetchUsers,
        fetchStore,
    } = props;

    const dispatch = useDispatch();
    const currencySymbol = frontSetting?.value?.currency_symbol || "";
    const activeStoreId = frontSetting?.value?.store_id || null;
    const permissions = allConfigData?.permissions || [];

    const canCreate =
        getPermission(permissions, Permissions.CREATE_EXPENSES) ||
        getPermission(permissions, Permissions.MANAGE_EXPENSES);
    const canEdit =
        getPermission(permissions, Permissions.EDIT_EXPENSES) ||
        getPermission(permissions, Permissions.MANAGE_EXPENSES);
    const canViewUsers =
        getPermission(permissions, Permissions.VIEW_USERS) ||
        getPermission(permissions, Permissions.MANAGE_USER);
    const canViewWarehouses =
        getPermission(permissions, Permissions.VIEW_WAREHOUSES) ||
        getPermission(permissions, Permissions.MANAGE_WAREHOUSES) ||
        getPermission(permissions, Permissions.MANAGE_PRODUCTS) ||
        getPermission(permissions, Permissions.MANAGE_REPORTS);

    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [schedules, setSchedules] = useState([]);
    const [summary, setSummary] = useState({
        active: 0,
        paused: 0,
        total_generated: 0,
        failed_occurrences: 0,
    });
    const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0, per_page: 15 });
    const [formOptions, setFormOptions] = useState({
        stores: [],
        warehouses: [],
        expense_categories: [],
        default_timezone: null,
    });

    const [search, setSearch] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [statusFilter, setStatusFilter] = useState("");
    const [frequencyFilter, setFrequencyFilter] = useState("");
    const [storeFilter, setStoreFilter] = useState("");
    const [page, setPage] = useState(1);

    const [showFormModal, setShowFormModal] = useState(false);
    const [editingSchedule, setEditingSchedule] = useState(null);
    const [cancelTarget, setCancelTarget] = useState(null);

    const [showDetailModal, setShowDetailModal] = useState(false);
    const [detailLoading, setDetailLoading] = useState(false);
    const [detailError, setDetailError] = useState(null);
    const [detailData, setDetailData] = useState(null);
    const [actionBusy, setActionBusy] = useState(false);

    const reqIdRef = useRef(0);

    useEffect(() => {
        fetchAllExpenseCategories();
        fetchStore(false);
        if (canViewWarehouses) {
            fetchAllWarehouses();
        }
        if ((canCreate || canEdit) && canViewUsers) {
            fetchUsers({}, false, "?page[size]=0");
        }
        let cancelled = false;
        Promise.resolve(fetchRecurringExpenseOptions?.())
            .then((res) => {
                if (!cancelled && res?.data?.data) {
                    setFormOptions(res.data.data);
                }
            })
            .catch(() => {
                // Redux fallback still supplies options when available
            });
        return () => {
            cancelled = true;
        };
    }, [
        fetchAllExpenseCategories,
        fetchAllWarehouses,
        fetchUsers,
        fetchStore,
        canCreate,
        canEdit,
        canViewUsers,
        canViewWarehouses,
    ]);

    const effectiveStores = useMemo(() => {
        const list =
            Array.isArray(stores) && stores.length > 0
                ? stores
                : formOptions.stores || [];
        return list.map((s) => ({
            id: String(s.id),
            name: s.attributes?.name || s.name || `Store #${s.id}`,
        }));
    }, [stores, formOptions.stores]);

    const effectiveWarehouses = useMemo(
        () =>
            Array.isArray(warehouses) && warehouses.length > 0
                ? warehouses
                : formOptions.warehouses || [],
        [warehouses, formOptions.warehouses]
    );

    const effectiveCategories = useMemo(
        () =>
            Array.isArray(expenseCategories) && expenseCategories.length > 0
                ? expenseCategories
                : formOptions.expense_categories || [],
        [expenseCategories, formOptions.expense_categories]
    );

    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(search);
            setPage(1);
        }, 250);
        return () => clearTimeout(timer);
    }, [search]);

    const loadSchedules = useCallback(async () => {
        const reqId = ++reqIdRef.current;
        setLoading(true);
        setError(null);
        try {
            const res = await fetchRecurringExpenses({
                search: debouncedSearch || undefined,
                status: statusFilter || undefined,
                frequency: frequencyFilter || undefined,
                store_id: storeFilter || undefined,
                page,
                per_page: 15,
            });
            if (reqId !== reqIdRef.current) return;
            const body = res?.data || {};
            setSchedules(Array.isArray(body.data) ? body.data : []);
            if (body.summary) {
                setSummary(body.summary);
            }
            if (body.meta) {
                setMeta(body.meta);
            }
        } catch (err) {
            if (reqId !== reqIdRef.current) return;
            setError(err?.response?.data?.message || "Failed to load recurring expense schedules.");
        } finally {
            if (reqId === reqIdRef.current) {
                setLoading(false);
            }
        }
    }, [debouncedSearch, statusFilter, frequencyFilter, storeFilter, page]);

    useEffect(() => {
        loadSchedules();
    }, [loadSchedules]);

    const openDetail = async (scheduleId) => {
        setShowDetailModal(true);
        setDetailLoading(true);
        setDetailError(null);
        try {
            const res = await fetchRecurringExpenseDetail(scheduleId);
            setDetailData(res?.data?.data || null);
        } catch (err) {
            setDetailError(err?.response?.data?.message || "Failed to load recurring schedule details.");
        } finally {
            setDetailLoading(false);
        }
    };

    const handleLifecycleAction = async (actionFn, schedule, successMsg) => {
        if (actionBusy) return;
        setActionBusy(true);
        try {
            await actionFn(schedule.id);
            dispatch(addToast({ text: successMsg }));
            await loadSchedules();
            if (showDetailModal && detailData?.schedule?.id === schedule.id) {
                await openDetail(schedule.id);
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to update recurring schedule.",
                    type: "error",
                })
            );
        } finally {
            setActionBusy(false);
        }
    };

    const handleRetryOccurrence = async (occ) => {
        if (actionBusy) return;
        setActionBusy(true);
        try {
            const res = await retryRecurringOccurrence(occ.id);
            dispatch(addToast({ text: res?.data?.message || "Occurrence retried successfully." }));
            await loadSchedules();
            if (showDetailModal && detailData?.schedule?.id) {
                await openDetail(detailData.schedule.id);
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to retry occurrence.",
                    type: "error",
                })
            );
        } finally {
            setActionBusy(false);
        }
    };

    const statusOptions = useMemo(
        () => [
            { value: "", label: "All Statuses" },
            { value: "active", label: "Active" },
            { value: "paused", label: "Paused" },
            { value: "completed", label: "Completed" },
            { value: "cancelled", label: "Cancelled" },
        ],
        []
    );

    const frequencyOptions = useMemo(
        () => [
            { value: "", label: "All Frequencies" },
            { value: "daily", label: "Daily" },
            { value: "weekly", label: "Weekly" },
            { value: "monthly", label: "Monthly" },
            { value: "yearly", label: "Yearly" },
        ],
        []
    );

    const storeOptions = useMemo(
        () => [
            { value: "", label: "All Authorized Stores" },
            ...effectiveStores.map((s) => ({ value: s.id, label: s.name })),
        ],
        [effectiveStores]
    );

    const handleSaved = async (_saved, isEdit) => {
        setShowFormModal(false);
        setEditingSchedule(null);
        dispatch(
            addToast({
                text: isEdit
                    ? "Recurring expense updated for future occurrences."
                    : "Recurring expense schedule created.",
            })
        );
        await loadSchedules();
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Recurring Expenses" />
            <ExpensesSecondaryNav />

            <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h4 className="fw-bold mb-1">Recurring Expenses</h4>
                    <div className="text-muted small">
                        Automatic scheduled expenses executed in the background with duplicate protection.
                    </div>
                </div>
                {canCreate && (
                    <Button
                        style={{ backgroundColor: "#f97316", borderColor: "#f97316", color: "#fff" }}
                        onClick={() => {
                            setEditingSchedule(null);
                            setShowFormModal(true);
                        }}
                    >
                        <FontAwesomeIcon icon={faPlus} className="me-2" />
                        New Recurring Expense
                    </Button>
                )}
            </div>

            <div className="sm-re-kpi-grid">
                <div className="sm-re-kpi-card sm-re-kpi-card--active">
                    <div className="sm-re-kpi-label">Active</div>
                    <div className="sm-re-kpi-value">{summary.active ?? 0}</div>
                </div>
                <div className="sm-re-kpi-card sm-re-kpi-card--paused">
                    <div className="sm-re-kpi-label">Paused</div>
                    <div className="sm-re-kpi-value">{summary.paused ?? 0}</div>
                </div>
                <div className="sm-re-kpi-card sm-re-kpi-card--generated">
                    <div className="sm-re-kpi-label">Total Generated</div>
                    <div className="sm-re-kpi-value">{summary.total_generated ?? 0}</div>
                </div>
                <div className="sm-re-kpi-card sm-re-kpi-card--failed">
                    <div className="sm-re-kpi-label">Failed Occurrences</div>
                    <div className="sm-re-kpi-value">
                        {summary.failed_occurrences ?? 0}
                    </div>
                </div>
            </div>

            {(summary.failed_occurrences || 0) > 0 && (
                <Alert variant="danger" className="d-flex justify-content-between align-items-center py-2 mb-3">
                    <span className="small fw-semibold">
                        {summary.failed_occurrences} recurring expense occurrence(s) failed and require attention.
                    </span>
                    <Link to="/user/recurring-expenses/history?status=failed" className="btn btn-sm btn-light text-danger fw-semibold">
                        View &amp; Retry Failures
                    </Link>
                </Alert>
            )}

            <div className="sm-re-surface">
                <Row className="g-2 align-items-end mb-3">
                    <Col xl={effectiveStores.length > 1 ? 3 : 4} lg={4} md={6}>
                        <Form.Label className="small fw-semibold text-muted mb-1">Search</Form.Label>
                        <Form.Control
                            size="sm"
                            type="text"
                            className="sm-re-filter-input"
                            placeholder="Title, category, warehouse, notes..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </Col>
                    <Col xl={effectiveStores.length > 1 ? 2 : 3} lg={3} md={3} sm={6}>
                        <Form.Label className="small fw-semibold text-muted mb-1">Status</Form.Label>
                        <ThemedSelect
                            size="sm"
                            ariaLabel="Recurring schedule status filter"
                            options={statusOptions}
                            value={statusFilter}
                            isSearchable={false}
                            onChange={(val) => {
                                setStatusFilter(val);
                                setPage(1);
                            }}
                        />
                    </Col>
                    <Col xl={effectiveStores.length > 1 ? 2 : 3} lg={3} md={3} sm={6}>
                        <Form.Label className="small fw-semibold text-muted mb-1">Frequency</Form.Label>
                        <ThemedSelect
                            size="sm"
                            ariaLabel="Recurring schedule frequency filter"
                            options={frequencyOptions}
                            value={frequencyFilter}
                            isSearchable={false}
                            onChange={(val) => {
                                setFrequencyFilter(val);
                                setPage(1);
                            }}
                        />
                    </Col>
                    {effectiveStores.length > 1 && (
                        <Col xl={3} lg={3} md={6} sm={6}>
                            <Form.Label className="small fw-semibold text-muted mb-1">Store</Form.Label>
                            <ThemedSelect
                                size="sm"
                                ariaLabel="Recurring schedule store filter"
                                options={storeOptions}
                                value={storeFilter}
                                onChange={(val) => {
                                    setStoreFilter(val);
                                    setPage(1);
                                }}
                            />
                        </Col>
                    )}
                    <Col xl={2} lg={2} md={6} className="d-flex gap-2 justify-content-xl-end">
                        <Button
                            size="sm"
                            variant="outline-secondary"
                            className="sm-re-filter-btn"
                            onClick={() => {
                                setSearch("");
                                setStatusFilter("");
                                setFrequencyFilter("");
                                setStoreFilter("");
                                setPage(1);
                            }}
                        >
                            Reset
                        </Button>
                        <Button
                            size="sm"
                            className="sm-btn-outline-orange sm-re-filter-btn"
                            onClick={loadSchedules}
                            title="Refresh"
                        >
                            <FontAwesomeIcon icon={faRotateRight} />
                        </Button>
                    </Col>
                </Row>

                {error && !loading && (
                    <Alert variant="danger" className="d-flex justify-content-between align-items-center">
                        <span>{error}</span>
                        <Button size="sm" variant="outline-danger" onClick={loadSchedules}>
                            Retry
                        </Button>
                    </Alert>
                )}

                {loading ? (
                    <div className="text-center py-5">
                        <Spinner animation="border" style={{ color: "#f97316" }} />
                        <div className="text-muted small mt-2">Loading recurring expenses...</div>
                    </div>
                ) : !error && schedules.length === 0 ? (
                    <div className="text-center py-5 text-muted">
                        No recurring expense schedules found.
                    </div>
                ) : !error && (
                    <>
                        <div className="table-responsive">
                            <Table hover className="align-middle mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Expense Name</th>
                                        <th>Amount</th>
                                        <th>Frequency</th>
                                        <th>Next Occurrence</th>
                                        <th>Store / Warehouse</th>
                                        <th>Status</th>
                                        <th className="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {schedules.map((item) => (
                                        <tr key={item.id}>
                                            <td>
                                                <div className="fw-semibold text-dark">{item.title}</div>
                                                <div className="small text-muted">
                                                    {item.expense_category_name || "-"}
                                                    {item.generated_count > 0 && ` • ${item.generated_count} generated`}
                                                </div>
                                            </td>
                                            <td className="fw-semibold">
                                                {currencySymbolHandling(allConfigData, currencySymbol, item.amount)}
                                            </td>
                                            <td>{formatFrequencySummary(item)}</td>
                                            <td>{item.next_occurrence_date || "-"}</td>
                                            <td>
                                                <div>{item.store_name || `Store #${item.store_id || "-"}`}</div>
                                                <div className="small text-muted">
                                                    {item.warehouse_name || "Store-level"}
                                                </div>
                                            </td>
                                            <td>
                                                <span className={`sm-re-badge sm-re-badge--${item.status}`}>
                                                    {item.status}
                                                </span>
                                                {item.failed_count > 0 && (
                                                    <div className="small text-danger mt-1">
                                                        {item.failed_count} failed
                                                    </div>
                                                )}
                                            </td>
                                            <td className="text-end">
                                                <div className="d-inline-flex flex-wrap gap-1 justify-content-end">
                                                    <Button
                                                        size="sm"
                                                        variant="outline-secondary"
                                                        className="sm-re-action-btn"
                                                        onClick={() => openDetail(item.id)}
                                                    >
                                                        View
                                                    </Button>
                                                    {canEdit && item.status !== "cancelled" && (
                                                        <Button
                                                            size="sm"
                                                            className="sm-re-action-btn sm-btn-outline-orange"
                                                            onClick={() => {
                                                                setEditingSchedule(item);
                                                                setShowFormModal(true);
                                                            }}
                                                        >
                                                            Edit
                                                        </Button>
                                                    )}
                                                    {canEdit && item.status === "active" && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline-warning"
                                                            className="sm-re-action-btn"
                                                            disabled={actionBusy}
                                                            onClick={() =>
                                                                handleLifecycleAction(
                                                                    pauseRecurringExpense,
                                                                    item,
                                                                    "Recurring schedule paused."
                                                                )
                                                            }
                                                        >
                                                            Pause
                                                        </Button>
                                                    )}
                                                    {canEdit && item.status === "paused" && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline-success"
                                                            className="sm-re-action-btn"
                                                            disabled={actionBusy}
                                                            onClick={() =>
                                                                handleLifecycleAction(
                                                                    resumeRecurringExpense,
                                                                    item,
                                                                    "Recurring schedule resumed."
                                                                )
                                                            }
                                                        >
                                                            Resume
                                                        </Button>
                                                    )}
                                                    {canEdit && item.status !== "cancelled" && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline-danger"
                                                            className="sm-re-action-btn"
                                                            disabled={actionBusy}
                                                            onClick={() => setCancelTarget(item)}
                                                        >
                                                            Cancel
                                                        </Button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        </div>

                        {meta.last_page > 1 && (
                            <div className="d-flex justify-content-between align-items-center mt-3 small">
                                <span className="text-muted">
                                    Page {meta.current_page} of {meta.last_page} ({meta.total} schedules)
                                </span>
                                <div className="d-flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline-secondary"
                                        disabled={meta.current_page <= 1}
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                    >
                                        Previous
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline-secondary"
                                        disabled={meta.current_page >= meta.last_page}
                                        onClick={() => setPage((p) => p + 1)}
                                    >
                                        Next
                                    </Button>
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>

            <RecurringExpenseFormModal
                show={showFormModal}
                onHide={() => {
                    setShowFormModal(false);
                    setEditingSchedule(null);
                }}
                editingSchedule={editingSchedule}
                expenseCategories={effectiveCategories}
                warehouses={effectiveWarehouses}
                stores={effectiveStores}
                users={users}
                activeStoreId={activeStoreId}
                defaultTimezone={formOptions.default_timezone}
                currencySymbol={currencySymbol}
                onSaved={handleSaved}
            />

            <RecurringExpenseDetailModal
                show={showDetailModal}
                onHide={() => setShowDetailModal(false)}
                loading={detailLoading}
                error={detailError}
                detail={detailData}
                allConfigData={allConfigData}
                currencySymbol={currencySymbol}
                canEdit={canEdit}
                actionBusy={actionBusy}
                onEdit={(sched) => {
                    setShowDetailModal(false);
                    setEditingSchedule(sched);
                    setShowFormModal(true);
                }}
                onPause={(sched) =>
                    handleLifecycleAction(pauseRecurringExpense, sched, "Recurring schedule paused.")
                }
                onResume={(sched) =>
                    handleLifecycleAction(resumeRecurringExpense, sched, "Recurring schedule resumed.")
                }
                onCancel={(sched) => setCancelTarget(sched)}
                onRetryOccurrence={handleRetryOccurrence}
            />

            <Modal
                show={Boolean(cancelTarget)}
                onHide={() => !actionBusy && setCancelTarget(null)}
                centered
                dialogClassName="sm-sadmin-modal"
            >
                <Modal.Header closeButton={!actionBusy} className="border-bottom-0 pb-1">
                    <Modal.Title className="d-flex align-items-center gap-2 fs-5 fw-bold">
                        <span className="sm-confirm-icon-wrap sm-confirm-icon-danger">
                            <FontAwesomeIcon icon={faExclamationTriangle} />
                        </span>
                        <span>Cancel Recurring Schedule</span>
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body className="pt-2 pb-4">
                    <p className="mb-2">
                        Are you sure you want to cancel{" "}
                        <strong>{cancelTarget?.title}</strong>?
                    </p>
                    <p className="text-muted small mb-0">
                        Future automatic occurrences will stop permanently. All previously generated
                        expenses will remain intact in Expense Management and reports.
                    </p>
                </Modal.Body>
                <Modal.Footer className="border-top bg-light bg-opacity-50">
                    <Button
                        variant="outline-secondary"
                        disabled={actionBusy}
                        onClick={() => setCancelTarget(null)}
                    >
                        Keep Schedule
                    </Button>
                    <Button
                        variant="danger"
                        disabled={actionBusy}
                        onClick={async () => {
                            const target = cancelTarget;
                            if (!target) return;
                            await handleLifecycleAction(
                                cancelRecurringExpense,
                                target,
                                "Recurring schedule cancelled."
                            );
                            setCancelTarget(null);
                        }}
                    >
                        {actionBusy ? "Cancelling..." : "Confirm Cancel"}
                    </Button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => ({
    allConfigData: state.allConfigData,
    frontSetting: state.frontSetting,
    expenseCategories: state.expenseCategories,
    warehouses: state.warehouses,
    stores: state.stores,
    users: state.users,
});

export default connect(mapStateToProps, {
    fetchAllExpenseCategories,
    fetchAllWarehouses,
    fetchUsers,
    fetchStore,
})(RecurringExpenses);
