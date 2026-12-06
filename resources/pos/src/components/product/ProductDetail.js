import React, { useEffect, useState } from "react";
import { connect, useDispatch, useSelector } from "react-redux";
import { Button, Image, Table } from "react-bootstrap-v5";
import { useNavigate, useParams } from "react-router-dom";
import Carousel from "react-elastic-carousel";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import { fetchMainProduct } from "../../store/action/productAction";
import HeaderTitle from "../header/HeaderTitle";
import user from "../../assets/images/brand_logo.png";
import {
    getFormattedMessage,
    placeholderText,
    currencySymbolHandling,
    getFormattedDate,
    getPermission,
} from "../../shared/sharedMethod";
import Spinner from "../../shared/components/loaders/Spinner";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import WareHouseDetailsModal from "./WareHouseDetailsModal";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faEdit, faEye, faTrash } from "@fortawesome/free-solid-svg-icons";
import EditSubProductModal from "./EditSubProductModal";
import DeleteProduct from "./DeleteProduct";
import CreateSubProductModal from "./CreateSubProductModal";
import { Permissions } from "../../constants";
import { canViewProductCost, formatOptionalPrice } from "./productPriceHelpers";
import WarehouseStockBreakdownDrawer from "./WarehouseStockBreakdownDrawer";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import {
    buildWarehouseBreakdownRows,
    extractWarehouseList,
} from "./productWarehouseStockHelpers";

