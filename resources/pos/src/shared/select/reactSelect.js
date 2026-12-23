import React, { useEffect } from 'react';
import { Form } from 'react-bootstrap-v5';
import Select from 'react-select';
import { createOrangeSelectStyles, orangeSelectStyles, orangeSelectTheme } from './orangeSelectTheme';
import { useDispatch, useSelector } from "react-redux";
import { getFormattedMessage } from '../sharedMethod';

const compactStyles = createOrangeSelectStyles({
    control: (base) => ({
        ...base,
        minHeight: "34px",
        borderRadius: "8px",
    }),
    valueContainer: (base) => ({
        ...base,
        padding: "1px 8px",
        fontSize: "13px",
    }),
    dropdownIndicator: (base) => ({
        ...base,
        padding: "4px 6px",
    }),
});

const ReactSelect = ( props ) => {
    const {
        isCustomWidth,
        title,
        placeholder,
        data,
        defaultValue,
        onChange,
        errors,
        value,
        isRequired,
        multiLanguageOption,
        isWarehouseDisable,
        addSearchItems,
        formatOptionLabel,
        isSearchable = true,
        isClearable = false,
        isDisabled = false,
        menuPortal = false,
        size = "md",
        inputId,
        filterOption,
    } = props;
    const dispatch = useDispatch();
    const isOptionDisabled = useSelector( ( state ) => state.isOptionDisabled );

    const option = data && data?.length > 0 ? data?.map( ( da ) => {
        return {
            ...da,
            value: da.value ? da.value : da.id,
            label: da.label ? da.label : da?.attributes?.symbol ? da?.attributes?.symbol : da?.attributes?.name
        }
    } ) : multiLanguageOption && multiLanguageOption?.length > 0 &&  multiLanguageOption?.map( ( option ) => {
        return {
            value: option.id,
            label: option.name
        }
    } )

    useEffect( () => {
        addSearchItems ? dispatch( { type: 'DISABLE_OPTION', payload: true } ) : dispatch( { type: 'DISABLE_OPTION', payload: false } )
    }, [] );

    return (
        <Form.Group className={isCustomWidth ? 'form-group w-117px' : 'form-group w-100'} controlId='formBasic'>
            {title ? <Form.Label>{title}{isRequired ? '' : <span className='required' />}:</Form.Label> : ''}
            {!title && !isRequired ? <span className='required' /> : null}
            <Select
                className="sm-themed-select"
                classNamePrefix="sm-select"
                inputId={inputId}
                placeholder={placeholder}
                value={value}
                defaultValue={defaultValue}
                onChange={onChange}
                options={option}
                theme={orangeSelectTheme}
                styles={size === "sm" ? compactStyles : orangeSelectStyles}
                menuPlacement="auto"
                menuPosition={menuPortal ? "fixed" : "absolute"}
                menuPortalTarget={menuPortal && typeof document !== "undefined" ? document.body : undefined}
                noOptionsMessage={() => getFormattedMessage( 'no-option.label' )}
                isDisabled={isDisabled || (isWarehouseDisable ? isOptionDisabled : false)}
                isSearchable={isSearchable}
                isClearable={isClearable}
                {...(formatOptionLabel ? { formatOptionLabel } : {})}
                {...(filterOption ? { filterOption } : {})}
            />
            {errors ? <span className='text-danger d-block fw-400 fs-small mt-2'>{errors ? errors : null}</span> : null}
        </Form.Group>
    )
};
export default ReactSelect;
