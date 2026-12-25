import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Alert, Badge, Button, Form, Modal, Spinner, Table } from 'react-bootstrap';
import { useDispatch, useSelector } from 'react-redux';
import moment from 'moment';
import DenominationCounter from './DenominationCounter';
import {
    fetchCashDrawerReports,
    fetchDenominations,
    fetchPosShiftDetail,
    fetchPosShifts,
    fetchPosTerminals,
    reconcilePosShift,
} from '../../store/action/cashDrawerAction';
import { fetchUsers } from '../../store/action/userAction';
import { addToast } from '../../store/action/toastAction';
import {
    formatMoneyAmount,
    resolveCashDrawerPermissions,
    toMinorUnits,
} from '../../frontend/shared/cashDrawerSettings';
import './CashDrawer.css';

const STATUS_BADGES = {
    open: { bg: 'primary', label: 'Open' },
    closed_pending_review: { bg: 'warning', label: 'Pending Review' },
    reconciled: { bg: 'success', label: 'Reconciled' },
    disputed: { bg: 'danger', label: 'Disputed' },
};

const ShiftReconciliationView = () => {
    const dispatch = useDispatch();
    const { allConfigData, frontSetting, loginUser, users, stores } = useSelector((state) => state);
    const perms = useMemo(
        () => resolveCashDrawerPermissions(allConfigData),
        [allConfigData]
    );
    const currentUserId = loginUser?.id || allConfigData?.user?.id || null;
    const defaultCurrencySymbol = frontSetting?.value?.currency_symbol || '';
    const safeUsers = useMemo(() => (Array.isArray(users) ? users : []), [users]);
    const safeStores = useMemo(() => (Array.isArray(stores) ? stores : []), [stores]);

    const [shifts, setShifts] = useState([]);
    const [shiftsPage, setShiftsPage] = useState(1);
    const [shiftsLastPage, setShiftsLastPage] = useState(1);
    const [shiftsTotal, setShiftsTotal] = useState(0);
    const [terminals, setTerminals] = useState([]);
    const [statusFilter, setStatusFilter] = useState('');
    const [cashierFilter, setCashierFilter] = useState('');
    const [terminalFilter, setTerminalFilter] = useState('');
    const [storeFilter, setStoreFilter] = useState('');
    const [reportSection, setReportSection] = useState('shifts');
    const [movementTypeFilter, setMovementTypeFilter] = useState('');
    const [denomTypeFilter, setDenomTypeFilter] = useState('');
    const [startDate, setStartDate] = useState('');
    const [endDate, setEndDate] = useState('');
    const [movementsPage, setMovementsPage] = useState(1);
    const [reconcilePage, setReconcilePage] = useState(1);
    const [expandedReconcileId, setExpandedReconcileId] = useState(null);
    const [drawerReport, setDrawerReport] = useState(null);
    const [loadingReport, setLoadingReport] = useState(false);
    const [loadingList, setLoadingList] = useState(false);
    const [listError, setListError] = useState('');

    const [selectedShift, setSelectedShift] = useState(null);
    const [loadingDetail, setLoadingDetail] = useState(false);
    const [showDetailModal, setShowDetailModal] = useState(false);

    const [denominations, setDenominations] = useState([]);
    const [showRecount, setShowRecount] = useState(false);
    const [recountQuantities, setRecountQuantities] = useState({});
    const [recountPayload, setRecountPayload] = useState([]);
    const [decisionStatus, setDecisionStatus] = useState('reconciled');
    const [approvalNotes, setApprovalNotes] = useState('');
    const [reconcileError, setReconcileError] = useState('');
    const [isReconciling, setIsReconciling] = useState(false);

    const loadShifts = useCallback(async () => {
        setLoadingList(true);
        setListError('');
        const res = await fetchPosShifts({
            status: statusFilter || undefined,
            cashier_id: cashierFilter || undefined,
            terminal_id: terminalFilter || undefined,
            store_id: storeFilter || undefined,
            start_date: startDate || undefined,
            end_date: endDate || undefined,
            page: shiftsPage,
            'page[size]': 15,
        });
        setLoadingList(false);

        if (res.ok) {
            const rows = Array.isArray(res.data?.data)
                ? res.data.data
                : Array.isArray(res.data)
                ? res.data
                : [];
            setShifts(rows);
            setShiftsLastPage(Number(res.data?.last_page) || 1);
            setShiftsTotal(Number(res.data?.total) || rows.length);
        } else {
            setListError(res.message || 'Unable to load POS shifts.');
        }

        if (typeof fetchCashDrawerReports === 'function') {
            setLoadingReport(true);
            const repRes = await fetchCashDrawerReports({
                status: statusFilter || undefined,
                user_id: cashierFilter || undefined,
                terminal_id: terminalFilter || undefined,
                store_id: storeFilter || undefined,
                start_date: startDate || undefined,
                end_date: endDate || undefined,
                movement_type: movementTypeFilter || undefined,
                denomination_type: denomTypeFilter || undefined,
                movements_page: movementsPage,
            });
            setLoadingReport(false);
            if (repRes.ok && repRes.data) {
                setDrawerReport(repRes.data);
            }
        }
    }, [
        statusFilter,
        cashierFilter,
        terminalFilter,
        storeFilter,
        startDate,
        endDate,
        shiftsPage,
        movementTypeFilter,
        denomTypeFilter,
        movementsPage,
    ]);

    useEffect(() => {
        loadShifts();
    }, [loadShifts]);

    useEffect(() => {
        fetchDenominations({ active_only: true }).then((res) => {
            if (res.ok && Array.isArray(res.data?.denominations)) {
                setDenominations(res.data.denominations);
            }
        });
        if (typeof fetchPosTerminals === 'function') {
            fetchPosTerminals().then((res) => {
                if (res.ok && Array.isArray(res.data)) {
                    setTerminals(res.data);
                }
            });
        }
        if (perms.canViewAllShifts && safeUsers.length === 0) {
            try {
                dispatch(fetchUsers({}, false));
            } catch (e) {
                // ignore if mocked store lacks reducer
            }
        }
    }, [dispatch, perms.canViewAllShifts]);

    const handleOpenDetail = async (shiftRow) => {
        setShowDetailModal(true);
        setLoadingDetail(true);
        setReconcileError('');
        setApprovalNotes('');
        setDecisionStatus('reconciled');
        setShowRecount(false);
        setRecountQuantities({});
        setRecountPayload([]);

        const res = await fetchPosShiftDetail(shiftRow.id);
        setLoadingDetail(false);
        if (res.ok && res.data) {
            setSelectedShift(res.data);
        } else {
            setSelectedShift(shiftRow);
            setReconcileError(res.message || 'Failed to load full shift details.');
        }
    };

    const isSelfAssignedShift =
        selectedShift &&
        currentUserId !== null &&
        Number(selectedShift.assigned_cashier_id) === Number(currentUserId);
    const selfApprovalBlocked = Boolean(isSelfAssignedShift && !perms.isAdminOrOwner);
    const isDisputedShift = selectedShift?.status === 'disputed';
    const sameDisputerBlocked = Boolean(
        isDisputedShift &&
            !perms.isAdminOrOwner &&
            currentUserId !== null &&
            Number(selectedShift?.approved_by_user_id) === Number(currentUserId)
    );

    const canSubmitReconciliation = Boolean(
        perms.canApproveReconciliation &&
            selectedShift &&
            selectedShift.status !== 'open' &&
            selectedShift.status !== 'reconciled' &&
            !selfApprovalBlocked &&
            !sameDisputerBlocked
    );

    const handleReconcileSubmit = async (e) => {
        e.preventDefault();
        if (!canSubmitReconciliation || isReconciling) return;

        if (approvalNotes.trim().length < 3) {
            setReconcileError('Approval or dispute notes (min 3 characters) are required.');
            return;
        }

        setIsReconciling(true);
        setReconcileError('');

        const payload = {
            status: isDisputedShift ? 'reconciled' : decisionStatus,
            approval_notes: approvalNotes.trim(),
        };
        if (isDisputedShift) {
            payload.resolve_dispute = true;
        } else if (showRecount && recountPayload.length > 0) {
            payload.recount_denominations = recountPayload;
        }

        const res = await reconcilePosShift(selectedShift.id, payload);
        setIsReconciling(false);

        if (res.ok) {
            dispatch(
                addToast({
                    text: res.message || 'Shift reconciliation updated.',
                })
            );
            setShowDetailModal(false);
            loadShifts();
        } else {
            setReconcileError(res.message || 'Failed to update reconciliation.');
        }
    };

    return (
        <div className="sm-cd-wrapper" data-testid="shift-reconciliation-view">
            <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h4 className="mb-1 fw-bold">Cash Drawer Shifts &amp; Reconciliation</h4>
                    <p className="text-muted small mb-0">
                        {perms.canViewAllShifts
                            ? 'Inspect cashier register shifts, physical counts, variances, and approve reconciliations.'
                            : 'Viewing your own cash drawer shifts and closing summaries.'}
                    </p>
                </div>

                <div className="d-flex flex-wrap align-items-center gap-2">
                    {safeStores.length > 1 && (
                        <Form.Select
                            aria-label="Filter shifts by store"
                            size="sm"
                            style={{ width: 'auto' }}
                            value={storeFilter}
                            onChange={(e) => {
                                setStoreFilter(e.target.value);
                                setShiftsPage(1);
                                setMovementsPage(1);
                                setReconcilePage(1);
                            }}
                        >
                            <option value="">Active Store</option>
                            {safeStores.map((st) => (
                                <option key={st.id} value={String(st.id)}>
                                    {st?.attributes?.name || st?.name || `Store #${st.id}`}
                                </option>
                            ))}
                        </Form.Select>
                    )}
                    {perms.canViewAllShifts && safeUsers.length > 0 && (
                        <Form.Select
                            aria-label="Filter shifts by cashier"
                            size="sm"
                            style={{ width: 'auto' }}
                            value={cashierFilter}
                            onChange={(e) => {
                                setCashierFilter(e.target.value);
                                setShiftsPage(1);
                                setMovementsPage(1);
                                setReconcilePage(1);
                            }}
                        >
                            <option value="">All Cashiers</option>
                            {safeUsers.map((u) => (
                                <option key={u.id} value={String(u.id)}>
                                    {`${u?.attributes?.first_name || u?.first_name || ''} ${u?.attributes?.last_name || u?.last_name || ''}`.trim() || `User #${u.id}`}
                                </option>
                            ))}
                        </Form.Select>
                    )}
                    {terminals.length > 0 && (
                        <Form.Select
                            aria-label="Filter shifts by register"
                            size="sm"
                            style={{ width: 'auto' }}
                            value={terminalFilter}
                            onChange={(e) => {
                                setTerminalFilter(e.target.value);
                                setShiftsPage(1);
                                setMovementsPage(1);
                                setReconcilePage(1);
                            }}
                        >
                            <option value="">All Registers</option>
                            {terminals.map((t) => (
                                <option key={t.id} value={String(t.id)}>
                                    {t.name}
                                </option>
                            ))}
                        </Form.Select>
                    )}
                    <Form.Control
                        type="date"
                        aria-label="Filter shifts from date"
                        size="sm"
                        style={{ width: 'auto' }}
                        value={startDate}
                        onChange={(e) => {
                            setStartDate(e.target.value);
                            setShiftsPage(1);
                            setMovementsPage(1);
                            setReconcilePage(1);
                        }}
                    />
                    <Form.Control
                        type="date"
                        aria-label="Filter shifts to date"
                        size="sm"
                        style={{ width: 'auto' }}
                        value={endDate}
                        onChange={(e) => {
                            setEndDate(e.target.value);
                            setShiftsPage(1);
                            setMovementsPage(1);
                            setReconcilePage(1);
                        }}
                    />
                    <Form.Select
                        aria-label="Filter shifts by status"
                        size="sm"
                        style={{ width: 'auto' }}
                        value={statusFilter}
                        onChange={(e) => {
                            setStatusFilter(e.target.value);
                            setShiftsPage(1);
                            setMovementsPage(1);
                            setReconcilePage(1);
                        }}
                    >
                        <option value="">All Statuses</option>
                        <option value="open">Open</option>
                        <option value="closed_pending_review">Closed — Pending Review</option>
                        <option value="reconciled">Reconciled</option>
                        <option value="disputed">Disputed</option>
                    </Form.Select>
                    <Button
                        size="sm"
                        variant="outline-secondary"
                        onClick={loadShifts}
                        disabled={loadingList || loadingReport}
                    >
                        Refresh
                    </Button>
                </div>
            </div>

            {drawerReport?.overview && (
                <div className="mb-3" data-testid="cash-drawer-overview">
                    {drawerReport.overview.blind_closing ? (
                        <Alert variant="info" className="mb-0 py-2 small">
                            Blind closing is active: expected cash balances, drawer totals, and variances are hidden for non-supervisor roles.
                        </Alert>
                    ) : (
                        <div className="row g-2">
                            {[
                                { label: 'Opening Cash', val: drawerReport.overview.opening_cash, cls: 'bg-light' },
                                { label: 'Cash Sales', val: drawerReport.overview.cash_sales, cls: 'bg-light-success' },
                                { label: 'Cash Refunds', val: drawerReport.overview.cash_refunds, cls: 'bg-light-warning' },
                                { label: 'Cash In / Out', val: `${formatMoneyAmount(drawerReport.overview.cash_in || 0, defaultCurrencySymbol)} / ${formatMoneyAmount(drawerReport.overview.cash_out || 0, defaultCurrencySymbol)}`, raw: true, cls: 'bg-light-info' },
                                { label: 'Expected Cash', val: drawerReport.overview.expected_cash, cls: 'bg-light-primary' },
                                { label: 'Actual / Variance', val: `${formatMoneyAmount(drawerReport.overview.actual_cash || 0, defaultCurrencySymbol)} (${Number(drawerReport.overview.variance || 0) >= 0 ? '+' : ''}${formatMoneyAmount(drawerReport.overview.variance || 0, defaultCurrencySymbol)})`, raw: true, cls: Number(drawerReport.overview.variance || 0) < 0 ? 'bg-light-danger' : 'bg-light' },
                            ].map((kpi, idx) => (
                                <div key={idx} className="col-6 col-md-4 col-xl-2">
                                    <div className={`p-2 rounded border h-100 ${kpi.cls}`}>
                                        <div className="text-muted small">{kpi.label}</div>
                                        <div className="fw-bold mt-1 small">
                                            {kpi.raw ? kpi.val : formatMoneyAmount(kpi.val || 0, defaultCurrencySymbol)}
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            <div className="btn-group btn-group-sm mb-3 flex-wrap" role="group" aria-label="Cash Drawer Report Sections">
                {[
                    { key: 'shifts', label: 'Shift History' },
                    { key: 'movements', label: 'Cash Movement Ledger' },
                    { key: 'denominations', label: 'Denomination Reports' },
                    { key: 'reconciliation', label: 'Reconciliation & Disputes' },
                ].map((tab) => (
                    <Button
                        key={tab.key}
                        size="sm"
                        variant={reportSection === tab.key ? 'primary' : 'outline-secondary'}
                        onClick={() => setReportSection(tab.key)}
                    >
                        {tab.label}
                    </Button>
                ))}
            </div>

            {listError && <Alert variant="danger">{listError}</Alert>}

            {reportSection === 'movements' && (
                <div data-testid="cash-drawer-movements-section" className="mb-3">
                    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h6 className="fw-bold mb-0">Cash Movement Ledger</h6>
                        <Form.Select
                            size="sm"
                            style={{ width: 'auto' }}
                            value={movementTypeFilter}
                            onChange={(e) => {
                                setMovementTypeFilter(e.target.value);
                                setMovementsPage(1);
                            }}
                        >
                            <option value="">All Movement Types</option>
                            <option value="opening_float">Opening Float</option>
                            <option value="sale_cash">Cash Sale</option>
                            <option value="refund_cash">Cash Refund</option>
                            <option value="cash_in">Cash In</option>
                            <option value="cash_out">Cash Out</option>
                            <option value="payment_reversal">Payment Reversal</option>
                            <option value="reconciliation_adjustment">Reconciliation Adjustment</option>
                        </Form.Select>
                    </div>
                    {drawerReport?.blind_closing_restricted ? (
                        <Alert variant="light" className="border text-muted small">
                            Ledger movements are hidden under blind closing controls.
                        </Alert>
                    ) : (
                        <>
                        <Table responsive bordered hover size="sm" className="bg-white">
                            <thead>
                                <tr>
                                    <th>Ref</th>
                                    <th>Type</th>
                                    <th>Dir</th>
                                    <th className="text-end">Amount</th>
                                    <th>Reason</th>
                                    <th>User</th>
                                    <th>Register</th>
                                    <th>Shift</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                {(drawerReport?.movements?.data || []).length === 0 ? (
                                    <tr>
                                        <td colSpan={9} className="text-center text-muted py-3">
                                            No cash movements recorded for this selection.
                                        </td>
                                    </tr>
                                ) : (
                                    (drawerReport?.movements?.data || []).map((mv) => (
                                        <tr key={mv.id}>
                                            <td className="small">{mv.movement_reference}</td>
                                            <td className="small">{mv.movement_type}</td>
                                            <td>
                                                <Badge bg={mv.direction === 'in' ? 'success' : 'warning'}>
                                                    {mv.direction}
                                                </Badge>
                                            </td>
                                            <td className="text-end fw-semibold">
                                                {formatMoneyAmount(mv.amount, defaultCurrencySymbol)}
                                            </td>
                                            <td className="small">{mv.reason || '—'}</td>
                                            <td className="small">{mv.user_name}</td>
                                            <td className="small">{mv.register_name}</td>
                                            <td className="small">{mv.shift_reference}</td>
                                            <td className="small">
                                                {mv.occurred_at ? moment(mv.occurred_at).format('YYYY-MM-DD HH:mm') : '—'}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </Table>
                        {drawerReport?.movements?.last_page > 1 && (
                            <div className="d-flex justify-content-between align-items-center mt-2">
                                <span className="small text-muted">
                                    Page {drawerReport.movements.current_page} of {drawerReport.movements.last_page} ({drawerReport.movements.total} movements)
                                </span>
                                <div className="d-flex gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline-secondary"
                                        disabled={movementsPage <= 1}
                                        onClick={() => setMovementsPage((p) => Math.max(1, p - 1))}
                                    >
                                        Previous
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="outline-secondary"
                                        disabled={movementsPage >= drawerReport.movements.last_page}
                                        onClick={() => setMovementsPage((p) => p + 1)}
                                    >
                                        Next
                                    </Button>
                                </div>
                            </div>
                        )}
                        </>
                    )}
                </div>
            )}

            {reportSection === 'denominations' && (
                <div data-testid="cash-drawer-denominations-section" className="mb-3">
                    <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <h6 className="fw-bold mb-0">Denomination Breakdown Report</h6>
                        <Form.Select
                            size="sm"
                            style={{ width: 'auto' }}
                            value={denomTypeFilter}
                            onChange={(e) => setDenomTypeFilter(e.target.value)}
                        >
                            <option value="">Notes &amp; Coins</option>
                            <option value="note">Notes Only</option>
                            <option value="coin">Coins Only</option>
                        </Form.Select>
                    </div>
                    {drawerReport?.denominations?.blind_closing ? (
                        <Alert variant="light" className="border text-muted small">
                            Denomination totals are restricted while blind closing is enabled.
                        </Alert>
                    ) : (
                        <>
                            <div className="row g-2 mb-3">
                                <div className="col-4">
                                    <div className="p-2 border rounded bg-light">
                                        <div className="text-muted small">Notes Total</div>
                                        <div className="fw-bold">
                                            {formatMoneyAmount(drawerReport?.denominations?.summary?.notes_total || 0, defaultCurrencySymbol)}
                                        </div>
                                    </div>
                                </div>
                                <div className="col-4">
                                    <div className="p-2 border rounded bg-light">
                                        <div className="text-muted small">Coins Total</div>
                                        <div className="fw-bold">
                                            {formatMoneyAmount(drawerReport?.denominations?.summary?.coins_total || 0, defaultCurrencySymbol)}
                                        </div>
                                    </div>
                                </div>
                                <div className="col-4">
                                    <div className="p-2 border rounded bg-light-primary">
                                        <div className="text-muted small">Total Value</div>
                                        <div className="fw-bold">
                                            {formatMoneyAmount(drawerReport?.denominations?.summary?.total_value || 0, defaultCurrencySymbol)}
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <Table responsive bordered size="sm" className="bg-white mb-3">
                                <thead>
                                    <tr>
                                        <th>Denomination</th>
                                        <th>Type</th>
                                        <th className="text-end">Quantity</th>
                                        <th className="text-end">Total Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {(drawerReport?.denominations?.items || []).length === 0 ? (
                                        <tr>
                                            <td colSpan={4} className="text-center text-muted py-3">
                                                No denomination counts recorded.
                                            </td>
                                        </tr>
                                    ) : (
                                        (drawerReport?.denominations?.items || []).map((item, idx) => (
                                            <tr key={idx}>
                                                <td>{item.display_label || item.label}</td>
                                                <td className="text-capitalize">{item.denomination_type}</td>
                                                <td className="text-end">{item.quantity}</td>
                                                <td className="text-end fw-semibold">
                                                    {formatMoneyAmount(item.total_value, defaultCurrencySymbol)}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </Table>
                            {Array.isArray(drawerReport?.denominations?.by_cashier) &&
                                drawerReport.denominations.by_cashier.length > 0 && (
                                    <Table responsive bordered size="sm" className="bg-white mb-3">
                                        <thead>
                                            <tr>
                                                <th>Cashier</th>
                                                <th className="text-end">Notes</th>
                                                <th className="text-end">Coins</th>
                                                <th className="text-end">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {drawerReport.denominations.by_cashier.map((c) => (
                                                <tr key={c.cashier_id}>
                                                    <td>{c.cashier_name}</td>
                                                    <td className="text-end">{formatMoneyAmount(c.notes_total, defaultCurrencySymbol)}</td>
                                                    <td className="text-end">{formatMoneyAmount(c.coins_total, defaultCurrencySymbol)}</td>
                                                    <td className="text-end fw-bold">{formatMoneyAmount(c.total_value, defaultCurrencySymbol)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </Table>
                                )}
                            {Array.isArray(drawerReport?.denominations?.by_shift) &&
                                drawerReport.denominations.by_shift.length > 0 && (
                                    <Table responsive bordered size="sm" className="bg-white">
                                        <thead>
                                            <tr>
                                                <th>Shift</th>
                                                <th>Store</th>
                                                <th>Register</th>
                                                <th>Cashier</th>
                                                <th className="text-end">Notes</th>
                                                <th className="text-end">Coins</th>
                                                <th className="text-end">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {drawerReport.denominations.by_shift.map((s) => (
                                                <tr key={s.shift_id}>
                                                    <td>{s.shift_reference}</td>
                                                    <td>{s.store_name || 'Store'}</td>
                                                    <td>{s.register_name}</td>
                                                    <td>{s.cashier_name}</td>
                                                    <td className="text-end">{formatMoneyAmount(s.notes_total, defaultCurrencySymbol)}</td>
                                                    <td className="text-end">{formatMoneyAmount(s.coins_total, defaultCurrencySymbol)}</td>
                                                    <td className="text-end fw-bold">{formatMoneyAmount(s.total_value, defaultCurrencySymbol)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </Table>
                                )}
                        </>
                    )}
                </div>
            )}

            {reportSection === 'reconciliation' && (() => {
                const allRecs = Array.isArray(drawerReport?.reconciliation) ? drawerReport.reconciliation : [];
                const recPageSize = 10;
                const recTotalPages = Math.max(1, Math.ceil(allRecs.length / recPageSize));
                const pagedRecs = allRecs.slice((reconcilePage - 1) * recPageSize, reconcilePage * recPageSize);
                return (
                <div data-testid="cash-drawer-reconciliation-section" className="mb-3">
                    <Table responsive bordered hover size="sm" className="bg-white">
                        <thead>
                            <tr>
                                <th>Shift</th>
                                <th>Cashier</th>
                                <th>Status</th>
                                <th className="text-end">Expected</th>
                                <th className="text-end">Actual</th>
                                <th className="text-end">Variance</th>
                                <th>Approver &amp; Time</th>
                                <th>Disputes / Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            {pagedRecs.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="text-center text-muted py-3">
                                        No reconciliation records match current filters.
                                    </td>
                                </tr>
                            ) : (
                                pagedRecs.map((rec) => (
                                    <React.Fragment key={rec.shift_id}>
                                    <tr>
                                        <td>
                                            <div className="fw-semibold">{rec.shift_reference}</div>
                                            <div className="small text-muted">{rec.register_name}</div>
                                        </td>
                                        <td className="small">{rec.cashier_name}</td>
                                        <td>
                                            <Badge bg={STATUS_BADGES[rec.status]?.bg || 'secondary'}>
                                                {STATUS_BADGES[rec.status]?.label || rec.status}
                                            </Badge>
                                        </td>
                                        <td className="text-end">
                                            {rec.blind_closing || rec.expected_closing_cash === undefined
                                                ? 'Hidden'
                                                : formatMoneyAmount(rec.expected_closing_cash || 0, defaultCurrencySymbol)}
                                        </td>
                                        <td className="text-end">
                                            {rec.actual_closing_cash !== null && rec.actual_closing_cash !== undefined
                                                ? formatMoneyAmount(rec.actual_closing_cash, defaultCurrencySymbol)
                                                : '—'}
                                        </td>
                                        <td className="text-end">
                                            {rec.blind_closing || rec.cash_variance === undefined || rec.cash_variance === null
                                                ? 'Hidden'
                                                : formatMoneyAmount(rec.cash_variance, defaultCurrencySymbol)}
                                        </td>
                                        <td className="small">
                                            <div>{rec.approver_name || '—'}</div>
                                            {rec.approved_at && (
                                                <div className="text-muted">
                                                    {moment(rec.approved_at).format('YYYY-MM-DD HH:mm')}
                                                </div>
                                            )}
                                        </td>
                                        <td className="small">
                                            <div>{rec.approval_notes || '—'}</div>
                                            {Array.isArray(rec.dispute_history) && rec.dispute_history.length > 0 && (
                                                <button
                                                    type="button"
                                                    className="btn btn-link btn-sm p-0 mt-1 text-decoration-none"
                                                    onClick={() =>
                                                        setExpandedReconcileId((cur) =>
                                                            cur === rec.shift_id ? null : rec.shift_id
                                                        )
                                                    }
                                                >
                                                    {expandedReconcileId === rec.shift_id
                                                        ? 'Hide Dispute / Audit History'
                                                        : `View ${rec.dispute_history.length} audit event(s)`}
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                    {expandedReconcileId === rec.shift_id &&
                                        Array.isArray(rec.dispute_history) &&
                                        rec.dispute_history.length > 0 && (
                                            <tr>
                                                <td colSpan={8} className="bg-light p-2">
                                                    <div className="small fw-bold mb-1">Dispute &amp; Reconciliation Audit History</div>
                                                    {rec.dispute_history.map((ev) => (
                                                        <div key={ev.id} className="small border-top py-1">
                                                            <span className="fw-semibold">{ev.action}</span> by{' '}
                                                            <span>{ev.actor_name || 'System'}</span>{' '}
                                                            ({ev.created_at ? moment(ev.created_at).format('YYYY-MM-DD HH:mm') : '—'}):{' '}
                                                            <span className="text-muted">{ev.reason || '—'}</span>
                                                        </div>
                                                    ))}
                                                </td>
                                            </tr>
                                        )}
                                    </React.Fragment>
                                ))
                            )}
                        </tbody>
                    </Table>
                    {recTotalPages > 1 && (
                        <div className="d-flex justify-content-between align-items-center mt-2">
                            <span className="small text-muted">
                                Page {reconcilePage} of {recTotalPages} ({allRecs.length} shifts)
                            </span>
                            <div className="d-flex gap-2">
                                <Button
                                    size="sm"
                                    variant="outline-secondary"
                                    disabled={reconcilePage <= 1}
                                    onClick={() => setReconcilePage((p) => Math.max(1, p - 1))}
                                >
                                    Previous
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline-secondary"
                                    disabled={reconcilePage >= recTotalPages}
                                    onClick={() => setReconcilePage((p) => Math.min(recTotalPages, p + 1))}
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
                );
            })()}

            {reportSection === 'shifts' && (loadingList ? (
                <div className="text-center py-4">
                    <Spinner animation="border" size="sm" className="me-2" />
                    Loading cash drawer shifts...
                </div>
            ) : shifts.length === 0 ? (
                <Alert variant="light" className="border text-muted mb-0">
                    No cash drawer shifts match the current filter.
                </Alert>
            ) : (
                <>
                <Table responsive bordered hover className="align-middle bg-white">
                    <thead>
                        <tr>
                            <th>Shift</th>
                            <th>Cashier</th>
                            <th>Opened</th>
                            <th>Closed</th>
                            <th>Status</th>
                            <th className="text-end">Opening</th>
                            <th className="text-end">Expected</th>
                            <th className="text-end">Counted</th>
                            <th className="text-end">Variance</th>
                            <th className="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        {shifts.map((shift) => {
                            const badge = STATUS_BADGES[shift.status] || {
                                bg: 'secondary',
                                label: shift.status,
                            };
                            const sym = shift.currency?.symbol || defaultCurrencySymbol;
                            const blindHidden =
                                shift.status === 'open' &&
                                shift.is_blind_close &&
                                !perms.canViewAllShifts;
                            const varianceMinor = toMinorUnits(shift.cash_variance || 0);
                            return (
                                <tr key={shift.id}>
                                    <td>
                                        <div className="fw-semibold">{shift.reference_code || `SH-${shift.id}`}</div>
                                        <div className="text-muted small">
                                            {shift.terminal?.name || 'Register'}
                                        </div>
                                    </td>
                                    <td>
                                        {shift.assigned_cashier
                                            ? `${shift.assigned_cashier.first_name || ''} ${
                                                  shift.assigned_cashier.last_name || ''
                                              }`.trim()
                                            : `User #${shift.assigned_cashier_id}`}
                                    </td>
                                    <td className="small">
                                        {shift.opened_at
                                            ? moment(shift.opened_at).format('YYYY-MM-DD HH:mm')
                                            : '—'}
                                    </td>
                                    <td className="small">
                                        {shift.closed_at
                                            ? moment(shift.closed_at).format('YYYY-MM-DD HH:mm')
                                            : 'Open'}
                                    </td>
                                    <td>
                                        <Badge bg={badge.bg}>{badge.label}</Badge>
                                    </td>
                                    <td className="text-end">
                                        {shift.opening_float === undefined ||
                                        shift.opening_float === null
                                            ? 'Hidden'
                                            : formatMoneyAmount(shift.opening_float, sym)}
                                    </td>
                                    <td className="text-end">
                                        {blindHidden ||
                                        shift.expected_closing_cash === null ||
                                        shift.expected_closing_cash === undefined
                                            ? 'Hidden'
                                            : formatMoneyAmount(shift.expected_closing_cash, sym)}
                                    </td>
                                    <td className="text-end">
                                        {shift.counted_closing_cash === null ||
                                        shift.counted_closing_cash === undefined
                                            ? '—'
                                            : formatMoneyAmount(shift.counted_closing_cash, sym)}
                                    </td>
                                    <td className="text-end">
                                        {shift.cash_variance === null ||
                                        shift.cash_variance === undefined ? (
                                            '—'
                                        ) : (
                                            <span
                                                className={`fw-semibold ${
                                                    varianceMinor < 0
                                                        ? 'text-danger'
                                                        : varianceMinor > 0
                                                        ? 'text-warning'
                                                        : 'text-success'
                                                }`}
                                            >
                                                {varianceMinor > 0 ? '+' : ''}
                                                {formatMoneyAmount(shift.cash_variance, sym)}
                                            </span>
                                        )}
                                    </td>
                                    <td className="text-end">
                                        <Button
                                            size="sm"
                                            variant="primary"
                                            onClick={() => handleOpenDetail(shift)}
                                        >
                                            Inspect
                                        </Button>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </Table>
                {shiftsLastPage > 1 && (
                    <div className="d-flex justify-content-between align-items-center mt-2">
                        <span className="small text-muted">
                            Page {shiftsPage} of {shiftsLastPage} ({shiftsTotal} shifts)
                        </span>
                        <div className="d-flex gap-2">
                            <Button
                                size="sm"
                                variant="outline-secondary"
                                disabled={shiftsPage <= 1}
                                onClick={() => setShiftsPage((p) => Math.max(1, p - 1))}
                            >
                                Previous
                            </Button>
                            <Button
                                size="sm"
                                variant="outline-secondary"
                                disabled={shiftsPage >= shiftsLastPage}
                                onClick={() => setShiftsPage((p) => Math.min(shiftsLastPage, p + 1))}
                            >
                                Next
                            </Button>
                        </div>
                    </div>
                )}
                </>
            ))}

            <Modal
                show={showDetailModal}
                onHide={() => setShowDetailModal(false)}
                size="xl"
                centered
                className="sm-cd-modal"
            >
                <Modal.Header closeButton>
                    <Modal.Title>
                        Shift #{selectedShift?.id} Reconciliation Audit
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body className="d-flex flex-column gap-3">
                    {reconcileError && <Alert variant="danger">{reconcileError}</Alert>}

                    {loadingDetail ? (
                        <div className="text-center py-4">
                            <Spinner animation="border" size="sm" className="me-2" />
                            Loading shift movements and audit logs...
                        </div>
                    ) : (
                        selectedShift && (
                            <>
                                <div className="sm-cd-summary-grid">
                                    <div className="sm-cd-stat-box">
                                        <div className="sm-cd-stat-box__label">Status</div>
                                        <div className="sm-cd-stat-box__value">
                                            {STATUS_BADGES[selectedShift.status]?.label ||
                                                selectedShift.status}
                                        </div>
                                    </div>
                                    <div className="sm-cd-stat-box">
                                        <div className="sm-cd-stat-box__label">Opening Float</div>
                                        <div className="sm-cd-stat-box__value">
                                            {selectedShift.opening_float === undefined ||
                                            selectedShift.opening_float === null
                                                ? 'Hidden'
                                                : formatMoneyAmount(
                                                      selectedShift.opening_float,
                                                      selectedShift.currency?.symbol ||
                                                          defaultCurrencySymbol
                                                  )}
                                        </div>
                                    </div>
                                    <div className="sm-cd-stat-box">
                                        <div className="sm-cd-stat-box__label">Expected Closing</div>
                                        <div className="sm-cd-stat-box__value">
                                            {selectedShift.expected_closing_cash === null ||
                                            selectedShift.expected_closing_cash === undefined
                                                ? 'Hidden'
                                                : formatMoneyAmount(
                                                      selectedShift.expected_closing_cash,
                                                      selectedShift.currency?.symbol ||
                                                          defaultCurrencySymbol
                                                  )}
                                        </div>
                                    </div>
                                    <div className="sm-cd-stat-box">
                                        <div className="sm-cd-stat-box__label">Counted Closing</div>
                                        <div className="sm-cd-stat-box__value">
                                            {selectedShift.counted_closing_cash === null ||
                                            selectedShift.counted_closing_cash === undefined
                                                ? '—'
                                                : formatMoneyAmount(
                                                      selectedShift.counted_closing_cash,
                                                      selectedShift.currency?.symbol ||
                                                          defaultCurrencySymbol
                                                  )}
                                        </div>
                                    </div>
                                </div>

                                {Array.isArray(selectedShift.cash_counts) &&
                                    selectedShift.cash_counts.length > 0 && (
                                        <div data-testid="shift-detail-denominations">
                                            <h6 className="fw-bold mb-2">
                                                Recorded Cash Denominations
                                            </h6>
                                            {selectedShift.cash_counts.map((cnt) => (
                                                <div key={cnt.id} className="mb-2">
                                                    <div className="small fw-semibold mb-1 text-capitalize">
                                                        {String(cnt.context || '').replace(/_/g, ' ')} — Total:{' '}
                                                        {formatMoneyAmount(
                                                            cnt.total_amount,
                                                            selectedShift.currency?.symbol || defaultCurrencySymbol
                                                        )}
                                                    </div>
                                                    {Array.isArray(cnt.items) && cnt.items.length > 0 && (
                                                        <Table size="sm" bordered className="mb-2">
                                                            <thead>
                                                                <tr>
                                                                    <th>Denomination</th>
                                                                    <th>Type</th>
                                                                    <th className="text-end">Qty</th>
                                                                    <th className="text-end">Subtotal</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {cnt.items.map((it) => (
                                                                    <tr key={it.id}>
                                                                        <td>{it.denomination?.label || it.denomination_value}</td>
                                                                        <td className="text-capitalize">{it.denomination_type}</td>
                                                                        <td className="text-end">{it.quantity}</td>
                                                                        <td className="text-end">
                                                                            {formatMoneyAmount(
                                                                                it.subtotal,
                                                                                selectedShift.currency?.symbol || defaultCurrencySymbol
                                                                            )}
                                                                        </td>
                                                                    </tr>
                                                                ))}
                                                            </tbody>
                                                        </Table>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                {Array.isArray(selectedShift.movements) &&
                                    selectedShift.movements.length > 0 && (
                                        <div>
                                            <h6 className="fw-bold mb-2">
                                                Append-Only Cash Ledger Movements
                                            </h6>
                                            <Table size="sm" bordered responsive className="mb-0">
                                                <thead>
                                                    <tr>
                                                        <th>Type</th>
                                                        <th>Dir</th>
                                                        <th className="text-end">Amount</th>
                                                        <th>Reason / Reference</th>
                                                        <th>Time</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {selectedShift.movements.map((mv) => (
                                                        <tr key={mv.id}>
                                                            <td>{mv.movement_type}</td>
                                                            <td>{mv.direction}</td>
                                                            <td className="text-end">
                                                                {formatMoneyAmount(
                                                                    mv.amount,
                                                                    selectedShift.currency?.symbol ||
                                                                        defaultCurrencySymbol
                                                                )}
                                                            </td>
                                                            <td className="small">{mv.reason || '—'}</td>
                                                            <td className="small">
                                                                {mv.occurred_at
                                                                    ? moment(mv.occurred_at).format(
                                                                          'HH:mm:ss'
                                                                      )
                                                                    : '—'}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </Table>
                                        </div>
                                    )}

                                {Array.isArray(selectedShift.drawer_events) &&
                                    selectedShift.drawer_events.length > 0 && (
                                        <div>
                                            <h6 className="fw-bold mb-2">Drawer Open Audit Events</h6>
                                            <Table size="sm" bordered responsive className="mb-0">
                                                <thead>
                                                    <tr>
                                                        <th>Trigger</th>
                                                        <th>Mode</th>
                                                        <th>Status</th>
                                                        <th>Reason</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {selectedShift.drawer_events.map((ev) => (
                                                        <tr key={ev.id}>
                                                            <td>{ev.trigger_type}</td>
                                                            <td>{ev.execution_mode}</td>
                                                            <td>{ev.status}</td>
                                                            <td className="small">{ev.reason || '—'}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </Table>
                                        </div>
                                    )}

                                {selfApprovalBlocked && selectedShift.status === 'closed_pending_review' && (
                                    <Alert variant="warning" className="mb-0" data-testid="self-approval-blocked">
                                        Self-approval disabled: Cashiers and non-owner supervisors
                                        cannot approve their own shift cash variance. Another
                                        authorized supervisor or account owner must reconcile this
                                        shift.
                                    </Alert>
                                )}

                                {sameDisputerBlocked && (
                                    <Alert variant="warning" className="mb-0" data-testid="same-disputer-blocked">
                                        Second-review required: Disputed shifts cannot be resolved by
                                        the same supervisor who flagged the discrepancy. Another
                                        authorized supervisor or account owner must resolve this shift.
                                    </Alert>
                                )}

                                {canSubmitReconciliation && (
                                    <Form
                                        onSubmit={handleReconcileSubmit}
                                        className="border rounded p-3 bg-light"
                                    >
                                        <h6 className="fw-bold mb-3">
                                            {isDisputedShift
                                                ? 'Resolve Disputed Shift (Original Count Preserved)'
                                                : 'Supervisor Reconciliation'}
                                        </h6>
                                        {!isDisputedShift && (
                                            <div className="mb-3">
                                                <Button
                                                    size="sm"
                                                    variant="outline-secondary"
                                                    type="button"
                                                    onClick={() => setShowRecount((v) => !v)}
                                                >
                                                    {showRecount
                                                        ? 'Hide Supervisor Recount'
                                                        : 'Perform Supervisor Denomination Recount'}
                                                </Button>
                                                {showRecount && (
                                                    <div className="mt-2">
                                                        <DenominationCounter
                                                            title="Supervisor Recount"
                                                            denominations={denominations}
                                                            quantities={recountQuantities}
                                                            onChange={(q, s) => {
                                                                setRecountQuantities(q);
                                                                setRecountPayload(s.payload);
                                                            }}
                                                            currencySymbol={
                                                                selectedShift.currency?.symbol ||
                                                                defaultCurrencySymbol
                                                            }
                                                            compact
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                        <div className="row g-3">
                                            <div className="col-md-4">
                                                <Form.Group controlId="reconcile-decision">
                                                    <Form.Label className="fw-semibold">
                                                        Decision
                                                    </Form.Label>
                                                    <Form.Select
                                                        value={isDisputedShift ? 'reconciled' : decisionStatus}
                                                        disabled={isDisputedShift}
                                                        onChange={(e) =>
                                                            setDecisionStatus(e.target.value)
                                                        }
                                                    >
                                                        <option value="reconciled">
                                                            {isDisputedShift
                                                                ? 'Resolve Dispute & Lock (Reconciled)'
                                                                : 'Approve & Lock (Reconciled)'}
                                                        </option>
                                                        {!isDisputedShift && (
                                                            <option value="disputed">
                                                                Flag Discrepancy (Disputed)
                                                            </option>
                                                        )}
                                                    </Form.Select>
                                                </Form.Group>
                                            </div>
                                            <div className="col-md-8">
                                                <Form.Group controlId="reconcile-notes">
                                                    <Form.Label className="fw-semibold">
                                                        Approval / Audit Notes
                                                    </Form.Label>
                                                    <Form.Control
                                                        as="textarea"
                                                        rows={2}
                                                        value={approvalNotes}
                                                        onChange={(e) =>
                                                            setApprovalNotes(e.target.value)
                                                        }
                                                        placeholder="Required reconciliation note..."
                                                    />
                                                </Form.Group>
                                            </div>
                                        </div>
                                        <div className="mt-3 text-end">
                                            <Button
                                                variant="primary"
                                                type="submit"
                                                disabled={isReconciling}
                                            >
                                                {isReconciling
                                                    ? 'Saving Decision...'
                                                    : 'Submit Reconciliation'}
                                            </Button>
                                        </div>
                                    </Form>
                                )}
                            </>
                        )
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={() => setShowDetailModal(false)}>
                        Close
                    </Button>
                </Modal.Footer>
            </Modal>
        </div>
    );
};

export default ShiftReconciliationView;
