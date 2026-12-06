import fs from "fs";
import path from "path";
import {
    ORANGE_TOKENS,
    orangeSelectTheme,
    orangeSelectStyles,
    createOrangeSelectStyles,
} from "../shared/select/orangeSelectTheme";

describe("Global Orange Design System", () => {
    const srcRoot = path.resolve(__dirname, "..");

    test("stockmate-theme.css defines official Orange tokens and third-party overrides", () => {
        const css = fs.readFileSync(
            path.join(srcRoot, "assets/css/stockmate-theme.css"),
            "utf8"
        );
        expect(css).toContain("--sm-primary: #F97316;");
        expect(css).toContain("--sm-primary-hover: #EA580C;");
        expect(css).toContain("--sm-primary-active: #C2410C;");
        expect(css).toContain("--sm-primary-light: #FFF7ED;");
        expect(css).toContain("--sm-primary-border: #FED7AA;");
        expect(css).toContain("--sm-primary-focus: rgba(249, 115, 22, 0.25);");
        expect(css).toContain("--bs-primary: #F97316;");
        expect(css).toContain("accent-color: #F97316;");
        expect(css).toContain(".form-switch .form-check-input:not(:checked)");
        expect(css).toContain(".react-datepicker__day--selected");
    });

    test("orangeSelectTheme and orangeSelectStyles enforce orange focus, selected, hover, and multiValue", () => {
        const themed = orangeSelectTheme({ colors: { primary: "#2684FF" } });
        expect(themed.colors.primary).toBe(ORANGE_TOKENS.primary);
        expect(themed.colors.primary25).toBe(ORANGE_TOKENS.primaryLight);
        expect(themed.colors.primary50).toBe(ORANGE_TOKENS.primarySelected);

        const focusedControl = orangeSelectStyles.control({}, { isFocused: true });
        expect(focusedControl.borderColor).toBe("#F97316");
        expect(focusedControl.boxShadow).toContain("rgba(249, 115, 22, 0.20)");

        const selectedOption = orangeSelectStyles.option({}, { isSelected: true });
        expect(selectedOption.backgroundColor).toBe("#FFEDD5");
        expect(selectedOption.color).toBe("#C2410C");
        expect(selectedOption.fontWeight).toBe(600);

        const focusedOption = orangeSelectStyles.option({}, { isSelected: false, isFocused: true });
        expect(focusedOption.backgroundColor).toBe("#FFF7ED");
        expect(focusedOption.color).toBe("#C2410C");

        const disabledOption = orangeSelectStyles.option({}, { isDisabled: true });
        expect(disabledOption.color).toBe("#9CA3AF");
        expect(disabledOption.cursor).toBe("not-allowed");

        const menu = orangeSelectStyles.menu({}, {});
        expect(menu.backgroundColor).toBe("#FFFFFF");
        expect(menu.border).toContain("#E5E7EB");
        expect(menu.borderRadius).toBe("12px");

        const multiStyles = createOrangeSelectStyles({
            control: (base) => ({ ...base, height: "35px" }),
        });
        expect(multiStyles.control({}, { isFocused: false }).height).toBe("35px");
    });

    test("refactored component stylesheets and helpers have no competing blue/indigo/purple hexes", () => {
        const files = [
            "shared/image-upload/ImageCropUpload.css",
            "components/product/ProductImportModal.css",
            "frontend/components/pos-redesign.css",
            "shared/interaction/InteractionProvider.js",
            "shared/toast/ToastCard.js",
            "components/notifications/notificationHelpers.js",
        ];
        const forbidden = /#6571ff|#0d6efd|#007bff|#3b82f6|#2563eb|#6366f1|#4f46e5|#7c3aed|#0284c7|#0891b2/i;
        for (const rel of files) {
            const content = fs.readFileSync(path.join(srcRoot, rel), "utf8");
            expect(content).not.toMatch(forbidden);
        }
    });
});
