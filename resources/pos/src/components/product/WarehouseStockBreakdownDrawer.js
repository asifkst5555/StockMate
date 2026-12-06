import React, { useEffect, useMemo, useState } from "react";
import { Offcanvas } from "react-bootstrap";
import "./WarehouseStockBreakdown.css";

const WarehouseStockBreakdownDrawer = ({
    show,
    onHide,
    title,
    code,
    totalStock = 0,
    warehouseRows = [],
}) => {
    const [searchQuery, setSearchQuery] = useState("");

    useEffect(() => {
        if (!show) {
            setSearchQuery("");
        }
    }, [show]);

    const filteredRows = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return warehouseRows;
        return warehouseRows.filter((row) =>
            String(row.name || "").toLowerCase().includes(q)
        );
    }, [warehouseRows, searchQuery]);

    return (
        <Offcanvas
            show={show}
            onHide={onHide}
            placement="end"
            className="sm-warehouse-drawer"
            aria-label="Warehouse Stock Breakdown"
        >
            <Offcanvas.Header closeButton className="sm-warehouse-drawer__header">
                <div>
                    <Offcanvas.Title className="sm-warehouse-drawer__title">
                        {title || "Stock Breakdown"}
                    </Offcanvas.Title>
                    {code && (
                        <div className="sm-warehouse-drawer__subtitle">
                            SKU / Code: <strong>{code}</strong>
                        </div>
                    )}
                </div>
            </Offcanvas.Header>
            <Offcanvas.Body>
                <div className="sm-warehouse-drawer__total-card">
                    <span className="sm-warehouse-drawer__total-label">
                        Total Stock ({warehouseRows.length}{" "}
                        {warehouseRows.length === 1 ? "Warehouse" : "Warehouses"})
                    </span>
                    <span
                        className="sm-warehouse-drawer__total-value"
                        data-testid="breakdown-total-stock"
                    >
                        {totalStock}
                    </span>
                </div>

                {warehouseRows.length > 0 && (
                    <input
                        type="search"
                        className="form-control sm-warehouse-drawer__search"
                        placeholder="Search warehouses..."
                        aria-label="Search warehouses"
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                    />
                )}

                {filteredRows.length === 0 ? (
                    <p className="text-muted small mb-0">
                        No matching warehouses found.
                    </p>
                ) : (
                    <div className="sm-warehouse-drawer__list">
                        {filteredRows.map((row) => {
                            const isZero = Number(row.quantity) <= 0;
                            return (
                                <div
                                    key={row.id ?? row.name}
                                    className="sm-warehouse-drawer__row"
                                    data-testid={`breakdown-wh-${row.id ?? row.name}`}
                                >
                                    <span className="sm-warehouse-drawer__wh-name">
                                        {row.name}
                                    </span>
                                    <span
                                        className={`sm-warehouse-drawer__qty-badge ${
                                            isZero ? "sm-warehouse-drawer__qty-badge--zero" : ""
                                        }`}
                                    >
                                        {row.quantity}
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                )}
            </Offcanvas.Body>
        </Offcanvas>
    );
};

export default WarehouseStockBreakdownDrawer;
