import React, { useEffect, useState } from "react";
import { connect, useDispatch, useSelector } from "react-redux";
import moment from "moment";
import { Button, Image } from "react-bootstrap-v5";
import MasterLayout from "../MasterLayout";
import { fetchAllMainProducts, fetchActiveProductImport } from "../../store/action/productAction";
import ReactDataTable from "../../shared/table/ReactDataTable";
import DeleteMainProduct from "./DeleteMainProduct";
import TabTitle from "../../shared/tab-title/TabTitle";
import ProductImageLightBox from "./ProductImageLightBox";
import LifecycleStatusBadge from "../../shared/lifecycle/LifecycleStatusBadge";
import user from "../../assets/images/brand_logo.png";
import {
    getFormattedDate,
    getFormattedMessage,
    placeholderText,
    currencySymbolHandling,
    getPermission,
} from "../../shared/sharedMethod";
import ActionButton from "../../shared/action-buttons/ActionButton";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import ImportProductModel from "./ImportProductModel";
import { productExcelAction } from "../../store/action/productExcelAction";
import { Permissions } from "../../constants";
import { useNavigate } from "react-router";
import { formatPriceTierSummary } from "./productPriceHelpers";
import QuickPriceEditModal from "./QuickPriceEditModal";
import WarehouseStockBreakdownDrawer from "./WarehouseStockBreakdownDrawer";
import WarehouseStockFilterDropdown from "./WarehouseStockFilterDropdown";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import {
    buildWarehouseBreakdownRows,
    extractWarehouseList,
    getRootProductTotalStock,
    getRootProductWarehouseStock,
} from "./productWarehouseStockHelpers";

