import React, { useEffect, useMemo, useState } from 'react';
import { connect } from 'react-redux';
import { useParams } from 'react-router-dom';
import { fetchMainProduct } from '../../store/action/productAction';
import ProductForm from './ProductForm';
import HeaderTitle from '../header/HeaderTitle';
import MasterLayout from '../MasterLayout';
import { productUnitDropdown } from '../../store/action/productUnitAction';
import { fetchAllunits } from '../../store/action/unitsAction';
import { getFormattedMessage } from '../../shared/sharedMethod';
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import { fetchAllBaseUnits } from "../../store/action/baseUnitsAction";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import ProductWarehouseStockEditor from './ProductWarehouseStockEditor';
import ProductPricingManager from './ProductPricingManager';
import ProductVariationsTab from './ProductVariationsTab';
import ProductHistoryTab from './ProductHistoryTab';
import {
    formatPackSizeLabel,
    getRootProductTotalStock,
} from './productWarehouseStockHelpers';
import { useProductTranslator } from './productI18n';
import './ProductEditWorkspace.css';

const LucideTabIcon = ({ name }) => {
    const common = {
        width: 18,
        height: 18,
        viewBox: '0 0 24 24',
        fill: 'none',
        stroke: 'currentColor',
        strokeWidth: 2,
        strokeLinecap: 'round',
        strokeLinejoin: 'round',
        'aria-hidden': true,
    };

    switch (name) {
        case 'package':
            return (
                <svg {...common}>
                    <path d="m7.5 4.27 9 5.15" />
                    <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                    <path d="m3.3 7 8.7 5 8.7-5" />
                    <path d="M12 22V12" />
                </svg>
            );
        case 'wallet':
            return (
                <svg {...common}>
                    <path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1" />
                    <path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4" />
                </svg>
            );
        case 'layers':
            return (
                <svg {...common}>
                    <path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z" />
                    <path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65" />
                    <path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65" />
                </svg>
            );
        case 'warehouse':
            return (
                <svg {...common}>
                    <path d="M22 8.35V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8.35A2 2 0 0 1 3.26 6.5l8-3.2a2 2 0 0 1 1.48 0l8 3.2A2 2 0 0 1 22 8.35Z" />
                    <path d="M6 18h12" />
                    <path d="M6 14h12" />
                    <rect width="12" height="12" x="6" y="10" />
                </svg>
            );
        case 'images':
            return (
                <svg {...common}>
                    <path d="M18 22H4a2 2 0 0 1-2-2V6" />
                    <path d="m22 13-1.296-1.296a2.41 2.41 0 0 0-3.408 0L11 18" />
                    <circle cx="12" cy="8" r="2" />
                    <rect width="16" height="16" x="6" y="2" rx="2" />
                </svg>
            );
        case 'history':
        default:
            return (
                <svg {...common}>
                    <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8" />
                    <path d="M3 3v5h5" />
                    <path d="M12 7v5l4 2" />
                </svg>
            );
    }
};

const WORKSPACE_TABS = [
    { id: 'general', labelKey: 'product.workspace.tab.general', label: 'General Information', icon: 'package' },
    { id: 'pricing', labelKey: 'product.workspace.tab.pricing', label: 'Pricing Management', icon: 'wallet' },
    { id: 'variations', labelKey: 'product.workspace.tab.variations', label: 'Product Variations', icon: 'layers' },
    { id: 'warehouse', labelKey: 'product.workspace.tab.warehouse', label: 'Warehouse Inventory', icon: 'warehouse' },
    { id: 'media', labelKey: 'product.workspace.tab.media', label: 'Images & Media', icon: 'images' },
    { id: 'history', labelKey: 'product.workspace.tab.history', label: 'Stock & Price History', icon: 'history' },
];

