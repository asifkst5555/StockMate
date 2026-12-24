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
import useFormFieldConfig from '../../hooks/useFormFieldConfig';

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
    const initialStoreId = initial?.store_id
        ? String(initial.store_id)
        : queryStoreId || (activeTenantStore ? String(activeTenantStore.id) : '');

    const { isVisible, isRequired, getLabel, getHelpText } = useFormFieldConfig(
        'warehouse',
        initialStoreId ? Number(initialStoreId) : null
    );

    const [warehouseValue, setWarehouseValue] = useState({
        name: initial?.name || '',
        code: initial?.code || '',
        store_id: initialStoreId,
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

        // Name is always protected mandatory
        if (!String(warehouseValue.name || '').trim()) {
            nextErrors.name = getFormattedMessage('globally.input.name.validate.label');
        }

        // Parent Store is always system-mandatory
        if (!warehouseValue.store_id) {
            nextErrors.store_id = 'Parent store is required.';
        }

        if (isVisible('code') && isRequired('code') && !String(warehouseValue.code || '').trim()) {
            nextErrors.code = 'Warehouse code is required.';
        }

        if (isVisible('warehouse_type') && isRequired('warehouse_type') && !String(warehouseValue.warehouse_type || '').trim()) {
            nextErrors.warehouse_type = 'Warehouse type is required.';
        }

        if (isVisible('phone')) {
            if (isRequired('phone') && !String(warehouseValue.phone || '').trim()) {
                nextErrors.phone = getFormattedMessage('globally.input.phone-number.validate.label');
            } else if (warehouseValue.phone && !/^\d+$/.test(String(warehouseValue.phone).trim())) {
                nextErrors.phone = 'Phone number must be numeric.';
            }
        }

        if (isVisible('email')) {
            if (isRequired('email') && !String(warehouseValue.email || '').trim()) {
                nextErrors.email = getFormattedMessage('globally.input.email.validate.label');
            } else if (warehouseValue.email && !EmailValidator.validate(warehouseValue.email)) {
                nextErrors.email = getFormattedMessage('globally.input.email.valid.validate.label');
            }
        }

        if (isVisible('address') && isRequired('address') && !String(warehouseValue.address || '').trim()) {
            nextErrors.address = getFormattedMessage('globally.input.address.validate.label');
        }

        if (isVisible('city') && isRequired('city') && !String(warehouseValue.city || '').trim()) {
            nextErrors.city = getFormattedMessage('globally.input.city.validate.label');
        }

        if (isVisible('zip_code')) {
            if (isRequired('zip_code') && !String(warehouseValue.zip_code || '').trim()) {
                nextErrors.zip_code = 'Zip code is required.';
            } else if (warehouseValue.zip_code && !/^\d+$/.test(String(warehouseValue.zip_code).trim())) {
                nextErrors.zip_code = 'Zip code must be numeric.';
            }
        }

        if (isVisible('country') && isRequired('country') && !String(warehouseValue.country || '').trim()) {
            nextErrors.country = getFormattedMessage('globally.input.country.validate.label');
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
            name: warehouseValue.name,
            store_id: warehouseValue.store_id ? Number(warehouseValue.store_id) : null,
            status: Boolean(warehouseValue.status),
            pos_enabled: Boolean(warehouseValue.pos_enabled),
        };

        if (isVisible('code')) {
            payload.code = warehouseValue.code ? warehouseValue.code.trim().toUpperCase() : '';
        }
        if (isVisible('warehouse_type')) {
            payload.warehouse_type = warehouseValue.warehouse_type || 'branch';
        }
        if (isVisible('phone')) {
            payload.phone = warehouseValue.phone;
        }
        if (isVisible('email')) {
            payload.email = warehouseValue.email;
        }
        if (isVisible('address')) {
            payload.address = warehouseValue.address;
        }
        if (isVisible('city')) {
            payload.city = warehouseValue.city;
        }
        if (isVisible('zip_code')) {
            payload.zip_code = warehouseValue.zip_code;
        }
        if (isVisible('country')) {
            payload.country = warehouseValue.country;
        }

        if (initial) {
            if (!disabled) {
                editWarehouse(id, payload, navigate);
            }
        } else {
            addWarehouseData(payload);
        }
    };

    const showSectionB =
        isVisible('phone') ||
        isVisible('email') ||
        isVisible('address') ||
        isVisible('city') ||
        isVisible('zip_code') ||
        isVisible('country');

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
                            <label className="form-label fw-semibold" htmlFor="wh-name-input">
                                {getLabel('name', getFormattedMessage('globally.input.name.label'))}: <span className="required" />
                            </label>
                            <input
                                id="wh-name-input"
                                type="text"
                                name="name"
                                placeholder={placeholderText('globally.input.name.placeholder.label')}
                                className="form-control"
                                autoFocus
                                onChange={onChangeInput}
                                value={warehouseValue.name}
                            />
                            {getHelpText('name') && (
                                <small className="text-muted d-block mt-1 fs-8">{getHelpText('name')}</small>
                            )}
                            {errors.name && <span className="text-danger d-block fs-small mt-1">{errors.name}</span>}
                        </div>

                        {isVisible('code') && (
                            <div className="col-md-6">
                                <label className="form-label fw-semibold" htmlFor="wh-code-input">
                                    {getLabel('code', 'Warehouse Code')}{isRequired('code') && <span className="required" />}
                                </label>
                                <input
                                    id="wh-code-input"
                                    type="text"
                                    name="code"
                                    placeholder="e.g. MHT-SF (optional, unique per store)"
                                    className="form-control text-uppercase"
                                    onChange={onChangeInput}
                                    value={warehouseValue.code}
                                />
                                {getHelpText('code') && (
                                    <small className="text-muted d-block mt-1 fs-8">{getHelpText('code')}</small>
                                )}
                                {errors.code && <span className="text-danger d-block fs-small mt-1">{errors.code}</span>}
                            </div>
                        )}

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

                        {isVisible('warehouse_type') && (
                            <div className="col-md-6">
                                <label className="form-label fw-semibold" htmlFor="wh-type-select">
                                    {getLabel('warehouse_type', 'Warehouse Type')}{isRequired('warehouse_type') && <span className="required" />}
                                </label>
                                <ThemedSelect
                                    inputId="wh-type-select"
                                    ariaLabel="Warehouse Type"
                                    options={WAREHOUSE_TYPE_OPTIONS}
                                    value={warehouseValue.warehouse_type}
                                    onChange={(val) => {
                                        setWarehouseValue((inputs) => ({ ...inputs, warehouse_type: val || 'branch' }));
                                        setErrors((prev) => ({ ...prev, warehouse_type: '' }));
                                    }}
                                    isSearchable={false}
                                />
                                {getHelpText('warehouse_type') && (
                                    <small className="text-muted d-block mt-1 fs-8">{getHelpText('warehouse_type')}</small>
                                )}
                                {errors.warehouse_type && (
                                    <span className="text-danger d-block fs-small mt-1">{errors.warehouse_type}</span>
                                )}
                            </div>
                        )}
                    </div>

                    {/* B. Warehouse Contact & Address */}
                    {showSectionB && (
                        <>
                            <h6 className="fw-bold pb-2 mb-3" style={{ color: '#092B48', borderBottom: '2px solid #F97316' }}>
                                B. Warehouse Contact &amp; Address
                            </h6>
                            <div className="row g-3 mb-4">
                                {isVisible('phone') && (
                                    <div className="col-md-6">
                                        <label className="form-label fw-semibold" htmlFor="wh-phone-input">
                                            {getLabel('phone', getFormattedMessage('globally.input.phone-number.label'))}: {isRequired('phone') && <span className="required" />}
                                        </label>
                                        <input
                                            id="wh-phone-input"
                                            type="text"
                                            name="phone"
                                            className="form-control"
                                            placeholder={placeholderText('globally.input.phone-number.placeholder.label')}
                                            onKeyPress={(event) => numValidate(event)}
                                            onChange={onChangeInput}
                                            value={warehouseValue.phone}
                                        />
                                        {getHelpText('phone') && (
                                            <small className="text-muted d-block mt-1 fs-8">{getHelpText('phone')}</small>
                                        )}
                                        {errors.phone && <span className="text-danger d-block fs-small mt-1">{errors.phone}</span>}
                                    </div>
                                )}

                                {isVisible('email') && (
                                    <div className="col-md-6">
                                        <label className="form-label fw-semibold" htmlFor="wh-email-input">
                                            {getLabel('email', getFormattedMessage('globally.input.email.label'))}: {isRequired('email') && <span className="required" />}
                                        </label>
                                        <input
                                            id="wh-email-input"
                                            type="email"
                                            name="email"
                                            className="form-control"
                                            value={warehouseValue.email}
                                            placeholder={placeholderText('globally.input.email.placeholder.label')}
                                            onChange={onChangeInput}
                                        />
                                        {getHelpText('email') && (
                                            <small className="text-muted d-block mt-1 fs-8">{getHelpText('email')}</small>
                                        )}
                                        {errors.email && <span className="text-danger d-block fs-small mt-1">{errors.email}</span>}
                                    </div>
                                )}

                                {isVisible('address') && (
                                    <div className="col-md-12">
                                        <label className="form-label fw-semibold" htmlFor="wh-address-input">
                                            {getLabel('address', 'Street / Warehouse Address')}{isRequired('address') && <span className="required" />}
                                        </label>
                                        <input
                                            id="wh-address-input"
                                            type="text"
                                            name="address"
                                            className="form-control"
                                            value={warehouseValue.address}
                                            placeholder="Warehouse street address, floor, or dock number"
                                            onChange={onChangeInput}
                                        />
                                        {getHelpText('address') && (
                                            <small className="text-muted d-block mt-1 fs-8">{getHelpText('address')}</small>
                                        )}
                                        {errors.address && <span className="text-danger d-block fs-small mt-1">{errors.address}</span>}
                                    </div>
                                )}

                                {isVisible('city') && (
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="wh-city-input">
                                            {getLabel('city', getFormattedMessage('globally.input.city.label'))}: {isRequired('city') && <span className="required" />}
                                        </label>
                                        <input
                                            id="wh-city-input"
                                            type="text"
                                            name="city"
                                            className="form-control"
                                            placeholder={placeholderText('globally.input.city.placeholder.label')}
                                            onChange={onChangeInput}
                                            value={warehouseValue.city}
                                        />
                                        {getHelpText('city') && (
                                            <small className="text-muted d-block mt-1 fs-8">{getHelpText('city')}</small>
                                        )}
                                        {errors.city && <span className="text-danger d-block fs-small mt-1">{errors.city}</span>}
                                    </div>
                                )}

                                {isVisible('zip_code') && (
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="wh-zip-input">
                                            {getLabel('zip_code', getFormattedMessage('warehouse.input.zip-code.label'))}: {isRequired('zip_code') && <span className="required" />}
                                        </label>
                                        <input
                                            id="wh-zip-input"
                                            type="text"
                                            name="zip_code"
                                            className="form-control"
                                            value={warehouseValue.zip_code}
                                            placeholder={placeholderText('warehouse.input.zip-code.placeholder.label')}
                                            onChange={onChangeInput}
                                        />
                                        {getHelpText('zip_code') && (
                                            <small className="text-muted d-block mt-1 fs-8">{getHelpText('zip_code')}</small>
                                        )}
                                        {errors.zip_code && <span className="text-danger d-block fs-small mt-1">{errors.zip_code}</span>}
                                    </div>
                                )}

                                {isVisible('country') && (
                                    <div className="col-md-4">
                                        <label className="form-label fw-semibold" htmlFor="wh-country-input">
                                            {getLabel('country', getFormattedMessage('globally.input.country.label'))}: {isRequired('country') && <span className="required" />}
                                        </label>
                                        <input
                                            id="wh-country-input"
                                            type="text"
                                            name="country"
                                            className="form-control"
                                            placeholder={placeholderText('globally.input.country.placeholder.label')}
                                            onChange={onChangeInput}
                                            value={warehouseValue.country}
                                        />
                                        {getHelpText('country') && (
                                            <small className="text-muted d-block mt-1 fs-8">{getHelpText('country')}</small>
                                        )}
                                        {errors.country && <span className="text-danger d-block fs-small mt-1">{errors.country}</span>}
                                    </div>
                                )}
                            </div>
                        </>
                    )}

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

                    <ModelFooter
                        onEditRecord={singleWarehouse}
                        onSubmit={onSubmit}
                        editDisabled={disabled}
                        link="/user/warehouse"
                        addDisabled={!warehouseValue.name || !warehouseValue.store_id}
                    />
                </Form>
            </div>
        </div>
    );
};

export default connect(null, { editWarehouse })(WarehouseForm);
