import { formatProductVariationLabel } from "../../components/product/productWarehouseStockHelpers";

export const preparePurchaseProductItem = (product, options = {}) => {
    const attrs = product?.attributes ? product.attributes : product || {};
    const productId = product?.id ?? attrs.id;
    const rawCost = attrs.product_cost;
    const hasAuthorizedCost =
        rawCost !== undefined &&
        rawCost !== null &&
        rawCost !== "" &&
        Number.isFinite(Number(rawCost));
    const safeCost = hasAuthorizedCost ? Number(rawCost) : 0;

    const parentName = options.parentName || attrs.name || "";
    const formattedName = formatProductVariationLabel(parentName, attrs);

    let resolvedStock = 0;
    if (attrs.stock && attrs.stock.quantity !== undefined && attrs.stock.quantity !== null) {
        resolvedStock = Number(attrs.stock.quantity);
    } else if (attrs.in_stock !== undefined && attrs.in_stock !== null && attrs.in_stock !== "") {
        resolvedStock = Number(attrs.in_stock);
    } else if (Array.isArray(attrs.warehouse) && options.warehouseId) {
        const matchedWh = attrs.warehouse.find(
            (w) => Number(w.warehouse_id) === Number(options.warehouseId)
        );
        resolvedStock = matchedWh ? Number(matchedWh.total_quantity ?? 0) : 0;
    }

    const resolvedImage =
        attrs.images?.thumbUrl ||
        attrs.images?.imageUrls?.[0] ||
        options.parentImage ||
        "";

    return {
        name: formattedName || attrs.name,
        code: attrs.code,
        barcode_url: attrs.barcode_url,
        image: resolvedImage,
        stock: Number.isFinite(resolvedStock) ? resolvedStock : 0,
        in_warehouse_stock: attrs.warehouse ? attrs.warehouse : "",
        short_name:
            attrs.purchase_unit_name?.short_name ||
            attrs.product_unit_name?.short_name ||
            "",
        product_unit: attrs.product_unit,
        product_id: productId,
        product_cost: safeCost,
        net_unit_cost: safeCost,
        fix_net_unit: safeCost,
        is_cost_restricted: !hasAuthorizedCost,
        tax_type: attrs.tax_type ? attrs.tax_type : 1,
        tax_value: attrs.order_tax ? attrs.order_tax : 0.0,
        tax_amount: 0.0,
        discount_type: "2",
        discount_value: 0.0,
        discount_amount: 0.0,
        purchase_unit: attrs.purchase_unit,
        quantity: options.quantity ? Number(options.quantity) : 1,
        sub_total: 0.0,
        id: productId,
        purchase_item_id: "",
        product_price: attrs.product_price,
    };
};

export const preparePurchaseProductArray = (products, isBarcode) => {
    let purchaseProductRowArray = [];
    products.forEach(product => {
        purchaseProductRowArray.push({
            name: product.attributes.name,
            code: product.attributes.code,
            barcode_url: product.attributes.barcode_url,
            stock: product.attributes.stock ? product.attributes.stock.quantity : "",
            in_warehouse_stock: product.attributes.warehouse ? product.attributes.warehouse : "",
            short_name: product.attributes.purchase_unit_name?.short_name,
            product_unit: product.attributes.product_unit,
            product_id: product.id,
            product_cost: product.attributes.product_cost,
            net_unit_cost: product.attributes.product_cost,
            fix_net_unit: product.attributes.product_cost,
            tax_type: product.attributes.tax_type ? product.attributes.tax_type : 1,
            tax_value: product.attributes.order_tax ? product.attributes.order_tax : 0.00,
            tax_amount: 0.00,
            discount_type: '2',
            discount_value: 0.00,
            discount_amount: 0.00,
            purchase_unit: product.attributes.purchase_unit,
            quantity: isBarcode? 10 : 1,
            sub_total: 0.00,
            id: product.id,
            purchase_item_id: '',
            product_price: product.attributes.product_price
        })
    });
    return purchaseProductRowArray;
};
