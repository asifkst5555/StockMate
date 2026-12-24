import React, { useState } from "react";
import { InputGroup, Form } from "react-bootstrap-v5";
import { connect, useDispatch } from "react-redux";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPencil, faTrash } from "@fortawesome/free-solid-svg-icons";
import ProductModal from "../../shared/components/purchase/ProductModal";
import ModelFooter from "../../shared/components/modelFooter";
import ReactSelect from "../../shared/select/reactSelect";
import {
    amountBeforeTax,
    calculateCartTotalAmount,
    calculateSubTotal,
    discountAmountMultiply,
    subTotalCount,
    taxAmountMultiply,
} from "../../shared/calculation/calculation";
import {
    calculateMainAmounts,
    currencySymbolHandling,
    decimalValidate,
    getFormattedMessage,
    onFocusInput,
    placeholderText,
} from "../../shared/sharedMethod";
import { productUnitDropdown } from "../../store/action/productUnitAction";
import { addToast } from "../../store/action/toastAction";
import "./purchaseCatalog.css";

const OrderItemThumbnail = ({ src, alt }) => {
    const [errored, setErrored] = useState(false);

    if (!src || errored) {
        return (
            <div
                className="purchase-product-image__placeholder"
                aria-label={`${alt} placeholder`}
            >
                <svg
                    width="20"
                    height="20"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    aria-hidden="true"
                >
                    <rect x="3" y="3" width="18" height="18" rx="3" />
                    <circle cx="8.5" cy="8.5" r="1.5" />
                    <path d="M21 15l-5-5L5 21" />
                </svg>
            </div>
        );
    }

    return (
        <img
            src={src}
            alt={alt || "Item"}
            loading="lazy"
            onError={() => setErrored(true)}
        />
    );
};

