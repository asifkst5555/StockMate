import React from "react";
import { Form, InputGroup, FormControl } from "react-bootstrap-v5";
import { Row } from "react-bootstrap";
import {
    currencySymbolHandling,
    decimalValidate,
    getFormattedMessage,
    numValidate,
    placeholderText,
} from "../../../shared/sharedMethod";
import { discountType } from "../../../constants";

const CartItemMainCalculation = (props) => {
    const {
        totalQty,
        subTotal,
        cartItemValue,
        onChangeCart,
        grandTotal,
        frontSetting,
        allConfigData,
        onChangeTaxCart,
    } = props;

    return (
        <div className="calculation mt-5">
            <Row className="total-price">
                <div className="col-6 mb-2">
                    <Form.Group className="calculation__filed-grp mb-2">
                        <InputGroup>
                            <FormControl
                                type="text"
                                id="tax"
                                name="tax"
                                min="0"
                                step=".01"
                                placeholder={placeholderText(
                                    "globally.detail.tax"
                                )}
                                onChange={(e) => onChangeTaxCart(e)}
                                onKeyPress={(event) => numValidate(event)}
                                value={
                                    cartItemValue.tax === 0
                                        ? ""
                                        : cartItemValue.tax
                                }
                                className="rounded-1 pe-8"
                            />
                            <InputGroup.Text className="position-absolute top-0 bottom-0 end-0 bg-transparent border-0">
                                %
                            </InputGroup.Text>
                        </InputGroup>
                    </Form.Group>
                    <Form.Group className="calculation__filed-grp mb-2" controlId="discountType">
                        <div className="d-flex flex-lg-nowrap flex-wrap gap-3">
                            <Form.Label className="mb-0">{getFormattedMessage("globally.detail.discount")}</Form.Label>
                            <Form.Group className="d-flex flex-wrap gap-2">
                                <Form.Check
                                    type="radio"
                                    id="fixed"
                                    name="discount_type"
                                    label={placeholderText(
                                        "discount-type.filter.fixed.label"
                                    )}
                                    onChange={(e) => onChangeCart(e)}
                                    value={discountType.FIXED}
                                    checked={
                                        cartItemValue.discount_type == discountType.FIXED
                                    }
                                />
                                <Form.Check
                                    type="radio"
                                    id="percentage"
                                    name="discount_type"
                                    label={placeholderText(
                                        "discount-type.filter.percentage.label"
                                    )}
                                    onChange={(e) => onChangeCart(e)}
                                    value={discountType.PERCENTAGE}
                                    className="me-md-2"
                                    checked={
                                        cartItemValue.discount_type == discountType.PERCENTAGE} />
                            </Form.Group>
                        </div>
                    </Form.Group>
                    <Form.Group className="calculation__filed-grp mb-2">
                        <InputGroup>
                            <FormControl
                                type="text"
                                id="discount"
                                className="rounded-1 pe-8"
                                onChange={(e) => onChangeCart(e)}
                                value={
                                    cartItemValue.discount_value === 0
                                        ? ""
                                        : cartItemValue.discount_value
                                }
                                onKeyPress={(event) => decimalValidate(event)}
                                name="discount_value"
                                min="0"
                                step=".01"
                                placeholder={placeholderText(
                                    "globally.detail.discount"
                                )}
                            />
                            <InputGroup.Text className="position-absolute top-0 bottom-0 end-0 bg-transparent border-0">
                                {cartItemValue.discount_type == discountType.PERCENTAGE ? '%' : frontSetting.value &&
                                    frontSetting.value.currency_symbol}
                            </InputGroup.Text>
                        </InputGroup>
                    </Form.Group>
                    <Form.Group className="calculation__filed-grp mb-2">
                        <InputGroup>
                            <FormControl
                                type="text"
                                id="shipping"
                                name="shipping"
                                min="0"
                                step=".01"
                                placeholder={placeholderText(
                                    "globally.detail.shipping"
                                )}
                                onChange={(e) => onChangeCart(e)}
                                onKeyPress={(event) => decimalValidate(event)}
                                value={
                                    cartItemValue.shipping === 0
                                        ? ""
                                        : cartItemValue.shipping
                                }
                                className="rounded-1 pe-8"
                            />
                            <InputGroup.Text className="position-absolute top-0 bottom-0 end-0 bg-transparent border-0">
                                {frontSetting.value &&
                                    frontSetting.value.currency_symbol}
                            </InputGroup.Text>
                        </InputGroup>
                    </Form.Group>
                </div>
                <div className="col-6 d-flex flex-column justify-content-end text-end align-items-end mb-2 pos-cart-summary">
                    <h4 className="fs-6 mb-2 custom-big-content pos-cart-summary__qty">
                        {getFormattedMessage("pos-total-qty.title")} :{" "}
                        {totalQty ? totalQty : "0"}
                    </h4>
                    <h4 className="fs-5 mb-2 pos-cart-summary__subtotal">
                        {getFormattedMessage("pos.subtotal.small.title")} :{" "}
                        {currencySymbolHandling(
                            allConfigData,
                            frontSetting.value &&
                            frontSetting.value.currency_symbol,
                            subTotal ? subTotal : "0.00"
                        )}
                    </h4>
                    <h2 className="mb-1 pos-cart-summary__total">
                        {getFormattedMessage("pos-total.title")} :{" "}
                        {currencySymbolHandling(
                            allConfigData,
                            frontSetting.value &&
                            frontSetting.value.currency_symbol,
                            grandTotal ? grandTotal : "0.00"
                        )}
                    </h2>
                </div>
            </Row>
        </div>
    );
};
export default CartItemMainCalculation;
