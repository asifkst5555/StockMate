import React, { useCallback, useEffect, useMemo, useState } from "react";
import { Modal, Spinner } from "react-bootstrap";
import { useDispatch, useSelector } from "react-redux";
import { Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faArrowDown,
    faArrowUp,
    faBoxes,
    faCashRegister,
    faGripVertical,
    faLayerGroup,
    faRotateLeft,
    faSave,
    faSort,
    faStore,
} from "@fortawesome/free-solid-svg-icons";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import HeaderTitle from "../header/HeaderTitle";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import ThemedSelect from "../../shared/select/ThemedSelect";
import apiConfig from "../../config/apiConfig";
import { addToast } from "../../store/action/toastAction";
import { toastType } from "../../constants";
import "./PosDisplayOrder.css";

const moveListItem = (items, fromIndex, toIndex) => {
    if (
        !Array.isArray(items) ||
        fromIndex < 0 ||
        toIndex < 0 ||
        fromIndex >= items.length ||
        toIndex >= items.length ||
        fromIndex === toIndex
    ) {
        return items;
    }
    const next = [...items];
    const [moved] = next.splice(fromIndex, 1);
    next.splice(toIndex, 0, moved);
    return next;
};

const areIdSequencesEqual = (a, b) => {
    if (!Array.isArray(a) || !Array.isArray(b) || a.length !== b.length) {
        return false;
    }
    return a.every((item, idx) => Number(item?.id) === Number(b[idx]?.id));
};

