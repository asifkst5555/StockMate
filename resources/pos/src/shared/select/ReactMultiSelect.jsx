import React from "react";
import { Form } from "react-bootstrap-v5";
import Select from "react-select";
import makeAnimated from "react-select/animated";
import { createOrangeSelectStyles, orangeSelectTheme } from "./orangeSelectTheme";
import { getFormattedMessage } from "../sharedMethod";

const animatedComponents = makeAnimated();

const customStyles = createOrangeSelectStyles({
    control: (provided) => ({
        ...provided,
        minHeight: "40px",
        height: "auto",
        paddingTop: "2px",
        paddingBottom: "2px",
    }),
    valueContainer: (provided) => ({
        ...provided,
        padding: "2px 8px",
        gap: "4px",
        flexWrap: "wrap",
    }),
});

const ReactMultiSelect = ({
    title,
    isRequired,
    placeholder,
    value = null,
    defaultValue = null,
    onChange,
    errors = "",
    option,
    isDisabled = false,
    menuPortal = true,
}) => {
    return (
        <Form.Group className="form-group w-100" controlId="formBasic">
            {title ? <Form.Label>{title} :</Form.Label> : ""}
            {isRequired ? "" : <span className="required" />}
            <Select
                className="sm-themed-select sm-multi-select"
                classNamePrefix="sm-select"
                placeholder={placeholder}
                components={animatedComponents}
                isMulti
                isDisabled={isDisabled}
                value={value}
                defaultValue={defaultValue}
                onChange={onChange}
                options={option}
                theme={orangeSelectTheme}
                styles={customStyles}
                menuPlacement="auto"
                menuPosition={menuPortal ? "fixed" : "absolute"}
                menuPortalTarget={
                    menuPortal && typeof document !== "undefined" ? document.body : undefined
                }
                noOptionsMessage={() => getFormattedMessage("no-option.label")}
            />
            {errors ? (
                <span className="text-danger d-block fw-400 fs-small mt-2">
                    {errors ? errors : null}
                </span>
            ) : null}
        </Form.Group>
    );
};

export default ReactMultiSelect;
