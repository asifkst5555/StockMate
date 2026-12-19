import React from "react";
import { Button } from "react-bootstrap-v5";
import { connect, useDispatch } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faXmark } from "@fortawesome/free-solid-svg-icons";
import {
    currencySymbolHandling,
    decimalValidate,
    getFormattedMessage,
} from "../../../shared/sharedMethod";
import { calculateProductCost } from "../../shared/SharedMethod";
import {
    applyPriceTypeToCartItem,
    formatPriceTypeLabel,
    getAvailablePriceOptions,
    PRICE_TYPES,
} from "../../shared/PosMultiPriceHelpers";
import { addToast } from "../../../store/action/toastAction";
import { toastType } from "../../../constants";

const ProductCartList = (props) => {
    const {
        singleProduct,
        index,
        onClickUpdateItemInCart,
        onDeleteCartItem,
        frontSetting,
        setUpdateProducts,
        posAllProducts,
        allConfigData,
    } = props;
    const dispatch = useDispatch();
    const totalQty = posAllProducts
        .filter((product) => product.id === singleProduct.id)
        .map((product) => product.attributes.stock.quantity);

    const currencySymbol = frontSetting.value && frontSetting.value.currency_symbol;
    const priceOptions = getAvailablePriceOptions(singleProduct);
    const activePriceType = singleProduct.price_type || PRICE_TYPES.MRP;
    const activePriceLabel = formatPriceTypeLabel(activePriceType) || "MRP";

    const handlePriceTypeChange = (e) => {
        const nextPriceType = e.target.value;
        const result = applyPriceTypeToCartItem(singleProduct, nextPriceType);
        if (!result.ok) {
            dispatch(
                addToast({
                    text: result.error,
                    type: toastType.ERROR,
                })
            );
            return;
        }

        setUpdateProducts((updateProducts) =>
            updateProducts.map((item) =>
                item.id === singleProduct.id ? result.item : item
            )
        );
    };

    const handleIncrement = () => {
        setUpdateProducts((updateProducts) =>
            updateProducts.map((item) => {
                if (item.id === singleProduct.id) {
                    if (item.quantity >= totalQty[0]) {
                        dispatch(
                            addToast({
                                text: getFormattedMessage(
                                    "pos.product-quantity-error.message"
                                ),
                                type: toastType.ERROR,
                            })
                        );
                        return item;
                    } else if (
                        singleProduct.quantity_limit &&
                        item.quantity >= singleProduct.quantity_limit
                    ) {
                        dispatch(
                            addToast({
                                text: getFormattedMessage(
                                    "sale.product-qty.limit.validate.message"
                                ),
                                type: toastType.ERROR,
                            })
                        );
                        return { ...item };
                    } else {
                        return { ...item, quantity: item.quantity++ + 1 };
                    }
                } else {
                    return item;
                }
            })
        );
    };

    const handleDecrement = () => {
        if (singleProduct.quantity - 1 > 0.0) {
            setUpdateProducts((updateProducts) =>
                updateProducts.map((item) =>
                    item.id === singleProduct.id
                        ? { ...item, quantity: item.quantity-- - 1 }
                        : item
                )
            );
        }
    };

    //qty onChange
    const handleChange = (e) => {
        e.preventDefault();
        const { value } = e.target;
        // check if value includes a decimal point
        if (value.match(/\./g)) {
            const [, decimal] = value.split(".");
            // restrict value to only 2 decimal places
            if (decimal?.length > 2) {
                // do nothing
                return;
            }
        }

        setUpdateProducts((updateProducts) =>
            updateProducts.map((item) => {
                if (item.id === singleProduct.id) {
                    if (totalQty[0] < Number(e.target.value)) {
                        dispatch(
                            addToast({
                                text: getFormattedMessage(
                                    "pos.product-quantity-error.message"
                                ),
                                type: toastType.ERROR,
                            })
                        );
                        return { ...item, quantity: totalQty[0] };
                    } else if (
                        singleProduct?.quantity_limit &&
                        Number(e.target.value) > singleProduct.quantity_limit
                    ) {
                        dispatch(
                            addToast({
                                text: getFormattedMessage(
                                    "sale.product-qty.limit.validate.message"
                                ),
                                type: toastType.ERROR,
                            })
                        );
                        return { ...item };
                    }  else {
                        return {
                            ...item,
                            quantity: Number(e.target.value),
                        };
                    }
                } else {
                    return item;
                }
            })
        );
    };

    const itemPrice = calculateProductCost(singleProduct);
    const itemSubtotal = itemPrice * singleProduct.quantity;
    const formattedPrice = currencySymbolHandling(
        allConfigData,
        frontSetting.value && frontSetting.value.currency_symbol,
        itemPrice
    );
    const formattedSubtotal = currencySymbolHandling(
        allConfigData,
        frontSetting.value && frontSetting.value.currency_symbol,
        itemSubtotal
    );

    return (
        <tr key={index} className="pos-cart-row align-middle">
            <td colSpan={4} className="pos-cart-row__cell">
                <div className="pos-cart-item" data-testid={`cart-item-${singleProduct.id}`}>
                    <div className="pos-cart-item__top">
                        <div className="pos-cart-item__info">
                            <h4
                                className="pos-cart-item__name product-name text-gray-900 text-capitalize"
                                title={singleProduct.name}
                            >
                                {singleProduct.name}
                            </h4>
                            <div className="pos-cart-item__badges product-sku">
                                <span className="badge pos-cart-badge-sku sku-badge">
                                    {singleProduct.code}
                                </span>
                                <span
                                    className="badge pos-cart-badge-price fs-small"
                                    data-testid={`cart-price-badge-${singleProduct.id}`}
                                >
                                    {activePriceLabel}
                                </span>
                                <span className="pos-cart-item__unit-price" title="Unit price">
                                    @ {formattedPrice}
                                </span>
                                <button
                                    type="button"
                                    className="pos-cart-item__edit-btn"
                                    title="Edit item discount / tax"
                                    aria-label={`Edit ${singleProduct.name}`}
                                    onClick={() => onClickUpdateItemInCart(singleProduct)}
                                >
                                    <i className="bi bi-pencil-fill" />
                                </button>
                            </div>
                        </div>
                        <button
                            type="button"
                            className="pos-cart-item__remove-btn remove-button"
                            data-testid={`cart-remove-btn-${singleProduct.id}`}
                            aria-label={`Remove ${singleProduct.name}`}
                            title="Remove product"
                            onClick={() => onDeleteCartItem(singleProduct.id)}
                        >
                            <FontAwesomeIcon icon={faXmark} className="pos-cart-item__remove-icon" aria-hidden="true" />
                        </button>
                    </div>

                    <div className="pos-cart-item__bottom">
                        <div className="pos-cart-item__price-select">
                            <select
                                aria-label={`Price type for ${singleProduct.name}`}
                                data-testid={`cart-price-select-${singleProduct.id}`}
                                className="form-select form-select-sm"
                                value={activePriceType}
                                onChange={handlePriceTypeChange}
                            >
                                {priceOptions.map((opt) => (
                                    <option
                                        key={opt.type}
                                        value={opt.type}
                                        disabled={!opt.available}
                                    >
                                        {opt.available
                                            ? `${opt.label}: ${currencySymbolHandling(allConfigData, currencySymbol, opt.price)}`
                                            : `${opt.label}: Unavailable`}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="pos-cart-item__qty counter d-flex align-items-center pos-custom-qty">
                            <Button
                                type="button"
                                variant="primary"
                                aria-label={`Decrease quantity of ${singleProduct.name}`}
                                onClick={() => handleDecrement()}
                                className="counter__down d-flex align-items-center justify-content-center"
                            >
                                -
                            </Button>
                            <input
                                type="number"
                                aria-label={`Quantity of ${singleProduct.name}`}
                                value={singleProduct.quantity}
                                className="hide-arrow"
                                onKeyPress={(event) => decimalValidate(event)}
                                onChange={(e) => handleChange(e)}
                            />
                            <Button
                                type="button"
                                variant="primary"
                                aria-label={`Increase quantity of ${singleProduct.name}`}
                                onClick={() => handleIncrement()}
                                className="counter__up d-flex align-items-center justify-content-center"
                            >
                                +
                            </Button>
                        </div>

                        <div className="pos-cart-item__totals">
                            <span className="pos-cart-item__subtotal" title="Line subtotal">
                                {formattedSubtotal}
                            </span>
                        </div>
                    </div>
                </div>
            </td>
        </tr>
    );
};

export default connect(null, null)(ProductCartList);
