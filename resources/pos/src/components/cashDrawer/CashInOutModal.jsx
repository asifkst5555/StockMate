import React, { useEffect, useState } from 'react';
import { Modal, Button, Alert, Form } from 'react-bootstrap';
import { useDispatch } from 'react-redux';
import DenominationCounter from './DenominationCounter';
import {
    generateCashDrawerIdempotencyKey,
    recordShiftCashMovement,
} from '../../store/action/cashDrawerAction';
import { addToast } from '../../store/action/toastAction';
import { toastType } from '../../constants';
import {
    formatMoneyAmount,
    fromMinorUnits,
    toMinorUnits,
} from '../../frontend/shared/cashDrawerSettings';
import './CashDrawer.css';

const REASON_CODES = [
    { value: 'float_top_up', label: 'Float Top-Up / Change replenishment' },
    { value: 'bank_drop', label: 'Safe / Bank Drop' },
    { value: 'petty_cash', label: 'Supplier / Petty Cash Payout' },
    { value: 'courier_expense', label: 'Courier / Store Utility' },
    { value: 'other', label: 'Other Verified Reason' },
];

const CashInOutModal = ({
    show,
    onHide,
    shift = null,
    drawerSettings = {},
    currency = null,
    denominations = [],
    canRecordCashInOut = false,
    onCompleted,
}) => {
    const dispatch = useDispatch();
    const [movementType, setMovementType] = useState('cash_in');
    const [amount, setAmount] = useState('');
    const [reasonCode, setReasonCode] = useState('float_top_up');
    const [reason, setReason] = useState('');
    const [showDenominations, setShowDenominations] = useState(false);
    const [denomQuantities, setDenomQuantities] = useState({});
    const [denomPayload, setDenomPayload] = useState([]);
    const [confirming, setConfirming] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');
    const [idempotencyKey, setIdempotencyKey] = useState('');

    const currencySymbol = currency?.symbol || '';
    const denomTrackingEnabled = drawerSettings?.pos_cd_denomination_tracking !== false;

    useEffect(() => {
        if (!show) return;
        setMovementType('cash_in');
        setAmount('');
        setReasonCode('float_top_up');
        setReason('');
        setShowDenominations(false);
        setDenomQuantities({});
        setDenomPayload([]);
        setConfirming(false);
        setErrorMsg('');
        setIdempotencyKey(generateCashDrawerIdempotencyKey('cdm'));
    }, [show]);

    const handleDenomChange = (nextQty, summary) => {
        setDenomQuantities(nextQty);
        setDenomPayload(summary.payload);
        setAmount(String(summary.totalAmount || ''));
        setErrorMsg('');
        setConfirming(false);
    };

    const validateForm = () => {
        if (!canRecordCashInOut) {
            setErrorMsg('You do not have permission to record Cash In / Cash Out entries.');
            return false;
        }
        if (!shift?.id) {
            setErrorMsg('An open register shift is required before posting cash movements.');
            return false;
        }
        const numeric = fromMinorUnits(toMinorUnits(amount));
        if (!Number.isFinite(numeric) || numeric <= 0) {
            setErrorMsg('Amount must be greater than zero.');
            return false;
        }
        if (reason.trim().length < 3) {
            setErrorMsg('Please enter a clear reason or reference (at least 3 characters).');
            return false;
        }
        if (showDenominations && denomPayload.length > 0) {
            const denomMinor = denomPayload.reduce(
                (acc, r) => acc + toMinorUnits(r.value) * Number(r.quantity || 0),
                0
            );
            if (denomMinor !== toMinorUnits(numeric)) {
                setErrorMsg('Cash amount must match the denomination breakdown total.');
                return false;
            }
        }
        return true;
    };

    const handleRequestConfirm = (e) => {
        e.preventDefault();
        setErrorMsg('');
        if (validateForm()) {
            setConfirming(true);
        }
    };

    const handleSubmit = async () => {
        if (isSubmitting || !validateForm()) return;

        setIsSubmitting(true);
        setErrorMsg('');

        const payload = {
            shift_id: shift.id,
            movement_type: movementType,
            amount: fromMinorUnits(toMinorUnits(amount)),
            reason_code: reasonCode,
            reason: reason.trim(),
        };
        if (showDenominations && denomPayload.length > 0) {
            payload.denominations = denomPayload;
        }

        const res = await recordShiftCashMovement(payload, idempotencyKey);
        setIsSubmitting(false);

        if (res.ok) {
            dispatch(
                addToast({
                    text: res.message || 'Cash drawer movement recorded successfully.',
                })
            );
            if (typeof onCompleted === 'function') {
                onCompleted(res.data);
            }
            if (typeof onHide === 'function') {
                onHide();
            }
            return;
        }

        setConfirming(false);
        setErrorMsg(res.message || 'Failed to record cash movement.');
    };

    return (
        <Modal show={show} onHide={onHide} centered size="lg" className="sm-cd-modal">
            <Modal.Header closeButton>
                <Modal.Title>Cash In / Cash Out</Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleRequestConfirm}>
                <Modal.Body className="d-flex flex-column gap-3">
                    {!canRecordCashInOut && (
                        <Alert variant="danger" className="mb-0">
                            Access denied: requires Cash In/Out permission.
                        </Alert>
                    )}
                    {errorMsg && (
                        <Alert variant="danger" className="mb-0">
                            {errorMsg}
                        </Alert>
                    )}

                    <div>
                        <Form.Label className="fw-semibold">Movement Type</Form.Label>
                        <div className="sm-cd-segment-group" role="group" aria-label="Cash movement type">
                            <button
                                type="button"
                                className={`sm-cd-segment-btn ${
                                    movementType === 'cash_in' ? 'is-active' : ''
                                }`}
                                onClick={() => {
                                    setMovementType('cash_in');
                                    setReasonCode('float_top_up');
                                    setConfirming(false);
                                }}
                                disabled={isSubmitting || !canRecordCashInOut}
                            >
                                + Cash In (Deposit / Top-up)
                            </button>
                            <button
                                type="button"
                                className={`sm-cd-segment-btn ${
                                    movementType === 'cash_out' ? 'is-active' : ''
                                }`}
                                onClick={() => {
                                    setMovementType('cash_out');
                                    setReasonCode('bank_drop');
                                    setConfirming(false);
                                }}
                                disabled={isSubmitting || !canRecordCashInOut}
                            >
                                − Cash Out (Payout / Drop)
                            </button>
                        </div>
                    </div>

                    <div className="row g-3">
                        <div className="col-md-6">
                            <Form.Group controlId="cd-inout-amount">
                                <Form.Label className="fw-semibold">
                                    Amount {currency?.code ? `(${currency.code})` : ''}
                                </Form.Label>
                                <Form.Control
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    placeholder="0.00"
                                    value={amount}
                                    onChange={(e) => {
                                        setAmount(e.target.value);
                                        setConfirming(false);
                                        setErrorMsg('');
                                    }}
                                    readOnly={showDenominations && denomPayload.length > 0}
                                    disabled={isSubmitting || !canRecordCashInOut}
                                />
                            </Form.Group>
                        </div>
                        <div className="col-md-6">
                            <Form.Group controlId="cd-inout-category">
                                <Form.Label className="fw-semibold">Category</Form.Label>
                                <Form.Select
                                    value={reasonCode}
                                    onChange={(e) => {
                                        setReasonCode(e.target.value);
                                        setConfirming(false);
                                    }}
                                    disabled={isSubmitting || !canRecordCashInOut}
                                >
                                    {REASON_CODES.map((rc) => (
                                        <option key={rc.value} value={rc.value}>
                                            {rc.label}
                                        </option>
                                    ))}
                                </Form.Select>
                            </Form.Group>
                        </div>
                    </div>

                    <Form.Group controlId="cd-inout-reason">
                        <Form.Label className="fw-semibold">Reason &amp; Reference</Form.Label>
                        <Form.Control
                            as="textarea"
                            rows={2}
                            maxLength={500}
                            placeholder="Required audit reason (e.g., Voucher #104, Bank deposit slip #882)..."
                            value={reason}
                            onChange={(e) => {
                                setReason(e.target.value);
                                setConfirming(false);
                                setErrorMsg('');
                            }}
                            disabled={isSubmitting || !canRecordCashInOut}
                        />
                    </Form.Group>

                    {denomTrackingEnabled && denominations.length > 0 && (
                        <div>
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-secondary mb-2"
                                onClick={() => setShowDenominations((v) => !v)}
                                disabled={isSubmitting || !canRecordCashInOut}
                            >
                                {showDenominations
                                    ? 'Hide Denomination Breakdown'
                                    : 'Add Denomination Breakdown (Optional)'}
                            </button>
                            {showDenominations && (
                                <DenominationCounter
                                    title="Cash Movement Denominations"
                                    denominations={denominations}
                                    quantities={denomQuantities}
                                    onChange={handleDenomChange}
                                    currencySymbol={currencySymbol}
                                    compact
                                    disabled={isSubmitting || !canRecordCashInOut}
                                />
                            )}
                        </div>
                    )}

                    {confirming && (
                        <Alert variant="warning" className="mb-0">
                            <div className="fw-semibold mb-1">Confirm Append-Only Ledger Entry</div>
                            <div className="small">
                                Record{' '}
                                <strong>
                                    {movementType === 'cash_in' ? 'Cash In (+)' : 'Cash Out (−)'}{' '}
                                    {formatMoneyAmount(amount, currencySymbol)}
                                </strong>{' '}
                                on Shift #{shift?.id}? Ledger records cannot be edited after posting.
                            </div>
                        </Alert>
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
                            disabled={isSubmitting || !canRecordCashInOut}
                        >
                            Review Entry
                        </Button>
                    ) : (
                        <Button
                            variant="primary"
                            type="button"
                            onClick={handleSubmit}
                            disabled={isSubmitting || !canRecordCashInOut}
                        >
                            {isSubmitting ? 'Posting to Ledger...' : 'Confirm & Post'}
                        </Button>
                    )}
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default CashInOutModal;
