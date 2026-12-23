import React, { useEffect, useState } from 'react';
import { connect } from 'react-redux';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCommentSms, faCircleInfo, faPlus, faTrash, faFloppyDisk } from '@fortawesome/free-solid-svg-icons';
import { getFormattedMessage, placeholderText } from '../../shared/sharedMethod';
import MasterLayout from "../MasterLayout";
import { fetchSmsApiSetting, updateSmsApiSetting } from '../../store/action/SmsApiAction';
import TabTitle from "../../shared/tab-title/TabTitle";

const SmsApi = ( props ) => {
    const { smsApiData, fetchSmsApiSetting, updateSmsApiSetting } = props;
    const [ disabled, setDisabled ] = useState( true );

    useEffect( () => {
        fetchSmsApiSetting()
    }, [] )

    const [ smsValue, setSmsValue ] = useState( [ { key: "", value: "" } ] );
    const [ errors, setErrors ] = useState( smsValue.length !== 1 && smsValue );

    useEffect( () => {
        if ( smsApiData.attributes ) {
            setSmsValue( smsApiData.attributes )
        }
    }, [ smsApiData ] )

    const handleValidation = () => {
        let errorss = {};
        let isValid = false;
        smsValue && smsValue.map( ( sms, i ) => {
            if ( !sms.key || !sms.value ) {
                errorss[ `${i}` ] = getFormattedMessage( "globally.require-input.validate.label" );
            } else {
                isValid = true;
            }
        } )

        setErrors( errorss );
        return isValid;
    };

    const prepareFormData = ( data ) => {
        const formValue = {
            sms_data: smsValue
        }
        return formValue;
    };

    const onSubmit = ( event ) => {
        event.preventDefault();
        const valid = handleValidation();
        const isValid = smsValue.length && smsValue.filter( ( sms ) => sms.value === "" )
        if ( !isValid.length ) {
            updateSmsApiSetting( prepareFormData( smsValue ) );
            setDisabled( true )
        }
    };

    const handleInputChange = ( e, index ) => {
        const { name, value } = e.target;
        const list = [ ...smsValue ];
        list[ index ][ name ] = value;
        setSmsValue( list );
        setDisabled( false )
    };

    const handleRemoveClick = index => {
        setDisabled( false )
        const list = [ ...smsValue ];
        list.splice( index, 1 );
        setSmsValue( list );
    };

    const handleAddClick = () => {
        setSmsValue( [ ...smsValue, { key: "", value: "" } ] );
        setDisabled( false )
    };

    return (
        <MasterLayout>
            <TabTitle title={placeholderText( 'sms-api.title' )} />
            <div className="sm-settings-page">
                <div className="sm-settings-header">
                    <div className="sm-settings-header__left">
                        <div className="sm-settings-header__icon">
                            <FontAwesomeIcon icon={faCommentSms} />
                        </div>
                        <div>
                            <h1 className="sm-settings-header__title">
                                {placeholderText( 'sms-api.title' )}
                            </h1>
                            <p className="sm-settings-header__subtitle">
                                Configure your HTTP/URL SMS gateway endpoint keys, recipient parameter mapping, and payload structure.
                            </p>
                        </div>
                    </div>
                    <div className="sm-settings-header__actions">
                        <button
                            type="button"
                            className="btn btn-outline-primary btn-sm"
                            onClick={( e ) => handleAddClick( e )}
                        >
                            <FontAwesomeIcon icon={faPlus} className="me-1" />
                            Add Parameter
                        </button>
                    </div>
                </div>

                <div className="sm-settings-banner-info">
                    <h6 className="d-flex align-items-center gap-2 mb-2">
                        <FontAwesomeIcon icon={faCircleInfo} className="text-primary" />
                        <span>HTTP/URL SMS API Integration Guide</span>
                    </h6>
                    <p className="small mb-2">
                        Connect any HTTP SMS provider by mapping its endpoint URL, mobile number key, message body key, and optional JSON payload parameters:
                    </p>
                    <div className="row g-2 small">
                        <div className="col-md-6">
                            <ul className="mb-0 ps-3">
                                <li><strong>URL</strong> — Endpoint URL of the SMS API (e.g. <code>https://example.com/api/send-message</code>)</li>
                                <li><strong>Mobile Key</strong> — Provider query/body parameter (e.g. <code>to</code>, <code>mobile</code>)</li>
                            </ul>
                        </div>
                        <div className="col-md-6">
                            <ul className="mb-0 ps-3">
                                <li><strong>Message Key</strong> — Provider text parameter (e.g. <code>text</code>, <code>message</code>)</li>
                                <li><strong>Payload</strong> — JSON object template for extra provider credentials or metadata</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <div className="sm-settings-card">
                    <div className="sm-settings-card__header">
                        <div>
                            <h2 className="sm-settings-card__title">Gateway Parameter Mapping</h2>
                            <p className="sm-settings-card__subtitle">
                                Required endpoint keys and any custom parameters passed with outbound SMS requests.
                            </p>
                        </div>
                    </div>
                    <div className="sm-settings-card__body">
                        <div className="row g-3 pb-2 mb-3 border-bottom d-none d-md-flex">
                            <div className="col-md-2 fw-semibold small text-muted text-uppercase">Field</div>
                            <div className="col-md-4 fw-semibold small text-muted text-uppercase">
                                {getFormattedMessage( "key.lable" )}
                            </div>
                            <div className="col-md-5 fw-semibold small text-muted text-uppercase">
                                {getFormattedMessage( "key.value.lable" )}
                            </div>
                            <div className="col-md-1 text-end fw-semibold small text-muted text-uppercase">Action</div>
                        </div>
                        <div className="d-flex flex-column gap-3">
                            {smsValue?.map( ( item, i ) => (
                                <div className="row g-3 align-items-start pb-3 border-bottom" key={i}>
                                    <div className="col-md-2 col-12 pt-md-2 fw-semibold text-dark small">
                                        {i === 0 && getFormattedMessage( "url.lable" )}
                                        {i === 1 && getFormattedMessage( "mobile.key.lable" )}
                                        {i === 2 && getFormattedMessage( "message.key.lable" )}
                                        {i === 3 && getFormattedMessage( "Payload.key.lable" )}
                                        {i > 3 && `Custom #${i - 3}`}
                                        {i <= 3 ? <span className="required" /> : null}
                                    </div>
                                    <div className="col-md-4 col-12">
                                        <input type="text" name="key"
                                            placeholder={
                                                ( i === 0 && placeholderText( 'url.lable' ) ) ||
                                                ( i === 1 && placeholderText( 'mobile.key.lable' ) ) ||
                                                ( i === 2 && placeholderText( 'message.key.lable' ) ) ||
                                                ( i === 3 && placeholderText( 'Payload.key.lable' ) ) ||
                                                'Parameter Key'
                                            }
                                            className="form-control"
                                            readOnly={i <= 3}
                                            onChange={( e ) => handleInputChange( e, i )}
                                            value={item.key}
                                        />
                                    </div>
                                    <div className="col-md-5 col-12">
                                        {i === 3 ? (
                                            <textarea name="value" className="form-control" rows="4"
                                                placeholder={placeholderText( 'expense.input.details.placeholder.label' )}
                                                onChange={( e ) => handleInputChange( e, i )}
                                                value={item.value} />
                                        ) : (
                                            <input type="text" name="value"
                                                className="form-control"
                                                placeholder="Enter value"
                                                onChange={( e ) => handleInputChange( e, i )}
                                                value={item.value}
                                            />
                                        )}
                                        {errors[ `${i}` ] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-1">{errors[ `${i}` ]}</span>
                                        ) : null}
                                    </div>
                                    <div className="col-md-1 col-12 d-flex justify-content-md-end pt-md-1">
                                        <button
                                            type="button"
                                            className="btn btn-outline-danger btn-sm"
                                            disabled={i <= 3}
                                            title={i <= 3 ? "Required gateway field" : "Remove parameter"}
                                            onClick={() => handleRemoveClick( i )}
                                        >
                                            <FontAwesomeIcon icon={faTrash} />
                                        </button>
                                    </div>
                                </div>
                            ) )}
                        </div>
                    </div>
                    <div className="sm-settings-card__footer">
                        <button
                            type="button"
                            className="btn btn-primary px-4"
                            disabled={disabled}
                            onClick={onSubmit}
                        >
                            <FontAwesomeIcon icon={faFloppyDisk} className="me-2" />
                            {getFormattedMessage( "globally.save-btn" )}
                        </button>
                    </div>
                </div>
            </div>
        </MasterLayout>
    )
};


const mapStateToProps = ( state ) => {
    const { isLoading, smsApiData } = state;
    return { isLoading, smsApiData }
};

export default connect( mapStateToProps, { fetchSmsApiSetting, updateSmsApiSetting } )( SmsApi );
