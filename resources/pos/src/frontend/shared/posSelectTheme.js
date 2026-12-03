/**
 * Shared StockMate Orange React-Select theme and styles for POS topbar selectors
 * (CustomerDropdown & WarehouseDropDown). Eliminates React-Select's default #2684FF blue
 * Emotion inline styles at the source.
 */
export const STOCKMATE_ORANGE = "#ff6b00";
export const STOCKMATE_ORANGE_LIGHT = "#fff1e6";
export const STOCKMATE_ORANGE_PRESS = "#ffe2cc";

export const posSelectTheme = (theme) => ({
    ...theme,
    colors: {
        ...theme.colors,
        primary: STOCKMATE_ORANGE,
        primary75: "#ff8533",
        primary50: STOCKMATE_ORANGE_PRESS,
        primary25: STOCKMATE_ORANGE_LIGHT,
    },
});

export const posSelectStyles = {
    control: (base, state) => ({
        ...base,
        minHeight: "42px",
        height: "42px",
        borderRadius: "0.55rem",
        backgroundColor: "#f9fafb",
        borderColor: state.isFocused ? STOCKMATE_ORANGE : "#d9dce6",
        boxShadow: state.isFocused
            ? "0 0 0 2px rgba(255, 107, 0, 0.16)"
            : "none",
        "&:hover": {
            borderColor: STOCKMATE_ORANGE,
        },
    }),
    menu: (base) => ({
        ...base,
        zIndex: 1060,
        borderRadius: "0.65rem",
        border: "1px solid #e4e6ef",
        boxShadow: "0 10px 28px rgba(15, 23, 42, 0.12)",
        overflow: "hidden",
    }),
    option: (base, state) => ({
        ...base,
        backgroundColor: state.isSelected
            ? STOCKMATE_ORANGE
            : state.isFocused
            ? STOCKMATE_ORANGE_LIGHT
            : "#ffffff",
        color: state.isSelected ? "#ffffff" : "#181c32",
        fontWeight: state.isSelected ? 600 : 500,
        cursor: "pointer",
        ":active": {
            ...base[":active"],
            backgroundColor: state.isSelected
                ? STOCKMATE_ORANGE
                : STOCKMATE_ORANGE_PRESS,
            color: state.isSelected ? "#ffffff" : "#181c32",
        },
    }),
};