const PosDisplayOrder = () => {
    const dispatch = useDispatch();
    const { frontSetting } = useSelector((state) => state);
    const currencySymbol = frontSetting?.value?.currency_symbol || "";

    const [stores, setStores] = useState([]);
    const [selectedStoreId, setSelectedStoreId] = useState("");
    const [activeStoreName, setActiveStoreName] = useState("");

    // Categories state
    const [categories, setCategories] = useState([]);
    const [savedCategories, setSavedCategories] = useState([]);
    const [isLoadingCategories, setIsLoadingCategories] = useState(true);
    const [categoryError, setCategoryError] = useState("");
    const [isSavingCategories, setIsSavingCategories] = useState(false);

    // Products state
    const [selectedCategoryId, setSelectedCategoryId] = useState("");
    const [products, setProducts] = useState([]);
    const [savedProducts, setSavedProducts] = useState([]);
    const [inactivePreservedCount, setInactivePreservedCount] = useState(0);
    const [isLoadingProducts, setIsLoadingProducts] = useState(false);
    const [productError, setProductError] = useState("");
    const [isSavingProducts, setIsSavingProducts] = useState(false);

    // Drag states
    const [draggedCategoryIdx, setDraggedCategoryIdx] = useState(null);
    const [dragOverCategoryIdx, setDragOverCategoryIdx] = useState(null);
    const [draggedProductIdx, setDraggedProductIdx] = useState(null);
    const [dragOverProductIdx, setDragOverProductIdx] = useState(null);

    // Modals (reset confirmation & unsaved navigation guard)
    const [resetModalTarget, setResetModalTarget] = useState(null); // 'categories' | 'products' | null
    const [pendingAction, setPendingAction] = useState(null); // { type: 'store' | 'category', value: string } | null

    const categoriesDirty = useMemo(
        () => !areIdSequencesEqual(categories, savedCategories),
        [categories, savedCategories]
    );

    const productsDirty = useMemo(
        () => !areIdSequencesEqual(products, savedProducts),
        [products, savedProducts]
    );

    const loadProductsForCategory = useCallback(async (storeIdValue, categoryIdValue) => {
        if (!categoryIdValue) {
            setProducts([]);
            setSavedProducts([]);
            setInactivePreservedCount(0);
            setProductError("");
            return;
        }
        setIsLoadingProducts(true);
        setProductError("");
        try {
            const params = new URLSearchParams();
            if (storeIdValue) {
                params.set("store_id", String(storeIdValue));
            }
            params.set("category_id", String(categoryIdValue));
            const res = await apiConfig.get(`pos-display-order/products?${params.toString()}`);
            const data = res?.data?.data || {};
            const list = Array.isArray(data.products) ? data.products : [];
            setProducts(list);
            setSavedProducts(list);
            setInactivePreservedCount(Number(data.inactive_preserved_count || 0));
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to load products for selected category.";
            setProductError(msg);
            setProducts([]);
            setSavedProducts([]);
        } finally {
            setIsLoadingProducts(false);
        }
    }, []);

    const loadStoreCategories = useCallback(
        async (storeIdValue = "") => {
            setIsLoadingCategories(true);
            setCategoryError("");
            try {
                const query = storeIdValue ? `?store_id=${encodeURIComponent(storeIdValue)}` : "";
                const res = await apiConfig.get(`pos-display-order/categories${query}`);
                const data = res?.data?.data || {};
                const resolvedStore = data.store || {};
                const nextStoreId = resolvedStore.id ? String(resolvedStore.id) : String(storeIdValue || "");
                const list = Array.isArray(data.categories) ? data.categories : [];

                setStores(Array.isArray(data.stores) ? data.stores : []);
                setSelectedStoreId(nextStoreId);
                setActiveStoreName(resolvedStore.name || "");
                setCategories(list);
                setSavedCategories(list);

                if (list.length > 0) {
                    const firstCatId = String(list[0].id);
                    setSelectedCategoryId(firstCatId);
                    await loadProductsForCategory(nextStoreId, firstCatId);
                } else {
                    setSelectedCategoryId("");
                    setProducts([]);
                    setSavedProducts([]);
                    setInactivePreservedCount(0);
                }
            } catch (err) {
                const msg = err?.response?.data?.message || "Failed to load POS category display order.";
                setCategoryError(msg);
                setCategories([]);
                setSavedCategories([]);
            } finally {
                setIsLoadingCategories(false);
            }
        },
        [loadProductsForCategory]
    );

    useEffect(() => {
        loadStoreCategories("");
    }, [loadStoreCategories]);

    useEffect(() => {
        if (!categoriesDirty && !productsDirty) {
            return undefined;
        }
        const handleBeforeUnload = (e) => {
            e.preventDefault();
            e.returnValue = "";
        };
        window.addEventListener("beforeunload", handleBeforeUnload);
        return () => window.removeEventListener("beforeunload", handleBeforeUnload);
    }, [categoriesDirty, productsDirty]);

    const handleRequestStoreChange = (nextStoreId) => {
        if (!nextStoreId || String(nextStoreId) === String(selectedStoreId)) {
            return;
        }
        if (categoriesDirty || productsDirty) {
            setPendingAction({ type: "store", value: String(nextStoreId) });
            return;
        }
        loadStoreCategories(String(nextStoreId));
    };

    const handleRequestCategoryChange = (nextCatId) => {
        if (!nextCatId || String(nextCatId) === String(selectedCategoryId)) {
            return;
        }
        if (productsDirty) {
            setPendingAction({ type: "category", value: String(nextCatId) });
            return;
        }
        setSelectedCategoryId(String(nextCatId));
        loadProductsForCategory(selectedStoreId, String(nextCatId));
    };

    const handleConfirmDiscardChanges = () => {
        if (!pendingAction) {
            return;
        }
        const target = pendingAction;
        setPendingAction(null);
        if (target.type === "store") {
            loadStoreCategories(target.value);
        } else if (target.type === "category") {
            setSelectedCategoryId(target.value);
            loadProductsForCategory(selectedStoreId, target.value);
        }
    };

    // Category reordering handlers
    const handleMoveCategory = (index, delta) => {
        setCategories((prev) => moveListItem(prev, index, index + delta));
    };

    const handleSaveCategoryOrder = async () => {
        if (!categoriesDirty || isSavingCategories || categories.length === 0) {
            return;
        }
        setIsSavingCategories(true);
        setCategoryError("");
        try {
            const payload = {
                store_id: selectedStoreId ? Number(selectedStoreId) : null,
                category_ids: categories.map((c) => Number(c.id)),
            };
            const res = await apiConfig.post("pos-display-order/categories/reorder", payload);
            const updated = Array.isArray(res?.data?.data?.categories)
                ? res.data.data.categories
                : categories;
            setCategories(updated);
            setSavedCategories(updated);
            dispatch(
                addToast({
                    text: res?.data?.message || "POS category order saved successfully.",
                    type: toastType.SUCCESS,
                })
            );
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to save category order.";
            setCategoryError(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setIsSavingCategories(false);
        }
    };

    // Product reordering handlers
    const handleMoveProduct = (index, delta) => {
        setProducts((prev) => moveListItem(prev, index, index + delta));
    };

    const handleSaveProductOrder = async () => {
        if (!productsDirty || isSavingProducts || !selectedCategoryId || products.length === 0) {
            return;
        }
        setIsSavingProducts(true);
        setProductError("");
        try {
            const payload = {
                store_id: selectedStoreId ? Number(selectedStoreId) : null,
                category_id: Number(selectedCategoryId),
                product_ids: products.map((p) => Number(p.id)),
            };
            const res = await apiConfig.post("pos-display-order/products/reorder", payload);
            const updated = Array.isArray(res?.data?.data?.products)
                ? res.data.data.products
                : products;
            setProducts(updated);
            setSavedProducts(updated);
            setInactivePreservedCount(Number(res?.data?.data?.inactive_preserved_count || 0));
            dispatch(
                addToast({
                    text: res?.data?.message || "POS product order saved successfully.",
                    type: toastType.SUCCESS,
                })
            );
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to save product order.";
            setProductError(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setIsSavingProducts(false);
        }
    };

    const handleConfirmReset = async () => {
        const target = resetModalTarget;
        setResetModalTarget(null);
        if (target === "categories") {
            setIsSavingCategories(true);
            setCategoryError("");
            try {
                const res = await apiConfig.post("pos-display-order/categories/reset", {
                    store_id: selectedStoreId ? Number(selectedStoreId) : null,
                });
                const updated = Array.isArray(res?.data?.data?.categories)
                    ? res.data.data.categories
                    : [];
                setCategories(updated);
                setSavedCategories(updated);
                dispatch(
                    addToast({
                        text: res?.data?.message || "POS category order reset to default.",
                        type: toastType.SUCCESS,
                    })
                );
            } catch (err) {
                const msg = err?.response?.data?.message || "Failed to reset category order.";
                setCategoryError(msg);
                dispatch(addToast({ text: msg, type: toastType.ERROR }));
            } finally {
                setIsSavingCategories(false);
            }
        } else if (target === "products" && selectedCategoryId) {
            setIsSavingProducts(true);
            setProductError("");
            try {
                const res = await apiConfig.post("pos-display-order/products/reset", {
                    store_id: selectedStoreId ? Number(selectedStoreId) : null,
                    category_id: Number(selectedCategoryId),
                });
                const updated = Array.isArray(res?.data?.data?.products)
                    ? res.data.data.products
                    : [];
                setProducts(updated);
                setSavedProducts(updated);
                setInactivePreservedCount(Number(res?.data?.data?.inactive_preserved_count || 0));
                dispatch(
                    addToast({
                        text: res?.data?.message || "POS product order reset to default.",
                        type: toastType.SUCCESS,
                    })
                );
            } catch (err) {
                const msg = err?.response?.data?.message || "Failed to reset product order.";
                setProductError(msg);
                dispatch(addToast({ text: msg, type: toastType.ERROR }));
            } finally {
                setIsSavingProducts(false);
            }
        }
    };

    const storeOptions = useMemo(
        () =>
            stores.map((s) => ({
                value: String(s.id),
                label: s.name || `Store #${s.id}`,
            })),
        [stores]
    );

    const categorySelectOptions = useMemo(
        () =>
            categories.map((cat) => ({
                value: String(cat.id),
                label: `${cat.name} (${cat.products_count ?? 0})`,
            })),
        [categories]
    );

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="POS Display Order" />
            <HeaderTitle title="POS Display Order" />

            <div className="pos-display-order-page">
                {/* Page Header & Store Selector */}
                <div className="pos-display-order-header">
                    <div>
                        <h4 className="pos-display-order-header__title d-flex align-items-center gap-2">
                            <FontAwesomeIcon icon={faSort} className="text-warning" />
                            <span>Store POS Display Order</span>
                            {activeStoreName && (
                                <span className="badge bg-light-primary text-primary fs-8">
                                    {activeStoreName}
                                </span>
                            )}
                        </h4>
                        <p className="pos-display-order-header__subtitle">
                            Arrange category and product order shown on POS for this store. Switching stock warehouses does not alter display order.
                        </p>
                    </div>

                    <div className="pos-display-order-header__controls">
                        {storeOptions.length > 0 && (
                            <div className="pos-display-order-store-select">
                                <ThemedSelect
                                    size="sm"
                                    ariaLabel="Target store"
                                    value={selectedStoreId}
                                    options={storeOptions}
                                    onChange={handleRequestStoreChange}
                                    isDisabled={isLoadingCategories || isSavingCategories || isSavingProducts}
                                />
                            </div>
                        )}
                        <Link to="/user/pos" className="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2">
                            <FontAwesomeIcon icon={faCashRegister} />
                            <span>Open POS</span>
                        </Link>
                    </div>
                </div>

                {/* Two-Column Reorder Panels */}
                <div className="pos-display-order-grid">
                    {/* SECTION A: CATEGORIES ORDER */}
                    <section className="pos-display-order-panel" aria-labelledby="pos-order-categories-heading">
                        <div className="pos-display-order-panel__header">
                            <div>
                                <h5 id="pos-order-categories-heading" className="pos-display-order-panel__title">
                                    <FontAwesomeIcon icon={faLayerGroup} className="text-warning" />
                                    <span>Categories Order</span>
                                    {categoriesDirty && (
                                        <span className="badge bg-warning text-dark fs-8" data-testid="categories-unsaved-badge">
                                            Unsaved changes
                                        </span>
                                    )}
                                </h5>
                                <p className="pos-display-order-panel__desc">
                                    Drag rows or use Up/Down arrows to set how categories appear in the POS catalog sidebar.
                                </p>
                            </div>
                        </div>

                        <div className="pos-display-order-panel__body">
                            {categoryError && (
                                <div className="alert alert-danger py-2 px-3 small mb-0" role="alert">
                                    {categoryError}
                                </div>
                            )}

                            {isLoadingCategories ? (
                                <div className="text-center py-5" data-testid="categories-loading">
                                    <Spinner animation="border" variant="primary" size="sm" className="me-2" />
                                    <span className="text-muted small">Loading store categories...</span>
                                </div>
                            ) : categories.length === 0 ? (
                                <div className="text-center py-5 border rounded-3 bg-light" data-testid="categories-empty">
                                    <FontAwesomeIcon icon={faStore} className="fs-2 text-muted mb-2" />
                                    <div className="fw-semibold text-dark">No Categories Found</div>
                                    <p className="text-muted small mb-0">
                                        Create product categories first to arrange their POS order.
                                    </p>
                                </div>
                            ) : (
                                <div className="pos-display-order-list" data-testid="categories-sort-list">
                                    {categories.map((cat, idx) => (
                                        <div
                                            key={cat.id}
                                            data-testid={`pos-order-category-row-${cat.id}`}
                                            draggable={!isSavingCategories}
                                            onDragStart={() => setDraggedCategoryIdx(idx)}
                                            onDragOver={(e) => {
                                                e.preventDefault();
                                                if (dragOverCategoryIdx !== idx) {
                                                    setDragOverCategoryIdx(idx);
                                                }
                                            }}
                                            onDragLeave={() => {
                                                if (dragOverCategoryIdx === idx) {
                                                    setDragOverCategoryIdx(null);
                                                }
                                            }}
                                            onDrop={(e) => {
                                                e.preventDefault();
                                                if (draggedCategoryIdx !== null && draggedCategoryIdx !== idx) {
                                                    setCategories((prev) => moveListItem(prev, draggedCategoryIdx, idx));
                                                }
                                                setDraggedCategoryIdx(null);
                                                setDragOverCategoryIdx(null);
                                            }}
                                            onDragEnd={() => {
                                                setDraggedCategoryIdx(null);
                                                setDragOverCategoryIdx(null);
                                            }}
                                            className={`pos-order-row ${
                                                draggedCategoryIdx === idx ? "is-dragging" : ""
                                            } ${dragOverCategoryIdx === idx ? "is-drag-over" : ""}`}
                                        >
                                            <div className="pos-order-row__left">
                                                <span className="pos-order-drag-handle" aria-hidden="true">
                                                    <FontAwesomeIcon icon={faGripVertical} />
                                                </span>
                                                <span className="pos-order-rank">#{idx + 1}</span>
                                                <div className="pos-order-meta">
                                                    <div className="pos-order-meta__name">{cat.name}</div>
                                                    <div className="pos-order-meta__sub">
                                                        {cat.products_count ?? 0} active product(s) ·{" "}
                                                        {cat.has_custom_order ? "Custom order" : "Default order"}
                                                    </div>
                                                </div>
                                            </div>
                                            <div className="pos-order-row__actions">
                                                <button
                                                    type="button"
                                                    className="pos-order-move-btn"
                                                    aria-label={`Move ${cat.name} up`}
                                                    disabled={idx === 0 || isSavingCategories}
                                                    onClick={() => handleMoveCategory(idx, -1)}
                                                >
                                                    <FontAwesomeIcon icon={faArrowUp} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="pos-order-move-btn"
                                                    aria-label={`Move ${cat.name} down`}
                                                    disabled={idx === categories.length - 1 || isSavingCategories}
                                                    onClick={() => handleMoveCategory(idx, 1)}
                                                >
                                                    <FontAwesomeIcon icon={faArrowDown} />
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="pos-display-order-panel__footer">
                            <span className="text-muted small">
                                {categories.length} {categories.length === 1 ? "category" : "categories"}
                            </span>
                            <div className="pos-display-order-panel__footer-btns">
                                <button
                                    type="button"
                                    className="btn btn-light-secondary btn-sm d-inline-flex align-items-center gap-1"
                                    disabled={isLoadingCategories || isSavingCategories || categories.length === 0}
                                    onClick={() => setResetModalTarget("categories")}
                                >
                                    <FontAwesomeIcon icon={faRotateLeft} />
                                    <span>Reset Order</span>
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-primary btn-sm d-inline-flex align-items-center gap-1"
                                    disabled={!categoriesDirty || isSavingCategories || categories.length === 0}
                                    onClick={handleSaveCategoryOrder}
                                    data-testid="save-category-order-btn"
                                >
                                    <FontAwesomeIcon icon={faSave} />
                                    <span>{isSavingCategories ? "Saving..." : "Save Category Order"}</span>
                                </button>
                            </div>
                        </div>
                    </section>

                    {/* SECTION B: PRODUCTS ORDER PER CATEGORY */}
                    <section className="pos-display-order-panel" aria-labelledby="pos-order-products-heading">
                        <div className="pos-display-order-panel__header">
                            <div>
                                <h5 id="pos-order-products-heading" className="pos-display-order-panel__title">
                                    <FontAwesomeIcon icon={faBoxes} className="text-warning" />
                                    <span>Products Order</span>
                                    {productsDirty && (
                                        <span className="badge bg-warning text-dark fs-8" data-testid="products-unsaved-badge">
                                            Unsaved changes
                                        </span>
                                    )}
                                </h5>
                                <p className="pos-display-order-panel__desc">
                                    Select a category, then drag or move its active products into the desired POS order.
                                </p>
                            </div>
                        </div>

                        <div className="pos-display-order-panel__body">
                            <div>
                                <label className="form-label fw-semibold small mb-1">
                                    Select Category
                                </label>
                                <ThemedSelect
                                    size="sm"
                                    ariaLabel="Select category for product order"
                                    placeholder="Choose a category..."
                                    value={selectedCategoryId}
                                    options={categorySelectOptions}
                                    onChange={handleRequestCategoryChange}
                                    isDisabled={isLoadingCategories || categories.length === 0 || isSavingProducts}
                                />
                            </div>

                            {productError && (
                                <div className="alert alert-danger py-2 px-3 small mb-0" role="alert">
                                    {productError}
                                </div>
                            )}

                            {inactivePreservedCount > 0 && (
                                <div className="alert alert-info py-2 px-3 small mb-0" data-testid="inactive-preserved-notice">
                                    {inactivePreservedCount} archived/inactive product sort{" "}
                                    {inactivePreservedCount === 1 ? "entry is" : "entries are"} preserved automatically when saving.
                                </div>
                            )}

                            {isLoadingProducts ? (
                                <div className="text-center py-5" data-testid="products-loading">
                                    <Spinner animation="border" variant="primary" size="sm" className="me-2" />
                                    <span className="text-muted small">Loading category products...</span>
                                </div>
                            ) : !selectedCategoryId ? (
                                <div className="text-center py-5 border rounded-3 bg-light" data-testid="products-no-category">
                                    <div className="fw-semibold text-dark">No Category Selected</div>
                                    <p className="text-muted small mb-0">
                                        Select a category above to customize product display order.
                                    </p>
                                </div>
                            ) : products.length === 0 ? (
                                <div className="text-center py-5 border rounded-3 bg-light" data-testid="products-empty">
                                    <FontAwesomeIcon icon={faBoxes} className="fs-2 text-muted mb-2" />
                                    <div className="fw-semibold text-dark">No Active Products in Category</div>
                                    <p className="text-muted small mb-0">
                                        Assign active products to this category to customize their POS order.
                                    </p>
                                </div>
                            ) : (
                                <div className="pos-display-order-list" data-testid="products-sort-list">
                                    {products.map((prod, idx) => (
                                        <div
                                            key={prod.id}
                                            data-testid={`pos-order-product-row-${prod.id}`}
                                            draggable={!isSavingProducts}
                                            onDragStart={() => setDraggedProductIdx(idx)}
                                            onDragOver={(e) => {
                                                e.preventDefault();
                                                if (dragOverProductIdx !== idx) {
                                                    setDragOverProductIdx(idx);
                                                }
                                            }}
                                            onDragLeave={() => {
                                                if (dragOverProductIdx === idx) {
                                                    setDragOverProductIdx(null);
                                                }
                                            }}
                                            onDrop={(e) => {
                                                e.preventDefault();
                                                if (draggedProductIdx !== null && draggedProductIdx !== idx) {
                                                    setProducts((prev) => moveListItem(prev, draggedProductIdx, idx));
                                                }
                                                setDraggedProductIdx(null);
                                                setDragOverProductIdx(null);
                                            }}
                                            onDragEnd={() => {
                                                setDraggedProductIdx(null);
                                                setDragOverProductIdx(null);
                                            }}
                                            className={`pos-order-row ${
                                                draggedProductIdx === idx ? "is-dragging" : ""
                                            } ${dragOverProductIdx === idx ? "is-drag-over" : ""}`}
                                        >
                                            <div className="pos-order-row__left">
                                                <span className="pos-order-drag-handle" aria-hidden="true">
                                                    <FontAwesomeIcon icon={faGripVertical} />
                                                </span>
                                                <span className="pos-order-rank">#{idx + 1}</span>
                                                {prod.image ? (
                                                    <img
                                                        src={prod.image}
                                                        alt={prod.name}
                                                        className="pos-order-thumb"
                                                    />
                                                ) : (
                                                    <span className="pos-order-thumb-placeholder" aria-hidden="true">
                                                        <FontAwesomeIcon icon={faBoxes} />
                                                    </span>
                                                )}
                                                <div className="pos-order-meta">
                                                    <div className="pos-order-meta__name">
                                                        {prod.name}
                                                        {prod.variation_name ? ` (${prod.variation_name})` : ""}
                                                    </div>
                                                    <div className="pos-order-meta__sub">
                                                        {prod.code} · {currencySymbol}
                                                        {Number(prod.product_price || 0).toFixed(2)} ·{" "}
                                                        {prod.has_custom_order ? "Custom" : "Default"}
                                                    </div>
                                                </div>
                                            </div>
                                            <div className="pos-order-row__actions">
                                                <button
                                                    type="button"
                                                    className="pos-order-move-btn"
                                                    aria-label={`Move ${prod.name} up`}
                                                    disabled={idx === 0 || isSavingProducts}
                                                    onClick={() => handleMoveProduct(idx, -1)}
                                                >
                                                    <FontAwesomeIcon icon={faArrowUp} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="pos-order-move-btn"
                                                    aria-label={`Move ${prod.name} down`}
                                                    disabled={idx === products.length - 1 || isSavingProducts}
                                                    onClick={() => handleMoveProduct(idx, 1)}
                                                >
                                                    <FontAwesomeIcon icon={faArrowDown} />
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="pos-display-order-panel__footer">
                            <span className="text-muted small">
                                {products.length} active {products.length === 1 ? "product" : "products"}
                            </span>
                            <div className="pos-display-order-panel__footer-btns">
                                <button
                                    type="button"
                                    className="btn btn-light-secondary btn-sm d-inline-flex align-items-center gap-1"
                                    disabled={isLoadingProducts || isSavingProducts || !selectedCategoryId || products.length === 0}
                                    onClick={() => setResetModalTarget("products")}
                                >
                                    <FontAwesomeIcon icon={faRotateLeft} />
                                    <span>Reset Order</span>
                                </button>
                                <button
                                    type="button"
                                    className="btn btn-primary btn-sm d-inline-flex align-items-center gap-1"
                                    disabled={!productsDirty || isSavingProducts || !selectedCategoryId || products.length === 0}
                                    onClick={handleSaveProductOrder}
                                    data-testid="save-product-order-btn"
                                >
                                    <FontAwesomeIcon icon={faSave} />
                                    <span>{isSavingProducts ? "Saving..." : "Save Product Order"}</span>
                                </button>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            {/* Reset Confirmation Modal */}
            <Modal
                show={Boolean(resetModalTarget)}
                onHide={() => setResetModalTarget(null)}
                centered
                className="pos-display-order-modal"
            >
                <Modal.Header closeButton>
                    <Modal.Title>
                        {resetModalTarget === "categories"
                            ? "Reset Category Display Order?"
                            : "Reset Product Display Order?"}
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="mb-0">
                        {resetModalTarget === "categories"
                            ? "This will clear custom POS category ordering for this store only and restore default category order."
                            : "This will clear custom POS product ordering for the selected category in this store and restore default product order."}
                    </p>
                </Modal.Body>
                <Modal.Footer>
                    <button
                        type="button"
                        className="btn btn-light"
                        onClick={() => setResetModalTarget(null)}
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={handleConfirmReset}
                        data-testid="confirm-reset-order-btn"
                    >
                        Confirm Reset
                    </button>
                </Modal.Footer>
            </Modal>

            {/* Unsaved Changes Confirmation Modal */}
            <Modal
                show={Boolean(pendingAction)}
                onHide={() => setPendingAction(null)}
                centered
                className="pos-display-order-modal"
            >
                <Modal.Header closeButton>
                    <Modal.Title>Discard Unsaved Order Changes?</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    <p className="mb-0">
                        You have unsaved display order changes. Switching now will discard your unsaved reordering.
                    </p>
                </Modal.Body>
                <Modal.Footer>
                    <button
                        type="button"
                        className="btn btn-light"
                        onClick={() => setPendingAction(null)}
                    >
                        Stay & Keep Editing
                    </button>
                    <button
                        type="button"
                        className="btn btn-primary"
                        onClick={handleConfirmDiscardChanges}
                        data-testid="confirm-discard-order-btn"
                    >
                        Discard Changes
                    </button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

export default PosDisplayOrder;
