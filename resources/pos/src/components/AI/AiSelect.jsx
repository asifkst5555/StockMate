import React, { useEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCheck, faChevronDown } from "@fortawesome/free-solid-svg-icons";

/**
 * Accessible StockMate custom dropdown with white surface, dark navy text,
 * orange selected state, and optional portal rendering for scrollable tables.
 */
const AiSelect = ({
    id,
    value,
    onChange,
    options = [],
    placeholder = "Select option...",
    ariaLabel,
    disabled = false,
    size = "md",
    align = "left",
    portal = false,
    prefixIcon = null,
    className = "",
}) => {
    const [open, setOpen] = useState(false);
    const [menuPos, setMenuPos] = useState({ top: 0, left: 0, width: 200 });
    const wrapRef = useRef(null);
    const triggerRef = useRef(null);
    const menuRef = useRef(null);

    const selectedOption = options.find((opt) => String(opt.value) === String(value));

    const updatePortalPosition = () => {
        if (!portal || !triggerRef.current || typeof window === "undefined") return;
        const rect = triggerRef.current.getBoundingClientRect();
        const estHeight = Math.min(250, options.length * 40 + 14);
        const spaceBelow = window.innerHeight - rect.bottom;
        const openUp = spaceBelow < estHeight && rect.top > estHeight;
        const menuWidth = Math.max(rect.width, 200);
        const maxLeft = Math.max(12, window.innerWidth - menuWidth - 12);
        const left = align === "right"
            ? Math.max(12, rect.right - menuWidth)
            : Math.min(rect.left, maxLeft);

        setMenuPos({
            top: openUp ? Math.max(8, rect.top - estHeight - 6) : rect.bottom + 6,
            left,
            width: menuWidth,
        });
    };

    useEffect(() => {
        if (!open) return undefined;
        updatePortalPosition();

        const onPointerDown = (e) => {
            if (
                wrapRef.current &&
                !wrapRef.current.contains(e.target) &&
                (!menuRef.current || !menuRef.current.contains(e.target))
            ) {
                setOpen(false);
            }
        };
        const onKeyDown = (e) => {
            if (e.key === "Escape") {
                setOpen(false);
                triggerRef.current?.focus();
            }
        };
        const onScrollOrResize = () => updatePortalPosition();

        document.addEventListener("mousedown", onPointerDown);
        document.addEventListener("keydown", onKeyDown);
        if (portal) {
            window.addEventListener("scroll", onScrollOrResize, true);
            window.addEventListener("resize", onScrollOrResize);
        }

        return () => {
            document.removeEventListener("mousedown", onPointerDown);
            document.removeEventListener("keydown", onKeyDown);
            if (portal) {
                window.removeEventListener("scroll", onScrollOrResize, true);
                window.removeEventListener("resize", onScrollOrResize);
            }
        };
    }, [open, portal, options.length]);

    const menuNode = open ? (
        <div
            ref={menuRef}
            role="listbox"
            aria-label={ariaLabel || placeholder}
            className={`sm-ai-select-menu ${align === "right" ? "sm-ai-select-menu--right" : ""} ${portal ? "sm-ai-select-menu--portal" : ""}`}
            style={portal ? { top: `${menuPos.top}px`, left: `${menuPos.left}px`, minWidth: `${menuPos.width}px`, width: `${menuPos.width}px` } : undefined}
        >
            {options.map((opt) => {
                const isSelected = String(opt.value) === String(value);
                return (
                    <button
                        key={String(opt.value)}
                        type="button"
                        role="option"
                        aria-selected={isSelected}
                        className={`sm-ai-select-option ${isSelected ? "is-selected" : ""}`}
                        onClick={() => {
                            onChange?.(opt.value);
                            setOpen(false);
                        }}
                    >
                        <span>
                            <span>{opt.label}</span>
                            {opt.sublabel && (
                                <span className="sm-ai-select-sub">{opt.sublabel}</span>
                            )}
                        </span>
                        {isSelected && (
                            <FontAwesomeIcon icon={faCheck} className="sm-ai-select-check" aria-hidden="true" />
                        )}
                    </button>
                );
            })}
            {options.length === 0 && (
                <div className="px-2 py-2 text-muted fs-8">No options available</div>
            )}
        </div>
    ) : null;

    return (
        <div ref={wrapRef} className={`sm-ai-select ${className}`}>
            <button
                ref={triggerRef}
                id={id}
                type="button"
                disabled={disabled}
                aria-label={ariaLabel || placeholder}
                aria-haspopup="listbox"
                aria-expanded={open}
                className={`sm-ai-select-trigger ${size === "sm" ? "sm-ai-select-trigger--sm" : ""} ${open ? "is-open" : ""}`}
                onClick={() => {
                    if (disabled) return;
                    setOpen((prev) => !prev);
                }}
            >
                <span className="sm-ai-select-value">
                    {prefixIcon && <FontAwesomeIcon icon={prefixIcon} aria-hidden="true" />}
                    <span>{selectedOption ? selectedOption.label : placeholder}</span>
                </span>
                <FontAwesomeIcon
                    icon={faChevronDown}
                    className={`sm-ai-select-caret ${open ? "is-open" : ""}`}
                    aria-hidden="true"
                />
            </button>
            {portal && typeof document !== "undefined" && document.body
                ? menuNode && createPortal(menuNode, document.body)
                : menuNode}
        </div>
    );
};

export default AiSelect;
