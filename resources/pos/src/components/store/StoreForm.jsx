import React, { useEffect, useState } from 'react';
import { Modal } from 'react-bootstrap-v5';
import { useDispatch, useSelector } from 'react-redux';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faStore,
    faImage,
    faPhone,
    faLocationDot,
    faFileInvoiceDollar,
    faReceipt,
    faUpload,
    faTrash,
    faWarehouse,
    faPlus,
    faEye,
    faPenToSquare,
} from '@fortawesome/free-solid-svg-icons';
import { getFormattedMessage, placeholderText } from '../../shared/sharedMethod';
import { addStore, editStore } from '../../store/action/storeAction';
import { fetchCurrencies } from '../../store/action/currencyAction';
import { fetchAllWarehouses } from '../../store/action/warehouseAction';
import ThemedSelect from '../../shared/select/ThemedSelect';
import './StoreForm.css';

const ALLOWED_LOGO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_LOGO_BYTES = 2 * 1024 * 1024; // 2MB

const EMPTY_FORM = {
    name: '',
    display_name: '',
    description: '',
    phone: '',
    alt_phone: '',
    email: '',
    website: '',
    address_line: '',
    holding_number: '',
    area: '',
    city: '',
    postal_code: '',
    country: 'Bangladesh',
    business_registration_number: '',
    bin_vat_number: '',
    tin_number: '',
    currency_id: '',
    invoice_header_text: '',
    invoice_footer_text: '',
    show_logo: true,
    show_address: true,
    show_contact: true,
    default_print_format: 'a4',
};

const SectionHeader = ({ number, icon, title, subtitle }) => (
    <div className="sm-store-section-header">
        <span className="sm-store-section-badge">{number}</span>
        <div>
            <h6 className="mb-0 fw-bold d-flex align-items-center gap-2" style={{ color: '#092B48' }}>
                <FontAwesomeIcon icon={icon} style={{ color: '#F97316', fontSize: '14px' }} />
                <span>{title}</span>
            </h6>
            {subtitle && <small className="text-muted d-block">{subtitle}</small>}
        </div>
    </div>
);

