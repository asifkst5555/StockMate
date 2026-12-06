import {
    ORANGE_TOKENS,
    createOrangeSelectStyles,
    orangeSelectTheme,
} from "../../shared/select/orangeSelectTheme";

export const STOCKMATE_ORANGE = ORANGE_TOKENS.primary;
export const STOCKMATE_ORANGE_LIGHT = ORANGE_TOKENS.primaryLight;
export const STOCKMATE_ORANGE_PRESS = ORANGE_TOKENS.primarySelected;

export const posSelectTheme = orangeSelectTheme;

export const posSelectStyles = createOrangeSelectStyles({
    control: (base) => ({
        ...base,
        minHeight: "42px",
        height: "42px",
    }),
});
