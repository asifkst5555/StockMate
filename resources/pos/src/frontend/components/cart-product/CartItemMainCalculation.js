import React, { useState } from "react";
import { Form, InputGroup, FormControl } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faChevronDown,
    faChevronUp,
    faSliders,
} from "@fortawesome/free-solid-svg-icons";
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

    const [isAdjustmentsOpen, setIsAdjustmentsOpen] = useState(false);

    const taxPlaceholder = placeholderText("globally.detail.tax");
    const shippingPlaceholder = placeholderText("globally.detail.shipping");
    const discountPlaceholder = placeholderText("globally.detail.discount");
    const fixedDiscountLabel = placeholderText("discount-type.filter.fixed.label");
    const percentageDiscountLabel = placeholderText(
        "discount-type.filter.percentage.label"
    );

    const currencySymbol = frontSetting?.value?.currency_symbol;
    const taxValue = Number(cartItemValue.tax || 0);
    const discountInputValue = Number(cartItemValue.discount_value || 0);
    const discountAmount = Number(cartItemValue.discount || 0);
    const shippingValue = Number(cartItemValue.shipping || 0);
    const isPercentageDiscount =
        cartItemValue.discount_type == discountType.PERCENTAGE;
    const hasActiveDiscount = discountInputValue > 0 || discountAmount > 0;
    const hasActiveAdjustments =
        taxValue > 0 || hasActiveDiscount || shippingValue > 0;

    return (
        <div className="calculation">
            <div className="pos-adjustments">
                <button
                    type="button"
                    className={`pos-adjustments__toggle ${
                        isAdjustmentsOpen ? "is-open" : ""
                    }`}
                    aria-expanded={isAdjustmentsOpen}
                    aria-controls="pos-adjustments-panel"
                    data-testid="pos-adjustments-toggle"
                    onClick={() => setIsAdjustmentsOpen((prev) => !prev)}
                >
                    <span className="pos-adjustments__title">
                        <FontAwesomeIcon
                            icon={faSliders}
                            className="pos-adjustments__icon"
                            aria-hidden="true"
                        />
                        <span>Adjustments</span>
                    </span>
                    <span className="pos-adjustments__meta">
                        {hasActiveAdjustments && (
                            <span
                                className="pos-adjustments__pills"
                                data-testid="pos-adjustments-active-pills"
                            >
                                {taxValue > 0 && (
                                    <span
                                        className="pos-adj-pill"
                                        data-testid="pos-adj-pill-tax"
                                    >
                                        Tax {taxValue}%
                                    </span>
                                )}
                                {hasActiveDiscount && (
                                    <span
                                        className="pos-adj-pill"
                                        data-testid="pos-adj-pill-discount"
                                    >
                                        Disc -
                                        {isPercentageDiscount
                                            ? `${discountInputValue}%`
                                            : currencySymbolHandling(
                                                  allConfigData,
                                                  currencySymbol,
                                                  discountAmount || discountInputValue
                                              )}
                                    </span>
                                )}
                                {shippingValue > 0 && (
                                    <span
                                        className="pos-adj-pill"
                                        data-testid="pos-adj-pill-shipping"
                                    >
                                        Ship +
                                        {currencySymbolHandling(
                                            allConfigData,
                                            currencySymbol,
                                            shippingValue
                                        )}
                                    </span>
                                )}
                            </span>
                        )}
                        <FontAwesomeIcon
                            icon={isAdjustmentsOpen ? faChevronUp : faChevronDown}
                            className="pos-adjustments__chevron"
                            aria-hidden="true"
                        />
                    </span>
                </button>

                {isAdjustmentsOpen && (
                    <div
                        id="pos-adjustments-panel"
                        className="pos-adjustments__body"
                        data-testid="pos-adjustments-panel"
                    >
                        <div className="pos-adjustments__grid">
                            <Form.Group className="calculation__filed-grp">
                                <Form.Label
                                    htmlFor="tax"
                                    className="pos-adjustments__label"
                                >
                                    {getFormattedMessage("globally.detail.tax")}
                                </Form.Label>
                                <InputGroup size="sm">
                                    <FormControl
                                        type="text"
                                        id="tax"
                                        name="tax"
                                        min="0"
                                        step=".01"
                                        placeholder={taxPlaceholder}
                                        onChange={(e) => onChangeTaxCart(e)}
                                        onKeyPress={(event) =>
                                            numValidate(event)
                                        }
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

                            <Form.Group className="calculation__filed-grp">
                                <Form.Label
                                    htmlFor="shipping"
                                    className="pos-adjustments__label"
                                >
                                    {getFormattedMessage(
                                        "globally.detail.shipping"
                                    )}
                                </Form.Label>
                                <InputGroup size="sm">
                                    <FormControl
                                        type="text"
                                        id="shipping"
                                        name="shipping"
                                        min="0"
                                        step=".01"
                                        placeholder={shippingPlaceholder}
                                        onChange={(e) => onChangeCart(e)}
                                        onKeyPress={(event) =>
                                            decimalValidate(event)
                                        }
                                        value={
                                            cartItemValue.shipping === 0
                                                ? ""
                                                : cartItemValue.shipping
                                        }
                                        className="rounded-1 pe-8"
                                    />
                                    <InputGroup.Text className="position-absolute top-0 bottom-0 end-0 bg-transparent border-0">
                                        {currencySymbol}
                                    </InputGroup.Text>
                                </InputGroup>
                            </Form.Group>
                        </div>

                        <Form.Group className="calculation__filed-grp pos-adjustments__discount">
                            <div className="pos-adjustments__discount-header">
                                <Form.Label className="pos-adjustments__label mb-0">
                                    {getFormattedMessage(
                                        "globally.detail.discount"
                                    )}
                                </Form.Label>
                                <div className="pos-adjustments__discount-radios">
                                    <Form.Check
                                        type="radio"
                                        id="fixed"
                                        name="discount_type"
                                        label={fixedDiscountLabel}
                                        onChange={(e) => onChangeCart(e)}
                                        value={discountType.FIXED}
                                        checked={
                                            cartItemValue.discount_type ==
                                            discountType.FIXED
                                        }
                                    />
                                    <Form.Check
                                        type="radio"
                                        id="percentage"
                                        name="discount_type"
                                        label={percentageDiscountLabel}
                                        onChange={(e) => onChangeCart(e)}
                                        value={discountType.PERCENTAGE}
                                        checked={
                                            cartItemValue.discount_type ==
                                            discountType.PERCENTAGE
                                        }
                                    />
                                </div>
                            </div>
                            <InputGroup size="sm">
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
                                    onKeyPress={(event) =>
                                        decimalValidate(event)
                                    }
                                    name="discount_value"
                                    min="0"
                                    step=".01"
                                    placeholder={discountPlaceholder}
                                />
                                <InputGroup.Text className="position-absolute top-0 bottom-0 end-0 bg-transparent border-0">
                                    {isPercentageDiscount ? "%" : currencySymbol}
                                </InputGroup.Text>
                            </InputGroup>
                        </Form.Group>
                    </div>
                )}
            </div>

            <div className="pos-cart-summary" data-testid="pos-cart-summary">
                <div className="pos-cart-summary__item pos-cart-summary__qty">
                    <span className="pos-cart-summary__label">
                        {getFormattedMessage("pos-total-qty.title")}
                    </span>
                    <span
                        className="pos-cart-summary__value"
                        data-testid="pos-summary-qty-value"
                    >
                        {totalQty ? totalQty : "0"}
                    </span>
                </div>

                <div className="pos-cart-summary__item pos-cart-summary__subtotal">
                    <span className="pos-cart-summary__label">
                        {getFormattedMessage("pos.subtotal.small.title")}
                    </span>
                    <span
                        className="pos-cart-summary__value"
                        data-testid="pos-summary-subtotal-value"
                    >
                        {currencySymbolHandling(
                            allConfigData,
                            currencySymbol,
                            subTotal ? subTotal : "0.00"
                        )}
                    </span>
                </div>

                <div className="pos-cart-summary__item pos-cart-summary__total">
                    <span className="pos-cart-summary__label">
                        {getFormattedMessage("pos-total.title")}
                    </span>
                    <span
                        className="pos-cart-summary__value"
                        data-testid="pos-summary-total-value"
                    >
                        {currencySymbolHandling(
                            allConfigData,
                            currencySymbol,
                            grandTotal ? grandTotal : "0.00"
                        )}
                    </span>
                </div>
            </div>
        </div>
    );
};

export default CartItemMainCalculation;
