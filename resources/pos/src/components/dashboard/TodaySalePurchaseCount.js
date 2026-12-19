import React, { useEffect, useState } from "react";
import { Form, OverlayTrigger, Spinner, Tooltip } from "react-bootstrap";
import { connect } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faShoppingCart,
    faCartPlus,
    faArrowRight,
    faArrowLeft,
    faDollar,
    faSquareMinus,
    faMoneyBill,
    faStore,
    faChartLine,
    faSackDollar,
    faCircleInfo,
    faRotateRight,
} from "@fortawesome/free-solid-svg-icons";
import { currencySymbolHandling, getFormattedMessage, getPermission } from "../../shared/sharedMethod";
import { todaySalePurchaseCount } from "../../store/action/dashboardAction";
import { useNavigate } from "react-router-dom";
import { fetchAllSalePurchaseCount } from "../../store/action/allSalePurchaseAction";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import DateRangePicker from "../../shared/datepicker/DateRangePicker";
import { dateFormat, Permissions } from "../../constants";
import moment from "moment";

const TodaySalePurchaseCount = (props) => {
    const {
        todaySalePurchaseCount,
        todayCount,
        frontSetting,
        config,
        allSalePurchase,
        fetchAllSalePurchaseCount,
        fetchAllWarehouses,
        warehouses,
        allConfigData,
        loginUser,
        stores,
        isLoading,
        selectDate: controlledDate,
        onDateSelector: controlledOnDateSelector,
        warehouseId: controlledWarehouseId,
        onWarehouseChange: controlledOnWarehouseChange,
    } = props;
    const navigate = useNavigate();

    const activeStore = stores?.find((store) => store?.attributes?.active);

    const [internalDate, setInternalDate] = useState();
    const [internalWarehouseId, setInternalWarehouseId] = useState("all");

    const selectDate = controlledDate !== undefined ? controlledDate : internalDate;
    const warehouseId = controlledWarehouseId !== undefined ? controlledWarehouseId : internalWarehouseId;

    const startMonth = moment().locale("en").startOf("month").format(dateFormat.NATIVE);
    const today = moment().locale("en").format(dateFormat.NATIVE);

    const effectiveStartDate =
        selectDate == undefined ? startMonth : selectDate.start_date ? selectDate.start_date : startMonth;
    const effectiveEndDate =
        selectDate == undefined ? today : selectDate.end_date ? selectDate.end_date : today;
    const isTodayWindow = effectiveStartDate === today && effectiveEndDate === today;

    useEffect(() => {
        if (typeof fetchAllWarehouses === "function") {
            fetchAllWarehouses();
        }
    }, [fetchAllWarehouses]);

    const loadSummaryMetrics = () => {
        const filters = {
            search: "",
            start_date: effectiveStartDate,
            end_date: effectiveEndDate,
            warehouse_id: warehouseId || "all",
        };
        fetchAllSalePurchaseCount(filters);
        todaySalePurchaseCount(filters);
    };

    useEffect(() => {
        loadSummaryMetrics();
    }, [effectiveStartDate, effectiveEndDate, warehouseId]);

    const onDateSelector = (date) => {
        if (typeof controlledOnDateSelector === "function") {
            controlledOnDateSelector(date);
        } else {
            setInternalDate(date?.params);
        }
    };

    const handleWarehouseSelect = (e) => {
        const val = e.target.value || "all";
        if (typeof controlledOnWarehouseChange === "function") {
            controlledOnWarehouseChange(val);
        } else {
            setInternalWarehouseId(val);
        }
    };

    const getGreeting = () => {
        const hour = moment().hour();

        if (hour >= 5 && hour < 12) return <span className="fs-3">☀️ {getFormattedMessage("globally.good.morning.title")}</span>;
        if (hour >= 12 && hour < 17) return <span className="fs-3">🌞 {getFormattedMessage("globally.good.afternoon.title")}</span>;
        if (hour >= 17 && hour < 21) return <span className="fs-3">🌆 {getFormattedMessage("globally.good.evening.title")}</span>;
        return <span className="fs-3">🌙 {getFormattedMessage("globally.good.night.title")}</span>;
    };

    const rolesRaw = Array.isArray(allConfigData?.roles)
        ? allConfigData.roles
        : [loginUser?.roles].filter(Boolean);
    const isPrivilegedRole = rolesRaw.some((r) =>
        ["admin", "superadmin"].includes(String(r).toLowerCase())
    );
    const canViewProfit = Boolean(
        isPrivilegedRole ||
            getPermission(allConfigData?.permissions, Permissions.MANAGE_REPORTS)
    );

    const handleClick = (redirect, permission) => {
        if (!redirect) return;
        const normalized = redirect.startsWith("/") ? redirect : `/${redirect}`;
        if (
            isPrivilegedRole ||
            !permission ||
            (config && config.filter((item) => item === permission).length !== 0)
        ) {
            navigate(normalized);
        }
    };

    const safeNumber = (v) => {
        const parsed = parseFloat(v);
        return Number.isFinite(parsed) ? parsed : 0;
    };

    const periodLabel = `${effectiveStartDate} to ${effectiveEndDate}`;
    const safeWarehouses = Array.isArray(warehouses) ? warehouses : [];

    const widgetData = [
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_SALE) ? [{
            key: "sales",
            title: getFormattedMessage("sales.title"),
            value: safeNumber(allSalePurchase?.all_sales_count),
            redirect: "user/sales",
            permission: "manage_sale",
            className: "widget-gradient-blue",
            icon: faShoppingCart,
            currency: true,
            formula: `Gross Sales total (${periodLabel})`,
        }] : []),
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_PURCHASE) ? [{
            key: "purchases",
            title: getFormattedMessage("purchases.title"),
            value: safeNumber(allSalePurchase?.all_purchases_count),
            redirect: "user/purchases",
            permission: "manage_purchase",
            className: "widget-gradient-purple",
            icon: faCartPlus,
            currency: true,
            formula: `Net Purchases after purchase returns (${periodLabel})`,
        }] : []),
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_SALE_RETURN) ? [{
            key: "sale_return",
            title: getFormattedMessage("sales-return.title"),
            value: safeNumber(allSalePurchase?.all_sale_return_count),
            redirect: "user/sale-return",
            permission: "manage_sale_return",
            className: "widget-gradient-orange",
            icon: faArrowRight,
            currency: true,
            formula: `Completed & recorded sale returns (${periodLabel})`,
        }] : []),
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_PURCHASE_RETURN) ? [{
            key: "purchase_return",
            title: getFormattedMessage("purchases.return.title"),
            value: safeNumber(allSalePurchase?.all_purchase_return_count),
            redirect: "user/purchase-return",
            permission: "manage_purchase_return",
            className: "widget-gradient-lightblue",
            icon: faArrowLeft,
            currency: true,
            formula: `Supplier purchase returns (${periodLabel})`,
        }] : []),
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_SALE) ? [{
            key: "period_sales",
            title: isTodayWindow
                ? getFormattedMessage("dashboard.widget.today-total-sales.label")
                : "Net Sales",
            value: isTodayWindow
                ? safeNumber(todayCount?.today_sales)
                : safeNumber(allSalePurchase?.net_sales ?? (safeNumber(allSalePurchase?.all_sales_count) - safeNumber(allSalePurchase?.all_sale_return_count))),
            redirect: "user/sales",
            permission: "manage_sale",
            className: "widget-gradient-yellow",
            icon: faDollar,
            currency: true,
            formula: isTodayWindow
                ? `Today's gross sales (${periodLabel})`
                : `Gross Sales minus Sales Returns (${periodLabel})`,
        }] : []),
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_SALE) ? [{
            key: "payment_received",
            title: isTodayWindow
                ? getFormattedMessage("dashboard.widget.today-payment-received.label")
                : "Payment Received",
            value: safeNumber(allSalePurchase?.all_sales_received_count ?? todayCount?.today_sales_received_count),
            redirect: "user/sales",
            permission: "manage_sale",
            className: "widget-gradient-green",
            icon: faMoneyBill,
            currency: true,
            formula: `Actual cash & payments collected from customers (${periodLabel})`,
        }] : []),
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_PURCHASE) ? [{
            key: "period_purchases",
            title: isTodayWindow
                ? getFormattedMessage("dashboard.widget.today-total-purchases.label")
                : "Period Purchases",
            value: safeNumber(todayCount?.today_purchases ?? allSalePurchase?.all_purchases_count),
            redirect: "user/purchases",
            permission: "manage_purchase",
            className: "widget-gradient-red",
            icon: faCartPlus,
            currency: true,
            formula: `Net purchase value for selected period (${periodLabel})`,
        }] : []),
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_EXPENSES) ? [{
            key: "expenses",
            title: isTodayWindow
                ? getFormattedMessage("dashboard.widget.today-total-expense.label")
                : "Total Expense",
            value: safeNumber(allSalePurchase?.all_expense_count ?? todayCount?.today_expense_count),
            redirect: "user/expenses",
            permission: "manage_expenses",
            className: "widget-gradient-pink",
            icon: faSquareMinus,
            currency: true,
            formula: `Recorded operating expenses (${periodLabel})`,
        }] : []),
        ...(canViewProfit ? [{
            key: "gross_profit",
            title: "Gross Profit",
            value: safeNumber(allSalePurchase?.all_gross_profit),
            redirect: "user/report/profit-loss",
            permission: "manage_reports",
            className: safeNumber(allSalePurchase?.all_gross_profit) < 0 ? "sm-kpi-card--negative" : "sm-kpi-card--gross-profit",
            icon: faChartLine,
            currency: true,
            isProfitCard: true,
            formula: `Net Sales minus Net FIFO COGS (${periodLabel}). Click to open Profit & Loss report.`,
        }, {
            key: "net_profit",
            title: "Net Profit",
            value: safeNumber(allSalePurchase?.all_net_profit),
            redirect: "user/report/profit-loss",
            permission: "manage_reports",
            className: safeNumber(allSalePurchase?.all_net_profit) < 0 ? "sm-kpi-card--negative" : "sm-kpi-card--net-profit",
            icon: faSackDollar,
            currency: true,
            isProfitCard: true,
            formula: `Gross Profit minus Operating Expenses (${periodLabel}). Click to open Profit & Loss report.`,
        }] : []),
    ];

    const renderTooltip = (msg) => (tooltipProps) => (
        <Tooltip id="kpi-tooltip" {...tooltipProps}>
            {msg}
        </Tooltip>
    );

    const currencySymbol = frontSetting?.value?.currency_symbol || "";

    return (
        <>
            <div className="row align-items-center mb-3 g-3">
                <div className="col-12 col-xl-6 text-center text-xl-start">
                    <h2 className="fw-bold mb-1">
                        {getGreeting()},{" "}
                        <span className="text-primary fs-2">
                            {loginUser?.user?.first_name || loginUser?.first_name || "Admin"}
                        </span>
                    </h2>
                    {activeStore && (
                        <div className="d-inline-flex align-items-center gap-2 mt-1 px-3 py-1 bg-light-primary text-primary rounded-pill fs-7 fw-semibold">
                            <FontAwesomeIcon icon={faStore} />
                            <span>{activeStore?.attributes?.name}</span>
                        </div>
                    )}
                </div>

                <div className="col-12 col-xl-6 d-flex flex-wrap align-items-center justify-content-center justify-content-xl-end gap-2">
                    <Form.Select
                        aria-label="Filter dashboard by warehouse"
                        className="sm-dashboard-warehouse-select"
                        value={warehouseId}
                        onChange={handleWarehouseSelect}
                        data-testid="dashboard-warehouse-filter"
                    >
                        <option value="all">All Warehouses</option>
                        {safeWarehouses.map((wh) => (
                            <option key={wh.id} value={wh.id}>
                                {wh?.attributes?.name || wh?.name}
                            </option>
                        ))}
                    </Form.Select>
                    <DateRangePicker
                        onDateSelector={onDateSelector}
                        selectDate={selectDate}
                        isProfitReport={true}
                    />
                </div>
            </div>

            {allSalePurchase?.__error && (
                <div className="alert alert-danger d-flex align-items-center justify-content-between mb-3" role="alert">
                    <span>{allSalePurchase.__error}</span>
                    <button type="button" className="btn btn-sm btn-outline-danger" onClick={loadSummaryMetrics}>
                        <FontAwesomeIcon icon={faRotateRight} className="me-1" />
                        Retry
                    </button>
                </div>
            )}

            <div className="sm-kpi-grid my-3" data-testid="dashboard-kpi-grid">
                {widgetData.map((w) => {
                    const isNegative = w.isProfitCard && w.value < 0;
                    const compactFormatted = w.currency
                        ? currencySymbolHandling(allConfigData, currencySymbol, w.value, true) ?? "0.00"
                        : w.value ?? 0;
                    const exactFormatted = w.currency
                        ? currencySymbolHandling(allConfigData, currencySymbol, w.value, false) ?? "0.00"
                        : w.value ?? 0;

                    return (
                        <div
                            key={w.key}
                            data-testid={`kpi-card-${w.key}`}
                            className={`widget-card sm-kpi-card ${w.className}`}
                            role={w.redirect ? "button" : undefined}
                            tabIndex={w.redirect ? 0 : undefined}
                            onClick={() => handleClick(w.redirect, w.permission)}
                            onKeyDown={(e) => {
                                if (e.key === "Enter" || e.key === " ") {
                                    e.preventDefault();
                                    handleClick(w.redirect, w.permission);
                                }
                            }}
                        >
                            <div className="sm-kpi-card__content">
                                <div className="d-flex align-items-center gap-1 mb-1">
                                    <h2 className="fw-normal text-white mb-0 sm-kpi-card__title">{w.title}</h2>
                                    <OverlayTrigger placement="top" overlay={renderTooltip(w.formula)}>
                                        <span
                                            className="text-white-50 ms-1"
                                            onClick={(e) => e.stopPropagation()}
                                            aria-label={`Info about ${w.title}`}
                                        >
                                            <FontAwesomeIcon icon={faCircleInfo} size="xs" />
                                        </span>
                                    </OverlayTrigger>
                                </div>
                                <h2 className="fw-bold text-white mb-0 sm-kpi-card__value">
                                    {isLoading ? (
                                        <Spinner animation="border" size="sm" variant="light" />
                                    ) : (
                                        <OverlayTrigger
                                            placement="bottom"
                                            delay={{ show: 200, hide: 300 }}
                                            overlay={renderTooltip(
                                                `${exactFormatted} — ${w.formula}`
                                            )}
                                        >
                                            <span>{compactFormatted}</span>
                                        </OverlayTrigger>
                                    )}
                                </h2>
                                {isNegative && (
                                    <span className="badge bg-white text-danger mt-1 fs-8 fw-bold">
                                        {w.key === "net_profit" ? "Net Loss" : "Gross Loss"}
                                    </span>
                                )}
                            </div>
                            <div className="text-white opacity-100 sm-kpi-card__icon-wrap">
                                <FontAwesomeIcon icon={w.icon} className="dashboard-widget-icon" />
                            </div>
                        </div>
                    );
                })}
            </div>
        </>
    );
};

const mapStateToProps = (state) => {
    const {
        todayCount,
        allSalePurchase,
        config,
        allConfigData,
        loginUser,
        stores,
        warehouses,
        isLoading,
    } = state;
    return {
        todayCount,
        allSalePurchase,
        config,
        allConfigData,
        loginUser,
        stores,
        warehouses,
        isLoading,
    };
};

export default connect(mapStateToProps, {
    todaySalePurchaseCount,
    fetchAllSalePurchaseCount,
    fetchAllWarehouses,
})(TodaySalePurchaseCount);
