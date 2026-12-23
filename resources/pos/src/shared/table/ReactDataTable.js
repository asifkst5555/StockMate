import React, { useState, useEffect, useMemo, useRef } from "react";
import { constants, Filters } from "../../constants";
import { Button, Col } from "react-bootstrap-v5";
import { useDispatch } from "react-redux";
import PropTypes from "prop-types";
import DataTable from "react-data-table-component";
import SearchInput from "../components/SearchInput";
import { renderSortIcons } from "../../config/sortConfig";
import TableButton from "../action-buttons/TableButton";
import EmptyComponent from "../../components/empty-component/EmptyComponent";
import { getFormattedMessage, placeholderText } from "../sharedMethod";
import DateRangePicker from "../datepicker/DateRangePicker";
import FilterDropdown from "../filterMenu/FilterDropdown";
import { setProductUnitId } from "../../store/action/productUnitIdAction";
import { callFetchDataApi } from "../../store/action/updateBrand";
import { callImportProductApi } from "../../store/action/importProductApiAction";
import { useTableScrollDetection } from "./useTableScrollDetection";
import {
    TableScrollHint,
    TableEdgeIndicators,
    TableScrollProgress,
} from "./TableScrollGuidance";
import TableColumnVisibility, {
    useColumnVisibility,
} from "./TableColumnVisibility";
import "./TableScrollGuidance.css";

