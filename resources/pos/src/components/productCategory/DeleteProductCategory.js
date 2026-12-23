import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteProductCategory = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="product_category"
        entityLabel={getFormattedMessage("product.category.title") || "Product Category"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/product-categories/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteProductCategory;
