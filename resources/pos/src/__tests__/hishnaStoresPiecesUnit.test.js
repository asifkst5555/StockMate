import {
    HISHNA_TARGET_STORE_IDS,
    HISHNA_TARGET_TENANT_IDS,
    isHishnaForcedPiecesStore,
    findCanonicalPieceBaseUnit,
    findCanonicalPieceUnit,
    resolveForcedSaleUnitShortName,
} from "../shared/hishnaPiecesUnitHelper";

describe("Hishna Stores Forced Pieces (pc) Unit Helper", () => {
    beforeEach(() => {
        if (typeof window !== "undefined" && window.localStorage) {
            window.localStorage.clear();
        }
    });

    test("matches Store 1062 (Lounge By Hishna) and Store 1063 (Hishna Agro Food) by active store ID", () => {
        expect(HISHNA_TARGET_STORE_IDS).toEqual([1062, 1063]);
        expect(
            isHishnaForcedPiecesStore({
                stores: [
                    { id: 1062, attributes: { active: true, tenant_id: "any" } },
                ],
            })
        ).toBe(true);
        expect(
            isHishnaForcedPiecesStore({
                stores: [
                    { id: "1063", attributes: { active: true, tenant_id: "any" } },
                ],
            })
        ).toBe(true);
    });

    test("matches target tenants by tenant_id or loginUser", () => {
        for (const tenantId of HISHNA_TARGET_TENANT_IDS) {
            expect(
                isHishnaForcedPiecesStore({
                    stores: [{ id: 1, attributes: { active: true, tenant_id: tenantId } }],
                })
            ).toBe(true);
            expect(
                isHishnaForcedPiecesStore({
                    loginUser: { tenant_id: tenantId },
                })
            ).toBe(true);
        }
    });

    test("does NOT match unrelated stores or tenants", () => {
        expect(
            isHishnaForcedPiecesStore({
                stores: [
                    {
                        id: 999,
                        attributes: {
                            active: true,
                            tenant_id: "unrelated-tenant-uuid",
                        },
                    },
                ],
                loginUser: { tenant_id: "unrelated-tenant-uuid" },
            })
        ).toBe(false);
    });

    test("finds canonical Piece base unit and Piece (pc) unit from dropdown arrays", () => {
        const baseUnits = [
            { id: 602, attributes: { name: "kilogram" } },
            { id: 600, attributes: { name: "piece" } },
            { id: 603, attributes: { name: "liter" } },
        ];
        const units = [
            { id: 361, attributes: { name: "Gram", short_name: "g" } },
            { id: 362, attributes: { name: "ML", short_name: "ml" } },
            { id: 363, attributes: { name: "Piece", short_name: "pc" } },
        ];

        expect(findCanonicalPieceBaseUnit(baseUnits)?.id).toBe(600);
        expect(findCanonicalPieceUnit(units)?.id).toBe(363);
    });

    test("resolveForcedSaleUnitShortName returns pc for Hishna stores and preserves original unit for others", () => {
        expect(
            resolveForcedSaleUnitShortName("g", {
                stores: [{ id: 1063, attributes: { active: true } }],
            })
        ).toBe("pc");

        expect(
            resolveForcedSaleUnitShortName("kg", {
                stores: [{ id: 500, attributes: { active: true, tenant_id: "other" } }],
            })
        ).toBe("kg");
    });
});
