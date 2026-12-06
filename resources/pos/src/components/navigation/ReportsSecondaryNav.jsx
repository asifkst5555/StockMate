import React, { useEffect, useState } from "react";
import { Link, useLocation } from "react-router-dom";
import { useDispatch, useSelector } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faWarehouse,
    faChartColumn,
    faReceipt,
    faBoxes,
    faTruck,
    faCalendarAlt,
    faRotateRight,
} from "@fortawesome/free-solid-svg-icons";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import { fetchWarehouseReport } from "../../store/action/warehouseReportAction";
import { stockReportAction } from "../../store/action/stockReportAction";
import { fetchSales } from "../../store/action/salesAction";
import { fetchPurchases } from "../../store/action/purchaseAction";
import ThemedSelect from "../../shared/select/ThemedSelect";
import {
    useSelectedWarehouse,
    triggerReportRefresh,
} from "../../utils/useSelectedWarehouse";
import "./ModuleSecondaryNav.css";

const reportNavItems = [
    {
        title: "Warehouse Reports",
        to: "/user/report/report-warehouse",
        icon: faChartColumn,
    },
    {
        title: "Sale Reports",
        to: "/user/report/report-sale",
        icon: faReceipt,
    },
    {
        title: "Stock Reports",
        to: "/user/report/report-stock",
        icon: faBoxes,
    },
    {
        title: "Purchase Reports",
        to: "/user/report/report-purchase",
        icon: faTruck,
    },
];

