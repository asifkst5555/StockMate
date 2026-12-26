import React from "react";
import { Table, Image } from "react-bootstrap-v5";
import { calculateProductCost } from "../../shared/SharedMethod";
import { formatPriceTypeLabel } from "../../shared/PosMultiPriceHelpers";
import "../../../assets/scss/frontend/pdf.scss";
import {
    currencySymbolHandling,
    getFormattedDate,
    getFormattedMessage,
} from "../../../shared/sharedMethod";
import moment from "moment";
import { paymentOptions, paymentStatusOptionsConstant, Tokens } from "../../../constants";
import {
    THERMAL_80MM_PRINT_CSS,
    computeReceiptDueAmount,
    getCashierDisplayName,
    getReceiptItemVariationName,
} from "../../../shared/thermalReceiptStyles";
import { resolveForcedSaleUnitShortName } from "../../../shared/hishnaPiecesUnitHelper";
class PrintData extends React.PureComponent {
    render() {
        const paymentPrint = this.props.updateProducts;
        const allConfigData = this.props.allConfigData;
        const settings = this.props.settings;
        const paymentType = this.props.paymentType;
        const paymentTypeOption = this.props.paymentTypeOption;
        const taxes = this.props.taxes;
        const cashierName = getCashierDisplayName(paymentPrint);
        const currency =
            paymentPrint.settings &&
            paymentPrint.settings.attributes &&
            paymentPrint.settings.attributes.currency_symbol;
        
        const updatedLanguage = localStorage.getItem(Tokens.UPDATED_LANGUAGE);
        return (
            <div
                className="print-data thermal-80mm"
                style={{
                    padding: "none !important",
                }}
            >
                 <style>{THERMAL_80MM_PRINT_CSS}</style>
                <div className="mt-2 mb-2 text-black text-center">
                    {paymentPrint.settings &&
                    parseInt(
                        paymentPrint.settings.attributes.show_logo_in_receipt
                    ) === 1 ? (
                        <img
                            src={
                                paymentPrint.frontSetting &&
                                paymentPrint.frontSetting.value.store_logo
                            }
                            alt=""
                            className="thermal-logo"
                        />
                    ) : (
                        ""
                    )}
                </div>
                <div className="text-black text-center thermal-store-title">
                    {paymentPrint.frontSetting &&
                        paymentPrint.frontSetting.value.store_name}
                </div>
                <div className="mb-2">
                    {taxes?.length > 0 && taxes
                        ?.filter((tax) => tax.attributes.status == 1)
                        ?.map((tax, index) => (
                            <div key={index} className="text-center fw-semibold ">
                                <p className="fs-6 text-body-tertiary mb-0">{tax.attributes.name}: <span className="fs-6">{tax.attributes.number}</span></p>
                            </div>
                        ))}
                </div>        
                <section className="product-border">
                    {paymentPrint?.reference_code ? (
                        <div style={{ marginBottom: "4px" }}>
                            <span className="fw-bold me-2">
                                {getFormattedMessage("pos-sale.detail.invoice.info")}:
                            </span>
                            <span>{paymentPrint.reference_code}</span>
                        </div>
                    ) : null}
                    <div
                        style={{
                            marginBottom: "4px",
                        }}
                    >
                        <span className="fw-bold me-2">
                            {getFormattedMessage(
                                "react-data-table.date.column.label"
                            )}
                            :
                        </span>
                        <span>
                            {getFormattedDate(
                                new Date(),
                                allConfigData && allConfigData
                            )}{" "}{moment().format("hh:mm A")}
                        </span>
                    </div>
                    {cashierName ? (
                        <div style={{ marginBottom: "4px" }}>
                            <span className="fw-bold me-2">Cashier:</span>
                            <span>{cashierName}</span>
                        </div>
                    ) : null}
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes.show_address
                        ) === 1 && (
                            <div
                                style={{
                                    marginBottom: "4px",
                                }}
                            >
                                <span className="fw-bold me-2">
                                    {getFormattedMessage(
                                        "globally.input.address.label"
                                    )}
                                    :
                                </span>
                                <span>
                                    {settings.attributes &&
                                        settings.attributes.store_address}
                                </span>
                            </div>
                        )}
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes.show_email
                        ) === 1 && (
                            <div
                                style={{
                                    marginBottom: "4px",
                                }}
                            >
                                <span className="fw-bold me-2">
                                    {getFormattedMessage(
                                        "globally.input.email.label"
                                    )}
                                    :
                                </span>
                                <span>
                                    {settings.attributes &&
                                        settings.attributes.store_email}
                                </span>
                            </div>
                        )}
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes.show_phone
                        ) === 1 && (
                            <div
                                style={{
                                    marginBottom: "4px",
                                }}
                            >
                                <span className="fw-bold me-2">
                                    {getFormattedMessage(
                                        "pos-sale.detail.Phone.info"
                                    )}
                                    :
                                </span>
                                <span>
                                    {settings.attributes &&
                                        settings.attributes.store_phone}
                                </span>
                            </div>
                        )}
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes.show_customer
                        ) === 1 && (
                            <div style={{}}>
                                <span className="fw-bold me-2">
                                    {getFormattedMessage(
                                        "customer.title"
                                    )}
                                    :
                                </span>
                                <span>
                                    {paymentPrint.customer_name &&
                                    paymentPrint.customer_name[0]
                                        ? paymentPrint.customer_name[0].label
                                        : paymentPrint.customer_name &&
                                          paymentPrint.customer_name.label}
                                </span>
                            </div>
                        )}
                </section>

                <section className="mt-3">
                    {paymentPrint.products &&
                        paymentPrint.products.map((productName, index) => {
                            const variationName = getReceiptItemVariationName(productName);
                            return (
                                <div key={index + 1}>
                                    <div className="p-0">
                                        {productName.name}{" "}
                                        {paymentPrint.settings &&
                                        parseInt(
                                            paymentPrint.settings.attributes
                                                .show_product_code
                                        ) === 1 ? (
                                            <span>({productName.code})</span>
                                        ) : (
                                            ""
                                        )}
                                        {formatPriceTypeLabel(productName.price_type) ? (
                                            <span> [{formatPriceTypeLabel(productName.price_type)}]</span>
                                        ) : null}
                                    </div>
                                    {variationName ? (
                                        <div className="text-muted small">
                                            {getFormattedMessage("variation.title")}: {variationName}
                                        </div>
                                    ) : null}
                                    {paymentPrint?.settings?.attributes?.show_tax === "1" && <div className="d-flex justify-content-between">
                                        <p className="m-0 ws-6">{getFormattedMessage("price.title")}: {currencySymbolHandling(allConfigData, currency, productName.product_price)}</p>
                                        <p className="m-0 ws-6">{getFormattedMessage("globally.detail.tax")}: {currencySymbolHandling(
                                            allConfigData,
                                            currency,
                                            productName.tax_amount
                                        )} ({productName.tax_value} %) </p>
                                    </div>}
                                    <div className="product-border">
                                        <div className="border-0 d-flex justify-content-between">
                                            <span dir="ltr" className="text-black">
                                                {updatedLanguage === "ar"
                                                    ? `${calculateProductCost(productName).toFixed(2)} X ${productName.quantity.toFixed(2)} ${resolveForcedSaleUnitShortName(productName.sale_unit_name)}`
                                                    : `${productName.quantity.toFixed(2)} ${resolveForcedSaleUnitShortName(productName.sale_unit_name)} X ${calculateProductCost(productName).toFixed(2)}`
                                                }
                                            </span>
                                            <span className="text-end">
                                                {currencySymbolHandling(
                                                    allConfigData,
                                                    currency,
                                                    productName.quantity *
                                                        calculateProductCost(
                                                            productName
                                                        )
                                                )}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                </section>

                <section className="mt-3 product-border">
                    <div className="d-flex">
                        <div
                            style={{
                                fontWeight: "500",
                                color: "#000000",
                            }}
                        >
                            {getFormattedMessage("pos-total-amount.title")}:
                        </div>
                        <div className="text-end ms-auto">
                            {currencySymbolHandling(
                                allConfigData,
                                currency,
                                paymentPrint.subTotal
                                    ? paymentPrint.subTotal
                                    : "0.00"
                            )}
                        </div>
                    </div>
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes
                                .show_tax
                        ) === 1 && (
                            <div className="d-flex">
                                <div
                                    style={{
                                        fontWeight: "500",
                                        color: "#000000",
                                    }}
                                >
                                    {getFormattedMessage(
                                        "globally.detail.order.tax"
                                    )}
                                    :{" "}
                                    {Number(paymentPrint.tax) > 0
                                        ? paymentPrint
                                            ? `(${Number(
                                                  paymentPrint.tax
                                              ).toFixed(2)}%)`
                                            : "(0.00%)"
                                        : null}
                                </div>
                                <div className="text-end ms-auto">
                                    {currencySymbolHandling(
                                        allConfigData,
                                        currency,
                                        paymentPrint.taxTotal
                                            ? paymentPrint.taxTotal
                                            : "0.00"
                                    )}
                                </div>
                            </div>
                        )}
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes
                                .show_tax_discount_shipping
                        ) === 1 && (
                            <div className="d-flex">
                                <div
                                    style={{
                                        fontWeight: "500",
                                        color: "#000000",
                                    }}
                                >
                                    {getFormattedMessage(
                                        "globally.detail.discount"
                                    )}
                                    :
                                </div>
                                <div className="text-end ms-auto">
                                    {currencySymbolHandling(
                                        allConfigData,
                                        currency,
                                        paymentPrint
                                            ? paymentPrint.discount
                                            : "0.00"
                                    )}
                                </div>
                            </div>
                        )}
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes
                                .show_tax_discount_shipping
                        ) === 1 &&
                        parseFloat(paymentPrint.shipping) !== 0.0 && (
                            <div className="d-flex">
                                <div
                                    style={{
                                        fontWeight: "500",
                                        color: "#000000",
                                    }}
                                >
                                    {getFormattedMessage(
                                        "globally.detail.shipping"
                                    )}
                                    :
                                </div>
                                <div className="text-end ms-auto">
                                    {currencySymbolHandling(
                                        allConfigData,
                                        currency,
                                        paymentPrint
                                            ? paymentPrint.shipping
                                            : "0.00"
                                    )}
                                </div>
                            </div>
                        )}
                    <div className="d-flex">
                        <div
                            style={{
                                fontWeight: "500",
                                color: "#000000",
                            }}
                        >
                            {getFormattedMessage("globally.detail.grand.total")}
                            :
                        </div>
                        <div className="text-end ms-auto">
                            {currencySymbolHandling(
                                allConfigData,
                                currency,
                                paymentPrint.grandTotal
                            )}
                        </div>
                    </div>
                    <div className="d-flex">
                        <div
                            style={{
                                fontWeight: "500",
                                color: "#000000",
                            }}
                        >
                            {getFormattedMessage("sale-paid.total.amount.title")}
                            :
                        </div>
                        <div className="text-end ms-auto">
                            {currencySymbolHandling(
                                allConfigData,
                                currency,
                                paymentPrint.paid_amount !== undefined && paymentPrint.paid_amount !== null
                                    ? paymentPrint.paid_amount
                                    : (paymentPrint?.payment_status?.value === paymentStatusOptionsConstant.UNPAID
                                        ? 0
                                        : parseFloat(paymentPrint.grandTotal || 0))
                            )}
                        </div>
                    </div>
                </section>

                {paymentPrint?.payment_status?.value === paymentStatusOptionsConstant.PAID
                    && (paymentPrint.paid_amount === undefined || paymentPrint.paid_amount >= parseFloat(paymentPrint.grandTotal))
                    ? <Table
                    style={{
                        padding: "none !important",
                        marginTop: "20px !important",
                    }}
                >
                    <thead>
                        <tr
                            style={{
                                padding: "none !important",
                            }}
                        >
                            <th
                                className="fw-bold"
                                style={{
                                    textAlign: "start",
                                    padding: "8px 15px",

                                    color: "#000000",
                                }}
                            >
                                {getFormattedMessage(
                                    "pos-sale.detail.paid-by.title"
                                )}
                            </th>
                                <th
                                    className="fw-bold"
                                    style={{
                                        textAlign: "center",
                                        padding: "8px 10px",
                                        color: "#000000",
                                    }}
                                >
                                    {getFormattedMessage(
                                        "amount.title"
                                    )}
                                </th>
                                {Number(paymentPrint.tendered_amount || paymentPrint.received_amount || 0) > 0 && (
                                    <th
                                        className="fw-bold"
                                        style={{
                                            textAlign: "center",
                                            padding: "8px 10px",
                                            color: "#000000",
                                        }}
                                    >
                                        Cash Received
                                    </th>
                                )}
                                <th
                                    className="fw-bold"
                                    style={{
                                        textAlign: "end",
                                        padding: "8px 15px",

                                        color: "#000000",
                                    }}
                                >
                                    {getFormattedMessage("pos.change-return.label")}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {Array.isArray(paymentPrint.payment_allocations) && paymentPrint.payment_allocations.length > 0 ? (
                                paymentPrint.payment_allocations.map((alloc, idx) => (
                                    <tr key={idx} style={{ padding: "none !important" }}>
                                        <td style={{ padding: "8px 15px", color: "#000000" }}>
                                            {alloc.payment_method_name}
                                        </td>
                                        <td style={{ textAlign: "center", padding: "8px 10px", color: "#000000" }}>
                                            {currencySymbolHandling(allConfigData, currency, alloc.amount_applied)}
                                        </td>
                                        {Number(paymentPrint.tendered_amount || paymentPrint.received_amount || 0) > 0 && (
                                            <td style={{ textAlign: "center", padding: "8px 10px", color: "#000000" }}>
                                                {currencySymbolHandling(allConfigData, currency, alloc.cash_tendered ?? alloc.amount_applied)}
                                            </td>
                                        )}
                                        <td style={{ textAlign: "end", padding: "8px 15px", color: "#000000" }}>
                                            {currencySymbolHandling(allConfigData, currency, alloc.change_returned || 0)}
                                        </td>
                                    </tr>
                                ))
                            ) : (
                                <tr style={{ padding: "none !important" }}>
                                    <td style={{ padding: "8px 15px", color: "#000000" }}>
                                        {paymentPrint.payment_method_summary || paymentType}
                                    </td>
                                    <td style={{ textAlign: "center", padding: "8px 10px", color: "#000000" }}>
                                        {currencySymbolHandling(
                                            allConfigData,
                                            currency,
                                            paymentPrint.paid_amount ?? paymentPrint.grandTotal
                                        )}
                                    </td>
                                    {Number(paymentPrint.tendered_amount || paymentPrint.received_amount || 0) > 0 && (
                                        <td style={{ textAlign: "center", padding: "8px 10px", color: "#000000" }}>
                                            {currencySymbolHandling(
                                                allConfigData,
                                                currency,
                                                paymentPrint.tendered_amount || paymentPrint.received_amount
                                            )}
                                        </td>
                                    )}
                                    <td style={{ textAlign: "end", padding: "8px 15px", color: "#000000" }}>
                                        {currencySymbolHandling(allConfigData, currency, paymentPrint.changeReturn)}
                                    </td>
                                </tr>
                            )}
                    </tbody>
                </Table> : ''}

                {(paymentPrint?.payment_status?.value == paymentStatusOptionsConstant.PARTIAL || paymentPrint?.payment_status?.value == paymentStatusOptionsConstant.PAID)
                    && paymentPrint.paid_amount > 0 
                    && paymentPrint.paid_amount < parseFloat(paymentPrint.grandTotal)
                    ? <Table
                    style={{
                        padding: "none !important",
                        marginTop: "20px !important",
                    }}
                >
                    <thead>
                        <tr
                            style={{
                                padding: "none !important",
                            }}
                        >
                            <th
                                className="fw-bold"
                                style={{
                                    textAlign: "start",
                                    padding: "8px 15px",

                                    color: "#000000",
                                }}
                            >
                                {getFormattedMessage(
                                    "pos-sale.detail.paid-by.title"
                                )}
                            </th>
                            <th
                                className="fw-bold"
                                style={{
                                    textAlign: "center",
                                    padding: "8px 15px",

                                    color: "#000000",
                                }}
                            >
                                {getFormattedMessage(
                                    "globally.detail.paid"
                                )}
                            </th>
                            <th
                                className="fw-bold"
                                style={{
                                    textAlign: "end",
                                    padding: "8px 15px",

                                    color: "#000000",
                                }}
                            >
                                {getFormattedMessage("globally.detail.due")}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            style={{
                                padding: "none !important",
                            }}
                        >
                            <td
                                style={{
                                    padding: "8px 15px",
                                    color: "#000000",
                                }}
                            >
                                {paymentPrint.payment_method_summary || paymentType}
                            </td>
                            <td
                                style={{
                                    textAlign: "center",
                                    padding: "8px 15px",
                                    color: "#000000",
                                }}
                            >
                                {currencySymbolHandling(
                                    allConfigData,
                                    currency,
                                    paymentPrint.paid_amount
                                )}
                            </td>
                            <td
                                style={{
                                    textAlign: "end",
                                    padding: "8px 15px",
                                    color: "#000000",
                                }}
                            >
                                {currencySymbolHandling(
                                    allConfigData,
                                    currency,
                                    computeReceiptDueAmount(paymentPrint.grandTotal, paymentPrint.paid_amount)
                                )}
                            </td>
                        </tr>
                    </tbody>
                </Table> : ''}

                {Array.isArray(paymentPrint?.tendered_denominations) && paymentPrint.tendered_denominations.length > 0 && (
                    <div style={{ marginTop: "8px", fontSize: "11px", borderTop: "1px dashed #999", paddingTop: "6px" }}>
                        <div className="fw-bold mb-1">Cash Denomination Breakdown</div>
                        {paymentPrint.tendered_denominations
                            .filter((d) => Number(d.quantity || 0) > 0)
                            .map((d, dIdx) => (
                                <div key={dIdx} className="d-flex justify-content-between">
                                    <span>{d.label || d.value} x {d.quantity}</span>
                                    <span>
                                        {currencySymbolHandling(
                                            allConfigData,
                                            currency,
                                            (Number(d.value || 0) * Number(d.quantity || 0)) || 0
                                        )}
                                    </span>
                                </div>
                            ))}
                    </div>
                )}

                {paymentPrint?.payment_status?.value == paymentStatusOptionsConstant.UNPAID ?
                    <div style={{
                        textAlign: "center",
                        padding: "20px 0",
                        marginBottom: "15px"
                    }}>
                        <h3 style={{
                            color: "#dc3545",
                            fontWeight: "bold",
                            marginBottom: "10px"
                        }}>
                            {getFormattedMessage("payment-status.filter.unpaid.label")}
                        </h3>
                        <div style={{
                            color: "#6c757d"
                        }}>
                            {getFormattedMessage("sale-Due.total.amount.title")}: {currencySymbolHandling(
                                allConfigData,
                                currency,
                                paymentPrint.grandTotal
                            )}
                        </div>
                    </div> : ''}

                {/*note section*/}
                {paymentPrint && paymentPrint.note ? (
                    <Table>
                        <tbody>
                            <tr
                                style={{
                                    border: "0",
                                }}
                            >
                                <td
                                    scope="row"
                                    style={{
                                        padding: "none !important",
                                        fontSize: "15px",
                                    }}
                                >
                                    <span
                                        style={{
                                            padding: "none !important",
                                            fontSize: "15px",
                                            verticalAlign: "top",
                                            display: "inline-block",
                                            color: "#000000",
                                        }}
                                    >
                                        {getFormattedMessage(
                                            "globally.input.note.label"
                                        )}{" "}
                                        :
                                    </span>
                                    <p
                                        style={{
                                            fontSize: "15px",
                                            verticalAlign: "top",
                                            display: "inline-block",
                                            padding: "none !important",
                                            color: "#000000",
                                        }}
                                    >
                                        {paymentPrint && paymentPrint.note}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </Table>
                ) : (
                    ""
                )}
                {paymentPrint.settings &&
                    parseInt(paymentPrint.settings.attributes.show_note) ===
                        1 && (
                        <h3
                            style={{
                                textAlign: "center",
                                color: "#000000",
                                padding: "none !important",
                            }}
                        >
                            {paymentPrint.settings &&
                            paymentPrint.settings.attributes.notes
                                ? paymentPrint.settings &&
                                  paymentPrint.settings.attributes.notes
                                : ""}
                        </h3>
                    )}
                <div className="text-center d-block">
                    {paymentPrint.settings &&
                        parseInt(
                            paymentPrint.settings.attributes
                                ?.show_barcode_in_receipt
                        ) === 1 && (
                            <Image
                                src={paymentPrint && paymentPrint.barcode_url}
                                alt={
                                    paymentPrint && paymentPrint.reference_code
                                }
                                height={25}
                                width={100}
                            />
                        )}
                    <span
                        className="d-block"
                        style={{
                            color: "#000000",
                            padding: "none !important",
                        }}
                    >
                        {paymentPrint && paymentPrint.reference_code}
                    </span>
                </div>
            </div>
        );
    }
}

export default PrintData;
