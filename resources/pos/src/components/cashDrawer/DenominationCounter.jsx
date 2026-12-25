import React, { useMemo, useState } from 'react';
import {
    computeDenominationSummary,
    formatMoneyAmount,
} from '../../frontend/shared/cashDrawerSettings';
import './CashDrawer.css';

const DenominationCounter = ({
    denominations = [],
    quantities = {},
    onChange,
    currencySymbol = '',
    disabled = false,
    compact = false,
    title = 'Denomination Counter',
    showTypeFilter = true,
}) => {
    const [typeFilter, setTypeFilter] = useState('all');

    const activeDenominations = useMemo(() => {
        const list = Array.isArray(denominations) ? denominations : [];
        return list.filter((d) => d && (d.is_active === undefined || Boolean(d.is_active)));
    }, [denominations]);

    const summary = useMemo(
        () => computeDenominationSummary(activeDenominations, quantities),
        [activeDenominations, quantities]
    );

    const visibleLines = useMemo(() => {
        if (typeFilter === 'all') {
            return summary.lines;
        }
        return summary.lines.filter((line) => line.type === typeFilter);
    }, [summary.lines, typeFilter]);

    const emitUpdate = (nextMap) => {
        if (typeof onChange === 'function') {
            const nextSummary = computeDenominationSummary(activeDenominations, nextMap);
            onChange(nextMap, nextSummary);
        }
    };

    const handleStep = (denomId, delta) => {
        if (disabled) return;
        const current = Math.max(0, Math.floor(Number(quantities[denomId]) || 0));
        const nextQty = Math.max(0, current + delta);
        emitUpdate({ ...quantities, [denomId]: nextQty });
    };

    const handleInput = (denomId, rawValue) => {
        if (disabled) return;
        const cleaned = String(rawValue || '').replace(/[^\d]/g, '');
        const nextQty = cleaned === '' ? 0 : Math.max(0, parseInt(cleaned, 10) || 0);
        emitUpdate({ ...quantities, [denomId]: nextQty });
    };

    const handleReset = () => {
        if (disabled) return;
        emitUpdate({});
    };

    if (activeDenominations.length === 0) {
        return (
            <div className="sm-cd-denom-card p-3 text-muted small">
                No active denominations configured for the store currency yet.
            </div>
        );
    }

    return (
        <div className="sm-cd-denom-card" data-testid="denomination-counter">
            <div className="sm-cd-denom-card__header">
                <h5 className="sm-cd-denom-card__title">{title}</h5>
                <span className="sm-cd-denom-card__total" data-testid="denomination-total">
                    Total: {formatMoneyAmount(summary.totalAmount, currencySymbol)}
                </span>
            </div>

            <div className="sm-cd-denom-toolbar">
                {showTypeFilter ? (
                    <div className="sm-cd-filter-pills" role="group" aria-label="Denomination type filter">
                        {[
                            { key: 'all', label: 'All' },
                            { key: 'note', label: 'Notes' },
                            { key: 'coin', label: 'Coins' },
                        ].map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                className={`sm-cd-filter-pill ${typeFilter === tab.key ? 'is-active' : ''}`}
                                onClick={() => setTypeFilter(tab.key)}
                                disabled={disabled}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                ) : (
                    <span />
                )}

                <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    onClick={handleReset}
                    disabled={disabled || summary.totalMinor === 0}
                >
                    Reset All
                </button>
            </div>

            <div className={`sm-cd-denom-grid ${compact ? 'sm-cd-denom-grid--compact' : ''}`}>
                {visibleLines.map((line) => (
                    <div
                        key={line.denomination_id}
                        className={`sm-cd-denom-row ${line.quantity > 0 ? 'is-nonzero' : ''}`}
                    >
                        <div className="sm-cd-denom-row__badge">
                            <span>
                                {currencySymbol ? `${currencySymbol}${line.label}` : line.label}
                            </span>
                            <span className="sm-cd-denom-row__type">{line.type}</span>
                        </div>

                        <div className="sm-cd-stepper">
                            <button
                                type="button"
                                className="sm-cd-stepper__btn"
                                aria-label={`Decrease ${line.label}`}
                                onClick={() => handleStep(line.denomination_id, -1)}
                                disabled={disabled || line.quantity <= 0}
                            >
                                −
                            </button>
                            <input
                                type="text"
                                inputMode="numeric"
                                pattern="[0-9]*"
                                className="sm-cd-stepper__input"
                                aria-label={`Quantity for ${line.label}`}
                                value={line.quantity === 0 ? '' : String(line.quantity)}
                                placeholder="0"
                                onChange={(e) => handleInput(line.denomination_id, e.target.value)}
                                disabled={disabled}
                            />
                            <button
                                type="button"
                                className="sm-cd-stepper__btn"
                                aria-label={`Increase ${line.label}`}
                                onClick={() => handleStep(line.denomination_id, 1)}
                                disabled={disabled}
                            >
                                +
                            </button>
                        </div>

                        <div
                            className="sm-cd-denom-row__subtotal"
                            data-testid={`denom-subtotal-${line.denomination_id}`}
                        >
                            = {formatMoneyAmount(line.subtotal, currencySymbol)}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
};

export default DenominationCounter;