const ProductDetail = (props) => {
    const { products, fetchMainProduct, isLoading, frontSetting, allConfigData } =
        props;
    const dispatch = useDispatch();
    const warehouses = useSelector((state) => state.warehouses);
    const showProductCost = canViewProductCost(allConfigData?.permissions);
    const currencySymbol = frontSetting?.value?.currency_symbol || "";
    const { id } = useParams();
    const navigate = useNavigate();
    const product = Array.isArray(products)
        ? products.find((item) => String(item?.id) === String(id)) || null
        : null;

    const [showWarehouseModal, setShowWarehouseModal] = useState(false);
    const [showEditSubProductModal, setShowEditSubProductModal] = useState(false);
    const [showCreateSubProductModal, setShowCreateSubProductModal] = useState(false);
    const [productData, setProductData] = useState({});
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [activeImgIdx, setActiveImgIdx] = useState(0);
    const [loadError, setLoadError] = useState(null);
    const [breakdownTarget, setBreakdownTarget] = useState(null);

    useEffect(() => {
        let active = true;
        setLoadError(null);
        Promise.resolve(fetchMainProduct(id)).catch((err) => {
            if (active) {
                setLoadError(
                    err?.data?.message ||
                        "Product not found, deleted, or you do not have permission to view it."
                );
            }
        });
        return () => {
            active = false;
        };
    }, [id, fetchMainProduct]);

    useEffect(() => {
        if (!Array.isArray(warehouses) || warehouses.length === 0) {
            dispatch(fetchAllWarehouses());
        }
    }, [dispatch, warehouses]);

    const sliderImage = product?.attributes?.images?.imageUrls || [];
    const allProducts = product?.attributes?.products || [];
    const warehouseColumns = extractWarehouseList(warehouses, allProducts);

    const commonDataForNewProduct = {
        name: allProducts[0]?.name || "",
        product_code: allProducts[0]?.product_code || "",
        product_type: product?.attributes?.product_type,
        barcode_symbol: allProducts[0]?.barcode_symbol,
        product_category_id: allProducts[0]?.product_category_id,
        brand_id: allProducts[0]?.brand_id,
        product_unit: allProducts[0]?.product_unit,
        sale_unit: allProducts[0]?.sale_unit,
        purchase_unit: allProducts[0]?.purchase_unit,
        quantity_limit: allProducts[0]?.quantity_limit,
        notes: allProducts[0]?.notes,
        main_product_id: product?.id,
        variation: product?.attributes?.variation,
        variationTypes: Array.isArray(product?.attributes?.variation?.variation_types)
            ? product.attributes.variation.variation_types.filter(
                  (variationType) =>
                      !(product?.attributes?.variation_types || []).some(
                          (productVariationType) =>
                              variationType.id === productVariationType.id &&
                              variationType.name === productVariationType.name
                      )
              )
            : [],
    };

    const openWareHouseDetailModal = (data) => {
        setShowWarehouseModal(true);
        setProductData(data);
    }

    const onClickDeleteModel = (isDelete = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(isDelete);
    };

    const openEditSubProductModal = (data) => {
        setProductData(data);
        setShowEditSubProductModal(true);
    }

    const openCreateSubProductModal = () => {
        setProductData(commonDataForNewProduct);
        setShowCreateSubProductModal(true);
    }

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle
                title={getFormattedMessage("product.product-details.title")}
                to="/user/products"
            />
            <TabTitle
                title={placeholderText("product.product-details.title")}
            />
            <div className="card card-body">
                <div className="row">
                    {isLoading && !product ? (
                        <Spinner />
                    ) : loadError || !product ? (
                        <div className="col-12 py-4">
                            <div className="alert alert-danger d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-0" role="alert">
                                <div>
                                    <h5 className="alert-heading mb-1">Unable to load product</h5>
                                    <p className="mb-0">
                                        {loadError || "The requested product does not exist or could not be loaded."}
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="primary"
                                    size="sm"
                                    onClick={() => navigate("/user/products")}
                                >
                                    Back to Products
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <>

                            <div className="col-xxl-7">
                                <table className="table table-responsive gy-7 main-product-details">
                                    <tbody>
                                        <tr>
                                            <th className="py-4" scope="row">
                                                {getFormattedMessage(
                                                    "product.product-details.code-product.label"
                                                )}
                                            </th>
                                            <td className="py-4">
                                                {product &&
                                                    product.attributes &&
                                                    product.attributes.code}
                                            </td>
                                        </tr>
                                        <tr>
                                            <th className="py-4" scope="row">
                                                {getFormattedMessage(
                                                    "product.title"
                                                )}
                                            </th>
                                            <td className="py-4">
                                                {product &&
                                                    product.attributes &&
                                                    product.attributes.name}
                                            </td>
                                        </tr>
                                        <tr>
                                            <th className="py-4" scope="row">
                                                {getFormattedMessage(
                                                    "product.type.label"
                                                )}
                                            </th>
                                            <td className="py-4">
                                                {product &&
                                                    product.attributes &&
                                                    product.attributes.product_type == 1 ? getFormattedMessage('products.type.single-type.label') : getFormattedMessage('variation.title')}
                                            </td>
                                        </tr>
                                        <tr>
                                            <th>
                                                {getFormattedMessage(
                                                    "product.product-details.category.label"
                                                )}
                                            </th>
                                            <td className="py-4">
                                                {allProducts[0]?.product_category_name || "N/A"}
                                            </td>
                                        </tr>
                                        <tr>
                                            <th>
                                                {getFormattedMessage(
                                                    "brand.title"
                                                )}
                                            </th>
                                            <td className="py-4">
                                                {allProducts[0]?.brand_name || "N/A"}
                                            </td>
                                        </tr>
                                        <tr>
                                            <th>
                                                {getFormattedMessage(
                                                    "unit.title"
                                                )}
                                            </th>
                                            <td className="py-4">
                                                {(allProducts[0]?.product_unit_name?.name ||
                                                    product?.attributes?.product_unit?.name) && (
                                                    <span className="badge bg-light-success">
                                                        <span>
                                                            {allProducts[0]?.product_unit_name?.name ||
                                                                product?.attributes?.product_unit?.name}
                                                        </span>
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                        {allProducts[0]?.expiry_date && <tr>
                                            <th>
                                                {getFormattedMessage("expiry.date.title")}
                                            </th>
                                            <td className="py-4">
                                                {getFormattedDate(allProducts[0].expiry_date, allConfigData)}
                                            </td>
                                        </tr>}

                                    </tbody>
                                </table>
                            </div>
                            <div className="col-xxl-5 d-flex justify-content-center align-items-center">
                                <div className="fm-detail-gallery">
                                    <div className="fm-detail-main-stage">
                                        <Image
                                            src={
                                                sliderImage && sliderImage.length > 0
                                                    ? sliderImage[activeImgIdx] || sliderImage[0]
                                                    : user
                                            }
                                            alt={product?.attributes?.name || "Product Image"}
                                            loading="lazy"
                                            onError={(e) => {
                                                e.currentTarget.onerror = null;
                                                e.currentTarget.src = user;
                                            }}
                                        />
                                    </div>
                                    {sliderImage && sliderImage.length > 1 && (
                                        <div className="fm-detail-thumbs">
                                            {sliderImage.map((img, i) => (
                                                <button
                                                    type="button"
                                                    key={i}
                                                    className={`fm-detail-thumb-btn ${
                                                        i === activeImgIdx ? "active" : ""
                                                    }`}
                                                    onClick={() => setActiveImgIdx(i)}
                                                >
                                                    <img src={img} alt={`Thumb ${i + 1}`} loading="lazy" />
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </>
                    )}
                </div>
            </div>
            {allProducts && allProducts.length !== 0 && <div className="card card-body mt-2">
                {getPermission(allConfigData?.permissions, Permissions.CREATE_PRODUCTS) &&
                    product.attributes.product_type == 2 && commonDataForNewProduct.variationTypes.length !== 0 &&
                    <div className="text-end mb-2 ">
                        <Button
                            type="button"
                            variant="primary"
                            onClick={openCreateSubProductModal}
                            className="btn-light-primary"
                        >
                            {getFormattedMessage("product.create.title")}
                        </Button>
                    </div>
                }
                <div>
                    <Table responsive="md">
                        <thead>
                            <tr>
                                {product.attributes.product_type == 2 &&
                                    <th>
                                        {getFormattedMessage(
                                            "variations.title"
                                        )}
                                    </th>
                                }
                                {showProductCost && (
                                    <th>
                                        {getFormattedMessage(
                                            "product.product-details.cost.label"
                                        )}
                                    </th>
                                )}
                                <th>
                                    {getFormattedMessage(
                                        "price.title"
                                    )}{" "}
                                    (MRP)
                                </th>
                                <th>Showroom Price</th>
                                <th>Wholesale Price</th>

                                <th>
                                    {getFormattedMessage(
                                        "globally.detail.tax"
                                    )}
                                </th>
                                <th>Total Stock</th>
                                <th>
                                    {getFormattedMessage(
                                        "dashboard.stockAlert.title"
                                    )}
                                </th>
                                <th className="text-center">
                                    {getFormattedMessage(
                                        "react-data-table.action.column.label"
                                    )}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {allProducts && allProducts.map((data, index) =>

                                <tr key={index}>
                                    {product?.attributes?.product_type == 2 &&
                                        <td className="py-4">
                                            <div className="fw-semibold">
                                                {product?.attributes?.name ? `${product.attributes.name} — ` : ""}
                                                {data?.variation_product
                                                    ? `${data.variation_product.variation_name}(${data.variation_product.variation_type_name})`
                                                    : data?.name || data?.code || "N/A"}
                                            </div>
                                            {data?.code && (
                                                <div className="text-muted small">SKU: {data.code}</div>
                                            )}
                                        </td>
                                    }
                                    {showProductCost && (
                                        <td className="py-4">
                                            {formatOptionalPrice(
                                                data.product_cost,
                                                allConfigData,
                                                currencySymbol
                                            ) ?? <span className="text-muted fst-italic">Not Set</span>}
                                        </td>
                                    )}
                                    <td className="py-4">
                                        {currencySymbolHandling(
                                            allConfigData,
                                            currencySymbol,
                                            data.product_price
                                        )}
                                    </td>
                                    <td className="py-4">
                                        {formatOptionalPrice(
                                            data.showroom_price,
                                            allConfigData,
                                            currencySymbol
                                        ) ?? <span className="badge bg-light-secondary text-muted">Not Set</span>}
                                    </td>
                                    <td className="py-4">
                                        {formatOptionalPrice(
                                            data.wholesale_price,
                                            allConfigData,
                                            currencySymbol
                                        ) ?? <span className="badge bg-light-secondary text-muted">Not Set</span>}
                                    </td>

                                    <td className="py-4">
                                        {data.order_tax
                                            ? data.order_tax
                                            : 0}
                                        %
                                    </td>
                                    <td className="py-4">
                                        <div className="sm-stock-cell">
                                            <span
                                                className={`sm-stock-cell__qty ${
                                                    Number(data.in_stock ?? 0) <= 0
                                                        ? "sm-stock-cell__qty--zero"
                                                        : ""
                                                }`}
                                            >
                                                {data.in_stock ? data.in_stock : 0}
                                            </span>
                                            <button
                                                type="button"
                                                className="sm-stock-breakdown-btn"
                                                aria-label={`View stock breakdown for ${
                                                    product?.attributes?.name
                                                        ? `${product.attributes.name}${data?.variation_product?.variation_type_name ? ` — ${data.variation_product.variation_type_name}` : ""}`
                                                        : data?.code || "variation"
                                                }`}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    setBreakdownTarget(data);
                                                }}
                                            >
                                                Breakdown
                                            </button>
                                        </div>
                                    </td>
                                    <td className="py-4">
                                        {data.stock_alert && data.stock_alert !== 'null' ? data.stock_alert :  0}
                                    </td>
                                    <td className="py-4">
                                        <div className="text-center">
                                            <button title={placeholderText('globally.view.tooltip.label')}
                                                className='btn text-success px-2 fs-3 ps-0 border-0'
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    openWareHouseDetailModal(data)
                                                }}>
                                                <FontAwesomeIcon icon={faEye} />
                                            </button>
                                            {getPermission(allConfigData?.permissions, Permissions.EDIT_PRODUCTS) && 
                                                <button title={placeholderText('globally.view.tooltip.label')}
                                                className='btn text-primary px-2 fs-3 ps-0 border-0'
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    openEditSubProductModal(data)
                                                }}>
                                                <FontAwesomeIcon icon={faEdit} />
                                            </button>}
                                            {getPermission(allConfigData?.permissions, Permissions.DELETE_PRODUCTS) && 
                                                product.attributes.product_type == 2 && allProducts.length > 1 &&
                                                <button title={placeholderText('globally.delete.tooltip.label')}
                                                    className='btn text-danger px-2 fs-3 ps-0 border-0'
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        onClickDeleteModel(data);
                                                    }}
                                                >
                                                    <FontAwesomeIcon icon={faTrash} />
                                                </button>
                                            }
                                        </div>
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </Table>
                    <DeleteProduct
                        onClickDeleteModel={onClickDeleteModel}
                        deleteModel={deleteModel}
                        onDelete={isDelete}
                    />
                    <CreateSubProductModal show={showCreateSubProductModal} setShow={setShowCreateSubProductModal} commonData={commonDataForNewProduct} />
                    <EditSubProductModal show={showEditSubProductModal} setShow={setShowEditSubProductModal} productData={productData} />
                    <WareHouseDetailsModal show={showWarehouseModal} productData={productData} setShow={setShowWarehouseModal} />
                    <WarehouseStockBreakdownDrawer
                        show={Boolean(breakdownTarget)}
                        onHide={() => setBreakdownTarget(null)}
                        title={
                            breakdownTarget?.variation_product
                                ? `${product?.attributes?.name || ""} — ${breakdownTarget.variation_product.variation_name} (${breakdownTarget.variation_product.variation_type_name})`
                                : product?.attributes?.name
                        }
                        code={breakdownTarget?.code}
                        totalStock={breakdownTarget?.in_stock ?? 0}
                        warehouseRows={
                            breakdownTarget
                                ? buildWarehouseBreakdownRows(warehouseColumns, [
                                      breakdownTarget,
                                  ])
                                : []
                        }
                    />
                </div>
            </div>}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { products, isLoading, frontSetting, allConfigData } = state;
    return { products, isLoading, frontSetting, allConfigData };
};

export default connect(mapStateToProps, { fetchMainProduct })(ProductDetail);
