import React, { useEffect, useState } from "react";
import { InputGroup, Modal } from "react-bootstrap-v5";
import { decimalValidate, generateBarCode, getFormattedMessage, getFormattedOptions, placeholderText } from "../../shared/sharedMethod";
import { useDispatch, useSelector } from "react-redux";
import { taxMethodOptions } from "../../constants";
import Form from "react-bootstrap/Form";
import ReactSelect from "../../shared/select/reactSelect";
import { editProduct } from "../../store/action/productAction";
import { useNavigate } from "react-router";
import { faWandMagicSparkles } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { canViewProductCost } from "./productPriceHelpers";
import useFormFieldConfig from "../../hooks/useFormFieldConfig";

const EditSubProductModal = (props) => {

    const { show, productData, setShow } = props;
    const { frontSetting, allConfigData } = useSelector((state) => state);
    const showProductCost = canViewProductCost(allConfigData?.permissions);
    const { isVisible, isRequired, getLabel } = useFormFieldConfig("product");
    const [product, setProduct] = useState({});
    const [formInput, setFormInput] = useState({
        product_price: "",
        product_cost: "",
        showroom_price: "",
        wholesale_price: "",
        order_tax: "",
        stock_alert: "",
        tax_type: "",
        code: ""
    });
    const [errors, setErrors] = useState({});
    const taxTypeFilterOptions = getFormattedOptions(taxMethodOptions);

    const dispatch = useDispatch();
    const navigate = useNavigate();

    useEffect(() => {
        if (show) {
            setProduct(productData);
            setFormInput((prev) => ({
                ...prev,
                product_price: productData.product_price ?? "",
                product_cost: productData.product_cost ?? "",
                showroom_price: productData.showroom_price ?? "",
                wholesale_price: productData.wholesale_price ?? "",
                order_tax: productData.order_tax ? productData.order_tax : "",
                stock_alert: productData.stock_alert,
                tax_type: productData.tax_type,
                code: productData.code
            }));
        } else {
            setProduct({});
            setFormInput({
                product_price: "",
                product_cost: "",
                showroom_price: "",
                wholesale_price: "",
                order_tax: "",
                stock_alert: "",
                tax_type: "",
                code: ""
            });
            setErrors({});
        }
    }, [show]);

    const onProductDataChange = (e) => {
        setFormInput((prev) => ({
            ...prev,
            [e.target.name]: e.target.value,
        }));
        setErrors({});
    };

    const generateCode = () => {
        setFormInput((inputs) => ({
            ...inputs,
            code: generateBarCode(),
        }));
        setErrors({});
    };

    const onTaxTypeChange = (obj) => {
        setFormInput((prev) => ({
            ...prev,
            tax_type: obj,
        }));
        setErrors({});
    };

    const handleValidation = () => {
        let validationErrors = {};
        let isValid = false;
        if (showProductCost && isVisible("product_cost") && (formInput['product_cost'] === '' || formInput['product_cost'] === null || formInput['product_cost'] === undefined)) {
            validationErrors['product_cost'] = getFormattedMessage('product.input.product-cost.validate.label');
        } else if (isVisible("product_price") && (formInput['product_price'] === '' || formInput['product_price'] === null || formInput['product_price'] === undefined)) {
            validationErrors['product_price'] = getFormattedMessage('product.input.product-price.validate.label');
        } else if (isVisible("showroom_price") && isRequired("showroom_price") && (formInput['showroom_price'] === '' || formInput['showroom_price'] === null || formInput['showroom_price'] === undefined)) {
            validationErrors['showroom_price'] = 'Please enter showroom price';
        } else if (isVisible("wholesale_price") && isRequired("wholesale_price") && (formInput['wholesale_price'] === '' || formInput['wholesale_price'] === null || formInput['wholesale_price'] === undefined)) {
            validationErrors['wholesale_price'] = 'Please enter wholesale price';
        } else if (formInput['code'] == '') {
            validationErrors['code'] = getFormattedMessage('product.input.code.validate.label');
        } else if (formInput['order_tax'] > 100) {
            validationErrors["order_tax"] = getFormattedMessage('globally.tax-length.validate.label');
        } else {
            isValid = true;
        }

        setErrors(validationErrors);
        return isValid;
    };


    const onSubmit = (e) => {
        e.preventDefault();
        const valid = handleValidation();
        if (valid) {
            setShow(false);
            dispatch(editProduct(product.id, prepareFormData(product, formInput), navigate));
        }
    };

    const prepareFormData = (commonData, formInput) => {
        const formData = new FormData();

        formData.append('name', commonData.name);
        formData.append('product_code', commonData.product_code);
        formData.append('product_category_id', commonData.product_category_id);
        formData.append('brand_id', commonData.brand_id);
        formData.append('barcode_symbol', commonData.barcode_symbol);
        formData.append('product_unit', commonData.product_unit);
        formData.append('sale_unit', commonData.sale_unit);
        formData.append('purchase_unit', commonData.purchase_unit);
        formData.append('quantity_limit', commonData.quantity_limit);
        formData.append('main_product_id', commonData.main_product_id);
        formData.append('notes', commonData.notes);

        formData.append('code', formInput.code);
        if (isVisible("product_price")) {
            formData.append('product_price', formInput.product_price);
        }
        if (showProductCost && isVisible("product_cost")) {
            formData.append('product_cost', formInput.product_cost);
        }
        if (isVisible("showroom_price")) {
            formData.append('showroom_price', formInput.showroom_price ?? "");
        }
        if (isVisible("wholesale_price")) {
            formData.append('wholesale_price', formInput.wholesale_price ?? "");
        }
        formData.append('order_tax', formInput.order_tax);
        formData.append('stock_alert', formInput.stock_alert);
        if (formInput.tax_type[0]) {
            formData.append('tax_type', formInput.tax_type[0].value ? formInput.tax_type[0].value : 1);
        } else {
            formData.append('tax_type', formInput.tax_type.value ? formInput.tax_type.value : 1);
        }

        return formData;
    };

    const defaultTaxType = productData
        ? productData.tax_type === "1"
            ? {
                value: 1,
                label: getFormattedMessage("tax-type.filter.exclusive.label"),
            }
            : {
                value: 2,
                label: getFormattedMessage("tax-type.filter.inclusive.label"),
            } || productData.tax_type === "2"
                ? {
                    value: 2,
                    label: getFormattedMessage("tax-type.filter.inclusive.label"),
                }
                : {
                    value: 1,
                    label: getFormattedMessage("tax-type.filter.exclusive.label"),
                }
        : {
            value: 1,
            label: getFormattedMessage("tax-type.filter.exclusive.label"),
        };

    const clearField = () => {
        setShow(false);
    }

    return <Modal show={show} size="xl"
        onHide={clearField}
        keyboard={true}
    >
        <Modal.Header closeButton>
            <Modal.Title>{getFormattedMessage("product.edit.title")}</Modal.Title>
        </Modal.Header>
        <Form>
            <Modal.Body>
                {product &&
                    <div className="mt-2">
                        <div>
                            <div className="row">
                                {showProductCost && isVisible("product_cost") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel(
                                            "product_cost",
                                            getFormattedMessage("product.input.product-cost.label")
                                        )}
                                        :{" "}
                                    </label>
                                    {isRequired("product_cost") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="product_cost"
                                            min={0}
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "product.input.product-cost.placeholder.label"
                                            )}
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onProductDataChange(e)
                                            }
                                            value={
                                                formInput.product_cost
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["product_cost"]
                                            ? errors["product_cost"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                {isVisible("product_price") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel(
                                            "product_price",
                                            getFormattedMessage("product.input.product-price.label")
                                        )}{" "}
                                        (MRP):{" "}
                                    </label>
                                    {isRequired("product_price") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="product_price"
                                            min={0}
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "product.input.product-price.placeholder.label"
                                            )}
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onProductDataChange(e)
                                            }
                                            value={
                                                formInput.product_price
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["product_price"]
                                            ? errors["product_price"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                {isVisible("showroom_price") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel("showroom_price", "Showroom Price")}:{" "}
                                    </label>
                                    {isRequired("showroom_price") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="showroom_price"
                                            min={0}
                                            className="form-control"
                                            placeholder="Enter Showroom Price"
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onProductDataChange(e)
                                            }
                                            value={
                                                formInput.showroom_price
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["showroom_price"]
                                            ? errors["showroom_price"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                {isVisible("wholesale_price") && (
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getLabel("wholesale_price", "Wholesale Price")}:{" "}
                                    </label>
                                    {isRequired("wholesale_price") && <span className="required" />}
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="wholesale_price"
                                            min={0}
                                            className="form-control"
                                            placeholder="Enter Wholesale Price"
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onProductDataChange(e)
                                            }
                                            value={
                                                formInput.wholesale_price
                                            }
                                        />
                                        <InputGroup.Text>
                                            {frontSetting.value &&
                                                frontSetting.value
                                                    .currency_symbol}
                                        </InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["wholesale_price"]
                                            ? errors["wholesale_price"]
                                            : null}
                                    </span>
                                </div>
                                )}
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getFormattedMessage("sku.barcode.title")}
                                        :{" "}
                                    </label>
                                    <span className="required" />
                                    <div className="input-group mb-3">
                                        <input
                                            type="text"
                                            name="code"
                                            className=" form-control"
                                            placeholder={placeholderText(
                                                "product.input.code.placeholder.label"
                                            )}
                                            onChange={(e) => onProductDataChange(e)}
                                            value={formInput.code}
                                        />
                                        <button
                                            className="input-group-text border rounded-end px-4"
                                            type="button"
                                            onClick={generateCode}
                                        >
                                            <FontAwesomeIcon icon={faWandMagicSparkles} />
                                        </button>
                                    </div>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["code"]
                                            ? errors["code"]
                                            : null}
                                    </span>
                                </div>
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getFormattedMessage(
                                            "dashboard.stockAlert.title"
                                        )}
                                        :{" "}
                                    </label>
                                    <input
                                        type="number"
                                        name="stock_alert"
                                        className="form-control"
                                        placeholder={placeholderText(
                                            "product.input.stock-alert.placeholder.label"
                                        )}
                                        onKeyPress={(event) =>
                                            decimalValidate(event)
                                        }
                                        onChange={(e) =>
                                            onProductDataChange(e)
                                        }
                                        value={
                                            formInput.stock_alert
                                        }
                                        min={0}
                                    />
                                </div>
                                <div className="col-md-3 mb-3">
                                    <label className="form-label">
                                        {getFormattedMessage(
                                            "globally.detail.order.tax"
                                        )}
                                        :{" "}
                                    </label>
                                    <InputGroup>
                                        <input
                                            type="text"
                                            name="order_tax"
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "product.input.order-tax.placeholder.label"
                                            )}
                                            onKeyPress={(event) =>
                                                decimalValidate(event)
                                            }
                                            onChange={(e) =>
                                                onProductDataChange(e)
                                            }
                                            min={0}
                                            pattern="[0-9]*"
                                            value={
                                                formInput.order_tax
                                            }
                                        />
                                        <InputGroup.Text>%</InputGroup.Text>
                                    </InputGroup>
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["order_tax"]
                                            ? errors["order_tax"]
                                            : null}
                                    </span>
                                </div>
                                <div className="col-md-3 mb-3">
                                    <ReactSelect
                                        title={getFormattedMessage(
                                            "product.input.tax-type.label"
                                        )}
                                        multiLanguageOption={
                                            taxTypeFilterOptions
                                        }
                                        onChange={(data) =>
                                            onTaxTypeChange(data)
                                        }
                                        errors={errors["tax_type"]}
                                        defaultValue={defaultTaxType}
                                        placeholder={placeholderText(
                                            "product.input.tax-type.placeholder.label"
                                        )}
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                }
            </Modal.Body>
            <Modal.Footer children='justify-content-start' className='pt-0'>
                <button type="button" className="btn btn-primary m-0"
                    onClick={(event) => onSubmit(event)}>
                    {placeholderText('globally.save-btn')}</button>
                <button type="button" className="btn btn-secondary my-0 ms-5 me-0" data-bs-dismiss="modal"
                    onClick={clearField}>{getFormattedMessage('globally.cancel-btn')}
                </button>
            </Modal.Footer>
        </Form>
    </Modal>;
}

export default EditSubProductModal;
