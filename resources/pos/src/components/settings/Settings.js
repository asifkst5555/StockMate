import React, { useEffect, useMemo, useState } from "react";
import { Form } from "react-bootstrap-v5";
import { connect } from "react-redux";
import { Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faStore,
    faPenToSquare,
    faSliders,
    faBroom,
    faPhone,
    faEnvelope,
    faLocationDot,
    faPrint,
    faCoins,
    faGlobe,
} from "@fortawesome/free-solid-svg-icons";
import "./SettingsSummaryCard.css";
import { dateFormatOptions } from "../../constants";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import ReactSelect from "../../shared/select/reactSelect";
import {
    getFormattedMessage,
    placeholderText,
} from "../../shared/sharedMethod";
import TabTitle from "../../shared/tab-title/TabTitle";
import { fetchAllCustomer } from "../../store/action/customerAction";
import {
    editSetting,
    fetchCacheClear,
    fetchSetting,
} from "../../store/action/settingAction";
import { fetchAllWarehouses } from "../../store/action/warehouseAction";
import { fetchStore } from "../../store/action/storeAction";
import HeaderTitle from "../header/HeaderTitle";
import MasterLayout from "../MasterLayout";
import warning from "../../assets/images/warning.png";
import EditHoldConfirmationModal from "../../frontend/components/cart-product/EditHoldConfirmationModal";
import SettingsDashboardCards from "./SettingsDashboardCards";
import StoreForm from "../store/StoreForm";

