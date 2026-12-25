import React, { useMemo } from "react";
import { Pagination } from "react-bootstrap-v5";
import ThemedSelect from "../select/ThemedSelect";

const ROW_SIZE_OPTIONS = [
    { value: 10, label: "10" },
    { value: 15, label: "15" },
    { value: 25, label: "25" },
    { value: 50, label: "50" },
];

const LifecyclePagination = ({
    currentPage = 1,
    lastPage = 1,
    perPage = 15,
    total = 0,
    onPageChange,
    onPerPageChange,
    disabled = false,
}) => {
    const pages = useMemo(() => {
        const safeLast = Math.max(1, Number(lastPage) || 1);
        const safeCurrent = Math.min(Math.max(1, Number(currentPage) || 1), safeLast);
        const start = Math.max(1, safeCurrent - 2);
        const end = Math.min(safeLast, safeCurrent + 2);
        const nums = [];
        for (let i = start; i <= end; i += 1) {
            nums.push(i);
        }
        return nums;
    }, [currentPage, lastPage]);

    const startItem = total > 0 ? (currentPage - 1) * perPage + 1 : 0;
    const endItem = total > 0 ? Math.min(currentPage * perPage, total) : 0;

    return (
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
            <div className="small text-muted">
                Showing <strong>{startItem}</strong>–<strong>{endItem}</strong> of{" "}
                <strong>{total}</strong> records
            </div>
            <div className="d-flex flex-wrap align-items-center gap-2">
                <div className="d-flex align-items-center gap-2 small text-muted">
                    <span>Rows:</span>
                    <div style={{ width: 84 }}>
                        <ThemedSelect
                            size="sm"
                            ariaLabel="Rows per page"
                            options={ROW_SIZE_OPTIONS}
                            value={perPage}
                            isSearchable={false}
                            isDisabled={disabled}
                            onChange={(val) => onPerPageChange?.(Number(val))}
                        />
                    </div>
                </div>
                {lastPage > 1 && (
                    <Pagination size="sm" className="mb-0 sm-lg-pagination">
                        <Pagination.Prev
                            disabled={disabled || currentPage <= 1}
                            onClick={() => onPageChange?.(currentPage - 1)}
                        />
                        {pages[0] > 1 && (
                            <>
                                <Pagination.Item
                                    disabled={disabled}
                                    onClick={() => onPageChange?.(1)}
                                >
                                    1
                                </Pagination.Item>
                                {pages[0] > 2 && <Pagination.Ellipsis disabled />}
                            </>
                        )}
                        {pages.map((p) => (
                            <Pagination.Item
                                key={p}
                                active={p === currentPage}
                                disabled={disabled}
                                onClick={() => onPageChange?.(p)}
                            >
                                {p}
                            </Pagination.Item>
                        ))}
                        {pages[pages.length - 1] < lastPage && (
                            <>
                                {pages[pages.length - 1] < lastPage - 1 && (
                                    <Pagination.Ellipsis disabled />
                                )}
                                <Pagination.Item
                                    disabled={disabled}
                                    onClick={() => onPageChange?.(lastPage)}
                                >
                                    {lastPage}
                                </Pagination.Item>
                            </>
                        )}
                        <Pagination.Next
                            disabled={disabled || currentPage >= lastPage}
                            onClick={() => onPageChange?.(currentPage + 1)}
                        />
                    </Pagination>
                )}
            </div>
        </div>
    );
};

export default LifecyclePagination;