const ReactDataTable = (props) => {
    const {
        columns = [],
        tableKey,
        isScrollGuidance = true,
        isColumnVisibility = true,
        protectedColumns = [],
        AddButton,
        items,
        buttonValue,
        to,
        defaultLimit = Filters.OBJ.page,
        onChange,
        totalRows,
        isCallSaleApi,
        isCallFetchDataApi,
        paginationRowsPerPageOptions = [10, 25, 50, 100],
        isLoading,
        isShowDateRangeField,
        isShowFilterField,
        isWarehouseType,
        warehouseOptions,
        isStatus,
        isPaymentStatus,
        warehouseValue,
        isUnitFilter,
        title,
        isPdf,
        isReportPdf,
        isEXCEL,
        onExcelClick,
        isShowSearch,
        isPaymentType,
        subHeader = true,
        buttonImport,
        goToImport,
        isTransferStatus,
        isExport,
        customerId,
        onReportPdfClick,
        importBtnTitle,
        goToImportProduct,
        isExportDropdown,
        isImportDropdown,
        isProductCategoryFilter,
        isBrandFilter,
        brandFilterTitle,
        productCategoryFilterTitle,
        callAPIAfterImport,
        pagination = true,
        selectableRows = false,
        toolbarVariant = "default",
        searchPlaceholder = "",
        isLifecycleFilter = false,
        lifecycleMode = "master",
    } = props;
    const [perPage, setPerPages] = useState(defaultLimit);
    const [productsSearchValue, setProductsSearchValue] = useState("");
    const productsSearchTimerRef = useRef(null);
    const defaultSearchPlaceholder =
        searchPlaceholder ||
        placeholderText("dataTable.searchBar.placeholder.label") ||
        "Search...";
    const [pageSize, setPageSize] = useState(Filters.OBJ.pageSize);
    const [adminName, setAdminName] = useState(Filters.OBJ.adminName);
    const [created_at] = useState(Filters.OBJ.created_at);
    const [order_By, setOrderBy] = useState(Filters.OBJ.order_By);
    const [direction, setDirection] = useState(Filters.OBJ.direction);
    const [currentPage, setCurrentPage] = useState(1);
    const [searchText, setSearchText] = useState("");
    const [selectDate, setSelectDate] = useState();
    const [paymentStatus, setPaymentStatus] = useState();
    const [paymentType, setPaymentType] = useState();
    const [tableWarehouseValue, setTableWarehouseValue] = useState();
    const [status, setStatus] = useState();
    const [lifecycleFilter, setLifecycleFilter] = useState(
        lifecycleMode === "transaction" ? "all" : "active"
    );
    const [transferStatus, setTransferStatus] = useState();
    const [productUnit, setProductUnit] = useState();
    const [brand, setBrand] = useState();
    const [productCategory, setProductCategory] = useState(() => {
        try {
            const params = new URLSearchParams(window.location.search);
            const catId = params.get("category_id");
            return catId ? { value: catId, label: "" } : undefined;
        } catch (e) {
            return undefined;
        }
    });

    const [show, setShow] = useState(false);
    const dispatch = useDispatch();

    const tableWrapperRef = useRef(null);

    // Column Visibility Hook
    const {
        visibleKeys,
        visibleColumns,
        toggleColumn,
        showAllColumns,
        resetToDefaults,
        isColumnProtected: checkProtected,
    } = useColumnVisibility(tableKey || title, columns, protectedColumns);

    const isActionColumn = (c) => {
        if (!c) return false;
        if (c.className?.includes("sticky")) return true;
        if (c.id === "action" || c.id === "actions") return true;
        if (typeof c.name === "string" && c.name.toLowerCase().includes("action")) {
            return true;
        }
        if (
            c.name?.props?.id &&
            String(c.name.props.id).toLowerCase().includes("action.column.label")
        ) {
            return true;
        }
        if (c.right === true && c.button === true && c.ignoreRowClick === true) {
            return true;
        }
        return false;
    };

    const activeColumns = isColumnVisibility ? visibleColumns : columns;

    // Normalize Action columns without an explicit width so header & body share 132px
    // instead of falling back to react-data-table-component's narrow 100px button default.
    const tableColumns = useMemo(
        () =>
            activeColumns.map((c, idx) => {
                if (
                    idx === activeColumns.length - 1 &&
                    isActionColumn(c) &&
                    !c.width &&
                    !c.minWidth
                ) {
                    return { ...c, width: "132px" };
                }
                return c;
            }),
        [activeColumns]
    );

    // Horizontal Scroll Detection Hook
    const { canScroll, scrollPercent, hasLeft, hasRight } =
        useTableScrollDetection(tableWrapperRef, [activeColumns, items]);

    // Detect if table's last visible column is an Action column (never make data columns sticky)
    const hasStickyAction = useMemo(() => {
        if (!activeColumns.length) return false;
        return isActionColumn(activeColumns[activeColumns.length - 1]);
    }, [activeColumns]);


    useEffect(() => {
        if (isCallFetchDataApi) {
            onChangeDidMount(currentPage);
            dispatch(callFetchDataApi(false));
        }
    }, [isCallFetchDataApi]);

    useEffect(() => {
        if (callAPIAfterImport) {
            onChangeDidMount(currentPage);
            dispatch(callImportProductApi(false));
        }
    }, [callAPIAfterImport]);

    useEffect(() => {
        onChangeDidMount(currentPage);
    }, [
        currentPage,
        status,
        transferStatus,
        productUnit,
        warehouseValue,
        tableWarehouseValue,
        isCallSaleApi,
        paymentStatus,
        paymentType,
        perPage,
        order_By,
        direction,
        searchText,
        pageSize,
        // totalRows,
        selectDate,
        brand,
        productCategory,
        customerId,
        lifecycleFilter,
    ]);

    const handleSearch = (searchText) => {
        handlePageChange(1);
        setSearchText(searchText);
    };

    const handleProductsSearchChange = (e) => {
        const nextValue = e.target.value;
        setProductsSearchValue(nextValue);
        if (productsSearchTimerRef.current) {
            clearTimeout(productsSearchTimerRef.current);
        }
        productsSearchTimerRef.current = setTimeout(() => {
            handleSearch(nextValue);
        }, 500);
    };

    const handleProductsSearchClear = () => {
        if (productsSearchTimerRef.current) {
            clearTimeout(productsSearchTimerRef.current);
        }
        setProductsSearchValue("");
        handleSearch("");
    };

    const handleProductsSearchSubmit = (e) => {
        if (e) e.preventDefault();
        if (productsSearchTimerRef.current) {
            clearTimeout(productsSearchTimerRef.current);
        }
        handleSearch(productsSearchValue);
    };

    useEffect(() => {
        return () => {
            if (productsSearchTimerRef.current) {
                clearTimeout(productsSearchTimerRef.current);
            }
        };
    }, []);

    const onDateSelector = (date) => {
        setSelectDate(date.params);
        dispatch({ type: constants.DATE_ACTION, payload: date.params });
    };

    const customSort = (column, sortDirection) => {
        if (column) {
            setOrderBy(column.sortField);
            setDirection(sortDirection);
        }
    };

    const onResetClick = () => {
        dispatch(setProductUnitId(0));
        setStatus({ label: "All", value: "0" });
        setPaymentStatus({ label: "All", value: "0" });
        setPaymentType({ label: "All", value: "0" });
        setTableWarehouseValue({ label: "All", value: "0" });
        setBrand({ label: "All", value: "0" });
        setProductCategory({ label: "All", value: "0" });
        dispatch({ type: "ON_TOGGLE", payload: false });
    };

    const onWarehouseChange = (obj) => {
        setTableWarehouseValue(obj);
        dispatch({ type: "ON_TOGGLE", payload: false });
    };

    const subHeaderComponentMemo = React.useMemo(() => {
        const hasActions = Boolean(
            isShowFilterField ||
                (isColumnVisibility && columns && columns.length > 1) ||
                AddButton ||
                isPdf ||
                isReportPdf ||
                isEXCEL ||
                isExport ||
                isShowDateRangeField ||
                buttonImport ||
                buttonValue
        );

        if (isShowSearch && !hasActions) {
            return null;
        }

        return (
            <div
                className="sm-products-toolbar sm-table-toolbar"
                data-testid={
                    toolbarVariant === "products-orange"
                        ? "products-search-toolbar"
                        : "datatable-toolbar"
                }
            >
                {!isShowSearch ? (
                    <div className="sm-products-toolbar__search">
                        <SearchInput
                            id={
                                toolbarVariant === "products-orange"
                                    ? "products-search-input"
                                    : undefined
                            }
                            value={productsSearchValue}
                            onChange={handleProductsSearchChange}
                            onClear={handleProductsSearchClear}
                            onSubmit={handleProductsSearchSubmit}
                            placeholder={defaultSearchPlaceholder}
                            ariaLabel={defaultSearchPlaceholder}
                        />
                    </div>
                ) : null}

                <div className="sm-products-toolbar__actions">
                    {isScrollGuidance && <TableScrollHint canScroll={canScroll} />}
                    {isLifecycleFilter ? (
                        <select
                            className="form-select form-select-sm"
                            style={{ width: "auto", minWidth: "150px" }}
                            aria-label="Lifecycle Filter"
                            value={lifecycleFilter}
                            onChange={(e) => {
                                handlePageChange(1);
                                setLifecycleFilter(e.target.value);
                            }}
                        >
                            {lifecycleMode === "transaction" ? (
                                <>
                                    <option value="all">All States</option>
                                    <option value="posted">Posted Only</option>
                                    <option value="voided">Voided</option>
                                    <option value="reversed">Reversed</option>
                                </>
                            ) : (
                                <>
                                    <option value="active">Active Only</option>
                                    <option value="archived">Archived</option>
                                    <option value="all">All (incl. Archived)</option>
                                </>
                            )}
                        </select>
                    ) : null}
                    {isShowFilterField ? (
                        <FilterDropdown
                            show={show}
                            productUnit={productUnit}
                            setProductUnitData={setProductUnit}
                            setProductCategoryData={setProductCategory}
                            setBrandData={setBrand}
                            setStatusData={setStatus}
                            setTransferStatusData={setTransferStatus}
                            setPaymentTypeData={setPaymentType}
                            setPaymentStatusData={setPaymentStatus}
                            onExcelClick={onExcelClick}
                            goToImport={goToImport}
                            paymentStatus={paymentStatus}
                            status={status}
                            title={title}
                            isPaymentStatus={isPaymentStatus}
                            paymentType={paymentType}
                            isPaymentType={isPaymentType}
                            isStatus={isStatus}
                            isTransferStatus={isTransferStatus}
                            transferStatus={transferStatus}
                            setShow={setShow}
                            isWarehouseType={isWarehouseType}
                            onWarehouseChange={onWarehouseChange}
                            tableWarehouseValue={tableWarehouseValue}
                            warehouseOptions={warehouseOptions}
                            isUnitFilter={isUnitFilter}
                            onResetClick={onResetClick}
                            isExportDropdown={isExportDropdown}
                            isImportDropdown={isImportDropdown}
                            isProductCategoryFilter={isProductCategoryFilter}
                            isBrandFilter={isBrandFilter}
                            productCategory={productCategory}
                            brandFilterTitle={brandFilterTitle}
                            productCategoryFilterTitle={productCategoryFilterTitle}
                        />
                    ) : null}
                    {isColumnVisibility && columns && columns.length > 1 ? (
                        <TableColumnVisibility
                            columns={columns}
                            visibleKeys={visibleKeys}
                            toggleColumn={toggleColumn}
                            showAllColumns={showAllColumns}
                            resetToDefaults={resetToDefaults}
                            isColumnProtected={checkProtected}
                        />
                    ) : null}
                    {AddButton}
                    {isPdf ? (
                        <div className="text-end">
                            <Button
                                type="button"
                                variant="primary"
                                href={to}
                                className="btn-light-primary sm-toolbar-secondary-btn"
                            >
                                {getFormattedMessage("pdf.btn.label")}
                            </Button>
                        </div>
                    ) : null}
                    {isReportPdf ? (
                        <div className="text-end">
                            <Button
                                type="button"
                                variant="primary"
                                onClick={() => onReportPdfClick()}
                                className="btn-light-primary sm-toolbar-secondary-btn"
                            >
                                {getFormattedMessage("pdf.btn.label")}
                            </Button>
                        </div>
                    ) : null}
                    {isEXCEL ? (
                        <div className="text-end">
                            <Button
                                type="button"
                                variant="primary"
                                onClick={() => onExcelClick()}
                                className="btn-light-primary sm-toolbar-secondary-btn"
                            >
                                {getFormattedMessage("excel.btn.label")}
                            </Button>
                        </div>
                    ) : null}
                    {isExport ? (
                        <div className="text-end">
                            <Button
                                type="button"
                                variant="primary"
                                onClick={() => onExcelClick()}
                                className="btn-light-primary sm-toolbar-secondary-btn"
                            >
                                {getFormattedMessage("product.export.title")}
                            </Button>
                        </div>
                    ) : null}
                    {isShowDateRangeField ? (
                        <DateRangePicker
                            onDateSelector={onDateSelector}
                            selectDate={selectDate}
                        />
                    ) : null}
                    {buttonImport ? (
                        <div className="text-end order-2">
                            <Button
                                variant="primary"
                                className="btn-light-primary table-button sm-toolbar-secondary-btn"
                                onClick={goToImport}
                            >
                                {importBtnTitle
                                    ? getFormattedMessage(importBtnTitle)
                                    : getFormattedMessage("product.import.title")}
                            </Button>
                        </div>
                    ) : null}
                    {buttonValue ? (
                        <TableButton buttonValue={buttonValue} to={to} />
                    ) : null}
                </div>
            </div>
        );
    }, [
        items,
        columns,
        visibleKeys,
        canScroll,
        isShowSearch,
        toolbarVariant,
        productsSearchValue,
        defaultSearchPlaceholder,
        isShowFilterField,
        show,
        productUnit,
        brand,
        productCategory,
        status,
        transferStatus,
        paymentStatus,
        paymentType,
        tableWarehouseValue,
        selectDate,
        isPdf,
        isReportPdf,
        isEXCEL,
        isExport,
        isShowDateRangeField,
        buttonImport,
        importBtnTitle,
        buttonValue,
        AddButton,
        to,
        isColumnVisibility,
        isScrollGuidance,
        isLifecycleFilter,
        lifecycleFilter,
        lifecycleMode,
    ]);

    const onChangeDidMount = () => {
        const filters = {
            order_By: order_By,
            page: currentPage,
            pageSize: pageSize,
            direction: direction,
            adminName: adminName,
            created_at: created_at,
            search:
                searchText === ""
                    ? searchText === 1 || searchText === undefined
                        ? ""
                        : searchText.toLowerCase()
                    : "" || searchText !== ""
                    ? searchText.toLowerCase()
                    : "",
            start_date: selectDate ? selectDate.start_date : null,
            end_date: selectDate ? selectDate.end_date : null,
            payment_status: paymentStatus ? paymentStatus.value : null,
            payment_type: paymentType ? paymentType.value : null,
            status: status ? status.value : null,
            product_unit: productUnit ? productUnit.value : null,
            base_unit: productUnit ? productUnit.value : null,
            warehouse_id: warehouseValue
                ? warehouseValue.value
                : tableWarehouseValue
                ? tableWarehouseValue.value
                : null,
            customer_id: customerId ? customerId : null,
            brand_id: brand ? brand.value : null,
            product_category_id: productCategory ? productCategory.value : null,
            lifecycle_filter: isLifecycleFilter ? lifecycleFilter : null,
        };
        onChange(filters);
    };

    const handlePerRowsChange = async (recordPerPage) => {
        if (perPage !== recordPerPage) {
            setPerPages(recordPerPage);
            setPageSize(recordPerPage);
        }
    };

    const handlePageChange = (page) => {
        if (currentPage !== page) {
            setCurrentPage(page);
        }

        const pagination = document.getElementById("pagination-first-page");
        if (page === 1 && pagination !== null) {
            pagination.click();
        }
    };

    const paginationComponentOptions = {
        rowsPerPageText: getFormattedMessage(
            "react-data-table.records-per-page.label"
        ),
        rangeSeparatorText: placeholderText(
            "table.of.title"
        ),
    };

    const emptyStateProps = {
        isLoading: isLoading,
    };

    return (
        <div
            className={`data-table pt-0 ${hasStickyAction ? "sm-has-sticky-action" : ""}`}
            ref={tableWrapperRef}
        >
            <div className="table-edge-wrapper">
                {isScrollGuidance && (
                    <TableEdgeIndicators
                        canScroll={canScroll}
                        hasLeft={hasLeft}
                        hasRight={hasRight}
                        hasStickyAction={hasStickyAction}
                    />
                )}
                <DataTable
                    columns={tableColumns}
                    noDataComponent={<EmptyComponent {...emptyStateProps} />}
                    data={Array.isArray(items) ? items : []}
                    paginationRowsPerPageOptions={paginationRowsPerPageOptions}
                    pagination={pagination}
                    onChangePage={handlePageChange}
                    paginationServer={true}
                    paginationComponentOptions={paginationComponentOptions}
                    subHeader={subHeader}
                    onSort={customSort}
                    sortServer
                    paginationTotalRows={totalRows}
                    subHeaderComponent={subHeaderComponentMemo}
                    onChangeRowsPerPage={handlePerRowsChange}
                    sortIcon={renderSortIcons(direction)}
                    persistTableHead={false}
                    selectableRows={selectableRows}
                />
            </div>
            {isScrollGuidance && (
                <TableScrollProgress
                    canScroll={canScroll}
                    scrollPercent={scrollPercent}
                />
            )}
        </div>
    );
};

ReactDataTable.propTypes = {
    columns: PropTypes.array,
    paginationRowsPerPageOptions: PropTypes.array,
    defaultLimit: PropTypes.number,
    totalRows: PropTypes.number,
    onChange: PropTypes.func,
    sortAction: PropTypes.func,
};
export default ReactDataTable;
