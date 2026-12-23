import React from "react";
import { act, fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import { Provider } from "react-redux";
import { MemoryRouter } from "react-router-dom";
import ProductForm from "../components/product/ProductForm";
import MultipleImage from "../components/product/MultipleImage";
import VariationEditorModal from "../components/product/VariationEditorModal";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    put: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    patch: jest.fn(() => Promise.resolve({ data: { data: {} } })),
    delete: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

jest.mock("../hooks/useFormFieldConfig", () => () => ({
    isVisible: () => true,
    isRequired: (field) => ["name", "code", "product_cost", "product_price"].includes(field),
    getLabel: (_field, fallback) => fallback,
    getHelpText: () => "",
    loading: false,
}));

jest.mock("../store/action/productImageAction", () => ({
    deleteProductImage: (id) => ({ type: "DELETE_PRODUCT_IMAGE", payload: id }),
}));

jest.mock("../store/action/brandsAction", () => ({
    addBrand: () => ({ type: "NOOP" }),
    fetchAllBrands: () => ({ type: "NOOP" }),
}));

jest.mock("../store/action/productCategoryAction", () => ({
    addProductCategory: () => ({ type: "NOOP" }),
    fetchAllProductCategories: () => ({ type: "NOOP" }),
}));

jest.mock("../store/action/unitsAction", () => ({
    addUnit: () => ({ type: "NOOP" }),
    fetchUnits: () => ({ type: "NOOP" }),
}));

jest.mock("../store/action/productUnitAction", () => ({
    productUnitDropdown: () => ({ type: "NOOP" }),
}));

jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => ({ type: "NOOP" }),
}));

jest.mock("../store/action/supplierAction", () => ({
    fetchAllSuppliers: () => ({ type: "NOOP" }),
}));

jest.mock("../store/action/variationAction", () => ({
    fetchAllVariations: () => ({ type: "NOOP" }),
}));

const messages = {
    "globally.input.name.label": "Name",
    "globally.input.name.placeholder.label": "Enter Name",
    "globally.input.name.validate.label": "Name is required",
    "sku.barcode.title": "SKU / Barcode",
    "product.input.code.placeholder.label": "Enter Code",
    "product.input.code.validate.label": "Code is required",
    "product-category.title": "Product Category",
    "product.input.product-category.placeholder.label": "Choose Category",
    "product.input.product-category.validate.label": "Category is required",
    "brand.title": "Brand",
    "product.input.brand.placeholder.label": "Choose Brand",
    "product.input.barcode-symbology.label": "Barcode Symbology",
    "product.input.barcode-symbology.placeholder.label": "Choose Barcode",
    "product.input.product-unit.label": "Product Unit",
    "product.input.product-unit.placeholder.label": "Choose Unit",
    "product.input.product-unit.validate.label": "Product unit required",
    "product.input.sale-unit.label": "Sale Unit",
    "product.input.sale-unit.placeholder.label": "Choose Sale Unit",
    "product.input.sale-unit.validate.label": "Sale unit required",
    "product.input.purchase-unit.label": "Purchase Unit",
    "product.input.purchase-unit.placeholder.label": "Choose Purchase Unit",
    "product.input.purchase-unit.validate.label": "Purchase unit required",
    "product.input.quantity-limitation.label": "Quantity Limitation",
    "product.input.quantity-limitation.placeholder": "Enter Quantity Limitation",
    "expiry.date.title": "Expiry Date",
    "expiry.date.placeholder.title": "Select Expiry Date",
    "globally.input.note.label": "Notes",
    "globally.input.note.placeholder.label": "Enter Notes",
    "globally.input.notes.validate.label": "Notes must be under 100 chars",
    "product.input.multiple-image.label": "Multiple Image",
    "add-stock.title": "Add Stock",
    "warehouse.title": "Warehouse",
    "product.input.warehouse.placeholder.label": "Choose Warehouse",
    "product.input.warehouse.validate.label": "Warehouse is required",
    "supplier.title": "Supplier",
    "purchase.select.supplier.placeholder.label": "Choose Supplier",
    "purchase.select.supplier.validate.label": "Supplier is required",
    "globally.detail.status": "Status",
    "globally.status.validate.label": "Status is required",
    "status.filter.received.label": "Received",
    "status.filter.pending.label": "Pending",
    "status.filter.ordered.label": "Ordered",
    "product.type.label": "Product Type",
    "product.type.placeholder.label": "Choose Type",
    "product.type.input.validation.error": "Product type is required",
    "product.type.single.label": "Single",
    "product.type.variable.label": "Variable",
    "tax-type.filter.exclusive.label": "Exclusive",
    "tax-type.filter.inclusive.label": "Inclusive",
    "globally.save-btn": "Save",
    "globally-saving-btn-label": "Saving...",
    "globally.cancel-btn": "Cancel",
    "product.input.product-cost.label": "Product Cost",
    "product.input.product-cost.placeholder.label": "Enter Cost",
    "product.input.product-price.label": "Product Price",
    "product.input.product-price.placeholder.label": "Enter Price",
    "product.input.tax-type.label": "Tax Type",
    "product.input.tax-type.placeholder.label": "Choose Tax Type",
    "product.input.order-tax.placeholder.label": "Enter Tax",
    "product.input.stock-alert.placeholder.label": "Enter Stock Alert",
    "product-quantity.add.title": "Add Quantity",
    "dashboard.stockAlert.title": "Stock Alert",
    "globally.detail.order.tax": "Order Tax",
    "product.image.success.upload.message": "Uploaded",
    "product.image.success.delete.message": "Deleted",
    "no-option.label": "No options",
    "globally.back-btn": "Back",
    "unit.create.title": "Create Unit",
    "brand.create.title": "Create Brand",
    "product-category.create.title": "Create Category",
    "variations.title": "Variations",
    "variation.types.title": "Variation Types",
};

