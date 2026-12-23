import React, { useEffect, useState } from 'react';
import { connect } from 'react-redux';
import { Form } from 'react-bootstrap-v5';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faQuoteRight, faFloppyDisk } from '@fortawesome/free-solid-svg-icons';
import MasterLayout from '../MasterLayout';
import TabTitle from '../../shared/tab-title/TabTitle';
import { fetchSetting, editSetting } from '../../store/action/settingAction';
import { fetchCurrencies } from '../../store/action/currencyAction';
import { fetchAllWarehouses } from '../../store/action/warehouseAction';
import { getFormattedMessage, placeholderText } from '../../shared/sharedMethod';
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import Spinner from "../../shared/components/loaders/Spinner";

const Prefixes = ( props ) => {
    const {
        fetchSetting,
        fetchCurrencies,
        fetchAllWarehouses,
        editSetting,
        isLoading,
        settings
    } = props;

    const [ prefixesValue, setPrefixesValue ] = useState( {
        purchases: '',
        purchasesReturn: '',
        sales: '',
        salesReturn: '',
        expense: ''
    } )

    const [ errors, setErrors ] = useState( {
        purchases: '',
        purchasesReturn: '',
        sales: '',
        salesReturn: '',
        expense: ''
    } )

    const [ disable, setDisable ] = React.useState( true );

    useEffect( () => {
        fetchSetting();
        fetchCurrencies();
        fetchAllWarehouses();
    }, [] );

    useEffect( () => {
        if ( settings ) {
            setPrefixesValue( {
                purchases: settings.attributes && settings.attributes.purchase_code ? settings.attributes.purchase_code : '',
                purchasesReturn: settings.attributes && settings.attributes.purchase_return_code ? settings.attributes.purchase_return_code : '',
                sales: settings.attributes && settings.attributes.sale_code ? settings.attributes.sale_code : '',
                salesReturn: settings.attributes && settings.attributes.sale_return_code ? settings.attributes.sale_return_code : '',
                expense: settings.attributes && settings.attributes.expense_code ? settings.attributes.expense_code : ''
            } )
        }
    }, [ settings ] );

    const onChangeInput = ( event ) => {
        event.preventDefault();
        setDisable( false );
        setPrefixesValue( inputs => ( { ...inputs, [ event.target.name ]: event.target.value } ) )
        setErrors( '' );
    };

    const prepareFormData = ( data ) => {
        const formData = new FormData();
        formData.append( 'purchase_code', data.purchases );
        formData.append( 'purchase_return_code', data.purchasesReturn );
        formData.append( 'sale_code', data.sales );
        formData.append( 'sale_return_code', data.salesReturn );
        formData.append( 'expense_code', data.expense );
        return formData;
    };

    const handleValidation = () => {
        let errorss = {};
        let isValid = false;
        if ( !prefixesValue[ 'purchases' ] ) {
            errorss[ 'purchases' ] = getFormattedMessage( "settings.prefixes-settings.input.purchases.validate.label" );
        } else if ( !prefixesValue[ 'purchasesReturn' ] ) {
            errorss[ 'purchasesReturn' ] = getFormattedMessage( "settings.prefixes-settings.input.purchases-return.validate.label" );
        } else if ( !prefixesValue[ 'sales' ] ) {
            errorss[ 'sales' ] = getFormattedMessage( "settings.prefixes-settings.input.sales.validate.label" );
        } else if ( !prefixesValue[ 'salesReturn' ] ) {
            errorss[ 'salesReturn' ] = getFormattedMessage( "settings.prefixes-settings.input.salse-return.validate.label" );
        } else if ( !prefixesValue[ 'expense' ] ) {
            errorss[ 'expense' ] = getFormattedMessage( "settings.prefixes-settings.input.expense.validate.label" );
        } else {
            isValid = true;
        }
        setErrors( errorss );
        return isValid;
    };

    const onEdit = ( event ) => {
        event.preventDefault();
        const valid = handleValidation();
        if ( valid ) {
            editSetting( prepareFormData( prefixesValue ) );
            setDisable( true );
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText( "prefix.title" )} />
            <div className="sm-settings-page">
                <div className="sm-settings-header">
                    <div className="sm-settings-header__left">
                        <div className="sm-settings-header__icon">
                            <FontAwesomeIcon icon={faQuoteRight} />
                        </div>
                        <div>
                            <h1 className="sm-settings-header__title">
                                {getFormattedMessage( "prefix.title" )}
                            </h1>
                            <p className="sm-settings-header__subtitle">
                                Standardize automatic document code prefixes for purchases, sales, returns, and expenses.
                            </p>
                        </div>
                    </div>
                </div>
                {isLoading ? (
                    <Spinner />
                ) : (
                    <div className="sm-settings-card">
                        <div className="sm-settings-card__header">
                            <div>
                                <h2 className="sm-settings-card__title">Document Reference Prefixes</h2>
                                <p className="sm-settings-card__subtitle">
                                    Applied automatically when generating new transaction reference numbers.
                                </p>
                            </div>
                        </div>
                        <Form onSubmit={onEdit}>
                            <div className="sm-settings-card__body">
                                <div className="row g-3">
                                    <div className="col-lg-6">
                                        <label className="form-label">
                                            {getFormattedMessage( "purchases.title" )}:<span className="required" />
                                        </label>
                                        <Form.Control type="text" className="form-control"
                                            placeholder={placeholderText( "settings.prefixes-settings.input.purchases.placeholder.label" )}
                                            name="purchases"
                                            onChange={onChangeInput} value={prefixesValue.purchases} />
                                        {errors[ 'purchases' ] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors[ 'purchases' ]}
                                            </span>
                                        ) : null}
                                    </div>
                                    <div className="col-lg-6">
                                        <label className="form-label">
                                            {getFormattedMessage( "purchases.return.title" )}:<span className="required" />
                                        </label>
                                        <input type="text" className="form-control"
                                            placeholder={placeholderText( "settings.prefixes-settings.input.purchases-return.placeholder.label" )}
                                            name="purchasesReturn"
                                            onChange={( e ) => onChangeInput( e )}
                                            value={prefixesValue.purchasesReturn} />
                                        {errors[ 'purchasesReturn' ] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors[ 'purchasesReturn' ]}
                                            </span>
                                        ) : null}
                                    </div>
                                    <div className="col-lg-6">
                                        <label className="form-label">
                                            {getFormattedMessage( "sales.title" )}:<span className="required" />
                                        </label>
                                        <Form.Control type="text" className="form-control"
                                            placeholder={placeholderText( "settings.prefixes-settings.input.sales.placeholder.label" )}
                                            name="sales"
                                            onChange={( e ) => onChangeInput( e )} value={prefixesValue.sales} />
                                        {errors[ 'sales' ] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors[ 'sales' ]}
                                            </span>
                                        ) : null}
                                    </div>
                                    <div className="col-lg-6">
                                        <label className="form-label">
                                            {getFormattedMessage( "sales-return.title" )}:<span className="required" />
                                        </label>
                                        <input type="text" className="form-control"
                                            placeholder={placeholderText( "settings.prefixes-settings.input.salse-return.placeholder.label" )}
                                            name="salesReturn"
                                            onChange={( e ) => onChangeInput( e )} value={prefixesValue.salesReturn} />
                                        {errors[ 'salesReturn' ] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors[ 'salesReturn' ]}
                                            </span>
                                        ) : null}
                                    </div>
                                    <div className="col-lg-6">
                                        <label className="form-label">
                                            {getFormattedMessage( "expense.title" )}:<span className="required" />
                                        </label>
                                        <input type="text" className="form-control"
                                            placeholder={placeholderText( "settings.prefixes-settings.input.expense.placeholder.label" )}
                                            name="expense"
                                            onChange={( e ) => onChangeInput( e )} value={prefixesValue.expense} />
                                        {errors[ 'expense' ] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                                {errors[ 'expense' ]}
                                            </span>
                                        ) : null}
                                    </div>
                                </div>
                            </div>
                            <div className="sm-settings-card__footer">
                                <button disabled={disable} className="btn btn-primary px-4" type="submit">
                                    <FontAwesomeIcon icon={faFloppyDisk} className="me-2" />
                                    {getFormattedMessage( "globally.save-btn" )}
                                </button>
                            </div>
                        </Form>
                    </div>
                )}
            </div>
        </MasterLayout>
    )
}

const mapStateToProps = ( state ) => {
    const { warehouses, isLoading, settings, currencies } = state;
    return { warehouses, isLoading, settings, currencies }
};

export default connect( mapStateToProps, {
    fetchSetting,
    fetchCurrencies,
    fetchAllWarehouses,
    editSetting
} )( Prefixes );
