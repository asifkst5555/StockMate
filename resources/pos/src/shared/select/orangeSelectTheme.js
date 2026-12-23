export const ORANGE_TOKENS = {
    primary: "#F97316",
    primaryHover: "#EA580C",
    primaryActive: "#C2410C",
    primaryLight: "#FFF7ED",
    primarySelected: "#FFEDD5",
    primaryBorder: "#FED7AA",
    primaryFocus: "rgba(249, 115, 22, 0.20)",
    surface: "#FFFFFF",
    border: "#E5E7EB",
    borderHover: "#D1D5DB",
    text: "#1F2937",
    placeholder: "#9CA3AF",
    muted: "#6B7280",
};

export const orangeSelectTheme = (theme) => ({
    ...theme,
    borderRadius: 10,
    colors: {
        ...theme.colors,
        primary: ORANGE_TOKENS.primary,
        primary75: "#FB923C",
        primary50: ORANGE_TOKENS.primarySelected,
        primary25: ORANGE_TOKENS.primaryLight,
        neutral0: ORANGE_TOKENS.surface,
        neutral20: ORANGE_TOKENS.border,
        neutral30: ORANGE_TOKENS.borderHover,
        neutral50: ORANGE_TOKENS.placeholder,
        neutral80: ORANGE_TOKENS.text,
    },
});

export const createOrangeSelectStyles = (customStyles = {}) => ({
    ...customStyles,
    control: (provided, state) => {
        const base = {
            ...provided,
            backgroundColor: state.isDisabled ? "#F9FAFB" : ORANGE_TOKENS.surface,
            borderColor: state.isFocused ? ORANGE_TOKENS.primary : ORANGE_TOKENS.border,
            borderRadius: "10px",
            minHeight: provided.minHeight || "40px",
            boxShadow: state.isFocused ? `0 0 0 0.2rem ${ORANGE_TOKENS.primaryFocus}` : "none",
            transition: "border-color 0.15s ease, box-shadow 0.15s ease",
            "&:hover": {
                borderColor: state.isFocused ? ORANGE_TOKENS.primary : ORANGE_TOKENS.borderHover,
            },
        };
        return customStyles.control ? customStyles.control(base, state) : base;
    },
    menu: (provided, state) => {
        const base = {
            ...provided,
            backgroundColor: ORANGE_TOKENS.surface,
            border: `1px solid ${ORANGE_TOKENS.border}`,
            borderRadius: "12px",
            boxShadow: "0 12px 32px rgba(15, 23, 42, 0.12), 0 2px 6px rgba(15, 23, 42, 0.06)",
            overflow: "hidden",
            zIndex: 1060,
        };
        return customStyles.menu ? customStyles.menu(base, state) : base;
    },
    menuList: (provided, state) => {
        const base = {
            ...provided,
            padding: "6px",
            maxHeight: "260px",
        };
        return customStyles.menuList ? customStyles.menuList(base, state) : base;
    },
    menuPortal: (provided, state) => {
        const base = {
            ...provided,
            zIndex: 1090,
        };
        return customStyles.menuPortal ? customStyles.menuPortal(base, state) : base;
    },
    option: (provided, state) => {
        const base = {
            ...provided,
            backgroundColor: state.isDisabled
                ? ORANGE_TOKENS.surface
                : state.isSelected
                ? ORANGE_TOKENS.primarySelected
                : state.isFocused
                ? ORANGE_TOKENS.primaryLight
                : ORANGE_TOKENS.surface,
            color: state.isDisabled
                ? ORANGE_TOKENS.placeholder
                : state.isSelected || state.isFocused
                ? ORANGE_TOKENS.primaryActive
                : ORANGE_TOKENS.text,
            fontWeight: state.isSelected ? 600 : 400,
            borderRadius: "8px",
            padding: "9px 12px",
            marginBottom: "2px",
            whiteSpace: "normal",
            wordBreak: "break-word",
            cursor: state.isDisabled ? "not-allowed" : "pointer",
            transition: "background-color 0.12s ease, color 0.12s ease",
            boxShadow: state.isSelected ? `inset 3px 0 0 ${ORANGE_TOKENS.primary}` : "none",
            ":active": {
                ...provided[":active"],
                backgroundColor: ORANGE_TOKENS.primarySelected,
                color: ORANGE_TOKENS.primaryActive,
            },
        };
        return customStyles.option ? customStyles.option(base, state) : base;
    },
    singleValue: (provided, state) => ({
        ...provided,
        color: state.isDisabled ? ORANGE_TOKENS.muted : ORANGE_TOKENS.text,
        fontWeight: 500,
    }),
    input: (provided) => ({
        ...provided,
        color: ORANGE_TOKENS.text,
    }),
    placeholder: (provided) => ({
        ...provided,
        color: ORANGE_TOKENS.placeholder,
    }),
    dropdownIndicator: (provided, state) => ({
        ...provided,
        color: state.isFocused ? ORANGE_TOKENS.primary : ORANGE_TOKENS.muted,
        transition: "color 0.15s ease",
        "&:hover": {
            color: ORANGE_TOKENS.primary,
        },
    }),
    clearIndicator: (provided) => ({
        ...provided,
        color: ORANGE_TOKENS.placeholder,
        "&:hover": {
            color: ORANGE_TOKENS.primaryHover,
        },
    }),
    loadingMessage: (provided) => ({
        ...provided,
        color: ORANGE_TOKENS.muted,
        fontSize: "0.875rem",
        padding: "12px",
    }),
    noOptionsMessage: (provided) => ({
        ...provided,
        color: ORANGE_TOKENS.muted,
        fontSize: "0.875rem",
        padding: "12px",
    }),
    multiValue: (provided) => ({
        ...provided,
        backgroundColor: ORANGE_TOKENS.primaryLight,
        border: `1px solid ${ORANGE_TOKENS.primaryBorder}`,
        borderRadius: "6px",
    }),
    multiValueLabel: (provided) => ({
        ...provided,
        color: ORANGE_TOKENS.primaryActive,
        fontWeight: 600,
    }),
    multiValueRemove: (provided) => ({
        ...provided,
        color: ORANGE_TOKENS.primaryHover,
        ":hover": {
            backgroundColor: ORANGE_TOKENS.primarySelected,
            color: ORANGE_TOKENS.primaryActive,
        },
    }),
});

export const orangeSelectStyles = createOrangeSelectStyles();