const ReportsSecondaryNav = () => {
    const dispatch = useDispatch();
    const location = useLocation();
    const { warehouses } = useSelector((state) => state);
    const { selectedWarehouseId, updateWarehouse } = useSelectedWarehouse();
    const [isRefreshing, setIsRefreshing] = useState(false);
    const [selectedDateRange, setSelectedDateRange] = useState("This Month");
    const [showDateDropdown, setShowDateDropdown] = useState(false);

    useEffect(() => {
        if (!warehouses || warehouses.length === 0) {
            dispatch(fetchAllWarehouses());
        }
    }, [dispatch]);

    const handleWarehouseChange = (e) => {
        const newWarehouseId = e.target.value;
        updateWarehouse(newWarehouseId);

        // Immediately trigger report data refresh for active route
        const activePath = location.pathname;
        if (activePath.includes("report-warehouse")) {
            dispatch(fetchWarehouseReport(newWarehouseId));
        } else if (activePath.includes("report-stock")) {
            dispatch(
                stockReportAction(
                    newWarehouseId !== "all" ? newWarehouseId : undefined
                )
            );
        } else if (activePath.includes("report-sale")) {
            dispatch(
                fetchSales({
                    warehouse_id:
                        newWarehouseId !== "all" ? newWarehouseId : undefined,
                })
            );
        } else if (activePath.includes("report-purchase")) {
            dispatch(
                fetchPurchases({
                    warehouse_id:
                        newWarehouseId !== "all" ? newWarehouseId : undefined,
                })
            );
        }
    };

    const handleRefresh = () => {
        setIsRefreshing(true);
        triggerReportRefresh();

        const activePath = location.pathname;
        const wid = selectedWarehouseId;

        if (activePath.includes("report-warehouse")) {
            dispatch(fetchWarehouseReport(wid));
        } else if (activePath.includes("report-stock")) {
            dispatch(
                stockReportAction(wid !== "all" ? wid : undefined)
            );
        } else if (activePath.includes("report-sale")) {
            dispatch(
                fetchSales({
                    warehouse_id: wid !== "all" ? wid : undefined,
                })
            );
        } else if (activePath.includes("report-purchase")) {
            dispatch(
                fetchPurchases({
                    warehouse_id: wid !== "all" ? wid : undefined,
                })
            );
        }

        setTimeout(() => {
            setIsRefreshing(false);
        }, 600);
    };

    const handleDateSelect = (label) => {
        setSelectedDateRange(label);
        setShowDateDropdown(false);
        // Note: Specific date ranges are handled by the page's ReactDataTable or report date picker
        triggerReportRefresh();
    };

    return (
        <div className="sm-secondary-nav-container">
            <div className="sm-secondary-nav-bar sm-reports-secondary-nav">
                {/* LEFT: Warehouse selector */}
                <div className="sm-secondary-nav-left">
                    <div className="sm-secondary-nav-badge">
                        <FontAwesomeIcon
                            icon={faWarehouse}
                            className="sm-secondary-nav-badge-icon"
                        />
                        <span className="sm-badge-text">Warehouse</span>
                    </div>

                    <div className="sm-warehouse-select-wrap" style={{ minWidth: "180px" }}>
                        <ThemedSelect
                            inputId="sm-report-warehouse-select"
                            size="sm"
                            ariaLabel="Filter report by warehouse"
                            value={String(selectedWarehouseId || "all")}
                            onChange={(val) => handleWarehouseChange({ target: { value: val } })}
                            options={[
                                { value: "all", label: "All Warehouses" },
                                ...(Array.isArray(warehouses)
                                    ? warehouses.map((wh) => ({
                                          value: String(wh.id),
                                          label: wh?.attributes?.name || `Warehouse #${wh.id}`,
                                      }))
                                    : []),
                            ]}
                        />
                    </div>
                </div>

                {/* CENTER: 4 Reports Navigation Links */}
                <div className="sm-secondary-nav-center">
                    {reportNavItems.map((item) => {
                        const isActive = location.pathname === item.to || location.pathname.startsWith(item.to);
                        return (
                            <Link
                                key={item.to}
                                to={item.to}
                                className={`sm-secondary-nav-link ${
                                    isActive ? "is-active" : ""
                                }`}
                            >
                                <FontAwesomeIcon
                                    icon={item.icon}
                                    className="sm-secondary-nav-link-icon"
                                />
                                <span>{item.title}</span>
                            </Link>
                        );
                    })}
                </div>

                {/* RIGHT: Date Filter & Refresh Button */}
                <div className="sm-secondary-nav-right">
                    {location.pathname.includes("report-stock") ? (
                        <span className="badge bg-light-primary text-primary px-3 py-2 fw-semibold d-none d-sm-inline-flex align-items-center gap-2">
                            <FontAwesomeIcon icon={faBoxes} />
                            <span>Live Inventory</span>
                        </span>
                    ) : (
                        <div className="position-relative">
                            <button
                                type="button"
                                className="sm-secondary-date-btn"
                                onClick={() => setShowDateDropdown(!showDateDropdown)}
                                title="Filter date range"
                            >
                                <FontAwesomeIcon
                                    icon={faCalendarAlt}
                                    className="sm-secondary-date-btn-icon"
                                />
                                <span>{selectedDateRange}</span>
                            </button>

                            {showDateDropdown && (
                                <div
                                    className="dropdown-menu show position-absolute end-0 mt-1 shadow-sm border p-2"
                                    style={{ minWidth: "160px", zIndex: 1050 }}
                                >
                                    {["Today", "This Week", "This Month", "Last Month"].map(
                                        (range) => (
                                            <button
                                                key={range}
                                                type="button"
                                                className={`dropdown-item py-2 px-3 rounded ${
                                                    selectedDateRange === range
                                                        ? "bg-light-primary text-primary fw-semibold"
                                                        : ""
                                                }`}
                                                onClick={() => handleDateSelect(range)}
                                            >
                                                {range}
                                            </button>
                                        )
                                    )}
                                </div>
                            )}
                        </div>
                    )}

                    <button
                        type="button"
                        className={`sm-secondary-refresh-btn ${
                            isRefreshing ? "is-spinning" : ""
                        }`}
                        onClick={handleRefresh}
                        title="Refresh Report Data"
                        aria-label="Refresh report data"
                        disabled={isRefreshing}
                    >
                        <FontAwesomeIcon icon={faRotateRight} />
                    </button>
                </div>
            </div>
        </div>
    );
};

export default ReportsSecondaryNav;
