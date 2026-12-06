import React, { useEffect, useMemo, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { connect, useDispatch, useSelector } from 'react-redux';
import Form from 'react-bootstrap/Form';
import * as EmailValidator from 'email-validator';
import { getFormattedMessage, numValidate, placeholderText } from '../../shared/sharedMethod';
import { editWarehouse } from '../../store/action/warehouseAction';
import { fetchStore } from '../../store/action/storeAction';
import ModelFooter from '../../shared/components/modelFooter';
import ThemedSelect from '../../shared/select/ThemedSelect';

const WAREHOUSE_TYPE_OPTIONS = [
    { value: 'branch', label: 'Branch' },
    { value: 'retail', label: 'Retail' },
    { value: 'backroom', label: 'Backroom' },
    { value: 'distribution', label: 'Distribution' },
    { value: 'storage', label: 'Storage' },
    { value: 'central', label: 'Central' },
    { value: 'pos', label: 'POS' },
    { value: 'godown', label: 'Godown' },
];

const WarehouseForm = (props) => {
    const { addWarehouseData, id, editWarehouse, singleWarehouse } = props;
    const navigate = useNavigate();
    const location = useLocation();
    const dispatch = useDispatch();
    const stores = useSelector((state) => state.stores || []);

    useEffect(() => {
        if (!stores || stores.length === 0) {
            dispatch(fetchStore(false));
        }
    }, [dispatch, stores?.length]);

    const activeTenantStore = useMemo(() => {
        if (!Array.isArray(stores) || stores.length === 0) return null;
        return stores.find((s) => s?.attributes?.active) || stores[0];
    }, [stores]);

    const queryStoreId = useMemo(() => {
        const params = new URLSearchParams(location.search);
        return params.get('store_id') || '';
    }, [location.search]);

    const initial = singleWarehouse && singleWarehouse[0] ? singleWarehouse[0] : null;

    const [warehouseValue, setWarehouseValue] = useState({
        name: initial?.name || '',
        code: initial?.code || '',
        store_id: initial?.store_id ? String(initial.store_id) : (queryStoreId || (activeTenantStore ? String(activeTenantStore.id) : '')),
        warehouse_type: initial?.warehouse_type || 'branch',
        email: initial?.email || '',
        phone: initial?.phone || '',
        address: initial?.address || '',
        country: initial?.country || '',
        city: initial?.city || '',
        zip_code: initial?.zip_code || '',
        status: initial?.status !== undefined ? Boolean(initial.status) : true,
        pos_enabled: initial?.pos_enabled !== undefined ? Boolean(initial.pos_enabled) : true,
    });

    const [errors, setErrors] = useState({});

    useEffect(() => {
        if (!initial && !warehouseValue.store_id && activeTenantStore) {
            setWarehouseValue((prev) => ({ ...prev, store_id: String(activeTenantStore.id) }));
        }
    }, [activeTenantStore, initial, warehouseValue.store_id]);

    const disabled = Boolean(
        initial &&
        initial.name === warehouseValue.name &&
        (initial.code || '') === warehouseValue.code &&
        String(initial.store_id || '') === String(warehouseValue.store_id || '') &&
        (initial.warehouse_type || 'branch') === warehouseValue.warehouse_type &&
        (initial.phone || '') === warehouseValue.phone &&
        (initial.country || '') === warehouseValue.country &&
        (initial.city || '') === warehouseValue.city &&
        (initial.address || '') === warehouseValue.address &&
        (initial.email || '') === warehouseValue.email &&
        (initial.zip_code || '') === warehouseValue.zip_code &&
        Boolean(initial.status !== false) === Boolean(warehouseValue.status) &&
        Boolean(initial.pos_enabled !== false) === Boolean(warehouseValue.pos_enabled)
    );

    const handleValidation = () => {
        const nextErrors = {};
        if (!String(warehouseValue.name || '').trim()) {
            nextErrors.name = getFormattedMessage('globally.input.name.validate.label');
        } else if (!warehouseValue.store_id) {
            nextErrors.store_id = 'Parent store is required.';
        } else if (warehouseValue.email && !EmailValidator.validate(warehouseValue.email)) {
            nextErrors.email = getFormattedMessage('globally.input.email.valid.validate.label');
        } else if (!warehouseValue.phone) {
            nextErrors.phone = getFormattedMessage('globally.input.phone-number.validate.label');
        } else if (!warehouseValue.country) {
            nextErrors.country = getFormattedMessage('globally.input.country.validate.label');
        } else if (!warehouseValue.city) {
            nextErrors.city = getFormattedMessage('globally.input.city.validate.label');
        }
        setErrors(nextErrors);
        return Object.keys(nextErrors).length === 0;
    };

    const onChangeInput = (e) => {
        const { name, value, type, checked } = e.target;
        setWarehouseValue((inputs) => ({
            ...inputs,
            [name]: type === 'checkbox' ? checked : value,
        }));
        setErrors((prev) => ({ ...prev, [name]: '' }));
    };

    const onSubmit = (event) => {
        event.preventDefault();
        if (!handleValidation()) return;

        const payload = {
            ...warehouseValue,
            code: warehouseValue.code ? warehouseValue.code.trim().toUpperCase() : '',
            store_id: warehouseValue.store_id ? Number(warehouseValue.store_id) : null,
            status: Boolean(warehouseValue.status),
            pos_enabled: Boolean(warehouseValue.pos_enabled),
        };

        if (initial) {
            if (!disabled) {
                editWarehouse(id, payload, navigate);
            }
        } else {
            addWarehouseData(payload);
        }
    };

    return (
        <div className="card">
            <div className="card-body">
                <Form onSubmit={onSubmit}>
                    {/* A. Warehouse Identity */}
                    <h6 className="fw-bold pb-2 mb-3" style={{ color: '#092B48', borderBottom: '2px solid #F97316' }}>
                        A. Warehouse Identity
                    </h6>
                    <div className="row g-3 mb-4">
                        <div className="col-md-6">
                            <label className="form-label fw-semibold">
                                {getFormattedMessage('globally.input.name.label')}: <span className="required" />
                            </label>
                            <input
                                type="text"
                                name="name"
                                placeholder={placeholderText('globally.input.name.placeholder.label')}
                                className="form-control"
                                autoFocus
                                onChange={onChangeInput}
                                value={warehouseValue.name}
                            />
                            {errors.name && <span className="text-danger d-block fs-small mt-1">{errors.name}</span>}
                        </div>
                        <div className="col-md-6">
                            <label className="form-label fw-semibold">Warehouse Code</label>
                            <input
                                type="text"
                                name="code"
                                placeholder="e.g. MHT-SF (optional, unique per store)"
                                className="form-control text-uppercase"
                                onChange={onChangeInput}
                                value={warehouseValue.code}
                            />
                            {errors.code && <span className="text-danger d-block fs-small mt-1">{errors.code}</span>}
                        </div>
                        <div className="col-md-6">
                            <label className="form-label fw-semibold" htmlFor="wh-parent-store">
                                Parent Store: <span className="required" />
                            </label>
                            <ThemedSelect
                                inputId="wh-parent-store"
                                ariaLabel="Parent Store"
                                options={stores.map((s) => ({
                                    value: String(s.id),
                                    label: `${s.attributes?.display_name || s.attributes?.name}${s.attributes?.active ? ' (Active)' : ''}`,
                                    isDisabled: initial
                                        ? Number(s.id) !== Number(initial.store_id) && !s.attributes?.active
                                        : !s.attributes?.active,
                                }))}
                                value={warehouseValue.store_id}
                                onChange={(val) => {
                                    setWarehouseValue((inputs) => ({ ...inputs, store_id: val || '' }));
                                    setErrors((prev) => ({ ...prev, store_id: '' }));
                                }}
                                placeholder="Select Store"
                            />
                            {errors.store_id && <span className="text-danger d-block fs-small mt-1">{errors.store_id}</span>}
                        </div>
                        <div className="col-md-6">
                            <label className="form-label fw-semibold" htmlFor="wh-type-select">Warehouse Type</label>
                            <ThemedSelect
                                inputId="wh-type-select"
                                ariaLabel="Warehouse Type"
                                options={WAREHOUSE_TYPE_OPTIONS}
                                value={warehouseValue.warehouse_type}
                                onChange={(val) => {
                                    setWarehouseValue((inputs) => ({ ...inputs, warehouse_type: val || 'branch' }));
                                }}
                                isSearchable={false}
                            />
                        </div>
                    </div>

                    {/* B. Warehouse Contact & Address */}
                    <h6 className="fw-bold pb-2 mb-3" style={{ color: '#092B48', borderBottom: '2px solid #F97316' }}>
                        B. Warehouse Contact &amp; Address
                    </h6>
                    <div className="row g-3 mb-4">
                        <div className="col-md-6">
                            <label className="form-label fw-semibold">
                                {getFormattedMessage('globally.input.phone-number.label')}: <span className="required" />
                            </label>
                            <input
                                type="text"
                                name="phone"
                                className="form-control"
                                placeholder={placeholderText('globally.input.phone-number.placeholder.label')}
                                onKeyPress={(event) => numValidate(event)}
                                onChange={onChangeInput}
                                value={warehouseValue.phone}
                            />
                            {errors.phone && <span className="text-danger d-block fs-small mt-1">{errors.phone}</span>}
                        </div>
                        <div className="col-md-6">
                            <label className="form-label fw-semibold">
                                {getFormattedMessage('globally.input.email.label')}:
                            </label>
                            <input
                                type="email"
                                name="email"
                                className="form-control"
                                value={warehouseValue.email}
                                placeholder={placeholderText('globally.input.email.placeholder.label')}
                                onChange={onChangeInput}
                            />
                            {errors.email && <span className="text-danger d-block fs-small mt-1">{errors.email}</span>}
                        </div>
                        <div className="col-md-12">
                            <label className="form-label fw-semibold">Street / Warehouse Address</label>
                            <input
                                type="text"
                                name="address"
                                className="form-control"
                                value={warehouseValue.address}
                                placeholder="Warehouse street address, floor, or dock number"
                                onChange={onChangeInput}
                            />
                        </div>
                        <div className="col-md-4">
                            <label className="form-label fw-semibold">
                                {getFormattedMessage('globally.input.city.label')}: <span className="required" />
                            </label>
                            <input
                                type="text"
                                name="city"
                                className="form-control"
                                placeholder={placeholderText('globally.input.city.placeholder.label')}
                                onChange={onChangeInput}
                                value={warehouseValue.city}
                            />
                            {errors.city && <span className="text-danger d-block fs-small mt-1">{errors.city}</span>}
                        </div>
                        <div className="col-md-4">
                            <label className="form-label fw-semibold">
                                {getFormattedMessage('warehouse.input.zip-code.label')}:
                            </label>
                            <input
                                type="text"
                                name="zip_code"
                                className="form-control"
                                value={warehouseValue.zip_code}
                                placeholder={placeholderText('warehouse.input.zip-code.placeholder.label')}
                                onChange={onChangeInput}
                            />
                        </div>
                        <div className="col-md-4">
                            <label className="form-label fw-semibold">
                                {getFormattedMessage('globally.input.country.label')}: <span className="required" />
                            </label>
                            <input
                                type="text"
                                name="country"
                                className="form-control"
                                placeholder={placeholderText('globally.input.country.placeholder.label')}
                                onChange={onChangeInput}
                                value={warehouseValue.country}
                            />
                            {errors.country && <span className="text-danger d-block fs-small mt-1">{errors.country}</span>}
                        </div>
                    </div>

                    {/* C. Operational Configuration */}
                    <h6 className="fw-bold pb-2 mb-3" style={{ color: '#092B48', borderBottom: '2px solid #F97316' }}>
                        C. Operational Configuration
                    </h6>
                    <div className="row g-3 mb-3">
                        <div className="col-md-6">
                            <div className="form-check form-switch">
                                <input
                                    className="form-check-input"
                                    type="checkbox"
                                    id="warehouseActiveStatus"
                                    name="status"
                                    checked={Boolean(warehouseValue.status)}
                                    onChange={onChangeInput}
                                />
                                <label className="form-check-label fw-semibold" htmlFor="warehouseActiveStatus">
                                    Warehouse Active
                                </label>
                            </div>
                            <small className="text-muted d-block mt-1">
                                Inactive warehouses remain viewable in history but cannot be selected for new POS operations.
                            </small>
                        </div>
                        <div className="col-md-6">
                            <div className="form-check form-switch">
                                <input
                                    className="form-check-input"
                                    type="checkbox"
                                    id="warehousePosEnabled"
                                    name="pos_enabled"
                                    checked={Boolean(warehouseValue.pos_enabled)}
                                    onChange={onChangeInput}
                                />
                                <label className="form-check-label fw-semibold" htmlFor="warehousePosEnabled">
                                    POS Checkout Enabled
                                </label>
                            </div>
                            <small className="text-muted d-block mt-1">
                                Separate from Active status — disable for backroom/storage-only warehouses.
                            </small>
                        </div>
                    </div>

                    <ModelFooter onEditRecord={singleWarehouse} onSubmit={onSubmit} editDisabled={disabled} link="/user/warehouse" />
                </Form>
            </div>
        </div>
    );
};

export default connect(null, { editWarehouse })(WarehouseForm);
