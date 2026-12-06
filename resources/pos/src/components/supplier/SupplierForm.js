import React, { useState } from 'react';
import Form from 'react-bootstrap/Form';
import { connect } from 'react-redux';
import { useNavigate } from 'react-router-dom';
import * as EmailValidator from 'email-validator';
import { editSupplier } from '../../store/action/supplierAction';
import { getFormattedMessage, placeholderText, numValidate } from '../../shared/sharedMethod';
import ModelFooter from '../../shared/components/modelFooter';
import useFormFieldConfig from '../../hooks/useFormFieldConfig';

const SupplierForm = (props) => {
    const { addSupplierData, id, editSupplier, singleSupplier } = props;
    const navigate = useNavigate();

    const { isVisible, isRequired, getLabel, getHelpText } = useFormFieldConfig('supplier');

    const [supplierValue, setSupplierValue] = useState({
        name: singleSupplier ? singleSupplier[0].name : '',
        email: singleSupplier ? (singleSupplier[0].email || '') : '',
        phone: singleSupplier ? (singleSupplier[0].phone || '') : '',
        country: singleSupplier ? (singleSupplier[0].country || '') : '',
        city: singleSupplier ? (singleSupplier[0].city || '') : '',
        address: singleSupplier ? (singleSupplier[0].address || '') : '',
    });

    const [errors, setErrors] = useState({
        name: '',
        email: '',
        phone: '',
        country: '',
        city: '',
        address: '',
    });

    const disabled =
        singleSupplier &&
        singleSupplier[0].name === supplierValue.name &&
        (singleSupplier[0].country || '') === supplierValue.country &&
        (singleSupplier[0].city || '') === supplierValue.city &&
        (singleSupplier[0].email || '') === supplierValue.email &&
        (singleSupplier[0].address || '') === supplierValue.address &&
        (singleSupplier[0].phone || '') === supplierValue.phone;

    const handleValidation = () => {
        let errorss = {};
        let isValid = true;

        // Name is always protected mandatory
        if (!supplierValue['name'] || !supplierValue['name'].trim()) {
            errorss['name'] = getFormattedMessage('globally.input.name.validate.label');
            isValid = false;
        }

        // Email validation
        if (isVisible('email')) {
            if (isRequired('email') && (!supplierValue['email'] || !supplierValue['email'].trim())) {
                errorss['email'] = getFormattedMessage('globally.input.email.validate.label');
                isValid = false;
            } else if (supplierValue['email'] && !EmailValidator.validate(supplierValue['email'])) {
                errorss['email'] = getFormattedMessage('globally.input.email.valid.validate.label');
                isValid = false;
            }
        }

        // Phone validation
        if (isVisible('phone')) {
            if (isRequired('phone') && (!supplierValue['phone'] || !String(supplierValue['phone']).trim())) {
                errorss['phone'] = getFormattedMessage('globally.input.phone-number.validate.label');
                isValid = false;
            }
        }

        // Country validation
        if (isVisible('country')) {
            if (isRequired('country') && (!supplierValue['country'] || !supplierValue['country'].trim())) {
                errorss['country'] = getFormattedMessage('globally.input.country.validate.label');
                isValid = false;
            }
        }

        // City validation
        if (isVisible('city')) {
            if (isRequired('city') && (!supplierValue['city'] || !supplierValue['city'].trim())) {
                errorss['city'] = getFormattedMessage('globally.input.city.validate.label');
                isValid = false;
            }
        }

        // Address validation
        if (isVisible('address')) {
            if (isRequired('address') && (!supplierValue['address'] || !supplierValue['address'].trim())) {
                errorss['address'] = getFormattedMessage('globally.input.address.validate.label');
                isValid = false;
            }
        }

        setErrors(errorss);
        return isValid;
    };

    const onChangeInput = (e) => {
        e.preventDefault();
        const { name, value } = e.target;
        setSupplierValue((inputs) => ({ ...inputs, [name]: value }));
        setErrors((prev) => ({ ...prev, [name]: '' }));
    };

    const onSubmit = (event) => {
        event.preventDefault();
        const valid = handleValidation();
        if (singleSupplier && valid) {
            if (!disabled) {
                editSupplier(id, supplierValue, navigate);
            }
        } else {
            if (valid) {
                setSupplierValue(supplierValue);
                addSupplierData(supplierValue);
            }
        }
    };

    return (
        <div className='card'>
            <div className='card-body'>
                <Form>
                    <div className='row'>
                        {/* Name (Protected Mandatory) */}
                        <div className='col-md-6 mb-3'>
                            <label className='form-label'>
                                {getLabel('name', getFormattedMessage('globally.input.name.label'))}:
                            </label>
                            <span className='required' />
                            <input
                                type='text'
                                name='name'
                                placeholder={placeholderText('globally.input.name.placeholder.label')}
                                className='form-control'
                                autoFocus={true}
                                onChange={(e) => onChangeInput(e)}
                                value={supplierValue.name}
                            />
                            {getHelpText('name') && (
                                <small className='text-muted d-block mt-1 fs-8'>
                                    {getHelpText('name')}
                                </small>
                            )}
                            <span className='text-danger d-block fw-400 fs-small mt-2'>
                                {errors['name'] ? errors['name'] : null}
                            </span>
                        </div>

                        {/* Email */}
                        {isVisible('email') && (
                            <div className='col-md-6 mb-3'>
                                <label className='form-label'>
                                    {getLabel('email', getFormattedMessage('globally.input.email.label'))}:
                                </label>
                                {isRequired('email') && <span className='required' />}
                                <input
                                    type='text'
                                    name='email'
                                    placeholder={placeholderText('globally.input.email.placeholder.label')}
                                    className='form-control'
                                    onChange={(e) => onChangeInput(e)}
                                    value={supplierValue.email}
                                />
                                {getHelpText('email') && (
                                    <small className='text-muted d-block mt-1 fs-8'>
                                        {getHelpText('email')}
                                    </small>
                                )}
                                <span className='text-danger d-block fw-400 fs-small mt-2'>
                                    {errors['email'] ? errors['email'] : null}
                                </span>
                            </div>
                        )}

                        {/* Phone */}
                        {isVisible('phone') && (
                            <div className='col-md-6 mb-3'>
                                <label className='form-label'>
                                    {getLabel('phone', getFormattedMessage('globally.input.phone-number.label'))}:
                                </label>
                                {isRequired('phone') && <span className='required' />}
                                <input
                                    type='text'
                                    name='phone'
                                    placeholder={placeholderText('globally.input.phone-number.label')}
                                    className='form-control'
                                    pattern='[0-9]*'
                                    min={0}
                                    onKeyPress={(event) => numValidate(event)}
                                    onChange={(e) => onChangeInput(e)}
                                    value={supplierValue.phone}
                                />
                                {getHelpText('phone') && (
                                    <small className='text-muted d-block mt-1 fs-8'>
                                        {getHelpText('phone')}
                                    </small>
                                )}
                                <span className='text-danger d-block fw-400 fs-small mt-2'>
                                    {errors['phone'] ? errors['phone'] : null}
                                </span>
                            </div>
                        )}

                        {/* Country */}
                        {isVisible('country') && (
                            <div className='col-md-6 mb-3'>
                                <label className='form-label'>
                                    {getLabel('country', getFormattedMessage('globally.input.country.label'))}:
                                </label>
                                {isRequired('country') && <span className='required' />}
                                <input
                                    type='text'
                                    name='country'
                                    placeholder={placeholderText('globally.input.country.placeholder.label')}
                                    className='form-control'
                                    onChange={(e) => onChangeInput(e)}
                                    value={supplierValue.country}
                                />
                                {getHelpText('country') && (
                                    <small className='text-muted d-block mt-1 fs-8'>
                                        {getHelpText('country')}
                                    </small>
                                )}
                                <span className='text-danger d-block fw-400 fs-small mt-2'>
                                    {errors['country'] ? errors['country'] : null}
                                </span>
                            </div>
                        )}

                        {/* City */}
                        {isVisible('city') && (
                            <div className='col-md-6 mb-3'>
                                <label className='form-label'>
                                    {getLabel('city', getFormattedMessage('globally.input.city.label'))}:
                                </label>
                                {isRequired('city') && <span className='required' />}
                                <input
                                    type='text'
                                    name='city'
                                    placeholder={placeholderText('globally.input.city.placeholder.label')}
                                    className='form-control'
                                    onChange={(e) => onChangeInput(e)}
                                    value={supplierValue.city}
                                />
                                {getHelpText('city') && (
                                    <small className='text-muted d-block mt-1 fs-8'>
                                        {getHelpText('city')}
                                    </small>
                                )}
                                <span className='text-danger d-block fw-400 fs-small mt-2'>
                                    {errors['city'] ? errors['city'] : null}
                                </span>
                            </div>
                        )}

                        {/* Address */}
                        {isVisible('address') && (
                            <div className='col-md-6 mb-3'>
                                <label className='form-label'>
                                    {getLabel('address', getFormattedMessage('globally.input.address.label'))}:
                                </label>
                                {isRequired('address') && <span className='required' />}
                                <input
                                    type='text'
                                    name='address'
                                    placeholder={placeholderText('globally.input.address.placeholder.label')}
                                    className='form-control'
                                    onChange={(e) => onChangeInput(e)}
                                    value={supplierValue.address}
                                />
                                {getHelpText('address') && (
                                    <small className='text-muted d-block mt-1 fs-8'>
                                        {getHelpText('address')}
                                    </small>
                                )}
                                <span className='text-danger d-block fw-400 fs-small mt-2'>
                                    {errors['address'] ? errors['address'] : null}
                                </span>
                            </div>
                        )}

                        <ModelFooter
                            onEditRecord={singleSupplier}
                            onSubmit={onSubmit}
                            editDisabled={disabled}
                            link='/user/suppliers'
                            addDisabled={!supplierValue.name}
                        />
                    </div>
                </Form>
            </div>
        </div>
    );
};

export default connect(null, { editSupplier })(SupplierForm);
