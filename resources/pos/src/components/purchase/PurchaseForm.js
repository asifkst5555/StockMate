import React, { useState, useEffect } from 'react';
import { connect, useDispatch } from 'react-redux';
import { useNavigate } from 'react-router-dom';
import moment from 'moment';
import { editPurchase } from '../../store/action/purchaseAction';
import { getFormattedMessage, placeholderText, getFormattedOptions } from '../../shared/sharedMethod';
import { calculateCartTotalAmount, calculateCartTotalTaxAmount } from '../../shared/calculation/calculation';
import PurchaseProductCatalog from './PurchaseProductCatalog';
import PurchaseOrderPanel from './PurchaseOrderPanel';
import { addToast } from '../../store/action/toastAction';
import { purchasePaymentStatusOptions, purchaseStatusOptions, toastType } from '../../constants';
import ReactDatePicker from '../../shared/datepicker/ReactDatePicker';
import ReactSelect from '../../shared/select/reactSelect';
import './purchaseCatalog.css';

const PurchaseForm = ( props ) => {
    const {
        addPurchaseData,
        id,
        editPurchase,
        singlePurchase,
        warehouses,
        suppliers,
        frontSetting,
        allConfigData,
        paymentMethods
    } = props;
    const navigate = useNavigate();
    const dispatch = useDispatch();
    const [ newCost, setNewCost ] = useState( '' );
    const [ newDiscount, setNewDiscount ] = useState( '' );
    const [ newTax, setNewTax ] = useState( '' );
    const [ newPurchaseUnit, setNewPurchaseUnit ] = useState( '' );
    const [ subTotal, setSubTotal ] = useState( '' );
    const [ updateProducts, setUpdateProducts ] = useState( singlePurchase ? singlePurchase.purchase_items || [] : [] );
    const [ quantity, setQuantity ] = useState( 0 );
    const [purchaseValueUpdated, setPurchaseValueUpdated] = useState(false);
    const [ purchaseValue, setPurchaseValue ] = useState( {
        date: new Date(),
        warehouse_id: '',
        supplier_id: '',
        tax_rate: '0.00',
        tax_amount: '0.00',
        discount: '0.00',
        shipping: '0.00',
        grand_total: '0.00',
        notes: '',
        status_id: { label: getFormattedMessage("status.filter.received.label"), value: 1 },
        payment_status: { label: getFormattedMessage("payment-status.filter.unpaid.label"), value: 2 },
        payment_type: '',
        partial_amount: '',
    });

    const [ errors, setErrors ] = useState( {
        date: '',
        warehouse_id: '',
        supplier_id: '',
        details: '',
        tax_rate: '',
        discount: '',
        shipping: '',
        status_id: '',
        partial_amount: ''
    } );

    useEffect(() => {
        if (singlePurchase && !purchaseValueUpdated) {
            setPurchaseValue({
                date: moment(singlePurchase.date).toDate(),
                warehouse_id: singlePurchase.warehouse_id,
                supplier_id: singlePurchase.supplier_id,
                tax_rate: singlePurchase.tax_rate.toFixed(2),
                tax_amount: singlePurchase.tax_amount.toFixed(2),
                discount: singlePurchase.discount.toFixed(2),
                shipping: singlePurchase.shipping.toFixed(2),
                grand_total: singlePurchase.grand_total,
                notes: singlePurchase.notes,
                status_id: singlePurchase.status_id || { label: getFormattedMessage("status.filter.received.label"), value: 1 },
                payment_status: singlePurchase.payment_status || { label: getFormattedMessage("payment-status.filter.unpaid.label"), value: 2 },
                payment_type: singlePurchase?.payment_type?.label ? singlePurchase?.payment_type : '',
                partial_amount: singlePurchase.partial_amount,
            });
    
            setUpdateProducts(singlePurchase.purchase_items || []);
            setPurchaseValueUpdated(true);
        }
    }, [singlePurchase]);

    useEffect( () => {
        setUpdateProducts( updateProducts );
    }, [ updateProducts, quantity, newCost, newDiscount, newTax, subTotal, newPurchaseUnit ] );

    useEffect( () => {
        updateProducts.length >= 1 ? dispatch( { type: 'DISABLE_OPTION', payload: true } ) : dispatch( { type: 'DISABLE_OPTION', payload: false } )
    }, [ updateProducts ] )

    const handleRequireWarehouse = () => {
        setErrors( prev => ( {
            ...prev,
            warehouse_id: getFormattedMessage( 'product.input.warehouse.validate.label' ),
        } ) );
    };

    const handleValidation = () => {
        let errorss = {};
        let isValid = false;
        const qtyCart = updateProducts.filter( ( a ) => a.quantity === 0 );
        const productIds = updateProducts.map( ( a ) => a.product_id || a.id ).filter( Boolean );
        const hasDuplicateProducts = new Set( productIds ).size !== productIds.length;
        if ( !purchaseValue.date ) {
            errorss[ 'date' ] = getFormattedMessage( 'globally.date.validate.label' );
        } else if ( !purchaseValue.warehouse_id ) {
            errorss[ 'warehouse_id' ] = getFormattedMessage( 'product.input.warehouse.validate.label' )
        } else if ( !purchaseValue.supplier_id ) {
            errorss[ 'supplier_id' ] = getFormattedMessage( 'purchase.select.supplier.validate.label' )
        } else if ( qtyCart.length > 0 ) {
            dispatch( addToast( {
                text: getFormattedMessage( 'globally.product-quantity.validate.message' ),
                type: toastType.ERROR
            } ) )
        } else if ( hasDuplicateProducts ) {
            dispatch( addToast( {
                text: getFormattedMessage( 'globally.product-already-added.validate.message' ) || 'This product has already been added to the purchase list.',
                type: toastType.ERROR
            } ) )
        } else if ( updateProducts.length < 1 ) {
            dispatch( addToast( {
                text: getFormattedMessage( 'purchase.product-list.validate.message' ),
                type: toastType.ERROR
            } ) )
        } else if ( !purchaseValue.status_id ) {
            errorss[ 'status_id' ] = getFormattedMessage( 'globally.status.validate.label' )
        } else if ( purchaseValue.payment_status.value != 2 && !purchaseValue.payment_type ) {
            errorss[ 'payment_type' ] = getFormattedMessage( 'globally.payment.type.validate.label' )
        } else if ( purchaseValue?.payment_status?.value == 3 && !purchaseValue.partial_amount ) {
            errorss[ 'partial_amount' ] = getFormattedMessage( 'expense.input.amount.validate.label' )
        } else if ( purchaseValue?.payment_status?.value == 3 && parseFloat(purchaseValue.partial_amount) > parseFloat(calculateCartTotalAmount(updateProducts, purchaseValue)) ) {
            errorss[ 'partial_amount' ] = getFormattedMessage( 'paying-amount-validate-label' )
        } else {
            isValid = true;
        }
        setErrors( errorss );
        return isValid;
    };

    const onWarehouseChange = ( obj ) => {
        setPurchaseValue( inputs => ( { ...inputs, warehouse_id: obj } ) )
        setErrors( '' )
    };

    const onSupplierChange = ( obj ) => {
        setPurchaseValue( inputs => ( { ...inputs, supplier_id: obj } ) )
        setErrors( '' );
    };

    const onStatusChange = ( obj ) => {
        setPurchaseValue( inputs => ( { ...inputs, status_id: obj } ) )
    };

    const updateCost = ( item ) => {
        setNewCost( item );
    };

    const updateDiscount = ( item ) => {
        setNewDiscount( item );
    };

    const updateTax = ( item ) => {
        setNewTax( item );
    };

    const onChangeInput = ( e ) => {
        e.preventDefault();
        const { value } = e.target;
        // check if value includes a decimal point
        if ( value.match( /\./g ) ) {
            const [ , decimal ] = value.split( '.' );
            // restrict value to only 2 decimal places
            if ( decimal?.length > 2 ) {
                return;
            }
        }
        setPurchaseValue( inputs => ( { ...inputs, [ e.target.name ]: value && value } ) )
    };

    const onNotesChangeInput = ( e ) => {
        e.preventDefault();
        setPurchaseValue( inputs => ( { ...inputs, notes: e.target.value } ) )
    }

    const handleCallback = ( date ) => {
        setPurchaseValue( previousState => {
            return { ...previousState, date: date }
        } );
        setErrors( '' )
    };

    const updatedQty = ( qty ) => {
        setQuantity( qty );
    };

    const updateSubTotal = ( item ) => {
        setSubTotal( item );
    };

    const updatePurchaseUnit = ( item ) => {
        setNewPurchaseUnit( item );
    };

    const statusFilterOptions = getFormattedOptions( purchaseStatusOptions )
    const statusDefaultValue = statusFilterOptions.map( ( option ) => {
        return {
            value: option.id,
            label: option.name
        }
    } )

    const prepareData = ( prepareData ) => {
        const formValue = {
            date: moment( prepareData.date ).locale('en').toDate(),
            warehouse_id: prepareData.warehouse_id.value ? prepareData.warehouse_id.value : prepareData.warehouse_id,
            supplier_id: prepareData.supplier_id.value ? prepareData.supplier_id.value : prepareData.supplier_id,
            discount: prepareData.discount,
            tax_rate: prepareData.tax_rate,
            tax_amount: calculateCartTotalTaxAmount( updateProducts, purchaseValue ),
            purchase_items: updateProducts,
            shipping: prepareData.shipping,
            grand_total: calculateCartTotalAmount( updateProducts, purchaseValue ),
            received_amount: '',
            paid_amount: '',
            notes: prepareData.notes,
            reference_code: '',
            status: prepareData.status_id.value ? prepareData.status_id.value : prepareData.status_id,
            payment_status: parseFloat(prepareData.partial_amount) == calculateCartTotalAmount(updateProducts, purchaseValue)
                            ? 1 : prepareData?.payment_status?.value
                            ? parseFloat(prepareData.partial_amount) == 0
                            ? 2 : prepareData?.payment_status?.value : prepareData?.payment_status,
            payment_type: parseFloat(prepareData.partial_amount) == 0 
                            ? null : prepareData?.payment_status?.value == 2 
                            ? null : prepareData?.payment_type?.value 
                            ? prepareData?.payment_type?.value : prepareData?.payment_type,
            partial_amount: prepareData.partial_amount,
        }
        return formValue
    };

    const paymentStatusFilterOptions = getFormattedOptions( purchasePaymentStatusOptions )
    const paymentStatusDefaultValue = paymentStatusFilterOptions.map( ( option ) => {
        return {
            value: option.id,
            label: option.name
        }
    } );

    // const paymentMethodOption = getFormattedOptions( paymentMethodOptions )
    // const paymentTypeDefaultValue = paymentMethodOption.map( ( option ) => {
    //     return {
    //         value: option.id,
    //         label: option.name
    //     }
    // } );

    const onPaymentStatusChange = ( obj ) => {
        setPurchaseValue( inputs => ( { ...inputs, payment_status: obj } ) );
        // setPurchaseValue( input => ( { ...input, payment_type: { label: getFormattedMessage( "cash.label" ), value: 1 } } ) )
    };

    const onPaymentTypeChange = ( obj ) => {
        setPurchaseValue( inputs => ( { ...inputs, payment_type: obj } ) );
        setErrors( '' );
    };

    const onSubmit = ( event ) => {
        event.preventDefault();
        const valid = handleValidation();
        if ( valid ) {
            if ( singlePurchase ) {
                editPurchase( id, prepareData( purchaseValue ), navigate );
            } else {
                addPurchaseData( prepareData( purchaseValue ) );
                setPurchaseValue( purchaseValue );
            }
        }
    };

    const onBlurInput = ( el ) => {
        if ( el.target.value === '' ) {
            if ( el.target.name === 'shipping' ) {
                setPurchaseValue( { ...purchaseValue, shipping: '0.00' } )
            }
            if ( el.target.name === 'discount' ) {
                setPurchaseValue( { ...purchaseValue, discount: '0.00' } )
            }
            if ( el.target.name === 'tax_rate' ) {
                setPurchaseValue( { ...purchaseValue, tax_rate: '0.00' } )
            }
        }
    }

    return (
        <div>
            {/* Main 60/40 Two-Column Workspace */}
            <div className='purchase-workspace' data-testid='purchase-workspace'>
                <PurchaseProductCatalog
                    purchaseValue={purchaseValue}
                    updateProducts={updateProducts}
                    setUpdateProducts={setUpdateProducts}
                    onRequireWarehouse={handleRequireWarehouse}
                />
                <div className='purchase-right-column' data-testid='purchase-right-column'>
                    {/* Purchase Information Card — directly above Purchase Order in Right Column */}
                    <div className='card purchase-info-card' data-testid='purchase-info-card'>
                        <div className='purchase-info-card__header'>
                            <h5 className='mb-0 fw-semibold fs-6'>
                                Purchase Information
                            </h5>
                        </div>
                        <div className='card-body'>
                            <div className='row g-3'>
                                <div className='col-sm-6 col-12'>
                                    <label className='form-label'>
                                        {getFormattedMessage( 'react-data-table.date.column.label' )}:
                                    </label>
                                    <span className='required' />
                                    <div className='position-relative'>
                                        <ReactDatePicker onChangeDate={handleCallback} newStartDate={purchaseValue.date} />
                                    </div>
                                    {errors[ 'date' ] ? (
                                        <span className='text-danger d-block fw-400 fs-small mt-1'>{errors[ 'date' ]}</span>
                                    ) : null}
                                </div>
                                <div className='col-sm-6 col-12'>
                                    <ReactSelect data={warehouses} onChange={onWarehouseChange}
                                        defaultValue={purchaseValue.warehouse_id} addSearchItems={singlePurchase}
                                        isWarehouseDisable={true}
                                        value={purchaseValue.warehouse_id}
                                        title={getFormattedMessage( 'warehouse.title' )} errors={errors[ 'warehouse_id' ]}
                                        placeholder={placeholderText( 'product.input.warehouse.placeholder.label' )} />
                                </div>
                                <div className='col-12'>
                                    <ReactSelect data={suppliers} onChange={onSupplierChange}
                                        defaultValue={purchaseValue.supplier_id} value={purchaseValue.supplier_id}
                                        title={getFormattedMessage( 'supplier.title' )} errors={errors[ 'supplier_id' ]}
                                        placeholder={placeholderText( 'purchase.select.supplier.placeholder.label' )} />
                                </div>
                            </div>
                        </div>
                    </div>
                    <PurchaseOrderPanel
                        purchaseValue={purchaseValue}
                        errors={errors}
                        updateProducts={updateProducts}
                        setUpdateProducts={setUpdateProducts}
                        updateCost={updateCost}
                        updateDiscount={updateDiscount}
                        updateTax={updateTax}
                        updateSubTotal={updateSubTotal}
                        updatePurchaseUnit={updatePurchaseUnit}
                        onChangeInput={onChangeInput}
                        onBlurInput={onBlurInput}
                        onNotesChangeInput={onNotesChangeInput}
                        statusFilterOptions={statusFilterOptions}
                        statusDefaultValue={statusDefaultValue}
                        onStatusChange={onStatusChange}
                        paymentStatusFilterOptions={paymentStatusFilterOptions}
                        paymentStatusDefaultValue={paymentStatusDefaultValue}
                        onPaymentStatusChange={onPaymentStatusChange}
                        paymentMethods={paymentMethods}
                        onPaymentTypeChange={onPaymentTypeChange}
                        singlePurchase={singlePurchase}
                        onSubmit={onSubmit}
                    />
                </div>
            </div>
        </div>
    )
};

const mapStateToProps = ( state ) => {
    const { frontSetting, allConfigData } = state;
    return { frontSetting, allConfigData }
};

export default connect( mapStateToProps, { editPurchase } )( PurchaseForm );
