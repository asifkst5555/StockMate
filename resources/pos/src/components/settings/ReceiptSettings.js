import React, { useEffect, useState } from "react";
import { Form } from "react-bootstrap-v5";
import { connect } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPrint, faFloppyDisk } from "@fortawesome/free-solid-svg-icons";
import Spinner from "../../shared/components/loaders/Spinner";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import {
    getFormattedMessage,
    placeholderText,
} from "../../shared/sharedMethod";
import TabTitle from "../../shared/tab-title/TabTitle";
import { editReceiptSettings } from "../../store/action/receiptSettingsAction";
import { fetchSetting } from "../../store/action/settingAction";
import MasterLayout from "../MasterLayout";

const ReceiptSettings = (props) => {
    const { settings, editReceiptSettings, isLoading, fetchSetting } = props;

    const [formValues, setFormValues] = useState({
        show_note: true,
        notes: "",
        show_phone: true,
        show_customer: true,
        show_address: true,
        show_email: true,
        show_tax_discount_shipping: true,
        show_barcode_in_receipt: true,
        show_logo_in_receipt: true,
        show_product_code: true,
        show_tax: true,
    });

    const [disable, setDisable] = React.useState(true);
    const [error, setError] = useState("");

    useEffect(() => {
        fetchSetting();
    }, []);

    useEffect(() => {
        if (settings) {
            setFormValues({
                show_phone: settings.attributes?.show_phone == 1,
                show_address: settings.attributes?.show_address == 1,
                show_customer: settings.attributes?.show_customer == 1,
                show_email: settings.attributes?.show_email == 1,
                show_tax_discount_shipping:
                    settings.attributes?.show_tax_discount_shipping == 1,
                show_note: settings.attributes?.show_note == 1,
                notes: settings.attributes?.notes ?? "",
                show_barcode_in_receipt:
                    settings.attributes?.show_barcode_in_receipt == 1,
                show_logo_in_receipt:
                    settings.attributes?.show_logo_in_receipt == 1,
                show_product_code:
                    settings.attributes?.show_product_code == 1,
                show_tax: settings.attributes?.show_tax == 1,
            });
        }
    }, [settings]);

    const handleInputChange = (e) => {
        setDisable(false);
        const { name, value, type, checked } = e.target;
        setFormValues({
            ...formValues,
            [name]: type === "checkbox" ? checked : value,
        });
    };

    const handleValidation = () => {
        let isValid = false;
        if (formValues.show_note && formValues["notes"].trim() === "") {
            setError(
                getFormattedMessage(
                    "receipt-settigns.input.note.validate.label"
                )
            );
        } else {
            isValid = true;
        }
        return isValid;
    };

    const onEdit = (event) => {
        event.preventDefault();
        const valid = handleValidation();
        if (valid) {
            editReceiptSettings(formValues);
            setDisable(true);
            setError("");
        }
    };

    const storePartyToggles = [
        { name: "show_logo_in_receipt", labelKey: "settings.system-settings.select.logo.placeholder.label" },
        { name: "show_phone", labelKey: "receipt-settings.show-phone.label" },
        { name: "show_email", labelKey: "receipt-settings.show-email.label" },
        { name: "show_address", labelKey: "receipt-settings.show-address.label" },
        { name: "show_customer", labelKey: "receipt-settings.show-customer.label" },
    ];

    const lineItemToggles = [
        { name: "show_product_code", labelKey: "receipt-settings.show-product-code.label" },
        { name: "show_barcode_in_receipt", labelKey: "receipt-settings.show-barcode.label" },
        { name: "show_tax", labelKey: "show.tax.title" },
        { name: "show_tax_discount_shipping", labelKey: "receipt-settings.show-discount-shipping.label" },
    ];

    const renderToggleCard = ({ name, labelKey }) => {
        const checked = Boolean(formValues[name]);
        return (
            <div
                key={name}
                className={`sm-settings-toggle-card ${checked ? "is-enabled" : ""}`}
            >
                <label htmlFor={`receipt-toggle-${name}`} className="sm-settings-toggle-card__label">
                    {getFormattedMessage(labelKey)}
                </label>
                <div className="form-check form-switch m-0">
                    <input
                        id={`receipt-toggle-${name}`}
                        className="form-check-input cursor-pointer"
                        type="checkbox"
                        name={name}
                        checked={checked}
                        onChange={handleInputChange}
                    />
                </div>
            </div>
        );
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("receipt-settings.title")} />
            <div className="sm-settings-page">
                <div className="sm-settings-header">
                    <div className="sm-settings-header__left">
                        <div className="sm-settings-header__icon">
                            <FontAwesomeIcon icon={faPrint} />
                        </div>
                        <div>
                            <h1 className="sm-settings-header__title">
                                {getFormattedMessage("receipt-settings.title")}
                            </h1>
                            <p className="sm-settings-header__subtitle">
                                Control store branding, customer details, pricing breakdown, and footer notes on printed receipts.
                            </p>
                        </div>
                    </div>
                </div>
                {isLoading ? (
                    <Spinner />
                ) : (
                    <Form onSubmit={onEdit} className="sm-settings-card">
                        <div className="sm-settings-card__header">
                            <div>
                                <h2 className="sm-settings-card__title">Store &amp; Customer Visibility</h2>
                                <p className="sm-settings-card__subtitle">
                                    Header identity and party contact fields included on sales receipts.
                                </p>
                            </div>
                        </div>
                        <div className="sm-settings-card__body">
                            <div className="sm-settings-toggle-grid mb-4">
                                {storePartyToggles.map(renderToggleCard)}
                            </div>

                            <div className="pt-3 border-top mb-4">
                                <h3 className="sm-settings-card__title mb-1">Items, Tax &amp; Barcode Details</h3>
                                <p className="sm-settings-card__subtitle mb-3">
                                    Product identifiers and financial summary lines shown per sale.
                                </p>
                                <div className="sm-settings-toggle-grid">
                                    {lineItemToggles.map(renderToggleCard)}
                                </div>
                            </div>

                            <div className="pt-3 border-top">
                                <h3 className="sm-settings-card__title mb-2">Receipt Footer Note</h3>
                                <div className="sm-settings-toggle-grid mb-3">
                                    {renderToggleCard({
                                        name: "show_note",
                                        labelKey: "receipt-settings.show-note.label",
                                    })}
                                </div>
                                {formValues.show_note && (
                                    <div>
                                        <label className="form-label">
                                            {getFormattedMessage("globally.input.note.label")}:<span className="required" />
                                        </label>
                                        <textarea
                                            className="form-control"
                                            rows={3}
                                            placeholder={placeholderText("globally.input.note.label")}
                                            name="notes"
                                            value={formValues.notes}
                                            onChange={handleInputChange}
                                        />
                                        {error ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {error}
                                            </span>
                                        ) : null}
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="sm-settings-card__footer">
                            <button
                                disabled={disable}
                                className="btn btn-primary px-4"
                                type="submit"
                            >
                                <FontAwesomeIcon icon={faFloppyDisk} className="me-2" />
                                {getFormattedMessage("globally.save-btn")}
                            </button>
                        </div>
                    </Form>
                )}
            </div>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { isLoading, settings } = state;
    return { isLoading, settings };
};

export default connect(mapStateToProps, {
    editReceiptSettings,
    fetchSetting,
})(ReceiptSettings);
