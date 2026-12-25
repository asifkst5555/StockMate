import React from "react";
import { formatMoney } from "./PrintSettings";

/**
 * Professional A4 print layout supporting Bangla Unicode, BDT formatting,
 * multi-page repeating table headers, and report or invoice tables.
 */
const A4PrintLayout = ({ documentData = {}, currencySymbol = "৳" }) => {
    const {
        title = "DOCUMENT",
        reference = "",
        date = "",
        status = "",
        store = {},
        party = null,
        columns = null,
        rows = null,
        items = [],
        summary = {},
        payment = {},
        cashier = null,
        register = null,
        notes = "",
        terms = "",
        filters = [],
        generatedAt = "",
    } = documentData;

    const isTabularReport = Array.isArray(columns) && Array.isArray(rows);

    return (
        <div
            className="sm-a4-doc"
            data-testid="a4-print-layout"
            style={{
                backgroundColor: "#ffffff",
                color: "#17212b",
                padding: "20px 24px",
                borderRadius: "8px",
                border: "1px solid #e2e8f0",
            }}
        >
            {store.header_text && (
                <div style={{ textAlign: "center", fontSize: "11px", color: "#475569", marginBottom: "8px" }}>
                    {store.header_text}
                </div>
            )}
            {/* Header */}
            <div
                style={{
                    display: "flex",
                    justifyContent: "space-between",
                    alignItems: "flex-start",
                    gap: "16px",
                    borderBottom: "2px solid #F97316",
                    paddingBottom: "14px",
                    marginBottom: "16px",
                }}
            >
                <div style={{ display: "flex", gap: "12px", alignItems: "center" }}>
                    {store.show_logo !== false && store.logo && (
                        <img
                            src={store.logo}
                            alt={store.name || "Store"}
                            onError={(e) => {
                                e.currentTarget.style.display = "none";
                            }}
                            style={{ maxWidth: "76px", maxHeight: "56px", objectFit: "contain" }}
                        />
                    )}
                    <div>
                        <h2 style={{ margin: 0, fontSize: "18px", fontWeight: 700, color: "#092B48" }}>
                            {store.name || "Store"}
                        </h2>
                        {store.show_address !== false && store.address && (
                            <div style={{ fontSize: "12px", color: "#475569" }}>{store.address}</div>
                        )}
                        {store.show_contact !== false && (store.phone || store.email) && (
                            <div style={{ fontSize: "12px", color: "#475569" }}>
                                {[store.phone, store.email].filter(Boolean).join(" · ")}
                            </div>
                        )}
                        {(store.website || store.tax_number) && (
                            <div style={{ fontSize: "11.5px", color: "#64748B" }}>
                                {[
                                    store.website ? store.website : null,
                                    store.tax_number ? `Tax/VAT: ${store.tax_number}` : null,
                                ]
                                    .filter(Boolean)
                                    .join(" · ")}
                            </div>
                        )}
                    </div>
                </div>

                <div style={{ textAlign: "right" }}>
                    <div style={{ fontSize: "17px", fontWeight: 800, color: "#F97316", letterSpacing: "0.03em" }}>
                        {title}
                    </div>
                    {reference && (
                        <div style={{ fontSize: "12.5px", fontWeight: 600 }}>
                            Ref: {reference}
                        </div>
                    )}
                    {date && <div style={{ fontSize: "12px", color: "#475569" }}>Date: {date}</div>}
                    {cashier && <div style={{ fontSize: "11.5px", color: "#475569" }}>Cashier: {cashier}</div>}
                    {register && <div style={{ fontSize: "11.5px", color: "#475569" }}>Register: {register}</div>}
                    {status && (
                        <span
                            style={{
                                display: "inline-block",
                                marginTop: "4px",
                                padding: "2px 8px",
                                borderRadius: "999px",
                                fontSize: "11px",
                                fontWeight: 700,
                                backgroundColor: "#FFF7ED",
                                color: "#EA580C",
                                border: "1px solid #FED7AA",
                            }}
                        >
                            {status}
                        </span>
                    )}
                </div>
            </div>

            {/* Party & Filter Metadata */}
            {(party || (filters && filters.length > 0)) && (
                <div
                    style={{
                        display: "flex",
                        justifyContent: "space-between",
                        flexWrap: "wrap",
                        gap: "12px",
                        backgroundColor: "#F8FAFC",
                        border: "1px solid #E2E8F0",
                        borderRadius: "6px",
                        padding: "10px 12px",
                        marginBottom: "16px",
                        fontSize: "12px",
                    }}
                >
                    {party && (
                        <div>
                            <div style={{ fontWeight: 700, color: "#092B48", marginBottom: "2px" }}>
                                {party.label || "Party Details"}
                            </div>
                            <div style={{ fontWeight: 600 }}>{party.name}</div>
                            {party.phone && <div>{party.phone}</div>}
                            {party.email && <div>{party.email}</div>}
                            {party.address && <div>{party.address}</div>}
                        </div>
                    )}
                    {filters && filters.length > 0 && (
                        <div>
                            <div style={{ fontWeight: 700, color: "#092B48", marginBottom: "2px" }}>Applied Filters</div>
                            {filters.map((f, idx) => (
                                <div key={idx}>
                                    <strong>{f.label}:</strong> {f.value}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            {/* Table */}
            <table style={{ width: "100%", borderCollapse: "collapse", marginBottom: "16px", fontSize: "12px" }}>
                <thead>
                    {isTabularReport ? (
                        <tr style={{ backgroundColor: "#F8FAFC", borderBottom: "2px solid #E2E8F0" }}>
                            {columns.map((col, idx) => (
                                <th
                                    key={col.key || idx}
                                    style={{
                                        textAlign: col.align || "left",
                                        padding: "8px 6px",
                                        color: "#475569",
                                        fontWeight: 700,
                                    }}
                                >
                                    {col.label}
                                </th>
                            ))}
                        </tr>
                    ) : (
                        <tr style={{ backgroundColor: "#F8FAFC", borderBottom: "2px solid #E2E8F0" }}>
                            <th style={{ textAlign: "left", padding: "8px 6px", color: "#475569" }}>#</th>
                            <th style={{ textAlign: "left", padding: "8px 6px", color: "#475569" }}>Product / Item</th>
                            <th style={{ textAlign: "right", padding: "8px 6px", color: "#475569" }}>Qty</th>
                            <th style={{ textAlign: "right", padding: "8px 6px", color: "#475569" }}>Unit Price</th>
                            <th style={{ textAlign: "right", padding: "8px 6px", color: "#475569" }}>Discount</th>
                            <th style={{ textAlign: "right", padding: "8px 6px", color: "#475569" }}>Tax</th>
                            <th style={{ textAlign: "right", padding: "8px 6px", color: "#475569" }}>Subtotal</th>
                        </tr>
                    )}
                </thead>
                <tbody>
                    {isTabularReport ? (
                        rows.length === 0 ? (
                            <tr>
                                <td colSpan={columns.length} style={{ textAlign: "center", padding: "16px", color: "#64748B" }}>
                                    No records found
                                </td>
                            </tr>
                        ) : (
                            rows.map((row, rIdx) => (
                                <tr key={rIdx} style={{ borderBottom: "1px solid #F1F5F9" }}>
                                    {columns.map((col, cIdx) => (
                                        <td
                                            key={col.key || cIdx}
                                            style={{ textAlign: col.align || "left", padding: "7px 6px" }}
                                        >
                                            {row[col.key] ?? "—"}
                                        </td>
                                    ))}
                                </tr>
                            ))
                        )
                    ) : items.length === 0 ? (
                        <tr>
                            <td colSpan={7} style={{ textAlign: "center", padding: "16px", color: "#64748B" }}>
                                No line items found
                            </td>
                        </tr>
                    ) : (
                        items.map((item, idx) => (
                            <tr key={item.id || idx} style={{ borderBottom: "1px solid #F1F5F9" }}>
                                <td style={{ padding: "7px 6px" }}>{idx + 1}</td>
                                <td style={{ padding: "7px 6px", wordBreak: "break-word" }}>
                                    <div style={{ fontWeight: 600 }}>{item.name}</div>
                                    {item.sku && <div style={{ fontSize: "11px", color: "#64748B" }}>SKU: {item.sku}</div>}
                                </td>
                                <td style={{ textAlign: "right", padding: "7px 6px", whiteSpace: "nowrap" }}>
                                    {item.quantity} {item.unit || ""}
                                </td>
                                <td style={{ textAlign: "right", padding: "7px 6px", whiteSpace: "nowrap" }}>
                                    {formatMoney(item.unit_price ?? 0, currencySymbol)}
                                </td>
                                <td style={{ textAlign: "right", padding: "7px 6px", whiteSpace: "nowrap" }}>
                                    {formatMoney(item.discount ?? 0, currencySymbol)}
                                </td>
                                <td style={{ textAlign: "right", padding: "7px 6px", whiteSpace: "nowrap" }}>
                                    {formatMoney(item.tax ?? 0, currencySymbol)}
                                </td>
                                <td style={{ textAlign: "right", padding: "7px 6px", fontWeight: 600, whiteSpace: "nowrap" }}>
                                    {formatMoney(item.subtotal ?? item.total ?? 0, currencySymbol)}
                                </td>
                            </tr>
                        ))
                    )}
                </tbody>
            </table>

            {/* Totals & Payment Summary */}
            {(summary.grandTotal !== undefined || summary.subtotal !== undefined) && (
                <div style={{ display: "flex", justifyContent: "flex-end", marginBottom: "16px" }}>
                    <div style={{ width: "280px", fontSize: "12.5px" }}>
                        {summary.subtotal !== undefined && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "3px 0" }}>
                                <span>Subtotal</span>
                                <span>{formatMoney(summary.subtotal, currencySymbol)}</span>
                            </div>
                        )}
                        {summary.discount !== undefined && Number(summary.discount) > 0 && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "3px 0" }}>
                                <span>Discount</span>
                                <span>-{formatMoney(summary.discount, currencySymbol)}</span>
                            </div>
                        )}
                        {summary.tax !== undefined && Number(summary.tax) > 0 && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "3px 0" }}>
                                <span>Tax</span>
                                <span>{formatMoney(summary.tax, currencySymbol)}</span>
                            </div>
                        )}
                        {summary.shipping !== undefined && Number(summary.shipping) > 0 && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "3px 0" }}>
                                <span>Shipping</span>
                                <span>{formatMoney(summary.shipping, currencySymbol)}</span>
                            </div>
                        )}
                        <div
                            style={{
                                display: "flex",
                                justifyContent: "space-between",
                                padding: "6px 0",
                                marginTop: "4px",
                                borderTop: "2px solid #092B48",
                                fontWeight: 800,
                                fontSize: "14px",
                                color: "#092B48",
                            }}
                        >
                            <span>Grand Total</span>
                            <span style={{ color: "#EA580C" }}>{formatMoney(summary.grandTotal ?? 0, currencySymbol)}</span>
                        </div>
                        {payment?.paid !== undefined && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "2px 0" }}>
                                <span>Paid ({payment.method_summary || payment.method || "Cash"})</span>
                                <span>{formatMoney(payment.paid, currencySymbol)}</span>
                            </div>
                        )}
                        {Number(payment?.tendered || 0) > 0 && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "2px 0" }}>
                                <span>Cash Received</span>
                                <span>{formatMoney(payment.tendered, currencySymbol)}</span>
                            </div>
                        )}
                        {Number(payment?.change || 0) > 0 && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "2px 0" }}>
                                <span>Change Returned</span>
                                <span>{formatMoney(payment.change, currencySymbol)}</span>
                            </div>
                        )}
                        {payment?.due !== undefined && Number(payment.due) > 0 && (
                            <div style={{ display: "flex", justifyContent: "space-between", padding: "2px 0", fontWeight: 700, color: "#DC2626" }}>
                                <span>Due</span>
                                <span>{formatMoney(payment.due, currencySymbol)}</span>
                            </div>
                        )}
                        {Array.isArray(payment?.allocations) && payment.allocations.length > 1 && (
                            <div style={{ marginTop: "6px", paddingTop: "6px", borderTop: "1px dashed #CBD5E1", fontSize: "11px" }}>
                                <div style={{ fontWeight: 700, marginBottom: "2px" }}>Payment Split</div>
                                {payment.allocations.map((alloc, aIdx) => (
                                    <div key={aIdx} style={{ display: "flex", justifyContent: "space-between" }}>
                                        <span>{alloc.method}</span>
                                        <span>{formatMoney(alloc.applied ?? alloc.amount ?? 0, currencySymbol)}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                        {Array.isArray(payment?.denominations) && payment.denominations.length > 0 && (
                            <div style={{ marginTop: "6px", paddingTop: "6px", borderTop: "1px dashed #CBD5E1", fontSize: "11px" }}>
                                <div style={{ fontWeight: 700, marginBottom: "2px" }}>Cash Denominations</div>
                                {(payment.denominations[0]?.items || []).map((di, dIdx) => (
                                    <div key={dIdx} style={{ display: "flex", justifyContent: "space-between" }}>
                                        <span>{di.display_label || di.label} x {di.quantity}</span>
                                        <span>{formatMoney(di.subtotal, currencySymbol)}</span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* Notes, Terms & Signature */}
            {(notes || terms) && (
                <div style={{ borderTop: "1px solid #E2E8F0", paddingTop: "10px", marginBottom: "18px", fontSize: "11.5px", color: "#475569" }}>
                    {notes && (
                        <div style={{ marginBottom: "4px" }}>
                            <strong>Notes:</strong> {notes}
                        </div>
                    )}
                    {terms && (
                        <div>
                            <strong>Terms:</strong> {terms}
                        </div>
                    )}
                </div>
            )}

            {store.footer_text && (
                <div style={{ textAlign: "center", fontSize: "11.5px", color: "#334155", marginBottom: "8px" }}>
                    {store.footer_text}
                </div>
            )}

            <div
                style={{
                    display: "flex",
                    justifyContent: "space-between",
                    alignItems: "flex-end",
                    marginTop: "24px",
                    paddingTop: "10px",
                    borderTop: "1px dashed #CBD5E1",
                    fontSize: "11px",
                    color: "#64748B",
                }}
            >
                <div>{generatedAt ? `Generated: ${generatedAt}` : "Generated by StockMate"}</div>
                <div style={{ textAlign: "center", minWidth: "150px" }}>
                    <div style={{ borderTop: "1px solid #94A3B8", paddingTop: "4px" }}>Authorized Signature</div>
                </div>
            </div>
        </div>
    );
};

export default A4PrintLayout;
