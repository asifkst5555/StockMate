import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { IntlProvider } from "react-intl";
import MultipleImage from "../components/product/MultipleImage";

jest.mock("../store/action/productImageAction", () => ({
    deleteProductImage: (id) => ({ type: "DELETE_PRODUCT_IMAGE", payload: id }),
}));

jest.mock("../shared/image-upload/ImageCropUpload", () => ({ onCropComplete }) => (
    <button
        type="button"
        onClick={() =>
            onCropComplete({
                file: new File(["x"], "new.png", { type: "image/png" }),
                previewUrl: "blob:http://localhost/new-img",
            })
        }
    >
        Mock Upload Crop
    </button>
));

const makeStore = () => ({
    getState: () => ({}),
    subscribe: () => () => {},
    dispatch: jest.fn(),
});

describe("Phase 3 MultipleImage Gallery & Confirmation", () => {
    test("preserves saved images, shows Primary badge, confirms before deleting saved image, and opens preview", async () => {
        const store = makeStore();
        const fetchFiles = jest.fn();
        const transferImage = jest.fn();
        const product = [
            {
                images: {
                    id: [101, 102],
                    imageUrls: ["https://example.com/a.jpg", "https://example.com/b.jpg"],
                },
            },
        ];

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MultipleImage
                        product={product}
                        fetchFiles={fetchFiles}
                        transferImage={transferImage}
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText("2 images attached")).toBeInTheDocument();
        expect(screen.getByText("Primary")).toBeInTheDocument();

        // Preview modal opens on preview click, then closes
        fireEvent.click(screen.getByLabelText("Preview saved image 1"));
        expect(screen.getByText("Saved Image #1")).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: /Close/i }));

        // Clicking delete on saved image opens confirmation modal and does NOT delete immediately
        fireEvent.click(screen.getByLabelText("Delete saved image 1"));
        expect(screen.getByText("Delete Saved Product Image")).toBeInTheDocument();
        expect(store.dispatch).not.toHaveBeenCalledWith({ type: "DELETE_PRODUCT_IMAGE", payload: 101 });

        // Cancel preserves image
        fireEvent.click(screen.getByRole("button", { name: "Cancel" }));
        expect(screen.getByText("2 images attached")).toBeInTheDocument();

        // Confirm deletes saved image 101
        fireEvent.click(screen.getByLabelText("Delete saved image 1"));
        fireEvent.click(screen.getByRole("button", { name: "Delete Image" }));
        expect(store.dispatch).toHaveBeenCalledWith({ type: "DELETE_PRODUCT_IMAGE", payload: 101 });
        expect(screen.getByText("1 image attached")).toBeInTheDocument();

        // Uploading a new cropped image preserves remaining saved image
        const uploadBtn = await waitFor(() =>
            screen.getByRole("button", { name: "Mock Upload Crop" })
        );
        fireEvent.click(uploadBtn);
        expect(screen.getByText("2 images attached")).toBeInTheDocument();
    });
});
