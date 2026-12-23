import React from "react";
import LifecycleActionModal from "../../shared/lifecycle/LifecycleActionModal";
import { getFormattedMessage } from "../../shared/sharedMethod";

const DeleteProduct = ({ onDelete, deleteModel, onClickDeleteModel }) => (
    <LifecycleActionModal
        show={Boolean(deleteModel && onDelete?.id)}
        onHide={() => onClickDeleteModel(false)}
        entityType="product"
        entityLabel={getFormattedMessage("product.title") || "Product"}
        record={onDelete}
        deleteUrl={onDelete?.id ? `/products/${onDelete.id}` : null}
        mode="master"
    />
);

export default DeleteProduct;
