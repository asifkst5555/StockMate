import moment from "moment";
import React, { useCallback, useMemo, useRef, useState } from "react";
import { connect } from "react-redux";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import {
    formatDate,
    getFormattedDate,
    getFormattedMessage,
    getPaymentMethodName,
    placeholderText,
} from "../../../shared/sharedMethod";
import TabTitle from "../../../shared/tab-title/TabTitle";
import ReactDataTable from "../../../shared/table/ReactDataTable";
import { fetchSubscriptions } from "../../../store/action/admin/subscriptionAction";
import MasterLayout from "../../MasterLayout";
import { PLAN_STATUS } from "../../../constants";
import { Button } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faClock } from "@fortawesome/free-solid-svg-icons";
import SubscriptionActionDropdown from "./SubscriptionActionDropdown";
import SubscriptionActionModal from "./SubscriptionActionModal";
import SubscriptionHistoryModal from "./SubscriptionHistoryModal";
import AssignTrialModal from "./AssignTrialModal";
import SubscriptionFilterBar, { EMPTY_ADVANCED_FILTERS } from "./SubscriptionFilterBar";
import ReportCustomizationPanel from "../../../shared/reports/ReportCustomizationPanel";

const Subscriptions = ({
    fetchSubscriptions,
    subscriptions,
    totalRecord,
    isLoading,
    allConfigData,
}) => {
    const [actionModalOpen, setActionModalOpen] = useState(false);
    const [historyModalOpen, setHistoryModalOpen] = useState(false);
    const [selectedSubscription, setSelectedSubscription] = useState(null);
    const [selectedActionType, setSelectedActionType] = useState("");
    const [assignTrialOpen, setAssignTrialOpen] = useState(false);

    const [searchText, setSearchText] = useState("");
    const [appliedFilters, setAppliedFilters] = useState(EMPTY_ADVANCED_FILTERS);
    const [statusCounts, setStatusCounts] = useState({});
    const [plans, setPlans] = useState([]);
    const tableFilterRef = useRef({ page: 1, pageSize: 10, order_By: "created_at", direction: "desc" });

    const loadSubscriptions = useCallback(
        async (tableParams, searchVal, advFilters) => {
            const merged = {
                ...(tableParams || tableFilterRef.current),
                search: searchVal,
                ...(advFilters || appliedFilters),
            };
            const data = await fetchSubscriptions(merged, true);
            if (data) {
                if (data.status_counts) setStatusCounts(data.status_counts);
                if (data.plans) setPlans(data.plans);
            }
        },
        [fetchSubscriptions, appliedFilters]
    );

    const onChange = useCallback(
        (filter) => {
            tableFilterRef.current = filter;
            loadSubscriptions(filter, searchText, appliedFilters);
        },
        [loadSubscriptions, searchText, appliedFilters]
    );

    const handleSearchChange = useCallback(
        (nextSearch) => {
            setSearchText(nextSearch);
            const nextTable = { ...tableFilterRef.current, page: 1 };
            tableFilterRef.current = nextTable;
            loadSubscriptions(nextTable, nextSearch, appliedFilters);
        },
        [loadSubscriptions, appliedFilters]
    );

    const handleStatusChange = useCallback(
        (nextStatus) => {
            const nextFilters = { ...appliedFilters, effective_status: nextStatus };
            setAppliedFilters(nextFilters);
            const nextTable = { ...tableFilterRef.current, page: 1 };
            tableFilterRef.current = nextTable;
            loadSubscriptions(nextTable, searchText, nextFilters);
        },
        [loadSubscriptions, searchText, appliedFilters]
    );

    const handleApplyFilters = useCallback(
        (nextFilters) => {
            setAppliedFilters(nextFilters);
            const nextTable = { ...tableFilterRef.current, page: 1 };
            tableFilterRef.current = nextTable;
            loadSubscriptions(nextTable, searchText, nextFilters);
        },
        [loadSubscriptions, searchText]
    );

    const handleClearAll = useCallback(() => {
        setSearchText("");
        setAppliedFilters(EMPTY_ADVANCED_FILTERS);
        const nextTable = { ...tableFilterRef.current, page: 1 };
        tableFilterRef.current = nextTable;
        loadSubscriptions(nextTable, "", EMPTY_ADVANCED_FILTERS);
    }, [loadSubscriptions]);

    const handleActionClick = useCallback((row, action) => {
        setSelectedSubscription(row);
        setSelectedActionType(action);
        setActionModalOpen(true);
    }, []);

    const handleHistoryClick = useCallback((row) => {
        setSelectedSubscription(row);
        setHistoryModalOpen(true);
    }, []);

    const itemsValue = useMemo(
        () =>
            Array.isArray(subscriptions)
                ? subscriptions.map((subscription) => ({
                      date: getFormattedDate(
                          subscription.attributes.created_at,
                          allConfigData && allConfigData
                      ),
                      time: moment(subscription.attributes.created_at).format("LT"),
                      id: subscription.id,
                      payable_amount:
                          subscription.attributes.currency_symbol +
                          subscription.attributes.payable_amount,
                      user_name: subscription.attributes.user_name,
                      paid_via: getPaymentMethodName(subscription.attributes.payment_type),
                      plan_name: subscription.attributes.plan_name,
                      status: subscription.attributes.status,
                      effective_status: subscription.attributes.effective_status,
                      effective_status_label:
                          subscription.attributes.effective_status_label,
                      grace_period_ends_at: subscription.attributes.grace_period_ends_at,
                      end_date: formatDate(subscription.attributes.end_date),
                      start_date: formatDate(subscription.attributes.start_date),
                  }))
                : [],
        [subscriptions, allConfigData]
    );

    const columns = useMemo(
        () => [
        {
            name: getFormattedMessage("user-name.title"),
            selector: (row) => row.user_name,
            sortField: "user_name",
            sortable: false,
        },
        {
            name: getFormattedMessage("plan-name.title"),
            selector: (row) => row.plan_name,
            sortField: "plan_name",
            sortable: false,
        },
        {
            name: getFormattedMessage("globally.plan.start.date.title"),
            selector: (row) => row.start_date,
            sortField: "start_date",
            sortable: true,
        },
        {
            name: getFormattedMessage("globally.plan.end.date.title"),
            selector: (row) => row.end_date,
            sortField: "end_date",
            sortable: true,
        },
        {
            name: getFormattedMessage("paid-via.title"),
            selector: (row) => row.paid_via,
            sortField: "paid_via",
            sortable: false,
            cell: (row) => {
                return <span>{getFormattedMessage(row.paid_via)}</span>;
            },
        },
        {
            name: getFormattedMessage("payable-amount.title"),
            selector: (row) => row.payable_amount,
            sortField: "payable_amount",
            sortable: true,
        },
        {
            name: getFormattedMessage("globally.detail.status"),
            selector: (row) => row.effective_status || row.status,
            sortField: "status",
            sortable: true,
            cell: (row) => {
                const state = row.effective_status;
                if (state === "ACTIVE") {
                    return (
                        <span className="badge bg-light-success">
                            <span>{getFormattedMessage("active.status.lable")}</span>
                        </span>
                    );
                }
                if (state === "TRIAL") {
                    return (
                        <span className="badge bg-light-primary">
                            <span>{row.effective_status_label || "Trial"}</span>
                        </span>
                    );
                }
                if (state === "GRACE_PERIOD") {
                    return (
                        <span className="badge bg-light-warning text-dark">
                            <span>{row.effective_status_label || "Grace Period"}</span>
                        </span>
                    );
                }
                if (state === "EXPIRED") {
                    return (
                        <span className="badge bg-light-danger">
                            <span>{row.effective_status_label || "Expired"}</span>
                        </span>
                    );
                }
                if (state === "SUSPENDED") {
                    return (
                        <span className="badge bg-light-danger">
                            <span>{row.effective_status_label || "Suspended"}</span>
                        </span>
                    );
                }
                if (state === "CANCELLED") {
                    return (
                        <span className="badge bg-light-danger">
                            <span>{row.effective_status_label || "Cancelled"}</span>
                        </span>
                    );
                }
                if (state === "PENDING_PAYMENT") {
                    return (
                        <span className="badge bg-light-info">
                            <span>{getFormattedMessage("status.filter.pending.label")}</span>
                        </span>
                    );
                }

                return (
                    (row.status == PLAN_STATUS.ACTIVE && (
                        <span className="badge bg-light-success">
                            <span>{getFormattedMessage("active.status.lable")}</span>
                        </span>
                    )) ||
                    (row.status == PLAN_STATUS.PENDING && (
                        <span className="badge bg-light-info">
                            <span>{getFormattedMessage("status.filter.pending.label")}</span>
                        </span>
                    )) ||
                    (row.status == PLAN_STATUS.REJECTED && (
                        <span className="badge bg-light-danger">
                            <span>{getFormattedMessage("rejected.title")}</span>
                        </span>
                    )) ||
                    (row.status == PLAN_STATUS.INACTIVE && (
                        <span className="badge bg-light-danger">
                            <span>{getFormattedMessage("in-active.status.lable")}</span>
                        </span>
                    ))
                );
            },
        },
        {
            name: "Admin Actions",
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            cell: (row) => (
                <SubscriptionActionDropdown
                    row={row}
                    onActionClick={handleActionClick}
                    onHistoryClick={handleHistoryClick}
                />
            ),
        },
        ],
        [handleActionClick, handleHistoryClick]
    );

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("subscriptions.title")} />
            <div className="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <ReportCustomizationPanel
                    module="subscriptions"
                    title="SUBSCRIPTION MANAGEMENT REPORT"
                    isSuperAdmin={true}
                    defaultFilters={{ search: searchText || "" }}
                    columns={[
                        { key: "user_name", label: "Customer / Tenant", type: "string" },
                        { key: "plan_name", label: "Plan", type: "string" },
                        { key: "status", label: "Status", type: "string" },
                        { key: "start_date", label: "Start Date", type: "date" },
                        { key: "end_date", label: "End Date", type: "date" },
                        { key: "payable_amount", label: "Amount", type: "currency", align: "right" },
                    ]}
                    rows={(itemsValue || []).map((sub) => ({
                        user_name: sub.user_name || sub.email || "—",
                        plan_name: sub.plan_name || "—",
                        status: sub.effective_status_label || sub.status || "—",
                        start_date: sub.start_date || "—",
                        end_date: sub.end_date || "—",
                        payable_amount: Number(sub.payable_amount ?? sub.plan_amount ?? 0),
                    }))}
                />
                <Button
                    variant="primary"
                    size="sm"
                    onClick={() => setAssignTrialOpen(true)}
                    className="d-flex align-items-center gap-2 mt-3"
                >
                    <FontAwesomeIcon icon={faClock} />
                    Assign Free Trial
                </Button>
            </div>
            <SubscriptionFilterBar
                searchText={searchText}
                onSearchChange={handleSearchChange}
                activeStatus={appliedFilters.effective_status}
                onStatusChange={handleStatusChange}
                statusCounts={statusCounts}
                plans={plans}
                appliedFilters={appliedFilters}
                onApplyFilters={handleApplyFilters}
                onClearAll={handleClearAll}
                totalRecord={totalRecord}
            />
            <ReactDataTable
                columns={columns}
                items={itemsValue}
                onChange={onChange}
                isLoading={isLoading}
                totalRows={totalRecord}
                subHeader={false}
            />

            {/* Admin Action Modals */}
            <AssignTrialModal
                show={assignTrialOpen}
                handleClose={() => setAssignTrialOpen(false)}
                onSuccess={() => loadSubscriptions(tableFilterRef.current, searchText, appliedFilters)}
            />

            <SubscriptionActionModal
                show={actionModalOpen}
                handleClose={() => {
                    setActionModalOpen(false);
                    setSelectedSubscription(null);
                }}
                subscription={selectedSubscription}
                actionType={selectedActionType}
                onSuccess={() => loadSubscriptions(tableFilterRef.current, searchText, appliedFilters)}
            />

            <SubscriptionHistoryModal
                show={historyModalOpen}
                handleClose={() => {
                    setHistoryModalOpen(false);
                    setSelectedSubscription(null);
                }}
                subscription={selectedSubscription}
            />
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { subscriptions, totalRecord, isLoading, allConfigData } = state;
    return { subscriptions, totalRecord, isLoading, allConfigData };
};

export default connect(mapStateToProps, { fetchSubscriptions })(Subscriptions);
