import { posProductActionType, productActionType } from "../../../constants";

export default (state = [], action) => {
    switch (action.type) {
        case posProductActionType.POS_ALL_PRODUCT:
            return action.payload;
        case posProductActionType.POS_ALL_PRODUCTS:
            return action.payload;
        case productActionType.FETCH_BRAND_CLICKABLE: {
            const incomingProducts = Array.isArray(action.payload)
                ? action.payload
                : [];

            if (!action.meta?.append) {
                const seenIds = new Set();
                return incomingProducts.filter((product) => {
                    if (!product || seenIds.has(product.id)) {
                        return false;
                    }
                    seenIds.add(product.id);
                    return true;
                });
            }

            const updatedState = state.map((existingProduct) => {
                const newProduct = incomingProducts.find(
                    (p) => p.id === existingProduct.id
                );
                return newProduct
                    ? { ...existingProduct, ...newProduct }
                    : existingProduct;
            });

            const newProducts = incomingProducts.filter(
                (newProduct) =>
                    newProduct &&
                    !state.some(
                        (existingProduct) =>
                            existingProduct.id === newProduct.id
                    )
            );

            return [...updatedState, ...newProducts];
        }
        case productActionType.RESET_PRODUCT:
            return [];
        default:
            return state;
    }
};
