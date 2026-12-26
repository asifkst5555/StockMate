import React, { useCallback, useEffect, useMemo, useState } from "react";
import { connect } from "react-redux";
import { Link } from "react-router-dom";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import {
    currencySymbolHandling,
    placeholderText,
} from "../../../shared/sharedMethod";
import { fetchAllWarehouses } from "../../../store/action/warehouseAction";
import { fetchPaymentMethods } from "../../../store/action/paymentMethodAction";
import { fetchUsers } from "../../../store/action/userAction";
import {
    fetchPaymentReport,
    fetchPaymentReportExcel,
    fetchPosShifts,
    fetchPosTerminals,
} from "../../../store/action/cashDrawerAction";
import { downloadProtectedFile } from "../../../shared/downloadProtectedFile";

const EMPTY_SUMMARY = {
    payment_count: 0,
    distinct_sales_count: 0,
    total_applied: 0,
    cash_applied: 0,
    cash_tendered: 0,
    change_returned: 0,
    non_cash_applied: 0,
    outstanding_due: 0,
};

const PaymentReport = (props) => {
    const {
        frontSetting,
        allConfigData,
        warehouses,
        paymentMethods,
        users,
        stores,
        fetchAllWarehouses,
        fetchPaymentMethods,
        fetchUsers,
    } = props;

    const currencySymbol = frontSetting?.value?.currency_symbol || "৳";

    const [filters, setFilters] = useState({
        start_date: "",
        end_date: "",
        store_id: "",
        warehouse_id: "",
        user_id: "",
        payment_type: "",
        terminal_id: "",
        shift_id: "",
        payment_status: "",
        search: "",
        page: 1,
        pageSize: 10,
    });
    const [rows, setRows] = useState([]);
    const [totalRows, setTotalRows] = useState(0);
    const [summary, setSummary] = useState(EMPTY_SUMMARY);
    const [terminals, setTerminals] = useState([]);
    const [shifts, setShifts] = useState([]);
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [errorMessage, setErrorMessage] = useState("");

    const safeWarehouses = useMemo(() => (Array.isArray(warehouses) ? warehouses : []), [warehouses]);
    const safeMethods = useMemo(() => (Array.isArray(paymentMethods) ? paymentMethods : []), [paymentMethods]);
    const safeUsers = useMemo(() => (Array.isArray(users) ? users : []), [users]);
    const safeStores = useMemo(() => (Array.isArray(stores) ? stores : []), [stores]);

    useEffect(() => {
        fetchAllWarehouses();
        fetchPaymentMethods();
        fetchUsers({}, false);
        fetchPosTerminals().then((res) => {
            if (res.ok && Array.isArray(res.data)) {
                setTerminals(res.data);
            }
        });
        fetchPosShifts({ "page[size]": 50 }).then((res) => {
            if (res.ok && Array.isArray(res.data?.data)) {
                setShifts(res.data.data);
            }
        });
    }, [fetchAllWarehouses, fetchPaymentMethods, fetchUsers]);

    const loadReport = useCallback(async (activeFilters) => {
        setLoading(true);
        setErrorMessage("");
        const res = await fetchPaymentReport({
            start_date: activeFilters.start_date || undefined,
            end_date: activeFilters.end_date || undefined,
            store_id: activeFilters.store_id || undefined,
            warehouse_id: activeFilters.warehouse_id || undefined,
            user_id: activeFilters.user_id || undefined,
            payment_type: activeFilters.payment_type || undefined,
            terminal_id: activeFilters.terminal_id || undefined,
            shift_id: activeFilters.shift_id || undefined,
            payment_status: activeFilters.payment_status || undefined,
            search: activeFilters.search || undefined,
            page: activeFilters.page,
            "page[size]": activeFilters.pageSize,
        });
        setLoading(false);

        if (!res.ok) {
            setErrorMessage(res.message || "Unable to load Payment Report.");
            return;
        }

        const paginator = res.data?.payments || {};
        setRows(Array.isArray(paginator.data) ? paginator.data : []);
        setTotalRows(Number(paginator.total) || 0);
        setSummary({ ...EMPTY_SUMMARY, ...(res.data?.summary || {}) });
    }, []);

    useEffect(() => {
        loadReport(filters);
    }, [filters, loadReport]);

    const updateFilter = (key, value) => {
        setFilters((prev) => ({
            ...prev,
            [key]: value,
            page: key === "page" ? value : 1,
        }));
    };

    const handleExport = async () => {
        setExporting(true);
        const res = await fetchPaymentReportExcel({
            start_date: filters.start_date || undefined,
            end_date: filters.end_date || undefined,
            store_id: filters.store_id || undefined,
            warehouse_id: filters.warehouse_id || undefined,
            user_id: filters.user_id || undefined,
            payment_type: filters.payment_type || undefined,
            terminal_id: filters.terminal_id || undefined,
            shift_id: filters.shift_id || undefined,
            payment_status: filters.payment_status || undefined,
            search: filters.search || undefined,
        });
        setExporting(false);
        if (res.ok && res.url) {
            await downloadProtectedFile(res.url);
        }
    };

    const formatMoney = (val) =>
        currencySymbolHandling(allConfigData, currencySymbol, Number(val) || 0);

    const totalPages = Math.max(1, Math.ceil(totalRows / filters.pageSize));

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Payment Reports" />

            <div className="card mb-4 border-0 shadow-sm" data-testid="payment-report-page">
                <div className="card-body py-3 px-4">
                    <div className="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
                        <div>
                            <h2 className="fs-4 fw-bold mb-1">Payment Report</h2>
                            <p className="text-muted small mb-0">
                                Detailed payment allocations separating cash applied/retained revenue, physical cash tendered, change returned, non-cash tenders, and outstanding dues.
                            </p>
                        </div>
                        <button
                            type="button"
                            className="btn btn-sm btn-primary"
                            onClick={handleExport}
                            disabled={exporting || rows.length === 0}
                        >
                            {exporting ? "Exporting..." : "Export Excel"}
                        </button>
                    </div>

                    <div className="row g-2 mb-3">
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">Start Date</label>
                            <input
                                type="date"
                                className="form-control form-control-sm"
                                value={filters.start_date}
                                onChange={(e) => updateFilter("start_date", e.target.value)}
                            />
                        </div>
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">End Date</label>
                            <input
                                type="date"
                                className="form-control form-control-sm"
                                value={filters.end_date}
                                onChange={(e) => updateFilter("end_date", e.target.value)}
                            />
                        </div>
                        {safeStores.length > 0 && (
                            <div className="col-6 col-md-3 col-lg-2">
                                <label className="form-label small text-muted mb-1">Store</label>
                                <select
                                    aria-label="Filter payments by Store"
                                    className="form-select form-select-sm"
                                    value={filters.store_id}
                                    onChange={(e) => updateFilter("store_id", e.target.value)}
                                >
                                    <option value="">Active Store</option>
                                    {safeStores.map((st) => (
                                        <option key={st.id} value={String(st.id)}>
                                            {st?.attributes?.name || st?.name || `Store #${st.id}`}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">Warehouse</label>
                            <select
                                className="form-select form-select-sm"
                                value={filters.warehouse_id}
                                onChange={(e) => updateFilter("warehouse_id", e.target.value)}
                            >
                                <option value="">All Warehouses</option>
                                {safeWarehouses.map((w) => (
                                    <option key={w.id} value={String(w.id)}>
                                        {w?.attributes?.name || `Warehouse #${w.id}`}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">Cashier</label>
                            <select
                                className="form-select form-select-sm"
                                value={filters.user_id}
                                onChange={(e) => updateFilter("user_id", e.target.value)}
                            >
                                <option value="">All Cashiers</option>
                                {safeUsers.map((u) => (
                                    <option key={u.id} value={String(u.id)}>
                                        {`${u?.attributes?.first_name || ""} ${u?.attributes?.last_name || ""}`.trim() || `User #${u.id}`}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">Method</label>
                            <select
                                className="form-select form-select-sm"
                                value={filters.payment_type}
                                onChange={(e) => updateFilter("payment_type", e.target.value)}
                            >
                                <option value="">All Methods</option>
                                {safeMethods.map((m) => (
                                    <option key={m.id} value={String(m.id)}>
                                        {m?.attributes?.name || m?.name || `Method #${m.id}`}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">Register</label>
                            <select
                                className="form-select form-select-sm"
                                value={filters.terminal_id}
                                onChange={(e) => updateFilter("terminal_id", e.target.value)}
                            >
                                <option value="">All Registers</option>
                                {terminals.map((t) => (
                                    <option key={t.id} value={String(t.id)}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">Shift</label>
                            <select
                                className="form-select form-select-sm"
                                value={filters.shift_id}
                                onChange={(e) => updateFilter("shift_id", e.target.value)}
                            >
                                <option value="">All Shifts</option>
                                {shifts.map((s) => (
                                    <option key={s.id} value={String(s.id)}>
                                        {s.reference_code || `SH-${s.id}`}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="col-6 col-md-3 col-lg-2">
                            <label className="form-label small text-muted mb-1">Payment Status</label>
                            <select
                                className="form-select form-select-sm"
                                value={filters.payment_status}
                                onChange={(e) => updateFilter("payment_status", e.target.value)}
                            >
                                <option value="">All Statuses</option>
                                <option value="1">Paid</option>
                                <option value="3">Partial</option>
                                <option value="2">Unpaid</option>
                            </select>
                        </div>
                        <div className="col-12 col-md-6 col-lg-4">
                            <label className="form-label small text-muted mb-1">Search</label>
                            <input
                                type="text"
                                className="form-control form-control-sm"
                                placeholder="Payment ref, sale ref, or customer..."
                                value={filters.search}
                                onChange={(e) => updateFilter("search", e.target.value)}
                            />
                        </div>
                    </div>

                    {errorMessage && (
                        <div className="alert alert-danger" role="alert">
                            {errorMessage}
                        </div>
                    )}

                    <div className="row g-2 mb-3" data-testid="payment-report-summary">
                        <div className="col-6 col-md-4 col-lg-2">
                            <div className="p-3 rounded bg-light h-100">
                                <div className="text-muted small">Payments ({summary.payment_count})</div>
                                <div className="fs-5 fw-bold mt-1">{formatMoney(summary.total_applied)}</div>
                                <div className="small text-muted">{summary.distinct_sales_count} sales</div>
                            </div>
                        </div>
                        <div className="col-6 col-md-4 col-lg-2">
                            <div className="p-3 rounded bg-light-success h-100">
                                <div className="text-muted small">Cash Applied</div>
                                <div className="fs-5 fw-bold mt-1">{formatMoney(summary.cash_applied)}</div>
                            </div>
                        </div>
                        <div className="col-6 col-md-4 col-lg-2">
                            <div className="p-3 rounded bg-light-info h-100">
                                <div className="text-muted small">Cash Tendered</div>
                                <div className="fs-5 fw-bold mt-1">{formatMoney(summary.cash_tendered)}</div>
                            </div>
                        </div>
                        <div className="col-6 col-md-4 col-lg-2">
                            <div className="p-3 rounded bg-light-warning h-100">
                                <div className="text-muted small">Change Returned</div>
                                <div className="fs-5 fw-bold mt-1">{formatMoney(summary.change_returned)}</div>
                            </div>
                        </div>
                        <div className="col-6 col-md-4 col-lg-2">
                            <div className="p-3 rounded bg-light-primary h-100">
                                <div className="text-muted small">Non-Cash Applied</div>
                                <div className="fs-5 fw-bold mt-1">{formatMoney(summary.non_cash_applied)}</div>
                            </div>
                        </div>
                        <div className="col-6 col-md-4 col-lg-2">
                            <div className="p-3 rounded bg-light-danger h-100">
                                <div className="text-muted small">Outstanding Due</div>
                                <div className="fs-5 fw-bold mt-1">{formatMoney(summary.outstanding_due)}</div>
                            </div>
                        </div>
                    </div>

                    <div className="table-responsive">
                        <table className="table table-bordered table-hover align-middle mb-2">
                            <thead className="table-light">
                                <tr>
                                    <th>Payment Ref</th>
                                    <th>Sale Ref</th>
                                    <th>Method</th>
                                    <th className="text-end">Applied</th>
                                    <th className="text-end">Cash Tendered</th>
                                    <th className="text-end">Change</th>
                                    <th className="text-end">Due</th>
                                    <th>Status</th>
                                    <th>Cashier</th>
                                    <th>Register</th>
                                    <th>Shift</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                {loading ? (
                                    <tr>
                                        <td colSpan={12} className="text-center py-4 text-muted">
                                            Loading payment report...
                                        </td>
                                    </tr>
                                ) : rows.length === 0 ? (
                                    <tr>
                                        <td colSpan={12} className="text-center py-4 text-muted">
                                            No payments match the selected filters.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((row) => (
                                        <tr key={row.id}>
                                            <td className="small fw-semibold">{row.payment_reference}</td>
                                            <td>
                                                <Link
                                                    to={`/user/sales/detail/${row.sale_id}`}
                                                    className="badge bg-light-danger text-decoration-none"
                                                >
                                                    {row.sale_reference}
                                                </Link>
                                            </td>
                                            <td>
                                                <span className="badge bg-light-primary">
                                                    {row.payment_method_name}
                                                </span>
                                            </td>
                                            <td className="text-end fw-semibold">{formatMoney(row.amount_applied)}</td>
                                            <td className="text-end">
                                                {row.is_cash && row.cash_tendered !== null
                                                    ? formatMoney(row.cash_tendered)
                                                    : "—"}
                                            </td>
                                            <td className="text-end">
                                                {row.is_cash ? formatMoney(row.change_returned) : "—"}
                                            </td>
                                            <td className="text-end">{formatMoney(row.outstanding_due)}</td>
                                            <td>
                                                <span
                                                    className={`badge bg-light-${
                                                        row.payment_status === 1
                                                            ? "success"
                                                            : row.payment_status === 3
                                                                ? "warning"
                                                                : "danger"
                                                    }`}
                                                >
                                                    {row.payment_status_label}
                                                </span>
                                            </td>
                                            <td className="small">{row.cashier_name}</td>
                                            <td className="small">{row.register_name}</td>
                                            <td className="small">{row.shift_reference || "—"}</td>
                                            <td className="small">{row.payment_date || "—"}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {totalPages > 1 && (
                        <div className="d-flex justify-content-between align-items-center mt-2">
                            <span className="small text-muted">
                                Page {filters.page} of {totalPages} ({totalRows} records)
                            </span>
                            <div className="d-flex gap-2">
                                <button
                                    type="button"
                                    className="btn btn-sm btn-outline-secondary"
                                    disabled={filters.page <= 1}
                                    onClick={() => updateFilter("page", filters.page - 1)}
                                >
                                    Previous
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-outline-secondary"
                                    disabled={filters.page >= totalPages}
                                    onClick={() => updateFilter("page", filters.page + 1)}
                                >
                                    Next
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => ({
    frontSetting: state.frontSetting,
    allConfigData: state.allConfigData,
    warehouses: state.warehouses,
    paymentMethods: state.paymentMethods,
    users: state.users,
    stores: state.stores,
});

export default connect(mapStateToProps, {
    fetchAllWarehouses,
    fetchPaymentMethods,
    fetchUsers,
})(PaymentReport);