const Settings = (props) => {
    const {
        fetchSetting,
        fetchAllCustomer,
        customers,
        fetchAllWarehouses,
        warehouses,
        editSetting,
        settings,
        dateFormat,
        fetchCacheClear,
        stores,
        fetchStore,
        allConfigData,
    } = props;

    const hasPosEntitlementField =
        allConfigData?.entitlements &&
        Object.prototype.hasOwnProperty.call(allConfigData.entitlements, "pos_management")
            ? allConfigData.entitlements.pos_management === true
            : null;

    const titlePlaceholder = placeholderText("settings.title");
    const customerPlaceholder = placeholderText("settings.system-settings.select.default-customer.placeholder.label");
    const warehousePlaceholder = placeholderText("settings.system-settings.select.default-warehouse.label");
    const dateFormatPlaceholder = placeholderText("settings.system-settings.select.date-format.label");

    const [settingValue, setSettingValue] = useState({
        default_customer: "",
        default_warehouse: "",
        date_format: "",
        currency_icon_right_side: false,
    });

    const [defaultDate, setDefaultDate] = useState(null);
    const [isClearCache, setIsClearCache] = useState(false);
    const [showStoreProfileModal, setShowStoreProfileModal] = useState(false);
    const [errors, setErrors] = useState({
        default_customer: "",
        default_warehouse: "",
        date_format: "",
    });
    const [disable, setDisable] = useState(true);

    useEffect(() => {
        fetchSetting();
        fetchAllWarehouses();
        if (typeof fetchStore === "function") {
            fetchStore(false);
        }
    }, []);

    useEffect(() => {
        if (hasPosEntitlementField === true) {
            fetchAllCustomer();
        }
    }, [hasPosEntitlementField]);

    useEffect(() => {
        if (settings?.attributes) {
            const attrs = settings.attributes;
            setSettingValue({
                default_customer: attrs.default_customer
                    ? {
                          value: Number(attrs.default_customer),
                          label: attrs.customer_name || "",
                      }
                    : "",
                default_warehouse: attrs.default_warehouse
                    ? {
                          value: Number(attrs.default_warehouse),
                          label: attrs.warehouse_name || "",
                      }
                    : "",
                date_format:
                    attrs.date_format === "y-m-d"
                        ? { value: "y-m-d", label: "YYYY-MM-DD" }
                        : attrs.date_format === "d-m-y"
                          ? { value: "d-m-y", label: "DD-MM-YYYY" }
                          : attrs.date_format === "m-d-y"
                            ? { value: "m-d-y", label: "MM-DD-YYYY" }
                            : attrs.date_format === "y.m.d"
                              ? { value: "y.m.d", label: "YYYY.MM.DD" }
                              : attrs.date_format === "d.m.y"
                                ? { value: "d.m.y", label: "DD.MM.YYYY" }
                                : attrs.date_format === "m.d.y"
                                  ? { value: "m.d.y", label: "MM.DD.YYYY" }
                                  : attrs.date_format === "y/m/d"
                                    ? { value: "y/m/d", label: "YYYY/MM/DD" }
                                    : attrs.date_format === "d/m/y"
                                      ? { value: "d/m/y", label: "DD/MM/YYYY" }
                                      : attrs.date_format === "m/d/y"
                                        ? { value: "m/d/y", label: "MM/DD/YYYY" }
                                        : "",
                currency_icon_right_side: attrs.is_currency_right == "1" || attrs.is_currency_right === true,
            });
            setDefaultDate(attrs.date_format || "y-m-d");
        }
    }, [settings]);

    const activeStore = useMemo(() => {
        if (Array.isArray(stores) && stores.length > 0) {
            const matched = stores.find((s) => s?.attributes?.active) || stores[0];
            if (matched) {
                return {
                    ...(matched.attributes || {}),
                    id: matched.id,
                };
            }
        }
        return null;
    }, [stores]);

    const summaryStore = useMemo(() => {
        const attrs = settings?.attributes || {};
        if (activeStore) {
            return {
                id: activeStore.id,
                name: activeStore.name || attrs.store_name || "Store",
                displayName: activeStore.display_name || "",
                logo: activeStore.logo_url || activeStore.logo_path || attrs.store_logo || "",
                phone: activeStore.phone || attrs.store_phone || "",
                email: activeStore.email || attrs.store_email || "",
                website: activeStore.website || "",
                address: activeStore.formatted_address || activeStore.address_line || attrs.store_address || "",
                currency: activeStore.currency_symbol || attrs.currency_symbol || "৳",
                tax: activeStore.bin_vat_number || activeStore.tin_number || "",
                printFormat: (activeStore.default_print_format || "a4").toUpperCase(),
            };
        }
        return {
            id: null,
            name: attrs.store_name || "Active Store",
            displayName: "",
            logo: attrs.store_logo || "",
            phone: attrs.store_phone || "",
            email: attrs.store_email || "",
            website: "",
            address: attrs.store_address || "",
            currency: attrs.currency_symbol || "৳",
            tax: "",
            printFormat: "A4",
        };
    }, [activeStore, settings]);

    const onCustomerChange = (obj) => {
        setDisable(false);
        setSettingValue((prev) => ({ ...prev, default_customer: obj }));
        setErrors((prev) => ({ ...prev, default_customer: "" }));
    };

    const onWarehouseChange = (obj) => {
        setDisable(false);
        setSettingValue((prev) => ({ ...prev, default_warehouse: obj }));
        setErrors((prev) => ({ ...prev, default_warehouse: "" }));
    };

    const onDateFormatChange = (obj) => {
        setDisable(false);
        setSettingValue((prev) => ({ ...prev, date_format: obj }));
        setErrors((prev) => ({ ...prev, date_format: "" }));
    };

    const handleChangedCurrency = (event) => {
        const checked = event.target.checked;
        setDisable(false);
        setSettingValue((prev) => ({ ...prev, currency_icon_right_side: checked }));
    };

    const handleValidation = () => {
        const nextErrors = {};
        if (hasPosEntitlementField !== false && !settingValue.default_customer) {
            nextErrors.default_customer = getFormattedMessage("sale.select.customer.validate.label");
        } else if (!settingValue.default_warehouse) {
            nextErrors.default_warehouse = getFormattedMessage("product.input.warehouse.validate.label");
        }
        setErrors(nextErrors);
        return Object.keys(nextErrors).length === 0;
    };

    const prepareFormData = (data) => {
        const formData = new FormData();
        const defaultCustomerValue = data.default_customer?.value
            ? data.default_customer.value
            : data.default_customer;
        if (defaultCustomerValue) {
            formData.append("default_customer", defaultCustomerValue);
        }
        formData.append(
            "default_warehouse",
            data.default_warehouse?.value ? data.default_warehouse.value : data.default_warehouse
        );
        if (data.date_format?.value) {
            formData.append("date_format", data.date_format.value);
        }
        formData.append("is_currency_right", data.currency_icon_right_side ? "1" : "0");
        return formData;
    };

    const onEdit = (event) => {
        event.preventDefault();
        if (handleValidation()) {
            editSetting(prepareFormData(settingValue), true, setDefaultDate);
            setDisable(true);
        }
    };

    const onConfirm = () => {
        fetchCacheClear();
        setIsClearCache(false);
    };

    const handleCloseStoreProfileModal = () => {
        setShowStoreProfileModal(false);
        fetchSetting();
        if (typeof fetchStore === "function") {
            fetchStore(false);
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={titlePlaceholder} />
            <SettingsDashboardCards />
            <HeaderTitle title={getFormattedMessage("settings.system-settings.title")} />

            {/* Compact Store Profile Summary Card (Single Source of Truth) */}
            <div className="card mb-4 sm-summary-card" data-testid="store-profile-summary-card">
                <div className="card-body p-4">
                    <div className="sm-summary-layout">
                        <div className="sm-summary-main">
                            <div className="sm-summary-logo-box" data-testid="store-summary-logo-box">
                                {summaryStore.logo ? (
                                    <img src={summaryStore.logo} alt={summaryStore.name} />
                                ) : (
                                    <FontAwesomeIcon icon={faStore} className="text-muted fs-1" />
                                )}
                            </div>
                            <div className="sm-summary-info">
                                {/* A. Store Identity */}
                                <div className="d-flex align-items-center gap-2 flex-wrap mb-1">
                                    <h4 className="fw-bold mb-0" style={{ color: "#092B48" }}>
                                        {summaryStore.name}
                                    </h4>
                                    <span
                                        className="badge"
                                        style={{ backgroundColor: "#FFF7ED", color: "#C2410C", border: "1px solid #FDBA74" }}
                                    >
                                        Active Store
                                    </span>
                                    {summaryStore.id && (
                                        <span className="text-muted small fw-semibold">
                                            Store #{summaryStore.id}
                                        </span>
                                    )}
                                </div>
                                {summaryStore.displayName && summaryStore.displayName !== summaryStore.name && (
                                    <div className="text-muted small fw-semibold">
                                        {summaryStore.displayName}
                                    </div>
                                )}

                                {/* B. Contact Information */}
                                {(summaryStore.phone || summaryStore.email || summaryStore.website) && (
                                    <div className="sm-summary-meta-grid">
                                        {summaryStore.phone && (
                                            <div className="sm-summary-meta-item">
                                                <FontAwesomeIcon icon={faPhone} className="me-2 text-muted" />
                                                {summaryStore.phone}
                                            </div>
                                        )}
                                        {summaryStore.email && (
                                            <div className="sm-summary-meta-item">
                                                <FontAwesomeIcon icon={faEnvelope} className="me-2 text-muted" />
                                                {summaryStore.email}
                                            </div>
                                        )}
                                        {summaryStore.website && (
                                            <div className="sm-summary-meta-item">
                                                <FontAwesomeIcon icon={faGlobe} className="me-2 text-muted" />
                                                {summaryStore.website}
                                            </div>
                                        )}
                                    </div>
                                )}

                                {/* C. Business Address */}
                                {summaryStore.address && (
                                    <div className="sm-summary-address-row">
                                        <FontAwesomeIcon icon={faLocationDot} className="me-2 text-muted" />
                                        {summaryStore.address}
                                    </div>
                                )}

                                {/* D. Operational Metadata */}
                                <div className="sm-summary-ops-row">
                                    <span>
                                        <FontAwesomeIcon icon={faCoins} className="me-1" />
                                        Currency: <strong>{summaryStore.currency}</strong>
                                    </span>
                                    <span>
                                        <FontAwesomeIcon icon={faPrint} className="me-1" />
                                        Default Print: <strong>{summaryStore.printFormat}</strong>
                                    </span>
                                    {summaryStore.tax && (
                                        <span>
                                            BIN/TIN: <strong>{summaryStore.tax}</strong>
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="sm-summary-actions">
                            {activeStore && (
                                <button
                                    type="button"
                                    className="btn text-white fw-semibold"
                                    style={{ backgroundColor: "#F97316" }}
                                    onClick={() => setShowStoreProfileModal(true)}
                                >
                                    <FontAwesomeIcon icon={faPenToSquare} className="me-2" />
                                    Edit Store Profile
                                </button>
                            )}
                            <Link to="/user/store" className="btn btn-outline-secondary">
                                Manage All Stores
                            </Link>
                        </div>
                    </div>
                </div>
            </div>

            {/* Operational Preferences (General Settings) */}
            <div className="card mb-4" data-testid="operational-settings-card">
                <div className="card-body p-4">
                    <div className="mb-4 pb-2" style={{ borderBottom: "2px solid #F97316" }}>
                        <h5 className="fw-bold mb-1" style={{ color: "#092B48" }}>
                            <FontAwesomeIcon icon={faSliders} className="me-2" style={{ color: "#F97316" }} />
                            Operational &amp; Display Preferences
                        </h5>
                        <small className="text-muted">
                            Configure store-level operational defaults for POS checkout, warehouse selection, and date/currency formatting.
                        </small>
                    </div>
                    <Form onSubmit={onEdit}>
                        <div className="row g-3">
                            {hasPosEntitlementField !== false && (
                                <div className="col-lg-6">
                                    {settings?.attributes && settingValue.default_customer && (
                                        <ReactSelect
                                            title={getFormattedMessage("settings.system-settings.select.default-customer.label")}
                                            placeholder={customerPlaceholder}
                                            defaultValue={settingValue.default_customer}
                                            data={customers}
                                            onChange={onCustomerChange}
                                            errors={errors.default_customer}
                                        />
                                    )}
                                </div>
                            )}
                            <div className="col-lg-6">
                                {settings?.attributes && settingValue.default_warehouse && (
                                    <ReactSelect
                                        title={getFormattedMessage("settings.system-settings.select.default-warehouse.label")}
                                        placeholder={warehousePlaceholder}
                                        defaultValue={settingValue.default_warehouse}
                                        data={warehouses}
                                        onChange={onWarehouseChange}
                                        errors={errors.default_warehouse}
                                    />
                                )}
                            </div>
                            <div className="col-lg-6">
                                {settings?.attributes && defaultDate && settingValue.date_format && (
                                    <ReactSelect
                                        title={getFormattedMessage("settings.system-settings.select.date-format.label")}
                                        placeholder={dateFormatPlaceholder}
                                        defaultValue={settingValue.date_format}
                                        data={dateFormatOptions}
                                        onChange={onDateFormatChange}
                                        errors={errors.date_format}
                                    />
                                )}
                            </div>
                            <div className="col-lg-6 d-flex flex-column justify-content-center">
                                <div className="form-label fw-semibold mb-1">
                                    {getFormattedMessage("currency.icon.right.side.lable")}
                                </div>
                                <div className="d-flex align-items-center mt-1">
                                    <label className="form-check form-switch form-switch-sm">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(settingValue.currency_icon_right_side)}
                                            name="currency_icon_right_side"
                                            onChange={handleChangedCurrency}
                                            className="me-3 form-check-input cursor-pointer"
                                        />
                                        <div className="control__indicator" />
                                    </label>
                                    <small className="text-muted">
                                        Display currency symbol after amounts (e.g. 100.00 {summaryStore.currency})
                                    </small>
                                </div>
                            </div>

                            <div className="col-12 pt-2">
                                <button
                                    disabled={disable}
                                    className="btn text-white"
                                    style={{ backgroundColor: "#F97316" }}
                                    type="submit"
                                >
                                    {getFormattedMessage("globally.save-btn")}
                                </button>
                            </div>
                        </div>
                    </Form>
                </div>
            </div>

            {/* Clear Cache */}
            <div className="card">
                <div className="card-body p-4">
                    <h5 className="fw-bold mb-1" style={{ color: "#092B48" }}>
                        <FontAwesomeIcon icon={faBroom} className="me-2" style={{ color: "#F97316" }} />
                        {getFormattedMessage("globally.clear.cache.title")}
                    </h5>
                    <p className="text-muted small mb-3">
                        Refresh cached configuration for the currently active store.
                    </p>
                    <button
                        className="btn btn-outline-primary"
                        type="button"
                        onClick={() => setIsClearCache(true)}
                    >
                        {getFormattedMessage("globally.clear.cache.title")}
                    </button>
                </div>
            </div>

            {isClearCache && (
                <EditHoldConfirmationModal
                    onConfirm={onConfirm}
                    onCancel={() => setIsClearCache(false)}
                    icon={warning}
                    title={getFormattedMessage("globally.clear.cache.warning.message")}
                />
            )}

            {activeStore && (
                <StoreForm
                    show={showStoreProfileModal}
                    isEdit={true}
                    data={activeStore}
                    handleClose={handleCloseStoreProfileModal}
                    title="Edit Store Profile"
                />
            )}
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const {
        customers,
        warehouses,
        settings,
        dateFormat,
        stores,
        allConfigData,
    } = state;
    return {
        customers,
        warehouses,
        settings,
        dateFormat,
        stores,
        allConfigData,
    };
};

export default connect(mapStateToProps, {
    fetchSetting,
    fetchAllCustomer,
    fetchAllWarehouses,
    editSetting,
    fetchCacheClear,
    fetchStore,
})(Settings);
