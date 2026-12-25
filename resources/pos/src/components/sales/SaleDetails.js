import React, { useEffect, useMemo, useState } from "react";
import Form from "react-bootstrap/Form";
import { connect } from "react-redux";
import { Col, Row, Table } from "react-bootstrap-v5";
import { useParams } from "react-router-dom";
import MasterLayout from "../MasterLayout";
import HeaderTitle from "../header/HeaderTitle";
import TabTitle from "../../shared/tab-title/TabTitle";
import {
    currencySymbolHandling,
    getFormattedMessage,
    placeholderText,
} from "../../shared/sharedMethod";
import { saleDetailsAction } from "../../store/action/saleDetailsAction";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faEnvelope,
    faLocationDot,
    faMobileAlt,
    faUser,
} from "@fortawesome/free-solid-svg-icons";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import DocumentActionMenu from "../../shared/documents/DocumentActionMenu";

const SaleDetails = (props) => {
    const {
        saleDetailsAction,
        saleDetails,
        frontSetting,
        allConfigData,
    } = props;
    const { id } = useParams();
    const [showDenominations, setShowDenominations] = useState(false);

    useEffect(() => {
        saleDetailsAction(id);
    }, [id]);

    const currencySymbol =
        (frontSetting?.value && frontSetting.value.currency_symbol) || "৳";

    const allocations = useMemo(() => {
        if (Array.isArray(saleDetails?.payment_allocations) && saleDetails.payment_allocations.length > 0) {
            return saleDetails.payment_allocations;
        }
        if (Array.isArray(saleDetails?.payments) && saleDetails.payments.length > 0) {
            return saleDetails.payments.map((p) => {
                const isCash = Number(p.payment_type) === 1 || String(p.payment_method?.drawer_impact_type || "").toLowerCase() === "cash";
                const applied = Number(p.amount) || 0;
                const tendered = isCash ? Number(p.tendered_amount ?? p.received_amount ?? p.amount ?? 0) : null;
                const change = isCash ? Number(p.change_amount ?? Math.max(0, (tendered || 0) - applied)) : 0;
                return {
                    id: p.id,
                    reference: p.reference,
                    payment_date: p.payment_date,
                    payment_type: p.payment_type,
                    payment_method_name: p.payment_method?.name || (isCash ? "Cash" : "Other"),
                    is_cash: isCash,
                    amount_applied: applied,
                    cash_tendered: tendered,
                    change_returned: change,
                    entry_type: p.entry_type || "payment",
                    lifecycle_state: p.lifecycle_state || "posted",
                    payment_status_label: p.lifecycle_state === "reversed"
                        ? "Reversed"
                        : Number(saleDetails?.payment_status) === 1
                            ? "Paid"
                            : Number(saleDetails?.payment_status) === 3
                                ? "Partial"
                                : "Unpaid",
                    cashier_name: saleDetails?.cashier?.name || null,
                    terminal_name: p.terminal_name || saleDetails?.register?.terminal_name || null,
                    shift_reference: p.shift_reference || saleDetails?.register?.shift_reference || null,
                    denominations: null,
                };
            });
        }
        return [];
    }, [saleDetails]);

    const paymentSummary = useMemo(() => {
        if (saleDetails?.payment_summary) {
            return saleDetails.payment_summary;
        }
        const appliedTotal = Number(saleDetails?.paid_amount) || 0;
        const cashTendered = allocations.reduce(
            (sum, row) => (row.is_cash ? sum + (Number(row.cash_tendered) || 0) : sum),
            0
        );
        const changeReturned = allocations.reduce(
            (sum, row) => (row.is_cash ? sum + (Number(row.change_returned) || 0) : sum),
            0
        );
        const grandTotal = Number(saleDetails?.grand_total) || 0;
        return {
            grand_total: grandTotal,
            applied_total: appliedTotal,
            cash_tendered_total: cashTendered,
            change_returned_total: changeReturned,
            due_amount: Math.max(0, grandTotal - appliedTotal),
        };
    }, [saleDetails, allocations]);

    const cashDenominationCounts = useMemo(() => {
        if (Array.isArray(saleDetails?.cash_counts) && saleDetails.cash_counts.length > 0) {
            return saleDetails.cash_counts;
        }
        return allocations
            .filter((row) => row.is_cash && row.denominations)
            .map((row) => row.denominations);
    }, [saleDetails, allocations]);

    const hasCashPayment = allocations.some((row) => row.is_cash);

    return (
        <MasterLayout>
            <TopProgressBar />
            <HeaderTitle
                title={getFormattedMessage("sale.details.title")}
                to="/user/sales"
            />
            <TabTitle title={placeholderText("sale.details.title")} />
            <div className="card">
                <div className="card-body">
                    <Form>
                        <div className="row">
                            <div className="col-12 d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                                <h4 className="font-weight-bold mb-0">
                                    {getFormattedMessage("sale.details.title")}{" "}
                                    :{" "}
                                    {saleDetails && saleDetails.reference_code}
                                </h4>
                                <DocumentActionMenu
                                    documentType="sale"
                                    documentId={Number(id)}
                                    currencySymbol={frontSetting?.value?.currency_symbol || "৳"}
                                    includeDenominations={showDenominations}
                                    documentData={{
                                        title: "SALES INVOICE",
                                        reference: saleDetails?.reference_code || "",
                                        date: saleDetails?.date || "",
                                        store: {
                                            name: frontSetting?.value?.company_name || frontSetting?.value?.store_name || "",
                                            address: frontSetting?.value?.address || "",
                                            phone: frontSetting?.value?.phone || "",
                                            email: frontSetting?.value?.email || "",
                                        },
                                        party: saleDetails?.customer
                                            ? {
                                                  label: "Customer",
                                                  name: saleDetails.customer.name,
                                                  phone: saleDetails.customer.phone,
                                                  email: saleDetails.customer.email,
                                                  address: saleDetails.customer.address,
                                              }
                                            : null,
                                        items: (saleDetails?.sale_items || []).map((item) => ({
                                            id: item.id,
                                            name: item.product?.name || "Item",
                                            sku: item.product?.code || "",
                                            quantity: item.quantity,
                                            unit_price: item.product_price,
                                            discount: item.discount_amount || 0,
                                            tax: item.tax_amount || 0,
                                            subtotal: item.sub_total,
                                        })),
                                        summary: {
                                            discount: saleDetails?.discount || 0,
                                            tax: saleDetails?.tax_amount || 0,
                                            shipping: saleDetails?.shipping || 0,
                                            grandTotal: saleDetails?.grand_total || 0,
                                        },
                                        payment: {
                                            paid: paymentSummary.applied_total ?? saleDetails?.paid_amount ?? 0,
                                            applied: paymentSummary.applied_total ?? saleDetails?.paid_amount ?? 0,
                                            tendered: paymentSummary.cash_tendered_total || 0,
                                            change: paymentSummary.change_returned_total || 0,
                                            due: paymentSummary.due_amount ?? Math.max(
                                                0,
                                                (Number(saleDetails?.grand_total) || 0) -
                                                    (Number(saleDetails?.paid_amount) || 0)
                                            ),
                                            method_summary: allocations
                                                .map((a) => a.payment_method_name)
                                                .filter(Boolean)
                                                .filter((v, idx, arr) => arr.indexOf(v) === idx)
                                                .join(", "),
                                            allocations: allocations.map((a) => ({
                                                method: a.payment_method_name,
                                                is_cash: a.is_cash,
                                                applied: a.amount_applied,
                                                tendered: a.cash_tendered,
                                                change: a.change_returned,
                                            })),
                                            denominations: cashDenominationCounts,
                                        },
                                        cashier: saleDetails?.cashier?.name || null,
                                        register: saleDetails?.register?.terminal_name || null,
                                        notes: saleDetails?.note || "",
                                    }}
                                />
                            </div>
                        </div>
                        <Row className="custom-line-height">
                            <Col md={4}>
                                <h5 className="text-gray-600 bg-light p-4 mb-0 text-uppercase">
                                    {getFormattedMessage(
                                        "sale.detail.customer.info"
                                    )}
                                </h5>
                                <div className="p-4">
                                    <div className="d-flex align-items-center pb-1">
                                        <FontAwesomeIcon
                                            icon={faUser}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.customer &&
                                            saleDetails.customer.name}
                                    </div>
                                    <div className="d-flex align-items-center pb-1">
                                        <FontAwesomeIcon
                                            icon={faEnvelope}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.customer &&
                                            saleDetails.customer.email}
                                    </div>
                                    <div className="d-flex align-items-center pb-1">
                                        <FontAwesomeIcon
                                            icon={faMobileAlt}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.customer &&
                                            saleDetails.customer.phone}
                                    </div>
                                    <div className="d-flex align-items-center">
                                        <FontAwesomeIcon
                                            icon={faLocationDot}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.customer &&
                                            saleDetails.customer.address}
                                    </div>
                                </div>
                            </Col>
                            <Col md={4}>
                                <h5 className="text-gray-600 bg-light p-4 mb-0 text-uppercase">
                                    {getFormattedMessage(
                                        "globally.detail.company.info"
                                    )}
                                </h5>
                                <div className="p-4">
                                    <div className="d-flex align-items-center pb-1">
                                        <FontAwesomeIcon
                                            icon={faUser}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.company_info &&
                                            saleDetails.company_info.store_name ? saleDetails.company_info.store_name : 'N/A'}
                                    </div>
                                    <div className="d-flex align-items-center pb-1">
                                        <FontAwesomeIcon
                                            icon={faEnvelope}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.company_info &&
                                            saleDetails.company_info.store_email ? saleDetails.company_info.store_email : 'N/A'}
                                    </div>
                                    <div className="d-flex align-items-center pb-1">
                                        <FontAwesomeIcon
                                            icon={faMobileAlt}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.company_info &&
                                            saleDetails.company_info.store_phone ? saleDetails.company_info.store_phone : 'N/A'}
                                    </div>
                                    <div className="d-flex align-items-center">
                                        <FontAwesomeIcon
                                            icon={faLocationDot}
                                            className="text-primary me-2 fs-5"
                                        />
                                        {saleDetails.company_info &&
                                            saleDetails.company_info.store_address ? saleDetails.company_info.store_address : 'N/A'}
                                    </div>
                                </div>
                            </Col>
                            <Col md={4}>
                                <h5 className="text-gray-600 bg-light p-4 mb-0 text-uppercase">
                                    {getFormattedMessage(
                                        "sale.detail.invoice.info"
                                    )}
                                </h5>
                                <div className="p-4">
                                    <div className="pb-1">
                                        <span className="me-2">
                                            {getFormattedMessage(
                                                "globally.detail.reference"
                                            )}{" "}
                                            :
                                        </span>
                                        <span>
                                            {saleDetails &&
                                                saleDetails.reference_code}
                                        </span>
                                    </div>
                                    <div className="pb-1">
                                        <span className="me-2">
                                            {getFormattedMessage(
                                                "globally.detail.status"
                                            )}{" "}
                                            :
                                        </span>
                                        {(saleDetails &&
                                            saleDetails.status == 1 && (
                                                <span className="badge bg-light-success">
                                                    {getFormattedMessage(
                                                        "status.filter.received.label"
                                                    )}
                                                </span>
                                            )) ||
                                            (saleDetails.status == 2 && (
                                                <span className="badge bg-light-primary">
                                                    {getFormattedMessage(
                                                        "status.filter.pending.label"
                                                    )}
                                                </span>
                                            )) ||
                                            (saleDetails.status == 3 && (
                                                <span className="badge bg-light-warning">
                                                    {getFormattedMessage(
                                                        "status.filter.ordered.label"
                                                    )}
                                                </span>
                                            ))}
                                    </div>
                                    <div className="pb-1">
                                        <span className="me-2">
                                            {getFormattedMessage(
                                                "warehouse.title"
                                            )}{" "}
                                            :
                                        </span>
                                        <span>
                                            {saleDetails.warehouse &&
                                                saleDetails.warehouse.name}
                                        </span>
                                    </div>
                                    {saleDetails?.cashier?.name && (
                                        <div className="pb-1">
                                            <span className="me-2">Cashier :</span>
                                            <span>{saleDetails.cashier.name}</span>
                                        </div>
                                    )}
                                    {(saleDetails?.register?.terminal_name || saleDetails?.register?.shift_reference) && (
                                        <div className="pb-1">
                                            <span className="me-2">Register / Shift :</span>
                                            <span>
                                                {[
                                                    saleDetails?.register?.terminal_name,
                                                    saleDetails?.register?.shift_reference,
                                                ]
                                                    .filter(Boolean)
                                                    .join(" · ")}
                                            </span>
                                        </div>
                                    )}
                                    <div>
                                        <span className="me-2">
                                            {getFormattedMessage(
                                                "globally.detail.payment.status"
                                            )}{" "}
                                            :
                                        </span>
                                        {(saleDetails &&
                                            saleDetails.payment_status ==
                                                1 && (
                                                <span className="badge bg-light-success">
                                                    {getFormattedMessage(
                                                        "globally.detail.paid"
                                                    )}
                                                </span>
                                            )) ||
                                            (saleDetails.payment_status ==
                                                2 && (
                                                <span className="badge bg-light-warning">
                                                    {getFormattedMessage(
                                                        "payment-status.filter.unpaid.label"
                                                    )}
                                                </span>
                                            )) ||
                                            (saleDetails.payment_status ==
                                                3 && (
                                                <span className="badge bg-light-warning">
                                                    {getFormattedMessage(
                                                        "payment-status.filter.partial.label"
                                                    )}
                                                </span>
                                            ))}
                                    </div>
                                </div>
                            </Col>
                        </Row>
                        <div className="mt-5">
                            <h5 className="text-gray-600 bg-light p-4 mb-5 text-uppercase">
                                {getFormattedMessage(
                                    "globally.detail.order.summary"
                                )}
                            </h5>
                            <Table responsive>
                                <thead>
                                    <tr>
                                        <th className="ps-3">
                                            {getFormattedMessage(
                                                "product.title"
                                            )}
                                        </th>
                                        <th className="ps-3">
                                            {getFormattedMessage(
                                                "globally.detail.net-unit-price"
                                            )}
                                        </th>
                                        <th className="ps-3">
                                            {getFormattedMessage(
                                                "globally.detail.quantity"
                                            )}
                                        </th>
                                        <th className="ps-3">
                                            {getFormattedMessage(
                                                "globally.detail.unit-price"
                                            )}
                                        </th>
                                        <th className="ps-3">
                                            {getFormattedMessage(
                                                "globally.detail.discount"
                                            )}
                                        </th>
                                        <th className="ps-3">
                                            {getFormattedMessage(
                                                "globally.detail.tax"
                                            )}
                                        </th>
                                        <th colSpan={2}>
                                            {getFormattedMessage(
                                                "globally.detail.subtotal"
                                            )}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {saleDetails.sale_items &&
                                        saleDetails.sale_items.map(
                                            (details, index) => {
                                                return (
                                                    <tr
                                                        key={index}
                                                        className="align-middle"
                                                    >
                                                        <td className="ps-3">
                                                            <div>
                                                                {details.product &&
                                                                    details.product
                                                                        .name}{" "}
                                                                (
                                                                {details.product &&
                                                                    details.product
                                                                        .code}
                                                                )
                                                            </div>
                                                            {details.product?.variation_product?.variation_type?.name ? (
                                                                <div className="text-muted small">
                                                                    {getFormattedMessage("variation.title")}: {details.product.variation_product.variation_type.name}
                                                                </div>
                                                            ) : null}
                                                            {(details.product?.pack_size ?? details.product?.pack_size_value) && details.product?.pack_size_unit ? (
                                                                <div className="text-muted small">
                                                                    {Number(details.product.pack_size ?? details.product.pack_size_value)} {details.product.pack_size_unit}
                                                                </div>
                                                            ) : null}
                                                        </td>
                                                        <td>
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                    frontSetting
                                                                        .value
                                                                        .currency_symbol,
                                                                details.net_unit_price
                                                            )}
                                                        </td>
                                                        <td>
                                                            {details.quantity}
                                                        </td>
                                                        <td>
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                    frontSetting
                                                                        .value
                                                                        .currency_symbol,
                                                                details.product_price
                                                            )}
                                                        </td>
                                                        <td>
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                    frontSetting
                                                                        .value
                                                                        .currency_symbol,
                                                                details.discount_amount
                                                            )}
                                                        </td>
                                                        <td>
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                    frontSetting
                                                                        .value
                                                                        .currency_symbol,
                                                                details.tax_amount
                                                            )}
                                                        </td>
                                                        <td>
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                    frontSetting
                                                                        .value
                                                                        .currency_symbol,
                                                                details.sub_total
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            }
                                        )}
                                </tbody>
                            </Table>
                        </div>
                        <div className="row">
                            <div className="col-xxl-7 col-lg-6 col-md-6 col-12">
                                {allocations.length > 0 && (
                                        <div className="mt-5" data-testid="sale-payment-breakdown">
                                            <div className="d-flex flex-wrap justify-content-between align-items-center bg-light p-4 mb-3">
                                                <h5 className="text-gray-600 mb-0 text-uppercase">
                                                    {getFormattedMessage(
                                                        "globally.detail.payment.details"
                                                    )}
                                                </h5>
                                                {hasCashPayment && (
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-outline-primary mt-2 mt-sm-0"
                                                        data-testid="toggle-denomination-breakdown"
                                                        onClick={() => setShowDenominations((prev) => !prev)}
                                                    >
                                                        {showDenominations
                                                            ? "Hide Cash Denomination Breakdown"
                                                            : "Cash Denomination Breakdown"}
                                                    </button>
                                                )}
                                            </div>
                                            <Table responsive bordered hover size="sm">
                                                <thead>
                                                    <tr>
                                                        <th className="ps-3">
                                                            {getFormattedMessage(
                                                                "react-data-table.date.column.label"
                                                            )}
                                                        </th>
                                                        <th className="ps-3">
                                                            {getFormattedMessage(
                                                                "globally.detail.reference"
                                                            )}
                                                        </th>
                                                        <th className="ps-3">
                                                            {getFormattedMessage(
                                                                "select.payment-type.label"
                                                            )}
                                                        </th>
                                                        <th className="text-end">Applied</th>
                                                        <th className="text-end">Cash Tendered</th>
                                                        <th className="text-end">Change</th>
                                                        <th className="ps-3">Status</th>
                                                        <th className="ps-3">Cashier / Register</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {allocations.map((payment, index) => (
                                                        <tr key={payment.id || index} className="align-middle">
                                                            <td className="ps-3 small">
                                                                {payment.payment_date
                                                                    ? new Date(payment.payment_date).toLocaleDateString()
                                                                    : "N/A"}
                                                            </td>
                                                            <td className="ps-3 small">
                                                                <div>{payment.reference || `PAY-${payment.id || index + 1}`}</div>
                                                            </td>
                                                            <td className="ps-3">
                                                                <span className="badge bg-light-primary">
                                                                    {payment.payment_method_name || "N/A"}
                                                                </span>
                                                            </td>
                                                            <td className="text-end fw-semibold">
                                                                {currencySymbolHandling(allConfigData, currencySymbol, payment.amount_applied)}
                                                            </td>
                                                            <td className="text-end">
                                                                {payment.is_cash && payment.cash_tendered !== null
                                                                    ? currencySymbolHandling(allConfigData, currencySymbol, payment.cash_tendered)
                                                                    : "—"}
                                                            </td>
                                                            <td className="text-end">
                                                                {payment.is_cash
                                                                    ? currencySymbolHandling(allConfigData, currencySymbol, payment.change_returned || 0)
                                                                    : "—"}
                                                            </td>
                                                            <td className="ps-3 small">
                                                                <span
                                                                    className={`badge bg-light-${
                                                                        payment.lifecycle_state === "reversed"
                                                                            ? "danger text-danger"
                                                                            : payment.payment_status_label === "Partial"
                                                                                ? "warning"
                                                                                : payment.payment_status_label === "Unpaid"
                                                                                    ? "danger"
                                                                                    : "success"
                                                                    }`}
                                                                >
                                                                    {payment.payment_status_label || (payment.lifecycle_state === "reversed" ? "Reversed" : "Paid")}
                                                                </span>
                                                            </td>
                                                            <td className="ps-3 small">
                                                                <div>{payment.cashier_name || "—"}</div>
                                                                {(payment.terminal_name || payment.shift_reference) && (
                                                                    <div className="text-muted">
                                                                        {[payment.terminal_name, payment.shift_reference]
                                                                            .filter(Boolean)
                                                                            .join(" · ")}
                                                                    </div>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </Table>

                                            {hasCashPayment && showDenominations && (
                                                <div
                                                    className="card border mt-3 mb-3"
                                                    data-testid="denomination-breakdown-panel"
                                                >
                                                    <div className="card-header py-2 px-3 bg-light fw-bold small">
                                                        Cash Denomination Breakdown (Historical Snapshot)
                                                    </div>
                                                    <div className="card-body p-3">
                                                        {cashDenominationCounts.length === 0 ? (
                                                            <div className="text-muted small" data-testid="denomination-not-recorded">
                                                                Not recorded
                                                            </div>
                                                        ) : (
                                                            cashDenominationCounts.map((countObj, cIdx) => (
                                                                <div key={countObj.id || cIdx} className={cIdx > 0 ? "mt-3 pt-3 border-top" : ""}>
                                                                    <div className="d-flex justify-content-between align-items-center mb-2 small fw-semibold">
                                                                        <span>
                                                                            {countObj.context === "checkout_change"
                                                                                ? "Change Given"
                                                                                : "Cash Tendered"}
                                                                        </span>
                                                                        <span>
                                                                            Total: {currencySymbolHandling(
                                                                                allConfigData,
                                                                                countObj.currency_symbol || currencySymbol,
                                                                                countObj.total_amount
                                                                            )}
                                                                        </span>
                                                                    </div>
                                                                    {Array.isArray(countObj.items) && countObj.items.length > 0 ? (
                                                                        <Table size="sm" bordered className="mb-0">
                                                                            <thead>
                                                                                <tr>
                                                                                    <th>Denomination</th>
                                                                                    <th className="text-end">Quantity</th>
                                                                                    <th className="text-end">Total</th>
                                                                                </tr>
                                                                            </thead>
                                                                            <tbody>
                                                                                {countObj.items.map((item, iIdx) => (
                                                                                    <tr key={item.id || iIdx}>
                                                                                        <td>{item.display_label || item.label}</td>
                                                                                        <td className="text-end">{item.quantity}</td>
                                                                                        <td className="text-end">
                                                                                            {currencySymbolHandling(
                                                                                                allConfigData,
                                                                                                countObj.currency_symbol || currencySymbol,
                                                                                                item.subtotal
                                                                                            )}
                                                                                        </td>
                                                                                    </tr>
                                                                                ))}
                                                                            </tbody>
                                                                        </Table>
                                                                    ) : (
                                                                        <div className="text-muted small">Not recorded</div>
                                                                    )}
                                                                </div>
                                                            ))
                                                        )}
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                {Array.isArray(saleDetails?.refund_history) &&
                                    saleDetails.refund_history.length > 0 && (
                                        <div className="mt-4" data-testid="sale-refund-history">
                                            <h5 className="text-gray-600 bg-light p-3 mb-2 text-uppercase">
                                                Refund &amp; Return History
                                            </h5>
                                            <Table responsive bordered size="sm">
                                                <thead>
                                                    <tr>
                                                        <th>Return Ref</th>
                                                        <th>Date</th>
                                                        <th>Refund Method</th>
                                                        <th className="text-end">Refund Paid</th>
                                                        <th>Shift / Register</th>
                                                        <th>Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {saleDetails.refund_history.map((ret) => (
                                                        <tr key={ret.id}>
                                                            <td>{ret.reference_code}</td>
                                                            <td className="small">{ret.date || "—"}</td>
                                                            <td>{ret.refund_payment_method_name || "Cash"}</td>
                                                            <td className="text-end fw-semibold">
                                                                {currencySymbolHandling(allConfigData, currencySymbol, ret.paid_amount)}
                                                            </td>
                                                            <td className="small">
                                                                {[ret.terminal_name, ret.shift_reference].filter(Boolean).join(" · ") || "—"}
                                                            </td>
                                                            <td>
                                                                <span className="badge bg-light-info">
                                                                    {ret.lifecycle_state !== "posted"
                                                                        ? ret.lifecycle_state
                                                                        : ret.payment_status === 1
                                                                            ? "Paid"
                                                                            : "Unpaid"}
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </Table>
                                        </div>
                                    )}
                                {saleDetails.note && (
                                    <div className="card pt-7 px-2">
                                        <label className="form-label mb-0">
                                            {getFormattedMessage(
                                                "globally.input.note.label"
                                            )}
                                            :
                                        </label>
                                        <p className="text-gray-600">
                                            {saleDetails.note}
                                        </p>
                                    </div>
                                )}
                            </div>
                            <div className="col-xxl-5 col-lg-6 col-md-6 col-12 float-end">
                                <div className="card">
                                    <div className="card-body pt-7 pb-2">
                                        <div className="table-responsive">
                                            <table className="table border">
                                                <tbody>
                                                    <tr>
                                                        <td className="py-3">
                                                            {getFormattedMessage(
                                                                "globally.detail.order.tax"
                                                            )}
                                                        </td>
                                                        <td className="py-3">
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                frontSetting
                                                                    .value
                                                                    .currency_symbol,
                                                                saleDetails &&
                                                                    saleDetails.tax_amount >
                                                                    0
                                                                    ? saleDetails.tax_amount
                                                                    : "0.00"
                                                            )}{" "}
                                                            (
                                                            {saleDetails &&
                                                                parseFloat(
                                                                    saleDetails.tax_rate
                                                                ).toFixed(2)}
                                                            %)
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td className="py-3">
                                                            {getFormattedMessage(
                                                                "globally.detail.discount"
                                                            )}
                                                        </td>
                                                        <td className="py-3">
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                frontSetting
                                                                    .value
                                                                    .currency_symbol,
                                                                saleDetails &&
                                                                saleDetails.discount
                                                            )}
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td className="py-3">
                                                            {getFormattedMessage(
                                                                "globally.detail.shipping"
                                                            )}
                                                        </td>
                                                        <td className="py-3">
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                frontSetting
                                                                    .value
                                                                    .currency_symbol,
                                                                saleDetails &&
                                                                saleDetails.shipping
                                                            )}
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td className="py-3 text-primary">
                                                            {getFormattedMessage(
                                                                "globally.detail.grand.total"
                                                            )}
                                                        </td>
                                                        <td className="py-3 text-primary">
                                                            {currencySymbolHandling(
                                                                allConfigData,
                                                                frontSetting.value &&
                                                                frontSetting
                                                                    .value
                                                                    .currency_symbol,
                                                                saleDetails &&
                                                                saleDetails.grand_total
                                                            )}
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td className="py-2">Amount Paid / Applied</td>
                                                        <td className="py-2">
                                                            {currencySymbolHandling(allConfigData, currencySymbol, paymentSummary.applied_total || 0)}
                                                        </td>
                                                    </tr>
                                                    {hasCashPayment && Number(paymentSummary.cash_tendered_total || 0) > 0 && (
                                                        <tr>
                                                            <td className="py-2">Cash Tendered</td>
                                                            <td className="py-2">
                                                                {currencySymbolHandling(allConfigData, currencySymbol, paymentSummary.cash_tendered_total)}
                                                            </td>
                                                        </tr>
                                                    )}
                                                    {hasCashPayment && Number(paymentSummary.change_returned_total || 0) > 0 && (
                                                        <tr>
                                                            <td className="py-2">Change Returned</td>
                                                            <td className="py-2">
                                                                {currencySymbolHandling(allConfigData, currencySymbol, paymentSummary.change_returned_total)}
                                                            </td>
                                                        </tr>
                                                    )}
                                                    <tr>
                                                        <td className="py-2 text-danger fw-semibold">Due Balance</td>
                                                        <td className="py-2 text-danger fw-semibold">
                                                            {currencySymbolHandling(allConfigData, currencySymbol, paymentSummary.due_amount || 0)}
                                                        </td>
                                                    </tr>
                                                    {saleDetails?.profit_summary && (
                                                        <>
                                                            <tr>
                                                                <td className="py-3">
                                                                    {getFormattedMessage(
                                                                        "product.input.product-cost.label"
                                                                    )} (COGS)
                                                                </td>
                                                                <td className="py-3">
                                                                    {currencySymbolHandling(
                                                                        allConfigData,
                                                                        frontSetting.value &&
                                                                            frontSetting.value.currency_symbol,
                                                                        saleDetails.profit_summary.product_cost
                                                                    )}
                                                                </td>
                                                            </tr>
                                                            <tr>
                                                                <td className="py-3 fw-bold text-success">
                                                                    {getFormattedMessage(
                                                                        "global.gross-profit.title"
                                                                    )}
                                                                </td>
                                                                <td className="py-3 fw-bold text-success">
                                                                    {currencySymbolHandling(
                                                                        allConfigData,
                                                                        frontSetting.value &&
                                                                            frontSetting.value.currency_symbol,
                                                                        saleDetails.profit_summary.gross_profit
                                                                    )}{" "}
                                                                    ({Number(saleDetails.profit_summary.profit_margin || 0).toFixed(2)}%)
                                                                </td>
                                                            </tr>
                                                        </>
                                                    )}
                                                </tbody>
                                            </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        </div>
                    </Form>
                </div>
            </div>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { saleDetails, frontSetting, allConfigData } = state;
    return { saleDetails, frontSetting, allConfigData };
};

export default connect(mapStateToProps, {
    saleDetailsAction,
})(SaleDetails);
