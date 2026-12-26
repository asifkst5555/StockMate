import React, { useEffect, useMemo, useRef, useState } from "react";
import { useNavigate } from "react-router-dom";
import { useIntl } from "react-intl";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faArrowRight, faSearch, faTimes } from "@fortawesome/free-solid-svg-icons";

/**
 * Extract flat, deduplicated, authorized navigation items from an asideConfig array.
 */
export const extractAuthorizedQuickJumpItems = (menuItems = [], intl) => {
    const seen = new Set();
    const results = [];

    const formatTitle = (title) => {
        if (!title) return "";
        try {
            return intl ? intl.formatMessage({ id: `${title}`, defaultMessage: `${title}` }) : String(title);
        } catch (e) {
            return String(title);
        }
    };

    (menuItems || []).forEach((item) => {
        if (!item) return;

        const children =
            Array.isArray(item.newRoute) && item.newRoute.length > 0
                ? item.newRoute
                : Array.isArray(item.subMenu) && item.subMenu.length > 0
                  ? item.subMenu
                  : null;

        if (children) {
            const groupLabel = formatTitle(item.title);
            children.forEach((sub) => {
                if (sub?.to && !seen.has(sub.to)) {
                    seen.add(sub.to);
                    results.push({
                        to: sub.to,
                        label: formatTitle(sub.title),
                        category: groupLabel,
                    });
                }
            });
            return;
        }

        if (item.to && !seen.has(item.to)) {
            seen.add(item.to);
            results.push({
                to: item.to,
                label: formatTitle(item.title),
                category: item.group || "",
            });
        }
    });

    return results;
};

const QuickJumpSearch = ({ menuItems = [] }) => {
    const navigate = useNavigate();
    const intl = useIntl();
    const containerRef = useRef(null);
    const inputRef = useRef(null);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState("");
    const [activeIndex, setActiveIndex] = useState(0);

    const allItems = useMemo(
        () => extractAuthorizedQuickJumpItems(menuItems, intl),
        [menuItems, intl]
    );

    const matches = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) return allItems.slice(0, 8);
        return allItems
            .filter(
                (item) =>
                    item.label.toLowerCase().includes(q) ||
                    item.category.toLowerCase().includes(q) ||
                    item.to.toLowerCase().includes(q)
            )
            .slice(0, 10);
    }, [allItems, query]);

    useEffect(() => {
        setActiveIndex(0);
    }, [query, open]);

    // Global Cmd+K / Ctrl+K shortcut
    useEffect(() => {
        const onKeyDown = (e) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === "k") {
                e.preventDefault();
                setOpen(true);
                setTimeout(() => inputRef.current?.focus(), 10);
            }
        };
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, []);

    // Outside-click dismissal
    useEffect(() => {
        const onMouseDown = (e) => {
            if (containerRef.current && !containerRef.current.contains(e.target)) {
                setOpen(false);
            }
        };
        document.addEventListener("mousedown", onMouseDown);
        return () => document.removeEventListener("mousedown", onMouseDown);
    }, []);

    const handleSelect = (item) => {
        if (!item?.to) return;
        setOpen(false);
        setQuery("");
        navigate(item.to);
    };

    const handleKeyDown = (e) => {
        if (e.key === "Escape") {
            setOpen(false);
            inputRef.current?.blur();
        } else if (e.key === "ArrowDown") {
            e.preventDefault();
            setOpen(true);
            setActiveIndex((prev) => (matches.length ? (prev + 1) % matches.length : 0));
        } else if (e.key === "ArrowUp") {
            e.preventDefault();
            setOpen(true);
            setActiveIndex((prev) =>
                matches.length ? (prev - 1 + matches.length) % matches.length : 0
            );
        } else if (e.key === "Enter" && open && matches[activeIndex]) {
            e.preventDefault();
            handleSelect(matches[activeIndex]);
        }
    };

    if (allItems.length === 0) {
        return null;
    }

    return (
        <div ref={containerRef} className="sm-quick-jump position-relative">
            <button
                type="button"
                className="sm-header-icon-btn d-md-none"
                aria-label="Quick jump search"
                onClick={() => {
                    setOpen((prev) => !prev);
                    setTimeout(() => inputRef.current?.focus(), 20);
                }}
            >
                <FontAwesomeIcon icon={faSearch} />
            </button>

            <div className={`sm-quick-jump-input-wrap ${open ? "is-open-mobile" : "d-none d-md-flex"}`}>
                <FontAwesomeIcon icon={faSearch} className="sm-quick-jump-icon" aria-hidden="true" />
                <input
                    ref={inputRef}
                    type="text"
                    className="sm-quick-jump-input"
                    placeholder="Quick jump..."
                    aria-label="Quick jump navigation"
                    value={query}
                    onFocus={() => setOpen(true)}
                    onChange={(e) => {
                        setQuery(e.target.value);
                        setOpen(true);
                    }}
                    onKeyDown={handleKeyDown}
                />
                {query ? (
                    <button
                        type="button"
                        className="sm-quick-jump-clear"
                        aria-label="Clear quick jump"
                        onClick={() => {
                            setQuery("");
                            inputRef.current?.focus();
                        }}
                    >
                        <FontAwesomeIcon icon={faTimes} />
                    </button>
                ) : (
                    <kbd className="sm-quick-jump-kbd d-none d-lg-inline-flex">⌘K</kbd>
                )}
            </div>

            {open && (
                <div className="sm-quick-jump-menu" role="listbox" aria-label="Quick jump results">
                    {matches.length === 0 ? (
                        <div className="sm-quick-jump-empty">No matching pages found</div>
                    ) : (
                        matches.map((item, idx) => (
                            <button
                                key={item.to}
                                type="button"
                                role="option"
                                aria-selected={idx === activeIndex}
                                className={`sm-quick-jump-item ${idx === activeIndex ? "is-active" : ""}`}
                                onMouseEnter={() => setActiveIndex(idx)}
                                onClick={() => handleSelect(item)}
                            >
                                <div className="sm-quick-jump-item-copy">
                                    <span className="sm-quick-jump-item-label">{item.label}</span>
                                    {item.category ? (
                                        <span className="sm-quick-jump-item-cat">{item.category}</span>
                                    ) : null}
                                </div>
                                <FontAwesomeIcon icon={faArrowRight} className="sm-quick-jump-arrow" />
                            </button>
                        ))
                    )}
                </div>
            )}
        </div>
    );
};

export default QuickJumpSearch;
