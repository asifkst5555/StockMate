import { useState, useEffect, useCallback, useRef } from "react";

/**
 * Custom hook to detect horizontal overflow, scroll position, and edge boundaries
 * on react-data-table-component's scrollable container.
 *
 * @param {React.RefObject} containerRef - Ref attached to the data-table wrapper element
 * @param {Array} dependencies - Additional dependencies to trigger recalculation (e.g. columns, items)
 * @returns {Object} { canScroll, scrollLeft, scrollPercent, hasLeft, hasRight }
 */
export function useTableScrollDetection(containerRef, dependencies = []) {
    const [scrollState, setScrollState] = useState({
        canScroll: false,
        scrollLeft: 0,
        scrollPercent: 0,
        hasLeft: false,
        hasRight: false,
    });

    const rafIdRef = useRef(null);

    const updateScrollMetrics = useCallback(() => {
        const root = containerRef?.current;
        if (!root) return;

        // react-data-table-component creates a ResponsiveWrapper div with overflow-x: auto
        const scrollEl =
            root.querySelector('[class*="ResponsiveWrapper"]') ||
            root.querySelector('div[style*="overflow"]') ||
            root.querySelector(".rdt_Table")?.parentElement ||
            root;

        if (!scrollEl) return;

        const { scrollWidth, clientWidth, scrollLeft } = scrollEl;
        const maxScroll = Math.max(0, scrollWidth - clientWidth);
        const canScroll = maxScroll > 4; // Tolerance for fractional subpixels
        const hasLeft = canScroll && scrollLeft > 6;
        const hasRight = canScroll && scrollLeft < maxScroll - 6;
        const scrollPercent = canScroll
            ? Math.min(100, Math.max(0, Math.round((scrollLeft / maxScroll) * 100)))
            : 0;

        setScrollState((prev) => {
            if (
                prev.canScroll === canScroll &&
                prev.scrollLeft === scrollLeft &&
                prev.scrollPercent === scrollPercent &&
                prev.hasLeft === hasLeft &&
                prev.hasRight === hasRight
            ) {
                return prev;
            }
            return {
                canScroll,
                scrollLeft,
                scrollPercent,
                hasLeft,
                hasRight,
            };
        });
    }, [containerRef]);

    useEffect(() => {
        const root = containerRef?.current;
        if (!root) return undefined;

        const scrollEl =
            root.querySelector('[class*="ResponsiveWrapper"]') ||
            root.querySelector('div[style*="overflow"]') ||
            root.querySelector(".rdt_Table")?.parentElement ||
            root;

        if (!scrollEl) return undefined;

        updateScrollMetrics();

        const scheduleMetricsUpdate = () => {
            if (rafIdRef.current !== null) return;
            if (typeof window !== "undefined" && typeof window.requestAnimationFrame === "function") {
                rafIdRef.current = window.requestAnimationFrame(() => {
                    rafIdRef.current = null;
                    updateScrollMetrics();
                });
            } else {
                updateScrollMetrics();
            }
        };

        const onScroll = () => {
            updateScrollMetrics();
        };

        scrollEl.addEventListener("scroll", onScroll, { passive: true });

        let ro = null;
        if (typeof ResizeObserver !== "undefined") {
            ro = new ResizeObserver(() => {
                scheduleMetricsUpdate();
            });
            ro.observe(scrollEl);
            if (scrollEl.firstElementChild) {
                ro.observe(scrollEl.firstElementChild);
            }
        }

        const onWindowResize = () => {
            scheduleMetricsUpdate();
        };
        window.addEventListener("resize", onWindowResize);

        // Timers for fonts, SVG icons, and dynamic child mounts
        const t1 = setTimeout(updateScrollMetrics, 150);
        const t2 = setTimeout(updateScrollMetrics, 500);

        return () => {
            if (
                rafIdRef.current !== null &&
                typeof window !== "undefined" &&
                typeof window.cancelAnimationFrame === "function"
            ) {
                window.cancelAnimationFrame(rafIdRef.current);
                rafIdRef.current = null;
            }
            scrollEl.removeEventListener("scroll", onScroll);
            if (ro) ro.disconnect();
            window.removeEventListener("resize", onWindowResize);
            clearTimeout(t1);
            clearTimeout(t2);
        };
    }, [containerRef, updateScrollMetrics, ...dependencies]);

    return scrollState;
}

export default useTableScrollDetection;