const Product = (props) => {
    const {
        fetchAllMainProducts,
        products,
        totalRecord,
        isLoading,
        frontSetting,
        productExcelAction,
        productUnitId,
        allConfigData,
        callAPIAfterImport,
        isCallFetchDataApi
    } = props;

    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [isOpen, setIsOpen] = useState(false);
    const [lightBoxImage, setLightBoxImage] = useState([]);
    const navigate = useNavigate();

    const dispatch = useDispatch();
    const warehouses = useSelector((state) => state.warehouses);
    const stores = useSelector((state) => state.stores);
    const activeStore = stores?.find((s) => s?.attributes?.active) || stores?.[0];
    const activeStoreId = activeStore?.id;
    const queueState = useSelector((state) => state.productImportQueue) || {};
    const { activeImport } = queueState;

    const [importProduct, setimportProduct] = useState(false);
    const [importTab, setImportTab] = useState('upload');
    const [quickPriceModalOpen, setQuickPriceModalOpen] = useState(false);
    const [quickPriceRow, setQuickPriceRow] = useState(null);
    const [lastTableFilter, setLastTableFilter] = useState({});
    const [selectedWarehouseKey, setSelectedWarehouseKey] = useState("all");
    const [breakdownTarget, setBreakdownTarget] = useState(null);

    const safeProducts = Array.isArray(products) ? products : [];

    const warehouseList = extractWarehouseList(
        warehouses,
        safeProducts.flatMap((p) => p?.attributes?.products || [])
    );
    const selectedWarehouse =
        selectedWarehouseKey === "all"
            ? null
            : warehouseList.find(
                  (wh) => String(wh.id ?? wh.name) === selectedWarehouseKey
              ) || null;

    useEffect(() => {
        dispatch(fetchAllWarehouses());
    }, [dispatch]);

    useEffect(() => {
        if (activeStoreId) {
            dispatch(fetchActiveProductImport(activeStoreId));
        }
    }, [activeStoreId, dispatch]);

    const handleClose = () => {
        if (!importProduct) {
            if (activeImport && (activeImport.status === 'pending' || activeImport.status === 'processing')) {
                setImportTab('monitor');
            } else {
                setImportTab('upload');
            }
        }
        setimportProduct(!importProduct);
    };

    const [isWarehouseValue, setIsWarehouseValue] = useState(false);
    useEffect(() => {
        if (isWarehouseValue === true) {
            productExcelAction(setIsWarehouseValue, true, productUnitId);
        }
    }, [isWarehouseValue]);

    const onExcelClick = () => {
        setIsWarehouseValue(true);
    };

    const onClickDeleteModel = (isDelete = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(isDelete);
    };

    const onChange = (filter) => {
        setLastTableFilter(filter);
        fetchAllMainProducts(filter, true);
    };

    const goToEditProduct = (item) => {
        const id = item.id;
        navigate("/user/products/edit/" + id);
    };

    const goToProductDetailPage = (productOrId) => {
        const id = typeof productOrId === "object" ? productOrId?.id : productOrId;
        if (id) {
            navigate("/user/products/detail/" + id);
        }
    };

    const openQuickPriceModal = (row) => {
        setQuickPriceRow(row);
        setQuickPriceModalOpen(true);
    };

    const currencySymbol =
        frontSetting &&
        frontSetting.value &&
        frontSetting.value.currency_symbol;

    const formattedPrice = (product_price) => {
        return currencySymbolHandling(
            allConfigData,
            currencySymbol,
            product_price
        );
    };
    const itemsValue =
        currencySymbol &&
        safeProducts.length >= 0 &&
        safeProducts.map((product) => {
            const subProducts = product?.attributes?.products || [];
            let product_price =
                product.attributes.min_price == product.attributes.max_price
                    ? formattedPrice(product.attributes.min_price)
                    : formattedPrice(product.attributes.min_price) +
                      " - " +
                      formattedPrice(product.attributes.max_price);
            const showroom_price = formatPriceTierSummary(
                subProducts,
                "showroom_price",
                allConfigData,
                currencySymbol
            );
            const wholesale_price = formatPriceTierSummary(
                subProducts,
                "wholesale_price",
                allConfigData,
                currencySymbol
            );
            return {
                name: product?.attributes.name,
                code: product?.attributes.code,
                date: getFormattedDate(
                    product?.attributes?.products && product?.attributes?.products[0]?.created_at,
                    allConfigData && allConfigData
                ),
                time: moment(product?.attributes?.products && product?.attributes?.products[0]?.created_at).format("LT"),
                brand_name:
                    product?.attributes.products &&
                    product?.attributes?.products[0]?.brand_name
                        ? product?.attributes?.products[0]?.brand_name
                        : "",
                product_price: product_price,
                showroom_price: showroom_price,
                wholesale_price: wholesale_price,
                product_unit: product?.attributes.product_unit?.name
                    ? product?.attributes.product_unit?.name
                    : "N/A",
                in_stock: getRootProductTotalStock(product?.attributes?.products),
                images: product?.attributes.images,
                sub_products: product?.attributes?.products || [],
                id: product.id,
                currency: currencySymbol,
                is_active: product?.attributes?.is_active ?? true,
                archived_at: product?.attributes?.archived_at ?? null,
                archive_reason: product?.attributes?.archive_reason ?? null,
            };
        });

    const columns = [
        {
            name: getFormattedMessage("product.title"),
            sortField: "name",
            sortable: false,
            cell: (row) => {
                const imageUrl = row.images
                    ? (row.images.thumbUrl || (row.images.imageUrls && row.images.imageUrls[0]))
                    : null;
                return imageUrl ? (
                    <div className="d-flex align-items-center">
                        <Button
                            type="button"
                            className="btn-transparent me-2 d-flex align-items-center justify-content-center"
                            onClick={(e) => {
                                e.stopPropagation();
                                setIsOpen(!isOpen);
                                setLightBoxImage(row.images.imageUrls);
                            }}
                        >
                            <Image
                                src={imageUrl}
                                height="48"
                                width="48"
                                loading="lazy"
                                alt={row.name || "Product Image"}
                                className="fm-list-thumb cursor-pointer"
                                onError={(e) => {
                                    e.currentTarget.onerror = null;
                                    e.currentTarget.src = user;
                                }}
                            />
                        </Button>
                    </div>
                ) : (
                    <div className="d-flex align-items-center">
                        <div className="me-2">
                            <Image
                                src={user}
                                height="48"
                                width="48"
                                loading="lazy"
                                alt={row.name || "Product Image"}
                                className="fm-list-thumb"
                            />
                        </div>
                    </div>
                );
            },
        },
        {
            name: getFormattedMessage("globally.input.name.label"),
            selector: (row) => row.name,
            className: "product-name",
            sortField: "name",
            sortable: true,
            cell: (row) => (
                <div className="d-flex align-items-center gap-2 flex-wrap">
                    <span>{row.name}</span>
                    {row.is_active === false && (
                        <LifecycleStatusBadge record={row} mode="master" />
                    )}
                </div>
            ),
        },
        {
            name: getFormattedMessage("globally.code.label"),
            selector: (row) => (
                <span className="badge bg-light-danger d-flex">
                    <span className="overflow-hidden text-truncate">{row.code}</span>
                </span>
            ),
            sortField: "code",
            sortable: true,
        },
        {
            name: getFormattedMessage("brand.title"),
            selector: (row) => row.brand_name,
            sortField: "brand_name",
            sortable: false,
        },
        {
            name: getFormattedMessage("price.title"),
            selector: (row) => row.product_price,
            cell: (row) => (
                <div className="d-flex flex-column gap-1 py-1">
                    <span>
                        <span className="text-muted fs-small me-1">MRP:</span>
                        <span className="fw-semibold">{row.product_price}</span>
                    </span>
                    <span className="fs-small">
                        <span className="text-muted me-1">Showroom:</span>
                        {row.showroom_price ? (
                            <span className="fw-medium">{row.showroom_price}</span>
                        ) : (
                            <span className="text-muted fst-italic">Not Set</span>
                        )}
                    </span>
                    <span className="fs-small">
                        <span className="text-muted me-1">Wholesale:</span>
                        {row.wholesale_price ? (
                            <span className="fw-medium">{row.wholesale_price}</span>
                        ) : (
                            <span className="text-muted fst-italic">Not Set</span>
                        )}
                    </span>
                </div>
            ),
        },
        {
            name: getFormattedMessage("product.input.product-unit.label"),
            sortField: "product_unit",
            sortable: true,
            cell: (row) => {
                return (
                    row.product_unit && (
                        <span className="badge bg-light-success">
                            <span>{row.product_unit}</span>
                        </span>
                    )
                );
            },
        },
        {
            name: selectedWarehouse ? `${selectedWarehouse.name} Stock` : "Total Stock",
            selector: (row) =>
                selectedWarehouse
                    ? getRootProductWarehouseStock(row.sub_products, selectedWarehouse)
                    : row.in_stock,
            sortField: "in_stock",
            sortable: false,
            cell: (row) => {
                const qty = selectedWarehouse
                    ? getRootProductWarehouseStock(row.sub_products, selectedWarehouse)
                    : row.in_stock;
                return (
                    <div className="sm-stock-cell">
                        <span
                            className={`sm-stock-cell__qty ${
                                Number(qty) <= 0 ? "sm-stock-cell__qty--zero" : ""
                            }`}
                        >
                            {qty}
                        </span>
                        <button
                            type="button"
                            className="sm-stock-breakdown-btn"
                            aria-label={`View stock breakdown for ${row.name}`}
                            onClick={(e) => {
                                e.stopPropagation();
                                setBreakdownTarget(row);
                            }}
                        >
                            Breakdown
                        </button>
                    </div>
                );
            },
        },
        {
            name: getFormattedMessage(
                "globally.react-table.column.created-date.label"
            ),
            selector: (row) => row.date,
            sortField: "created_at",
            sortable: true,
            cell: (row) => {
                return (
                    <span className="badge bg-light-info">
                        <div className="mb-1">{row.time}</div>
                        {row.date}
                    </span>
                );
            },
        },
        {
            name: getFormattedMessage("react-data-table.action.column.label"),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            width: "155px",
            cell: (row) => (
                <ActionButton
                    isViewIcon={getPermission(allConfigData?.permissions, Permissions.VIEW_PRODUCTS)}
                    goToDetailScreen={goToProductDetailPage}
                    isQuickPriceMode={getPermission(allConfigData?.permissions, Permissions.EDIT_PRODUCTS)}
                    onQuickPriceClick={openQuickPriceModal}
                    item={row}
                    goToEditProduct={goToEditProduct}
                    isEditMode={getPermission(allConfigData?.permissions, Permissions.EDIT_PRODUCTS)}
                    onClickDeleteModel={onClickDeleteModel}
                    isDeleteMode={getPermission(allConfigData?.permissions, Permissions.DELETE_PRODUCTS)}
                />
            ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("products.title")} />
            {activeImport && (activeImport.status === "pending" || activeImport.status === "processing") && (
                <div className="alert alert-primary d-flex align-items-center justify-content-between py-2 px-3 mb-3 shadow-sm rounded" role="alert">
                    <div className="d-flex align-items-center">
                        <span className="spinner-border spinner-border-sm text-primary me-3" role="status" />
                        <div>
                            <span className="fw-bold">Product Import in progress:</span>{" "}
                            <span>{activeImport.processed_rows || 0} of {activeImport.total_rows || 0} rows processed ({activeImport.progress_percentage || 0}%)</span>
                            {activeImport.failed_rows > 0 && (
                                <span className="badge bg-danger ms-2">{activeImport.failed_rows} failed</span>
                            )}
                        </div>
                    </div>
                    <button
                        type="button"
                        className="btn btn-sm btn-primary"
                        onClick={() => {
                            setImportTab("monitor");
                            setimportProduct(true);
                        }}
                    >
                        View Live Progress
                    </button>
                </div>
            )}
            <div className="sm-warehouse-filter-bar">
                <div className="sm-warehouse-filter-bar__left">
                    <label
                        id="admin-product-warehouse-filter-label"
                        htmlFor="admin-product-warehouse-filter"
                        className="sm-warehouse-filter-bar__label"
                    >
                        Warehouse Stock View:
                    </label>
                    <WarehouseStockFilterDropdown
                        id="admin-product-warehouse-filter"
                        labelId="admin-product-warehouse-filter-label"
                        value={selectedWarehouseKey}
                        warehouses={warehouseList}
                        onChange={setSelectedWarehouseKey}
                    />
                </div>
                <span className="sm-warehouse-count-pill">
                    {warehouseList.length}{" "}
                    {warehouseList.length === 1 ? "Warehouse" : "Warehouses"}
                </span>
            </div>
            <ReactDataTable
                columns={columns}
                items={itemsValue}
                onChange={onChange}
                isLoading={isLoading}
                totalRows={totalRecord}
                toolbarVariant="products-orange"
                searchPlaceholder="Search products by name, SKU, code or brand..."
                {...(getPermission(allConfigData?.permissions, Permissions.CREATE_PRODUCTS) &&
                {
                    to: "/user/products/create",
                    buttonValue: getFormattedMessage("product.create.title")
                }
                )}
                isShowFilterField={getPermission(allConfigData?.permissions, Permissions.CREATE_PRODUCTS)}
                isUnitFilter
                title={getFormattedMessage("product.input.product-unit.label")}
                goToImport={handleClose}
                isExportDropdown={true}
                isImportDropdown={true}
                onExcelClick={onExcelClick}
                isProductCategoryFilter
                isBrandFilter
                brandFilterTitle={getFormattedMessage(
                    "brand.title"
                )}
                productCategoryFilterTitle={getFormattedMessage(
                    "product-category.title"
                )}
                isLifecycleFilter
                lifecycleMode="master"
                callAPIAfterImport={callAPIAfterImport}
                isCallFetchDataApi={isCallFetchDataApi}
            />
            <DeleteMainProduct
                onClickDeleteModel={onClickDeleteModel}
                deleteModel={deleteModel}
                onDelete={isDelete}
            />
            <QuickPriceEditModal
                show={quickPriceModalOpen}
                handleClose={() => {
                    setQuickPriceModalOpen(false);
                    setQuickPriceRow(null);
                }}
                productRow={quickPriceRow}
                onSuccess={() => fetchAllMainProducts(lastTableFilter, false)}
            />
            <WarehouseStockBreakdownDrawer
                show={Boolean(breakdownTarget)}
                onHide={() => setBreakdownTarget(null)}
                title={breakdownTarget?.name}
                code={breakdownTarget?.code}
                totalStock={breakdownTarget?.in_stock ?? 0}
                warehouseRows={
                    breakdownTarget
                        ? buildWarehouseBreakdownRows(
                              warehouseList,
                              breakdownTarget.sub_products
                          )
                        : []
                }
            />
            {isOpen && lightBoxImage.length !== 0 && (
                <ProductImageLightBox
                    setIsOpen={setIsOpen}
                    isOpen={isOpen}
                    lightBoxImage={lightBoxImage}
                />
            )}
            {importProduct && (
                <ImportProductModel
                    handleClose={handleClose}
                    show={importProduct}
                    initialTab={importTab}
                />
            )}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const {
        products,
        totalRecord,
        isLoading,
        frontSetting,
        productUnitId,
        allConfigData,
        callAPIAfterImport,
        isCallFetchDataApi
    } = state;
    return {
        products,
        totalRecord,
        isLoading,
        frontSetting,
        productUnitId,
        allConfigData,
        callAPIAfterImport,
        isCallFetchDataApi
    };
};

export default connect(mapStateToProps, {
    fetchAllMainProducts,
    productExcelAction,
})(Product);