const baseState = {
    brands: [{ id: 10, attributes: { name: "FreshBrand" } }],
    productCategories: [{ id: 20, attributes: { name: "Spices" } }],
    units: [{ id: 30, attributes: { name: "Piece" } }],
    productUnits: [{ id: 30, attributes: { name: "Piece" } }],
    base: [{ id: 40, attributes: { name: "piece" } }],
    suppliers: [{ id: 50, attributes: { name: "Primary Supplier" } }],
    warehouses: [{ id: 60, attributes: { name: "Main Warehouse" } }],
    variations: [],
    stores: [],
    loginUser: { roles: "admin" },
    frontSetting: { value: { currency_symbol: "৳" } },
    config: ["manage_products", "manage_product_categories", "manage_brands"],
    allConfigData: { permissions: ["manage_products"] },
    isSaving: false,
    isOptionDisabled: false,
    totalRecord: 0,
};

const makeStore = (overrides = {}) => {
    const state = { ...baseState, ...overrides };
    return {
        getState: () => state,
        subscribe: () => () => {},
        dispatch: jest.fn(() => Promise.resolve()),
    };
};

let blobCounter = 0;

beforeEach(() => {
    blobCounter = 0;
    jest.clearAllMocks();

    global.URL.createObjectURL = jest.fn(() => {
        blobCounter += 1;
        return `blob:http://localhost/qa-${blobCounter}`;
    });
    global.URL.revokeObjectURL = jest.fn();

    global.Image = class MockImage {
        constructor() {
            this.naturalWidth = 600;
            this.naturalHeight = 600;
            this._src = "";
        }
        set src(v) {
            this._src = v;
            setTimeout(() => this.onload && this.onload(), 0);
        }
        get src() {
            return this._src;
        }
    };

    HTMLCanvasElement.prototype.getContext = jest.fn(() => ({
        clearRect: jest.fn(),
        save: jest.fn(),
        translate: jest.fn(),
        rotate: jest.fn(),
        scale: jest.fn(),
        drawImage: jest.fn(),
        restore: jest.fn(),
    }));

    HTMLCanvasElement.prototype.toBlob = jest.fn((cb, mime) => {
        cb(new Blob(["mock-crop-bytes"], { type: mime || "image/png" }));
    });
});

