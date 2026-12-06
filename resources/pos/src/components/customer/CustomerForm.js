import React, { useState } from "react";
import Form from "react-bootstrap/Form";
import { connect } from "react-redux";
import * as EmailValidator from "email-validator";
import { useNavigate } from "react-router-dom";
import {
    getFormattedMessage,
    placeholderText,
    numValidate,
} from "../../shared/sharedMethod";
import { editCustomer } from "../../store/action/customerAction";
import ModelFooter from "../../shared/components/modelFooter";
import ReactDatePicker from "../../shared/datepicker/ReactDatePicker";
import moment from "moment";
import useFormFieldConfig from "../../hooks/useFormFieldConfig";

const CustomerForm = (props) => {
    const { addCustomerData, id, editCustomer, singleCustomer } = props;
    const navigate = useNavigate();

    const { isVisible, isRequired, getLabel, getHelpText } = useFormFieldConfig("customer");

    const [customerValue, setCustomerValue] = useState({
        name: singleCustomer ? singleCustomer[0].name : "",
        dob: singleCustomer
            ? singleCustomer[0].dob === null
                ? null
                : moment(singleCustomer[0].dob).toDate()
            : null,
        email: singleCustomer ? singleCustomer[0].email : "",
        phone: singleCustomer ? singleCustomer[0].phone : "",
        country: singleCustomer ? singleCustomer[0].country : "",
        city: singleCustomer ? singleCustomer[0].city : "",
        address: singleCustomer ? singleCustomer[0].address : "",
    });

    const [errors, setErrors] = useState({
        dob: "",
        name: "",
        email: "",
        phone: "",
        country: "",
        city: "",
        address: "",
    });

    const disabled =
        singleCustomer &&
        singleCustomer[0].dob === customerValue.dob &&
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

        // DOB validation
        if (isVisible("dob")) {
            if (isRequired("dob") && !customerValue["dob"]) {
                errorss["dob"] = "Date of birth is required";
                isValid = false;
            }
        }

        setErrors(errorss);
        return isValid;
    };

    const handleCallback = (date) => {
        setCustomerValue((previousState) => {
            return { ...previousState, dob: date };
        });
        setErrors((prev) => ({ ...prev, dob: "" }));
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
        if (singleCustomer) {
            // When editing an existing customer, preserve existing values for hidden fields
            const existing = (singleCustomer && singleCustomer[0]) ? singleCustomer[0] : {};
            if (!isVisible("email")) payload.email = existing.email ?? null;
            if (!isVisible("phone")) payload.phone = existing.phone ?? null;
            if (!isVisible("country")) payload.country = existing.country ?? null;
            if (!isVisible("city")) payload.city = existing.city ?? null;
            if (!isVisible("address")) payload.address = existing.address ?? null;
            if (!isVisible("dob")) payload.dob = existing.dob ?? null;
        } else {
            // When creating a new customer, hidden fields default to null
            if (!isVisible("email")) payload.email = null;
            if (!isVisible("phone")) payload.phone = null;
            if (!isVisible("country")) payload.country = null;
            if (!isVisible("city")) payload.city = null;
            if (!isVisible("address")) payload.address = null;
            if (!isVisible("dob")) payload.dob = null;
        }
        return payload;
    };

    const onSubmit = (event) => {
        event.preventDefault();
        const valid = handleValidation();
        if (valid) {
            const payload = sanitizePayload();
            if (singleCustomer) {
                if (!disabled) {
                    editCustomer(id, payload, navigate);
                }
            } else {
                addCustomerData(payload);
            }
        }
    };

    return (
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

                        {isVisible("dob") && (
                            <div className="col-md-6 mb-3">
                                <label className="form-label">
                                    {getLabel("dob", getFormattedMessage("DOB.input.label"))}:
                                </label>
                                {isRequired("dob") && <span className="required" />}
                                <div className="position-relative">
                                    <ReactDatePicker
                                        onChangeDate={handleCallback}
                                        newStartDate={customerValue.dob}
                                        readOnlyref={false}
                                        placeholder={placeholderText("select.date.of.birth")}
                                    />
                                </div>
                                {getHelpText("dob") && (
                                    <small className="text-muted d-block mt-1">{getHelpText("dob")}</small>
                                )}
                                <span className="text-danger d-block fw-400 fs-small mt-2">
                                    {errors["dob"] ? errors["dob"] : null}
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
                                <textarea
                                    type="text"
                                    rows="4"
                                    cols="50"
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
                            link="/user/customers"
                        />
                    </div>
                </Form>
            </div>
        </div>
    );
};

export default connect(null, { editCustomer })(CustomerForm);
