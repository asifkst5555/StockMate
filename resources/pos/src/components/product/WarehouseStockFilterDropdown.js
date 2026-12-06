import React, { useEffect, useMemo, useRef, useState } from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCheck, faChevronDown } from "@fortawesome/free-solid-svg-icons";

const WarehouseStockFilterDropdown = ({
    id = "admin-product-warehouse-filter",
    labelId = "admin-product-warehouse-filter-label",
    value = "all",
    warehouses = [],
    onChange,
}) => {
    const [isOpen, setIsOpen] = useState(false);
    const [highlightedIndex, setHighlightedIndex] = useState(0);
    const containerRef = useRef(null);
    const triggerRef = useRef(null);

    const options = useMemo(
        () => [
            { value: "all", label: "All Warehouses (Total)" },
            ...(Array.isArray(warehouses) ? warehouses : []).map((wh) => ({
                value: String(wh.id ?? wh.name),
                label: wh.name,
            })),
        ],
        [warehouses]
    );

    const selectedIndex = Math.max(
        0,
        options.findIndex((opt) => opt.value === String(value))
    );
    const selectedOption = options[selectedIndex] || options[0];

    useEffect(() => {
        if (!isOpen) return undefined;

        const handleOutsideClick = (event) => {
            if (
                containerRef.current &&
                !containerRef.current.contains(event.target)
            ) {
                setIsOpen(false);
            }
        };

        document.addEventListener("mousedown", handleOutsideClick);
        return () => document.removeEventListener("mousedown", handleOutsideClick);
    }, [isOpen]);

    const openMenu = () => {
        setHighlightedIndex(selectedIndex);
        setIsOpen(true);
    };

    const selectOption = (option) => {
        if (typeof onChange === "function") {
            onChange(option.value);
        }
        setIsOpen(false);
        triggerRef.current?.focus();
    };

    const handleTriggerKeyDown = (e) => {
        if (e.key === "ArrowDown") {
            e.preventDefault();
            if (!isOpen) {
                openMenu();
            } else {
                setHighlightedIndex((prev) =>
                    prev + 1 < options.length ? prev + 1 : 0
                );
            }
        } else if (e.key === "ArrowUp") {
            e.preventDefault();
            if (!isOpen) {
                openMenu();
            } else {
                setHighlightedIndex((prev) =>
                    prev - 1 >= 0 ? prev - 1 : options.length - 1
                );
            }
        } else if (e.key === "Home" && isOpen) {
            e.preventDefault();
            setHighlightedIndex(0);
        } else if (e.key === "End" && isOpen) {
            e.preventDefault();
            setHighlightedIndex(options.length - 1);
        } else if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            if (!isOpen) {
                openMenu();
            } else if (options[highlightedIndex]) {
                selectOption(options[highlightedIndex]);
            }
        } else if (e.key === "Escape" && isOpen) {
            e.preventDefault();
            setIsOpen(false);
            triggerRef.current?.focus();
        } else if (e.key === "Tab" && isOpen) {
            setIsOpen(false);
        }
    };

    return (
        <div className="sm-wh-dropdown" ref={containerRef}>
            <button
                ref={triggerRef}
                id={id}
                type="button"
                className={`sm-wh-dropdown__trigger ${
                    isOpen ? "is-open" : ""
                }`}
                aria-haspopup="listbox"
                aria-expanded={isOpen}
                aria-labelledby={`${labelId} ${id}`}
                onClick={() => (isOpen ? setIsOpen(false) : openMenu())}
                onKeyDown={handleTriggerKeyDown}
            >
                <span className="sm-wh-dropdown__trigger-label">
                    {selectedOption?.label}
                </span>
                <FontAwesomeIcon
                    icon={faChevronDown}
                    className={`sm-wh-dropdown__caret ${
                        isOpen ? "is-open" : ""
                    }`}
                    aria-hidden="true"
                />
            </button>

            {isOpen && (
                <ul
                    role="listbox"
                    aria-labelledby={labelId}
                    className="sm-wh-dropdown__menu"
                >
                    {options.map((opt, idx) => {
                        const isSelected = opt.value === selectedOption?.value;
                        const isHighlighted = idx === highlightedIndex;
                        return (
                            <li
                                key={opt.value}
                                role="option"
                                aria-selected={isSelected}
                                className={`sm-wh-dropdown__option ${
                                    isSelected ? "is-selected" : ""
                                } ${isHighlighted ? "is-highlighted" : ""}`}
                                onMouseEnter={() => setHighlightedIndex(idx)}
                                onMouseDown={(e) => {
                                    e.preventDefault();
                                    selectOption(opt);
                                }}
                            >
                                <span className="sm-wh-dropdown__option-text">
                                    {opt.label}
                                </span>
                                {isSelected && (
                                    <FontAwesomeIcon
                                        icon={faCheck}
                                        className="sm-wh-dropdown__check"
                                        aria-hidden="true"
                                    />
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
};

export default WarehouseStockFilterDropdown;
