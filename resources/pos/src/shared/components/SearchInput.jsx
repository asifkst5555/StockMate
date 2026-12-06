import React from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faSearch, faTimes } from "@fortawesome/free-solid-svg-icons";

/**
 * Standardized accessible search input with StockMate Orange focus ring and clear button.
 */
const SearchInput = ({
    value = "",
    onChange,
    onClear,
    onSubmit,
    placeholder = "Search...",
    ariaLabel = "Search",
    id,
    className = "",
    disabled = false,
}) => {
    const handleClear = () => {
        if (onClear) {
            onClear();
        } else if (onChange) {
            onChange({ target: { value: "" } });
        }
    };

    const handleKeyDown = (e) => {
        if (e.key === "Escape" && value) {
            e.preventDefault();
            handleClear();
        } else if (e.key === "Enter" && onSubmit) {
            e.preventDefault();
            onSubmit(e);
        }
    };

    return (
        <div className={`sm-search-input-wrap ${className}`.trim()}>
            <FontAwesomeIcon icon={faSearch} className="sm-search-icon" aria-hidden="true" />
            <input
                id={id}
                type="text"
                role="searchbox"
                className="form-control sm-search-input"
                value={value}
                onChange={onChange}
                onKeyDown={handleKeyDown}
                placeholder={placeholder}
                aria-label={ariaLabel}
                disabled={disabled}
                autoComplete="off"
            />
            {value ? (
                <button
                    type="button"
                    className="sm-search-clear-btn"
                    onClick={handleClear}
                    aria-label="Clear search"
                    title="Clear search"
                >
                    <FontAwesomeIcon icon={faTimes} size="xs" />
                </button>
            ) : null}
        </div>
    );
};

export default SearchInput;
