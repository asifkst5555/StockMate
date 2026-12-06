import React, { useEffect, useMemo, useState } from "react";
import { useDispatch } from "react-redux";
import apiConfig from "../../config/apiConfig";
import { toastType } from "../../constants";
import { addToast } from "../../store/action/toastAction";
import { canViewProductCost } from "./productPriceHelpers";
import { formatProductVariationLabel } from "./productWarehouseStockHelpers";

const toNum = (val) => {
    if (val === "" || val === null || val === undefined) return null;
    const n = Number(val);
    return Number.isFinite(n) ? n : null;
};

const computeProfit = (selling, cost) => {
    if (selling === null || cost === null) return null;
    const profit = selling - cost;
    const margin = selling > 0 ? (profit / selling) * 100 : 0;
    return { profit, margin };
};

const ProductPricingManager = ({
    mainProduct,
    config,
    currencySymbol = "",
    onPricesUpdated,
}) => {
    const dispatch = useDispatch();
    const showCost = canViewProductCost(config);
    const childProducts = useMemo(
        () =>
            Array.isArray(mainProduct?.attributes?.products)
                ? mainProduct.attributes.products
                : [],
        [mainProduct]
    );

    const [drafts, setDrafts] = useState({});
    const [savingId, setSavingId] = useState(null);
    const [savingAll, setSavingAll] = useState(false);

    useEffect(() => {
        const next = {};
        childProducts.forEach((p) => {
            next[p.id] = {
                product_cost:
                    p.product_cost !== null && p.product_cost !== undefined
                        ? String(p.product_cost)
                        : "",
                product_price:
                    p.product_price !== null && p.product_price !== undefined
                        ? String(p.product_price)
                        : "",
                showroom_price:
                    p.showroom_price !== null && p.showroom_price !== undefined
                        ? String(p.showroom_price)
                        : "",
                wholesale_price:
                    p.wholesale_price !== null && p.wholesale_price !== undefined
                        ? String(p.wholesale_price)
                        : "",
            };
        });
        setDrafts(next);
    }, [childProducts]);

    const isRowDirty = (p) => {
        const d = drafts[p.id];
        if (!d) return false;
        const norm = (v) => (v === null || v === undefined ? "" : String(v));
        return (
            (showCost && d.product_cost !== norm(p.product_cost)) ||
            d.product_price !== norm(p.product_price) ||
            d.showroom_price !== norm(p.showroom_price) ||
            d.wholesale_price !== norm(p.wholesale_price)
        );
    };

    const dirtyRows = useMemo(
        () => childProducts.filter((p) => isRowDirty(p)),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [childProducts, drafts, showCost]
    );

    const hasInvalidRow = useMemo(() => {
        return childProducts.some((p) => {
            const d = drafts[p.id];
            if (!d) return false;
            const fields = showCost
                ? ["product_cost", "product_price", "showroom_price", "wholesale_price"]
                : ["product_price", "showroom_price", "wholesale_price"];
            return fields.some((f) => {
                if (d[f] === "" || d[f] === null || d[f] === undefined) return false;
                const n = Number(d[f]);
                return !Number.isFinite(n) || n < 0;
            });
        });
    }, [childProducts, drafts, showCost]);

    const buildPayload = (d) => {
        const payload = {
            product_price: d.product_price === "" ? 0 : Number(d.product_price),
            showroom_price: d.showroom_price === "" ? null : Number(d.showroom_price),
            wholesale_price: d.wholesale_price === "" ? null : Number(d.wholesale_price),
        };
        if (showCost && d.product_cost !== "") {
            payload.product_cost = Number(d.product_cost);
        }
        return payload;
    };

    const saveSingleRow = async (p) => {
        const d = drafts[p.id];
        if (!d) return;
        setSavingId(p.id);
        try {
            await apiConfig.patch(`products/${p.id}/quick-prices`, buildPayload(d));
            dispatch(
                addToast({
                    text: `Updated pricing for ${formatProductVariationLabel(mainProduct, p)}`,
                })
            );
            if (typeof onPricesUpdated === "function") {
                onPricesUpdated();
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to update pricing.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSavingId(null);
        }
    };

    const saveAllDirty = async () => {
        if (dirtyRows.length === 0 || hasInvalidRow) return;
        setSavingAll(true);
        try {
            for (const p of dirtyRows) {
                await apiConfig.patch(
                    `products/${p.id}/quick-prices`,
                    buildPayload(drafts[p.id])
                );
            }
            dispatch(
                addToast({
                    text: `Updated pricing for ${dirtyRows.length} item(s).`,
                })
            );
            if (typeof onPricesUpdated === "function") {
                onPricesUpdated();
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Failed to save all pricing changes.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSavingAll(false);
        }
    };

    const handleFieldChange = (productId, field, value) => {
        setDrafts((prev) => ({
            ...prev,
            [productId]: {
                ...(prev[productId] || {}),
                [field]: value,
            },
        }));
    };

    return (
        <div className="card border-0 shadow-sm" data-testid="product-pricing-manager">
            <div className="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h5 className="mb-1 fw-bold text-gray-800">
                        Pricing &amp; Margin Management
                    </h5>
                    <p className="mb-0 text-muted small">
                        <strong>MRP / Retail Price</strong> is used by POS by default. Editing current prices never alters historical sales or purchase records.
                    </p>
                </div>
                {dirtyRows.length > 0 && (
                    <span
                        className="badge"
                        style={{
                            backgroundColor: "#fff7ed",
                            color: "#c2410c",
                            border: "1px solid #fed7aa",
                        }}
                    >
                        {dirtyRows.length} unsaved change(s)
                    </span>
                )}
            </div>

            <div className="card-body">
                <div className="table-responsive">
                    <table className="table table-bordered align-middle mb-3">
                        <thead className="table-light">
                            <tr>
                                <th>Product Name &amp; Variation</th>
                                <th className="text-nowrap">SKU</th>
                                {showCost && <th style={{ minWidth: "120px" }}>Cost Price</th>}
                                <th style={{ minWidth: "145px" }}>
                                    MRP / Retail{" "}
                                    <span
                                        className="badge ms-1"
                                        style={{
                                            backgroundColor: "#fff7ed",
                                            color: "#ea580c",
                                            fontSize: "0.7rem",
                                        }}
                                    >
                                        POS Default
                                    </span>
                                </th>
                                <th style={{ minWidth: "120px" }}>Showroom</th>
                                <th style={{ minWidth: "120px" }}>Wholesale</th>
                                {showCost && (
                                    <th className="text-end text-nowrap">
                                        POS Profit / Margin
                                    </th>
                                )}
                                <th className="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {childProducts.map((p) => {
                                const d = drafts[p.id] || {};
                                const cost = toNum(d.product_cost);
                                const mrp = toNum(d.product_price);
                                const mrpProfit = showCost ? computeProfit(mrp, cost) : null;
                                const dirty = isRowDirty(p);
                                const label = formatProductVariationLabel(mainProduct, p);

                                return (
                                    <tr key={p.id} data-testid={`pricing-row-${p.id}`}>
                                        <td className="fw-semibold">{label}</td>
                                        <td className="text-muted small text-nowrap">{p.code}</td>
                                        {showCost && (
                                            <td>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    aria-label={`Cost price for ${label}`}
                                                    className="form-control form-control-sm text-end"
                                                    value={d.product_cost ?? ""}
                                                    onChange={(e) =>
                                                        handleFieldChange(
                                                            p.id,
                                                            "product_cost",
                                                            e.target.value
                                                        )
                                                    }
                                                />
                                            </td>
                                        )}
                                        <td>
                                            <input
                                                type="number"
                                                min="0"
                                                step="any"
                                                aria-label={`MRP price for ${label}`}
                                                className="form-control form-control-sm text-end"
                                                value={d.product_price ?? ""}
                                                onChange={(e) =>
                                                    handleFieldChange(
                                                        p.id,
                                                        "product_price",
                                                        e.target.value
                                                    )
                                                }
                                            />
                                        </td>
                                        <td>
                                            <input
                                                type="number"
                                                min="0"
                                                step="any"
                                                aria-label={`Showroom price for ${label}`}
                                                className="form-control form-control-sm text-end"
                                                value={d.showroom_price ?? ""}
                                                onChange={(e) =>
                                                    handleFieldChange(
                                                        p.id,
                                                        "showroom_price",
                                                        e.target.value
                                                    )
                                                }
                                            />
                                        </td>
                                        <td>
                                            <input
                                                type="number"
                                                min="0"
                                                step="any"
                                                aria-label={`Wholesale price for ${label}`}
                                                className="form-control form-control-sm text-end"
                                                value={d.wholesale_price ?? ""}
                                                onChange={(e) =>
                                                    handleFieldChange(
                                                        p.id,
                                                        "wholesale_price",
                                                        e.target.value
                                                    )
                                                }
                                            />
                                        </td>
                                        {showCost && (
                                            <td className="text-end text-nowrap">
                                                {mrpProfit ? (
                                                    <span
                                                        className={
                                                            mrpProfit.profit >= 0
                                                                ? "text-success fw-semibold"
                                                                : "text-danger fw-semibold"
                                                        }
                                                    >
                                                        {currencySymbol}{" "}
                                                        {mrpProfit.profit.toFixed(2)} (
                                                        {mrpProfit.margin.toFixed(1)}%)
                                                    </span>
                                                ) : (
                                                    <span className="text-muted">—</span>
                                                )}
                                            </td>
                                        )}
                                        <td className="text-end">
                                            <button
                                                type="button"
                                                className="btn btn-sm btn-outline-primary"
                                                disabled={
                                                    !dirty ||
                                                    hasInvalidRow ||
                                                    savingId === p.id ||
                                                    savingAll
                                                }
                                                onClick={() => saveSingleRow(p)}
                                            >
                                                {savingId === p.id ? "Saving..." : "Save"}
                                            </button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {childProducts.length > 1 && (
                    <div className="d-flex justify-content-end">
                        <button
                            type="button"
                            className="btn btn-primary"
                            style={{
                                backgroundColor: "#f97316",
                                borderColor: "#f97316",
                            }}
                            disabled={dirtyRows.length === 0 || hasInvalidRow || savingAll}
                            onClick={saveAllDirty}
                        >
                            {savingAll
                                ? "Saving All Prices..."
                                : `Save All Pricing Changes (${dirtyRows.length})`}
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
};

export default ProductPricingManager;
