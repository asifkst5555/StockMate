import React, { useEffect, useState } from 'react';
import { Modal, Button, Alert, Form, Spinner } from 'react-bootstrap';
import { useDispatch } from 'react-redux';
import DenominationCounter from './DenominationCounter';
import { closePosShift, fetchCurrentPosShift } from '../../store/action/cashDrawerAction';
import { fetchConfig } from '../../store/action/configAction';
import { addToast } from '../../store/action/toastAction';
import {
    formatMoneyAmount,
    fromMinorUnits,
    resolveCashDrawerPermissions,
    toMinorUnits,
} from '../../frontend/shared/cashDrawerSettings';
import './CashDrawer.css';

const ShiftClosingModal = ({
    show,
    onHide,
    shift: initialShift = null,
    drawerSettings = {},
    currency = null,
    denominations = [],
    allConfigData = {},
    onClosed,
}) => {
    const dispatch = useDispatch();
    const [loadingShift, setLoadingShift] = useState(false);
    const [activeShift, setActiveShift] = useState(initialShift);
    const [ledgerSummary, setLedgerSummary] = useState(null);
    const [denomQuantities, setDenomQuantities] = useState({});
    const [denomPayload, setDenomPayload] = useState([]);
    const [countedClosingCash, setCountedClosingCash] = useState('');
    const [closingNotes, setClosingNotes] = useState('');
    const [confirming, setConfirming] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    const perms = resolveCashDrawerPermissions(allConfigData);
    const denomTrackingEnabled = drawerSettings?.pos_cd_denomination_tracking !== false;
    const isBlindClose = Boolean(
        drawerSettings?.pos_cd_blind_closing && !perms.canViewAllShifts && !perms.canApproveReconciliation
    );
    const currencySymbol = currency?.symbol || '';

    useEffect(() => {
        if (!show) return;
        let cancelled = false;
        setErrorMsg('');
        setConfirming(false);
        setDenomQuantities({});
        setDenomPayload([]);
        setCountedClosingCash('');
        setClosingNotes('');
        setLoadingShift(true);

        fetchCurrentPosShift().then((res) => {
            if (cancelled) return;
            setLoadingShift(false);
            if (res.ok && res.data?.shift) {
                setActiveShift(res.data.shift);
                setLedgerSummary(res.data.ledger_summary || null);
            } else {
                setActiveShift(initialShift);
            }
        });

        return () => {
            cancelled = true;
        };
    }, [show, initialShift]);

    const handleDenomChange = (nextQuantities, summary) => {
        setDenomQuantities(nextQuantities);
        setDenomPayload(summary.payload);
        setCountedClosingCash(String(summary.totalAmount));
        setConfirming(false);
        setErrorMsg('');
    };

    const expectedClosing =
        ledgerSummary && ledgerSummary.expected_closing_cash !== undefined
            ? Number(ledgerSummary.expected_closing_cash)
            : null;
    const varianceMinor =
        expectedClosing !== null && countedClosingCash !== ''
            ? toMinorUnits(countedClosingCash) - toMinorUnits(expectedClosing)
            : null;

    const handleReview = (e) => {
        e.preventDefault();
        setErrorMsg('');
        if (!activeShift?.id) {
            setErrorMsg('No active open POS shift found to close.');
            return;
        }
        const counted = fromMinorUnits(toMinorUnits(countedClosingCash));
        if (countedClosingCash === '' || !Number.isFinite(counted) || counted < 0) {
            setErrorMsg('Please enter counted closing cash (0 or greater).');
            return;
        }
        setConfirming(true);
    };

    const handleCloseShift = async () => {
        if (isSubmitting || !activeShift?.id) return;

        setIsSubmitting(true);
        setErrorMsg('');

        const counted = fromMinorUnits(toMinorUnits(countedClosingCash));
        const payload = {
            counted_closing_cash: counted,
            cash_in_hand_while_closing: counted,
            closing_notes: closingNotes.trim() || undefined,
        };
        if (denomTrackingEnabled && denomPayload.length > 0) {
            payload.denominations = denomPayload;
        }

        const res = await closePosShift(activeShift.id, payload);
        setIsSubmitting(false);

        if (res.ok) {
            dispatch(fetchConfig());
            dispatch(
                addToast({
                    text: res.message || 'POS shift closed successfully.',
                })
            );
            if (typeof onClosed === 'function') {
                onClosed(res.data);
            }
            if (typeof onHide === 'function') {
                onHide();
            }
            return;
        }

        setConfirming(false);
        setErrorMsg(res.message || 'Failed to close POS shift.');
    };

    return (
        <Modal show={show} onHide={onHide} centered size="xl" className="sm-cd-modal">
            <Modal.Header closeButton>
                <div className="d-flex align-items-center gap-2 flex-wrap">
                    <Modal.Title>Close Cash Register Shift</Modal.Title>
                    {isBlindClose && (
                        <span className="sm-cd-pill sm-cd-pill--blind" data-testid="blind-close-badge">
                            Blind Closing Active
                        </span>
                    )}
                </div>
            </Modal.Header>
            <Form onSubmit={handleReview}>
                <Modal.Body className="d-flex flex-column gap-3">
                    {errorMsg && (
                        <Alert variant="danger" className="mb-0">
                            {errorMsg}
                        </Alert>
                    )}

                    {loadingShift ? (
                        <div className="text-center py-4">
                            <Spinner animation="border" size="sm" className="me-2" />
                            Loading shift summary...
                        </div>
                    ) : (
                        <>
                            {ledgerSummary && (
                                <div className="sm-cd-summary-grid">
                                    <div className="sm-cd-stat-box">
                                        <div className="sm-cd-stat-box__label">Opening Float</div>
                                        <div className="sm-cd-stat-box__value">
                                            {isBlindClose || ledgerSummary.opening_float === undefined
                                                ? 'Hidden (Blind Close)'
                                                : formatMoneyAmount(ledgerSummary.opening_float, currencySymbol)}
                                        </div>
                                    </div>
                                    {!isBlindClose && (
                                        <>
                                            <div className="sm-cd-stat-box">
                                                <div className="sm-cd-stat-box__label">Cash Sales</div>
                                                <div className="sm-cd-stat-box__value">
                                                    {formatMoneyAmount(ledgerSummary.cash_sales, currencySymbol)}
                                                </div>
                                            </div>
                                            <div className="sm-cd-stat-box">
                                                <div className="sm-cd-stat-box__label">Cash In / Out</div>
                                                <div className="sm-cd-stat-box__value">
                                                    +{formatMoneyAmount(ledgerSummary.cash_in, currencySymbol)} / −
                                                    {formatMoneyAmount(ledgerSummary.cash_out, currencySymbol)}
                                                </div>
                                            </div>
                                            <div className="sm-cd-stat-box">
                                                <div className="sm-cd-stat-box__label">Cash Refunds</div>
                                                <div className="sm-cd-stat-box__value">
                                                    {formatMoneyAmount(ledgerSummary.cash_refunds, currencySymbol)}
                                                </div>
                                            </div>
                                        </>
                                    )}
                                    {!isBlindClose && expectedClosing !== null ? (
                                        <div className="sm-cd-stat-box">
                                            <div className="sm-cd-stat-box__label">
                                                Expected Closing Cash
                                            </div>
                                            <div
                                                className="sm-cd-stat-box__value"
                                                data-testid="expected-closing-cash"
                                            >
                                                {formatMoneyAmount(expectedClosing, currencySymbol)}
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="sm-cd-stat-box">
                                            <div className="sm-cd-stat-box__label">
                                                Expected Closing Cash
                                            </div>
                                            <div
                                                className="sm-cd-stat-box__value text-muted"
                                                data-testid="blind-close-hidden-expected"
                                            >
                                                Hidden (Blind Close)
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}

                            {denomTrackingEnabled && denominations.length > 0 && (
                                <DenominationCounter
                                    title="Physical Closing Cash Count"
                                    denominations={denominations}
                                    quantities={denomQuantities}
                                    onChange={handleDenomChange}
                                    currencySymbol={currencySymbol}
                                    disabled={isSubmitting}
                                />
                            )}

                            <div className="row g-3 align-items-end">
                                <div className="col-md-6">
                                    <Form.Group controlId="shift-close-counted">
                                        <Form.Label className="fw-semibold">
                                            Counted Closing Cash{' '}
                                            {currency?.code ? `(${currency.code})` : ''}
                                        </Form.Label>
                                        <Form.Control
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            value={countedClosingCash}
                                            onChange={(e) => {
                                                setCountedClosingCash(e.target.value);
                                                setConfirming(false);
                                                setErrorMsg('');
                                            }}
                                            disabled={isSubmitting}
                                            placeholder="Enter physical cash counted in drawer"
                                        />
                                    </Form.Group>
                                </div>

                                {!isBlindClose && varianceMinor !== null && (
                                    <div className="col-md-6" data-testid="closing-variance-indicator">
                                        {varianceMinor === 0 && (
                                            <span className="sm-cd-pill sm-cd-pill--balanced">
                                                Balanced (Variance: {formatMoneyAmount(0, currencySymbol)})
                                            </span>
                                        )}
                                        {varianceMinor < 0 && (
                                            <span className="sm-cd-pill sm-cd-pill--short">
                                                Shortage: {formatMoneyAmount(fromMinorUnits(varianceMinor), currencySymbol)}
                                            </span>
                                        )}
                                        {varianceMinor > 0 && (
                                            <span className="sm-cd-pill sm-cd-pill--over">
                                                Overage: +{formatMoneyAmount(fromMinorUnits(varianceMinor), currencySymbol)}
                                            </span>
                                        )}
                                    </div>
                                )}
                            </div>

                            <Form.Group controlId="shift-close-notes">
                                <Form.Label className="fw-semibold">Closing Notes</Form.Label>
                                <Form.Control
                                    as="textarea"
                                    rows={2}
                                    maxLength={1000}
                                    placeholder="Explain any variance or shift handover notes..."
                                    value={closingNotes}
                                    onChange={(e) => setClosingNotes(e.target.value)}
                                    disabled={isSubmitting}
                                />
                            </Form.Group>

                            {confirming && (
                                <Alert variant="warning" className="mb-0">
                                    <strong>Confirm Shift Closure:</strong> Closing Cash Count of{' '}
                                    <strong>
                                        {formatMoneyAmount(countedClosingCash, currencySymbol)}
                                    </strong>{' '}
                                    will lock this shift for checkout.
                                </Alert>
                            )}
                        </>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" type="button" onClick={onHide} disabled={isSubmitting}>
                        Cancel
                    </Button>
                    {!confirming ? (
                        <Button
                            variant="primary"
                            type="submit"
                            disabled={loadingShift || isSubmitting || !activeShift?.id}
                        >
                            Review &amp; Close
                        </Button>
                    ) : (
                        <Button
                            variant="primary"
                            type="button"
                            onClick={handleCloseShift}
                            disabled={isSubmitting}
                        >
                            {isSubmitting ? 'Closing Shift...' : 'Confirm Close Shift'}
                        </Button>
                    )}
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default ShiftClosingModal;
