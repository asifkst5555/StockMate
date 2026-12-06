import React, { useEffect, useMemo, useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import apiConfig from '../../config/apiConfig';
import { apiBaseURL, toastType } from '../../constants';
import { addToast } from '../../store/action/toastAction';
import { canViewProductCost } from './productPriceHelpers';
import {
    formatProductVariationLabel,
    getSubProductWarehouseStock,
} from './productWarehouseStockHelpers';
import ThemedSelect from '../../shared/select/ThemedSelect';

export { formatProductVariationLabel };

const ProductWarehouseStockEditor = ({ mainProduct, warehouses = [], onStockUpdated }) => {
    const dispatch = useDispatch();
    const config = useSelector((state) => state?.config);
    const frontSetting = useSelector((state) => state?.frontSetting);
    const showCost = canViewProductCost(config);
    const currencySymbol = frontSetting?.value?.currency_symbol || '';
    const childProducts = useMemo(
        () => (Array.isArray(mainProduct?.attributes?.products) ? mainProduct.attributes.products : []),
        [mainProduct]
    );

    const [selectedWarehouseId, setSelectedWarehouseId] = useState('');
    const [searchTerm, setSearchTerm] = useState('');
    const [draftQuantities, setDraftQuantities] = useState({});
    const [isSaving, setIsSaving] = useState(false);

    const filteredProducts = useMemo(() => {
        const q = searchTerm.trim().toLowerCase();
        if (!q) return childProducts;
        return childProducts.filter((p) => {
            const label = formatProductVariationLabel(mainProduct, p).toLowerCase();
            const code = String(p?.code || '').toLowerCase();
            const pcode = String(p?.product_code || '').toLowerCase();
            return label.includes(q) || code.includes(q) || pcode.includes(q);
        });
    }, [childProducts, mainProduct, searchTerm]);

    useEffect(() => {
        if (!selectedWarehouseId && Array.isArray(warehouses) && warehouses.length > 0) {
            setSelectedWarehouseId(String(warehouses[0].id));
        }
    }, [warehouses, selectedWarehouseId]);

    const selectedWarehouse = useMemo(
        () => (warehouses || []).find((w) => String(w.id) === String(selectedWarehouseId)) || null,
        [warehouses, selectedWarehouseId]
    );

    const selectedWarehouseObj = useMemo(
        () =>
            selectedWarehouse
                ? {
                      id: Number(selectedWarehouse.id),
                      name: selectedWarehouse.attributes?.name ?? '',
                  }
                : null,
        [selectedWarehouse]
    );

    const stockSignature = useMemo(
        () =>
            childProducts
                .map((p) => `${p.id}:${selectedWarehouseObj ? getSubProductWarehouseStock(p, selectedWarehouseObj) : 0}`)
                .join('|'),
        [childProducts, selectedWarehouseObj]
    );

    useEffect(() => {
        const nextDrafts = {};
        if (selectedWarehouseObj) {
            childProducts.forEach((p) => {
                nextDrafts[p.id] = String(getSubProductWarehouseStock(p, selectedWarehouseObj));
            });
        }
        setDraftQuantities(nextDrafts);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selectedWarehouseId, stockSignature]);

    const totalWarehouseStock = useMemo(() => {
        if (!selectedWarehouseObj) return 0;
        return childProducts.reduce(
            (sum, p) => sum + getSubProductWarehouseStock(p, selectedWarehouseObj),
            0
        );
    }, [childProducts, selectedWarehouseObj]);

    const totalAllWarehousesStock = useMemo(
        () => childProducts.reduce((sum, p) => sum + Number(p?.in_stock ?? 0), 0),
        [childProducts]
    );

    const pendingChanges = useMemo(() => {
        if (!selectedWarehouseObj) return [];
        return childProducts
            .map((p) => {
                const currentQty = getSubProductWarehouseStock(p, selectedWarehouseObj);
                const raw = draftQuantities[p.id];
                const parsed = raw === '' || raw === undefined ? currentQty : Number(raw);
                if (!Number.isFinite(parsed) || parsed < 0 || parsed === currentQty) {
                    return null;
                }
                const delta = parsed - currentQty;
                return {
                    product_id: p.id,
                    code: p.code,
                    currentQty,
                    newQty: parsed,
                    quantity: Math.abs(delta),
                    method_type: delta > 0 ? 1 : 2,
                };
            })
            .filter(Boolean);
    }, [childProducts, draftQuantities, selectedWarehouseId]);

    const hasInvalidInput = useMemo(
        () =>
            childProducts.some((p) => {
                const raw = draftQuantities[p.id];
                if (raw === '' || raw === undefined) return false;
                const val = Number(raw);
                return !Number.isFinite(val) || val < 0;
            }),
        [childProducts, draftQuantities]
    );

    const handleSaveWarehouseStock = async () => {
        if (!selectedWarehouseId || pendingChanges.length === 0 || hasInvalidInput || isSaving) {
            return;
        }
        setIsSaving(true);
        try {
            const today = new Date();
            const yyyy = today.getFullYear();
            const mm = String(today.getMonth() + 1).padStart(2, '0');
            const dd = String(today.getDate()).padStart(2, '0');
            await apiConfig.post(apiBaseURL.ADJUSTMENTS, {
                date: `${yyyy}/${mm}/${dd}`,
                warehouse_id: Number(selectedWarehouseId),
                adjustment_items: pendingChanges.map((item) => ({
                    product_id: item.product_id,
                    quantity: item.quantity,
                    method_type: item.method_type,
                })),
            });
            dispatch(
                addToast({
                    text: `Updated stock for ${selectedWarehouse?.attributes?.name || 'selected warehouse'} via auditable adjustment.`,
                })
            );
            if (typeof onStockUpdated === 'function') {
                onStockUpdated();
            }
        } catch (err) {
            dispatch(
                addToast({
                    text: err?.response?.data?.message || 'Failed to update warehouse stock.',
                    type: toastType.ERROR,
                })
            );
        } finally {
            setIsSaving(false);
        }
    };

    if (!mainProduct || childProducts.length === 0) {
        return null;
    }

    return (
        <div className="card mt-4" data-testid="product-edit-warehouse-stock">
            <div className="card-body">
                <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                    <div>
                        <h4 className="mb-1">Warehouse Stock Management</h4>
                        <p className="text-muted mb-0 small">
                            Select an authorized warehouse to view or adjust its stock independently. Saves create an auditable stock adjustment and leave other warehouses untouched.
                        </p>
                    </div>
                    <div className="d-flex align-items-center gap-3">
                        <span className="badge bg-light-primary text-primary fs-6">
                            Total Stock (All Warehouses): {totalAllWarehousesStock}
                        </span>
                        {selectedWarehouse && (
                            <span className="badge bg-light-warning text-warning fs-6" data-testid="selected-warehouse-total">
                                {selectedWarehouse.attributes?.name} Stock: {totalWarehouseStock}
                            </span>
                        )}
                    </div>
                </div>

                <div className="row g-3 mb-3 align-items-end">
                    <div className="col-md-4">
                        <label htmlFor="product-edit-warehouse-select" className="form-label fw-semibold">
                            Warehouse
                        </label>
                        <ThemedSelect
                            inputId="product-edit-warehouse-select"
                            value={selectedWarehouseId}
                            options={(warehouses || []).map((wh) => ({
                                value: String(wh.id),
                                label: wh.attributes?.name || `Warehouse #${wh.id}`,
                            }))}
                            isDisabled={isSaving}
                            isSearchable={false}
                            isClearable={false}
                            onChange={(val) => setSelectedWarehouseId(val || '')}
                        />
                    </div>
                    <div className="col-md-5">
                        <label htmlFor="product-edit-variation-search" className="form-label fw-semibold">
                            Filter by Name, Variation, or SKU
                        </label>
                        <input
                            id="product-edit-variation-search"
                            type="search"
                            className="form-control"
                            placeholder="Search variation or SKU..."
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                        />
                    </div>
                    <div className="col-md-3 text-md-end">
                        <a href="#/user/transfers/create" className="btn btn-outline-secondary btn-sm">
                            Transfer Stock Between Warehouses
                        </a>
                    </div>
                </div>

                <div className="table-responsive">
                    <table className="table table-bordered align-middle mb-3">
                        <thead className="table-light">
                            <tr>
                                <th>Product Name &amp; Variation</th>
                                <th className="text-nowrap">SKU / Code</th>
                                <th className="text-end text-nowrap">
                                    Current ({selectedWarehouse?.attributes?.name || 'Warehouse'})
                                </th>
                                <th className="text-end text-nowrap">Total (All Warehouses)</th>
                                {showCost && <th className="text-end text-nowrap">Unit Cost</th>}
                                {showCost && <th className="text-end text-nowrap">Stock Cost Value</th>}
                                <th className="text-end text-nowrap">Low Stock Alert</th>
                                <th className="text-nowrap" style={{ width: '180px' }}>New Quantity</th>
                            </tr>
                        </thead>
                        <tbody>
                            {filteredProducts.map((p) => {
                                const currentQty = selectedWarehouseObj ? getSubProductWarehouseStock(p, selectedWarehouseObj) : 0;
                                const productDisplayLabel = formatProductVariationLabel(mainProduct, p);
                                const unitCost = p?.product_cost !== null && p?.product_cost !== undefined ? Number(p.product_cost) : null;
                                const stockValue = unitCost !== null ? currentQty * unitCost : null;
                                return (
                                    <tr key={p.id} data-testid={`warehouse-stock-row-${p.id}`}>
                                        <td className="fw-semibold" data-testid={`product-variation-label-${p.id}`}>
                                            {productDisplayLabel}
                                        </td>
                                        <td className="text-muted text-nowrap">{p.code}</td>
                                        <td className="text-end text-nowrap" data-testid={`current-wh-stock-${p.id}`}>
                                            {currentQty}
                                        </td>
                                        <td className="text-end text-muted text-nowrap">{Number(p?.in_stock ?? 0)}</td>
                                        {showCost && (
                                            <td className="text-end text-nowrap">
                                                {unitCost !== null ? `${currencySymbol} ${unitCost.toFixed(2)}`.trim() : 'Not Set'}
                                            </td>
                                        )}
                                        {showCost && (
                                            <td className="text-end text-nowrap fw-semibold">
                                                {stockValue !== null ? `${currencySymbol} ${stockValue.toFixed(2)}`.trim() : '—'}
                                            </td>
                                        )}
                                        <td className="text-end text-muted text-nowrap">
                                            {p?.stock_alert !== null && p?.stock_alert !== undefined && p?.stock_alert !== '' ? p.stock_alert : '—'}
                                        </td>
                                        <td>
                                            <input
                                                type="number"
                                                min="0"
                                                step="any"
                                                aria-label={`New quantity for ${p.code}`}
                                                className="form-control form-control-sm text-end"
                                                value={draftQuantities[p.id] ?? ''}
                                                onChange={(e) => {
                                                    const nextValue = e.target.value;
                                                    setDraftQuantities((prev) => ({
                                                        ...prev,
                                                        [p.id]: nextValue,
                                                    }));
                                                }}
                                                disabled={isSaving || !selectedWarehouseId}
                                            />
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                <div className="d-flex justify-content-end">
                    <button
                        type="button"
                        className="btn btn-primary"
                        disabled={isSaving || hasInvalidInput || pendingChanges.length === 0}
                        onClick={handleSaveWarehouseStock}
                    >
                        {isSaving
                            ? 'Saving Adjustment...'
                            : `Save ${selectedWarehouse?.attributes?.name || 'Warehouse'} Stock`}
                    </button>
                </div>
            </div>
        </div>
    );
};

export default ProductWarehouseStockEditor;
