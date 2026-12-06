import React, { useCallback, useEffect, useState } from "react";
import { Col, Row, Spinner } from "react-bootstrap";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faBoxes,
    faExclamationTriangle,
    faSyncAlt,
    faWarehouse,
} from "@fortawesome/free-solid-svg-icons";
import apiConfig from "../../../config/apiConfig";

const formatValuationAmount = (amount, currencySymbol, allConfigData) => {
    const numeric = Number(amount || 0);
    const formatted = new Intl.NumberFormat("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number.isFinite(numeric) ? numeric : 0);

    const symbol = (currencySymbol || "").trim();
    if (!symbol) {
        return formatted;
    }

    if (allConfigData?.is_currency_right === "true") {
        return `${formatted} ${symbol}`;
    }

    return `${symbol} ${formatted}`;
};

const WarehouseInventoryValuationSection = ({
    allConfigData,
    frontSetting,
}) => {
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [forbidden, setForbidden] = useState(false);
    const [valuation, setValuation] = useState(null);

    const loadValuation = useCallback(async () => {
        setLoading(true);
        setError(null);
        setForbidden(false);
        try {
            const response = await apiConfig.get(
                "warehouse-inventory-valuation"
            );
            setValuation(response?.data?.data || null);
        } catch (err) {
            const status = err?.response?.status;
            if (status === 403) {
                setForbidden(true);
            } else {
                setError(
                    err?.response?.data?.message ||
                        "Unable to load current warehouse inventory valuation."
                );
            }
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadValuation();
    }, [loadValuation]);

    if (forbidden) {
        return null;
    }

    const currencySymbol =
        frontSetting?.value?.currency_symbol ||
        valuation?.currency_symbol ||
        "";

    const warehouses = Array.isArray(valuation?.warehouses)
        ? valuation.warehouses
        : [];
    const missingCostCount = Number(valuation?.missing_cost_count || 0);

    return (
        <section
            aria-label="Current Inventory Valuation"
            className="mb-5"
            data-testid="warehouse-inventory-valuation-section"
        >
            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div className="d-flex flex-wrap align-items-center gap-2">
                    <h4 className="mb-0 fw-bold text-gray-800">
                        Current Inventory Valuation
                    </h4>
                    <span
                        className="badge rounded-pill fw-semibold px-3 py-2"
                        style={{
                            backgroundColor: "#fff7ed",
                            color: "#c2410c",
                            border: "1px solid #fed7aa",
                            fontSize: "0.75rem",
                        }}
                    >
                        Current Stock Cost • Independent of Date Filter
                    </span>
                </div>

                {missingCostCount > 0 && (
                    <div
                        className="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-2"
                        style={{
                            backgroundColor: "#fffbeb",
                            border: "1px solid #fde68a",
                            color: "#92400e",
                            fontSize: "0.82rem",
                        }}
                        data-testid="missing-cost-warning"
                    >
                        <FontAwesomeIcon icon={faExclamationTriangle} />
                        <span>
                            {missingCostCount}{" "}
                            {missingCostCount === 1 ? "SKU has" : "SKUs have"}{" "}
                            missing/null unit cost (excluded from cost total)
                        </span>
                    </div>
                )}
            </div>

            {loading ? (
                <div
                    className="card border-0 shadow-sm p-4 d-flex flex-row align-items-center gap-3"
                    data-testid="valuation-loading"
                >
                    <Spinner
                        animation="border"
                        size="sm"
                        style={{ color: "#f97316" }}
                    />
                    <span className="text-muted">
                        Loading current warehouse inventory valuation...
                    </span>
                </div>
            ) : error ? (
                <div
                    className="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 mb-0"
                    role="alert"
                    data-testid="valuation-error"
                >
                    <span>{error}</span>
                    <button
                        type="button"
                        className="btn btn-sm btn-outline-danger"
                        onClick={loadValuation}
                    >
                        <FontAwesomeIcon icon={faSyncAlt} className="me-1" />
                        Retry
                    </button>
                </div>
            ) : warehouses.length === 0 ? (
                <div
                    className="card border-0 shadow-sm p-4 text-muted"
                    data-testid="valuation-empty"
                >
                    No authorized warehouses or current inventory valuation data
                    available.
                </div>
            ) : (
                <Row className="g-3">
                    <Col xl={4} md={6} sm={12}>
                        <div
                            className="h-100 rounded-10 shadow-sm p-4 text-white d-flex flex-column justify-content-between"
                            style={{
                                background:
                                    "linear-gradient(135deg, #f97316 0%, #ea580c 100%)",
                            }}
                            data-testid="valuation-card-all"
                        >
                            <div className="d-flex align-items-center justify-content-between mb-3">
                                <span className="fw-semibold fs-6 text-white text-opacity-90">
                                    All Warehouses Total Inventory Cost
                                </span>
                                <span
                                    className="rounded-2 d-inline-flex align-items-center justify-content-center"
                                    style={{
                                        width: "36px",
                                        height: "36px",
                                        backgroundColor:
                                            "rgba(255, 255, 255, 0.2)",
                                    }}
                                >
                                    <FontAwesomeIcon icon={faBoxes} />
                                </span>
                            </div>
                            <div>
                                <div
                                    className="fw-bolder mb-1"
                                    style={{ fontSize: "1.65rem" }}
                                >
                                    {formatValuationAmount(
                                        valuation?.all_warehouses_total_cost,
                                        currencySymbol,
                                        allConfigData
                                    )}
                                </div>
                                <div
                                    className="text-white text-opacity-75"
                                    style={{ fontSize: "0.82rem" }}
                                >
                                    {warehouses.length}{" "}
                                    {warehouses.length === 1
                                        ? "warehouse"
                                        : "warehouses"}{" "}
                                    • {valuation?.all_warehouses_sku_count || 0}{" "}
                                    in-stock SKUs
                                </div>
                            </div>
                        </div>
                    </Col>

                    {warehouses.map((wh) => (
                        <Col
                            key={wh.warehouse_id}
                            xl={4}
                            md={6}
                            sm={12}
                            data-testid={`valuation-card-warehouse-${wh.warehouse_id}`}
                        >
                            <div
                                className="h-100 card border-0 shadow-sm rounded-10 p-4 d-flex flex-column justify-content-between"
                                style={{
                                    borderLeft: "4px solid #f97316",
                                }}
                            >
                                <div className="d-flex align-items-center justify-content-between mb-3">
                                    <span className="fw-semibold fs-6 text-gray-800">
                                        {wh.warehouse_name}
                                    </span>
                                    <span
                                        className="rounded-2 d-inline-flex align-items-center justify-content-center"
                                        style={{
                                            width: "36px",
                                            height: "36px",
                                            backgroundColor: "#fff7ed",
                                            color: "#ea580c",
                                        }}
                                    >
                                        <FontAwesomeIcon icon={faWarehouse} />
                                    </span>
                                </div>
                                <div>
                                    <div
                                        className="fw-bolder text-gray-900 mb-1"
                                        style={{ fontSize: "1.45rem" }}
                                    >
                                        {formatValuationAmount(
                                            wh.total_cost_value,
                                            currencySymbol,
                                            allConfigData
                                        )}
                                    </div>
                                    <div
                                        className="d-flex flex-wrap align-items-center justify-content-between gap-2 text-muted"
                                        style={{ fontSize: "0.82rem" }}
                                    >
                                        <span>
                                            {wh.sku_count} SKUs •{" "}
                                            {Number(
                                                wh.total_quantity || 0
                                            ).toLocaleString("en-US", {
                                                maximumFractionDigits: 2,
                                            })}{" "}
                                            units
                                        </span>
                                        {wh.missing_cost_count > 0 && (
                                            <span
                                                className="badge"
                                                style={{
                                                    backgroundColor: "#fef3c7",
                                                    color: "#92400e",
                                                }}
                                            >
                                                {wh.missing_cost_count} missing
                                                cost
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </Col>
                    ))}
                </Row>
            )}
        </section>
    );
};

export default WarehouseInventoryValuationSection;