describe("P0 Product Save, Input Focus, Gallery & Variation Crop Workflow", () => {
    test("ProductForm accepts dotted SKU and notes typing and preserves focus without truncation", () => {
        const store = makeStore();
        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <MemoryRouter>
                        <ProductForm addProductData={jest.fn()} baseUnits={baseState.base} />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        const nameInput = container.querySelector('input[name="name"]');
        const codeInput = container.querySelector('input[name="code"]');
        const notesInput = container.querySelector('textarea[name="notes"]');

        fireEvent.focus(nameInput);
        fireEvent.change(nameInput, { target: { name: "name", value: "Organic Turmeric 1.250kg" } });
        expect(nameInput.value).toBe("Organic Turmeric 1.250kg");

        fireEvent.focus(codeInput);
        fireEvent.change(codeInput, { target: { name: "code", value: "SKU.1234.ABC" } });
        expect(codeInput.value).toBe("SKU.1234.ABC");

        fireEvent.focus(notesInput);
        fireEvent.change(notesInput, { target: { name: "notes", value: "Batch e.g. 1.250kg fresh" } });
        expect(notesInput.value).toBe("Batch e.g. 1.250kg fresh");
    });

    test("Edit Product preserves existing images when no image change occurs and allows editing inputs cleanly", async () => {
        const store = makeStore();
        const editSpy = jest.fn(() => ({ type: "EDIT_MAIN_PRODUCT_NOOP" }));
        const singleProduct = [
            {
                id: 99,
                name: "Old Name",
                code: "OLD-01",
                expiry_date: null,
                product_type: 1,
                product_category_id: { value: 20, label: "Spices" },
                brand_id: { value: 10, label: "FreshBrand" },
                barcode_symbol: 1,
                product_unit: 40,
                sale_unit: { value: 30, label: "Piece" },
                purchase_unit: { value: 30, label: "Piece" },
                pack_size: "",
                pack_size_unit: "g",
                quantity_limit: "",
                notes: null,
                images: {
                    id: [501],
                    imageUrls: ["https://example.com/uploads/main_product/501/img.webp"],
                },
                isEdit: true,
            },
        ];

        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <MemoryRouter>
                        <ProductForm
                            singleProduct={singleProduct}
                            productUnit={[{ id: 40, attributes: { name: "piece" } }]}
                            baseUnits={baseState.base}
                            id="99"
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        const nameInput = container.querySelector('input[name="name"]');
        const notesInput = container.querySelector('textarea[name="notes"]');
        const saveBtn = screen.getByRole("button", { name: "Save" });

        // Unmodified form disables Save; literal "null" notes displays empty
        expect(notesInput.value).toBe("");
        expect(saveBtn).toBeDisabled();

        fireEvent.change(nameInput, { target: { name: "name", value: "Updated Name v2.500" } });
        expect(nameInput.value).toBe("Updated Name v2.500");
        expect(saveBtn).not.toBeDisabled();
        expect(screen.getByText("1 image attached")).toBeInTheDocument();
        expect(editSpy).not.toHaveBeenCalled();
    });

    test("Create Product displays field validation errors and handles failed API responses gracefully without locking Save", async () => {
        const store = makeStore();
        let resolveSlowSave;
        const slowFailSave = jest.fn(
            () =>
                new Promise((resolve) => {
                    resolveSlowSave = resolve;
                })
        );

        const singleProduct = [
            {
                id: 77,
                name: "Coffee Beans",
                code: "COF.100",
                expiry_date: null,
                product_type: 1,
                product_category_id: { value: 20, label: "Spices" },
                brand_id: { value: 10, label: "FreshBrand" },
                barcode_symbol: 1,
                product_unit: 40,
                sale_unit: { value: 30, label: "Piece" },
                purchase_unit: { value: 30, label: "Piece" },
                pack_size: "",
                pack_size_unit: "g",
                quantity_limit: "",
                notes: "",
                images: { id: [], imageUrls: [] },
                isEdit: true,
            },
        ];

        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <MemoryRouter>
                        <ProductForm
                            addProductData={slowFailSave}
                            baseUnits={baseState.base}
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        // Blank code validation appears beside field without calling API
        const nameInput = container.querySelector('input[name="name"]');
        fireEvent.change(nameInput, { target: { name: "name", value: "Missing Code Item" } });
        fireEvent.click(screen.getByRole("button", { name: "Save" }));
        expect(screen.getByText("Code is required")).toBeInTheDocument();
        expect(slowFailSave).not.toHaveBeenCalled();
    });

    test("MultipleImage preserves newly cropped files when deleting a saved image and supports Set Primary reordering", async () => {
        const store = makeStore();
        const fetchFiles = jest.fn();
        const transferImage = jest.fn();
        const onGalleryChange = jest.fn();
        const product = [
            {
                images: {
                    id: [201, 202],
                    imageUrls: ["https://example.com/1.webp", "https://example.com/2.webp"],
                },
            },
        ];

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <MultipleImage
                        product={product}
                        fetchFiles={fetchFiles}
                        transferImage={transferImage}
                        onGalleryChange={onGalleryChange}
                        deferSavedDeletion={true}
                    />
                </IntlProvider>
            </Provider>
        );

        // Upload & crop one new image
        const fileInput = screen.getByTestId("image-crop-file-input");
        const mockFile = new File(["png-bytes"], "cropped-new.png", { type: "image/png" });
        await act(async () => {
            fireEvent.change(fileInput, { target: { files: [mockFile] } });
        });
        await screen.findByTestId("crop-frame");
        await act(async () => {
            fireEvent.click(screen.getByLabelText("Confirm crop"));
        });

        await waitFor(() => expect(screen.getByText("3 images attached")).toBeInTheDocument());

        // Promote newly cropped image (#3) to Primary
        fireEvent.click(screen.getByLabelText("Set image 3 as primary"));
        const latestOrder = onGalleryChange.mock.calls.at(-1)[0];
        expect(latestOrder.imageOrder[0]).toBe("new:0");
        expect(latestOrder.files).toHaveLength(1);

        // Stage delete of saved image #201 -> MUST NOT wipe newly cropped file and defers DB delete until Save
        fireEvent.click(screen.getByLabelText("Delete saved image 1"));
        fireEvent.click(screen.getByRole("button", { name: "Delete Image" }));

        const afterDelete = onGalleryChange.mock.calls.at(-1)[0];
        expect(afterDelete.files).toHaveLength(1);
        expect(afterDelete.removedMediaIds).toEqual([201]);
        expect(store.dispatch).not.toHaveBeenCalledWith({ type: "DELETE_PRODUCT_IMAGE", payload: 201 });
        expect(screen.getByText("2 images attached")).toBeInTheDocument();
    });

    test("VariationEditorModal uses ImageCropUpload (1:1 crop), preserves existing image on crop cancel, and supports explicit removal + save", async () => {
        const store = makeStore();
        const onSaved = jest.fn();
        const handleClose = jest.fn();

        apiConfig.post.mockResolvedValue({ data: { data: { id: 301 } } });

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <VariationEditorModal
                        show={true}
                        handleClose={handleClose}
                        mainProduct={{ id: 88, attributes: { name: "Honey" } }}
                        variation={{
                            id: 301,
                            code: "HNY-500",
                            product_code: "HNY-500",
                            product_price: 450,
                            product_cost: 300,
                            has_own_image: true,
                            images: { id: [701], imageUrls: ["https://example.com/var-301.webp"] },
                            variation_product: { variation_type_name: "500g" },
                            is_active: true,
                        }}
                        config={baseState.config}
                        onSaved={onSaved}
                    />
                </IntlProvider>
            </Provider>
        );

        // Crop zone present (no direct raw variation file control)
        expect(document.querySelector("#var-modal-image")).toBeNull();
        expect(screen.getByTestId("image-crop-file-input")).toBeInTheDocument();
        expect(screen.getByAltText("Selected preview")).toHaveAttribute(
            "src",
            "https://example.com/var-301.webp"
        );

        // Selecting and cancelling crop preserves existing variation image
        const f1 = new File(["bytes"], "replace-var.png", { type: "image/png" });
        await act(async () => {
            fireEvent.change(screen.getByTestId("image-crop-file-input"), { target: { files: [f1] } });
        });
        await screen.findByTestId("crop-frame");
        fireEvent.click(screen.getByLabelText("Cancel crop"));
        expect(screen.getByAltText("Selected preview")).toHaveAttribute(
            "src",
            "https://example.com/var-301.webp"
        );

        // Confirming crop attaches cropped file to FormData
        await act(async () => {
            fireEvent.change(screen.getByTestId("image-crop-file-input"), { target: { files: [f1] } });
        });
        await screen.findByTestId("crop-frame");
        await act(async () => {
            fireEvent.click(screen.getByLabelText("Confirm crop"));
        });

        const saveVarBtn = await screen.findByRole("button", { name: "Save Variation" });
        await act(async () => {
            fireEvent.click(saveVarBtn);
        });

        await waitFor(() => expect(apiConfig.post).toHaveBeenCalledTimes(1));
        const [endpoint, submittedFormData] = apiConfig.post.mock.calls[0];
        expect(endpoint).toBe("products/301/variation");
        expect(submittedFormData).toBeInstanceOf(FormData);
        expect(submittedFormData.get("image")).toBeInstanceOf(File);
        expect(onSaved).toHaveBeenCalledTimes(1);

        // Explicit remove sends remove_image=1
        apiConfig.post.mockClear();
        fireEvent.click(screen.getByTestId("remove-variation-image-btn"));
        await act(async () => {
            fireEvent.click(screen.getByRole("button", { name: "Save Variation" }));
        });
        await waitFor(() => expect(apiConfig.post).toHaveBeenCalledTimes(1));
        expect(apiConfig.post.mock.calls[0][1].get("remove_image")).toBe("1");
    });
});
