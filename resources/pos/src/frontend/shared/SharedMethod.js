//count discount on price
export const calculateDiscount = ( totalCost ) => {
    if ( parseFloat(totalCost.discount_value) > 0 && totalCost.discount_type == '2' || totalCost.discount_type == 2 ) {
        totalCost = ( +(totalCost.net_unit_cost || totalCost.net_unit_price) - Number( totalCost.discount_value ) )
    } else if ( parseFloat(totalCost.discount_value) > 0 && totalCost.discount_type == '1' || totalCost.discount_type == 1 ) {
        const percentDiscount = totalCost.discount_type == '1' || totalCost.discount_type == 1 ? parseFloat( (totalCost.net_unit_cost || totalCost.net_unit_price) ).toFixed( 2 ) * Number( totalCost.discount_value ) / Number( 100 ) : 0;
        totalCost = ( +(totalCost.net_unit_cost || totalCost.net_unit_price) - ( percentDiscount ) );
    }
    return totalCost;
};

//count tax on price
export const calculateTax = ( totalCost, finalCount ) => {
    if ( totalCost.tax_type == '2' || totalCost.tax_type == 2 ) {
        totalCost = +finalCount
    } else if ( totalCost.tax_type == 1 ) {
        let exclusiveTax = totalCost.tax_type == '1' || totalCost.tax_type == 1 ? parseFloat( finalCount ).toFixed( 2 ) * Number( totalCost.tax_value ) / Number( 100 ) : 0;
        totalCost = ( +finalCount + ( exclusiveTax ) );
    }
    return totalCost;
};

//cart price updated
export const calculateProductCost = ( product ) => {
    let finalCount = 0;
    finalCount = calculateDiscount( product );
    finalCount = calculateTax( product, finalCount );
    return +finalCount;
};

// Normalize stale localhost/127.0.0.1 POS audio URLs to the active origin
export const resolvePosAudioUrl = ( url ) => {
    const trimmed = typeof url === 'string' ? url.trim() : '';
    if ( !trimmed ) {
        return '/images/click_audio.mp3';
    }
    try {
        const parsed = new URL( trimmed, window.location.origin );
        if ( parsed.hostname === '127.0.0.1' || parsed.hostname === 'localhost' ) {
            const path = parsed.pathname && parsed.pathname !== '/' ? parsed.pathname : '/images/click_audio.mp3';
            return `${window.location.origin}${path}`;
        }
        return trimmed;
    } catch ( e ) {
        return '/images/click_audio.mp3';
    }
};
