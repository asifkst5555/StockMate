const CASH_NAME_PATTERN = /^(cash|efectivo|contant|bargeld|got[oó]wka|наличные)$/i;

export const isCashPaymentDetail = (detail) => {
    const pt = detail?.payment_type;
    if (!pt) {
        return false;
    }
    if (pt.drawer_impact_type) {
        return pt.drawer_impact_type === "cash";
    }
    const label = String(pt.label || pt.name || "").trim();
    return CASH_NAME_PATTERN.test(label);
};

/**
 * Validates and allocates single or multi-payment details with cash over-tendering support.
 * Returns normalized payment_details plus totals in minor currency units to avoid float drift.
 */
export const computeCashAndSplitAllocation = (paymentDetails = [], grandTotal = 0) => {
    const details = Array.isArray(paymentDetails) ? paymentDetails : [];
    const grandTotalMinor = Math.max(0, Math.round(Number(grandTotal || 0) * 100));

    let nonCashTotalMinor = 0;
    let totalTenderedMinor = 0;
    let hasCashRow = false;

    const normalized = details.map((item) => {
        const rawAmount = parseFloat(item?.amount);
        const validAmount = !Number.isNaN(rawAmount) && rawAmount > 0 ? rawAmount : 0;
        const minor = Math.round(validAmount * 100);
        const isCash = isCashPaymentDetail(item);

        if (isCash) {
            hasCashRow = true;
        } else {
            nonCashTotalMinor += minor;
        }
        totalTenderedMinor += minor;

        return {
            item,
            isCash,
            tenderedMinor: minor,
        };
    });

    const nonCashExceedsTotal = details.length > 1
        ? nonCashTotalMinor > grandTotalMinor
        : !hasCashRow && totalTenderedMinor > grandTotalMinor;

    // Allocate non-cash rows first, then cash rows against remaining due
    let remainingMinor = grandTotalMinor;
    const allocatedDetails = normalized.map((entry) => {
        if (entry.isCash) {
            return entry;
        }
        const appliedMinor = Math.min(entry.tenderedMinor, remainingMinor);
        remainingMinor = Math.max(0, remainingMinor - appliedMinor);
        return {
            ...entry,
            appliedMinor,
            changeMinor: 0,
        };
    }).map((entry) => {
        if (!entry.isCash) {
            return entry;
        }
        const appliedMinor = Math.min(entry.tenderedMinor, remainingMinor);
        remainingMinor = Math.max(0, remainingMinor - appliedMinor);
        const changeMinor = Math.max(0, entry.tenderedMinor - appliedMinor);
        return {
            ...entry,
            appliedMinor,
            changeMinor,
        };
    });

    const totalAppliedMinor = allocatedDetails.reduce((s, e) => s + (e.appliedMinor || 0), 0);
    const totalChangeMinor = allocatedDetails.reduce((s, e) => s + (e.changeMinor || 0), 0);
    const hasRedundantCashRow = allocatedDetails.some(
        (e) => e.isCash && e.tenderedMinor > 0 && (e.appliedMinor || 0) === 0
    );

    return {
        nonCashExceedsTotal,
        hasRedundantCashRow,
        hasCashRow,
        totalTenderedAmount: Number((totalTenderedMinor / 100).toFixed(2)),
        totalAppliedAmount: Number((totalAppliedMinor / 100).toFixed(2)),
        totalChangeAmount: Number((totalChangeMinor / 100).toFixed(2)),
        paymentDetailsPayload: allocatedDetails.map((entry) => ({
            ...entry.item,
            amount: Number(((entry.appliedMinor || 0) / 100).toFixed(2)),
            tendered_amount: Number(((entry.tenderedMinor || 0) / 100).toFixed(2)),
            change_amount: Number(((entry.changeMinor || 0) / 100).toFixed(2)),
        })),
    };
};
