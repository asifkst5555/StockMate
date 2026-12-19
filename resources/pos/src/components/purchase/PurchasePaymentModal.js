import React, { useEffect, useState, useCallback } from "react";
import { Modal, Button, Form, Table, Alert, Badge, Spinner } from "react-bootstrap-v5";
import { useDispatch, connect } from "react-redux";
import { useNavigate } from "react-router-dom";
import { currencySymbolHandling, getPermission } from "../../shared/sharedMethod";
import { addToast } from "../../store/action/toastAction";
import { fetchPaymentMethods } from "../../store/action/paymentMethodAction";
import { Permissions, toastType } from "../../constants";
import {
    fetchPurchaseInfoDetail,
    fetchSupplierLedger,
    recordSupplierPayment,
    applySupplierCredit,
    generateLedgerIdempotencyKey,
} from "../../store/action/supplierLedgerAction";

const formatCurrency = (allConfigData, symbol, val) =>
    currencySymbolHandling(allConfigData, symbol || "$", Number(val || 0));

const PurchasePaymentModal = ({
    show,
    onHide,
    purchaseRow,
    currencySymbol,
    allConfigData,
    paymentMethods,
    fetchPaymentMethods,
    onPaymentUpdated,
}) => {
    const dispatch = useDispatch();
    const navigate = useNavigate();

    const [loading, setLoading] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const [purchaseInfo, setPurchaseInfo] = useState(null);
    const [ledgerData, setLedgerData] = useState(null);

    const [paymentAmount, setPaymentAmount] = useState("");
    const [paymentMethodId, setPaymentMethodId] = useState("");
    const [paymentDate, setPaymentDate] = useState(new Date().toISOString().slice(0, 10));
    const [reference, setReference] = useState("");
    const [notes, setNotes] = useState("");
    const [creditMode, setCreditMode] = useState(false);
    const [creditSourceKey, setCreditSourceKey] = useState("");

    const canRecordPayment =
        getPermission(allConfigData?.permissions, Permissions.CREATE_PURCHASES) ||
        getPermission(allConfigData?.permissions, Permissions.EDIT_PURCHASES);

    const loadModalData = useCallback(async () => {
        if (!show || !purchaseRow?.id) {
            return;
        }
        setLoading(true);
        setErrorMsg("");
        try {
            const info = await fetchPurchaseInfoDetail(purchaseRow.id);
            setPurchaseInfo(info);
            const supplierId = info?.supplier_id || purchaseRow?.supplier_id;
            if (supplierId) {
                const ledger = await fetchSupplierLedger(supplierId);
                setLedgerData(ledger);
                const poDue = Number(
                    ledger?.summary?.purchase_breakdown?.[String(purchaseRow.id)]?.due_amount ??
                        info?.payment_summary?.due_amount ??
                        purchaseRow?.due ??
                        0
                );
                setPaymentAmount(poDue > 0 ? poDue.toFixed(2) : "");
            }
        } catch (err) {
            setErrorMsg(
                err?.response?.data?.message || "Unable to load purchase payment details."
            );
        } finally {
            setLoading(false);
        }
    }, [show, purchaseRow]);

    const normalizedPaymentMethods = Array.isArray(paymentMethods)
        ? paymentMethods
        : Array.isArray(paymentMethods?.data)
        ? paymentMethods.data
        : [];

    useEffect(() => {
        if (show) {
            if (normalizedPaymentMethods.length === 0) {
                fetchPaymentMethods();
            }
            loadModalData();
        } else {
            setErrorMsg("");
            setCreditMode(false);
            setCreditSourceKey("");
            setReference("");
            setNotes("");
        }
    }, [show, loadModalData]);

    useEffect(() => {
        if (normalizedPaymentMethods.length > 0 && !paymentMethodId) {
            const firstMethod = normalizedPaymentMethods[0];
            setPaymentMethodId(String(firstMethod.id || firstMethod.attributes?.id || ""));
        }
    }, [normalizedPaymentMethods, paymentMethodId]);

    const supplierId = purchaseInfo?.supplier_id || purchaseRow?.supplier_id;
    const summary = ledgerData?.summary || {};
    const poBreakdown = summary?.purchase_breakdown?.[String(purchaseRow?.id)] || {};
    const grandTotal = Number(poBreakdown?.grand_total ?? purchaseInfo?.grand_total ?? purchaseRow?.grand_total ?? 0);
    const cashPaid = Number(
        poBreakdown?.paid_cash_amount ??
            purchaseInfo?.payment_summary?.cash_paid ??
            purchaseInfo?.payment_summary?.paid_cash_amount ??
            0
    );
    const returnCredit = Number(
        poBreakdown?.return_credit_amount ??
            purchaseInfo?.payment_summary?.return_credit ??
            purchaseInfo?.payment_summary?.return_credit_amount ??
            0
    );
    const dueAmount = Number(poBreakdown?.due_amount ?? purchaseInfo?.payment_summary?.due_amount ?? Math.max(0, grandTotal - cashPaid - returnCredit));
    const poAllocations = (ledgerData?.allocations || []).filter(
        (a) => Number(a.purchase_id) === Number(purchaseRow?.id)
    );

    const creditOptions = [];
    const obAdvAvail = Number(summary?.available_credit_sources?.opening_advance || 0);
    if (obAdvAvail > 0.009) {
        creditOptions.push({
            key: "opening_advance",
            source_type: "opening_advance",
            label: `Opening Advance (${formatCurrency(allConfigData, currencySymbol, obAdvAvail)} avail)`,
            available: obAdvAvail,
        });
    }
    (summary?.available_credit_sources?.payments || []).forEach((p) => {
        creditOptions.push({
            key: `payment:${p.payment_id}`,
            source_type: "payment",
            payment_id: p.payment_id,
            label: `Unallocated Payment ${p.reference || "#" + p.payment_id} (${formatCurrency(allConfigData, currencySymbol, p.available_amount)} avail)`,
            available: Number(p.available_amount || 0),
        });
    });
    (summary?.available_credit_sources?.returns || []).forEach((r) => {
        creditOptions.push({
            key: `return:${r.purchase_return_id}`,
            source_type: "return_credit",
            purchase_return_id: r.purchase_return_id,
            label: `Return Credit ${r.reference || "#" + r.purchase_return_id} (${formatCurrency(allConfigData, currencySymbol, r.available_amount)} avail)`,
            available: Number(r.available_amount || 0),
        });
    });

    const handleRecordCashPayment = async (e) => {
        e.preventDefault();
        if (!supplierId || !purchaseRow?.id) return;
        const amt = Number(paymentAmount);
        if (!Number.isFinite(amt) || amt <= 0) {
            setErrorMsg("Enter a payment amount greater than zero.");
            return;
        }
        setSubmitting(true);
        setErrorMsg("");
        try {
            const allocAmt = Number(Math.min(amt, dueAmount).toFixed(2));
            const payload = {
                amount: Number(amt.toFixed(2)),
                payment_date: paymentDate,
                payment_type: paymentMethodId ? Number(paymentMethodId) : null,
                reference: reference.trim() || null,
                notes: notes.trim() || `Payment for Purchase ${purchaseRow.reference_code}`,
                allocations:
                    allocAmt > 0.009
                        ? [
                              {
                                  target_type: "purchase",
                                  purchase_id: Number(purchaseRow.id),
                                  amount: allocAmt,
                              },
                          ]
                        : [],
            };
            await recordSupplierPayment(supplierId, payload, generateLedgerIdempotencyKey(`po-${purchaseRow.id}`));
            dispatch(addToast({ text: "Supplier payment recorded successfully." }));
            await loadModalData();
            if (typeof onPaymentUpdated === "function") {
                onPaymentUpdated();
            }
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to record supplier payment.";
            setErrorMsg(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setSubmitting(false);
        }
    };

    const handleApplyCredit = async (e) => {
        e.preventDefault();
        if (!supplierId || !purchaseRow?.id) return;
        const selected = creditOptions.find((o) => o.key === creditSourceKey);
        if (!selected) {
            setErrorMsg("Select an available supplier credit source.");
            return;
        }
        const amt = Number(paymentAmount);
        if (!Number.isFinite(amt) || amt <= 0) {
            setErrorMsg("Enter a credit amount greater than zero.");
            return;
        }
        setSubmitting(true);
        setErrorMsg("");
        try {
            const payload = {
                source_type: selected.source_type,
                payment_id: selected.payment_id || null,
                purchase_return_id: selected.purchase_return_id || null,
                notes: notes.trim() || `Credit applied to ${purchaseRow.reference_code}`,
                allocations: [
                    {
                        target_type: "purchase",
                        purchase_id: Number(purchaseRow.id),
                        amount: Number(amt.toFixed(2)),
                    },
                ],
            };
            await applySupplierCredit(supplierId, payload, generateLedgerIdempotencyKey(`pocred-${purchaseRow.id}`));
            dispatch(addToast({ text: "Supplier credit applied successfully." }));
            setCreditMode(false);
            await loadModalData();
            if (typeof onPaymentUpdated === "function") {
                onPaymentUpdated();
            }
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to apply supplier credit.";
            setErrorMsg(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <Modal show={show} onHide={onHide} size="lg" centered scrollable>
            <Modal.Header closeButton>
                <Modal.Title className="fs-5 fw-bold">
                    Purchase Settlement — {purchaseRow?.reference_code || `#${purchaseRow?.id || ""}`}
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {loading ? (
                    <div className="d-flex justify-content-center py-4">
                        <Spinner animation="border" variant="primary" />
                    </div>
                ) : (
                    <>
                        {errorMsg ? <Alert variant="danger">{errorMsg}</Alert> : null}

                        <div className="row g-2 mb-4">
                            <div className="col-6 col-md-3">
                                <div className="border rounded p-3 bg-light">
                                    <div className="text-muted small">Grand Total</div>
                                    <div className="fw-bold fs-6">{formatCurrency(allConfigData, currencySymbol, grandTotal)}</div>
                                </div>
                            </div>
                            <div className="col-6 col-md-3">
                                <div className="border rounded p-3 bg-light">
                                    <div className="text-muted small">Cash / Advance Paid</div>
                                    <div className="fw-bold fs-6 text-success">{formatCurrency(allConfigData, currencySymbol, cashPaid)}</div>
                                </div>
                            </div>
                            <div className="col-6 col-md-3">
                                <div className="border rounded p-3 bg-light">
                                    <div className="text-muted small">Return Credit Applied</div>
                                    <div className="fw-bold fs-6 text-info">{formatCurrency(allConfigData, currencySymbol, returnCredit)}</div>
                                </div>
                            </div>
                            <div className="col-6 col-md-3">
                                <div className="border rounded p-3 bg-light">
                                    <div className="text-muted small">Remaining Due</div>
                                    <div className={`fw-bold fs-6 ${dueAmount > 0 ? "text-danger" : "text-success"}`}>
                                        {formatCurrency(allConfigData, currencySymbol, dueAmount)}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {canRecordPayment && dueAmount > 0.009 ? (
                            <div className="border rounded p-3 mb-4">
                                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                    <h6 className="mb-0 fw-bold">
                                        {creditMode ? "Apply Available Supplier Credit" : "Record Supplier Payment"}
                                    </h6>
                                    {creditOptions.length > 0 ? (
                                        <Button
                                            size="sm"
                                            variant="outline-primary"
                                            onClick={() => {
                                                const nextMode = !creditMode;
                                                setCreditMode(nextMode);
                                                if (nextMode && creditOptions.length > 0) {
                                                    const first = creditOptions[0];
                                                    setCreditSourceKey(first.key);
                                                    setPaymentAmount(Math.min(dueAmount, first.available).toFixed(2));
                                                } else {
                                                    setPaymentAmount(dueAmount.toFixed(2));
                                                }
                                            }}
                                        >
                                            {creditMode ? "Switch to Cash Payment" : `Apply Credit (${creditOptions.length})`}
                                        </Button>
                                    ) : null}
                                </div>

                                <Form onSubmit={creditMode ? handleApplyCredit : handleRecordCashPayment}>
                                    <div className="row g-3">
                                        {creditMode ? (
                                            <div className="col-12">
                                                <Form.Label className="small fw-semibold">Credit Source</Form.Label>
                                                <Form.Select
                                                    value={creditSourceKey}
                                                    onChange={(e) => {
                                                        setCreditSourceKey(e.target.value);
                                                        const found = creditOptions.find((o) => o.key === e.target.value);
                                                        if (found) {
                                                            setPaymentAmount(Math.min(dueAmount, found.available).toFixed(2));
                                                        }
                                                    }}
                                                    required
                                                >
                                                    <option value="">Select credit source...</option>
                                                    {creditOptions.map((opt) => (
                                                        <option key={opt.key} value={opt.key}>
                                                            {opt.label}
                                                        </option>
                                                    ))}
                                                </Form.Select>
                                            </div>
                                        ) : (
                                            <>
                                                <div className="col-md-4 col-12">
                                                    <Form.Label className="small fw-semibold">Payment Method</Form.Label>
                                                    <Form.Select
                                                        value={paymentMethodId}
                                                        onChange={(e) => setPaymentMethodId(e.target.value)}
                                                    >
                                                        {normalizedPaymentMethods.map((pm) => {
                                                            const pmId = pm.id || pm.attributes?.id;
                                                            const pmName = pm.attributes?.name || pm.name;
                                                            return (
                                                                <option key={pmId} value={pmId}>
                                                                    {pmName}
                                                                </option>
                                                            );
                                                        })}
                                                    </Form.Select>
                                                </div>
                                                <div className="col-md-4 col-12">
                                                    <Form.Label className="small fw-semibold">Payment Date</Form.Label>
                                                    <Form.Control
                                                        type="date"
                                                        value={paymentDate}
                                                        onChange={(e) => setPaymentDate(e.target.value)}
                                                        required
                                                    />
                                                </div>
                                                <div className="col-md-4 col-12">
                                                    <Form.Label className="small fw-semibold">Reference (Optional)</Form.Label>
                                                    <Form.Control
                                                        type="text"
                                                        placeholder="Auto-generated if blank"
                                                        value={reference}
                                                        onChange={(e) => setReference(e.target.value)}
                                                    />
                                                </div>
                                            </>
                                        )}

                                        <div className="col-md-4 col-12">
                                            <Form.Label className="small fw-semibold">Amount</Form.Label>
                                            <Form.Control
                                                type="number"
                                                step="0.01"
                                                min="0.01"
                                                value={paymentAmount}
                                                onChange={(e) => setPaymentAmount(e.target.value)}
                                                required
                                            />
                                        </div>
                                        <div className="col-md-8 col-12">
                                            <Form.Label className="small fw-semibold">Notes (Optional)</Form.Label>
                                            <Form.Control
                                                type="text"
                                                value={notes}
                                                onChange={(e) => setNotes(e.target.value)}
                                                placeholder="Settlement note"
                                            />
                                        </div>
                                        <div className="col-12 d-flex justify-content-end">
                                            <Button type="submit" variant="primary" disabled={submitting}>
                                                {submitting ? "Saving..." : creditMode ? "Apply Credit" : "Record Payment"}
                                            </Button>
                                        </div>
                                    </div>
                                </Form>
                            </div>
                        ) : null}

                        <h6 className="fw-bold mb-2">Ledger Allocation History</h6>
                        <div className="table-responsive">
                            <Table size="sm" bordered hover className="mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Type</th>
                                        <th>Source Ref</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {poAllocations.length === 0 ? (
                                        <tr>
                                            <td colSpan="5" className="text-center text-muted py-3">
                                                No supplier ledger allocations recorded for this purchase.
                                            </td>
                                        </tr>
                                    ) : (
                                        poAllocations.map((alloc) => (
                                            <tr key={alloc.id}>
                                                <td className="text-capitalize">{String(alloc.allocation_type || "").replace("_", " ")}</td>
                                                <td>{alloc.payment_reference || alloc.purchase_return_reference || "Opening Advance"}</td>
                                                <td className={alloc.allocation_type === "reversal" ? "text-danger" : "fw-semibold"}>
                                                    {formatCurrency(allConfigData, currencySymbol, alloc.amount)}
                                                </td>
                                                <td>
                                                    <Badge bg={alloc.status === "posted" ? "success" : "secondary"}>
                                                        {alloc.status}
                                                    </Badge>
                                                </td>
                                                <td>{alloc.notes || "—"}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </Table>
                        </div>
                    </>
                )}
            </Modal.Body>
            <Modal.Footer className="d-flex flex-wrap justify-content-between gap-2">
                {supplierId ? (
                    <Button
                        variant="outline-secondary"
                        onClick={() => {
                            onHide();
                            navigate(`/user/suppliers/${supplierId}/ledger`);
                        }}
                    >
                        Open Full Supplier Ledger
                    </Button>
                ) : (
                    <span />
                )}
                <Button variant="secondary" onClick={onHide}>
                    Close
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

const mapStateToProps = (state) => {
    const { allConfigData, paymentMethods } = state;
    return { allConfigData, paymentMethods };
};

export default connect(mapStateToProps, { fetchPaymentMethods })(PurchasePaymentModal);
