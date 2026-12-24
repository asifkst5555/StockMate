import React, { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { connect } from "react-redux";
import { Link } from "react-router-dom";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import {
    currencySymbolHandling,
    getFormattedDate,
    getFormattedMessage,
    placeholderText,
} from "../../../shared/sharedMethod";
import ReactDataTable from "../../../shared/table/ReactDataTable";
import { fetchSales } from "../../../store/action/salesAction";
import { totalSaleReportExcel } from "../../../store/action/totalSaleReportExcel";
import { fetchAllCustomer } from "../../../store/action/customerAction";
import { fetchAllWarehouses } from "../../../store/action/warehouseAction";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import moment from "moment";
import useSelectedWarehouse from "../../../utils/useSelectedWarehouse";
import ReportCustomizationPanel from "../../../shared/reports/ReportCustomizationPanel";
import LifecycleStatusBadge from "../../../shared/lifecycle/LifecycleStatusBadge";

const EMPTY_SUMMARY = {
    sales_count: 0,
    grand_total: 0,
    paid_amount: 0,
    due_amount: 0,
    discount: 0,
    tax_amount: 0,
    returns_count: 0,
    return_amount: 0,
    net_sales_total: 0,
};

const SaleReport = (props) => {
    const {
        isLoading,
        totalRecord,
        fetchSales,
        sales,
        frontSetting,
        dates,
        totalSaleReportExcel,
        allConfigData,
        customers,
        warehouses,
        fetchAllCustomer,
        fetchAllWarehouses,
    } = props;

    const [isWarehouseValue, setIsWarehouseValue] = useState(false);
    const [selectedCustomerId, setSelectedCustomerId] = useState("");
    const [reportSummary, setReportSummary] = useState(null);
    const [errorMessage, setErrorMessage] = useState("");
    const activeFilterRef = useRef({});
    const { selectedWarehouseId, updateWarehouse } = useSelectedWarehouse();

    const safeSales = useMemo(() => (Array.isArray(sales) ? sales : []), [sales]);
    const safeCustomers = useMemo(() => (Array.isArray(customers) ? customers : []), [customers]);
    const safeWarehouses = useMemo(() => (Array.isArray(warehouses) ? warehouses : []), [warehouses]);

    const currencySymbol = frontSetting?.value?.currency_symbol || "৳";

    const warehouseValueObj = useMemo(() => {
        if (
            selectedWarehouseId &&
            selectedWarehouseId !== "all" &&
            String(selectedWarehouseId) !== "0"
        ) {
            return { value: String(selectedWarehouseId) };
        }
        return null;
    }, [selectedWarehouseId]);

    useEffect(() => {
        fetchAllCustomer();
        fetchAllWarehouses();
    }, [fetchAllCustomer, fetchAllWarehouses]);

    const loadSales = useCallback(
        (filter = {}) => {
            const mergedFilter = {
                ...filter,
                warehouse_id:
                    filter.warehouse_id ||
                    (selectedWarehouseId && selectedWarehouseId !== "all" && String(selectedWarehouseId) !== "0"
                        ? selectedWarehouseId
                        : null),
                customer_id: filter.customer_id || selectedCustomerId || null,
                include_summary: true,
            };
            activeFilterRef.current = mergedFilter;
            setErrorMessage("");
            fetchSales(mergedFilter, true, false, {
                onSummary: (summary) => {
                    if (summary && typeof summary === "object") {
                        setReportSummary({ ...EMPTY_SUMMARY, ...summary });
                    }
                },
                onError: (msg) => {
                    setErrorMessage(msg || "Unable to load the sales report. Please try again.");
                },
            });
        },
        [fetchSales, selectedWarehouseId, selectedCustomerId]
    );

    useEffect(() => {
        if (isWarehouseValue === true) {
            totalSaleReportExcel(dates || {}, setIsWarehouseValue, activeFilterRef.current);
        }
    }, [isWarehouseValue, dates, totalSaleReportExcel]);

    const itemsValue = useMemo(
        () =>
            safeSales.map((sale) => {
                const attrs = sale?.attributes || {};
                const grandTotal = Number(attrs.grand_total) || 0;
                const paidAmount = Number(attrs.paid_amount) || 0;
                const dueAmount =
                    attrs.due_amount !== undefined && attrs.due_amount !== null
                        ? Math.max(0, Number(attrs.due_amount) || 0)
                        : Math.max(0, grandTotal - paidAmount);
                return {
                    date: attrs.date ? getFormattedDate(attrs.date, allConfigData) : "-",
                    time: attrs.created_at ? moment(attrs.created_at).format("LT") : "",
                    reference_code: attrs.reference_code || `#${sale?.id ?? ""}`,
                    customer_name: attrs.customer_name || "-",
                    warehouse_name: attrs.warehouse_name || "-",
                    status: attrs.status,
                    payment_status: attrs.payment_status,
                    discount: Number(attrs.discount) || 0,
                    tax_amount: Number(attrs.tax_amount) || 0,
                    grand_total: grandTotal,
                    paid_amount: paidAmount,
                    due_amount: dueAmount,
                    currency: currencySymbol,
                    lifecycle_state: attrs.lifecycle_state || "posted",
                    id: sale?.id,
                };
            }),
        [safeSales, allConfigData, currencySymbol]
    );

    const summary = useMemo(() => {
        if (reportSummary) {
            return reportSummary;
        }
        return itemsValue.reduce(
            (acc, row) => ({
                ...acc,
                sales_count: acc.sales_count + 1,
                grand_total: acc.grand_total + row.grand_total,
                paid_amount: acc.paid_amount + row.paid_amount,
                due_amount: acc.due_amount + row.due_amount,
                discount: acc.discount + row.discount,
                tax_amount: acc.tax_amount + row.tax_amount,
                net_sales_total: acc.grand_total + row.grand_total,
            }),
            { ...EMPTY_SUMMARY }
        );
    }, [reportSummary, itemsValue]);

    const columns = useMemo(
        () => [
            {
                name: getFormattedMessage("globally.react-table.column.created-date.label"),
                selector: (row) => row.date,
                sortField: "created_at",
                sortable: true,
                cell: (row) => (
                    <span className="badge bg-light-primary">
                        {row.time ? <div className="mb-1">{row.time}</div> : null}
                        <div>{row.date}</div>
                    </span>
                ),
            },
            {
                name: getFormattedMessage("globally.detail.reference"),
                sortField: "reference_code",
                sortable: true,
                cell: (row) =>
                    row.id ? (
                        <Link
                            to={`/user/sales/detail/${row.id}`}
                            className="badge bg-light-danger text-decoration-none"
                        >
                            <span>{row.reference_code}</span>
                        </Link>
                    ) : (
                        <span className="badge bg-light-danger">
                            <span>{row.reference_code}</span>
                        </span>
                    ),
            },
            {
                name: getFormattedMessage("customer.title"),
                selector: (row) => row.customer_name,
                sortField: "customer_name",
                sortable: false,
            },
            {
                name: getFormattedMessage("warehouse.title"),
                selector: (row) => row.warehouse_name,
                sortField: "warehouse_name",
                sortable: false,
            },
            {
                name: getFormattedMessage("globally.detail.status"),
                sortField: "status",
                sortable: false,
                cell: (row) => {
                    if (row.status == 1) {
                        return (
                            <span className="badge bg-light-success">
                                <span>{getFormattedMessage("status.filter.complated.label")}</span>
                            </span>
                        );
                    }
                    if (row.status == 2) {
                        return (
                            <span className="badge bg-light-primary">
                                <span>{getFormattedMessage("status.filter.pending.label")}</span>
                            </span>
                        );
                    }
                    if (row.status == 3) {
                        return (
                            <span className="badge bg-light-warning">
                                <span>{getFormattedMessage("status.filter.ordered.label")}</span>
                            </span>
                        );
                    }
                    return <span className="badge bg-light-secondary">-</span>;
                },
            },
            {
                name: "Lifecycle",
                sortable: false,
                cell: (row) => <LifecycleStatusBadge record={row} mode="transaction" />,
            },
            {
                name: getFormattedMessage("globally.detail.discount"),
                selector: (row) => currencySymbolHandling(allConfigData, row.currency, row.discount),
                sortField: "discount",
                sortable: false,
            },
            {
                name: getFormattedMessage("globally.detail.tax"),
                selector: (row) => currencySymbolHandling(allConfigData, row.currency, row.tax_amount),
                sortField: "tax_amount",
                sortable: false,
            },
            {
                name: getFormattedMessage("globally.detail.grand.total"),
                selector: (row) => currencySymbolHandling(allConfigData, row.currency, row.grand_total),
                sortField: "grand_total",
                sortable: true,
            },
            {
                name: getFormattedMessage("globally.detail.paid"),
                selector: (row) => currencySymbolHandling(allConfigData, row.currency, row.paid_amount),
                sortField: "paid_amount",
                sortable: true,
            },
            {
                name: getFormattedMessage("globally.detail.due") || "Due",
                selector: (row) => currencySymbolHandling(allConfigData, row.currency, row.due_amount),
                sortField: "due_amount",
                sortable: false,
            },
            {
                name: getFormattedMessage("globally.detail.payment.status"),
                sortField: "payment_status",
                sortable: false,
                cell: (row) => {
                    if (row.payment_status == 1) {
                        return (
                            <span className="badge bg-light-success">
                                <span>{getFormattedMessage("globally.detail.paid")}</span>
                            </span>
                        );
                    }
                    if (row.payment_status == 2) {
                        return (
                            <span className="badge bg-light-danger">
                                <span>{getFormattedMessage("payment-status.filter.unpaid.label")}</span>
                            </span>
                        );
                    }
                    if (row.payment_status == 3) {
                        return (
                            <span className="badge bg-light-warning">
                                <span>{getFormattedMessage("payment-status.filter.partial.label")}</span>
                            </span>
                        );
                    }
                    return <span className="badge bg-light-secondary">-</span>;
                },
            },
        ],
        [allConfigData]
    );

    const onChange = useCallback(
        (filter) => {
            loadSales(filter);
        },
        [loadSales]
    );

    const onExcelClick = () => {
        setIsWarehouseValue(true);
    };

    const reportRows = useMemo(
        () =>
            itemsValue.map((row) => ({
                date: row.date,
                reference_code: row.reference_code,
                customer_name: row.customer_name,
                warehouse_name: row.warehouse_name,
                discount: row.discount,
                tax_amount: row.tax_amount,
                grand_total: row.grand_total,
                paid_amount: row.paid_amount,
                due_amount: row.due_amount,
            })),
        [itemsValue]
    );

    const formatAmount = (amount) =>
        currencySymbolHandling(allConfigData, currencySymbol, Number(amount) || 0);

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("sale.reports.title")} />

            <div className="card mb-4 border-0 shadow-sm">
                <div className="card-body py-3 px-4">
                    <div className="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                        <div>
                            <h2 className="fs-4 fw-bold mb-1">
                                {getFormattedMessage("sale.reports.title")}
                            </h2>
                            <p className="text-muted small mb-0">
                                Filtered sales revenue, collections, dues, discounts, taxes, and returns.
                            </p>
                        </div>

                        <div className="row g-2 align-items-end">
                            <div className="col-12 col-sm-auto">
                                <label
                                    htmlFor="sale-report-warehouse-filter"
                                    className="form-label small text-muted mb-1"
                                >
                                    {getFormattedMessage("warehouse.title")}
                                </label>
                                <select
                                    id="sale-report-warehouse-filter"
                                    aria-label="Filter by Warehouse"
                                    className="form-select form-select-sm"
                                    value={selectedWarehouseId || "all"}
                                    onChange={(e) => updateWarehouse(e.target.value || "all")}
                                >
                                    <option value="all">All Warehouses</option>
                                    {safeWarehouses.map((w) => (
                                        <option key={w.id} value={String(w.id)}>
                                            {w?.attributes?.name || `Warehouse #${w.id}`}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="col-12 col-sm-auto">
                                <label
                                    htmlFor="sale-report-customer-filter"
                                    className="form-label small text-muted mb-1"
                                >
                                    {getFormattedMessage("customer.title")}
                                </label>
                                <select
                                    id="sale-report-customer-filter"
                                    aria-label="Filter by Customer"
                                    className="form-select form-select-sm"
                                    value={selectedCustomerId}
                                    onChange={(e) => setSelectedCustomerId(e.target.value)}
                                >
                                    <option value="">All Customers</option>
                                    {safeCustomers.map((c) => (
                                        <option key={c.id} value={String(c.id)}>
                                            {c?.attributes?.name || `Customer #${c.id}`}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    </div>

                    {errorMessage ? (
                        <div
                            className="alert alert-danger d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mt-3 mb-0"
                            role="alert"
                            data-testid="sale-report-error"
                        >
                            <span>{errorMessage}</span>
                            <button
                                type="button"
                                className="btn btn-sm btn-danger"
                                onClick={() => loadSales(activeFilterRef.current)}
                            >
                                Retry
                            </button>
                        </div>
                    ) : null}

                    <div className="row g-3 mt-1" data-testid="sale-report-summary">
                        <div className="col-12 col-sm-6 col-md-4 col-xl-2">
                            <div className="p-3 rounded bg-light h-100">
                                <div className="text-muted small">Sales Orders</div>
                                <div className="fs-5 fw-bold mt-1">{summary.sales_count}</div>
                                <div className="small text-muted">
                                    Net: {formatAmount(summary.net_sales_total)}
                                </div>
                            </div>
                        </div>
                        <div className="col-12 col-sm-6 col-md-4 col-xl-2">
                            <div className="p-3 rounded bg-light-primary h-100">
                                <div className="text-muted small">Grand Total</div>
                                <div className="fs-5 fw-bold mt-1">
                                    {formatAmount(summary.grand_total)}
                                </div>
                            </div>
                        </div>
                        <div className="col-12 col-sm-6 col-md-4 col-xl-2">
                            <div className="p-3 rounded bg-light-success h-100">
                                <div className="text-muted small">Paid Amount</div>
                                <div className="fs-5 fw-bold mt-1">
                                    {formatAmount(summary.paid_amount)}
                                </div>
                            </div>
                        </div>
                        <div className="col-12 col-sm-6 col-md-4 col-xl-2">
                            <div className="p-3 rounded bg-light-danger h-100">
                                <div className="text-muted small">Due Amount</div>
                                <div className="fs-5 fw-bold mt-1">
                                    {formatAmount(summary.due_amount)}
                                </div>
                            </div>
                        </div>
                        <div className="col-12 col-sm-6 col-md-4 col-xl-2">
                            <div className="p-3 rounded bg-light-warning h-100">
                                <div className="text-muted small">Discounts &amp; Tax</div>
                                <div className="fw-bold mt-1 small">
                                    Disc: {formatAmount(summary.discount)}
                                </div>
                                <div className="small text-muted">
                                    Tax: {formatAmount(summary.tax_amount)}
                                </div>
                            </div>
                        </div>
                        <div className="col-12 col-sm-6 col-md-4 col-xl-2">
                            <div className="p-3 rounded bg-light-info h-100">
                                <div className="text-muted small">
                                    Returns ({summary.returns_count})
                                </div>
                                <div className="fs-5 fw-bold mt-1">
                                    {formatAmount(summary.return_amount)}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <ReactDataTable
                columns={columns}
                items={itemsValue}
                onChange={onChange}
                isLoading={isLoading}
                totalRows={totalRecord}
                warehouseValue={warehouseValueObj}
                customerId={selectedCustomerId || null}
                searchPlaceholder="Search by reference, customer, warehouse, or product..."
                isShowDateRangeField
                isEXCEL={itemsValue.length > 0}
                isShowFilterField
                isStatus
                isPaymentStatus
                isLifecycleFilter
                lifecycleMode="transaction"
                onExcelClick={onExcelClick}
            />
            <ReportCustomizationPanel
                module="sales"
                title="SALES REPORT"
                currencySymbol={currencySymbol}
                defaultFilters={{
                    startDate: dates?.start_date || "",
                    endDate: dates?.end_date || "",
                    warehouseId:
                        selectedWarehouseId && selectedWarehouseId !== "all"
                            ? selectedWarehouseId
                            : "",
                }}
                columns={[
                    { key: "date", label: "Date", type: "date" },
                    { key: "reference_code", label: "Reference", type: "string" },
                    { key: "customer_name", label: "Customer", type: "string" },
                    { key: "warehouse_name", label: "Warehouse", type: "string" },
                    { key: "discount", label: "Discount", type: "currency", align: "right" },
                    { key: "tax_amount", label: "Tax", type: "currency", align: "right" },
                    { key: "grand_total", label: "Grand Total", type: "currency", align: "right" },
                    { key: "paid_amount", label: "Paid", type: "currency", align: "right" },
                    { key: "due_amount", label: "Due", type: "currency", align: "right" },
                ]}
                rows={reportRows}
            />
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const {
        sales,
        frontSetting,
        isLoading,
        totalRecord,
        dates,
        allConfigData,
        customers,
        warehouses,
    } = state;
    return {
        sales,
        frontSetting,
        isLoading,
        totalRecord,
        dates,
        allConfigData,
        customers,
        warehouses,
    };
};

export default connect(mapStateToProps, {
    fetchSales,
    totalSaleReportExcel,
    fetchAllCustomer,
    fetchAllWarehouses,
})(SaleReport);
