import React, { useCallback, useEffect, useMemo, useState } from "react";
import { connect, useDispatch } from "react-redux";
import apiConfig from "../../config/apiConfig";
import { toastType } from "../../constants";
import { subTotalCount } from "../../shared/calculation/calculation";
import { preparePurchaseProductItem } from "../../shared/prepareArray/preparePurchaseArray";
import {
    currencySymbolHandling,
    getFormattedMessage,
} from "../../shared/sharedMethod";
import ThemedSelect from "../../shared/select/ThemedSelect";
import { formatPackSizeLabel } from "../product/productWarehouseStockHelpers";
import { fetchAllBrands } from "../../store/action/brandsAction";
import {
    fetchPurchaseCatalog,
    lookupPurchaseProductByBarcode,
    PURCHASE_CATALOG_PAGE_SIZE,
    resetPurchaseCatalog,
} from "../../store/action/purchaseCatalogAction";
import { searchPurchaseProduct } from "../../store/action/purchaseProductAction";
import { addToast } from "../../store/action/toastAction";
import PurchaseVariationPickerModal from "./PurchaseVariationPickerModal";
import "./purchaseCatalog.css";

const resolveCardImage = (mainProduct) => {
    const imgs = mainProduct?.attributes?.images;
    if (imgs?.thumbUrl) return imgs.thumbUrl;
    if (Array.isArray(imgs?.imageUrls) && imgs.imageUrls[0]) {
        return imgs.imageUrls[0];
    }
    const firstChildImg = mainProduct?.attributes?.products?.[0]?.images;
    if (firstChildImg?.thumbUrl) return firstChildImg.thumbUrl;
    if (Array.isArray(firstChildImg?.imageUrls) && firstChildImg.imageUrls[0]) {
        return firstChildImg.imageUrls[0];
    }
    return "";
};

const PurchaseProductImage = ({ src, alt }) => {
    const [errored, setErrored] = useState(false);

    useEffect(() => {
        setErrored(false);
    }, [src]);

    if (!src || errored) {
        return (
            <div
                className="purchase-product-image__placeholder"
                data-testid="purchase-image-placeholder"
                aria-label={`${alt} placeholder`}
            >
                <svg
                    width="30"
                    height="30"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    aria-hidden="true"
                >
                    <rect x="3" y="3" width="18" height="18" rx="3" />
                    <circle cx="8.5" cy="8.5" r="1.5" />
                    <path d="M21 15l-5-5L5 21" />
                </svg>
                <span>No Image</span>
            </div>
        );
    }

    return (
        <img
            src={src}
            alt={alt || "Product"}
            loading="lazy"
            onError={() => setErrored(true)}
        />
    );
};

const STOCK_STATUS_OPTIONS = [
    { value: "all", label: "All Products" },
    { value: "in_stock", label: "In Stock" },
    { value: "out_of_stock", label: "Out of Stock" },
];

const PRODUCT_TYPE_OPTIONS = [
    { value: 0, label: "All Types" },
    { value: 1, label: "Simple Products" },
    { value: 2, label: "Variable Products" },
];

const SORT_OPTIONS = [
    { value: "-id", label: "Sort: Newest" },
    { value: "name", label: "Sort: Name (A–Z)" },
    { value: "-name", label: "Sort: Name (Z–A)" },
    { value: "cost_asc", label: "Cost: Low–High" },
    { value: "cost_desc", label: "Cost: High–Low" },
];

