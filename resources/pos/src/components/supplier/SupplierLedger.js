import React, { useEffect, useState, useCallback } from "react";
import { useParams, useNavigate } from "react-router-dom";
import { connect, useDispatch } from "react-redux";
import { Button, Modal, Form, Table, Badge, Alert, Spinner, Tabs, Tab } from "react-bootstrap-v5";
import MasterLayout from "../MasterLayout";
import HeaderTitle from "../header/HeaderTitle";
import TabTitle from "../../shared/tab-title/TabTitle";
import { currencySymbolHandling, getPermission, placeholderText } from "../../shared/sharedMethod";
import { fetchPaymentMethods } from "../../store/action/paymentMethodAction";
import { addToast } from "../../store/action/toastAction";
import { Permissions, toastType } from "../../constants";
import {
    fetchSupplierLedger,
    updateSupplierOpeningBalance,
    recordSupplierPayment,
    applySupplierCredit,
    reversePurchasePayment,
    reversePurchaseAllocation,
    generateLedgerIdempotencyKey,
} from "../../store/action/supplierLedgerAction";

const money = (allConfigData, symbol, amount) =>
    currencySymbolHandling(allConfigData, symbol || "$", Number(amount || 0));

const SupplierLedger = ({ frontSetting, allConfigData, paymentMethods, fetchPaymentMethods }) => {
    const { id } = useParams();
    const navigate = useNavigate();
    const dispatch = useDispatch();
    const currencySymbol = frontSetting?.value?.currency_symbol || "$";

    const [loading, setLoading] = useState(true);
    const [ledger, setLedger] = useState(null);
    const [pageError, setPageError] = useState("");
    const [activeTab, setActiveTab] = useState("purchases");

    // Opening Balance Modal
    const [showObModal, setShowObModal] = useState(false);
    const [obAmount, setObAmount] = useState("0");
    const [obType, setObType] = useState("payable");
    const [obDate, setObDate] = useState("");
    const [obNotes, setObNotes] = useState("");
    const [obSaving, setObSaving] = useState(false);
    const [obError, setObError] = useState("");

    // Payment Modal
    const [showPayModal, setShowPayModal] = useState(false);
    const [payAmount, setPayAmount] = useState("");
    const [payDate, setPayDate] = useState(new Date().toISOString().slice(0, 10));
    const [payMethod, setPayMethod] = useState("");
    const [payRef, setPayRef] = useState("");
    const [payNotes, setPayNotes] = useState("");
    const [payAllocMap, setPayAllocMap] = useState({});
    const [payObAlloc, setPayObAlloc] = useState("");
    const [paySaving, setPaySaving] = useState(false);
    const [payError, setPayError] = useState("");

    // Apply Credit Modal
    const [showCreditModal, setShowCreditModal] = useState(false);
    const [creditSource, setCreditSource] = useState("");
    const [creditAllocMap, setCreditAllocMap] = useState({});
    const [creditObAlloc, setCreditObAlloc] = useState("");
    const [creditNotes, setCreditNotes] = useState("");
    const [creditSaving, setCreditSaving] = useState(false);
    const [creditError, setCreditError] = useState("");

    // Reversal Modal
    const [reverseTarget, setReverseTarget] = useState(null);
    const [reverseNotes, setReverseNotes] = useState("");
    const [reverseSaving, setReverseSaving] = useState(false);
    const [reverseError, setReverseError] = useState("");

    const canEditSupplier = getPermission(allConfigData?.permissions, Permissions.EDIT_SUPPLIERS);
    const canTransact =
        getPermission(allConfigData?.permissions, Permissions.CREATE_PURCHASES) ||
        getPermission(allConfigData?.permissions, Permissions.EDIT_PURCHASES);

    const loadLedger = useCallback(async () => {
        if (!id) return;
        setLoading(true);
        setPageError("");
        try {
            const data = await fetchSupplierLedger(id);
            setLedger(data);
        } catch (err) {
            setPageError(err?.response?.data?.message || "Failed to load supplier ledger.");
        } finally {
            setLoading(false);
        }
    }, [id]);

    const normalizedPaymentMethods = Array.isArray(paymentMethods)
        ? paymentMethods
        : Array.isArray(paymentMethods?.data)
        ? paymentMethods.data
        : [];

    useEffect(() => {
        if (normalizedPaymentMethods.length === 0) {
            fetchPaymentMethods();
        }
        loadLedger();
    }, [loadLedger]);

    useEffect(() => {
        if (normalizedPaymentMethods.length > 0 && !payMethod) {
            const first = normalizedPaymentMethods[0];
            setPayMethod(String(first.id || first.attributes?.id || ""));
        }
    }, [normalizedPaymentMethods, payMethod]);

    const supplier = ledger?.supplier || {};
    const summary = ledger?.summary || {};
    const purchaseBreakdown = Object.values(summary?.purchase_breakdown || {}).sort(
        (a, b) => b.purchase_id - a.purchase_id
    );
    const openPurchases = ledger?.open_purchases || [];
    const payments = ledger?.payments || [];
    const allocations = ledger?.allocations || [];

    const creditSources = [];
    if (Number(summary?.available_credit_sources?.opening_advance || 0) > 0.009) {
        creditSources.push({
            key: "opening_advance",
            source_type: "opening_advance",
            available: Number(summary.available_credit_sources.opening_advance),
            label: `Opening Advance (${money(allConfigData, currencySymbol, summary.available_credit_sources.opening_advance)} avail)`,
        });
    }
    (summary?.available_credit_sources?.payments || []).forEach((p) => {
        creditSources.push({
            key: `payment:${p.payment_id}`,
            source_type: "payment",
            payment_id: p.payment_id,
            available: Number(p.available_amount || 0),
            label: `Unallocated Payment ${p.reference || "#" + p.payment_id} (${money(allConfigData, currencySymbol, p.available_amount)} avail)`,
        });
    });
    (summary?.available_credit_sources?.returns || []).forEach((r) => {
        creditSources.push({
            key: `return:${r.purchase_return_id}`,
            source_type: "return_credit",
            purchase_return_id: r.purchase_return_id,
            available: Number(r.available_amount || 0),
            label: `Return Credit ${r.reference || "#" + r.purchase_return_id} (${money(allConfigData, currencySymbol, r.available_amount)} avail)`,
        });
    });

    const openOpeningBalanceModal = () => {
        setObAmount(String(supplier?.opening_balance ?? 0));
        setObType(supplier?.opening_balance_type || "payable");
        setObDate(supplier?.opening_balance_date || "");
        setObNotes(supplier?.opening_balance_notes || "");
        setObError("");
        setShowObModal(true);
    };

    const handleSaveOpeningBalance = async (e) => {
        e.preventDefault();
        setObSaving(true);
        setObError("");
        try {
            await updateSupplierOpeningBalance(id, {
                opening_balance: Number(obAmount || 0),
                opening_balance_type: obType,
                opening_balance_date: obDate || null,
                opening_balance_notes: obNotes.trim() || null,
            });
            dispatch(addToast({ text: "Supplier opening balance updated." }));
            setShowObModal(false);
            await loadLedger();
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to update opening balance.";
            setObError(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setObSaving(false);
        }
    };

    const openPaymentModal = (preselectedPurchaseId = null) => {
        const initAlloc = {};
        if (preselectedPurchaseId) {
            const target = openPurchases.find((p) => Number(p.purchase_id) === Number(preselectedPurchaseId));
            if (target) {
                initAlloc[target.purchase_id] = String(Number(target.due_amount).toFixed(2));
                setPayAmount(String(Number(target.due_amount).toFixed(2)));
            } else {
                setPayAmount("");
            }
        } else {
            const defaultAmt = Number(summary?.statement_balance || 0) > 0 ? Number(summary.statement_balance).toFixed(2) : "";
            setPayAmount(defaultAmt);
        }
        setPayAllocMap(initAlloc);
        setPayObAlloc("");
        setPayRef("");
        setPayNotes("");
        setPayError("");
        setShowPayModal(true);
    };

    const handleSavePayment = async (e) => {
        e.preventDefault();
        const amt = Number(payAmount);
        if (!Number.isFinite(amt) || amt <= 0) {
            setPayError("Payment amount must be greater than zero.");
            return;
        }
        const allocRows = [];
        Object.entries(payAllocMap).forEach(([pid, val]) => {
            const v = Number(val);
            if (Number.isFinite(v) && v > 0.009) {
                allocRows.push({ target_type: "purchase", purchase_id: Number(pid), amount: Number(v.toFixed(2)) });
            }
        });
        const obAllocNum = Number(payObAlloc);
        if (Number.isFinite(obAllocNum) && obAllocNum > 0.009) {
            allocRows.push({ target_type: "opening_payable", amount: Number(obAllocNum.toFixed(2)) });
        }

        const sumAlloc = allocRows.reduce((s, r) => s + r.amount, 0);
        if (sumAlloc > amt + 0.01) {
            setPayError("Total allocated amounts cannot exceed the cash payment amount.");
            return;
        }

        setPaySaving(true);
        setPayError("");
        try {
            await recordSupplierPayment(
                id,
                {
                    amount: Number(amt.toFixed(2)),
                    payment_date: payDate,
                    payment_type: payMethod ? Number(payMethod) : null,
                    reference: payRef.trim() || null,
                    notes: payNotes.trim() || null,
                    allocations: allocRows,
                },
                generateLedgerIdempotencyKey(`sledpay-${id}`)
            );
            dispatch(addToast({ text: "Supplier payment posted successfully." }));
            setShowPayModal(false);
            await loadLedger();
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to record payment.";
            setPayError(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setPaySaving(false);
        }
    };

    const openCreditModal = () => {
        setCreditSource(creditSources[0]?.key || "");
        setCreditAllocMap({});
        setCreditObAlloc("");
        setCreditNotes("");
        setCreditError("");
        setShowCreditModal(true);
    };

    const handleApplyCredit = async (e) => {
        e.preventDefault();
        const src = creditSources.find((s) => s.key === creditSource);
        if (!src) {
            setCreditError("Select a credit source.");
            return;
        }
        const allocRows = [];
        Object.entries(creditAllocMap).forEach(([pid, val]) => {
            const v = Number(val);
            if (Number.isFinite(v) && v > 0.009) {
                allocRows.push({ target_type: "purchase", purchase_id: Number(pid), amount: Number(v.toFixed(2)) });
            }
        });
        const obAllocNum = Number(creditObAlloc);
        if (Number.isFinite(obAllocNum) && obAllocNum > 0.009) {
            allocRows.push({ target_type: "opening_payable", amount: Number(obAllocNum.toFixed(2)) });
        }
        if (allocRows.length === 0) {
            setCreditError("Enter at least one allocation amount greater than zero.");
            return;
        }
        setCreditSaving(true);
        setCreditError("");
        try {
            await applySupplierCredit(
                id,
                {
                    source_type: src.source_type,
                    payment_id: src.payment_id || null,
                    purchase_return_id: src.purchase_return_id || null,
                    notes: creditNotes.trim() || null,
                    allocations: allocRows,
                },
                generateLedgerIdempotencyKey(`sledcred-${id}`)
            );
            dispatch(addToast({ text: "Supplier credit applied successfully." }));
            setShowCreditModal(false);
            await loadLedger();
        } catch (err) {
            const msg = err?.response?.data?.message || "Failed to apply supplier credit.";
            setCreditError(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setCreditSaving(false);
        }
    };

    const handleConfirmReverse = async (e) => {
        e.preventDefault();
        if (!reverseTarget) return;
        setReverseSaving(true);
        setReverseError("");
        try {
            if (reverseTarget.kind === "payment") {
                await reversePurchasePayment(
                    reverseTarget.id,
                    reverseNotes.trim(),
                    generateLedgerIdempotencyKey(`revp-${reverseTarget.id}`)
                );
                dispatch(addToast({ text: "Payment entry reversed." }));
            } else {
                await reversePurchaseAllocation(
                    reverseTarget.id,
                    reverseNotes.trim(),
                    generateLedgerIdempotencyKey(`reva-${reverseTarget.id}`)
                );
                dispatch(addToast({ text: "Settlement allocation reversed." }));
            }
            setReverseTarget(null);
            setReverseNotes("");
            await loadLedger();
        } catch (err) {
            const msg = err?.response?.data?.message || "Reversal rejected.";
            setReverseError(msg);
            dispatch(addToast({ text: msg, type: toastType.ERROR }));
        } finally {
            setReverseSaving(false);
        }
    };

    const stmtBal = Number(summary?.statement_balance || 0);
    const poStatusLabel = (st) => {
        if (Number(st) === 1) return { label: "Received", bg: "success" };
        if (Number(st) === 2) return { label: "Pending", bg: "warning" };
        return { label: "Ordered", bg: "info" };
    };

    return (
        <MasterLayout>
            <TabTitle title={`${placeholderText("supplier.title") || "Supplier"} Ledger`} />
            <HeaderTitle
                title={supplier?.name ? `${supplier.name} — Supplier Ledger` : "Supplier Ledger"}
                to="/user/suppliers"
            />

            {loading ? (
                <div className="card">
                    <div className="card-body d-flex justify-content-center py-5">
                        <Spinner animation="border" variant="primary" />
                    </div>
                </div>
            ) : pageError ? (
                <Alert variant="danger">{pageError}</Alert>
            ) : (
                <>
                    <div className="card mb-4">
                        <div className="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div>
                                <h4 className="mb-1 fw-bold">{supplier?.name}</h4>
                                <div className="text-muted small d-flex flex-wrap gap-3">
                                    <span>{supplier?.email || "—"}</span>
                                    <span>{supplier?.phone || "—"}</span>
                                    <span>{[supplier?.city, supplier?.country].filter(Boolean).join(", ") || "—"}</span>
                                </div>
                            </div>
                            <div className="d-flex flex-wrap gap-2">
                                {canEditSupplier ? (
                                    <Button variant="outline-secondary" size="sm" onClick={openOpeningBalanceModal}>
                                        Edit Opening Balance
                                    </Button>
                                ) : null}
                                {canTransact && creditSources.length > 0 ? (
                                    <Button variant="outline-info" size="sm" onClick={openCreditModal}>
                                        Apply Credit ({creditSources.length})
                                    </Button>
                                ) : null}
                                {canTransact ? (
                                    <Button variant="primary" size="sm" onClick={() => openPaymentModal()}>
                                        Record Payment / Advance
                                    </Button>
                                ) : null}
                                <Button
                                    variant="light"
                                    size="sm"
                                    onClick={() => navigate(`/user/report/suppliers/details/${id}`)}
                                >
                                    Supplier Report
                                </Button>
                            </div>
                        </div>
                    </div>

                    <div className="row g-3 mb-4">
                        <div className="col-12 col-sm-6 col-xl-3">
                            <div className="card h-100">
                                <div className="card-body">
                                    <div className="text-muted small">Net Statement Balance</div>
                                    <div className={`fs-4 fw-bold ${stmtBal > 0.009 ? "text-danger" : stmtBal < -0.009 ? "text-info" : "text-success"}`}>
                                        {money(allConfigData, currencySymbol, Math.abs(stmtBal))}
                                    </div>
                                    <div className="small text-muted">
                                        {stmtBal > 0.009
                                            ? "Payable to Supplier"
                                            : stmtBal < -0.009
                                            ? "Supplier Advance Credit"
                                            : "Settled"}
                                        {" · "}
                                        {Number(summary?.reconciliation_delta || 0) <= 0.01 ? (
                                            <Badge bg="success">Reconciled</Badge>
                                        ) : (
                                            <Badge bg="danger">Delta {summary?.reconciliation_delta}</Badge>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="col-12 col-sm-6 col-xl-3">
                            <div className="card h-100">
                                <div className="card-body">
                                    <div className="text-muted small">Opening Balance ({summary?.opening_balance_type || "payable"})</div>
                                    <div className="fs-4 fw-bold">
                                        {money(allConfigData, currencySymbol, summary?.opening_balance || 0)}
                                    </div>
                                    <div className="small text-muted">
                                        {summary?.opening_balance_type === "advance"
                                            ? `Avail Advance: ${money(allConfigData, currencySymbol, summary?.opening_advance_available || 0)}`
                                            : `Open Payable Due: ${money(allConfigData, currencySymbol, summary?.opening_payable_due || 0)}`}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="col-12 col-sm-6 col-xl-3">
                            <div className="card h-100">
                                <div className="card-body">
                                    <div className="text-muted small">Accrued Purchases / Returns</div>
                                    <div className="fs-5 fw-bold">
                                        {money(allConfigData, currencySymbol, summary?.purchases_accrued_total || 0)}
                                    </div>
                                    <div className="small text-muted">
                                        Completed Returns: {money(allConfigData, currencySymbol, summary?.returns_completed_total || 0)}
                                    </div>
                                    <div className="small text-muted">
                                        Received PO Due: {money(allConfigData, currencySymbol, summary?.total_po_due || 0)}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div className="col-12 col-sm-6 col-xl-3">
                            <div className="card h-100">
                                <div className="card-body">
                                    <div className="text-muted small">Cash & Available Credit</div>
                                    <div className="fs-5 fw-bold text-success">
                                        Paid: {money(allConfigData, currencySymbol, summary?.cash_paid_total || 0)}
                                    </div>
                                    <div className="small text-muted">
                                        Refunded: {money(allConfigData, currencySymbol, summary?.cash_refunded_total || 0)}
                                    </div>
                                    <div className="small text-info fw-semibold">
                                        Credit Pool: {money(allConfigData, currencySymbol, summary?.credit_available || 0)}
                                        {Number(summary?.deposit_held_on_open_orders || 0) > 0
                                            ? ` · Open-PO Deposit: ${money(allConfigData, currencySymbol, summary.deposit_held_on_open_orders)}`
                                            : ""}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="card">
                        <div className="card-body">
                            <Tabs activeKey={activeTab} onSelect={(k) => setActiveTab(k || "purchases")} className="mb-3">
                                <Tab eventKey="purchases" title={`Purchases (${purchaseBreakdown.length})`}>
                                    <div className="table-responsive">
                                        <Table hover bordered size="sm">
                                            <thead className="table-light">
                                                <tr>
                                                    <th>Reference</th>
                                                    <th>Date</th>
                                                    <th>Status</th>
                                                    <th className="text-end">Grand Total</th>
                                                    <th className="text-end">Cash Paid</th>
                                                    <th className="text-end">Return Credit</th>
                                                    <th className="text-end">Due</th>
                                                    <th className="text-end">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {purchaseBreakdown.length === 0 ? (
                                                    <tr>
                                                        <td colSpan="8" className="text-center text-muted py-4">
                                                            No purchases recorded for this supplier.
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    purchaseBreakdown.map((po) => {
                                                        const st = poStatusLabel(po.status);
                                                        return (
                                                            <tr key={po.purchase_id}>
                                                                <td className="fw-semibold">
                                                                    <a
                                                                        href={`#/user/purchases/detail/${po.purchase_id}`}
                                                                        onClick={(e) => {
                                                                            e.preventDefault();
                                                                            navigate(`/user/purchases/detail/${po.purchase_id}`);
                                                                        }}
                                                                    >
                                                                        {po.reference_code}
                                                                    </a>
                                                                </td>
                                                                <td>{po.date}</td>
                                                                <td>
                                                                    <Badge bg={st.bg}>{st.label}</Badge>
                                                                </td>
                                                                <td className="text-end">{money(allConfigData, currencySymbol, po.grand_total)}</td>
                                                                <td className="text-end text-success">{money(allConfigData, currencySymbol, po.paid_cash_amount)}</td>
                                                                <td className="text-end text-info">{money(allConfigData, currencySymbol, po.return_credit_amount)}</td>
                                                                <td className={`text-end fw-semibold ${po.due_amount > 0.009 ? "text-danger" : "text-success"}`}>
                                                                    {money(allConfigData, currencySymbol, po.due_amount)}
                                                                </td>
                                                                <td className="text-end">
                                                                    {canTransact && Number(po.due_amount) > 0.009 ? (
                                                                        <Button
                                                                            size="sm"
                                                                            variant="outline-primary"
                                                                            onClick={() => openPaymentModal(po.purchase_id)}
                                                                        >
                                                                            Pay
                                                                        </Button>
                                                                    ) : (
                                                                        <span className="text-muted small">—</span>
                                                                    )}
                                                                </td>
                                                            </tr>
                                                        );
                                                    })
                                                )}
                                            </tbody>
                                        </Table>
                                    </div>
                                </Tab>

                                <Tab eventKey="payments" title={`Payments & Refunds (${payments.length})`}>
                                    <div className="table-responsive">
                                        <Table hover bordered size="sm">
                                            <thead className="table-light">
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Reference</th>
                                                    <th>Type</th>
                                                    <th>Method</th>
                                                    <th className="text-end">Amount</th>
                                                    <th className="text-end">Allocated</th>
                                                    <th className="text-end">Unallocated</th>
                                                    <th>Status</th>
                                                    <th>Notes</th>
                                                    <th className="text-end">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {payments.length === 0 ? (
                                                    <tr>
                                                        <td colSpan="10" className="text-center text-muted py-4">
                                                            No payment or refund ledger entries yet.
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    payments.map((p) => (
                                                        <tr key={p.id}>
                                                            <td>{p.payment_date}</td>
                                                            <td className="fw-semibold">{p.reference}</td>
                                                            <td className="text-capitalize">{p.entry_type}</td>
                                                            <td>{p.payment_method_name || "—"}</td>
                                                            <td className="text-end fw-semibold">{money(allConfigData, currencySymbol, p.amount)}</td>
                                                            <td className="text-end">{money(allConfigData, currencySymbol, p.allocated_amount)}</td>
                                                            <td className="text-end">{money(allConfigData, currencySymbol, p.unallocated_amount)}</td>
                                                            <td>
                                                                <Badge bg={p.status === "posted" ? "success" : "secondary"}>
                                                                    {p.status}
                                                                </Badge>
                                                            </td>
                                                            <td>{p.notes || (p.purchase_return_reference ? `Return ${p.purchase_return_reference}` : "—")}</td>
                                                            <td className="text-end">
                                                                {canTransact && p.status === "posted" && p.entry_type !== "reversal" ? (
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline-danger"
                                                                        onClick={() => {
                                                                            setReverseTarget({ kind: "payment", id: p.id, label: p.reference });
                                                                            setReverseNotes("");
                                                                            setReverseError("");
                                                                        }}
                                                                    >
                                                                        Reverse
                                                                    </Button>
                                                                ) : (
                                                                    <span className="text-muted small">—</span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </Table>
                                    </div>
                                </Tab>

                                <Tab eventKey="allocations" title={`Allocations (${allocations.length})`}>
                                    <div className="table-responsive">
                                        <Table hover bordered size="sm">
                                            <thead className="table-light">
                                                <tr>
                                                    <th>Source Type</th>
                                                    <th>Source Ref</th>
                                                    <th>Target</th>
                                                    <th>Target Ref</th>
                                                    <th className="text-end">Amount</th>
                                                    <th>Status</th>
                                                    <th>Notes</th>
                                                    <th className="text-end">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {allocations.length === 0 ? (
                                                    <tr>
                                                        <td colSpan="8" className="text-center text-muted py-4">
                                                            No settlement allocations recorded.
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    allocations.map((a) => (
                                                        <tr key={a.id}>
                                                            <td className="text-capitalize">{String(a.allocation_type || "").replace("_", " ")}</td>
                                                            <td>{a.payment_reference || a.purchase_return_reference || "Opening Advance"}</td>
                                                            <td className="text-capitalize">{String(a.target_type || "").replace("_", " ")}</td>
                                                            <td>{a.purchase_reference || (a.target_type === "opening_payable" ? "Opening Payable" : "—")}</td>
                                                            <td className="text-end fw-semibold">{money(allConfigData, currencySymbol, a.amount)}</td>
                                                            <td>
                                                                <Badge bg={a.status === "posted" ? "success" : "secondary"}>
                                                                    {a.status}
                                                                </Badge>
                                                            </td>
                                                            <td>{a.notes || "—"}</td>
                                                            <td className="text-end">
                                                                {canTransact && a.status === "posted" && a.allocation_type !== "reversal" ? (
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline-danger"
                                                                        onClick={() => {
                                                                            setReverseTarget({
                                                                                kind: "allocation",
                                                                                id: a.id,
                                                                                label: `${a.purchase_reference || "Opening Payable"} (${money(allConfigData, currencySymbol, a.amount)})`,
                                                                            });
                                                                            setReverseNotes("");
                                                                            setReverseError("");
                                                                        }}
                                                                    >
                                                                        Reverse
                                                                    </Button>
                                                                ) : (
                                                                    <span className="text-muted small">—</span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </Table>
                                    </div>
                                </Tab>
                            </Tabs>
                        </div>
                    </div>
                </>
            )}

            {/* Opening Balance Modal */}
            <Modal show={showObModal} onHide={() => setShowObModal(false)} centered>
                <Modal.Header closeButton>
                    <Modal.Title className="fs-5 fw-bold">Edit Supplier Opening Balance</Modal.Title>
                </Modal.Header>
                <Form onSubmit={handleSaveOpeningBalance}>
                    <Modal.Body>
                        {obError ? <Alert variant="danger">{obError}</Alert> : null}
                        <Form.Group className="mb-3">
                            <Form.Label>Opening Balance Type</Form.Label>
                            <Form.Select value={obType} onChange={(e) => setObType(e.target.value)}>
                                <option value="payable">Payable (We owe supplier)</option>
                                <option value="advance">Advance (Supplier owes credit to us)</option>
                            </Form.Select>
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Amount</Form.Label>
                            <Form.Control
                                type="number"
                                step="0.01"
                                min="0"
                                value={obAmount}
                                onChange={(e) => setObAmount(e.target.value)}
                                required
                            />
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Effective Date</Form.Label>
                            <Form.Control type="date" value={obDate} onChange={(e) => setObDate(e.target.value)} />
                        </Form.Group>
                        <Form.Group>
                            <Form.Label>Notes</Form.Label>
                            <Form.Control
                                as="textarea"
                                rows={2}
                                value={obNotes}
                                onChange={(e) => setObNotes(e.target.value)}
                                placeholder="Opening balance reference or memo"
                            />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowObModal(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="primary" disabled={obSaving}>
                            {obSaving ? "Saving..." : "Save Opening Balance"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            {/* Record Cash Payment Modal */}
            <Modal show={showPayModal} onHide={() => setShowPayModal(false)} size="lg" centered scrollable>
                <Modal.Header closeButton>
                    <Modal.Title className="fs-5 fw-bold">Record Supplier Payment / Advance</Modal.Title>
                </Modal.Header>
                <Form onSubmit={handleSavePayment}>
                    <Modal.Body>
                        {payError ? <Alert variant="danger">{payError}</Alert> : null}
                        <div className="row g-3 mb-3">
                            <div className="col-md-4 col-12">
                                <Form.Label>Cash Amount Paid</Form.Label>
                                <Form.Control
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={payAmount}
                                    onChange={(e) => setPayAmount(e.target.value)}
                                    required
                                />
                            </div>
                            <div className="col-md-4 col-12">
                                <Form.Label>Payment Date</Form.Label>
                                <Form.Control type="date" value={payDate} onChange={(e) => setPayDate(e.target.value)} required />
                            </div>
                            <div className="col-md-4 col-12">
                                <Form.Label>Payment Method</Form.Label>
                                <Form.Select value={payMethod} onChange={(e) => setPayMethod(e.target.value)}>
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
                            <div className="col-md-6 col-12">
                                <Form.Label>Reference (Optional)</Form.Label>
                                <Form.Control
                                    type="text"
                                    value={payRef}
                                    onChange={(e) => setPayRef(e.target.value)}
                                    placeholder="Auto-generated SPAY reference if blank"
                                />
                            </div>
                            <div className="col-md-6 col-12">
                                <Form.Label>Notes (Optional)</Form.Label>
                                <Form.Control type="text" value={payNotes} onChange={(e) => setPayNotes(e.target.value)} />
                            </div>
                        </div>

                        <h6 className="fw-bold mb-2">Allocate to Open Payables (Unallocated remainder stays as Advance Credit)</h6>
                        <div className="table-responsive">
                            <Table size="sm" bordered className="mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Target</th>
                                        <th className="text-end">Remaining Due</th>
                                        <th style={{ width: "160px" }}>Allocate Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {Number(summary?.opening_payable_due || 0) > 0.009 ? (
                                        <tr>
                                            <td className="fw-semibold">Opening Payable</td>
                                            <td className="text-end">{money(allConfigData, currencySymbol, summary.opening_payable_due)}</td>
                                            <td>
                                                <Form.Control
                                                    type="number"
                                                    size="sm"
                                                    step="0.01"
                                                    min="0"
                                                    max={summary.opening_payable_due}
                                                    value={payObAlloc}
                                                    onChange={(e) => setPayObAlloc(e.target.value)}
                                                />
                                            </td>
                                        </tr>
                                    ) : null}
                                    {openPurchases.map((po) => (
                                        <tr key={po.purchase_id}>
                                            <td>
                                                {po.reference_code} <span className="text-muted small">({po.date})</span>
                                            </td>
                                            <td className="text-end">{money(allConfigData, currencySymbol, po.due_amount)}</td>
                                            <td>
                                                <Form.Control
                                                    type="number"
                                                    size="sm"
                                                    step="0.01"
                                                    min="0"
                                                    max={po.due_amount}
                                                    value={payAllocMap[po.purchase_id] ?? ""}
                                                    onChange={(e) =>
                                                        setPayAllocMap((prev) => ({ ...prev, [po.purchase_id]: e.target.value }))
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                    {openPurchases.length === 0 && Number(summary?.opening_payable_due || 0) <= 0.009 ? (
                                        <tr>
                                            <td colSpan="3" className="text-center text-muted py-2">
                                                No open payables — entire payment will be stored as available advance credit.
                                            </td>
                                        </tr>
                                    ) : null}
                                </tbody>
                            </Table>
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowPayModal(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="primary" disabled={paySaving}>
                            {paySaving ? "Posting..." : "Post Payment"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            {/* Apply Credit Modal */}
            <Modal show={showCreditModal} onHide={() => setShowCreditModal(false)} size="lg" centered scrollable>
                <Modal.Header closeButton>
                    <Modal.Title className="fs-5 fw-bold">Apply Available Supplier Credit</Modal.Title>
                </Modal.Header>
                <Form onSubmit={handleApplyCredit}>
                    <Modal.Body>
                        {creditError ? <Alert variant="danger">{creditError}</Alert> : null}
                        <Form.Group className="mb-3">
                            <Form.Label>Credit Source</Form.Label>
                            <Form.Select value={creditSource} onChange={(e) => setCreditSource(e.target.value)} required>
                                <option value="">Select source...</option>
                                {creditSources.map((src) => (
                                    <option key={src.key} value={src.key}>
                                        {src.label}
                                    </option>
                                ))}
                            </Form.Select>
                        </Form.Group>
                        <Form.Group className="mb-3">
                            <Form.Label>Notes (Optional)</Form.Label>
                            <Form.Control type="text" value={creditNotes} onChange={(e) => setCreditNotes(e.target.value)} />
                        </Form.Group>

                        <div className="table-responsive">
                            <Table size="sm" bordered className="mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>Target</th>
                                        <th className="text-end">Remaining Due</th>
                                        <th style={{ width: "160px" }}>Apply Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {Number(summary?.opening_payable_due || 0) > 0.009 ? (
                                        <tr>
                                            <td className="fw-semibold">Opening Payable</td>
                                            <td className="text-end">{money(allConfigData, currencySymbol, summary.opening_payable_due)}</td>
                                            <td>
                                                <Form.Control
                                                    type="number"
                                                    size="sm"
                                                    step="0.01"
                                                    min="0"
                                                    max={summary.opening_payable_due}
                                                    value={creditObAlloc}
                                                    onChange={(e) => setCreditObAlloc(e.target.value)}
                                                />
                                            </td>
                                        </tr>
                                    ) : null}
                                    {openPurchases.map((po) => (
                                        <tr key={po.purchase_id}>
                                            <td>
                                                {po.reference_code} <span className="text-muted small">({po.date})</span>
                                            </td>
                                            <td className="text-end">{money(allConfigData, currencySymbol, po.due_amount)}</td>
                                            <td>
                                                <Form.Control
                                                    type="number"
                                                    size="sm"
                                                    step="0.01"
                                                    min="0"
                                                    max={po.due_amount}
                                                    value={creditAllocMap[po.purchase_id] ?? ""}
                                                    onChange={(e) =>
                                                        setCreditAllocMap((prev) => ({ ...prev, [po.purchase_id]: e.target.value }))
                                                    }
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        </div>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setShowCreditModal(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="primary" disabled={creditSaving}>
                            {creditSaving ? "Applying..." : "Apply Credit"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>

            {/* Reversal Confirmation Modal */}
            <Modal show={Boolean(reverseTarget)} onHide={() => setReverseTarget(null)} centered>
                <Modal.Header closeButton>
                    <Modal.Title className="fs-5 fw-bold text-danger">
                        Reverse {reverseTarget?.kind === "payment" ? "Payment / Refund" : "Allocation"}
                    </Modal.Title>
                </Modal.Header>
                <Form onSubmit={handleConfirmReverse}>
                    <Modal.Body>
                        {reverseError ? <Alert variant="danger">{reverseError}</Alert> : null}
                        <p className="mb-3">
                            Confirm non-destructive reversal of <strong>{reverseTarget?.label}</strong>? An offsetting reversal record will be written to preserve full audit history.
                        </p>
                        <Form.Group>
                            <Form.Label>Reversal Reason / Notes</Form.Label>
                            <Form.Control
                                type="text"
                                value={reverseNotes}
                                onChange={(e) => setReverseNotes(e.target.value)}
                                placeholder="Reason for reversal"
                            />
                        </Form.Group>
                    </Modal.Body>
                    <Modal.Footer>
                        <Button variant="secondary" onClick={() => setReverseTarget(null)}>
                            Cancel
                        </Button>
                        <Button type="submit" variant="danger" disabled={reverseSaving}>
                            {reverseSaving ? "Reversing..." : "Confirm Reversal"}
                        </Button>
                    </Modal.Footer>
                </Form>
            </Modal>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { frontSetting, allConfigData, paymentMethods } = state;
    return { frontSetting, allConfigData, paymentMethods };
};

export default connect(mapStateToProps, { fetchPaymentMethods })(SupplierLedger);
