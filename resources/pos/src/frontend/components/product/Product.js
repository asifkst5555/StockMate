import React, { useEffect, useRef, useState } from "react";
import { Card, Badge } from "react-bootstrap-v5";
import { connect, useDispatch } from "react-redux";
import { posFetchProduct } from "../../../store/action/pos/posfetchProductAction";
import { posAllProduct } from "../../../store/action/pos/posAllProductAction";
import productImage from "../../../assets/images/brand_logo.png";
import { addToast } from "../../../store/action/toastAction";
import {
    currencySymbolHandling,
    getFormattedMessage,
} from "../../../shared/sharedMethod";
import { toastType } from "../../../constants";
import Skelten from "../../../shared/components/loaders/Skelten";
import { resolvePosAudioUrl } from "../../shared/SharedMethod";
import { normalizeOptionalPrice } from "../../shared/PosMultiPriceHelpers";
import { formatPackSizeLabel } from "../../../components/product/productWarehouseStockHelpers";
import { resolveForcedSaleUnitShortName } from "../../../shared/hishnaPiecesUnitHelper";
import { resolvePosDisplayOptions } from "../../shared/posDisplaySettings";

export const resolvePosGridColumns = (settings) => {
    return resolvePosDisplayOptions(settings).gridColumns;
};

const Product = (props) => {
    const {
        posAllProducts,
        cartProducts,
        updateCart,
        customCart,
        cartProductIds,
        setCartProductIds,
        settings,
        productMsg,
        newCost,
        selectedOption,
        allConfigData,
        isLoading,
        onScrollCallAPI,
        page,
        setPage,
        totalProductRecord
    } = props;
    const [updateProducts, setUpdateProducts] = useState([]);
    const [loadingMore, setLoadingMore] = useState(false);
    const loadingMoreRef = useRef(false);
    const scrollableDivRef = useRef(null);
    const clickAudioRef = useRef(null);
    const dispatch = useDispatch();

    useEffect(() => {
        // update cart while cart is updated
        cartProducts && setUpdateProducts(cartProducts);
        const ids = updateProducts.map((item) => {
            return item.id;
        });
        setCartProductIds(ids);
    }, [updateProducts, cartProducts]);

    const addToCart = (product) => {
        if(product.attributes.stock.quantity > 0.0){
            if (settings?.attributes?.enable_pos_click_audio === 'true' && clickAudioRef.current) {
                clickAudioRef.current.play().catch((e) => {
                    console.warn("Audio play failed:", e);
                });
            }
            addProductToCart(product);
        } else {
            dispatch(
                addToast({
                    text: getFormattedMessage(
                        "pos.quantity.exceeds.quantity.available.in.stock.message"
                    ),
                    type: toastType.ERROR,
                })
            );
        }
    };

    const requestNextPage = () => {
        if (isLoading || loadingMoreRef.current || loadingMore) {
            return;
        }
        if (totalProductRecord <= 0 || posAllProducts.length >= totalProductRecord) {
            return;
        }
        const nextPage = page + 1;
        loadingMoreRef.current = true;
        setLoadingMore(true);
        setPage(nextPage);
        onScrollCallAPI(nextPage);
    };

    const handleScroll = () => {
        if (isLoading || loadingMoreRef.current || loadingMore) return; // Prevent multiple API calls

        const scrollableDiv =
            scrollableDivRef.current || document.querySelector(".product-list-block");
        if (scrollableDiv) {
            const { scrollTop, scrollHeight, clientHeight } = scrollableDiv;

            if (scrollTop + clientHeight >= scrollHeight - 20) {
                requestNextPage();
            }
        }
    };

    const handleLoadMoreClick = () => {
        requestNextPage();
    };

    useEffect(() => {
        const scrollableDiv =
            scrollableDivRef.current || document.querySelector(".product-list-block");
        if (scrollableDiv) {
            scrollableDiv.addEventListener("scroll", handleScroll);
        }

        return () => {
            if (scrollableDiv) {
                scrollableDiv.removeEventListener("scroll", handleScroll);
            }
        };
    }, [page, loadingMore, isLoading, posAllProducts, totalProductRecord]); // Run effect when page or loading state changes

    useEffect(() => {
        if (!isLoading) {
            loadingMoreRef.current = false;
            setLoadingMore(false);
        }
    }, [posAllProducts, isLoading]);

    useEffect(() => {
        if (page === 1 && posAllProducts.length === 0) {
            const scrollableDiv =
                scrollableDivRef.current || document.querySelector(".product-list-block");
            if (scrollableDiv) {
                scrollableDiv.scrollTop = 0;
            }
        }
    }, [page, posAllProducts.length]);

    const addProductToCart = (product) => {
        const newId = posAllProducts
            .filter((item) => item.id === product.id)
            .map((item) => item.id);
        const finalIdArrays = customCart.map((id) => id.product_id);
        const finalId = finalIdArrays.filter(
            (finalIdArray) => finalIdArray === newId[0]
        );
        const pushArray = [...customCart];
        const newProduct = pushArray.find(
            (element) => element.id === finalId[0]
        );
        const filterQty = updateProducts
            .filter((item) => item.id === product.id)
            .map((qty) => qty.quantity)[0];
        if (
            updateProducts.filter((item) => item.id === product.id).length > 0
        ) {
            if (filterQty >= product.attributes.stock.quantity) {
                dispatch(
                    addToast({
                        text: getFormattedMessage(
                            "pos.quantity.exceeds.quantity.available.in.stock.message"
                        ),
                        type: toastType.ERROR,
                    })
                );
            } else if (product.attributes.quantity_limit && filterQty >= product.attributes.quantity_limit) {
                dispatch(
                    addToast({
                        text: getFormattedMessage(
                            "sale.product-qty.limit.validate.message"
                        ),
                        type: toastType.ERROR,
                    })
                );
            } else {
                setUpdateProducts((updateProducts) =>
                    updateProducts.map((item) =>
                        item.id === product.id
                            ? {
                                ...item,
                                quantity:
                                    product.attributes.stock.quantity >
                                        item.quantity
                                        ? item.quantity++ + 1
                                        : null,
                            }
                            : { ...item, id: item.id }
                    )
                );
                updateCart(updateProducts, {...product,warehouse_id: selectedOption.value, image: product.attributes.images.imageUrls ? product.attributes.images.imageUrls[0] : productImage });
            }
        } else {
            setUpdateProducts((prevSelected) => [...prevSelected, {...product,warehouse_id: selectedOption.value}]);
            updateCart((prevSelected) => [...prevSelected, {...newProduct,warehouse_id: selectedOption.value, image: product.attributes.images.imageUrls ? product.attributes.images.imageUrls[0] : productImage}]);
        }
    };

    const isProductExistInCart = (productId) => {
        return cartProductIds.includes(productId);
    };

    const activeWarehouseId = selectedOption?.value ? Number(selectedOption.value) : null;
    if (!activeWarehouseId) {
        return (
            <div className="d-flex align-items-center justify-content-center product-list-block pt-1">
                <div
                    className="text-center p-4 rounded-3 bg-white border shadow-sm"
                    style={{ maxWidth: "420px" }}
                    data-testid="pos-warehouse-required-prompt"
                >
                    <i className="bi bi-house-door fs-1 text-warning d-block mb-2" />
                    <h5 className="fw-bold mb-1">Select a Warehouse</h5>
                    <p className="text-muted mb-0 small">
                        Please choose an authorized warehouse from the dropdown above to load products and start a sale.
                    </p>
                </div>
            </div>
        );
    }

    const posFilterProduct = posAllProducts &&
        settings?.attributes?.show_pos_stock_product === 'true'
        ? posAllProducts :
        posAllProducts.filter((product) => {
            const stock = product?.attributes?.stock;
            if (!stock || Number(stock.quantity ?? 0) <= 0.0) {
                return false;
            }
            if (activeWarehouseId && stock.warehouse_id && Number(stock.warehouse_id) !== activeWarehouseId) {
                return false;
            }
            return true;
        });

    const FALLBACK_GROCERY_IMG = "/uploads/freshmart/products/fallback-grocery.webp";
    const displayOptions = resolvePosDisplayOptions(settings);

    //Cart Item Array
    const loadAllProduct = (product, index) => {
        const qty = Number(product.attributes?.stock?.quantity ?? 0);
        const alertThreshold = Number(product.attributes?.stock_alert ?? 10);
        const stockState = qty <= 0 ? "out" : qty <= alertThreshold ? "low" : "ok";
        const stockLabel =
            qty <= 0
                ? "Out of Stock"
                : qty <= alertThreshold
                ? `Low: ${qty}`
                : `${qty} in stock`;
        const imgSrc =
            product.attributes?.images?.thumbUrl ||
            (product.attributes?.images?.imageUrls && product.attributes.images.imageUrls[0]) ||
            FALLBACK_GROCERY_IMG;

        const {
            showProductImage,
            showProductName,
            showProductPrice,
            showStockBadge,
            showSku,
            showBrand,
        } = displayOptions;

        const brandText = showBrand
            ? String(product.attributes?.brand_name || "").trim()
            : "";
        const skuText = showSku
            ? String(
                  product.attributes?.code || product.attributes?.product_code || ""
              ).trim()
            : "";
        const hasShowroomPrice =
            showProductPrice &&
            normalizeOptionalPrice(product.attributes?.showroom_price) !== null;
        const hasWholesalePrice =
            showProductPrice &&
            normalizeOptionalPrice(product.attributes?.wholesale_price) !== null;
        const hasMetaRow = Boolean(brandText || skuText);
        const hasBodyContent = Boolean(
            (!showProductImage && showStockBadge) ||
                showProductName ||
                hasMetaRow ||
                showProductPrice
        );

        return (
            <div
                className="product-custom-card fm-pos-card-wrap"
                key={index}
                onClick={() => addToCart(product)}
            >
                <Card
                    className={`position-relative h-100 fm-pos-card ${
                        !showProductImage ? "fm-pos-card--no-image" : ""
                    } ${isProductExistInCart(product.id) ? "product-active" : ""}`}
                    data-testid={`pos-product-card-${product.id}`}
                >
                    {showProductImage && (
                        <div className="fm-pos-img-stage">
                            <img
                                src={imgSrc}
                                alt={product.attributes?.name || "Grocery Product"}
                                loading="lazy"
                                onError={(e) => {
                                    e.currentTarget.onerror = null;
                                    e.currentTarget.src = productImage;
                                }}
                            />
                            {showStockBadge && (
                                <span className={`fm-stock-pill fm-stock-pill--${stockState}`}>
                                    {stockLabel}
                                </span>
                            )}
                        </div>
                    )}
                    {hasBodyContent ? (
                        <Card.Body className="fm-pos-body">
                            {!showProductImage && showStockBadge && (
                                <div className="fm-pos-stock-inline-row">
                                    <span
                                        className={`fm-stock-pill fm-stock-pill--inline fm-stock-pill--${stockState}`}
                                    >
                                        {stockLabel}
                                    </span>
                                </div>
                            )}
                            {showProductName && (
                                <h6 className="fm-pos-title" title={product.attributes?.name}>
                                    {product.attributes?.name}
                                </h6>
                            )}
                            {hasMetaRow && (
                                <div className="fm-pos-meta">
                                    {brandText && (
                                        <span className="fm-pos-brand text-truncate">
                                            {brandText}
                                        </span>
                                    )}
                                    {skuText && (
                                        <span className="fm-pos-sku">
                                            {skuText}
                                        </span>
                                    )}
                                </div>
                            )}
                            {showProductPrice && (
                                <>
                                    <div className="fm-pos-price-row">
                                        <span className="fm-pos-price">
                                            {currencySymbolHandling(
                                                allConfigData,
                                                settings.attributes &&
                                                    settings.attributes.currency_symbol,
                                                newCost
                                                    ? newCost
                                                    : product.attributes.product_price
                                            )}
                                        </span>
                                        <span className="fm-pos-unit">
                                            {product?.attributes?.variation_product?.variation_type_name ||
                                                formatPackSizeLabel(
                                                    product?.attributes?.pack_size,
                                                    product?.attributes?.pack_size_unit
                                                ) ||
                                                resolveForcedSaleUnitShortName(
                                                    product?.attributes?.sale_unit_name?.short_name
                                                ) ||
                                                "1pc"}
                                        </span>
                                    </div>
                                    {(hasShowroomPrice || hasWholesalePrice) && (
                                        <div className="d-flex flex-wrap gap-1 mt-1" style={{ fontSize: "0.7rem" }}>
                                            {hasShowroomPrice && (
                                                <span className="badge bg-light-info text-info">
                                                    SR:{" "}
                                                    {currencySymbolHandling(
                                                        allConfigData,
                                                        settings.attributes && settings.attributes.currency_symbol,
                                                        product.attributes.showroom_price
                                                    )}
                                                </span>
                                            )}
                                            {hasWholesalePrice && (
                                                <span className="badge bg-light-success text-success">
                                                    WS:{" "}
                                                    {currencySymbolHandling(
                                                        allConfigData,
                                                        settings.attributes && settings.attributes.currency_symbol,
                                                        product.attributes.wholesale_price
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </>
                            )}
                        </Card.Body>
                    ) : (
                        <Card.Body
                            className="fm-pos-body fm-pos-body--minimal"
                            aria-label={product.attributes?.name || "Product"}
                        />
                    )}
                </Card>
            </div>
        );
    };

    const gridColumns = displayOptions.gridColumns;

    return (
        <div
            ref={scrollableDivRef}
            className={`${
                posFilterProduct && posFilterProduct.length === 0
                    ? "d-flex align-items-center justify-content-center"
                    : ""
                } product-list-block pt-1`}
        >
            <audio ref={clickAudioRef} src={resolvePosAudioUrl(settings?.attributes?.click_audio)} preload="auto" />
            <div
                className="product-list-block__product-block w-100"
                data-grid-columns={gridColumns}
                style={{ "--pos-grid-columns": gridColumns }}
            >
                {posFilterProduct && posFilterProduct.length === 0 ? (
                    isLoading ? (
                        <div className="pos-catalog-state-span">
                            <Skelten />
                        </div>
                    ) : (
                        <h4 className="m-auto pos-catalog-state-span text-center py-4 text-muted">
                            {getFormattedMessage(
                                "pos-no-product-available.label"
                            )}
                        </h4>
                    )
                ) : (
                    ""
                )}
                {productMsg && productMsg === 1 ? (
                    <h4 className="m-auto pos-catalog-state-span text-center py-4 text-muted">
                        {getFormattedMessage("pos-no-product-available.label")}
                    </h4>
                ) : (
                    posFilterProduct &&
                    posFilterProduct.map((product, index) => {
                        return loadAllProduct(product, index);
                    })
                )}

                {posAllProducts.length < totalProductRecord && !isLoading && (
                    <div className="d-flex justify-content-center w-100 my-3 pos-catalog-state-span">
                        <button
                            className="btn btn-outline-primary"
                            onClick={handleLoadMoreClick}
                            disabled={loadingMore || isLoading}
                        >
                            {loadingMore ? getFormattedMessage("loading.title") : getFormattedMessage("load.more.title")}
                        </button>
                    </div>
                )}

                {isLoading && (
                    <div className="d-flex justify-content-center w-100 py-3 pos-catalog-state-span pos-catalog-loader">
                        <div className="spinner-border" role="status">
                            <span className="visually-hidden">Loading...</span>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
};

const mapStateToProps = (state) => {
    const { posAllProducts, allConfigData, isLoading, totalProductRecord } = state;
    return { posAllProducts, allConfigData, isLoading, totalProductRecord };
};

export default connect(mapStateToProps, { posAllProduct, posFetchProduct })(
    Product
);
