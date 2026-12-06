import { useState, useEffect } from "react";
import { useSelector } from "react-redux";

const WAREHOUSE_STORAGE_KEY = "stockmate_selected_warehouse";

export const getStoredWarehouseId = () => {
    try {
        return localStorage.getItem(WAREHOUSE_STORAGE_KEY) || "all";
    } catch (e) {
        return "all";
    }
};

export const setStoredWarehouseId = (id) => {
    try {
        localStorage.setItem(WAREHOUSE_STORAGE_KEY, id || "all");
        window.dispatchEvent(
            new CustomEvent("stockmate:warehouse-change", {
                detail: { warehouseId: id || "all" },
            })
        );
    } catch (e) {
        // Ignore localStorage error
    }
};

export const triggerReportRefresh = () => {
    window.dispatchEvent(new CustomEvent("stockmate:refresh-report"));
};

export const useSelectedWarehouse = () => {
    const { frontSetting, warehouses } = useSelector((state) => state);
    const defaultWarehouseId = frontSetting?.value?.default_warehouse || "all";

    const [selectedWarehouseId, setSelectedWarehouseId] = useState(() => {
        const stored = getStoredWarehouseId();
        return stored !== null && stored !== undefined ? stored : defaultWarehouseId;
    });

    useEffect(() => {
        const handler = (event) => {
            if (event.detail && event.detail.warehouseId !== undefined) {
                setSelectedWarehouseId(event.detail.warehouseId);
            }
        };

        window.addEventListener("stockmate:warehouse-change", handler);
        return () => {
            window.removeEventListener("stockmate:warehouse-change", handler);
        };
    }, []);

    const updateWarehouse = (id) => {
        setSelectedWarehouseId(id);
        setStoredWarehouseId(id);
    };

    return {
        selectedWarehouseId,
        updateWarehouse,
        warehouses: warehouses || [],
    };
};

export default useSelectedWarehouse;