const PurchaseOrderRow = ({
    singleProduct,
    updateProducts,
    setUpdateProducts,
    frontSetting,
    allConfigData,
    productUnits,
    productUnitDropdown,
    updateCost,
    updateDiscount,
    updateTax,
    updateSubTotal,
    updatePurchaseUnit,
    warehouseName,
}) => {
    const dispatch = useDispatch();
    const [isOpen, setIsOpen] = useState(false);
    const [modalId, setModalId] = useState(null);
    const [updateData, setUpdateData] = useState([]);

    const currencySymbol = frontSetting?.value?.currency_symbol || "";

    const withUpdatedQuantity = (item, newQuantity) => {
        const updated = { ...item, quantity: newQuantity };
        return {
            ...updated,
            sub_total: Number(subTotalCount(updated)),
        };
    };

    const handleIncrement = () => {
        setUpdateProducts((prev) =>
            prev.map((item) => {
                if (item.id !== singleProduct.id) {
                    return item;
                }
                const nextQty = Number(((Number(item.quantity) || 0) + 1).toFixed(2));
                return withUpdatedQuantity(item, nextQty);
            })
        );
    };

    const handleDecrement = () => {
        const currentQty = Number(singleProduct.quantity) || 0;
        if (currentQty > 1) {
            const nextQty = Math.max(1, Number((currentQty - 1).toFixed(2)));
            setUpdateProducts((prev) =>
                prev.map((item) =>
                    item.id === singleProduct.id
                        ? withUpdatedQuantity(item, nextQty)
                        : item
                )
            );
        }
    };

    const handleQtyChange = (e) => {
        const { value } = e.target;
        if (value.match(/\./g)) {
            const [, decimal] = value.split(".");
            if (decimal?.length > 2) return;
        }
        const parsed = Math.max(0, Number(value) || 0);
        setUpdateProducts((prev) =>
            prev.map((item) =>
                item.id === singleProduct.id
                    ? withUpdatedQuantity(item, parsed)
                    : item
            )
        );
    };

    const handleDelete = () => {
        setUpdateProducts(
            updateProducts.filter((item) => item.id !== singleProduct.id)
        );
        dispatch(
            addToast({ text: getFormattedMessage("item.deleted.success.message") })
        );
    };

    const handleOpenEditModal = (e) => {
        e?.preventDefault?.();
        e?.stopPropagation?.();
        setIsOpen((prev) => !prev);
        productUnitDropdown(singleProduct.product_unit);
        setModalId(singleProduct.id);
    };

    const matchedWarehouseStock = singleProduct?.in_warehouse_stock?.find(
        (item) => item.name === warehouseName
    );
    const resolvedStock = singleProduct.isEdit
        ? Array.isArray(singleProduct.stocks) && singleProduct.stocks.length >= 1
            ? singleProduct.stocks.reduce(
                  (acc, s) => acc + Number(s.quantity ?? 0),
                  0
              )
            : 0
        : singleProduct?.in_warehouse_stock
        ? matchedWarehouseStock
            ? matchedWarehouseStock.total_quantity
            : 0
        : Number(singleProduct.stock ?? 0);

    return (
        <div
            className="purchase-order-item"
            data-testid={`purchase-order-item-${singleProduct.product_id || singleProduct.id}`}
        >
            <div className="purchase-order-item__top">
                <div className="purchase-order-item__thumb">
                    <OrderItemThumbnail
                        src={singleProduct.image}
                        alt={singleProduct.name}
                    />
                </div>
                <div className="purchase-order-item__info">
                    <h6 className="purchase-order-item__name" title={singleProduct.name}>
                        {singleProduct.name}
                    </h6>
                    <div className="d-flex flex-wrap align-items-center gap-1">
                        <span className="badge bg-light-success">
                            {singleProduct.code}
                        </span>
                        <span className="purchase-stock-pill is-low">
                            Stock: {resolvedStock} {singleProduct.short_name || ""}
                        </span>
                        <button
                            type="button"
                            className="btn btn-sm p-1 text-primary border-0 bg-transparent"
                            onClick={handleOpenEditModal}
                            aria-label={`Edit details for ${singleProduct.name}`}
                            title="Edit cost, discount, tax, or unit"
                        >
                            <FontAwesomeIcon icon={faPencil} />
                        </button>
                    </div>
                </div>
                <button
                    type="button"
                    className="btn btn-sm p-1 text-danger border-0 bg-transparent"
                    onClick={handleDelete}
                    aria-label={`Remove ${singleProduct.name}`}
                    data-testid={`purchase-order-remove-${singleProduct.product_id || singleProduct.id}`}
                >
                    <FontAwesomeIcon icon={faTrash} />
                </button>
            </div>

            <div className="purchase-order-item__bottom">
                <div className="custom-qty">
                    <InputGroup className="flex-nowrap input-group-sm">
                        <InputGroup.Text
                            className="btn btn-primary btn-sm px-2 py-1"
                            style={{ cursor: "pointer" }}
                            onClick={handleDecrement}
                        >
                            -
                        </InputGroup.Text>
                        <Form.Control
                            aria-label={`Order quantity for ${singleProduct.name}`}
                            onKeyPress={(event) => decimalValidate(event)}
                            className="text-center px-1 py-1 rounded-0 hide-arrow"
                            style={{ width: "48px" }}
                            value={singleProduct.quantity}
                            type="number"
                            step={0.01}
                            min={0.0}
                            onChange={handleQtyChange}
                        />
                        <InputGroup.Text
                            className="btn btn-primary btn-sm px-2 py-1"
                            style={{ cursor: "pointer" }}
                            onClick={handleIncrement}
                        >
                            +
                        </InputGroup.Text>
                    </InputGroup>
                </div>

                <div className="purchase-order-item__figures">
                    <span>
                        Cost:{" "}
                        {currencySymbolHandling(
                            allConfigData,
                            currencySymbol,
                            amountBeforeTax(singleProduct)
                        )}
                    </span>
                    <span>
                        Disc:{" "}
                        {currencySymbolHandling(
                            allConfigData,
                            currencySymbol,
                            discountAmountMultiply(singleProduct)
                        )}
                    </span>
                    <span>
                        Tax:{" "}
                        {currencySymbolHandling(
                            allConfigData,
                            currencySymbol,
                            taxAmountMultiply(singleProduct)
                        )}
                    </span>
                    <strong className="text-dark">
                        {currencySymbolHandling(
                            allConfigData,
                            currencySymbol,
                            subTotalCount(singleProduct)
                        )}
                    </strong>
                </div>
            </div>

            {isOpen && (
                <ProductModal
                    handleClose={handleOpenEditModal}
                    setIsOpen={setIsOpen}
                    show={isOpen}
                    modalId={modalId}
                    isOpen={isOpen}
                    frontSetting={frontSetting}
                    product={singleProduct}
                    id={singleProduct.id}
                    productUnits={productUnits}
                    updatePurchaseUnit={updatePurchaseUnit}
                    updateProducts={updateProducts}
                    title={singleProduct.name}
                    onProductUpdateInCart={(item) => setUpdateData(item)}
                    updateSubTotal={updateSubTotal}
                    updateCost={updateCost}
                    updateDiscount={updateDiscount}
                    updateTax={updateTax}
                />
            )}
        </div>
    );
};

