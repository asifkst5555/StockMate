import React, { useCallback, useEffect, useRef, useState } from "react";
import { connect, useDispatch } from "react-redux";
import { Link, useSearchParams } from "react-router-dom";
import { Alert, Button, Col, Form, Row, Spinner, Table } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faRotateRight } from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import TabTitle from "../../shared/tab-title/TabTitle";
import { Permissions } from "../../constants";
import { currencySymbolHandling, getPermission } from "../../shared/sharedMethod";
import { addToast } from "../../store/action/toastAction";
import ExpensesSecondaryNav from "./ExpensesSecondaryNav";
import ThemedSelect from "../../shared/select/ThemedSelect";
import StockMateDatePicker from "../../shared/date-picker/StockMateDatePicker";
import {
    fetchRecurringHistory,
    retryRecurringOccurrence,
} from "../../shared/recurringExpenses/recurringExpenseApi";
import "./RecurringExpenses.css";

const HISTORY_STATUS_OPTIONS = [
    { value: "", label: "All Statuses" },
    { value: "generated", label: "Generated" },
    { value: "failed", label: "Failed" },
    { value: "pending", label: "Pending" },
    { value: "skipped", label: "Skipped" },
];

const RecurringExpenseHistory = (props) => {
    const { allConfigData, frontSetting } = props;
    const [searchParams] = useSearchParams();
    const dispatch = useDispatch();

    const currencySymbol = frontSetting?.value?.currency_symbol || "";
    const permissions = allConfigData?.permissions || [];
    const canRetry =
        getPermission(permissions, Permissions.EDIT_EXPENSES) ||
        getPermission(permissions, Permissions.MANAGE_EXPENSES);

    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [rows, setRows] = useState([]);
    const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0, per_page: 15 });

    const [search, setSearch] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [statusFilter, setStatusFilter] = useState(searchParams.get("status") || "");
    const [startDate, setStartDate] = useState("");
    const [endDate, setEndDate] = useState("");
    const [page, setPage] = useState(1);
    const [retryingId, setRetryingId] = useState(null);

    const reqIdRef = useRef(0);

    const urlStatus = searchParams.get("status") || "";
    useEffect(() => {
        if (urlStatus) {
            setStatusFilter(urlStatus);
            setPage(1);
        }
    }, [urlStatus]);

    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(search);
            setPage(1);
        }, 250);
        return () => clearTimeout(timer);
    }, [search]);

    const loadHistory = useCallback(async () => {
        const reqId = ++reqIdRef.current;
        setLoading(true);
        setError(null);
        try {
            const res = await fetchRecurringHistory({
                search: debouncedSearch || undefined,
                status: statusFilter || undefined,
                start_date: startDate || undefined,
                end_date: endDate || undefined,
                page,
                per_page: 15,
            });
            if (reqId !== reqIdRef.current) return;
            const body = res?.data || {};
            setRows(Array.isArray(body.data) ? body.data : []);
            if (body.meta) {
                setMeta(body.meta);
            }
        } catch (err) {
            if (reqId !== reqIdRef.current) return;
            setError(err?.response?.data?.message || "Failed to load recurring execution history.");
        } finally {
            if (reqId === reqIdRef.current) {
                setLoading(false);
            }
        }
    }, [debouncedSearch, statusFilter, startDate, endDate, page]);

    useEffect(() => {
        loadHistory();
    }, [loadHistory]);

    const handleRetry = async (occ) => {
        if (retryingId) return;
        setRetryingId(occ.id);
        try {
            const res = await retryRecurringOccurrence(occ.id);
            dispatch(addToast({ text: res?.data?.message || "Occurrence retried successfully." }));
            await loadHistory();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Retry failed.",
                    type: "error",
                })
            );
        } finally {
            setRetryingId(null);
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Recurring Expense History" />
            <ExpensesSecondaryNav />

            <div className="mb-3">
                <h4 className="fw-bold mb-1">Recurring Expense History</h4>
                <div className="text-muted small">
                    Trace every scheduled occurrence, generated expense reference code, and retryable failures.
                </div>
            </div>

            <div className="sm-re-surface">
                <Row className="g-2 align-items-end mb-3">
                    <Col xl={4} lg={4} md={6}>
                        <Form.Label className="small fw-semibold text-muted mb-1">Search</Form.Label>
                        <Form.Control
                            size="sm"
                            type="text"
                            className="sm-re-filter-input"
                            placeholder="Title, expense ref, error message..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </Col>
                    <Col xl={2} lg={2} md={3} sm={6}>
                        <Form.Label className="small fw-semibold text-muted mb-1">Status</Form.Label>
                        <ThemedSelect
                            size="sm"
                            ariaLabel="Recurring history status filter"
                            options={HISTORY_STATUS_OPTIONS}
                            value={statusFilter}
                            isSearchable={false}
                            onChange={(val) => {
                                setStatusFilter(val);
                                setPage(1);
                            }}
                        />
                    </Col>
                    <Col xl={2} lg={2} md={3} sm={6}>
                        <Form.Label className="small fw-semibold text-muted mb-1">From Date</Form.Label>
                        <StockMateDatePicker
                            size="sm"
                            ariaLabel="Recurring history from date"
                            placeholder="YYYY-MM-DD"
                            value={startDate}
                            maxDate={endDate || undefined}
                            onChange={(val) => {
                                setStartDate(val);
                                setPage(1);
                            }}
                        />
                    </Col>
                    <Col xl={2} lg={2} md={3} sm={6}>
                        <Form.Label className="small fw-semibold text-muted mb-1">To Date</Form.Label>
                        <StockMateDatePicker
                            size="sm"
                            ariaLabel="Recurring history to date"
                            placeholder="YYYY-MM-DD"
                            value={endDate}
                            minDate={startDate || undefined}
                            onChange={(val) => {
                                setEndDate(val);
                                setPage(1);
                            }}
                        />
                    </Col>
                    <Col xl={2} lg={2} md={6} className="d-flex gap-2 justify-content-xl-end">
                        <Button
                            size="sm"
                            variant="outline-secondary"
                            className="sm-re-filter-btn"
                            onClick={() => {
                                setSearch("");
                                setStatusFilter("");
                                setStartDate("");
                                setEndDate("");
                                setPage(1);
                            }}
                        >
                            Reset
                        </Button>
                        <Button
                            size="sm"
                            className="sm-btn-outline-orange sm-re-filter-btn"
                            onClick={loadHistory}
                            title="Refresh"
                        >
                            <FontAwesomeIcon icon={faRotateRight} />
                        </Button>
                    </Col>
                </Row>

                {error && !loading && (
                    <Alert variant="danger" className="d-flex justify-content-between align-items-center">
                        <span>{error}</span>
                        <Button size="sm" variant="outline-danger" onClick={loadHistory}>
                            Retry
                        </Button>
                    </Alert>
                )}

                {loading ? (
                    <div className="text-center py-5">
                        <Spinner animation="border" style={{ color: "#f97316" }} />
                        <div className="text-muted small mt-2">Loading occurrence history...</div>
                    </div>
                ) : !error && rows.length === 0 ? (
                    <div className="text-center py-5 text-muted">
                        No recurring expense occurrences found for the selected criteria.
                    </div>
                ) : !error && (
                    <>
                        <div className="table-responsive">
                            <Table hover className="align-middle mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Occurrence Date</th>
                                        <th>Schedule</th>
                                        <th>Category / Location</th>
                                        <th>Amount</th>
                                        <th>Expense Ref</th>
                                        <th>Status</th>
                                        <th>Attempts</th>
                                        <th>Notes / Error</th>
                                        {canRetry && <th className="text-end">Action</th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((occ) => (
                                        <tr key={occ.id}>
                                            <td className="fw-semibold">{occ.occurrence_date}</td>
                                            <td>
                                                <div>{occ.schedule_title}</div>
                                                <div className="small text-muted text-capitalize">
                                                    {occ.frequency || "-"}
                                                </div>
                                            </td>
                                            <td>
                                                <div>{occ.expense_category_name || "-"}</div>
                                                <div className="small text-muted">
                                                    {occ.warehouse_name || "Store-level"}
                                                </div>
                                            </td>
                                            <td className="fw-semibold">
                                                {currencySymbolHandling(
                                                    allConfigData,
                                                    currencySymbol,
                                                    occ.amount_snapshot
                                                )}
                                            </td>
                                            <td>
                                                {occ.expense_reference_code ? (
                                                    <Link
                                                        to="/user/expenses"
                                                        className="badge bg-light text-dark border text-decoration-none"
                                                        title="View in All Expenses"
                                                    >
                                                        {occ.expense_reference_code}
                                                    </Link>
                                                ) : (
                                                    "-"
                                                )}
                                            </td>
                                            <td>
                                                <span className={`sm-re-badge sm-re-badge--${occ.status}`}>
                                                    {occ.status}
                                                </span>
                                            </td>
                                            <td>{occ.attempt_count}</td>
                                            <td
                                                className={`small ${
                                                    occ.status === "failed"
                                                        ? "text-danger"
                                                        : "text-muted"
                                                }`}
                                            >
                                                {occ.error_message || "-"}
                                            </td>
                                            {canRetry && (
                                                <td className="text-end">
                                                    {occ.status === "failed" && (
                                                        <Button
                                                            size="sm"
                                                            className="sm-btn-outline-orange sm-re-action-btn"
                                                            disabled={retryingId === occ.id}
                                                            onClick={() => handleRetry(occ)}
                                                        >
                                                            {retryingId === occ.id ? "Retrying..." : "Retry"}
                                                        </Button>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        </div>

                        {meta.last_page > 1 && (
                            <div className="d-flex justify-content-between align-items-center mt-3 small">
                                <span className="text-muted">
                                    Page {meta.current_page} of {meta.last_page} ({meta.total} occurrences)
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
        </MasterLayout>
    );
};

const mapStateToProps = (state) => ({
    allConfigData: state.allConfigData,
    frontSetting: state.frontSetting,
});

export default connect(mapStateToProps)(RecurringExpenseHistory);