const EditProduct = (props) => {
    const t = useProductTranslator();
    const {
        fetchMainProduct,
        products,
        fetchAllBaseUnits,
        fetchAllWarehouses,
        base,
        warehouses,
        config,
        frontSetting,
    } = props;
    const { id } = useParams();
    const [singleProduct, setSingleProduct] = useState({});
    const [activeTab, setActiveTab] = useState('general');

    useEffect(() => {
        fetchAllBaseUnits();
        fetchAllWarehouses();
        fetchMainProduct(id);
    }, []);

    useEffect(() => {
        if (Array.isArray(products) && products.length === 1 && String(products[0]?.id) === String(id)) {
            setSingleProduct(products);
        }
    }, [products, id]);

    useEffect(() => {
        fetchMainProduct(id);
    }, [id]);

    const matchedList =
        Array.isArray(singleProduct) && singleProduct.length >= 1 && String(singleProduct[0]?.id) === String(id)
            ? singleProduct
            : Array.isArray(products) && products.length === 1 && String(products[0]?.id) === String(id)
              ? products
              : [];

    const mainProduct = matchedList.length >= 1 ? matchedList[0] : null;
    const subProduct = mainProduct?.attributes?.products?.[0];
    const getSaleUnit = subProduct && subProduct.sale_unit_name ? { label: subProduct.sale_unit_name.name, value: subProduct.sale_unit_name.id } : '';
    const getPurchaseUnit = subProduct && subProduct.purchase_unit_name ? { label: subProduct.purchase_unit_name.name, value: subProduct.purchase_unit_name.id } : '';

    const mainProductItemsValue = mainProduct ? matchedList.map(product => ({
        name: product?.attributes.name,
        code: product?.attributes.code,
        expiry_date: product?.attributes?.products[0]?.expiry_date,
        product_type: product?.attributes.product_type,
        product_category_id: {
            value: subProduct?.product_category_id,
            label: subProduct?.product_category_name
        },
        brand_id: subProduct?.brand_id ? {
            value: subProduct?.brand_id,
            label: subProduct?.brand_name
        } : null,
        barcode_symbol: subProduct?.barcode_symbol,
        product_unit: Number(
            product?.attributes?.product_unit?.id ||
            subProduct?.product_unit_name?.base_unit ||
            subProduct?.product_unit
        ),
        product_unit_label: product?.attributes?.product_unit?.name || '',
        sale_unit: getSaleUnit,
        purchase_unit: getPurchaseUnit,
        pack_size: subProduct?.pack_size ?? '',
        pack_size_unit: subProduct?.pack_size_unit || 'g',
        quantity_limit: subProduct?.quantity_limit,
        notes: subProduct?.notes,
        images: product?.attributes.images,
        status_id: {
            label: getFormattedMessage("status.filter.received.label"),
            value: 1,
        },
        isEdit: true,
        id: product.id,
    })) : [];

    const getProductUnit = mainProductItemsValue && base.filter((fill) => Number(fill?.id) === Number(mainProductItemsValue[0]?.product_unit));
    const currencySymbol = frontSetting?.value?.currency_symbol || '';
    const totalStock = useMemo(
        () => getRootProductTotalStock(mainProduct?.attributes?.products),
        [mainProduct]
    );
    const singlePackSizeLabel =
        Number(mainProduct?.attributes?.product_type) !== 2
            ? formatPackSizeLabel(subProduct?.pack_size, subProduct?.pack_size_unit)
            : null;
    const galleryImages = Array.isArray(mainProduct?.attributes?.images?.imageUrls)
        ? mainProduct.attributes.images.imageUrls
        : [];

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle title={getFormattedMessage('product.edit.title')} to='/user/products' />
            {mainProductItemsValue.length >= 1 && mainProduct && (
                <>
                    {/* Prominent Product Header & Redesigned Navigation Cards */}
                    <div
                        className="sm-product-workspace-header"
                        data-testid="product-edit-workspace-header"
                    >
                        <div className="sm-product-workspace-header__top">
                            <div>
                                <div className="sm-product-workspace-header__title-row">
                                    <h3 className="sm-product-workspace-header__title">
                                        {mainProduct.attributes?.name}
                                    </h3>
                                    <span className="sm-product-workspace-header__type-badge">
                                        {Number(mainProduct.attributes?.product_type) === 2
                                            ? `Variable Product (${mainProduct.attributes?.products?.length || 0} variations)`
                                            : 'Single Product'}
                                    </span>
                                    {singlePackSizeLabel && (
                                        <span className="sm-product-workspace-header__type-badge">
                                            {singlePackSizeLabel}
                                        </span>
                                    )}
                                </div>
                                <div className="sm-product-workspace-header__meta">
                                    <span>SKU: <strong>{mainProduct.attributes?.code || '—'}</strong></span>
                                    <span>•</span>
                                    <span>Category: <strong>{subProduct?.product_category_name || '—'}</strong></span>
                                    <span>•</span>
                                    <span>Brand: <strong>{subProduct?.brand_name || '—'}</strong></span>
                                </div>
                            </div>

                            <div className="sm-product-workspace-header__stock-card">
                                <span className="sm-product-workspace-header__stock-label">
                                    Total Stock
                                </span>
                                <span className="sm-product-workspace-header__stock-value">
                                    {totalStock}
                                </span>
                            </div>
                        </div>

                        {/* 6-Tab Navigation Cards */}
                        <nav className="sm-product-tabs-bar" aria-label="Product Edit Sections">
                            <ul className="sm-product-tabs-list" role="tablist">
                                {WORKSPACE_TABS.map((tab) => {
                                    const isActive = activeTab === tab.id;
                                    return (
                                        <li key={tab.id}>
                                            <button
                                                type="button"
                                                role="tab"
                                                aria-selected={isActive}
                                                className={`sm-product-tab-card ${isActive ? 'is-active' : ''}`}
                                                onClick={() => setActiveTab(tab.id)}
                                            >
                                                <span className="sm-product-tab-card__icon">
                                                    <LucideTabIcon name={tab.icon} />
                                                </span>
                                                <span>{t(tab.labelKey, tab.label)}</span>
                                                {isActive && (
                                                    <span className="sm-product-tab-card__indicator" aria-hidden="true" />
                                                )}
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        </nav>
                    </div>

                    {/* Tab 1: General Information (kept mounted to preserve form edits across tabs) */}
                    <div className={activeTab === 'general' ? '' : 'd-none'}>
                        <ProductForm
                            key={mainProduct.id}
                            singleProduct={mainProductItemsValue}
                            productUnit={getProductUnit}
                            baseUnits={base}
                            id={id}
                        />
                    </div>

                    {/* Tab 2: Pricing Management */}
                    {activeTab === 'pricing' && (
                        <ProductPricingManager
                            mainProduct={mainProduct}
                            config={config}
                            currencySymbol={currencySymbol}
                            onPricesUpdated={() => fetchMainProduct(id)}
                        />
                    )}

                    {/* Tab 3: Product Variations */}
                    {activeTab === 'variations' && (
                        <ProductVariationsTab
                            mainProduct={mainProduct}
                            config={config}
                            currencySymbol={currencySymbol}
                            onJumpToTab={setActiveTab}
                            onVariationsUpdated={() => fetchMainProduct(id)}
                        />
                    )}

                    {/* Tab 4: Warehouse Inventory */}
                    {activeTab === 'warehouse' && (
                        <ProductWarehouseStockEditor
                            mainProduct={mainProduct}
                            warehouses={warehouses}
                            onStockUpdated={() => fetchMainProduct(id)}
                        />
                    )}

                    {/* Tab 5: Images & Media */}
                    {activeTab === 'media' && (
                        <div className="card border-0 shadow-sm" data-testid="product-media-tab">
                            <div className="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <h5 className="mb-1 fw-bold text-gray-800">Images &amp; Media</h5>
                                    <p className="mb-0 text-muted small">
                                        Upload, replace, delete, and preview product images in the General Information editor.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    className="btn btn-sm text-white"
                                    style={{ backgroundColor: '#f97316' }}
                                    onClick={() => setActiveTab('general')}
                                >
                                    Manage / Upload Images
                                </button>
                            </div>
                            <div className="card-body">
                                {galleryImages.length === 0 ? (
                                    <div className="text-muted py-3">
                                        No product images uploaded yet. Click &ldquo;Manage / Upload Images&rdquo; to add images.
                                    </div>
                                ) : (
                                    <div className="row g-3">
                                        {galleryImages.map((url, idx) => (
                                            <div className="col-6 col-md-3 col-lg-2" key={url + idx}>
                                                <div className="border rounded p-2 text-center bg-light">
                                                    <img
                                                        src={url}
                                                        alt={`${mainProduct.attributes?.name} ${idx + 1}`}
                                                        className="img-fluid rounded"
                                                        style={{ maxHeight: '140px', objectFit: 'contain' }}
                                                    />
                                                    <div className="small text-muted mt-1">
                                                        {idx === 0 ? 'Primary Image' : `Gallery #${idx + 1}`}
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Tab 6: Stock & Price History */}
                    {activeTab === 'history' && (
                        <ProductHistoryTab mainProduct={mainProduct} />
                    )}
                </>
            )}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { products, base, warehouses, config, frontSetting } = state;
    return { products, base, warehouses, config, frontSetting };
};

export default connect(mapStateToProps, {
    fetchMainProduct,
    fetchAllBaseUnits,
    fetchAllWarehouses,
    productUnitDropdown,
    fetchAllunits,
})(EditProduct);
