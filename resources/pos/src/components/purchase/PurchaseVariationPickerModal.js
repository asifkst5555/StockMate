import React, { useEffect, useState } from "react";
import { Modal, Button, Table, Badge } from "react-bootstrap-v5";
import productImage from "../../assets/images/brand_logo.png";
import {
    currencySymbolHandling,
    getFormattedMessage,
} from "../../shared/sharedMethod";
import { formatProductVariationLabel } from "../product/productWarehouseStockHelpers";
import { fetchPurchaseMainProductVariations } from "../../store/action/purchaseCatalogAction";

const resolveImageSrc = (entity, fallback) => {
    const thumb = entity?.images?.thumbUrl || entity?.attributes?.images?.thumbUrl;
    if (thumb) return thumb;
    const urls =
        entity?.images?.imageUrls || entity?.attributes?.images?.imageUrls;
    if (Array.isArray(urls) && urls.length > 0 && urls[0]) {
        return urls[0];
    }
    return fallback;
};

const PurchaseVariationPickerModal = ({
    show,
    onHide,
    mainProduct,
    warehouseId,
    warehouseName,
    updateProducts = [],
    onSelectVariation,
    allConfigData,
    currencySymbol,
}) => {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [detailProduct, setDetailProduct] = useState(null);
    const [quantities, setQuantities] = useState({});

    const loadVariations = async (cancelledRef) => {
        if (!mainProduct?.id) {
            return;
        }
        setLoading(true);
        setError(null);
        try {
            const loaded = await fetchPurchaseMainProductVariations(
                mainProduct.id,
                warehouseId
            );
            if (!cancelledRef.current) {
                setDetailProduct(loaded || mainProduct);
            }
        } catch (err) {
            if (!cancelledRef.current) {
                setError(
                    err?.response?.data?.message ||
                        "Failed to load product variations."
                );
            }
        } finally {
            if (!cancelledRef.current) {
                setLoading(false);
            }
        }
    };

    useEffect(() => {
        if (!show || !mainProduct?.id) {
            return undefined;
        }
        const cancelledRef = { current: false };
        setDetailProduct(mainProduct);
        setQuantities({});
        loadVariations(cancelledRef);
        return () => {
            cancelledRef.current = true;
        };
    }, [show, mainProduct?.id, warehouseId]);

    const activeMain = detailProduct || mainProduct;
    const parentName = activeMain?.attributes?.name || "Product Variations";
    const parentImg = resolveImageSrc(activeMain, productImage);
    const variations = Array.isArray(activeMain?.attributes?.products)
        ? activeMain.attributes.products
        : [];

    const findOrderQty = (childId) => {
        const match = updateProducts.find(
            (item) => Number(item.product_id || item.id) === Number(childId)
        );
        return match ? Number(match.quantity || 0) : 0;
    };

    const resolveWarehouseStock = (child) => {
        if (!warehouseId) {
            return null;
        }
        if (child?.stock && child.stock.quantity !== undefined && child.stock.quantity !== null) {
            return Number(child.stock.quantity ?? 0);
        }
        if (Array.isArray(child?.warehouse)) {
            const wh = child.warehouse.find(
                (w) => Number(w.warehouse_id) === Number(warehouseId)
            );
            return wh ? Number(wh.total_quantity ?? 0) : 0;
        }
        if (child?.in_stock !== undefined && child?.in_stock !== null) {
            return Number(child.in_stock ?? 0);
        }
        return 0;
    };

    const handleQtyChange = (childId, raw) => {
        const val = Math.max(1, Number(raw) || 1);
        setQuantities((prev) => ({ ...prev, [childId]: val }));
    };

    const handleAddClick = (child) => {
        const qty = Number(quantities[child.id] || 1);
        onSelectVariation(child, activeMain, qty);
    };

    const handleRetry = () => {
        const cancelledRef = { current: false };
        loadVariations(cancelledRef);
    };

    return (
        <Modal
            show={show}
            onHide={onHide}
            size="lg"
            centered
            aria-labelledby="purchase-variation-modal-title"
        >
            <Modal.Header closeButton>
                <Modal.Title
                    id="purchase-variation-modal-title"
                    className="d-flex align-items-center gap-2 fs-5"
                >
                    <span>{parentName}</span>
                    <Badge bg="warning" text="dark">
                        {variations.length} Variations
                    </Badge>
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 text-muted small">
                    <span>
                        {warehouseName
                            ? `Warehouse Stock Scope: ${warehouseName}`
                            : "Select a variation below to add to Purchase Order Items"}
                    </span>
                    {activeMain?.attributes?.code && (
                        <span>Parent Code: {activeMain.attributes.code}</span>
                    )}
                </div>

                {error && (
                    <div
                        className="alert alert-danger d-flex align-items-center justify-content-between"
                        role="alert"
                    >
                        <span>{error}</span>
                        <Button
                            size="sm"
                            variant="outline-danger"
                            onClick={handleRetry}
                        >
                            Retry
                        </Button>
                    </div>
                )}

                {loading && variations.length === 0 ? (
                    <div className="text-center py-4">
                        <div className="spinner-border text-warning" role="status">
                            <span className="visually-hidden">
                                {getFormattedMessage("loading.title") || "Loading..."}
                            </span>
                        </div>
                    </div>
                ) : variations.length === 0 ? (
                    <div className="text-center py-4 text-muted">
                        No active variations found for this product.
                    </div>
                ) : (
                    <div className="table-responsive">
                        <Table hover className="align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Variation</th>
                                    <th>SKU / Barcode</th>
                                    <th>Stock</th>
                                    <th>Purchase Cost</th>
                                    <th style={{ width: "90px" }}>Qty</th>
                                    <th className="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                {variations.map((child) => {
                                    const variationLabel =
                                        child?.variation_product
                                            ?.variation_type_name ||
                                        formatProductVariationLabel(
                                            parentName,
                                            child
                                        );
                                    const childImg = resolveImageSrc(
                                        child,
                                        parentImg
                                    );
                                    const stockQty = resolveWarehouseStock(child);
                                    const hasCost =
                                        child?.product_cost !== undefined &&
                                        child?.product_cost !== null &&
                                        child?.product_cost !== "" &&
                                        Number.isFinite(
                                            Number(child.product_cost)
                                        );
                                    const inOrderQty = findOrderQty(child.id);
                                    const inputQty = quantities[child.id] ?? 1;

                                    return (
                                        <tr
                                            key={child.id}
                                            data-testid={`variation-row-${child.id}`}
                                        >
                                            <td>
                                                <div className="d-flex align-items-center gap-2">
                                                    <div
                                                        style={{
                                                            width: "44px",
                                                            minWidth: "44px",
                                                            height: "44px",
                                                            aspectRatio: "1 / 1",
                                                            borderRadius: "8px",
                                                            border: "1px solid #e5e7eb",
                                                            backgroundColor: "#ffffff",
                                                            display: "flex",
                                                            alignItems: "center",
                                                            justifyContent: "center",
                                                            overflow: "hidden",
                                                            padding: "3px",
                                                        }}
                                                    >
                                                        <img
                                                            src={childImg}
                                                            alt={variationLabel}
                                                            style={{
                                                                width: "100%",
                                                                height: "100%",
                                                                objectFit: "contain",
                                                                objectPosition: "center",
                                                            }}
                                                            onError={(e) => {
                                                                e.currentTarget.onerror = null;
                                                                e.currentTarget.src =
                                                                    productImage;
                                                            }}
                                                        />
                                                    </div>
                                                    <div>
                                                        <div className="fw-semibold">
                                                            {variationLabel}
                                                        </div>
                                                        {inOrderQty > 0 && (
                                                            <Badge bg="success">
                                                                In Order: {inOrderQty}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div className="fw-medium">
                                                    {child.code}
                                                </div>
                                                {child.product_code &&
                                                    child.product_code !==
                                                        child.code && (
                                                        <div className="text-muted small">
                                                            {child.product_code}
                                                        </div>
                                                    )}
                                            </td>
                                            <td>
                                                <span
                                                    className={`purchase-stock-pill ${
                                                        stockQty === null
                                                            ? "is-unselected"
                                                            : stockQty > 0
                                                            ? "is-positive"
                                                            : "is-out"
                                                    }`}
                                                >
                                                    {stockQty === null
                                                        ? "Select warehouse"
                                                        : `Stock: ${stockQty}`}
                                                </span>
                                            </td>
                                            <td className="fw-semibold">
                                                {hasCost ? (
                                                    currencySymbolHandling(
                                                        allConfigData,
                                                        currencySymbol,
                                                        child.product_cost
                                                    )
                                                ) : (
                                                    <span className="text-muted small">
                                                        Cost restricted
                                                    </span>
                                                )}
                                            </td>
                                            <td>
                                                <input
                                                    type="number"
                                                    min="1"
                                                    className="form-control form-control-sm"
                                                    aria-label={`Quantity for ${variationLabel}`}
                                                    value={inputQty}
                                                    onChange={(e) =>
                                                        handleQtyChange(
                                                            child.id,
                                                            e.target.value
                                                        )
                                                    }
                                                />
                                            </td>
                                            <td className="text-end">
                                                <button
                                                    type="button"
                                                    className="btn btn-sm text-white"
                                                    style={{
                                                        backgroundColor:
                                                            "var(--sm-orange-primary, #f97316)",
                                                    }}
                                                    onClick={() =>
                                                        handleAddClick(child)
                                                    }
                                                    data-testid={`select-variation-btn-${child.id}`}
                                                >
                                                    {inOrderQty > 0
                                                        ? `+ Add (${inOrderQty})`
                                                        : "+ Add"}
                                                </button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </Table>
                    </div>
                )}
            </Modal.Body>
            <Modal.Footer>
                <Button variant="secondary" onClick={onHide}>
                    {getFormattedMessage("globally.cancel-btn") || "Close"}
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default PurchaseVariationPickerModal;
