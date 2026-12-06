import React, { useState } from "react";
import Modal from "react-bootstrap/Modal";
import Form from "react-bootstrap/Form";
import { connect } from "react-redux";
import * as EmailValidator from "email-validator";
import {
    getFormattedMessage,
    placeholderText,
    numValidate,
} from "../../../shared/sharedMethod";
import { editCustomer } from "../../../store/action/customerAction";
import ModelFooter from "../../../shared/components/modelFooter";
import { addCustomer } from "../../../store/action/pos/customerAction";
import useFormFieldConfig from "../../../hooks/useFormFieldConfig";

const CustomerForm = (props) => {
    const {
        show,
        hide,
        singleCustomer,
        addCustomer,
        setSelectedCustomerOption,
    } = props;

    const { isVisible, isRequired, getLabel, getHelpText } = useFormFieldConfig("customer");

    const [customerValue, setCustomerValue] = useState({
        name: singleCustomer ? singleCustomer[0].name : "",
        email: singleCustomer ? singleCustomer[0].email : "",
        phone: singleCustomer ? singleCustomer[0].phone : "",
        country: singleCustomer ? singleCustomer[0].country : "",
        city: singleCustomer ? singleCustomer[0].city : "",
        address: singleCustomer ? singleCustomer[0].address : "",
    });

    const [errors, setErrors] = useState({
        name: "",
        email: "",
        phone: "",
        country: "",
        city: "",
        address: "",
    });

    const disabled =
        singleCustomer &&
        singleCustomer[0].phone === customerValue.phone &&
        singleCustomer[0].name === customerValue.name &&
        singleCustomer[0].country === customerValue.country &&
        singleCustomer[0].city === customerValue.city &&
        singleCustomer[0].email === customerValue.email &&
        singleCustomer[0].address === customerValue.address;

    const handleValidation = () => {
        let errorss = {};
        let isValid = true;

        // Name is always protected mandatory
        if (!customerValue["name"] || !customerValue["name"].trim()) {
            errorss["name"] = getFormattedMessage("globally.input.name.validate.label");
            isValid = false;
        }

        // Email validation
        if (isVisible("email")) {
            if (isRequired("email") && (!customerValue["email"] || !customerValue["email"].trim())) {
                errorss["email"] = getFormattedMessage("globally.input.email.validate.label");
                isValid = false;
            } else if (customerValue["email"] && !EmailValidator.validate(customerValue["email"])) {
                errorss["email"] = getFormattedMessage("globally.input.email.valid.validate.label");
                isValid = false;
            }
        }

        // Phone validation
        if (isVisible("phone")) {
            if (isRequired("phone") && (!customerValue["phone"] || !String(customerValue["phone"]).trim())) {
                errorss["phone"] = getFormattedMessage("globally.input.phone-number.validate.label");
                isValid = false;
            }
        }

        // Country validation
        if (isVisible("country")) {
            if (isRequired("country") && (!customerValue["country"] || !customerValue["country"].trim())) {
                errorss["country"] = getFormattedMessage("globally.input.country.validate.label");
                isValid = false;
            }
        }

        // City validation
        if (isVisible("city")) {
            if (isRequired("city") && (!customerValue["city"] || !customerValue["city"].trim())) {
                errorss["city"] = getFormattedMessage("globally.input.city.validate.label");
                isValid = false;
            }
        }

        // Address validation
        if (isVisible("address")) {
            if (isRequired("address") && (!customerValue["address"] || !customerValue["address"].trim())) {
                errorss["address"] = getFormattedMessage("globally.input.address.validate.label");
                isValid = false;
            }
        }

        setErrors(errorss);
        return isValid;
    };

    const onChangeInput = (e) => {
        e.preventDefault();
        const { name, value } = e.target;
        setCustomerValue((inputs) => ({
            ...inputs,
            [name]: value,
        }));
        setErrors((prev) => ({ ...prev, [name]: "" }));
    };

    const sanitizePayload = () => {
        const payload = { ...customerValue };
        if (!isVisible("email")) payload.email = null;
        if (!isVisible("phone")) payload.phone = null;
        if (!isVisible("country")) payload.country = null;
        if (!isVisible("city")) payload.city = null;
        if (!isVisible("address")) payload.address = null;
        return payload;
    };

    const addCustomerData = (formValue) => {
        addCustomer(formValue, hide, setSelectedCustomerOption);
    };

    const onSubmit = (event) => {
        event.preventDefault();
        const valid = handleValidation();
        if (valid) {
            const payload = sanitizePayload();
            setCustomerValue(payload);
            addCustomerData(payload);
        }
    };

    return (
        <>
            <Modal
                show={show}
                onHide={() => hide(false)}
                keyboard={true}
                size="lg"
            >
                <Modal.Header closeButton>
                    <Modal.Title>
                        {getFormattedMessage("customer.create.title")}
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body className="p-0">
                    <div className="card">
                        <div className="card-body">
                            <Form>
                                <div className="row">
                                    <div className="col-md-6 mb-3">
                                        <label className="form-label">
                                            {getLabel("name", getFormattedMessage("globally.input.name.label"))}:
                                        </label>
                                        <span className="required" />
                                        <input
                                            type="text"
                                            name="name"
                                            value={customerValue.name}
                                            placeholder={placeholderText(
                                                "globally.input.name.placeholder.label"
                                            )}
                                            className="form-control"
                                            autoFocus={true}
                                            onChange={(e) => onChangeInput(e)}
                                        />
                                        {getHelpText("name") && (
                                            <small className="text-muted d-block mt-1">{getHelpText("name")}</small>
                                        )}
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors["name"] ? errors["name"] : null}
                                        </span>
                                    </div>

                                    {isVisible("email") && (
                                        <div className="col-md-6 mb-3">
                                            <label className="form-label">
                                                {getLabel("email", getFormattedMessage("globally.input.email.label"))}:
                                            </label>
                                            {isRequired("email") && <span className="required" />}
                                            <input
                                                type="text"
                                                name="email"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "globally.input.email.placeholder.label"
                                                )}
                                                onChange={(e) => onChangeInput(e)}
                                                value={customerValue.email}
                                            />
                                            {getHelpText("email") && (
                                                <small className="text-muted d-block mt-1">{getHelpText("email")}</small>
                                            )}
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["email"] ? errors["email"] : null}
                                            </span>
                                        </div>
                                    )}

                                    {isVisible("phone") && (
                                        <div className="col-md-6 mb-3">
                                            <label className="form-label">
                                                {getLabel("phone", getFormattedMessage("globally.input.phone-number.label"))}:
                                            </label>
                                            {isRequired("phone") && <span className="required" />}
                                            <input
                                                type="text"
                                                name="phone"
                                                className="form-control"
                                                pattern="[0-9]*"
                                                placeholder={placeholderText(
                                                    "globally.input.phone-number.placeholder.label"
                                                )}
                                                onKeyPress={(event) => numValidate(event)}
                                                onChange={(e) => onChangeInput(e)}
                                                value={customerValue.phone}
                                            />
                                            {getHelpText("phone") && (
                                                <small className="text-muted d-block mt-1">{getHelpText("phone")}</small>
                                            )}
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["phone"] ? errors["phone"] : null}
                                            </span>
                                        </div>
                                    )}

                                    {isVisible("country") && (
                                        <div className="col-md-6 mb-3">
                                            <label className="form-label">
                                                {getLabel("country", getFormattedMessage("globally.input.country.label"))}:
                                            </label>
                                            {isRequired("country") && <span className="required" />}
                                            <input
                                                type="text"
                                                name="country"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "globally.input.country.placeholder.label"
                                                )}
                                                onChange={(e) => onChangeInput(e)}
                                                value={customerValue.country}
                                            />
                                            {getHelpText("country") && (
                                                <small className="text-muted d-block mt-1">{getHelpText("country")}</small>
                                            )}
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["country"] ? errors["country"] : null}
                                            </span>
                                        </div>
                                    )}

                                    {isVisible("city") && (
                                        <div className="col-md-6 mb-3">
                                            <label className="form-label">
                                                {getLabel("city", getFormattedMessage("globally.input.city.label"))}:
                                            </label>
                                            {isRequired("city") && <span className="required" />}
                                            <input
                                                type="text"
                                                name="city"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "globally.input.city.placeholder.label"
                                                )}
                                                onChange={(e) => onChangeInput(e)}
                                                value={customerValue.city}
                                            />
                                            {getHelpText("city") && (
                                                <small className="text-muted d-block mt-1">{getHelpText("city")}</small>
                                            )}
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["city"] ? errors["city"] : null}
                                            </span>
                                        </div>
                                    )}

                                    {isVisible("address") && (
                                        <div className="col-md-6 mb-3">
                                            <label className="form-label">
                                                {getLabel("address", getFormattedMessage("globally.input.address.label"))}:
                                            </label>
                                            {isRequired("address") && <span className="required" />}
                                            <input
                                                type="text"
                                                name="address"
                                                className="form-control"
                                                placeholder={placeholderText(
                                                    "globally.input.address.placeholder.label"
                                                )}
                                                onChange={(e) => onChangeInput(e)}
                                                value={customerValue.address}
                                            />
                                            {getHelpText("address") && (
                                                <small className="text-muted d-block mt-1">{getHelpText("address")}</small>
                                            )}
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors["address"] ? errors["address"] : null}
                                            </span>
                                        </div>
                                    )}

                                    <ModelFooter
                                        onEditRecord={singleCustomer}
                                        onSubmit={onSubmit}
                                        editDisabled={disabled}
                                        addDisabled={!customerValue.name}
                                        link="/user/pos"
                                        modelhide={hide}
                                    />
                                </div>
                            </Form>
                        </div>
                    </div>
                </Modal.Body>
            </Modal>
        </>
    );
};

export default connect(null, { editCustomer, addCustomer })(CustomerForm);
