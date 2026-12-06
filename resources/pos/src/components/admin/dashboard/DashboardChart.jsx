import { faChartBar, faChartLine } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    BarElement,
    CategoryScale,
    Chart as ChartJS,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Title,
    Tooltip,
} from "chart.js";
import React, { useMemo, useState } from "react";
import { Card } from "react-bootstrap";
import { Bar, Line } from "react-chartjs-2";
import { connect, useSelector } from "react-redux";
import Spinner from "../../../shared/components/loaders/Spinner";
import {
    currencySymbolHandling,
    getFormattedMessage,
    placeholderText,
} from "../../../shared/sharedMethod";

const DashboardChart = ({ frontSetting, isLoading }) => {
    const adminDashboardData = useSelector((state) => state.adminDashboardData);
    const [isLineChart, isSetLineChart] = useState(false);

    ChartJS.register(
        CategoryScale,
        LinearScale,
        PointElement,
        LineElement,
        BarElement,
        Title,
        Tooltip,
        Legend
    );

    const labels = adminDashboardData?.earning_chart?.labels || [];
    const dataset = adminDashboardData?.earning_chart?.dataset || [];
    const hasData = useMemo(
        () => Array.isArray(dataset) && dataset.some((v) => Number(v || 0) > 0),
        [dataset]
    );
    const currencySymbol = frontSetting?.value?.admin_default_currency_symbol ?? "";

    const barChartData = {
        labels,
        datasets: [
            {
                label: `${placeholderText("chart.earnings.title")} (${currencySymbol})`,
                data: dataset,
                backgroundColor: (context) =>
                    context.active ? "#EA580C" : "#F97316",
                borderColor: (context) =>
                    context.active ? "#C2410C" : "#F97316",
                borderWidth: isLineChart ? 2.5 : 1,
                borderRadius: 6,
                tension: 0.3,
                fill: false,
                pointBackgroundColor: "#F97316",
                pointHoverBackgroundColor: "#EA580C",
            },
        ],
    };

    const chartOptions = {
        responsive: true,
        animation: { duration: 350 },
        plugins: {
            legend: {
                display: true,
                position: "top",
                labels: {
                    usePointStyle: true,
                    boxWidth: 8,
                    color: "#475569",
                },
            },
            tooltip: {
                backgroundColor: "#1F2937",
                titleColor: "#FFFFFF",
                bodyColor: "#FFFFFF",
                padding: 10,
                callbacks: {
                    label: (ctx) => {
                        const val = Number(ctx.parsed?.y ?? 0);
                        return `${ctx.dataset.label}: ${currencySymbolHandling(
                            frontSetting,
                            currencySymbol,
                            val,
                            true
                        )}`;
                    },
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { color: "#64748B", maxRotation: 0, autoSkip: true },
            },
            y: {
                beginAtZero: true,
                grid: { color: "#F1F5F9" },
                ticks: {
                    color: "#64748B",
                    callback: (value) =>
                        currencySymbolHandling(frontSetting, currencySymbol, value, true),
                },
            },
        },
    };

    if (isLoading || !adminDashboardData) {
        return <Spinner />;
    }

    return (
        <div className="row">
            <div className="col-12 mb-4">
                <Card className="sm-analytics-card">
                    <Card.Header className="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 px-4 pt-3 bg-white border-bottom">
                        <div>
                            <h5 className="mb-0 fw-bold text-gray-900">
                                {getFormattedMessage("dashboard.EarningChart.title")}
                            </h5>
                            <span className="text-muted fs-7">Last 30 days paid subscription revenue</span>
                        </div>
                        <div className="sm-analytics-segmented" role="group" aria-label="Chart type">
                            <button
                                type="button"
                                className={`sm-analytics-seg-btn ${!isLineChart ? "is-active" : ""}`}
                                onClick={() => isSetLineChart(false)}
                            >
                                <FontAwesomeIcon icon={faChartBar} className="me-1" />
                                {getFormattedMessage("bar.title")}
                            </button>
                            <button
                                type="button"
                                className={`sm-analytics-seg-btn ${isLineChart ? "is-active" : ""}`}
                                onClick={() => isSetLineChart(true)}
                            >
                                <FontAwesomeIcon icon={faChartLine} className="me-1" />
                                {getFormattedMessage("line.title")}
                            </button>
                        </div>
                    </Card.Header>
                    <Card.Body>
                        {!hasData ? (
                            <div className="sm-analytics-empty">
                                No subscription revenue recorded in the last 30 days.
                            </div>
                        ) : isLineChart ? (
                            <Line options={chartOptions} data={barChartData} height={70} />
                        ) : (
                            <Bar options={chartOptions} data={barChartData} height={70} />
                        )}
                    </Card.Body>
                </Card>
            </div>
        </div>
    );
};

const mapStateToProps = (state) => {
    const { frontSetting } = state;
    return { frontSetting };
};

export default connect(mapStateToProps)(DashboardChart);
