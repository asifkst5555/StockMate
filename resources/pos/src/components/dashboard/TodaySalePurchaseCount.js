import React, { useEffect, useState } from "react";
import { Form, OverlayTrigger, Spinner, Tooltip } from "react-bootstrap";
import { connect } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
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
    faSliders,
    faArrowsRotate,
} from "@fortawesome/free-solid-svg-icons";
import { currencySymbolHandling, getFormattedMessage, getPermission } from "../../shared/sharedMethod";
import { todaySalePurchaseCount } from "../../store/action/dashboardAction";
import { fetchAllSalePurchaseCount } from "../../store/action/allSalePurchaseAction";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import DateRangePicker from "../../shared/datepicker/DateRangePicker";
import { dateLabelSelector, Permissions } from "../../constants";
import { resolvePresetDateRange } from "../../shared/datepicker/dateRangePresets";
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
        authorizedWarehouses,
        showKpiCards = true,
        comparePreviousPeriod = false,
        autoRefreshInterval = 0,
        onManualRefresh,
        refreshTick = 0,
        serverToday = null,
        skipInitialFetch = false,
    } = props;
    const navigate = useNavigate();

    const activeStore = stores?.find((store) => store?.attributes?.active);

    const [internalDate, setInternalDate] = useState();
    const [internalWarehouseId, setInternalWarehouseId] = useState("all");

    const selectDate = controlledDate !== undefined ? controlledDate : internalDate;
    const warehouseId = controlledWarehouseId !== undefined ? controlledWarehouseId : internalWarehouseId;

    const defaultTodayRange = resolvePresetDateRange(dateLabelSelector.TODAY, serverToday);
    const today = defaultTodayRange.start_date;

    const effectiveStartDate =
        selectDate == undefined ? today : selectDate.start_date ? selectDate.start_date : today;
    const effectiveEndDate =
        selectDate == undefined ? today : selectDate.end_date ? selectDate.end_date : today;
    const isTodayWindow = effectiveStartDate === today && effectiveEndDate === today;

    useEffect(() => {
        if (authorizedWarehouses === null || authorizedWarehouses === undefined) {
            if (typeof fetchAllWarehouses === "function") {
                fetchAllWarehouses();
            }
        }
    }, [fetchAllWarehouses, authorizedWarehouses]);

    const loadSummaryMetrics = () => {
        const filters = {
            search: "",
            start_date: effectiveStartDate,
            end_date: effectiveEndDate,
            warehouse_id: warehouseId || "all",
            compare: comparePreviousPeriod,
        };
        fetchAllSalePurchaseCount(filters);
        todaySalePurchaseCount(filters);
    };

    useEffect(() => {
        if (skipInitialFetch) return;
        loadSummaryMetrics();
    }, [effectiveStartDate, effectiveEndDate, warehouseId, comparePreviousPeriod, refreshTick, skipInitialFetch]);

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
    const safeWarehouses = Array.isArray(authorizedWarehouses)
        ? authorizedWarehouses
        : (Array.isArray(warehouses) ? warehouses : []);

    const comparison = comparePreviousPeriod ? allSalePurchase?.comparison : null;
    const prevMetrics = comparison?.metrics || null;

    const widgetData = [
        ...(getPermission(allConfigData?.permissions, Permissions.MANAGE_SALE) ? [{
            key: "sales",
            title: getFormattedMessage("sales.title"),
            value: safeNumber(allSalePurchase?.all_sales_count),
            prevValue: prevMetrics?.sales,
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
            prevValue: prevMetrics?.purchases,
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
            prevValue: prevMetrics?.sale_returns,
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
            prevValue: prevMetrics?.purchase_returns,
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
            prevValue: isTodayWindow ? prevMetrics?.sales : prevMetrics?.net_sales,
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
            prevValue: prevMetrics?.payments_received,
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
            prevValue: prevMetrics?.purchases,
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
            prevValue: prevMetrics?.expenses,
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
            prevValue: prevMetrics?.gross_profit,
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
            prevValue: prevMetrics?.net_profit,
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

    const formatDeltaBadge = (current, previous) => {
        if (previous === undefined || previous === null || !comparison) return null;
        const prevNum = safeNumber(previous);
        const curNum = safeNumber(current);
        let pctLabel = "0.0%";
        let tone = "neutral";
        if (prevNum === 0 && curNum === 0) {
            pctLabel = "0.0%";
        } else if (prevNum === 0) {
            pctLabel = curNum > 0 ? "+100%" : "-100%";
            tone = curNum > 0 ? "up" : "down";
        } else {
            const pct = ((curNum - prevNum) / Math.abs(prevNum)) * 100;
            pctLabel = `${pct >= 0 ? "+" : ""}${pct.toFixed(1)}%`;
            tone = pct > 0 ? "up" : pct < 0 ? "down" : "neutral";
        }
        const prevFormatted = currencySymbolHandling(allConfigData, currencySymbol, prevNum, false) ?? "0.00";
        return {
            pctLabel,
            tone,
            tooltip: `Previous (${comparison.previous_start_date} to ${comparison.previous_end_date}): ${prevFormatted}`,
        };
    };

    const formatAutoRefreshLabel = (sec) => {
        if (!sec || sec <= 0) return null;
        if (sec < 60) return `${sec}s`;
        return `${Math.round(sec / 60)}m`;
    };

    const autoRefreshLabel = formatAutoRefreshLabel(autoRefreshInterval);

    return (
        <>
            <div className="row align-items-center mb-3 g-3">
                <div className="col-12 col-xl-5 text-center text-xl-start">
                    <h2 className="fw-bold mb-1">
                        {getGreeting()},{" "}
                        <span className="text-primary fs-2">
                            {loginUser?.user?.first_name || loginUser?.first_name || "Admin"}
                        </span>
                    </h2>
                    <div className="d-flex flex-wrap align-items-center justify-content-center justify-content-xl-start gap-2 mt-1">
                        {activeStore && (
                            <div className="d-inline-flex align-items-center gap-2 px-3 py-1 bg-light-primary text-primary rounded-pill fs-7 fw-semibold">
                                <FontAwesomeIcon icon={faStore} />
                                <span>{activeStore?.attributes?.name}</span>
                            </div>
                        )}
                        {autoRefreshLabel && (
                            <span
                                className="sm-dashboard-autorefresh-badge"
                                data-testid="dashboard-autorefresh-badge"
                                title={`Auto-refresh enabled every ${autoRefreshLabel}`}
                            >
                                <FontAwesomeIcon icon={faArrowsRotate} className="me-1" />
                                Live: {autoRefreshLabel}
                            </span>
                        )}
                    </div>
                </div>

                <div className="col-12 col-xl-7 d-flex flex-wrap align-items-center justify-content-center justify-content-xl-end gap-2 sm-dashboard-toolbar-controls">
                    <Form.Select
                        aria-label="Filter dashboard by warehouse"
                        className="sm-dashboard-warehouse-select"
                        value={warehouseId}
                        onChange={handleWarehouseSelect}
                        data-testid="dashboard-warehouse-filter"
                    >
                        <option value="all">All Authorized Warehouses</option>
                        {safeWarehouses.map((wh) => (
                            <option key={wh.id} value={String(wh.id)}>
                                {wh?.attributes?.name || wh?.name}
                            </option>
                        ))}
                    </Form.Select>
                    <DateRangePicker
                        onDateSelector={onDateSelector}
                        selectDate={selectDate}
                        serverToday={serverToday}
                    />
                    {typeof onManualRefresh === "function" && (
                        <button
                            type="button"
                            className="btn btn-outline-secondary btn-sm sm-dashboard-toolbar-btn"
                            onClick={onManualRefresh}
                            disabled={isLoading}
                            title="Refresh dashboard data"
                            aria-label="Refresh dashboard data"
                            data-testid="dashboard-manual-refresh-btn"
                        >
                            <FontAwesomeIcon icon={faRotateRight} spin={isLoading} />
                        </button>
                    )}
                    <Link
                        to="/user/dashboard-preferences"
                        className="btn btn-outline-primary btn-sm sm-dashboard-toolbar-btn"
                        title="Dashboard Preferences"
                        aria-label="Dashboard Preferences"
                        data-testid="dashboard-preferences-link"
                    >
                        <FontAwesomeIcon icon={faSliders} className="me-1" />
                        <span className="d-none d-sm-inline">Preferences</span>
                    </Link>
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

            {showKpiCards && (
                <div className="sm-kpi-grid my-3" data-testid="dashboard-kpi-grid">
                    {widgetData.map((w) => {
                        const isNegative = w.isProfitCard && w.value < 0;
                        const compactFormatted = w.currency
                            ? currencySymbolHandling(allConfigData, currencySymbol, w.value, true) ?? "0.00"
                            : w.value ?? 0;
                        const exactFormatted = w.currency
                            ? currencySymbolHandling(allConfigData, currencySymbol, w.value, false) ?? "0.00"
                            : w.value ?? 0;
                        const delta = w.currency ? formatDeltaBadge(w.value, w.prevValue) : null;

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
                                    <div className="d-flex flex-wrap align-items-center gap-1 mt-1">
                                        {isNegative && (
                                            <span className="badge bg-white text-danger fs-8 fw-bold">
                                                {w.key === "net_profit" ? "Net Loss" : "Gross Loss"}
                                            </span>
                                        )}
                                        {delta && !isLoading && (
                                            <OverlayTrigger placement="bottom" overlay={renderTooltip(delta.tooltip)}>
                                                <span
                                                    className={`sm-kpi-delta-pill sm-kpi-delta-pill--${delta.tone}`}
                                                    data-testid={`kpi-delta-${w.key}`}
                                                    onClick={(e) => e.stopPropagation()}
                                                >
                                                    {delta.pctLabel} vs prev
                                                </span>
                                            </OverlayTrigger>
                                        )}
                                    </div>
                                </div>
                                <div className="text-white opacity-100 sm-kpi-card__icon-wrap">
                                    <FontAwesomeIcon icon={w.icon} className="dashboard-widget-icon" />
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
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
