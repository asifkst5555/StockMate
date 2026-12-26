import React, { useEffect, useState } from 'react';
import { Modal, Button, Alert, Form } from 'react-bootstrap';
import { useDispatch } from 'react-redux';
import DenominationCounter from './DenominationCounter';
import {
    fetchPosTerminals,
    openPosShift,
} from '../../store/action/cashDrawerAction';
import { fetchConfig } from '../../store/action/configAction';
import { addToast } from '../../store/action/toastAction';
import { toastType } from '../../constants';
import {
    formatMoneyAmount,
    fromMinorUnits,
    toMinorUnits,
} from '../../frontend/shared/cashDrawerSettings';
import './CashDrawer.css';

const ShiftOpeningModal = ({
    show,
    onHide,
    onOpened,
    allowCloseButton = true,
    drawerSettings = {},
    currency = null,
    denominations = [],
    canOpenShift = true,
}) => {
    const dispatch = useDispatch();
    const [terminals, setTerminals] = useState([]);
    const [selectedTerminalId, setSelectedTerminalId] = useState('');
    const [openingFloat, setOpeningFloat] = useState('0');
    const [openingNotes, setOpeningNotes] = useState('');
    const [showDenominations, setShowDenominations] = useState(false);
    const [denomQuantities, setDenomQuantities] = useState({});
    const [denomPayload, setDenomPayload] = useState([]);
    const [loadingTerminals, setLoadingTerminals] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState('');

    const openingBalanceEnabled = drawerSettings?.pos_cd_opening_cash_balance !== false;
    const denomTrackingEnabled = drawerSettings?.pos_cd_denomination_tracking !== false;
    const currencySymbol = currency?.symbol || '';

    useEffect(() => {
        if (!show) return;
        let cancelled = false;
        setErrorMsg('');
        setLoadingTerminals(true);

        fetchPosTerminals().then((res) => {
            if (cancelled) return;
            setLoadingTerminals(false);
            if (res.ok && Array.isArray(res.data)) {
                setTerminals(res.data);
                const def = res.data.find((t) => t.is_default && t.is_active) || res.data[0];
                if (def) {
                    setSelectedTerminalId(String(def.id));
                }
            }
        });

        return () => {
            cancelled = true;
        };
    }, [show]);

    const handleDenomChange = (nextQuantities, summary) => {
        setDenomQuantities(nextQuantities);
        setDenomPayload(summary.payload);
        setOpeningFloat(String(summary.totalAmount));
        setErrorMsg('');
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (isSubmitting || !canOpenShift) return;

        const floatValue = openingBalanceEnabled
            ? fromMinorUnits(toMinorUnits(openingFloat))
            : 0;
        if (floatValue < 0 || !Number.isFinite(floatValue)) {
            setErrorMsg('Opening float must be zero or a positive amount.');
            return;
        }

        if (showDenominations && denomPayload.length > 0) {
            const countedMinor = denomPayload.reduce(
                (acc, row) => acc + toMinorUnits(row.value) * Number(row.quantity || 0),
                0
            );
            if (countedMinor !== toMinorUnits(floatValue)) {
                setErrorMsg(
                    'Opening cash float does not match the entered denomination breakdown total.'
                );
                return;
            }
        }

        setIsSubmitting(true);
        setErrorMsg('');

        const payload = {
            opening_float: floatValue,
            cash_in_hand: floatValue,
            opening_notes: openingNotes.trim() || undefined,
        };
        if (selectedTerminalId) {
            payload.terminal_id = Number(selectedTerminalId);
        }
        if (currency?.id) {
            payload.currency_id = currency.id;
        }
        if (showDenominations && denomPayload.length > 0) {
            payload.denominations = denomPayload;
        }

        const res = await openPosShift(payload);
        setIsSubmitting(false);

        if (res.ok) {
            dispatch(fetchConfig());
            dispatch(
                addToast({
                    text: res.message || 'POS register shift opened successfully.',
                })
            );
            if (typeof onOpened === 'function') {
                onOpened(res.data);
            }
            if (typeof onHide === 'function') {
                onHide();
            }
            return;
        }

        setErrorMsg(res.message || 'Unable to open POS shift.');
    };

    return (
        <Modal
            show={show}
            onHide={allowCloseButton ? onHide : undefined}
            backdrop={allowCloseButton ? true : 'static'}
            keyboard={allowCloseButton}
            centered
            size="lg"
            className="sm-cd-modal"
        >
            <Modal.Header closeButton={allowCloseButton}>
                <Modal.Title>Open Cash Register Shift</Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body className="d-flex flex-column gap-3">
                    {!canOpenShift && (
                        <Alert variant="danger" className="mb-0">
                            You do not have permission to open a POS register shift.
                        </Alert>
                    )}

                    {errorMsg && (
                        <Alert variant="danger" className="mb-0">
                            {errorMsg}
                        </Alert>
                    )}

                    {terminals.length > 1 && (
                        <Form.Group controlId="shift-open-terminal">
                            <Form.Label className="fw-semibold">Register Terminal</Form.Label>
                            <Form.Select
                                value={selectedTerminalId}
                                onChange={(e) => setSelectedTerminalId(e.target.value)}
                                disabled={loadingTerminals || isSubmitting || !canOpenShift}
                            >
                                {terminals.map((t) => (
                                    <option key={t.id} value={String(t.id)} disabled={!t.is_active}>
                                        {t.name} ({t.code}){!t.is_active ? ' — Inactive' : ''}
                                    </option>
                                ))}
                            </Form.Select>
                        </Form.Group>
                    )}

                    {openingBalanceEnabled ? (
                        <div>
                            <Form.Group controlId="shift-open-float">
                                <div className="d-flex justify-content-between align-items-center mb-1">
                                    <Form.Label className="fw-semibold mb-0">
                                        Opening Cash Float{' '}
                                        {currency?.code ? `(${currency.code})` : ''}
                                    </Form.Label>
                                    {denomTrackingEnabled && denominations.length > 0 && (
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-secondary"
                                            onClick={() => setShowDenominations((v) => !v)}
                                            disabled={!canOpenShift || isSubmitting}
                                        >
                                            {showDenominations
                                                ? 'Hide Denomination Counter'
                                                : 'Count by Denominations'}
                                        </button>
                                    )}
                                </div>
                                <Form.Control
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={openingFloat}
                                    onChange={(e) => {
                                        setOpeningFloat(e.target.value);
                                        setErrorMsg('');
                                    }}
                                    readOnly={showDenominations && denomPayload.length > 0}
                                    disabled={isSubmitting || !canOpenShift}
                                />
                                <Form.Text className="text-muted">
                                    Starting float placed in the cash drawer before taking sales.
                                </Form.Text>
                            </Form.Group>

                            {showDenominations && denomTrackingEnabled && (
                                <div className="mt-3">
                                    <DenominationCounter
                                        title="Opening Float Breakdown"
                                        denominations={denominations}
                                        quantities={denomQuantities}
                                        onChange={handleDenomChange}
                                        currencySymbol={currencySymbol}
                                        compact
                                        disabled={isSubmitting || !canOpenShift}
                                    />
                                </div>
                            )}
                        </div>
                    ) : (
                        <Alert variant="info" className="mb-0 small">
                            Opening cash balance tracking is turned off in store POS settings. Shift
                            will open with a{' '}
                            <strong>{formatMoneyAmount(0, currencySymbol)}</strong> float.
                        </Alert>
                    )}

                    <Form.Group controlId="shift-open-notes">
                        <Form.Label className="fw-semibold">Opening Notes (Optional)</Form.Label>
                        <Form.Control
                            as="textarea"
                            rows={2}
                            maxLength={1000}
                            placeholder="Optional handover notes for this shift..."
                            value={openingNotes}
                            onChange={(e) => setOpeningNotes(e.target.value)}
                            disabled={isSubmitting || !canOpenShift}
                        />
                    </Form.Group>
                </Modal.Body>
                <Modal.Footer>
                    {allowCloseButton && (
                        <Button
                            variant="secondary"
                            type="button"
                            onClick={onHide}
                            disabled={isSubmitting}
                        >
                            Cancel
                        </Button>
                    )}
                    <Button
                        variant="primary"
                        type="submit"
                        disabled={isSubmitting || !canOpenShift}
                    >
                        {isSubmitting ? 'Opening Shift...' : 'Open Register Shift'}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default ShiftOpeningModal;
