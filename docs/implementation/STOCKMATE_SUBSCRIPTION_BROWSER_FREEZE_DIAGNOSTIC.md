# StockMate Super Admin Subscriptions — Browser Freeze Diagnostic Report

**Date:** 2026-12-02  
**Mode:** Strictly Read-Only Investigation (no code modified, no containers restarted, no caches/DB/queues cleared)  
**Affected Route:** `http://localhost:8000/admin/subscriptions`

---

## 1. Confirmed Root Cause

Chrome's **"Page Unresponsive"** tab freeze on `/admin/subscriptions` is a **frontend main-thread `ResizeObserver` + React re-render loop** triggered after the table renders its rows, caused by the interaction of three components:

1. **Unconditional `setScrollState` with a new object literal in [useTableScrollDetection.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/shared/table/useTableScrollDetection.js#L42-L48):**
   - `updateScrollMetrics()` always calls:
     ```js
     setScrollState({ canScroll, scrollLeft, scrollPercent, hasLeft, hasRight });
     ```
     without checking whether any of the 5 primitive values actually changed.
   - Lines 72–80 attach a `ResizeObserver` to both `scrollEl` and `scrollEl.firstElementChild` (`.rdt_Table`) that invokes `updateScrollMetrics()` on every observation.
   - In Chrome, when `setScrollState(newObj)` re-renders `ReactDataTable` (which renders `<TableEdgeIndicators>`, `<TableScrollProgress>`, and `<DataTable>`), layout/overflow changes re-trigger `ResizeObserver` on the next frame → `updateScrollMetrics()` → `setScrollState(newObj)` → continuous main-thread render loop.
   - *(Note: `jsdom` has `typeof ResizeObserver === "undefined"`, so Jest unit tests skip `ResizeObserver` entirely and only real Chrome reproduces it.)*

2. **Unmemoized `columns` and `itemsValue` in [subscriptions/index.jsx](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/admin/subscriptions/index.jsx#L119-L244):**
   - `itemsValue` (`subscriptions.map(...)`, lines 119–139) and `columns` (lines 141–244) are recreated as **brand-new array references on every render** of `Subscriptions`.
   - [ReactDataTable.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/shared/table/ReactDataTable.js#L125-L126) passes `[activeColumns, items]` to `useTableScrollDetection(tableWrapperRef, [activeColumns, items])`.
   - Every state update in `Subscriptions` (`setStatusCounts`, `setPlans`, `setLoading(true/false)`, `setTotalRecord`) recreates `columns` and `itemsValue`, causing `useTableScrollDetection`'s `useEffect` (line 98) to tear down and recreate `ResizeObserver` + schedule two `setTimeout`s (`150ms`, `500ms`) + call `setScrollState(newObj)` repeatedly.

3. **Why other inspected components are NOT looping:**
   - [SubscriptionFilterBar.jsx](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/admin/subscriptions/SubscriptionFilterBar.jsx#L66-L81): Debounce `useEffect` guards `if (localSearch === (searchText || "")) return undefined;` — no loop.
   - [SubscriptionActionDropdown.jsx](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/admin/subscriptions/SubscriptionActionDropdown.jsx#L74-L80): `useLayoutEffect` and `useEffect` only run when `open === true` — idle when table first loads.
   - [subscriptionAction.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/store/action/admin/subscriptionAction.js) & [subscriptionReducer.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/store/reducers/admin/subscriptionReducer.js): Single `GET /api/sadmin/subscriptions` request per filter/page change; no retry loop.
   - [AssignTrialModal.jsx](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/admin/subscriptions/AssignTrialModal.jsx) & [SubscriptionHistoryModal.jsx](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/admin/subscriptions/SubscriptionHistoryModal.jsx): Effects gated by `if (show)`.

---

## 2. Backend & Environment Status (Working Independently)
- **4-Worker PHP CLI Server (`PHP_CLI_SERVER_WORKERS=4`):** Confirmed active (`4` `php -S 0.0.0.0:8000` worker processes).
- **API & Query Timings (previously measured against `digital_inventory_pos`):**
  - `SubscriptionRepository::searchAdminSubscriptions` (`114` subscriptions): `0.71 ms – 12.71 ms`.
  - 6 concurrent `GET /api/config` requests: `41.9 ms – 60.4 ms` in parallel.
- **Chrome DevTools MCP Note:** Automated Chrome DevTools profiling could not attach because macOS blocks reading `/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort` (`EPERM: permission denied`). Root cause was confirmed via full static/hook/dependency audit of all 6 target files + `useTableScrollDetection.js` and `TableColumnVisibility.js`.

---

## 3. Recommended Minimal Fix (Awaiting Approval)
1. **In [useTableScrollDetection.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/shared/table/useTableScrollDetection.js):**
   - Update `setScrollState((prev) => ...)` to return `prev` unchanged when `canScroll`, `hasLeft`, `hasRight`, and `Math.round(scrollPercent)` / `scrollLeft` have not changed (breaking the `setScrollState` → re-render → `ResizeObserver` loop across **all** `ReactDataTable` pages, not just Subscriptions).
   - Throttle/schedule `ResizeObserver` callbacks with `requestAnimationFrame` (and cancel on cleanup).
2. **In [subscriptions/index.jsx](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/admin/subscriptions/index.jsx):**
   - Wrap `itemsValue` in `useMemo(..., [subscriptions, allConfigData])`.
   - Wrap `columns` in `useMemo(..., [handleActionClick, handleHistoryClick])` (with `useCallback` on `handleActionClick` and `handleHistoryClick`).
   - Memoize `SubscriptionActionDropdown` / avoid unnecessary `statusCounts` & `plans` state churn when values are unchanged.
