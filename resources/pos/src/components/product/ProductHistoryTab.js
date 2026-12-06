import React, { useCallback, useEffect, useMemo, useState } from "react";
import { Spinner } from "react-bootstrap";
import moment from "moment";
import apiConfig from "../../config/apiConfig";
import { formatProductVariationLabel } from "./productWarehouseStockHelpers";

const ProductHistoryTab = ({ mainProduct }) => {
    const childProducts = useMemo(
        () =>
            Array.isArray(mainProduct?.attributes?.products)
                ? mainProduct.attributes.products
                : [],
        [mainProduct]
    );
    const productIds = useMemo(
        () => childProducts.map((p) => p.id).filter(Boolean),
        [childProducts]
    );

    const [loading, setLoading] = useState(true);
    const [error, setError] = useState(null);
    const [movements, setMovements] = useState([]);

    const loadHistory = useCallback(async () => {
        if (productIds.length === 0) {
            setMovements([]);
            setLoading(false);
            return;
        }
        setLoading(true);
        setError(null);
        try {
            const response = await apiConfig.get(
                `stock-movements?product_ids=${productIds.join(",")}&page[size]=50`
            );
            const rows = response?.data?.data?.data || response?.data?.data || [];
            setMovements(Array.isArray(rows) ? rows : []);
        } catch (err) {
            setError(
                err?.response?.data?.message || "Unable to load stock movement history."
            );
        } finally {
            setLoading(false);
        }
    }, [productIds]);

    useEffect(() => {
        loadHistory();
    }, [loadHistory]);

    return (
        <div className="d-flex flex-column gap-4" data-testid="product-history-tab">
            <div className="card border-0 shadow-sm">
                <div className="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h5 className="mb-1 fw-bold text-gray-800">Stock Movement History</h5>
                        <p className="mb-0 text-muted small">
                            Auditable inventory adjustments, sales, purchases, and transfers across warehouses.
                        </p>
                    </div>
                    <button
                        type="button"
                        className="btn btn-sm btn-outline-secondary"
                        onClick={loadHistory}
                        disabled={loading}
                    >
                        Refresh
                    </button>
                </div>
                <div className="card-body">
                    {loading ? (
                        <div className="d-flex align-items-center gap-2 text-muted py-3">
                            <Spinner animation="border" size="sm" style={{ color: "#f97316" }} />
                            <span>Loading stock history...</span>
                        </div>
                    ) : error ? (
                        <div className="alert alert-danger mb-0">{error}</div>
                    ) : movements.length === 0 ? (
                        <div className="text-muted py-3">
                            No stock movement records found for this product.
                        </div>
                    ) : (
                        <div className="table-responsive">
                            <table className="table table-bordered align-middle mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Product Name &amp; Variation</th>
                                        <th>SKU</th>
                                        <th>Warehouse</th>
                                        <th className="text-end">Previous</th>
                                        <th className="text-end">Change</th>
                                        <th className="text-end">New Qty</th>
                                        <th>Type</th>
                                        <th>User</th>
                                        <th>Date &amp; Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.map((m) => {
                                        const label = formatProductVariationLabel(
                                            mainProduct,
                                            m.product || {}
                                        );
                                        const delta = Number(m.quantity_change || 0);
                                        const userName = m.user
                                            ? `${m.user.first_name || ""} ${m.user.last_name || ""}`.trim()
                                            : "System";
                                        return (
                                            <tr key={m.id}>
                                                <td className="fw-semibold">{label}</td>
                                                <td className="text-muted small text-nowrap">
                                                    {m.product?.code || "—"}
                                                </td>
                                                <td>{m.warehouse?.name || "—"}</td>
                                                <td className="text-end">{Number(m.quantity_before ?? 0)}</td>
                                                <td
                                                    className={`text-end fw-semibold ${
                                                        delta >= 0 ? "text-success" : "text-danger"
                                                    }`}
                                                >
                                                    {delta > 0 ? `+${delta}` : delta}
                                                </td>
                                                <td className="text-end fw-semibold">
                                                    {Number(m.quantity_after ?? 0)}
                                                </td>
                                                <td>
                                                    <span className="badge bg-light text-dark text-uppercase">
                                                        {m.type || "movement"}
                                                    </span>
                                                </td>
                                                <td>{userName || "System"}</td>
                                                <td className="text-nowrap small text-muted">
                                                    {m.created_at
                                                        ? moment(m.created_at).format("YYYY-MM-DD HH:mm")
                                                        : "—"}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            </div>

            <div className="card border-0 shadow-sm">
                <div className="card-header bg-white border-bottom py-3">
                    <h5 className="mb-0 fw-bold text-gray-800">Price Change History</h5>
                </div>
                <div className="card-body">
                    <div className="alert alert-light border mb-0 text-muted">
                        Auditable price-change history is not stored by the current database schema. Historical sales and purchase transactions preserve their own point-in-time prices independently of current product pricing.
                    </div>
                </div>
            </div>
        </div>
    );
};

export default ProductHistoryTab;
