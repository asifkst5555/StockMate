import React, { useEffect, useState } from "react";
import { Modal, Form, Table } from "react-bootstrap";
import {
    currencySymbolHandling,
    decimalValidate,
    getFormattedMessage,
    getFormattedOptions,
    numFloatValidate,
    placeholderText,
} from "../../../../shared/sharedMethod";
import ReactSelect from "../../../../shared/select/reactSelect";
import { useDispatch } from "react-redux";
import { addToast } from "../../../../store/action/toastAction";
import { salePaymentStatusOptions, toastType, paymentStatusOptionsConstant } from "../../../../constants";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faPlus, faTrash } from "@fortawesome/free-solid-svg-icons";
import { computeCashAndSplitAllocation, isCashPaymentDetail } from "../../../shared/cashPaymentAllocation";
import {
    getCashDrawerStatusLabel,
    parseCashDrawerSettings,
    toMinorUnits,
    fromMinorUnits,
} from "../../../shared/cashDrawerSettings";
import DenominationCounter from "../../../../components/cashDrawer/DenominationCounter";
import { useIntl } from "react-intl";

const CashPaymentModel = (props) => {
    const {
        handleCashPayment,
        cashPaymentValue,
        onPaymentStatusChange,
        cashPayment,
        onChangeInput,
        onCashPayment,
        grandTotal,
        totalQty,
        cartItemValue,
        taxTotal,
        settings,
        subTotal,
        errors,
        onPaymentTypeChange,
        paymentTypeDefaultValue,
        paymentTypeFilterOptions,
        allConfigData,
        onChangeReturnChange,
        handlePaymentDetailChange,
        handleAddPayment,
        handleRemovePayment,
        drawerSettings: propDrawerSettings,
        denominations = [],
        tenderedDenominations = {},
        onTenderedDenominationsChange,
    } = props;

    const drawerSettings = propDrawerSettings || parseCashDrawerSettings(settings?.attributes);
    const drawerEnabled = Boolean(drawerSettings.pos_cash_drawer_enabled);
    const [showDenomCounter, setShowDenomCounter] = useState(
        Boolean(drawerEnabled && drawerSettings.pos_cd_require_checkout_denominations)
    );
    const [denomCheckoutError, setDenomCheckoutError] = useState("");

    const [summation, setSummation] = useState(0);
    const dispatch = useDispatch();
    const intl = useIntl();

    useEffect(() => {
        if (cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.PAID || cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.PARTIAL) {
            // For multiple payment methods, calculate total from payment_details
            const totalPaid = cashPaymentValue.payment_details?.reduce((sum, payment) => {
                return sum + (parseFloat(payment.amount) || 0);
            }, 0) || 0;
            setSummation(totalPaid - grandTotal);
        } else {
            // For single payment method (backward compatibility)
            cashPaymentValue.received_amount !== undefined
                ? setSummation(cashPaymentValue.received_amount - grandTotal)
                : setSummation(summation);
        }
    }, [cashPaymentValue.received_amount, cashPaymentValue.payment_details, grandTotal, cashPaymentValue?.payment_status?.value]);

    useEffect(() => {
        onChangeReturnChange(summation);
    }, [summation]);

    const cashDetailIndex = React.useMemo(() => {
        if (!Array.isArray(cashPaymentValue?.payment_details)) return -1;
        return cashPaymentValue.payment_details.findIndex((row) => isCashPaymentDetail(row));
    }, [cashPaymentValue?.payment_details]);

    const hasCashPayment = cashDetailIndex !== -1;

    useEffect(() => {
        if (cashPayment) {
            setDenomCheckoutError("");
            setShowDenomCounter(
                Boolean(drawerEnabled && drawerSettings.pos_cd_require_checkout_denominations)
            );
        }
    }, [cashPayment, drawerEnabled, drawerSettings.pos_cd_require_checkout_denominations]);

    const nonCashMinor = React.useMemo(() => {
        if (!Array.isArray(cashPaymentValue?.payment_details)) return 0;
        return cashPaymentValue.payment_details.reduce((sum, row) => {
            if (isCashPaymentDetail(row)) return sum;
            return sum + toMinorUnits(row.amount);
        }, 0);
    }, [cashPaymentValue?.payment_details]);

    const cashDueAmount = React.useMemo(() => {
        const remainingMinor = Math.max(0, toMinorUnits(grandTotal) - nonCashMinor);
        return fromMinorUnits(remainingMinor);
    }, [grandTotal, nonCashMinor]);

    const quickTenderOptions = React.useMemo(() => {
        if (!hasCashPayment || cashDueAmount <= 0) return [];
        const exact = cashDueAmount;
        if (!drawerSettings.pos_cd_allow_over_tender_change) {
            return [{ label: "Exact", amount: exact }];
        }
        const candidates = new Set([exact]);
        [10, 50, 100, 500, 1000].forEach((step) => {
            const rounded = Math.ceil(exact / step) * step;
            if (rounded > exact) {
                candidates.add(fromMinorUnits(toMinorUnits(rounded)));
            }
        });
        return Array.from(candidates)
            .sort((a, b) => a - b)
            .slice(0, 4)
            .map((val, idx) => ({
                label: idx === 0 ? "Exact" : `${settings?.attributes?.currency_symbol || ""}${val}`,
                amount: val,
            }));
    }, [hasCashPayment, cashDueAmount, drawerSettings.pos_cd_allow_over_tender_change, settings?.attributes?.currency_symbol]);

    const validatePaymentDetails = () => {
        const paymentErrors = [];
        const allocation = computeCashAndSplitAllocation(cashPaymentValue.payment_details, grandTotal);
        setDenomCheckoutError("");

        cashPaymentValue.payment_details?.forEach((item, index) => {
            const entryError = {};
            const amount = parseFloat(item.amount);
            const allocatedRow = allocation.paymentDetailsPayload[index];
            const isNonCash = allocatedRow && allocatedRow.tendered_amount === allocatedRow.amount &&
                !String(item?.payment_type?.label || '').match(/^(cash|efectivo|contant|bargeld|got[oó]wka|наличные)$/i) &&
                item?.payment_type?.drawer_impact_type !== 'cash';

            if (!item.amount || isNaN(item.amount) || amount <= 0) {
                entryError.amount = intl.formatMessage({
                    id: 'globally.payment.amount.validate.label',
                    defaultMessage: 'Please enter a valid amount',
                });
            } else if (
                cashPaymentValue.payment_details?.length > 1 &&
                allocation.nonCashExceedsTotal &&
                isNonCash
            ) {
                entryError.amount = intl.formatMessage({
                    id: 'pos.payment.amount.exceeds.total.error',
                    defaultMessage: 'Payment amount cannot exceed the total amount',
                });
            } else if (
                !isNonCash &&
                allocatedRow &&
                allocatedRow.tendered_amount > 0 &&
                allocatedRow.amount === 0
            ) {
                entryError.amount = 'Cash payment row is unnecessary because the invoice total is already covered.';
            } else if (
                drawerEnabled &&
                !drawerSettings.pos_cd_allow_over_tender_change &&
                !isNonCash &&
                allocatedRow &&
                allocatedRow.change_amount > 0
            ) {
                entryError.amount = 'Cash over-tendering is disabled in store Cash Drawer settings.';
            }

            if (!item.payment_type || !item.payment_type.value) {
                entryError.payment_type = intl.formatMessage({
                    id: 'globally.payment.type.validate.label',
                    defaultMessage: 'Please select payment type',
                });
            }

            paymentErrors.push(entryError);
        });

        if (
            cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.PAID &&
            toMinorUnits(allocation.totalAppliedAmount) < toMinorUnits(grandTotal) &&
            paymentErrors.length > 0
        ) {
            paymentErrors[0] = {
                ...(paymentErrors[0] || {}),
                amount:
                    paymentErrors[0]?.amount ||
                    'Total applied payment amount is less than the grand total for a PAID sale.',
            };
        }

        if (
            drawerEnabled &&
            drawerSettings.pos_cd_denomination_tracking &&
            drawerSettings.pos_cd_require_checkout_denominations &&
            hasCashPayment
        ) {
            const totalQtyEntered = Object.values(tenderedDenominations || {}).reduce(
                (acc, q) => acc + (Number(q) || 0),
                0
            );
            if (totalQtyEntered <= 0) {
                const msg = 'Denomination breakdown is required for cash checkout by store Cash Drawer settings.';
                setDenomCheckoutError(msg);
                paymentErrors[cashDetailIndex] = {
                    ...(paymentErrors[cashDetailIndex] || {}),
                    amount: msg,
                };
            }
        }

        return paymentErrors;
    };

    const paymentStatusFilterOptions = getFormattedOptions(
        salePaymentStatusOptions
    );
    const paymentStatusDefaultValue = paymentStatusFilterOptions.map(
        (option) => {
            return {
                value: option.id,
                label: option.name,
            };
        }
    );

    const handleSave = (event, shouldPrint = false) => {
        if (props.isSubmitting) {
            return;
        }
        if (
            cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.PAID ||
            cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.PARTIAL
        ) {
            const paymentErrors = validatePaymentDetails();

            const hasErrors = paymentErrors?.some(error => Object.keys(error).length > 0);
            if (hasErrors) {
                paymentErrors.forEach((error, index) => {
                    const errorFields = Object.entries(error);
                    errorFields.forEach(([field, message]) => {
                        dispatch(
                            addToast({
                                text: `Payment ${index + 1} - ${message}`,
                                type: toastType.ERROR,
                            })
                        );
                    });
                });
                return;
            }
        }

        onCashPayment(event, shouldPrint);
    };

    return (
        <Modal
            show={cashPayment}
            onHide={handleCashPayment}
            size="xl"
            className="pos-modal"
        >
            <Modal.Header closeButton>
                <div className="d-flex align-items-center gap-2 flex-wrap">
                    <Modal.Title>
                        {getFormattedMessage("pos-make-Payment.title")}
                    </Modal.Title>
                    {drawerEnabled && (
                        <span
                            className="badge bg-light-primary text-primary"
                            data-testid="checkout-drawer-mode-badge"
                        >
                            {getCashDrawerStatusLabel(true, drawerSettings.pos_cash_drawer_mode)}
                        </span>
                    )}
                </div>
            </Modal.Header>
            <Modal.Body>
                <div className="row">
                    <div className="col-lg-8 col-12">
                        <div className="row">
                            {/* <Form.Group
                                className="mb-3 col-6"
                                controlId="formBasicReceived_amount"
                            >
                                <Form.Label>
                                    {getFormattedMessage(
                                        "pos-received-amount.title"
                                    )}
                                    :{" "}
                                </Form.Label>
                                <Form.Control
                                    type="text"
                                    min={0}
                                    onKeyPress={(event) =>
                                        numFloatValidate(event)
                                    }
                                    name="received_amount"
                                    autoComplete="off"
                                    className="form-control-solid"
                                    defaultValue={grandTotal}
                                    onChange={(e) => onChangeInput(e)}
                                />
                            </Form.Group>
                            <Form.Group className="mb-3 col-6">
                                <Form.Label>
                                    {getFormattedMessage(
                                        "paying-amount-title"
                                    )}
                                    :{" "}
                                </Form.Label>
                                <Form.Control
                                    type="text"
                                    name="paying_amount"
                                    autoComplete="off"
                                    readOnly={true}
                                    className="form-control-solid"
                                    value={grandTotal}
                                />
                            </Form.Group>
                            <Form.Group className="mb-3 col-6">
                                <Form.Label>
                                    {getFormattedMessage(
                                        "pos.change-return.label"
                                    )}{" "}
                                    :{" "}
                                </Form.Label>
                                <Form.Control
                                    type="number"
                                    autoComplete="off"
                                    readOnly={true}
                                    className="form-control-solid"
                                    defaultValue={0.0}
                                    value={Number(summation).toFixed(2)}
                                />
                            </Form.Group> */}
                            {(cashPaymentValue?.payment_status?.value == 1 ||
                                cashPaymentValue?.payment_status?.value ==
                                3) && (
                                    <div className="col-md-12">
                                        {/* <div className="row mb-2">
                                            <label className="form-label">
                                                {getFormattedMessage(
                                                    "select.payment-type.label"
                                                )}
                                                :
                                            </label>
                                        </div> */}
                                        {cashPaymentValue?.payment_details?.map(
                                            (item, index) => (
                                                <div
                                                    key={index}
                                                    className="row mb-3"
                                                >
                                                    <div className="col-md-5">
                                                        <label className="form-label">
                                                            {getFormattedMessage(
                                                                "amount.title"
                                                            )}
                                                            :
                                                        </label>
                                                        <input
                                                            type="text"
                                                            className="form-control"
                                                            name="amount"
                                                            value={item.amount}
                                                            placeholder={placeholderText(
                                                                "expense.input.amount.placeholder.label"
                                                            )}
                                                            onKeyPress={(event) => decimalValidate(event)}
                                                            onChange={(e) =>
                                                                handlePaymentDetailChange(
                                                                    index,
                                                                    "amount",
                                                                    e.target.value
                                                                )
                                                            }
                                                        />
                                                        {errors?.payment_details?.[
                                                            index
                                                        ]?.amount && (
                                                                <span className="text-danger">
                                                                    {
                                                                        errors
                                                                            .payment_details[
                                                                            index
                                                                        ].amount
                                                                    }
                                                                </span>
                                                            )}
                                                    </div>

                                                    <div className="col-md-5">
                                                        <ReactSelect
                                                            data={
                                                                paymentTypeFilterOptions
                                                            }
                                                            onChange={(value) =>
                                                                handlePaymentDetailChange(
                                                                    index,
                                                                    "payment_type",
                                                                    value
                                                                )
                                                            }
                                                            defaultValue={
                                                                item.payment_type
                                                            }
                                                            value={
                                                                item.payment_type
                                                            }
                                                            title={getFormattedMessage(
                                                                "select.payment-type.label"
                                                            )}
                                                            placeholder={placeholderText(
                                                                "sale.select.payment-type.placeholder"
                                                            )}
                                                        />
                                                        {errors?.payment_details?.[
                                                            index
                                                        ]?.payment_type && (
                                                                <span className="text-danger">
                                                                    {
                                                                        errors
                                                                            .payment_details[
                                                                            index
                                                                        ].payment_type
                                                                    }
                                                                </span>
                                                            )}
                                                    </div>

                                                    <div className="col-md-2">
                                                        <div className="d-flex gap-2 pt-5 mt-2">
                                                            {cashPaymentValue
                                                                .payment_details
                                                                .length > 1 && (
                                                                    <button
                                                                        type="button"
                                                                        className="btn btn-outline-danger py-2 px-3"
                                                                        onClick={() =>
                                                                            handleRemovePayment(
                                                                                index
                                                                            )
                                                                        }
                                                                    >
                                                                        <FontAwesomeIcon
                                                                            icon={faTrash}
                                                                        />
                                                                    </button>
                                                                )}
                                                            {index ===
                                                                cashPaymentValue
                                                                    .payment_details
                                                                    .length -
                                                                1 && (
                                                                    <button
                                                                        type="button"
                                                                        className="btn btn-outline-secondary py-2 px-3"
                                                                        onClick={
                                                                            handleAddPayment
                                                                        }
                                                                    >
                                                                        <FontAwesomeIcon
                                                                            icon={faPlus}
                                                                        />
                                                                    </button>
                                                                )}
                                                        </div>
                                                    </div>
                                                </div>
                                            )
                                        )}
                                        {drawerEnabled &&
                                            hasCashPayment &&
                                            quickTenderOptions.length > 0 && (
                                                <div className="mb-3 d-flex flex-wrap align-items-center gap-2" data-testid="checkout-quick-tender">
                                                    <span className="small text-muted fw-semibold me-1">
                                                        Quick Cash:
                                                    </span>
                                                    {quickTenderOptions.map((opt) => (
                                                        <button
                                                            key={opt.label}
                                                            type="button"
                                                            className="btn btn-sm btn-outline-secondary"
                                                            onClick={() => {
                                                                handlePaymentDetailChange(
                                                                    cashDetailIndex,
                                                                    "amount",
                                                                    String(opt.amount)
                                                                );
                                                            }}
                                                        >
                                                            {opt.label}
                                                        </button>
                                                    ))}
                                                    {drawerSettings.pos_cd_denomination_tracking &&
                                                        denominations.length > 0 &&
                                                        !drawerSettings.pos_cd_require_checkout_denominations && (
                                                            <button
                                                                type="button"
                                                                className="btn btn-sm btn-outline-primary ms-auto"
                                                                onClick={() =>
                                                                    setShowDenomCounter((v) => !v)
                                                                }
                                                            >
                                                                {showDenomCounter
                                                                    ? "Hide Denomination Counter"
                                                                    : "Count by Denomination"}
                                                            </button>
                                                        )}
                                                </div>
                                            )}
                                        {drawerEnabled &&
                                            hasCashPayment &&
                                            drawerSettings.pos_cd_denomination_tracking &&
                                            denominations.length > 0 &&
                                            showDenomCounter && (
                                                <div className="mb-3">
                                                    <DenominationCounter
                                                        title={
                                                            drawerSettings.pos_cd_require_checkout_denominations
                                                                ? "Cash Tendered Denominations (Required)"
                                                                : "Cash Tendered Denominations (Optional)"
                                                        }
                                                        denominations={denominations}
                                                        quantities={tenderedDenominations}
                                                        currencySymbol={
                                                            settings?.attributes?.currency_symbol || ""
                                                        }
                                                        compact
                                                        onChange={(nextQtyMap, summary) => {
                                                            setDenomCheckoutError("");
                                                            if (typeof onTenderedDenominationsChange === "function") {
                                                                onTenderedDenominationsChange(nextQtyMap, summary);
                                                            }
                                                            if (cashDetailIndex !== -1) {
                                                                handlePaymentDetailChange(
                                                                    cashDetailIndex,
                                                                    "amount",
                                                                    String(summary.totalAmount)
                                                                );
                                                            }
                                                        }}
                                                    />
                                                    {denomCheckoutError && (
                                                        <div className="text-danger small mt-1">
                                                            {denomCheckoutError}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                    </div>
                                )}
                            <Form.Group
                                className="mb-3 col-12"
                                controlId="formBasicNotes"
                            >
                                <Form.Label>
                                    {getFormattedMessage(
                                        "globally.input.note.label"
                                    )}
                                    :{" "}
                                </Form.Label>
                                <Form.Control
                                    as="textarea"
                                    className="form-control-solid"
                                    name="notes"
                                    rows={3}
                                    onChange={(e) => onChangeInput(e)}
                                    placeholder={placeholderText(
                                        "globally.input.note.placeholder.label"
                                    )}
                                    value={cashPaymentValue.notes}
                                />
                                <span className="text-danger">
                                    {errors?.["notes"] ? errors["notes"] : null}
                                </span>
                            </Form.Group>
                            <Form.Group
                                className="mb-3 col-12"
                                controlId="formBasicPaymentStatus"
                            >
                                <ReactSelect
                                    multiLanguageOption={
                                        paymentStatusFilterOptions
                                    }
                                    onChange={onPaymentStatusChange}
                                    name="payment_status"
                                    title={getFormattedMessage(
                                        "globally.detail.payment.status"
                                    )}
                                    value={cashPaymentValue.payment_status}
                                    errors={errors?.["payment_status"]}
                                    defaultValue={paymentStatusDefaultValue[1]}
                                    placeholder={placeholderText(
                                        "sale.select.payment-status.placeholder"
                                    )}
                                />
                            </Form.Group>
                        </div>
                    </div>
                    <div className="col-lg-4 col-12">
                        <div className="card custom-cash-card">
                            <div className="card-body p-6">
                                <Table
                                    striped
                                    bordered
                                    hover
                                    className="mb-0 text-nowrap"
                                >
                                    <tbody>
                                        <tr>
                                            <td scope="row" className="ps-3">
                                                {getFormattedMessage(
                                                    "dashboard.recentSales.total-product.label"
                                                )}
                                            </td>
                                            <td className="px-3">
                                                <span className="btn btn-primary cursor-default rounded-md total-qty-text d-flex align-items-center justify-content-center p-2">
                                                    {totalQty}
                                                </span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td scope="row" className="ps-3">
                                                {getFormattedMessage(
                                                    "pos-total-amount.title"
                                                )}
                                            </td>
                                            <td className="px-3">
                                                {currencySymbolHandling(
                                                    allConfigData,
                                                    settings.attributes &&
                                                        settings.attributes
                                                            .currency_symbol,
                                                    subTotal ? subTotal : "0.00"
                                                )}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td scope="row" className="ps-3">
                                                {getFormattedMessage(
                                                    "globally.detail.order.tax"
                                                )}
                                            </td>
                                            <td className="px-3">
                                                {currencySymbolHandling(
                                                    allConfigData,
                                                    settings.attributes &&
                                                        settings.attributes
                                                            .currency_symbol,
                                                    taxTotal ? taxTotal : "0.00"
                                                )}{" "}
                                                (
                                                {cartItemValue.tax
                                                    ? parseFloat(
                                                          cartItemValue.tax
                                                      ).toFixed(2)
                                                    : "0.00"}{" "}
                                                %)
                                            </td>
                                        </tr>
                                        <tr>
                                            <td scope="row" className="ps-3">
                                                {getFormattedMessage(
                                                    "globally.detail.discount"
                                                )}
                                            </td>
                                            <td className="px-3">
                                                {currencySymbolHandling(
                                                    allConfigData,
                                                    settings.attributes &&
                                                        settings.attributes
                                                            .currency_symbol,
                                                    cartItemValue.discount
                                                        ? cartItemValue.discount
                                                        : "0.00"
                                                )}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td scope="row" className="ps-3">
                                                {getFormattedMessage(
                                                    "globally.detail.shipping"
                                                )}
                                            </td>
                                            <td className="px-3">
                                                {currencySymbolHandling(
                                                    allConfigData,
                                                    settings.attributes &&
                                                        settings.attributes
                                                            .currency_symbol,
                                                    cartItemValue.shipping
                                                        ? cartItemValue.shipping
                                                        : "0.00"
                                                )}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td scope="row" className="ps-3">
                                                {getFormattedMessage(
                                                    "globally.detail.grand.total"
                                                )}
                                            </td>
                                            <td className="px-3">
                                                {currencySymbolHandling(
                                                    allConfigData,
                                                    settings.attributes &&
                                                        settings.attributes
                                                            .currency_symbol,
                                                    grandTotal
                                                )}
                                            </td>
                                        </tr>
                                        {(cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.PAID || cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.PARTIAL) ? (
                                            <tr>
                                                <td scope="row" className="ps-3">
                                                    {getFormattedMessage(
                                                        "pos.change-return.label"
                                                    )}
                                                </td>
                                                <td className="px-3">
                                                    {currencySymbolHandling(
                                                        allConfigData,
                                                        settings.attributes &&
                                                        settings.attributes
                                                            .currency_symbol,
                                                        Number(summation).toFixed(2)
                                                    )}
                                                </td>
                                            </tr>
                                        ) : null}
                                        {(cashPaymentValue?.payment_status?.value == paymentStatusOptionsConstant.UNPAID) ? (
                                            <tr>
                                                <td scope="row" className="ps-3">
                                                    {getFormattedMessage(
                                                        "globally.detail.due"
                                                    )}
                                                </td>
                                                <td className="px-3">
                                                    {currencySymbolHandling(
                                                        allConfigData,
                                                        settings.attributes &&
                                                        settings.attributes
                                                            .currency_symbol,
                                                        grandTotal
                                                    )}
                                                </td>
                                            </tr>
                                        ) : null}
                                    </tbody>
                                </Table>
                            </div>
                        </div>
                    </div>
                </div>
            </Modal.Body>
            <Modal.Footer className="mt-0">
                <button
                    className="btn btn-primary"
                    type="button"
                    disabled={Boolean(props.isSubmitting)}
                    onClick={(e) => handleSave(e)}
                >
                    {getFormattedMessage("globally.submit-btn")}
                </button>
                <button
                    className="btn btn-primary"
                    type="button"
                    disabled={Boolean(props.isSubmitting)}
                    onClick={(e) => handleSave(e, true)}
                >
                    {getFormattedMessage("globally.submit-and-print-button")}
                </button>
                <button
                    type="button"
                    className="btn btn-secondary me-0"
                    disabled={Boolean(props.isSubmitting)}
                    onClick={handleCashPayment}
                >
                    {getFormattedMessage("globally.cancel-btn")}
                </button>
            </Modal.Footer>
        </Modal>
    );
};
export default CashPaymentModel;
