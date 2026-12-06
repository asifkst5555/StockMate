import moment from "moment";
import React, { useEffect, useState } from "react";
import { connect, useDispatch } from "react-redux";
import { useNavigate } from "react-router-dom";
import ActionButton from "../../../shared/action-buttons/ActionButton";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import {
    getFormattedDate,
    getFormattedMessage,
    getFrequency,
    placeholderText,
} from "../../../shared/sharedMethod";
import TabTitle from "../../../shared/tab-title/TabTitle";
import ReactDataTable from "../../../shared/table/ReactDataTable";
import { fetchPlans, makeDefaultPlanRequest } from "../../../store/action/admin/plansAction";
import MasterLayout from "../../MasterLayout";
import DeletePlan from "./DeletePlan";
import PlanDashboardKPIs from "./PlanDashboardKPIs";
import apiConfig from "../../../config/apiConfig";

const Plans = ({ fetchPlans, plans, totalRecord, isLoading, allConfigData }) => {
    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const navigate = useNavigate();
    const dispatch = useDispatch();

    const onClickDeleteModel = (isDelete = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(isDelete);
    };

    const onChange = (filter) => {
        fetchPlans(filter, true);
    };

    const goToEditProduct = (item) => {
        const id = item.id;
        navigate(`/admin/plans/edit/${id}`);
    };

    const [localItemsValue, setLocalItemsValue] = useState([]);

    useEffect(() => {
        if (plans.length >= 0) {
            const mappedPlans = plans.map((plan) => ({
                date: getFormattedDate(
                    plan.attributes.created_at,
                    allConfigData && allConfigData
                ),
                time: moment(plan.attributes.created_at).format("LT"),
                name: plan.attributes.name,
                tier: plan.attributes.tier || "standard",
                price: plan.attributes.price,
                currency_symbol: plan.attributes.currency_symbol,
                frequency: getFrequency(plan.attributes.frequency),
                id: plan.id,
                is_default: plan.attributes.assign_while_register,
                is_active: plan.attributes.is_active !== undefined ? plan.attributes.is_active : true,
                is_public: plan.attributes.is_public !== undefined ? plan.attributes.is_public : true,
                no_of_stores: plan.attributes.no_of_stores,
            }));
            setLocalItemsValue(mappedPlans);
        }
    }, [plans, allConfigData]);

    const handleDefaultPlan = (id) => {
        dispatch(makeDefaultPlanRequest(id));
        setLocalItemsValue((prevState) =>
            prevState.map((item) => ({
                ...item,
                is_default: item.id == id,
            }))
        );
    };

    const handleToggleActive = (id) => {
        apiConfig
            .post(`sadmin/plans/${id}/toggle-active`)
            .then((res) => {
                const updatedStatus = res.data?.data?.is_active;
                setLocalItemsValue((prev) =>
                    prev.map((item) =>
                        item.id === id ? { ...item, is_active: updatedStatus } : item
                    )
                );
            })
            .catch((err) => {
                console.error("Failed to toggle plan active status:", err);
            });
    };

    const handleTogglePublic = (id) => {
        apiConfig
            .post(`sadmin/plans/${id}/toggle-public`)
            .then((res) => {
                const updatedVisibility = res.data?.data?.is_public;
                setLocalItemsValue((prev) =>
                    prev.map((item) =>
                        item.id === id ? { ...item, is_public: updatedVisibility } : item
                    )
                );
            })
            .catch((err) => {
                console.error("Failed to toggle plan public visibility:", err);
            });
    };

    const getTierBadge = (tier) => {
        switch (tier?.toLowerCase()) {
            case "free":
                return <span className="badge bg-light-secondary text-secondary">Free</span>;
            case "starter":
                return <span className="badge bg-light-info text-info">Starter</span>;
            case "professional":
                return <span className="badge bg-light-primary text-primary">Professional</span>;
            case "business":
                return <span className="badge bg-light-success text-success">Business</span>;
            case "enterprise":
                return <span className="badge bg-light-warning text-warning">Enterprise</span>;
            case "custom":
                return <span className="badge bg-light-dark text-dark">Custom</span>;
            default:
                return <span className="badge bg-light-primary text-primary text-capitalize">{tier}</span>;
        }
    };

    const columns = [
        {
            name: getFormattedMessage("globally.input.name.label"),
            selector: (row) => row.name,
            sortField: "name",
            sortable: true,
            cell: (row) => {
                return (
                    <div>
                        <div className="fw-bold">{row.name}</div>
                        <div className="fs-7 text-muted">
                            Stores: {Number(row.no_of_stores) === -1 ? "Unlimited" : row.no_of_stores}
                        </div>
                    </div>
                );
            },
        },
        {
            name: "Tier",
            selector: (row) => row.tier,
            sortable: false,
            cell: (row) => getTierBadge(row.tier),
        },
        {
            name: getFormattedMessage("price.title"),
            selector: (row) => row.price,
            sortField: "price",
            sortable: true,
            cell: (row) => {
                return (
                    <div>
                        <div>{row.currency_symbol}{row.price}</div>
                    </div>
                );
            },
        },
        {
            name: getFormattedMessage("frequency.title"),
            selector: (row) => row.frequency,
            sortField: "frequency",
            sortable: false,
            cell: (row) => {
                return (
                    <div>
                        <div>{getFormattedMessage(row.frequency)}</div>
                    </div>
                );
            },
        },
        {
            name: "Status",
            selector: (row) => row.is_active,
            sortable: false,
            cell: (row) => (
                <div className="form-check form-switch form-switch-sm">
                    <input
                        type="checkbox"
                        checked={row.is_active}
                        onChange={() => handleToggleActive(row.id)}
                        className="form-check-input cursor-pointer"
                        title={row.is_active ? "Active" : "Inactive"}
                    />
                </div>
            ),
        },
        {
            name: "Visibility",
            selector: (row) => row.is_public,
            sortable: false,
            cell: (row) => (
                <span
                    className={`badge cursor-pointer ${
                        row.is_public ? "bg-light-success text-success" : "bg-light-secondary text-secondary"
                    }`}
                    onClick={() => handleTogglePublic(row.id)}
                    title="Click to toggle visibility"
                >
                    {row.is_public ? "Public" : "Private"}
                </span>
            ),
        },
        {
            name: getFormattedMessage("default-plan.title"),
            selector: (row) => row.is_default,
            sortable: false,
            cell: (row) => {
                return (
                    <div className="d-flex align-items-center">
                        {row.is_default ? (
                            <span className="badge bg-light-success">
                                {getFormattedMessage("default-plan.title")}
                            </span>
                        ) : (
                            <label className="form-check form-switch form-switch-sm">
                                <input
                                    type="checkbox"
                                    checked={row.is_default}
                                    onChange={() => handleDefaultPlan(row.id)}
                                    className="me-3 form-check-input cursor-pointer"
                                />
                                <div className="control__indicator" />
                            </label>
                        )}
                    </div>
                );
            },
        },
        {
            name: getFormattedMessage("globally.react-table.column.created-date.label"),
            selector: (row) => row.date,
            sortField: "created_at",
            sortable: true,
            cell: (row) => {
                return (
                    <span className="badge bg-light-info">
                        <div className="mb-1">{row.time}</div>
                        {row.date}
                    </span>
                );
            },
        },
        {
            name: getFormattedMessage("react-data-table.action.column.label"),
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            cell: (row) => (
                <ActionButton
                    item={row}
                    goToEditProduct={goToEditProduct}
                    isEditMode={true}
                    onClickDeleteModel={onClickDeleteModel}
                />
            ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("plans.title")} />
            <PlanDashboardKPIs />
            <ReactDataTable
                buttonValue={getFormattedMessage("new.plan.title")}
                to="/admin/plans/create"
                columns={columns}
                items={localItemsValue}
                onChange={onChange}
                isLoading={isLoading}
                totalRows={totalRecord}
            />
            <DeletePlan
                onClickDeleteModel={onClickDeleteModel}
                deleteModel={deleteModel}
                onDelete={isDelete}
            />
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { plans, totalRecord, isLoading, allConfigData } = state;
    return { plans, totalRecord, isLoading, allConfigData };
};

export default connect(mapStateToProps, { fetchPlans })(Plans);
