import React, { useEffect, useState } from 'react';
import { connect, useDispatch, useSelector } from 'react-redux';
import { Link, useNavigate, useParams } from 'react-router-dom';
import moment from 'moment';
import { Image } from 'react-bootstrap-v5';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faArrowLeft,
    faBoxesStacked,
    faPlus,
    faTags,
} from '@fortawesome/free-solid-svg-icons';
import MasterLayout from '../MasterLayout';
import TopProgressBar from '../../shared/components/loaders/TopProgressBar';
import TabTitle from '../../shared/tab-title/TabTitle';
import ReactDataTable from '../../shared/table/ReactDataTable';
import ActionButton from '../../shared/action-buttons/ActionButton';
import DeleteMainProduct from '../product/DeleteMainProduct';
import QuickPriceEditModal from '../product/QuickPriceEditModal';
import WarehouseStockBreakdownDrawer from '../product/WarehouseStockBreakdownDrawer';
import apiConfig from '../../config/apiConfig';
import { apiBaseURL, Permissions } from '../../constants';
import { fetchAllMainProducts } from '../../store/action/productAction';
import { fetchAllWarehouses } from '../../store/action/warehouseAction';
import { productExcelAction } from '../../store/action/productExcelAction';
import {
    currencySymbolHandling,
    getFormattedDate,
    getFormattedMessage,
    getPermission,
    placeholderText,
} from '../../shared/sharedMethod';
import { formatPriceTierSummary } from '../product/productPriceHelpers';
import {
    buildWarehouseBreakdownRows,
    extractWarehouseList,
    getRootProductTotalStock,
} from '../product/productWarehouseStockHelpers';
import defaultCategoryImg from '../../assets/images/productCategory_logo.jpeg';
import defaultProductImg from '../../assets/images/brand_logo.png';

