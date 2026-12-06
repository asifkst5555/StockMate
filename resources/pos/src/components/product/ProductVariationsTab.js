import React, { useMemo, useState } from "react";
import { useDispatch } from "react-redux";
import apiConfig from "../../config/apiConfig";
import { toastType } from "../../constants";
import { addToast } from "../../store/action/toastAction";
import { canViewProductCost } from "./productPriceHelpers";
import { formatPackSizeLabel, formatProductVariationLabel } from "./productWarehouseStockHelpers";
import { useProductTranslator } from "./productI18n";
import VariationEditorModal from "./VariationEditorModal";
import ConversionPreviewModal from "./ConversionPreviewModal";
import BulkVariationsModal from "./BulkVariationsModal";
import { useInteraction } from "../../shared/interaction/InteractionProvider";
import ThemedSelect from "../../shared/select/ThemedSelect";

const ProductVariationsTab = ({
    mainProduct,
    config,
    currencySymbol = "",
    onJumpToTab,
    onVariationsUpdated,
}) => {
    const dispatch = useDispatch();
    const { confirmAction } = useInteraction();
    const t = useProductTranslator();
    const showCost = canViewProductCost(config);
    const productType = Number(mainProduct?.attributes?.product_type || 1);
    const childProducts = useMemo(
        () =>
            Array.isArray(mainProduct?.attributes?.products)
                ? mainProduct.attributes.products
                : [],
        [mainProduct]
    );

    const [searchTerm, setSearchTerm] = useState("");
    const [statusFilter, setStatusFilter] = useState("all"); // all | active | archived
    const [page, setPage] = useState(1);
    const [pageSize, setPageSize] = useState(10);
    const [selectedIds, setSelectedIds] = useState([]);
    const [modalOpen, setModalOpen] = useState(false);
    const [convertModalOpen, setConvertModalOpen] = useState(false);
    const [bulkModalOpen, setBulkModalOpen] = useState(false);
    const [editingVariation, setEditingVariation] = useState(null);
    const [busyId, setBusyId] = useState(null);
    const [bulkBusy, setBulkBusy] = useState(false);

    const activeCount = useMemo(
        () => childProducts.filter((p) => p.is_active !== false).length,
        [childProducts]
    );
    const archivedCount = childProducts.length - activeCount;

    const filtered = useMemo(() => {
        const q = searchTerm.trim().toLowerCase();
        return childProducts.filter((p) => {
            const isAct = p.is_active !== false;
            if (statusFilter === "active" && !isAct) return false;
            if (statusFilter === "archived" && isAct) return false;
            if (!q) return true;
            const label = formatProductVariationLabel(mainProduct, p).toLowerCase();
            const code = String(p.code || "").toLowerCase();
            const pcode = String(p.product_code || "").toLowerCase();
            return label.includes(q) || code.includes(q) || pcode.includes(q);
        });
    }, [childProducts, mainProduct, searchTerm, statusFilter]);

    const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
    const currentPage = Math.min(page, totalPages);
    const paginated = useMemo(() => {
        const start = (currentPage - 1) * pageSize;
        return filtered.slice(start, start + pageSize);
    }, [filtered, currentPage, pageSize]);

    const fmt = (v) =>
        v !== null && v !== undefined && v !== ""
            ? `${currencySymbol} ${Number(v).toFixed(2)}`.trim()
            : "—";

    const toggleSelectAllPage = () => {
        const pageIds = paginated.map((p) => p.id);
        const allSelected = pageIds.every((id) => selectedIds.includes(id));
        if (allSelected) {
            setSelectedIds((prev) => prev.filter((id) => !pageIds.includes(id)));
        } else {
            setSelectedIds((prev) => Array.from(new Set([...prev, ...pageIds])));
        }
    };

    const toggleSelectRow = (id) => {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
        );
    };

    const handleToggleArchive = async (p) => {
        const nextActive = p.is_active === false;
        const label = formatProductVariationLabel(mainProduct, p);

        const performToggle = async () => {
            setBusyId(p.id);
            try {
                await apiConfig.patch(`products/${p.id}/archive`, { is_active: nextActive });
                dispatch(
                    addToast({
                        text: nextActive
                            ? `"${label}" restored to Active.`
                            : `"${label}" archived.`,
                    })
                );
                onVariationsUpdated?.();
            } catch (err) {
                const msg = err?.response?.data?.message || "Failed to update status.";
                dispatch(addToast({ text: msg, type: toastType.ERROR }));
                throw new Error(msg);
            } finally {
                setBusyId(null);
            }
        };

        if (!nextActive) {
            await confirmAction({
                title: "Archive Variation?",
                message: `Archive "${label}"? It will be hidden from POS while preserving all history.`,
                variant: "warning",
                confirmText: "Yes, Archive",
                cancelText: "Cancel",
                onConfirm: performToggle,
            });
            return;
        }

        await performToggle().catch(() => {});
    };

    const handleDeleteVariation = async (p) => {
        const label = formatProductVariationLabel(mainProduct, p);
        await confirmAction({
            title: "Delete Variation?",
            message: `Permanently delete unused variation "${label}"? This cannot be undone.`,
            variant: "danger",
            confirmText: "Yes, Delete Variation",
            cancelText: "Cancel",
            onConfirm: async () => {
                setBusyId(p.id);
                try {
                    await apiConfig.delete(`products/${p.id}`);
                    dispatch(addToast({ text: `Variation "${label}" deleted.` }));
                    onVariationsUpdated?.();
                } catch (err) {
                    const msg =
                        err?.response?.data?.message ||
                        "Cannot delete variation with stock or transaction history. Use Archive instead.";
                    dispatch(addToast({ text: msg, type: toastType.ERROR }));
                    throw new Error(msg);
                } finally {
                    setBusyId(null);
                }
            },
        });
    };

    const handleBulkStatus = async (nextActive) => {
        if (selectedIds.length === 0) return;
        setBulkBusy(true);
        try {
            await apiConfig.post("products/bulk-variation-status", {
                product_ids: selectedIds,
                is_active: nextActive,
            });
            dispatch(
                addToast({
                    text: `Updated ${selectedIds.length} variation(s).`,
                })
            );
            setSelectedIds([]);
            onVariationsUpdated?.();
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || "Bulk update failed.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setBulkBusy(false);
        }
    };

    if (productType !== 2) {
        return (
            <div className="card border-0 shadow-sm" data-testid="single-product-variations-notice">
                <div className="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <h5 className="mb-1 fw-bold text-gray-800">{t("product.variations.title", "Product Variations")} (0)</h5>
                        <p className="mb-0 text-muted small">
                            {t("product.variations.single.subtitle", "Single Product — ready to evolve into a Variable Product without losing stock or history.")}
                        </p>
                    </div>
                    <button
                        type="button"
                        className="btn btn-sm text-white fw-semibold"
                        style={{ backgroundColor: "#f97316", borderColor: "#f97316" }}
                        onClick={() => setConvertModalOpen(true)}
                        data-testid="add-first-variation-btn"
                    >
                        {t("product.variations.add-first.btn", "+ Add First Variation")}
                    </button>
                </div>
                <div className="card-body p-4 text-muted">
                    <p className="mb-3">
                        {t("product.variations.single.empty", "This product currently has no variations. You can add sizes, weights, colors or custom options whenever your business needs them.")}
                    </p>
                    <p className="mb-0 small">
                        You can also manage its current pricing in{" "}
                        <button
                            type="button"
                            className="btn btn-link p-0 align-baseline"
                            onClick={() => onJumpToTab?.("pricing")}
                        >
                            Pricing Management
                        </button>{" "}
                        or warehouse stock in{" "}
                        <button
                            type="button"
                            className="btn btn-link p-0 align-baseline"
                            onClick={() => onJumpToTab?.("warehouse")}
                        >
                            Warehouse Inventory
                        </button>
                        .
                    </p>
                </div>

                <ConversionPreviewModal
                    show={convertModalOpen}
                    handleClose={() => setConvertModalOpen(false)}
                    mainProduct={mainProduct}
                    config={config}
                    currencySymbol={currencySymbol}
                    onConverted={() => onVariationsUpdated?.()}
                />
            </div>
        );
    }

    return (
        <div className="card border-0 shadow-sm" data-testid="product-variations-tab">
            <div className="card-header bg-white border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h5 className="mb-0 fw-bold text-gray-800">
                            {t("product.variations.title", "Product Variations")} ({childProducts.length})
                        </h5>
                        <span className="badge bg-light-success text-success">
                            {t("product.variations.filter.active", "Active")}: {activeCount}
                        </span>
                        {archivedCount > 0 && (
                            <span className="badge bg-light text-muted">
                                {t("product.variations.filter.archived", "Archived")}: {archivedCount}
                            </span>
                        )}
                    </div>
                    <p className="mb-0 text-muted small">
                        {t("product.variations.subtitle", "Manage each variation independently without deleting or recreating the product.")}
                    </p>
                </div>
                <div className="d-flex flex-wrap gap-2">
                    <button
                        type="button"
                        className="btn btn-sm btn-outline-secondary fw-semibold"
                        onClick={() => setBulkModalOpen(true)}
                        data-testid="bulk-add-variations-btn"
                    >
                        {t("product.variations.bulk-add.btn", "Bulk Add")}
                    </button>
                    <button
                        type="button"
                        className="btn btn-sm text-white fw-semibold"
                        style={{ backgroundColor: "#f97316", borderColor: "#f97316" }}
                        onClick={() => {
                            setEditingVariation(null);
                            setModalOpen(true);
                        }}
                    >
                        {t("product.variations.add-new.btn", "+ Add New Variation")}
                    </button>
                </div>
            </div>

            <div className="card-body">
                <div className="row g-2 mb-3 align-items-center">
                    <div className="col-md-5">
                        <input
                            type="search"
                            className="form-control form-control-sm"
                            placeholder={t("product.variations.search.placeholder", "Search variation name, SKU, or barcode...")}
                            value={searchTerm}
                            onChange={(e) => {
                                setSearchTerm(e.target.value);
                                setPage(1);
                            }}
                        />
                    </div>
                    <div className="col-md-3">
                        <ThemedSelect
                            size="sm"
                            ariaLabel="Filter variations by status"
                            value={statusFilter}
                            options={[
                                {
                                    value: "all",
                                    label: `${t("product.variations.filter.all", "All Statuses")} (${childProducts.length})`,
                                },
                                {
                                    value: "active",
                                    label: `${t("product.variations.filter.active", "Active Only")} (${activeCount})`,
                                },
                                {
                                    value: "archived",
                                    label: `${t("product.variations.filter.archived", "Archived Only")} (${archivedCount})`,
                                },
                            ]}
                            isSearchable={false}
                            isClearable={false}
                            onChange={(val) => {
                                setStatusFilter(val || "all");
                                setPage(1);
                            }}
                        />
                    </div>
                    <div className="col-md-4 d-flex justify-content-md-end gap-2">
                        {selectedIds.length > 0 && (
                            <>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-outline-success"
                                    disabled={bulkBusy}
                                    onClick={() => handleBulkStatus(true)}
                                >
                                    Activate ({selectedIds.length})
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-outline-warning"
                                    disabled={bulkBusy}
                                    onClick={() => handleBulkStatus(false)}
                                >
                                    Archive ({selectedIds.length})
                                </button>
                            </>
                        )}
                    </div>
                </div>

                <div className="table-responsive">
                    <table className="table table-sm table-bordered align-middle mb-3" style={{ fontSize: "0.875rem" }}>
                        <thead className="table-light">
                            <tr>
                                <th style={{ width: "36px" }}>
                                    <input
                                        type="checkbox"
                                        aria-label="Select all variations on page"
                                        checked={
                                            paginated.length > 0 &&
                                            paginated.every((p) => selectedIds.includes(p.id))
                                        }
                                        onChange={toggleSelectAllPage}
                                    />
                                </th>
                                <th>{t("product.variations.col.name", "Product Name & Variation")}</th>
                                <th>{t("product.variations.col.sku", "SKU / Barcode")}</th>
                                <th>{t("product.variations.col.pack-size", "Pack Size")}</th>
                                {showCost && <th className="text-end">{t("product.variations.col.cost", "Cost")}</th>}
                                <th className="text-end">{t("product.variations.col.mrp", "MRP")}</th>
                                <th className="text-end">{t("product.variations.col.showroom", "Showroom")}</th>
                                <th className="text-end">{t("product.variations.col.wholesale", "Wholesale")}</th>
                                <th className="text-end">{t("product.variations.col.stock", "Stock")}</th>
                                <th>{t("product.variations.col.status", "Status")}</th>
                                <th className="text-end">{t("product.variations.col.actions", "Actions")}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {paginated.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={showCost ? 11 : 10}
                                        className="text-center text-muted py-4"
                                    >
                                        {t("product.variations.empty.filtered", "No variations match your filter.")}
                                    </td>
                                </tr>
                            ) : (
                                paginated.map((p) => {
                                    const isAct = p.is_active !== false;
                                    const stockQty = Number(p.in_stock ?? 0);
                                    const label = formatProductVariationLabel(mainProduct, p);
                                    return (
                                        <tr
                                            key={p.id}
                                            className={!isAct ? "table-light text-muted" : ""}
                                            data-testid={`variation-row-${p.id}`}
                                        >
                                            <td>
                                                <input
                                                    type="checkbox"
                                                    aria-label={`Select ${label}`}
                                                    checked={selectedIds.includes(p.id)}
                                                    onChange={() => toggleSelectRow(p.id)}
                                                />
                                            </td>
                                            <td className="fw-semibold">{label}</td>
                                            <td className="small text-nowrap">
                                                <div>{p.code}</div>
                                                {p.product_code && p.product_code !== p.code && (
                                                    <div className="text-muted">{p.product_code}</div>
                                                )}
                                            </td>
                                            <td className="small text-nowrap">
                                                {formatPackSizeLabel(p.pack_size, p.pack_size_unit) || "—"}
                                            </td>
                                            {showCost && <td className="text-end">{fmt(p.product_cost)}</td>}
                                            <td className="text-end">{fmt(p.product_price)}</td>
                                            <td className="text-end">{fmt(p.showroom_price)}</td>
                                            <td className="text-end">{fmt(p.wholesale_price)}</td>
                                            <td className="text-end fw-semibold">{stockQty}</td>
                                            <td>
                                                <span
                                                    className={`badge ${
                                                        isAct
                                                            ? "bg-light-success text-success"
                                                            : "bg-secondary text-white"
                                                    }`}
                                                >
                                                    {isAct
                                                        ? t("product.variations.filter.active", "Active")
                                                        : t("product.variations.filter.archived", "Archived")}
                                                </span>
                                            </td>
                                            <td className="text-end">
                                                <div className="d-flex flex-wrap justify-content-end gap-1">
                                                    <button
                                                        type="button"
                                                        className="btn btn-xs btn-outline-primary px-2 py-1"
                                                        onClick={() => {
                                                            setEditingVariation(p);
                                                            setModalOpen(true);
                                                        }}
                                                    >
                                                        {t("product.variations.action.edit", "Edit")}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="btn btn-xs btn-outline-warning px-2 py-1"
                                                        disabled={busyId === p.id}
                                                        onClick={() => handleToggleArchive(p)}
                                                    >
                                                        {isAct
                                                            ? t("product.variations.action.archive", "Archive")
                                                            : t("product.variations.action.restore", "Restore")}
                                                    </button>
                                                    {stockQty <= 0 && childProducts.length > 1 && (
                                                        <button
                                                            type="button"
                                                            className="btn btn-xs btn-outline-danger px-2 py-1"
                                                            disabled={busyId === p.id}
                                                            onClick={() => handleDeleteVariation(p)}
                                                        >
                                                            {t("product.variations.action.delete", "Delete")}
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {filtered.length > 10 && (
                    <div className="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div className="d-flex align-items-center gap-2 small text-muted">
                            <span>Rows per page:</span>
                            <select
                                className="form-select form-select-sm"
                                style={{ width: "80px" }}
                                value={pageSize}
                                onChange={(e) => {
                                    setPageSize(Number(e.target.value));
                                    setPage(1);
                                }}
                            >
                                <option value={10}>10</option>
                                <option value={25}>25</option>
                                <option value={50}>50</option>
                            </select>
                            <span>
                                Page {currentPage} of {totalPages}
                            </span>
                        </div>
                        <div className="btn-group btn-group-sm">
                            <button
                                type="button"
                                className="btn btn-outline-secondary"
                                disabled={currentPage <= 1}
                                onClick={() => setPage((p) => Math.max(1, p - 1))}
                            >
                                Previous
                            </button>
                            <button
                                type="button"
                                className="btn btn-outline-secondary"
                                disabled={currentPage >= totalPages}
                                onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                            >
                                Next
                            </button>
                        </div>
                    </div>
                )}
            </div>

            <VariationEditorModal
                show={modalOpen}
                handleClose={() => setModalOpen(false)}
                mainProduct={mainProduct}
                variation={editingVariation}
                config={config}
                onSaved={() => onVariationsUpdated?.()}
            />
            <BulkVariationsModal
                show={bulkModalOpen}
                handleClose={() => setBulkModalOpen(false)}
                mainProduct={mainProduct}
                config={config}
                onSaved={() => onVariationsUpdated?.()}
            />
        </div>
    );
};

export default ProductVariationsTab;