const PurchaseOrderPanel = ({
    purchaseValue,
    errors,
    updateProducts,
    setUpdateProducts,
    frontSetting,
    allConfigData,
    productUnits,
    productUnitDropdown,
    updateCost,
    updateDiscount,
    updateTax,
    updateSubTotal,
    updatePurchaseUnit,
    onChangeInput,
    onBlurInput,
    onNotesChangeInput,
    statusFilterOptions,
    statusDefaultValue,
    onStatusChange,
    paymentStatusFilterOptions,
    paymentStatusDefaultValue,
    onPaymentStatusChange,
    paymentMethods,
    onPaymentTypeChange,
    singlePurchase,
    onSubmit,
}) => {
    const currencySymbol = frontSetting?.value?.currency_symbol || "";
    const warehouseName = purchaseValue?.warehouse_id?.label || "";

    const itemsSubTotal = calculateSubTotal(updateProducts);
    const { discountAmount, taxCal } = calculateMainAmounts(
        updateProducts,
        purchaseValue
    );
    const grandTotal = calculateCartTotalAmount(updateProducts, purchaseValue);

    return (
        <div
            className="purchase-order-panel"
            data-testid="purchase-order-panel"
        >
            <div className="purchase-order-panel__header">
                <div className="d-flex align-items-center gap-2">
                    <h5 className="mb-0 fw-bold">Purchase Order</h5>
                    <span className="required" />
                </div>
                <span
                    className="badge bg-light text-dark border"
                    data-testid="purchase-order-items-count"
                >
                    {updateProducts.length}{" "}
                    {updateProducts.length === 1 ? "item" : "items"}
                </span>
            </div>

            <div className="purchase-order-panel__body">
                {updateProducts.length === 0 ? (
                    <div
                        className="text-center py-4 px-3 border rounded bg-light mb-3"
                        data-testid="purchase-order-empty"
                    >
                        <p className="fw-semibold text-muted mb-1">
                            {getFormattedMessage(
                                "sale.product.table.no-data.label"
                            ) || "No Data Available"}
                        </p>
                        <p className="small text-muted mb-0">
                            Select items from the Product Catalog on the left to
                            add them to this purchase order.
                        </p>
                    </div>
                ) : (
                    <div
                        className="purchase-order-items-list"
                        data-testid="purchase-order-items-list"
                    >
                        {updateProducts.map((singleProduct, index) => (
                            <PurchaseOrderRow
                                key={
                                    singleProduct.id
                                        ? `${singleProduct.id}_${index}`
                                        : index
                                }
                                singleProduct={singleProduct}
                                updateProducts={updateProducts}
                                setUpdateProducts={setUpdateProducts}
                                frontSetting={frontSetting}
                                allConfigData={allConfigData}
                                productUnits={productUnits}
                                productUnitDropdown={productUnitDropdown}
                                updateCost={updateCost}
                                updateDiscount={updateDiscount}
                                updateTax={updateTax}
                                updateSubTotal={updateSubTotal}
                                updatePurchaseUnit={updatePurchaseUnit}
                                warehouseName={warehouseName}
                            />
                        ))}
                    </div>
                )}

                {/* Financial Summary */}
                <div
                    className="purchase-summary-box"
                    data-testid="purchase-financial-summary"
                >
                    <div className="purchase-summary-row">
                        <span>Items Total</span>
                        <span>
                            {currencySymbolHandling(
                                allConfigData,
                                currencySymbol,
                                Number(itemsSubTotal || 0).toFixed(2)
                            )}
                        </span>
                    </div>
                    <div className="purchase-summary-row">
                        <span>
                            {getFormattedMessage("globally.detail.order.tax")}
                        </span>
                        <span>
                            {currencySymbolHandling(
                                allConfigData,
                                currencySymbol,
                                taxCal
                            )}{" "}
                            (
                            {parseFloat(
                                purchaseValue.tax_rate
                                    ? purchaseValue.tax_rate
                                    : 0
                            ).toFixed(2)}
                            %)
                        </span>
                    </div>
                    <div className="purchase-summary-row">
                        <span>
                            {getFormattedMessage("globally.detail.discount")}
                        </span>
                        <span>
                            {currencySymbolHandling(
                                allConfigData,
                                currencySymbol,
                                discountAmount.toFixed(2)
                            )}
                        </span>
                    </div>
                    <div className="purchase-summary-row">
                        <span>
                            {getFormattedMessage("globally.detail.shipping")}
                        </span>
                        <span>
                            {currencySymbolHandling(
                                allConfigData,
                                currencySymbol,
                                purchaseValue.shipping
                                    ? purchaseValue.shipping
                                    : 0
                            )}
                        </span>
                    </div>
                    <div className="purchase-summary-grand">
                        <span>
                            {getFormattedMessage("globally.detail.grand.total")}
                        </span>
                        <span data-testid="purchase-grand-total">
                            {currencySymbolHandling(
                                allConfigData,
                                currencySymbol,
                                grandTotal
                            )}
                        </span>
                    </div>
                </div>

                {/* Order Tax, Discount, Shipping, Status, Payment & Note */}
                <div className="row g-3">
                    <div className="col-sm-4">
                        <label className="form-label small fw-semibold">
                            {getFormattedMessage("globally.detail.order.tax")}:
                        </label>
                        <InputGroup size="sm">
                            <input
                                aria-label="Order Tax"
                                className="form-control"
                                onBlur={onBlurInput}
                                onFocus={onFocusInput}
                                value={purchaseValue.tax_rate}
                                type="text"
                                name="tax_rate"
                                onKeyPress={(event) => decimalValidate(event)}
                                onChange={onChangeInput}
                            />
                            <InputGroup.Text>%</InputGroup.Text>
                        </InputGroup>
                        {errors?.orderTax && (
                            <span className="text-danger d-block fs-small mt-1">
                                {errors.orderTax}
                            </span>
                        )}
                    </div>

                    <div className="col-sm-4">
                        <label className="form-label small fw-semibold">
                            {getFormattedMessage("globally.detail.discount")}:
                        </label>
                        <InputGroup size="sm">
                            <input
                                aria-label="Order Discount"
                                className="form-control"
                                onBlur={onBlurInput}
                                onFocus={onFocusInput}
                                value={purchaseValue.discount}
                                type="text"
                                name="discount"
                                onKeyPress={(event) => decimalValidate(event)}
                                onChange={onChangeInput}
                            />
                            <InputGroup.Text>{currencySymbol}</InputGroup.Text>
                        </InputGroup>
                        {errors?.discount && (
                            <span className="text-danger d-block fs-small mt-1">
                                {errors.discount}
                            </span>
                        )}
                    </div>

                    <div className="col-sm-4">
                        <label className="form-label small fw-semibold">
                            {getFormattedMessage("globally.detail.shipping")}:
                        </label>
                        <InputGroup size="sm">
                            <input
                                aria-label="Shipping Cost"
                                className="form-control"
                                onBlur={onBlurInput}
                                onFocus={onFocusInput}
                                value={purchaseValue.shipping}
                                type="text"
                                name="shipping"
                                onKeyPress={(event) => decimalValidate(event)}
                                onChange={onChangeInput}
                            />
                            <InputGroup.Text>{currencySymbol}</InputGroup.Text>
                        </InputGroup>
                        {errors?.shipping && (
                            <span className="text-danger d-block fs-small mt-1">
                                {errors.shipping}
                            </span>
                        )}
                    </div>

                    <div className="col-sm-6">
                        <ReactSelect
                            multiLanguageOption={statusFilterOptions}
                            onChange={onStatusChange}
                            name="status"
                            title={getFormattedMessage("globally.detail.status")}
                            value={purchaseValue.status_id}
                            errors={errors?.status_id}
                            defaultValue={statusDefaultValue?.[0]}
                            placeholder={getFormattedMessage(
                                "globally.detail.status"
                            )}
                        />
                    </div>

                    <div className="col-sm-6">
                        <ReactSelect
                            multiLanguageOption={paymentStatusFilterOptions}
                            onChange={onPaymentStatusChange}
                            name="payment_status"
                            title={getFormattedMessage(
                                "globally.detail.payment.status"
                            )}
                            value={purchaseValue.payment_status}
                            errors={errors?.payment_status}
                            defaultValue={paymentStatusDefaultValue?.[0]}
                            placeholder={placeholderText(
                                "sale.select.payment-status.placeholder"
                            )}
                        />
                    </div>

                    {purchaseValue?.payment_status?.value != 2 && (
                        <div className="col-sm-6">
                            <ReactSelect
                                title={getFormattedMessage(
                                    "select.payment-type.label"
                                )}
                                data={
                                    paymentMethods?.length > 0 &&
                                    paymentMethods.filter(
                                        (p) => p.attributes.status == 1
                                    )
                                }
                                name="payment_type"
                                value={purchaseValue.payment_type}
                                errors={errors?.payment_type}
                                placeholder={placeholderText(
                                    "sale.select.payment-type.placeholder"
                                )}
                                defaultValue={purchaseValue.payment_type}
                                onChange={onPaymentTypeChange}
                            />
                        </div>
                    )}

                    {purchaseValue?.payment_status?.value == 3 && (
                        <div className="col-sm-6">
                            <label className="form-label small fw-semibold">
                                {getFormattedMessage("amount.title")}:
                            </label>
                            <span className="required" />
                            <input
                                type="number"
                                name="partial_amount"
                                value={purchaseValue.partial_amount}
                                placeholder={placeholderText(
                                    "expense.input.amount.placeholder.label"
                                )}
                                className="form-control form-control-sm"
                                onChange={onChangeInput}
                            />
                            {errors?.partial_amount && (
                                <span className="text-danger d-block fs-small mt-1">
                                    {errors.partial_amount}
                                </span>
                            )}
                        </div>
                    )}

                    <div className="col-12">
                        <label className="form-label small fw-semibold">
                            {getFormattedMessage("globally.input.note.label")}:
                        </label>
                        <textarea
                            name="notes"
                            rows={2}
                            className="form-control form-control-sm"
                            placeholder={placeholderText(
                                "globally.input.note.placeholder.label"
                            )}
                            onChange={onNotesChangeInput}
                            value={purchaseValue.notes}
                        />
                        {errors?.notes && (
                            <span className="text-danger d-block fs-small mt-1">
                                {errors.notes}
                            </span>
                        )}
                    </div>
                </div>

                <ModelFooter
                    onEditRecord={singlePurchase}
                    onSubmit={onSubmit}
                    link="/user/purchases"
                />
            </div>
        </div>
    );
};

const mapStateToProps = (state) => ({
    productUnits: state.productUnits,
    frontSetting: state.frontSetting,
    allConfigData: state.allConfigData,
});

export default connect(mapStateToProps, { productUnitDropdown })(
    PurchaseOrderPanel
);