const StoreForm = ({
    show,
    data,
    handleClose,
    title,
    isEdit = false,
    storeLimitReached = false,
    storeCount = 0,
    storeLimit = 0,
}) => {
    const dispatch = useDispatch();
    const currencies = useSelector((state) => state.currencies || []);
    const allWarehouses = useSelector((state) => state.warehouses || []);

    const [activeTab, setActiveTab] = useState('profile');
    const [storeValue, setStoreValue] = useState(EMPTY_FORM);
    const [logoFile, setLogoFile] = useState(null);
    const [logoPreview, setLogoPreview] = useState('');
    const [removeLogo, setRemoveLogo] = useState(false);
    const [errors, setErrors] = useState({});
    const [submitting, setSubmitting] = useState(false);

    useEffect(() => {
        if (show && (!currencies || currencies.length === 0)) {
            dispatch(fetchCurrencies());
        }
        if (show && isEdit && (!allWarehouses || allWarehouses.length === 0)) {
            dispatch(fetchAllWarehouses());
        }
    }, [show, isEdit, currencies, allWarehouses, dispatch]);

    const storeWarehouses = isEdit && data?.id
        ? allWarehouses.filter((w) => Number(w?.attributes?.store_id) === Number(data.id))
        : [];

    useEffect(() => {
        if (!show) {
            return;
        }
        if (isEdit && data) {
            setStoreValue({
                name: data?.name || '',
                display_name: data?.display_name || '',
                description: data?.description || '',
                phone: data?.phone || '',
                alt_phone: data?.alt_phone || '',
                email: data?.email || '',
                website: data?.website || '',
                address_line: data?.address_line || '',
                holding_number: data?.holding_number || '',
                area: data?.area || '',
                city: data?.city || '',
                postal_code: data?.postal_code || '',
                country: data?.country || 'Bangladesh',
                business_registration_number: data?.business_registration_number || '',
                bin_vat_number: data?.bin_vat_number || '',
                tin_number: data?.tin_number || '',
                currency_id: data?.currency_id ? String(data.currency_id) : '',
                invoice_header_text: data?.invoice_header_text || '',
                invoice_footer_text: data?.invoice_footer_text || '',
                show_logo: data?.show_logo !== undefined ? Boolean(data.show_logo) : true,
                show_address: data?.show_address !== undefined ? Boolean(data.show_address) : true,
                show_contact: data?.show_contact !== undefined ? Boolean(data.show_contact) : true,
                default_print_format: data?.default_print_format || 'a4',
            });
            setLogoPreview(data?.logo_url || data?.logo_path || '');
        } else {
            setStoreValue(EMPTY_FORM);
            setLogoPreview('');
        }
        setLogoFile(null);
        setRemoveLogo(false);
        setErrors({});
        setSubmitting(false);
        setActiveTab('profile');
    }, [data, show, isEdit]);

    const handleValidation = () => {
        const nextErrors = {};
        if (!String(storeValue.name || '').trim()) {
            nextErrors.name = getFormattedMessage('store.name.validate.label') || 'Store name is required.';
        }
        if (storeValue.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(storeValue.email.trim())) {
            nextErrors.email = 'Please enter a valid email address.';
        }
        if (logoFile) {
            if (!ALLOWED_LOGO_TYPES.includes(logoFile.type)) {
                nextErrors.logo = 'Logo must be a JPG, PNG, or WEBP image.';
            } else if (logoFile.size > MAX_LOGO_BYTES) {
                nextErrors.logo = 'Logo image size must not exceed 2MB.';
            }
        }
        setErrors(nextErrors);
        return Object.keys(nextErrors).length === 0;
    };

    const onChangeInput = (e) => {
        const { name, value, type, checked } = e.target;
        setStoreValue((inputs) => ({
            ...inputs,
            [name]: type === 'checkbox' ? checked : value,
        }));
        if (errors[name]) {
            setErrors((prev) => ({ ...prev, [name]: '' }));
        }
    };

    const onLogoChange = (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file) {
            return;
        }
        if (!ALLOWED_LOGO_TYPES.includes(file.type)) {
            setErrors((prev) => ({ ...prev, logo: 'Logo must be a JPG, PNG, or WEBP image.' }));
            return;
        }
        if (file.size > MAX_LOGO_BYTES) {
            setErrors((prev) => ({ ...prev, logo: 'Logo image size must not exceed 2MB.' }));
            return;
        }
        setErrors((prev) => ({ ...prev, logo: '' }));
        setLogoFile(file);
        setRemoveLogo(false);
        const reader = new FileReader();
        reader.onload = () => {
            setLogoPreview(typeof reader.result === 'string' ? reader.result : '');
        };
        reader.readAsDataURL(file);
    };

    const handleRemoveLogo = () => {
        setLogoFile(null);
        setLogoPreview('');
        setRemoveLogo(true);
        setErrors((prev) => ({ ...prev, logo: '' }));
    };

    const prepareFormData = (values) => {
        const formData = new FormData();
        const textFields = [
            'name',
            'display_name',
            'description',
            'phone',
            'alt_phone',
            'email',
            'website',
            'address_line',
            'holding_number',
            'area',
            'city',
            'postal_code',
            'country',
            'business_registration_number',
            'bin_vat_number',
            'tin_number',
            'currency_id',
            'invoice_header_text',
            'invoice_footer_text',
            'default_print_format',
        ];

        textFields.forEach((field) => {
            const val = values[field];
            if (val !== undefined && val !== null) {
                formData.append(field, String(val));
            }
        });

        formData.append('show_logo', values.show_logo ? '1' : '0');
        formData.append('show_address', values.show_address ? '1' : '0');
        formData.append('show_contact', values.show_contact ? '1' : '0');

        if (logoFile) {
            formData.append('logo', logoFile);
        } else if (removeLogo) {
            formData.append('remove_logo', '1');
        }

        if (isEdit) {
            formData.append('_method', 'PATCH');
        }
        return formData;
    };

    const clearData = () => {
        setStoreValue(EMPTY_FORM);
        setLogoFile(null);
        setLogoPreview('');
        setRemoveLogo(false);
        setErrors({});
    };

    const handleCancelButton = () => {
        clearData();
        handleClose(false);
    };

    const onSubmit = async (e) => {
        if (e) e.preventDefault();
        if (!handleValidation()) {
            return;
        }
        setSubmitting(true);
        const payload = prepareFormData(storeValue);
        const result = isEdit
            ? await dispatch(editStore(data?.id, payload, handleClose))
            : await dispatch(addStore(payload, handleClose, clearData));

        if (result && !result.ok && result.errors) {
            const mapped = {};
            Object.entries(result.errors).forEach(([key, msgs]) => {
                mapped[key] = Array.isArray(msgs) ? msgs[0] : msgs;
            });
            setErrors((prev) => ({ ...prev, ...mapped }));
        }
        setSubmitting(false);
    };

    return (
        <Modal
            show={show}
            onHide={handleCancelButton}
            keyboard={false}
            centered
            className="sm-store-modal"
            dialogClassName="sm-store-modal-dialog"
            contentClassName="sm-store-modal-content"
        >
            <form onSubmit={onSubmit} className="sm-store-modal-form" noValidate>
                <Modal.Header closeButton className="sm-store-modal-header">
                    <div>
                        <div className="d-flex align-items-center gap-2 flex-wrap">
                            <Modal.Title className="fw-bold mb-0" style={{ color: '#092B48' }}>
                                {title}
                            </Modal.Title>
                            <span
                                className="badge"
                                style={{
                                    backgroundColor: isEdit ? '#FFF7ED' : '#ECFDF5',
                                    color: isEdit ? '#C2410C' : '#047857',
                                    border: `1px solid ${isEdit ? '#FDBA74' : '#A7F3D0'}`,
                                }}
                            >
                                {isEdit ? 'Edit Store Profile' : 'New Store'}
                            </span>
                        </div>
                        <small className="text-muted d-block mt-1">
                            Manage store identity, contact details, business address, tax IDs, and invoice branding.
                        </small>
                    </div>
                </Modal.Header>

                <Modal.Body className="sm-store-modal-body" data-testid="store-modal-scroll-body">
                    {isEdit && data?.id && (
                        <div className="d-flex flex-wrap gap-2 mb-3 pb-2 border-bottom" data-testid="store-modal-tabs">
                            <button
                                type="button"
                                className={`btn btn-sm ${activeTab === 'profile' ? 'sm-store-btn-primary' : 'btn-light border'}`}
                                onClick={() => setActiveTab('profile')}
                            >
                                Store Profile &amp; Branding
                            </button>
                            <button
                                type="button"
                                className={`btn btn-sm ${activeTab === 'warehouses' ? 'sm-store-btn-primary' : 'btn-light border'}`}
                                onClick={() => setActiveTab('warehouses')}
                            >
                                <FontAwesomeIcon icon={faWarehouse} className="me-1" />
                                Warehouses ({storeWarehouses.length})
                            </button>
                        </div>
                    )}

                    {activeTab === 'warehouses' && isEdit && data?.id ? (
                        <div className="sm-store-section-card" data-testid="store-profile-warehouses-tab">
                            <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div>
                                    <h6 className="fw-bold mb-0" style={{ color: '#092B48' }}>
                                        Warehouses for {data?.display_name || data?.name}
                                    </h6>
                                    <small className="text-muted">Manage warehouses owned by this store.</small>
                                </div>
                                <div className="d-flex gap-2">
                                    <a
                                        href={`/user/warehouse/create?store_id=${data.id}`}
                                        className="btn btn-sm sm-store-btn-primary"
                                    >
                                        <FontAwesomeIcon icon={faPlus} className="me-1" />
                                        Add Warehouse
                                    </a>
                                    <a
                                        href={`/user/warehouse?store_id=${data.id}`}
                                        className="btn btn-sm btn-outline-secondary"
                                    >
                                        Manage All Warehouses
                                    </a>
                                </div>
                            </div>
                            {storeWarehouses.length === 0 ? (
                                <div className="text-center text-muted py-4">
                                    No warehouses linked to this store yet.
                                </div>
                            ) : (
                                <div className="table-responsive">
                                    <table className="table table-sm table-hover align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Warehouse Name</th>
                                                <th>Code</th>
                                                <th>Type</th>
                                                <th>POS</th>
                                                <th>Status</th>
                                                <th className="text-end">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {storeWarehouses.map((w) => {
                                                const wa = w.attributes || {};
                                                return (
                                                    <tr key={w.id}>
                                                        <td className="fw-semibold">{wa.name}</td>
                                                        <td className="font-monospace small">{wa.code || '—'}</td>
                                                        <td className="text-capitalize small">{wa.warehouse_type || 'branch'}</td>
                                                        <td>
                                                            <span className={`badge ${wa.pos_enabled !== false ? 'bg-light-success text-success' : 'bg-light text-muted border'}`}>
                                                                {wa.pos_enabled !== false ? 'Enabled' : 'Disabled'}
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <span className={`badge ${wa.status !== false ? 'bg-success' : 'bg-secondary'}`}>
                                                                {wa.status !== false ? 'Active' : 'Inactive'}
                                                            </span>
                                                        </td>
                                                        <td className="text-end">
                                                            <a
                                                                href={`/user/warehouse/detail/${w.id}`}
                                                                className="btn btn-sm btn-light text-info me-1"
                                                                title="View Warehouse"
                                                            >
                                                                <FontAwesomeIcon icon={faEye} />
                                                            </a>
                                                            <a
                                                                href={`/user/warehouse/edit/${w.id}`}
                                                                className="btn btn-sm btn-light text-primary"
                                                                title="Edit Warehouse"
                                                            >
                                                                <FontAwesomeIcon icon={faPenToSquare} />
                                                            </a>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    ) : (
                        <>
                    {!isEdit && storeLimitReached && (
                        <div className="alert alert-warning py-2 px-3 mb-3 fs-6" role="alert">
                            You have reached your current plan&apos;s store limit ({storeCount}/{storeLimit}). Upgrade your subscription plan to create additional stores.
                        </div>
                    )}

                    {/* 1. Basic Information */}
                    <div className="sm-store-section-card">
                        <SectionHeader
                            number="1"
                            icon={faStore}
                            title="Basic Information"
                            subtitle="Core store identity used across StockMate and printed documents"
                        />
                        <div className="row g-3">
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">
                                    {getFormattedMessage('store.name.title') || 'Store Name'}{' '}
                                    <span className="required" />
                                </label>
                                <input
                                    type="text"
                                    name="name"
                                    value={storeValue.name}
                                    placeholder={placeholderText('store.name.placeholder.title') || 'e.g. Dhaka Main Branch'}
                                    className={`form-control ${errors.name ? 'is-invalid' : ''}`}
                                    autoComplete="off"
                                    onChange={onChangeInput}
                                />
                                {errors.name && (
                                    <span className="text-danger d-block fw-400 fs-small mt-1">{errors.name}</span>
                                )}
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Display Name</label>
                                <input
                                    type="text"
                                    name="display_name"
                                    value={storeValue.display_name}
                                    placeholder="Business / Invoice display name (optional)"
                                    className="form-control"
                                    autoComplete="off"
                                    onChange={onChangeInput}
                                />
                                <small className="text-muted">Shown prominently on A4 invoices and thermal receipts.</small>
                            </div>
                            <div className="col-12">
                                <label className="form-label fw-semibold">Store Description</label>
                                <textarea
                                    name="description"
                                    rows={2}
                                    value={storeValue.description}
                                    placeholder="Short tagline or description of this store"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                        </div>
                    </div>

                    {/* 2. Logo Upload */}
                    <div className="sm-store-section-card">
                        <SectionHeader
                            number="2"
                            icon={faImage}
                            title="Logo Upload"
                            subtitle="Shown on A4 invoices, 58mm/80mm thermal receipts, and PDF reports"
                        />
                        <div className="d-flex flex-column flex-sm-row align-items-start align-items-sm-center gap-3">
                            <div className="sm-store-logo-preview-box">
                                {logoPreview ? (
                                    <img src={logoPreview} alt="Store Logo Preview" />
                                ) : (
                                    <span className="text-muted small text-center">No Logo Uploaded</span>
                                )}
                            </div>
                            <div className="flex-grow-1">
                                <div className="d-flex flex-wrap gap-2 align-items-center mb-2">
                                    <label
                                        className="btn btn-sm sm-store-btn-primary mb-0"
                                        style={{ cursor: 'pointer' }}
                                    >
                                        <FontAwesomeIcon icon={faUpload} className="me-2" />
                                        {logoPreview ? 'Replace Logo' : 'Upload Logo'}
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            className="d-none"
                                            onChange={onLogoChange}
                                        />
                                    </label>
                                    {logoPreview && (
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-danger"
                                            onClick={handleRemoveLogo}
                                        >
                                            <FontAwesomeIcon icon={faTrash} className="me-2" />
                                            Remove Logo
                                        </button>
                                    )}
                                </div>
                                <small className="text-muted d-block">
                                    Accepted formats: JPG, PNG, WEBP. Maximum file size: 2MB. Recommended transparent or white background.
                                </small>
                                {errors.logo && (
                                    <span className="text-danger d-block fw-400 fs-small mt-1">{errors.logo}</span>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* 3. Contact Information */}
                    <div className="sm-store-section-card">
                        <SectionHeader
                            number="3"
                            icon={faPhone}
                            title="Contact Information"
                            subtitle="Phone, email, and website printed in store headers"
                        />
                        <div className="row g-3">
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Primary Phone</label>
                                <input
                                    type="text"
                                    name="phone"
                                    value={storeValue.phone}
                                    placeholder="e.g. +880 1700-000000"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Alternative Phone</label>
                                <input
                                    type="text"
                                    name="alt_phone"
                                    value={storeValue.alt_phone}
                                    placeholder="Optional secondary phone"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Email</label>
                                <input
                                    type="email"
                                    name="email"
                                    value={storeValue.email}
                                    placeholder="store@example.com"
                                    className={`form-control ${errors.email ? 'is-invalid' : ''}`}
                                    onChange={onChangeInput}
                                />
                                {errors.email && (
                                    <span className="text-danger d-block fw-400 fs-small mt-1">{errors.email}</span>
                                )}
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Website</label>
                                <input
                                    type="text"
                                    name="website"
                                    value={storeValue.website}
                                    placeholder="https://example.com"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                        </div>
                    </div>

                    {/* 4. Business Address */}
                    <div className="sm-store-section-card">
                        <SectionHeader
                            number="4"
                            icon={faLocationDot}
                            title="Business Address"
                            subtitle="Full store address displayed on invoices and official documents"
                        />
                        <div className="row g-3">
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Address Line</label>
                                <input
                                    type="text"
                                    name="address_line"
                                    value={storeValue.address_line}
                                    placeholder="Street, Road, Market Name"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Holding Number</label>
                                <input
                                    type="text"
                                    name="holding_number"
                                    value={storeValue.holding_number}
                                    placeholder="e.g. House 12 / Shop 4"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Area / Village</label>
                                <input
                                    type="text"
                                    name="area"
                                    value={storeValue.area}
                                    placeholder="Area, Thana, or Village"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">City / District</label>
                                <input
                                    type="text"
                                    name="city"
                                    value={storeValue.city}
                                    placeholder="e.g. Dhaka"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Postal Code</label>
                                <input
                                    type="text"
                                    name="postal_code"
                                    value={storeValue.postal_code}
                                    placeholder="e.g. 1207"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Country</label>
                                <input
                                    type="text"
                                    name="country"
                                    value={storeValue.country}
                                    placeholder="Bangladesh"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                        </div>
                    </div>

                    {/* 5. Business & Tax Information */}
                    <div className="sm-store-section-card">
                        <SectionHeader
                            number="5"
                            icon={faFileInvoiceDollar}
                            title="Business & Tax Information"
                            subtitle="Registration, BIN/VAT, TIN, and default store currency"
                        />
                        <div className="row g-3">
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Business Registration No.</label>
                                <input
                                    type="text"
                                    name="business_registration_number"
                                    value={storeValue.business_registration_number}
                                    placeholder="Trade License / Reg. No."
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">BIN / VAT Number</label>
                                <input
                                    type="text"
                                    name="bin_vat_number"
                                    value={storeValue.bin_vat_number}
                                    placeholder="BIN / VAT ID"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">TIN Number</label>
                                <input
                                    type="text"
                                    name="tin_number"
                                    value={storeValue.tin_number}
                                    placeholder="TIN ID"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold" htmlFor="store-currency-select">Currency</label>
                                <ThemedSelect
                                    inputId="store-currency-select"
                                    ariaLabel="Store Currency"
                                    options={[
                                        { value: '', label: 'Default Store Currency' },
                                        ...currencies.map((c) => ({
                                            value: String(c.id),
                                            label: `${c.attributes?.name || c.attributes?.code} (${c.attributes?.symbol || ''})`,
                                        })),
                                    ]}
                                    value={storeValue.currency_id}
                                    onChange={(val) => setStoreValue((prev) => ({ ...prev, currency_id: val || '' }))}
                                    placeholder="Default Store Currency"
                                />
                            </div>
                        </div>
                    </div>

                    {/* 6. Invoice & Receipt Settings */}
                    <div className="sm-store-section-card">
                        <SectionHeader
                            number="6"
                            icon={faReceipt}
                            title="Invoice & Receipt Settings"
                            subtitle="Header/footer messages, visibility toggles, and default print format"
                        />
                        <div className="row g-3">
                            <div className="col-md-6">
                                <label className="form-label fw-semibold">Invoice Header Text</label>
                                <input
                                    type="text"
                                    name="invoice_header_text"
                                    value={storeValue.invoice_header_text}
                                    placeholder="Optional top header banner text"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-md-6">
                                <label className="form-label fw-semibold" htmlFor="store-print-format-select">Default Print Format</label>
                                <ThemedSelect
                                    inputId="store-print-format-select"
                                    ariaLabel="Default Print Format"
                                    options={[
                                        { value: 'a4', label: 'A4 Document' },
                                        { value: '80mm', label: '80mm Thermal Receipt' },
                                        { value: '58mm', label: '58mm Thermal Receipt' },
                                    ]}
                                    value={storeValue.default_print_format}
                                    onChange={(val) => setStoreValue((prev) => ({ ...prev, default_print_format: val || 'a4' }))}
                                    isSearchable={false}
                                />
                            </div>
                            <div className="col-12">
                                <label className="form-label fw-semibold">Invoice Footer / Thank You Message</label>
                                <input
                                    type="text"
                                    name="invoice_footer_text"
                                    value={storeValue.invoice_footer_text}
                                    placeholder="e.g. Thank you for shopping with us!"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                            <div className="col-12 d-flex flex-wrap gap-4 pt-1">
                                <div className="form-check form-switch">
                                    <input
                                        className="form-check-input"
                                        type="checkbox"
                                        id="storeShowLogo"
                                        name="show_logo"
                                        checked={Boolean(storeValue.show_logo)}
                                        onChange={onChangeInput}
                                    />
                                    <label className="form-check-label" htmlFor="storeShowLogo">
                                        Show Logo on Documents
                                    </label>
                                </div>
                                <div className="form-check form-switch">
                                    <input
                                        className="form-check-input"
                                        type="checkbox"
                                        id="storeShowAddress"
                                        name="show_address"
                                        checked={Boolean(storeValue.show_address)}
                                        onChange={onChangeInput}
                                    />
                                    <label className="form-check-label" htmlFor="storeShowAddress">
                                        Show Address on Documents
                                    </label>
                                </div>
                                <div className="form-check form-switch">
                                    <input
                                        className="form-check-input"
                                        type="checkbox"
                                        id="storeShowContact"
                                        name="show_contact"
                                        checked={Boolean(storeValue.show_contact)}
                                        onChange={onChangeInput}
                                    />
                                    <label className="form-check-label" htmlFor="storeShowContact">
                                        Show Contact Details on Documents
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                        </>
                    )}
                </Modal.Body>

                <Modal.Footer className="sm-store-modal-footer">
                    <button
                        onClick={handleCancelButton}
                        className="btn btn-secondary"
                        type="button"
                        disabled={submitting}
                    >
                        {getFormattedMessage('globally.cancel-btn') || 'Cancel'}
                    </button>
                    <button
                        className="btn sm-store-btn-primary"
                        type="submit"
                        disabled={submitting || (!isEdit && storeLimitReached)}
                    >
                        {submitting
                            ? 'Saving...'
                            : isEdit
                              ? 'Save Changes'
                              : getFormattedMessage('globally.save-btn') || 'Save Store'}
                    </button>
                </Modal.Footer>
            </form>
        </Modal>
    );
};

export default StoreForm;
