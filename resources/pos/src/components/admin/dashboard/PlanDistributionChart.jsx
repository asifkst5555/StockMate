import React, { useCallback, useEffect, useMemo, useState } from "react";
import { Button, Card, Col, Row } from "react-bootstrap";
import { echarts, ReactEChartsCore } from "../../../shared/echartsPieCore";
import apiConfig from "../../../config/apiConfig";
import Spinner from "../../../shared/components/loaders/Spinner";

const PLAN_COLORS = ["#F97316", "#334155", "#FB923C", "#D97706", "#059669", "#94A3B8"];

const PlanDistributionChart = () => {
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState("");
    const [stats, setStats] = useState(null);

    const loadPlanStats = useCallback(async () => {
        setLoading(true);
        setError("");
        try {
            const res = await apiConfig.get("sadmin/plans/dashboard");
            setStats(res?.data?.data || null);
        } catch (err) {
            setError(err?.response?.data?.message || "Failed to load plan distribution.");
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadPlanStats();
    }, [loadPlanStats]);

    const plansList = useMemo(
        () => (Array.isArray(stats?.active_subscriptions_by_plan) ? stats.active_subscriptions_by_plan : []),
        [stats]
    );

    const chartData = useMemo(
        () =>
            plansList
                .filter((p) => Number(p.active_subscribers || 0) > 0)
                .map((p) => ({
                    name: p.name,
                    value: Number(p.active_subscribers || 0),
                    tier: p.tier || "standard",
                })),
        [plansList]
    );

    const totalActiveSubscribers = useMemo(
        () => chartData.reduce((sum, item) => sum + item.value, 0),
        [chartData]
    );

    const option = useMemo(
        () => ({
            color: PLAN_COLORS,
            tooltip: {
                trigger: "item",
                confine: true,
                backgroundColor: "#1F2937",
                borderColor: "#1F2937",
                textStyle: { color: "#FFFFFF", fontSize: 12 },
                formatter: (params) =>
                    `<div style="font-weight:600;margin-bottom:2px;">${params.name}</div>` +
                    `<div>Active Subscribers: ${params.value} (${params.percent}%)</div>`,
            },
            series: [
                {
                    name: "Plan Distribution",
                    type: "pie",
                    radius: ["48%", "74%"],
                    center: ["50%", "50%"],
                    avoidLabelOverlap: true,
                    label: {
                        show: true,
                        formatter: "{b}: {c}",
                        color: "#334155",
                        fontSize: 12,
                    },
                    data: chartData,
                },
            ],
        }),
        [chartData]
    );

    return (
        <div className="row">
            <div className="col-12 mb-4">
                <Card className="sm-analytics-card">
                    <Card.Header className="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 px-4 pt-3 bg-white border-bottom">
                        <div>
                            <h5 className="mb-0 fw-bold text-gray-900">Plan Distribution</h5>
                            <span className="text-muted fs-7">
                                Active subscriptions by plan ({stats?.active_plans ?? 0} active of{" "}
                                {stats?.total_plans ?? 0} total plans)
                            </span>
                        </div>
                        {!loading && error ? (
                            <Button variant="outline-primary" size="sm" onClick={loadPlanStats}>
                                Retry
                            </Button>
                        ) : null}
                    </Card.Header>
                    <Card.Body className="p-4">
                        {loading ? (
                            <Spinner />
                        ) : error ? (
                            <div className="sm-analytics-empty flex-column gap-2">
                                <div className="text-danger fw-semibold">{error}</div>
                                <Button variant="outline-primary" size="sm" onClick={loadPlanStats}>
                                    Try Again
                                </Button>
                            </div>
                        ) : plansList.length === 0 || totalActiveSubscribers === 0 ? (
                            <div className="sm-analytics-empty">
                                No active subscriptions recorded across plans yet.
                            </div>
                        ) : (
                            <Row className="g-4 align-items-center">
                                <Col lg={6} xs={12}>
                                    <ReactEChartsCore
                                        echarts={echarts}
                                        option={option}
                                        style={{ height: "260px", width: "100%" }}
                                    />
                                </Col>
                                <Col lg={6} xs={12}>
                                    <div className="d-flex flex-column gap-2">
                                        {plansList.map((plan, idx) => {
                                            const count = Number(plan.active_subscribers || 0);
                                            const pct =
                                                totalActiveSubscribers > 0
                                                    ? Math.round((count / totalActiveSubscribers) * 100)
                                                    : 0;
                                            const dotColor = PLAN_COLORS[idx % PLAN_COLORS.length];
                                            return (
                                                <div
                                                    key={plan.id || plan.name}
                                                    className="d-flex justify-content-between align-items-center p-2 rounded border bg-light bg-opacity-50"
                                                >
                                                    <div className="d-flex align-items-center gap-2 min-w-0">
                                                        <span
                                                            style={{
                                                                width: 10,
                                                                height: 10,
                                                                borderRadius: "50%",
                                                                backgroundColor: dotColor,
                                                                flexShrink: 0,
                                                            }}
                                                        />
                                                        <span className="fw-semibold text-gray-900 text-truncate">
                                                            {plan.name}
                                                        </span>
                                                        <span className="badge bg-white text-muted border text-capitalize">
                                                            {plan.tier || "standard"}
                                                        </span>
                                                    </div>
                                                    <div className="fw-bold text-gray-900 text-nowrap ms-2">
                                                        {count}{" "}
                                                        <span className="text-muted fw-normal fs-7">
                                                            ({pct}%)
                                                        </span>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </Col>
                            </Row>
                        )}
                    </Card.Body>
                </Card>
            </div>
        </div>
    );
};

export default PlanDistributionChart;