const CategoryProductsPage = (props) => {
    const {
        fetchAllMainProducts,
        products,
        totalRecord,
        isLoading,
        frontSetting,
        productExcelAction,
        productUnitId,
        allConfigData,
        isCallFetchDataApi,
    } = props;

    const { categoryId } = useParams();
    const navigate = useNavigate();
    const dispatch = useDispatch();
    const warehouses = useSelector((state) => state.warehouses);

    const [category, setCategory] = useState(null);
    const [categoryLoading, setCategoryLoading] = useState(true);
    const [categoryError, setCategoryError] = useState('');
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [quickPriceModalOpen, setQuickPriceModalOpen] = useState(false);
    const [quickPriceRow, setQuickPriceRow] = useState(null);
    const [breakdownTarget, setBreakdownTarget] = useState(null);
    const [lastTableFilter, setLastTableFilter] = useState({ page: 1, pageSize: 10 });
    const [isWarehouseValue, setIsWarehouseValue] = useState(false);

    useEffect(() => {
        dispatch(fetchAllWarehouses());
    }, [dispatch]);

    useEffect(() => {
        let active = true;
        setCategoryLoading(true);
        setCategoryError('');
        apiConfig
            .get(`${apiBaseURL.PRODUCTS_CATEGORIES}/${categoryId}`)
            .then((response) => {
                if (!active) return;
                const data = response?.data?.data;
                setCategory({
                    id: data?.id ?? categoryId,
                    name: data?.attributes?.name || `Category #${categoryId}`,
                    image: data?.attributes?.image || '',
                    products_count: Number(data?.attributes?.products_count ?? 0),
                });
            })
            .catch(() => {
                if (!active) return;
                setCategoryError('Unable to load this product category.');
            })
            .finally(() => {
                if (active) setCategoryLoading(false);
            });
        return () => {
            active = false;
        };
    }, [categoryId]);

    useEffect(() => {
        if (isWarehouseValue === true) {
            productExcelAction(setIsWarehouseValue, true, productUnitId);
        }
    }, [isWarehouseValue, productUnitId, productExcelAction]);

    const warehouseList = extractWarehouseList(
        warehouses,
        (products || []).flatMap((p) => p?.attributes?.products || [])
    );

    const onChange = (filter) => {
        const scopedFilter = {
            ...filter,
            product_category_id: categoryId,
        };
        setLastTableFilter(scopedFilter);
        fetchAllMainProducts(scopedFilter, true);
    };

    const onClickDeleteModel = (item = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(item);
    };

    const currencySymbol = frontSetting?.value?.currency_symbol || '$';
    const formattedPrice = (val) => currencySymbolHandling(allConfigData, currencySymbol, val);

    const itemsValue = (products || []).map((product) => {
        const subProducts = product?.attributes?.products || [];
        const product_price =
            product.attributes?.min_price == product.attributes?.max_price
                ? formattedPrice(product.attributes?.min_price)
                : `${formattedPrice(product.attributes?.min_price)} - ${formattedPrice(product.attributes?.max_price)}`;

        return {
            name: product?.attributes?.name,
            code: product?.attributes?.code,
            date: getFormattedDate(subProducts[0]?.created_at, allConfigData),
            time: moment(subProducts[0]?.created_at).format('LT'),
            brand_name: subProducts[0]?.brand_name || '',
            product_price,
            showroom_price: formatPriceTierSummary(subProducts, 'showroom_price', allConfigData, currencySymbol),
            wholesale_price: formatPriceTierSummary(subProducts, 'wholesale_price', allConfigData, currencySymbol),
            product_unit: product?.attributes?.product_unit?.name || 'N/A',
            in_stock: getRootProductTotalStock(subProducts),
            images: product?.attributes?.images,
            sub_products: subProducts,
            id: product.id,
        };
    });

    const canCreateProduct = getPermission(allConfigData?.permissions, Permissions.CREATE_PRODUCTS);
    const createProductUrl = `/user/products/create?product_category_id=${encodeURIComponent(categoryId)}`;
    const categoryDisplayName = category?.name || `Category #${categoryId}`;
    const displayCount = typeof totalRecord === 'number' ? totalRecord : category?.products_count ?? 0;

    const columns = [
        {
            name: getFormattedMessage('product.title'),
            sortField: 'name',
            sortable: false,
            cell: (row) => {
                const imageUrl = row.images?.imageUrls?.[0] || defaultProductImg;
                return (
                    <div className="d-flex align-items-center">
                        <div className="me-2">
                            <Image
                                src={imageUrl}
                                height="44"
                                width="44"
                                alt={row.name || 'Product Image'}
                                className="image image-circle image-mini rounded"
                                onError={(e) => {
                                    e.currentTarget.onerror = null;
                                    e.currentTarget.src = defaultProductImg;
                                }}
                            />
                        </div>
                        <div className="d-flex flex-column">
                            <Link
                                to={`/user/products/detail/${row.id}`}
                                className="sm-category-name-link fw-semibold text-decoration-none"
                            >
                                {row.name}
                            </Link>
                            <span className="text-muted small">{row.code || '—'}</span>
                        </div>
                    </div>
                );
            },
        },
        {
            name: getFormattedMessage('brand.title'),
            selector: (row) => row.brand_name,
            sortable: false,
            cell: (row) => row.brand_name || <span className="text-muted">—</span>,
        },
        {
            name: getFormattedMessage('product.product-details.unit.label'),
            selector: (row) => row.product_unit,
            sortable: false,
            cell: (row) => (
                <span className="badge bg-light-success">{row.product_unit}</span>
            ),
        },
        {
            name: getFormattedMessage('product.table.price.column.label'),
            selector: (row) => row.product_price,
            sortable: false,
        },
        {
            name: 'Current Stock',
            selector: (row) => row.in_stock,
            sortable: false,
            cell: (row) => (
                <div className="sm-stock-cell">
                    <span className={`sm-stock-cell__qty ${Number(row.in_stock) <= 0 ? 'sm-stock-cell__qty--zero' : ''}`}>
                        {row.in_stock}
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
            ),
        },
        {
            name: getFormattedMessage('react-data-table.action.column.label'),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            width: '155px',
            cell: (row) => (
                <ActionButton
                    isViewIcon={getPermission(allConfigData?.permissions, Permissions.VIEW_PRODUCTS)}
                    goToDetailScreen={(item) => navigate(`/user/products/detail/${typeof item === 'object' ? item.id : item}`)}
                    isQuickPriceMode={getPermission(allConfigData?.permissions, Permissions.EDIT_PRODUCTS)}
                    onQuickPriceClick={(item) => {
                        setQuickPriceRow(item);
                        setQuickPriceModalOpen(true);
                    }}
                    item={row}
                    goToEditProduct={(item) => navigate(`/user/products/edit/${item.id}`)}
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
            <TabTitle title={`${categoryDisplayName} - ${placeholderText('products.title')}`} />

            {/* Breadcrumb & Back */}
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <nav aria-label="breadcrumb">
                    <ol className="breadcrumb mb-0 small">
                        <li className="breadcrumb-item">
                            <Link to="/user/products" className="text-decoration-none text-muted">
                                Products
                            </Link>
                        </li>
                        <li className="breadcrumb-item">
                            <Link to="/user/product-categories" className="text-decoration-none text-muted">
                                Categories
                            </Link>
                        </li>
                        <li className="breadcrumb-item active fw-semibold" aria-current="page" style={{ color: '#092B48' }}>
                            {categoryDisplayName}
                        </li>
                    </ol>
                </nav>

                <Link to="/user/product-categories" className="btn btn-sm sm-btn-reset px-3">
                    <FontAwesomeIcon icon={faArrowLeft} className="me-2" />
                    Back to Categories
                </Link>
            </div>

            {categoryError ? (
                <div className="card border p-5 text-center" data-testid="category-not-found">
                    <FontAwesomeIcon icon={faTags} className="fs-1 mb-3" style={{ color: '#F97316' }} />
                    <h4 className="fw-bold mb-2" style={{ color: '#092B48' }}>Category Not Found</h4>
                    <p className="text-muted mb-3">{categoryError}</p>
                    <div>
                        <Link to="/user/product-categories" className="btn sm-btn-orange px-4">
                            Back to Categories
                        </Link>
                    </div>
                </div>
            ) : (
                <>
                    {/* Category Header Card */}
                    <div className="card sm-category-header-card mb-4" data-testid="category-products-header">
                        <div className="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div className="d-flex align-items-center gap-3">
                                <img
                                    src={category?.image || defaultCategoryImg}
                                    alt={categoryDisplayName}
                                    className="sm-category-hero-img"
                                    onError={(e) => {
                                        e.currentTarget.onerror = null;
                                        e.currentTarget.src = defaultCategoryImg;
                                    }}
                                />
                                <div>
                                    <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <h2 className="fw-bold mb-0" style={{ color: '#092B48' }}>
                                            {categoryDisplayName}
                                        </h2>
                                        <span className="badge sm-category-count-badge">
                                            <FontAwesomeIcon icon={faBoxesStacked} className="me-1" />
                                            {displayCount} {displayCount === 1 ? 'Product' : 'Products'}
                                        </span>
                                    </div>
                                    <p className="text-muted small mb-0">
                                        Viewing products assigned to <strong>{categoryDisplayName}</strong>.
                                    </p>
                                </div>
                            </div>
                            {canCreateProduct && (
                                <Link to={createProductUrl} className="btn sm-btn-orange px-3">
                                    <FontAwesomeIcon icon={faPlus} className="me-2" />
                                    Create Product
                                </Link>
                            )}
                        </div>
                    </div>

                    {!isLoading && !categoryLoading && itemsValue.length === 0 ? (
                        <div className="card border p-5 text-center" data-testid="category-products-empty-state">
                            <FontAwesomeIcon icon={faBoxesStacked} className="fs-1 mb-3" style={{ color: '#F97316' }} />
                            <h5 className="fw-bold mb-1" style={{ color: '#092B48' }}>
                                No products in {categoryDisplayName} yet
                            </h5>
                            <p className="text-muted small mb-3">
                                Add a product to start building inventory under <strong>{categoryDisplayName}</strong>.
                            </p>
                            <div className="d-flex justify-content-center gap-2">
                                <Link to="/user/product-categories" className="btn btn-sm sm-btn-reset px-3">
                                    Back to Categories
                                </Link>
                                {canCreateProduct && (
                                    <Link to={createProductUrl} className="btn btn-sm sm-btn-orange px-3">
                                        <FontAwesomeIcon icon={faPlus} className="me-1" />
                                        Add Product
                                    </Link>
                                )}
                            </div>
                        </div>
                    ) : (
                        <ReactDataTable
                            columns={columns}
                            items={itemsValue}
                            onChange={onChange}
                            isLoading={isLoading}
                            totalRows={totalRecord}
                            toolbarVariant="products-orange"
                            searchPlaceholder={`Search products in ${categoryDisplayName}...`}
                            isShowFilterField={canCreateProduct}
                            isUnitFilter
                            isBrandFilter
                            isProductCategoryFilter={false}
                            title={getFormattedMessage('product.input.product-unit.label')}
                            brandFilterTitle={getFormattedMessage('brand.title')}
                            onExcelClick={() => setIsWarehouseValue(true)}
                            isCallFetchDataApi={isCallFetchDataApi}
                        />
                    )}
                </>
            )}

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
                        ? buildWarehouseBreakdownRows(warehouseList, breakdownTarget.sub_products)
                        : []
                }
            />
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { products, totalRecord, isLoading, frontSetting, productUnitId, allConfigData, isCallFetchDataApi } = state;
    return { products, totalRecord, isLoading, frontSetting, productUnitId, allConfigData, isCallFetchDataApi };
};

export default connect(mapStateToProps, { fetchAllMainProducts, productExcelAction })(CategoryProductsPage);
