import React from "react";
import PropTypes from "prop-types";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faArrowsLeftRight } from "@fortawesome/free-solid-svg-icons";
import { getFormattedMessage } from "../sharedMethod";

/**
 * TableScrollHint:
 * Renders a compact, visually consistent scroll guidance badge in the toolbar.
 * Desktop: "Scroll horizontally to view all columns"
 * Mobile: "Swipe left/right to view more columns"
 */
export const TableScrollHint = ({ canScroll }) => {
    if (!canScroll) return null;

    return (
        <div
            className="table-scroll-hint me-2 mb-2 d-inline-flex align-items-center"
            title="Table has horizontal overflow"
            role="status"
            aria-live="polite"
        >
            <FontAwesomeIcon icon={faArrowsLeftRight} className="scroll-hint-icon" />
            <span className="d-none d-md-inline">
                {getFormattedMessage("table.scroll.hint.desktop") ||
                    "Scroll horizontally to view all columns"}
            </span>
            <span className="d-inline d-md-none">
                {getFormattedMessage("table.scroll.hint.mobile") ||
                    "Swipe left/right to view more columns"}
            </span>
        </div>
    );
};

TableScrollHint.propTypes = {
    canScroll: PropTypes.bool,
};

/**
 * TableEdgeIndicators:
 * Renders subtle left/right fade gradients when content extends beyond viewport.
 * Non-blocking (pointer-events: none) and respects sticky columns.
 */
export const TableEdgeIndicators = () => {
    return null;
};

TableEdgeIndicators.propTypes = {
    canScroll: PropTypes.bool,
    hasLeft: PropTypes.bool,
    hasRight: PropTypes.bool,
    hasStickyAction: PropTypes.bool,
};

/**
 * TableScrollProgress:
 * Renders a subtle horizontal progress bar below the table that updates during scroll.
 */
export const TableScrollProgress = ({ canScroll, scrollPercent }) => {
    if (!canScroll) return null;

    return (
        <div
            className="table-scroll-progress-container"
            title={`Horizontal Scroll: ${Math.round(scrollPercent)}%`}
            role="progressbar"
            aria-valuenow={Math.round(scrollPercent)}
            aria-valuemin="0"
            aria-valuemax="100"
        >
            <div
                className="table-scroll-progress-bar"
                style={{ width: `${scrollPercent}%` }}
            />
        </div>
    );
};

TableScrollProgress.propTypes = {
    canScroll: PropTypes.bool,
    scrollPercent: PropTypes.number,
};

export default {
    TableScrollHint,
    TableEdgeIndicators,
    TableScrollProgress,
};