const PurchaseProductCatalog = ({
    purchaseValue,
    updateProducts,
    setUpdateProducts,
    onRequireWarehouse,
    purchaseCatalog,
    brands = [],
    productCategories = [],
    frontSetting,
    allConfigData,
    fetchPurchaseCatalog,
    fetchAllBrands,
    resetPurchaseCatalog,
    searchPurchaseProduct,
}) => {
    const dispatch = useDispatch();

    const warehouseId =
        purchaseValue?.warehouse_id?.value ??
        (typeof purchaseValue?.warehouse_id === "number" ||
        (typeof purchaseValue?.warehouse_id === "string" &&
            purchaseValue.warehouse_id !== "")
            ? purchaseValue.warehouse_id
            : null);
    const warehouseName = purchaseValue?.warehouse_id?.label || "";
    const currencySymbol = frontSetting?.value?.currency_symbol || "";

    const [categories, setCategories] = useState([]);
    const [searchText, setSearchText] = useState("");
    const [debouncedSearch, setDebouncedSearch] = useState("");
    const [categoryId, setCategoryId] = useState(0);
    const [brandId, setBrandId] = useState(0);
    const [productType, setProductType] = useState(0);
    const [stockStatus, setStockStatus] = useState("all");
    const [sortBy, setSortBy] = useState("-id");
    const [viewMode, setViewMode] = useState("grid");
    const [cardQuantities, setCardQuantities] = useState({});
    const [variationModalProduct, setVariationModalProduct] = useState(null);
    const [barcodeBusy, setBarcodeBusy] = useState(false);

    const catalogItems = purchaseCatalog?.items || [];
    const catalogMeta = purchaseCatalog?.meta || {
        current_page: 1,
        last_page: 1,
        per_page: PURCHASE_CATALOG_PAGE_SIZE,
        total: 0,
    };
    const isLoading = Boolean(purchaseCatalog?.loading);
    const isLoadingMore = Boolean(purchaseCatalog?.loadingMore);
    const catalogError = purchaseCatalog?.error || null;

    // Load categories with eager counts & all brands via bounded pagination
    useEffect(() => {
        let cancelled = false;
        fetchAllBrands();
        apiConfig
            .get(
                "product-categories?purchase_catalog=1&pos_sort=1&page[size]=100"
            )
            .then((res) => {
                if (!cancelled && Array.isArray(res?.data?.data)) {
                    setCategories(res.data.data);
                }
            })
            .catch(() => {
                // Keep fallback Redux productCategories if request fails
            });

        return () => {
            cancelled = true;
            resetPurchaseCatalog();
        };
    }, []);

    // If warehouse becomes unselected, reset warehouse-dependent stock filter to avoid stale state
    useEffect(() => {
        if (!warehouseId && stockStatus !== "all") {
            setStockStatus("all");
        }
    }, [warehouseId, stockStatus]);

    // Debounce server search by 300ms while preserving active filters
    useEffect(() => {
        const timer = setTimeout(() => {
            setDebouncedSearch(searchText);
        }, 300);
        return () => clearTimeout(timer);
    }, [searchText]);

    const loadCatalogPage = useCallback(
        (pageNumber = 1, append = false) => {
            fetchPurchaseCatalog(
                {
                    warehouseId,
                    categoryId,
                    brandId,
                    productType,
                    stockStatus: warehouseId ? stockStatus : "all",
                    sort: sortBy,
                    search: debouncedSearch,
                    page: pageNumber,
                    pageSize: PURCHASE_CATALOG_PAGE_SIZE,
                },
                { append }
            );
        },
        [
            fetchPurchaseCatalog,
            warehouseId,
            categoryId,
            brandId,
            productType,
            stockStatus,
            sortBy,
            debouncedSearch,
        ]
    );

    // Fetch page 1 whenever filters, sorting, or warehouse change
    useEffect(() => {
        loadCatalogPage(1, false);
    }, [loadCatalogPage]);

    const activeCategories =
        categories.length > 0 ? categories : productCategories || [];

    const brandOptions = useMemo(() => {
        const base = [{ value: 0, label: "All Brands" }];
        if (!Array.isArray(brands)) return base;
        return [
            ...base,
            ...brands.map((brand) => ({
                value: Number(brand.id),
                label: brand?.attributes?.name || brand.name || `Brand #${brand.id}`,
            })),
        ];
    }, [brands]);

    const hasActiveFilters =
        searchText.trim() !== "" ||
        Number(categoryId) !== 0 ||
        Number(brandId) !== 0 ||
        Number(productType) !== 0 ||
        stockStatus !== "all" ||
        sortBy !== "-id";

    const allCategoriesCount = useMemo(() => {
        if (
            Number(categoryId) === 0 &&
            !debouncedSearch.trim() &&
            Number(brandId) === 0 &&
            Number(productType) === 0 &&
            stockStatus === "all"
        ) {
            return Number(catalogMeta.total || catalogItems.length || 0);
        }
        return activeCategories.reduce((sum, cat) => {
            const c =
                cat?.attributes?.catalog_products_count ??
                cat?.attributes?.products_count ??
                0;
            return sum + Number(c || 0);
        }, 0);
    }, [
        activeCategories,
        categoryId,
        debouncedSearch,
        brandId,
        productType,
        stockStatus,
        catalogMeta.total,
        catalogItems.length,
    ]);

    const ensureWarehouseSelected = useCallback(() => {
        if (!warehouseId) {
            if (typeof onRequireWarehouse === "function") {
                onRequireWarehouse();
            }
            dispatch(
                addToast({
                    text:
                        getFormattedMessage(
                            "product.input.warehouse.validate.label"
                        ) || "Please select a warehouse first.",
                    type: toastType.ERROR,
                })
            );
            return false;
        }
        return true;
    }, [warehouseId, onRequireWarehouse, dispatch]);

    const addChildProductToOrder = useCallback(
        (childProduct, parentProduct = null, addQuantity = 1) => {
            if (!ensureWarehouseSelected()) {
                return false;
            }
            const childId = Number(childProduct?.id);
            const normalizedAddQty = Math.max(1, Number(addQuantity) || 1);
            if (!childId) {
                return false;
            }

            const existingIndex = updateProducts.findIndex(
                (item) => Number(item.product_id || item.id) === childId
            );

            if (existingIndex >= 0) {
                const updated = updateProducts.map((item, idx) => {
                    if (idx !== existingIndex) {
                        return item;
                    }
                    const nextQty = Number(
                        ((Number(item.quantity) || 0) + normalizedAddQty).toFixed(
                            2
                        )
                    );
                    const nextRow = { ...item, quantity: nextQty };
                    return {
                        ...nextRow,
                        sub_total: Number(subTotalCount(nextRow)),
                    };
                });
                setUpdateProducts(updated);
                return true;
            }

            if (typeof searchPurchaseProduct === "function") {
                searchPurchaseProduct(childId);
            }

            const newRow = preparePurchaseProductItem(childProduct, {
                warehouseId,
                warehouseName,
                parentName: parentProduct?.attributes?.name,
                parentImage: resolveCardImage(parentProduct),
                quantity: normalizedAddQty,
            });
            newRow.sub_total = Number(subTotalCount(newRow));
            setUpdateProducts([...updateProducts, newRow]);
            return true;
        },
        [
            ensureWarehouseSelected,
            updateProducts,
            setUpdateProducts,
            searchPurchaseProduct,
            warehouseId,
            warehouseName,
        ]
    );

    const getCardQuantity = (mainProductId) => {
        const val = Number(cardQuantities[mainProductId]);
        return Number.isFinite(val) && val >= 1 ? val : 1;
    };

    const updateCardQuantity = (mainProductId, nextQty) => {
        const safe = Math.max(1, Number(nextQty) || 1);
        setCardQuantities((prev) => ({
            ...prev,
            [mainProductId]: safe,
        }));
    };

    const handleCardPrimaryAction = (mainProduct) => {
        if (!ensureWarehouseSelected()) {
            return;
        }
        const children = Array.isArray(mainProduct?.attributes?.products)
            ? mainProduct.attributes.products
            : [];
        const isVariable =
            Number(mainProduct?.attributes?.product_type) === 2 ||
            children.length > 1;

        if (isVariable) {
            setVariationModalProduct(mainProduct);
            return;
        }

        const addQty = getCardQuantity(mainProduct.id);
        if (children.length === 1) {
            if (addChildProductToOrder(children[0], mainProduct, addQty)) {
                setCardQuantities((prev) => ({ ...prev, [mainProduct.id]: 1 }));
            }
        } else {
            setVariationModalProduct(mainProduct);
        }
    };

    const handleBarcodeOrSkuEnter = async (e) => {
        if (e.key !== "Enter") {
            return;
        }
        e.preventDefault();
        e.stopPropagation();

        const query = searchText.trim();
        if (!query || barcodeBusy) {
            return;
        }
        if (!ensureWarehouseSelected()) {
            return;
        }

        setBarcodeBusy(true);
        try {
            const result = await lookupPurchaseProductByBarcode(
                query,
                warehouseId
            );
            if (result.kind === "product" && result.product) {
                addChildProductToOrder(
                    result.product,
                    result.parentProduct || null,
                    1
                );
                setSearchText("");
                setDebouncedSearch("");
            } else if (result.kind === "variable" && result.mainProduct) {
                setVariationModalProduct(result.mainProduct);
            } else {
                setDebouncedSearch(query);
            }
        } catch (err) {
            dispatch(
                addToast({
                    text:
                        err?.response?.data?.message ||
                        "Failed to look up barcode or SKU.",
                    type: toastType.ERROR,
                })
            );
        } finally {
            setBarcodeBusy(false);
        }
    };

    const handleClearSearch = () => {
        setSearchText("");
        setDebouncedSearch("");
    };

    const handleClearFilters = () => {
        setSearchText("");
        setDebouncedSearch("");
        setCategoryId(0);
        setBrandId(0);
        setProductType(0);
        setStockStatus("all");
        setSortBy("-id");
    };

    const getOrderQtyForMainProduct = (mainProduct) => {
        const children = Array.isArray(mainProduct?.attributes?.products)
            ? mainProduct.attributes.products
            : [];
        const childIds = new Set(children.map((c) => Number(c.id)));
        return updateProducts.reduce((sum, row) => {
            const rowId = Number(row.product_id || row.id);
            return childIds.has(rowId) ? sum + Number(row.quantity || 0) : sum;
        }, 0);
    };

    // Strict warehouse-scoped stock resolution: never uses global stock
    const resolveWarehouseStockQty = (mainProduct) => {
        if (!warehouseId) {
            return null;
        }
        const attrs = mainProduct?.attributes || {};
        if (attrs.warehouse_stock_total !== undefined && attrs.warehouse_stock_total !== null) {
            const total = Number(attrs.warehouse_stock_total);
            return Number.isFinite(total) ? total : 0;
        }
        const children = Array.isArray(attrs.products) ? attrs.products : [];
        const sum = children.reduce((acc, child) => {
            if (child?.stock && child.stock.quantity !== undefined && child.stock.quantity !== null) {
                return acc + Number(child.stock.quantity || 0);
            }
            if (Array.isArray(child?.warehouse)) {
                const match = child.warehouse.find(
                    (w) => Number(w.warehouse_id) === Number(warehouseId)
                );
                return acc + (match ? Number(match.total_quantity || 0) : 0);
            }
            return acc;
        }, 0);
        return Number.isFinite(sum) ? sum : 0;
    };

    const resolveStockBadge = (stockQty, firstChild) => {
        if (stockQty === null) {
            return { label: "Select warehouse", className: "is-unselected" };
        }
        if (stockQty <= 0) {
            return { label: "Stock: 0", className: "is-out" };
        }
        const alertThreshold = Number(firstChild?.stock_alert ?? 5);
        if (
            Number.isFinite(alertThreshold) &&
            alertThreshold > 0 &&
            stockQty <= alertThreshold
        ) {
            return { label: `Stock: ${stockQty} (Low)`, className: "is-low" };
        }
        return { label: `Stock: ${stockQty}`, className: "is-positive" };
    };

    const formatCostDisplay = (mainProduct) => {
        const attrs = mainProduct?.attributes || {};
        const minCost = attrs.min_cost;
        const maxCost = attrs.max_cost;
        const childCost = attrs?.products?.[0]?.product_cost;

        if (minCost === undefined && childCost === undefined) {
            return (
                <span className="text-muted fw-normal small">
                    Cost restricted
                </span>
            );
        }

        const resolvedMin = Number(minCost ?? childCost ?? 0);
        const resolvedMax = Number(maxCost ?? resolvedMin);
        if (Math.abs(resolvedMax - resolvedMin) > 0.001) {
            return `${currencySymbolHandling(
                allConfigData,
                currencySymbol,
                resolvedMin
            )} - ${currencySymbolHandling(
                allConfigData,
                currencySymbol,
                resolvedMax
            )}`;
        }
        return currencySymbolHandling(
            allConfigData,
            currencySymbol,
            resolvedMin
        );
    };

    const canLoadMore =
        !isLoading &&
        catalogItems.length < Number(catalogMeta.total || 0) &&
        Number(catalogMeta.current_page || 1) <
            Number(catalogMeta.last_page || 1);

    return (
        <div
            className="purchase-catalog-card"
            data-testid="purchase-product-catalog"
        >
            <div className="purchase-catalog-card__header">
                <div className="d-flex align-items-center gap-2">
                    <h5 className="mb-0 fw-bold">Product Catalog</h5>
                    <span
                        className="badge bg-light text-dark border"
                        data-testid="purchase-catalog-total-badge"
                    >
                        {catalogMeta.total} products
                    </span>
                </div>

                <div
                    className="btn-group btn-group-sm purchase-catalog-view-toggle"
                    role="group"
                    aria-label="Catalog view mode"
                >
                    <button
                        type="button"
                        className={`btn btn-outline-secondary ${
                            viewMode === "grid" ? "is-active" : ""
                        }`}
                        onClick={() => setViewMode("grid")}
                        data-testid="catalog-view-grid"
                    >
                        Grid
                    </button>
                    <button
                        type="button"
                        className={`btn btn-outline-secondary ${
                            viewMode === "list" ? "is-active" : ""
                        }`}
                        onClick={() => setViewMode("list")}
                        data-testid="catalog-view-list"
                    >
                        List
                    </button>
                </div>
            </div>

            <div className="purchase-catalog-card__body">
                {!warehouseId && (
                    <div
                        className="alert alert-warning py-2 px-3 small mb-3"
                        role="status"
                        data-testid="purchase-catalog-warehouse-notice"
                    >
                        Select a warehouse above to view warehouse-specific
                        stock, enable In Stock / Out of Stock filters, and add
                        items.
                    </div>
                )}

                {/* Search + ThemedSelect Dropdowns (Brand, Type, Stock Status, Sort) + Clear */}
                <div className="purchase-catalog-controls">
                    <div className="purchase-catalog-search">
                        <span
                            className="purchase-catalog-search__icon"
                            aria-hidden="true"
                        >
                            🔍
                        </span>
                        <input
                            type="text"
                            className="form-control purchase-catalog-search__input"
                            value={searchText}
                            onChange={(e) => setSearchText(e.target.value)}
                            onKeyDown={handleBarcodeOrSkuEnter}
                            placeholder="Search product by name, SKU, barcode or variation..."
                            aria-label="Search product by name, SKU or barcode"
                            data-testid="purchase-catalog-search-input"
                        />
                        {searchText && (
                            <button
                                type="button"
                                className="purchase-catalog-search__clear"
                                onClick={handleClearSearch}
                                aria-label="Clear search"
                            >
                                ×
                            </button>
                        )}
                    </div>

                    <div className="purchase-catalog-filter-row">
                        <ThemedSelect
                            inputId="purchase-filter-brand"
                            ariaLabel="Filter by brand"
                            size="sm"
                            options={brandOptions}
                            value={brandId}
                            onChange={(val) => setBrandId(Number(val) || 0)}
                            placeholder="All Brands"
                        />

                        <ThemedSelect
                            inputId="purchase-filter-type"
                            ariaLabel="Filter by product type"
                            size="sm"
                            isSearchable={false}
                            options={PRODUCT_TYPE_OPTIONS}
                            value={productType}
                            onChange={(val) => setProductType(Number(val) || 0)}
                            placeholder="All Types"
                        />

                        <ThemedSelect
                            inputId="purchase-filter-stock"
                            ariaLabel="Filter by warehouse stock"
                            size="sm"
                            isSearchable={false}
                            isDisabled={!warehouseId}
                            options={STOCK_STATUS_OPTIONS}
                            value={warehouseId ? stockStatus : "all"}
                            onChange={(val) =>
                                setStockStatus(val || "all")
                            }
                            placeholder={
                                warehouseId ? "All Products" : "Stock (Select WH)"
                            }
                        />

                        <ThemedSelect
                            inputId="purchase-filter-sort"
                            ariaLabel="Sort catalog"
                            size="sm"
                            isSearchable={false}
                            options={SORT_OPTIONS}
                            value={sortBy}
                            onChange={(val) => setSortBy(val || "-id")}
                            placeholder="Sort"
                        />

                        <button
                            type="button"
                            className="btn btn-sm btn-outline-secondary text-nowrap"
                            onClick={handleClearFilters}
                            disabled={!hasActiveFilters}
                            data-testid="purchase-catalog-clear-filters"
                        >
                            Clear Filters
                        </button>
                    </div>
                </div>

                {/* Desktop Category Sidebar + 2-Column Square-Image Product Grid */}
                <div className="purchase-catalog-split">
                    <aside
                        className="purchase-catalog-categories"
                        role="tablist"
                        aria-label="Product categories"
                    >
                        <button
                            type="button"
                            role="tab"
                            aria-selected={categoryId === 0}
                            className={`purchase-catalog-cat-pill ${
                                categoryId === 0 ? "is-active" : ""
                            }`}
                            onClick={() => setCategoryId(0)}
                            data-testid="purchase-category-all"
                        >
                            <span className="purchase-catalog-cat-pill__name">
                                All Products
                            </span>
                            <span className="purchase-catalog-cat-pill__count">
                                {allCategoriesCount}
                            </span>
                        </button>
                        {activeCategories.map((cat) => {
                            const catIdNum = Number(cat.id);
                            const count =
                                cat?.attributes?.catalog_products_count ??
                                cat?.attributes?.products_count;
                            return (
                                <button
                                    key={cat.id}
                                    type="button"
                                    role="tab"
                                    aria-selected={categoryId === catIdNum}
                                    className={`purchase-catalog-cat-pill ${
                                        categoryId === catIdNum
                                            ? "is-active"
                                            : ""
                                    }`}
                                    onClick={() => setCategoryId(catIdNum)}
                                    data-testid={`purchase-category-${cat.id}`}
                                    title={cat?.attributes?.name}
                                >
                                    <span className="purchase-catalog-cat-pill__name">
                                        {cat?.attributes?.name}
                                    </span>
                                    {count !== undefined && count !== null && (
                                        <span className="purchase-catalog-cat-pill__count">
                                            {count}
                                        </span>
                                    )}
                                </button>
                            );
                        })}
                    </aside>

                    <div className="purchase-catalog-grid-pane">
                        {catalogError && (
                            <div
                                className="alert alert-danger d-flex align-items-center justify-content-between py-2"
                                role="alert"
                            >
                                <span className="small">{catalogError}</span>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-outline-danger"
                                    onClick={() => loadCatalogPage(1, false)}
                                >
                                    Retry
                                </button>
                            </div>
                        )}

                        {isLoading ? (
                            <div
                                className="purchase-catalog-grid"
                                aria-label="Loading products"
                            >
                                {Array.from({ length: 6 }).map((_, idx) => (
                                    <div
                                        key={idx}
                                        className="purchase-catalog-skeleton"
                                    />
                                ))}
                            </div>
                        ) : catalogItems.length === 0 ? (
                            <div className="text-center py-5 border rounded bg-light">
                                <p className="mb-2 fw-semibold text-muted">
                                    {stockStatus === "out_of_stock"
                                        ? "No out-of-stock products match your current filters."
                                        : stockStatus === "in_stock"
                                        ? "No in-stock products found in this warehouse."
                                        : "No matching products found."}
                                </p>
                                <button
                                    type="button"
                                    className="btn btn-sm btn-outline-secondary"
                                    onClick={handleClearFilters}
                                >
                                    Reset Filters
                                </button>
                            </div>
                        ) : (
                            <>
                                <div
                                    className={`purchase-catalog-grid ${
                                        viewMode === "list"
                                            ? "is-list-view"
                                            : ""
                                    }`}
                                    data-testid="purchase-catalog-grid"
                                >
                                    {catalogItems.map((mainProduct) => {
                                        const attrs =
                                            mainProduct?.attributes || {};
                                        const children = Array.isArray(
                                            attrs.products
                                        )
                                            ? attrs.products
                                            : [];
                                        const isVariable =
                                            Number(attrs.product_type) === 2 ||
                                            children.length > 1;
                                        const firstChild = children[0] || {};
                                        const sku =
                                            firstChild.code || attrs.code || "-";
                                        const stockQty =
                                            resolveWarehouseStockQty(
                                                mainProduct
                                            );
                                        const stockBadge = resolveStockBadge(
                                            stockQty,
                                            firstChild
                                        );
                                        const inOrderQty =
                                            getOrderQtyForMainProduct(
                                                mainProduct
                                            );
                                        const cardImg =
                                            resolveCardImage(mainProduct);
                                        const cardQty = getCardQuantity(
                                            mainProduct.id
                                        );
                                        const variationLabel = !isVariable
                                            ? firstChild?.variation_product
                                                  ?.variation_type_name ||
                                              formatPackSizeLabel(
                                                  firstChild?.pack_size,
                                                  firstChild?.pack_size_unit
                                              )
                                            : "";

                                        return (
                                            <div
                                                key={mainProduct.id}
                                                className={`purchase-catalog-item ${
                                                    viewMode === "list"
                                                        ? "is-list-card"
                                                        : ""
                                                } ${
                                                    inOrderQty > 0
                                                        ? "is-selected"
                                                        : ""
                                                }`}
                                                data-testid={`purchase-catalog-card-${mainProduct.id}`}
                                            >
                                                <div
                                                    className="purchase-product-image"
                                                    data-testid={`purchase-product-image-${mainProduct.id}`}
                                                >
                                                    <PurchaseProductImage
                                                        src={cardImg}
                                                        alt={
                                                            attrs.name ||
                                                            "Product"
                                                        }
                                                    />
                                                    {isVariable && (
                                                        <span className="purchase-catalog-item__type-badge">
                                                            {attrs.variations_count ||
                                                                children.length}{" "}
                                                            Vars
                                                        </span>
                                                    )}
                                                </div>

                                                <div className="purchase-catalog-item__body">
                                                    <h6
                                                        className="purchase-catalog-item__title"
                                                        title={attrs.name}
                                                    >
                                                        {attrs.name}
                                                    </h6>
                                                    <div className="purchase-catalog-item__meta">
                                                        <span>SKU: {sku}</span>
                                                        {variationLabel && (
                                                            <span>
                                                                •{" "}
                                                                {variationLabel}
                                                            </span>
                                                        )}
                                                        {attrs.brand_name && (
                                                            <span>
                                                                •{" "}
                                                                {
                                                                    attrs.brand_name
                                                                }
                                                            </span>
                                                        )}
                                                    </div>

                                                    <div className="purchase-catalog-item__metrics">
                                                        <span
                                                            className={`purchase-stock-pill ${stockBadge.className}`}
                                                            data-testid={`purchase-card-stock-${mainProduct.id}`}
                                                        >
                                                            {stockBadge.label}
                                                        </span>
                                                        <div className="purchase-catalog-item__cost">
                                                            <span className="purchase-catalog-item__cost-label">
                                                                Net Cost
                                                            </span>
                                                            <span className="purchase-catalog-item__cost-val">
                                                                {formatCostDisplay(
                                                                    mainProduct
                                                                )}
                                                            </span>
                                                        </div>
                                                    </div>

                                                    <div className="purchase-catalog-item__actions">
                                                        {!isVariable && (
                                                            <div
                                                                className="purchase-card-qty"
                                                                aria-label="Quantity selector"
                                                            >
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        updateCardQuantity(
                                                                            mainProduct.id,
                                                                            cardQty -
                                                                                1
                                                                        )
                                                                    }
                                                                    aria-label={`Decrease quantity for ${attrs.name}`}
                                                                >
                                                                    -
                                                                </button>
                                                                <input
                                                                    type="number"
                                                                    min="1"
                                                                    value={
                                                                        cardQty
                                                                    }
                                                                    onChange={(
                                                                        e
                                                                    ) =>
                                                                        updateCardQuantity(
                                                                            mainProduct.id,
                                                                            e
                                                                                .target
                                                                                .value
                                                                        )
                                                                    }
                                                                    aria-label={`Card quantity for ${attrs.name}`}
                                                                />
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        updateCardQuantity(
                                                                            mainProduct.id,
                                                                            cardQty +
                                                                                1
                                                                        )
                                                                    }
                                                                    aria-label={`Increase quantity for ${attrs.name}`}
                                                                >
                                                                    +
                                                                </button>
                                                            </div>
                                                        )}
                                                        <button
                                                            type="button"
                                                            className={`purchase-catalog-item__btn ${
                                                                isVariable
                                                                    ? "purchase-catalog-item__btn--outline"
                                                                    : ""
                                                            }`}
                                                            onClick={() =>
                                                                handleCardPrimaryAction(
                                                                    mainProduct
                                                                )
                                                            }
                                                            data-testid={`purchase-catalog-add-${mainProduct.id}`}
                                                        >
                                                            {isVariable
                                                                ? inOrderQty > 0
                                                                    ? `Select Var (${inOrderQty})`
                                                                    : "Select Variation"
                                                                : inOrderQty > 0
                                                                ? `In Order (${inOrderQty}) +`
                                                                : "+ Add"}
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-2 border-top">
                                    <span className="small text-muted">
                                        Showing {catalogItems.length} of{" "}
                                        {catalogMeta.total} products
                                    </span>
                                    {canLoadMore && (
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-primary"
                                            disabled={isLoadingMore}
                                            onClick={() =>
                                                loadCatalogPage(
                                                    Number(
                                                        catalogMeta.current_page ||
                                                            1
                                                    ) + 1,
                                                    true
                                                )
                                            }
                                            data-testid="purchase-catalog-load-more"
                                        >
                                            {isLoadingMore
                                                ? "Loading..."
                                                : "Load More"}
                                        </button>
                                    )}
                                </div>
                            </>
                        )}
                    </div>
                </div>
            </div>

            <PurchaseVariationPickerModal
                show={Boolean(variationModalProduct)}
                onHide={() => setVariationModalProduct(null)}
                mainProduct={variationModalProduct}
                warehouseId={warehouseId}
                warehouseName={warehouseName}
                updateProducts={updateProducts}
                onSelectVariation={(child, parent, qty) => {
                    addChildProductToOrder(child, parent, qty);
                }}
                allConfigData={allConfigData}
                currencySymbol={currencySymbol}
            />
        </div>
    );
};

const mapStateToProps = (state) => ({
    purchaseCatalog: state.purchaseCatalog,
    brands: state.brands,
    productCategories: state.productCategories,
    frontSetting: state.frontSetting,
    allConfigData: state.allConfigData,
});

export default connect(mapStateToProps, {
    fetchPurchaseCatalog,
    fetchAllBrands,
    resetPurchaseCatalog,
    searchPurchaseProduct,
})(PurchaseProductCatalog);
