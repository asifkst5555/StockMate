import React, { useMemo, useState } from 'react';
import { connect } from 'react-redux';
import { Link, useNavigate } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faTags, faBoxesStacked, faFolderOpen, faLayerGroup } from '@fortawesome/free-solid-svg-icons';
import MasterLayout from '../MasterLayout';
import { fetchProductCategories } from '../../store/action/productCategoryAction';
import ReactDataTable from '../../shared/table/ReactDataTable';
import DeleteProductCategory from './DeleteProductCategory';
import CreateProductCategory from './CreateProductCategory';
import EditProductCategory from './EditProductCategory';
import TabTitle from '../../shared/tab-title/TabTitle';
import { getFormattedMessage, getPermission, placeholderText } from '../../shared/sharedMethod';
import user from '../../assets/images/productCategory_logo.jpeg';
import ActionButton from '../../shared/action-buttons/ActionButton';
import { Permissions } from '../../constants';
import TopProgressBar from '../../shared/components/loaders/TopProgressBar';
import LifecycleStatusBadge from '../../shared/lifecycle/LifecycleStatusBadge';

const ProductCategory = (props) => {
    const {
        fetchProductCategories,
        productCategories,
        totalRecord,
        isLoading,
        isCallFetchDataApi,
        allConfigData,
    } = props;
    const navigate = useNavigate();
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [editModel, setEditModel] = useState(false);
    const [productCategory, setProductCategory] = useState();

    const handleClose = (item) => {
        setEditModel(!editModel);
        setProductCategory(item);
    };

    const onClickDeleteModel = (item = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(item);
    };

    const onChange = (filter) => {
        fetchProductCategories(filter, true);
    };

    const itemsValue = useMemo(
        () =>
            (productCategories || []).map((category) => ({
                name: category.attributes?.name || '',
                image: category.attributes?.image || '',
                products_count: Number(category.attributes?.products_count ?? 0),
                id: category.id,
                is_active: category.attributes?.is_active ?? true,
                archived_at: category.attributes?.archived_at ?? null,
            })),
        [productCategories]
    );

    const summaryStats = useMemo(() => {
        const pageProducts = itemsValue.reduce((sum, c) => sum + (Number(c.products_count) || 0), 0);
        const populatedCount = itemsValue.filter((c) => c.products_count > 0).length;
        return {
            totalCategories: totalRecord || itemsValue.length,
            pageProducts,
            populatedCount,
        };
    }, [itemsValue, totalRecord]);

    const columns = [
        {
            name: getFormattedMessage('product-category.title'),
            selector: (row) => row.name,
            sortField: 'name',
            sortable: true,
            cell: (row) => {
                const imageUrl = row.image ? row.image : user;
                const categoryUrl = `/user/product-categories/${row.id}/products`;
                return (
                    <div className="d-flex align-items-center py-1">
                        <Link
                            to={categoryUrl}
                            className="me-3 d-inline-flex flex-shrink-0"
                            aria-label={`View products in ${row.name}`}
                        >
                            <img
                                src={imageUrl}
                                height="46"
                                width="58"
                                loading="lazy"
                                alt={row.name || 'Product Category Image'}
                                className="sm-category-thumb"
                                onError={(e) => {
                                    e.currentTarget.onerror = null;
                                    e.currentTarget.src = user;
                                }}
                            />
                        </Link>
                        <div className="d-flex flex-column">
                            <div className="d-flex align-items-center gap-2 flex-wrap">
                                <Link to={categoryUrl} className="sm-category-name-link fw-semibold text-decoration-none">
                                    {row.name}
                                </Link>
                                {row.is_active === false && (
                                    <LifecycleStatusBadge record={row} mode="master" />
                                )}
                            </div>
                            <span className="text-muted small">
                                {row.products_count} {row.products_count === 1 ? 'product' : 'products'}
                            </span>
                        </div>
                    </div>
                );
            },
        },
        {
            name: getFormattedMessage('brand.table.product-count.column.label'),
            selector: (row) => row.products_count,
            sortField: 'products_count',
            sortable: true,
            cell: (row) => (
                <Link
                    to={`/user/product-categories/${row.id}/products`}
                    className="badge sm-category-count-badge text-decoration-none"
                >
                    {row.products_count} {row.products_count === 1 ? 'Product' : 'Products'}
                </Link>
            ),
        },
        {
            name: getFormattedMessage('react-data-table.action.column.label'),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            width: '170px',
            cell: (row) => (
                <div className="d-flex align-items-center justify-content-end gap-1">
                    <button
                        type="button"
                        className="btn btn-sm sm-category-view-btn"
                        title="View Products"
                        aria-label={`View Products in ${row.name}`}
                        onClick={() => navigate(`/user/product-categories/${row.id}/products`)}
                    >
                        <FontAwesomeIcon icon={faBoxesStacked} className="me-1" />
                        Products
                    </button>
                    {(getPermission(allConfigData?.permissions, Permissions.EDIT_PRODUCT_CATEGORIES) ||
                        getPermission(allConfigData?.permissions, Permissions.DELETE_PRODUCT_CATEGORIES)) && (
                        <ActionButton
                            item={row}
                            goToEditProduct={handleClose}
                            isEditMode={getPermission(allConfigData?.permissions, Permissions.EDIT_PRODUCT_CATEGORIES)}
                            onClickDeleteModel={onClickDeleteModel}
                            isDeleteMode={getPermission(allConfigData?.permissions, Permissions.DELETE_PRODUCT_CATEGORIES)}
                        />
                    )}
                </div>
            ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText('product.categories.title')} />

            {/* Header */}
            <div className="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <h2 className="fw-bold mb-1" style={{ color: '#092B48' }}>
                        <FontAwesomeIcon icon={faTags} className="me-2" style={{ color: '#F97316' }} />
                        Product Categories
                    </h2>
                    <p className="text-muted mb-0">
                        Organize and manage your product catalog.
                    </p>
                </div>
            </div>

            {/* Real Backend Summary Cards */}
            <div className="row g-3 mb-4" data-testid="category-summary-cards">
                <div className="col-sm-6 col-lg-4">
                    <div className="card border h-100">
                        <div className="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div className="text-muted small">Total Categories</div>
                                <div className="fs-2 fw-bold" style={{ color: '#092B48' }}>
                                    {summaryStats.totalCategories}
                                </div>
                            </div>
                            <FontAwesomeIcon icon={faLayerGroup} className="fs-2" style={{ color: '#F97316' }} />
                        </div>
                    </div>
                </div>
                <div className="col-sm-6 col-lg-4">
                    <div className="card border h-100">
                        <div className="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div className="text-muted small">Products (Current View)</div>
                                <div className="fs-2 fw-bold text-success">{summaryStats.pageProducts}</div>
                            </div>
                            <FontAwesomeIcon icon={faBoxesStacked} className="fs-2 text-success" />
                        </div>
                    </div>
                </div>
                <div className="col-sm-12 col-lg-4">
                    <div className="card border h-100">
                        <div className="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div className="text-muted small">Active Categories (With Products)</div>
                                <div className="fs-2 fw-bold text-primary">{summaryStats.populatedCount}</div>
                            </div>
                            <FontAwesomeIcon icon={faFolderOpen} className="fs-2 text-primary" />
                        </div>
                    </div>
                </div>
            </div>

            <ReactDataTable
                columns={columns}
                items={itemsValue}
                onChange={onChange}
                isLoading={isLoading}
                toolbarVariant="products-orange"
                searchPlaceholder="Search categories by name..."
                AddButton={
                    getPermission(allConfigData?.permissions, Permissions.CREATE_PRODUCT_CATEGORIES) && (
                        <CreateProductCategory />
                    )
                }
                isCallFetchDataApi={isCallFetchDataApi}
                isLifecycleFilter
                lifecycleMode="master"
                totalRows={totalRecord}
            />

            <EditProductCategory
                handleClose={handleClose}
                show={editModel}
                productCategory={productCategory}
            />
            <DeleteProductCategory
                onClickDeleteModel={onClickDeleteModel}
                deleteModel={deleteModel}
                onDelete={isDelete}
            />
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { productCategories, totalRecord, isLoading, isCallFetchDataApi, allConfigData } = state;
    return { productCategories, totalRecord, isLoading, isCallFetchDataApi, allConfigData };
};

export default connect(mapStateToProps, { fetchProductCategories })(ProductCategory);
