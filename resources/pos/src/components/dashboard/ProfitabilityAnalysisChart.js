import React, { useEffect, useState } from "react";
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    BarElement,
    PointElement,
    LineElement,
    Title,
    Tooltip,
    Legend,
} from "chart.js";
import { Bar, Line } from "react-chartjs-2";
import { Card, Spinner } from "react-bootstrap";
import { connect } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faChartBar,
    faChartLine,
    faExclamationTriangle,
    faRotateRight,
} from "@fortawesome/free-solid-svg-icons";
import { Link } from "react-router-dom";
import { fetchProfitabilityChart } from "../../store/action/profitabilityChartAction";
import { currencySymbolHandling, getPermission } from "../../shared/sharedMethod";
import { Permissions } from "../../constants";

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    PointElement,
    LineElement,
    Title,
    Tooltip,
    Legend
);

const GROUP_OPTIONS = [
    { key: "auto", label: "Auto" },
    { key: "daily", label: "Daily" },
    { key: "weekly", label: "Weekly" },
    { key: "monthly", label: "Monthly" },
];

const ProfitabilityAnalysisChart = (props) => {
    const {
        frontSetting,
        allConfigData,
        loginUser,
        profitabilityChart,
        fetchProfitabilityChart,
        dateRange,
        warehouseId,
        refreshTick = 0,
        skipInitialFetch = false,
    } = props;

    const [chartMode, setChartMode] = useState("bar");
    const [groupBy, setGroupBy] = useState("auto");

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

    const startDate = dateRange?.start_date || "";
    const endDate = dateRange?.end_date || "";

    useEffect(() => {
        if (skipInitialFetch || !canViewProfit || !startDate || !endDate) {
            return;
        }
        fetchProfitabilityChart({
            start_date: startDate,
            end_date: endDate,
            warehouse_id: warehouseId || "all",
            group_by: groupBy,
        });
    }, [skipInitialFetch, canViewProfit, startDate, endDate, warehouseId, groupBy, refreshTick, fetchProfitabilityChart]);

    if (!canViewProfit) {
        return null;
    }

    const currency = frontSetting?.value?.currency_symbol || "৳";
    const chartData = profitabilityChart?.data;
    const isLoading = Boolean(profitabilityChart?.isLoading);
    const errorMsg = profitabilityChart?.error;
    const series = Array.isArray(chartData?.series) ? chartData.series : [];
    const totals = chartData?.totals || {};

    const hasActivity = series.some(
        (point) =>
            Math.abs(Number(point.net_sales || 0)) > 0 ||
            Math.abs(Number(point.cogs || 0)) > 0 ||
            Math.abs(Number(point.gross_profit || 0)) > 0 ||
            Math.abs(Number(point.net_profit || 0)) > 0
    );

    const labels = series.map((p) => p.label);

    const grossProfitColors = series.map((p) =>
        Number(p.gross_profit || 0) < 0 ? "rgba(220, 38, 38, 0.85)" : "rgba(5, 150, 105, 0.85)"
    );
    const netProfitColors = series.map((p) =>
        Number(p.net_profit || 0) < 0 ? "rgba(185, 28, 28, 0.9)" : "rgba(217, 119, 6, 0.88)"
    );

    const data = {
        labels,
        datasets: [
            {
                label: "Net Sales",
                data: series.map((p) => Number(p.net_sales || 0)),
                backgroundColor: "rgba(244, 119, 22, 0.85)",
                borderColor: "#F47716",
                borderWidth: 2,
                borderRadius: 4,
                tension: 0.3,
            },
            {
                label: "Cost of Goods Sold",
                data: series.map((p) => Number(p.cogs || 0)),
                backgroundColor: "rgba(9, 43, 72, 0.85)",
                borderColor: "#092B48",
                borderWidth: 2,
                borderRadius: 4,
                tension: 0.3,
            },
            {
                label: "Gross Profit",
                data: series.map((p) => Number(p.gross_profit || 0)),
                backgroundColor: chartMode === "bar" ? grossProfitColors : "rgba(5, 150, 105, 0.16)",
                borderColor: "#059669",
                borderWidth: 2,
                borderRadius: 4,
                tension: 0.3,
            },
            {
                label: "Net Profit",
                data: series.map((p) => Number(p.net_profit || 0)),
                backgroundColor: chartMode === "bar" ? netProfitColors : "rgba(217, 119, 6, 0.16)",
                borderColor: "#D97706",
                borderWidth: 2,
                borderRadius: 4,
                tension: 0.3,
            },
        ],
    };

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: {
            mode: "index",
            intersect: false,
        },
        plugins: {
            legend: {
                position: "top",
                labels: {
                    usePointStyle: true,
                    boxWidth: 10,
                    padding: 14,
                    font: { size: 12, weight: "600" },
                },
            },
            tooltip: {
                backgroundColor: "#092B48",
                titleColor: "#FFFFFF",
                bodyColor: "#FFFFFF",
                padding: 10,
                callbacks: {
                    label: (ctx) => {
                        const val = Number(ctx.parsed?.y ?? 0);
                        return `${ctx.dataset.label}: ${currencySymbolHandling(
                            allConfigData,
                            currency,
                            val,
                            false
                        )}`;
                    },
                    afterBody: (items) => {
                        const idx = items?.[0]?.dataIndex;
                        const bucket = idx !== undefined ? series[idx] : null;
                        if (!bucket) return [];
                        const lines = [
                            `Operating Expenses: ${currencySymbolHandling(
                                allConfigData,
                                currency,
                                bucket.expenses || 0,
                                false
                            )}`,
                        ];
                        if (bucket.has_missing_cost) {
                            lines.push(
                                `⚠ ${bucket.missing_cost_item_count} item(s) missing cost data`
                            );
                        }
                        return lines;
                    },
                },
            },
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: (value) =>
                        currencySymbolHandling(allConfigData, currency, value, true),
                },
                grid: {
                    color: (ctx) =>
                        ctx.tick?.value === 0
                            ? "rgba(9, 43, 72, 0.35)"
                            : "rgba(148, 163, 184, 0.2)",
                },
            },
            x: {
                grid: { display: false },
                ticks: { maxRotation: 40, autoSkip: true },
            },
        },
    };

    const handleRetry = () => {
        fetchProfitabilityChart({
            start_date: startDate,
            end_date: endDate,
            warehouse_id: warehouseId || "all",
            group_by: groupBy,
        });
    };

    return (
        <Card className="sm-profit-chart-card mb-4" data-testid="profitability-analysis-chart">
            <Card.Header className="sm-profit-chart-card__header">
                <div>
                    <h5 className="sm-profit-chart-card__title mb-1">
                        Sales, Cost &amp; Profit Analysis
                    </h5>
                    <p className="sm-profit-chart-card__subtitle mb-0">
                        FIFO Cost of Goods Sold vs Net Sales, Gross Profit &amp; Net Profit ({startDate} to {endDate})
                    </p>
                </div>
                <div className="sm-profit-chart-card__controls">
                    <div className="sm-analytics-segmented" role="group" aria-label="Grouping granularity">
                        {GROUP_OPTIONS.map((opt) => (
                            <button
                                key={opt.key}
                                type="button"
                                className={`sm-analytics-seg-btn ${groupBy === opt.key ? "is-active" : ""}`}
                                onClick={() => setGroupBy(opt.key)}
                            >
                                {opt.label}
                            </button>
                        ))}
                    </div>
                    <div className="sm-analytics-segmented" role="group" aria-label="Profitability chart mode">
                        <button
                            type="button"
                            className={`sm-analytics-seg-btn ${chartMode === "bar" ? "is-active" : ""}`}
                            onClick={() => setChartMode("bar")}
                        >
                            <FontAwesomeIcon icon={faChartBar} className="me-1" />
                            Bar
                        </button>
                        <button
                            type="button"
                            className={`sm-analytics-seg-btn ${chartMode === "line" ? "is-active" : ""}`}
                            onClick={() => setChartMode("line")}
                        >
                            <FontAwesomeIcon icon={faChartLine} className="me-1" />
                            Line
                        </button>
                    </div>
                </div>
            </Card.Header>
            <Card.Body className="sm-profit-chart-card__body">
                {chartData && (
                    <div className="sm-profit-summary-strip mb-3">
                        <div className="sm-profit-pill">
                            <span className="sm-profit-pill__label">Net Sales</span>
                            <span className="sm-profit-pill__value text-primary">
                                {currencySymbolHandling(allConfigData, currency, totals.Revenue || 0, false)}
                            </span>
                        </div>
                        <div className="sm-profit-pill">
                            <span className="sm-profit-pill__label">COGS (FIFO)</span>
                            <span className="sm-profit-pill__value" style={{ color: "#092B48" }}>
                                {currencySymbolHandling(allConfigData, currency, totals.product_cost || 0, false)}
                            </span>
                        </div>
                        <div className="sm-profit-pill">
                            <span className="sm-profit-pill__label">Gross Profit</span>
                            <span
                                className={`sm-profit-pill__value ${
                                    Number(totals.gross_profit || 0) < 0 ? "text-danger" : "text-success"
                                }`}
                            >
                                {currencySymbolHandling(allConfigData, currency, totals.gross_profit || 0, false)}
                            </span>
                        </div>
                        <div className="sm-profit-pill">
                            <span className="sm-profit-pill__label">Net Profit</span>
                            <span
                                className={`sm-profit-pill__value ${
                                    Number(totals.net_profit || 0) < 0 ? "text-danger" : "text-success"
                                }`}
                            >
                                {currencySymbolHandling(allConfigData, currency, totals.net_profit || 0, false)}
                            </span>
                        </div>
                    </div>
                )}

                {(chartData?.has_missing_cost ||
                    chartData?.cost_source === "estimated" ||
                    chartData?.cost_source === "mixed") && (
                    <div
                        className="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 px-3 mb-3"
                        role="status"
                        data-testid="profit-missing-cost-warning"
                    >
                        <div className="d-flex align-items-center gap-2 fs-7">
                            <FontAwesomeIcon icon={faExclamationTriangle} />
                            <span>
                                <strong>Incomplete Cost Notice:</strong>{" "}
                                {Number(chartData?.missing_cost_item_count || 0) > 0
                                    ? `${chartData.missing_cost_item_count} sold line item(s) have missing/zero cost basis in this period. `
                                    : ""}
                                {chartData?.cost_source === "mixed"
                                    ? "Legacy items without sale-time cost snapshots fall back to catalog cost alongside actual FIFO layers."
                                    : chartData?.cost_source === "estimated"
                                    ? "Sold items in this period use catalog cost fallback rather than FIFO snapshots."
                                    : ""}
                            </span>
                        </div>
                        <Link to="/user/report/profit-loss" className="btn btn-sm btn-outline-dark">
                            Review P&amp;L
                        </Link>
                    </div>
                )}

                <div className="sm-profit-chart-canvas">
                    {isLoading ? (
                        <div className="sm-analytics-empty flex-column gap-2" data-testid="profit-chart-loading">
                            <Spinner animation="border" variant="primary" size="sm" />
                            <span>Loading Sales, Cost &amp; Profit Analysis...</span>
                        </div>
                    ) : errorMsg ? (
                        <div className="sm-analytics-empty flex-column gap-2 text-danger" data-testid="profit-chart-error">
                            <span>{errorMsg}</span>
                            <button type="button" className="btn btn-sm btn-primary" onClick={handleRetry}>
                                <FontAwesomeIcon icon={faRotateRight} className="me-1" />
                                Retry
                            </button>
                        </div>
                    ) : !hasActivity ? (
                        <div className="sm-analytics-empty" data-testid="profit-chart-empty">
                            No sales, cost, or profit transactions recorded for this period.
                        </div>
                    ) : chartMode === "bar" ? (
                        <Bar data={data} options={options} />
                    ) : (
                        <Line data={data} options={options} />
                    )}
                </div>
            </Card.Body>
        </Card>
    );
};

const mapStateToProps = (state) => {
    const { profitabilityChart, allConfigData, loginUser } = state;
    return { profitabilityChart, allConfigData, loginUser };
};

export default connect(mapStateToProps, {
    fetchProfitabilityChart,
})(ProfitabilityAnalysisChart);
