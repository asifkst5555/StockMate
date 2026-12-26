import React from "react";
import { PRINT_FORMATS, formatMoney } from "./PrintSettings";

/**
 * Compact 58mm / 80mm thermal POS receipt layout.
 */
const ThermalPrintLayout = ({
    documentData = {},
    widthFormat = PRINT_FORMATS.THERMAL_80,
    currencySymbol = "৳",
}) => {
    const is58 = widthFormat === PRINT_FORMATS.THERMAL_58;
    const {
        store = {},
        reference = "",
        date = "",
        party = null,
        items = [],
        summary = {},
        payment = {},
        cashier = null,
        register = null,
        footerNote = "Thank you for your business!",
        title = "RECEIPT",
    } = documentData;

    return (
        <div
            className={`sm-thermal-doc ${is58 ? "thermal-58mm" : "thermal-80mm"}`}
            data-testid="thermal-print-layout"
            data-width={widthFormat}
            style={{
                width: is58 ? "48mm" : "72mm",
                maxWidth: is58 ? "48mm" : "72mm",
                margin: "0 auto",
                color: "#000000",
                backgroundColor: "#ffffff",
                padding: is58 ? "6px" : "10px",
                fontSize: is58 ? "10px" : "11px",
                lineHeight: 1.35,
            }}
        >
            <div style={{ textAlign: "center", borderBottom: "1px dashed #000", paddingBottom: 6, marginBottom: 6 }}>
                {store.header_text && (
                    <div style={{ fontSize: is58 ? "9px" : "10px", marginBottom: 3 }}>{store.header_text}</div>
                )}
                {store.show_logo !== false && store.logo && (
                    <img
                        src={store.logo}
                        alt={store.name || "Store"}
                        className="sm-thermal-logo"
                        onError={(e) => {
                            e.currentTarget.style.display = "none";
                        }}
                        style={{ maxWidth: is58 ? "34mm" : "48mm", maxHeight: is58 ? "16mm" : "22mm", marginBottom: 4 }}
                    />
                )}
                <div className="sm-thermal-title" style={{ fontWeight: 700, fontSize: is58 ? "12px" : "14px" }}>
                    {store.name || "Store"}
                </div>
                {store.show_address !== false && store.address && <div>{store.address}</div>}
                {store.show_contact !== false && store.phone && <div>Tel: {store.phone}</div>}
                {store.show_contact !== false && !is58 && store.email && <div>{store.email}</div>}
                {!is58 && store.website && <div>{store.website}</div>}
                {store.tax_number && <div>Tax/VAT: {store.tax_number}</div>}
                <div style={{ marginTop: 4, fontWeight: 700, letterSpacing: "0.04em" }}>{title}</div>
            </div>

            <div style={{ borderBottom: "1px dashed #000", paddingBottom: 5, marginBottom: 6 }}>
                {reference && (
                    <div>
                        <strong>Ref:</strong> {reference}
                    </div>
                )}
                {date && (
                    <div>
                        <strong>Date:</strong> {date}
                    </div>
                )}
                {cashier && (
                    <div>
                        <strong>Cashier:</strong> {cashier}
                    </div>
                )}
                {register && (
                    <div>
                        <strong>Register:</strong> {register}
                    </div>
                )}
                {party?.name && (
                    <div>
                        <strong>{party.label || "Customer"}:</strong> {party.name}
                    </div>
                )}
                {party?.phone && <div>Phone: {party.phone}</div>}
            </div>

            <table style={{ width: "100%", borderCollapse: "collapse", marginBottom: 6 }}>
                <thead>
                    <tr style={{ borderBottom: "1px solid #000" }}>
                        <th style={{ textAlign: "left", padding: "3px 0" }}>Item</th>
                        <th style={{ textAlign: "right", padding: "3px 2px" }}>Qty</th>
                        <th style={{ textAlign: "right", padding: "3px 0" }}>Total</th>
                    </tr>
                </thead>
                <tbody>
                    {items.length === 0 ? (
                        <tr>
                            <td colSpan={3} style={{ textAlign: "center", padding: "6px 0" }}>
                                No items
                            </td>
                        </tr>
                    ) : (
                        items.map((item, idx) => (
                            <tr key={item.id || idx} style={{ borderBottom: "1px dashed #ccc" }}>
                                <td style={{ padding: "3px 2px 3px 0", wordBreak: "break-word" }}>
                                    <div style={{ fontWeight: 600 }}>{item.name}</div>
                                    {(item.sku || item.unit_price !== undefined) && (
                                        <div style={{ fontSize: is58 ? "8.5px" : "9.5px" }}>
                                            {item.sku ? `${item.sku} · ` : ""}
                                            {item.unit_price !== undefined
                                                ? formatMoney(item.unit_price, currencySymbol)
                                                : ""}
                                        </div>
                                    )}
                                </td>
                                <td style={{ textAlign: "right", verticalAlign: "top", padding: "3px 2px", whiteSpace: "nowrap" }}>
                                    {item.quantity} {item.unit || ""}
                                </td>
                                <td style={{ textAlign: "right", verticalAlign: "top", padding: "3px 0", whiteSpace: "nowrap" }}>
                                    {formatMoney(item.subtotal ?? item.total ?? 0, currencySymbol)}
                                </td>
                            </tr>
                        ))
                    )}
                </tbody>
            </table>

            <div style={{ borderTop: "1px dashed #000", paddingTop: 5 }}>
                {summary.subtotal !== undefined && (
                    <div style={{ display: "flex", justifyContent: "space-between" }}>
                        <span>Subtotal</span>
                        <span>{formatMoney(summary.subtotal, currencySymbol)}</span>
                    </div>
                )}
                {Number(summary.discount || 0) > 0 && (
                    <div style={{ display: "flex", justifyContent: "space-between" }}>
                        <span>Discount</span>
                        <span>-{formatMoney(summary.discount, currencySymbol)}</span>
                    </div>
                )}
                {Number(summary.tax || 0) > 0 && (
                    <div style={{ display: "flex", justifyContent: "space-between" }}>
                        <span>Tax</span>
                        <span>{formatMoney(summary.tax, currencySymbol)}</span>
                    </div>
                )}
                {Number(summary.shipping || 0) > 0 && (
                    <div style={{ display: "flex", justifyContent: "space-between" }}>
                        <span>Shipping</span>
                        <span>{formatMoney(summary.shipping, currencySymbol)}</span>
                    </div>
                )}
                <div
                    style={{
                        display: "flex",
                        justifyContent: "space-between",
                        fontWeight: 700,
                        fontSize: is58 ? "11.5px" : "13px",
                        borderTop: "1px solid #000",
                        marginTop: 4,
                        paddingTop: 4,
                    }}
                >
                    <span>Grand Total</span>
                    <span>{formatMoney(summary.grandTotal ?? 0, currencySymbol)}</span>
                </div>
                {(payment?.method_summary || payment?.method) && (
                    <div style={{ display: "flex", justifyContent: "space-between", marginTop: 3 }}>
                        <span>Payment ({payment.method_summary || payment.method})</span>
                        <span>{payment.status || ""}</span>
                    </div>
                )}
                {payment?.paid !== undefined && (
                    <div style={{ display: "flex", justifyContent: "space-between" }}>
                        <span>Paid / Applied</span>
                        <span>{formatMoney(payment.paid, currencySymbol)}</span>
                    </div>
                )}
                {Number(payment?.tendered || 0) > 0 && (
                    <div style={{ display: "flex", justifyContent: "space-between" }}>
                        <span>Cash Received</span>
                        <span>{formatMoney(payment.tendered, currencySymbol)}</span>
                    </div>
                )}
                {Number(payment?.change || 0) > 0 && (
                    <div style={{ display: "flex", justifyContent: "space-between" }}>
                        <span>Change Returned</span>
                        <span>{formatMoney(payment.change, currencySymbol)}</span>
                    </div>
                )}
                {Number(payment?.due || 0) > 0 && (
                    <div style={{ display: "flex", justifyContent: "space-between", fontWeight: 600 }}>
                        <span>Due</span>
                        <span>{formatMoney(payment.due, currencySymbol)}</span>
                    </div>
                )}
                {Array.isArray(payment?.allocations) && payment.allocations.length > 1 && (
                    <div style={{ borderTop: "1px dashed #999", marginTop: 4, paddingTop: 3, fontSize: is58 ? "8.5px" : "9.5px" }}>
                        {payment.allocations.map((alloc, aIdx) => (
                            <div key={aIdx} style={{ display: "flex", justifyContent: "space-between" }}>
                                <span>{alloc.method}</span>
                                <span>{formatMoney(alloc.applied ?? alloc.amount ?? 0, currencySymbol)}</span>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {(footerNote || store.footer_text) && (
                <div
                    style={{
                        textAlign: "center",
                        borderTop: "1px dashed #000",
                        marginTop: 8,
                        paddingTop: 6,
                        fontSize: is58 ? "9px" : "10px",
                    }}
                >
                    {store.footer_text || footerNote}
                </div>
            )}
            <div style={{ textAlign: "center", marginTop: 4, fontSize: "8.5px", color: "#555" }}>
                Powered by StockMate
            </div>
        </div>
    );
};

export default ThermalPrintLayout;
