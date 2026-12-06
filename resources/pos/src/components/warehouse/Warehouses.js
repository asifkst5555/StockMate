import React, { useEffect, useMemo, useState } from 'react';
import { connect, useDispatch, useSelector } from 'react-redux';
import moment from 'moment';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faWarehouse,
    faPlus,
    faRotateRight,
    faCheckCircle,
    faBan,
    faCashRegister,
    faEye,
    faPenToSquare,
    faTrash,
    faPowerOff,
} from '@fortawesome/free-solid-svg-icons';
import { Modal } from 'react-bootstrap-v5';
import MasterLayout from '../MasterLayout';
import { fetchWarehouses, toggleWarehouseStatus } from '../../store/action/warehouseAction';
import { fetchStore } from '../../store/action/storeAction';
import ReactDataTable from '../../shared/table/ReactDataTable';
import DeleteWarehouse from './DeleteWarehouse';
import TabTitle from '../../shared/tab-title/TabTitle';
import { getFormattedDate, getFormattedMessage, getPermission, placeholderText } from '../../shared/sharedMethod';
import TopProgressBar from '../../shared/components/loaders/TopProgressBar';
import ThemedSelect from '../../shared/select/ThemedSelect';
import SearchInput from '../../shared/components/SearchInput';
import { Permissions } from '../../constants';

const WAREHOUSE_TYPES = [
    { value: '', label: 'All Types' },
    { value: 'branch', label: 'Branch' },
    { value: 'retail', label: 'Retail' },
    { value: 'backroom', label: 'Backroom' },
    { value: 'distribution', label: 'Distribution' },
    { value: 'storage', label: 'Storage' },
    { value: 'central', label: 'Central' },
    { value: 'pos', label: 'POS' },
    { value: 'godown', label: 'Godown' },
];

const Warehouses = (props) => {
    const { fetchWarehouses, warehouses, totalRecord, isLoading, allConfigData, isCallFetchDataApi } = props;
    const dispatch = useDispatch();
    const location = useLocation();
    const navigate = useNavigate();
    const stores = useSelector((state) => state.stores || []);

    const initialStoreParam = useMemo(() => {
        const params = new URLSearchParams(location.search);
        return params.get('store_id') || '';
    }, [location.search]);

    const [deleteModel, setDeleteModel] = useState(false);
    const [isDelete, setIsDelete] = useState(null);
    const [statusTarget, setStatusTarget] = useState(null);
    const [searchText, setSearchText] = useState('');
    const [storeFilter, setStoreFilter] = useState(initialStoreParam);
    const [typeFilter, setTypeFilter] = useState('');
    const [statusFilter, setStatusFilter] = useState('');
    const [posFilter, setPosFilter] = useState('');
    const [tableFilter, setTableFilter] = useState({ page: 1, pageSize: 10 });

    useEffect(() => {
        if (!stores || stores.length === 0) {
            dispatch(fetchStore(false));
        }
    }, [dispatch, stores?.length]);

    const buildFilterPayload = (base = tableFilter) => ({
        ...base,
        search: searchText || base.search || '',
        store_id: storeFilter,
        warehouse_type: typeFilter,
        status: statusFilter,
        pos_enabled: posFilter,
    });

    const reloadList = (override = {}) => {
        const nextFilter = { ...buildFilterPayload(), ...override };
        fetchWarehouses(nextFilter, true);
    };

    useEffect(() => {
        reloadList({ page: 1 });
    }, [storeFilter, typeFilter, statusFilter, posFilter]);

    const onClickDeleteModel = (row = null) => {
        setDeleteModel(!deleteModel);
        setIsDelete(row);
    };

    const onChange = (filter) => {
        setTableFilter(filter);
        fetchWarehouses(buildFilterPayload(filter), true);
    };

    const handleSearchSubmit = (e) => {
        if (e) e.preventDefault();
        reloadList({ page: 1, search: searchText });
    };

    const handleResetFilters = () => {
        setSearchText('');
        setStoreFilter('');
        setTypeFilter('');
        setStatusFilter('');
        setPosFilter('');
        fetchWarehouses({ page: 1, pageSize: tableFilter.pageSize || 10 }, true);
    };

    const handleConfirmToggleStatus = async () => {
        if (!statusTarget) return;
        await dispatch(toggleWarehouseStatus(statusTarget.id));
        setStatusTarget(null);
        reloadList();
    };

    const itemsValue = (warehouses || []).map((warehouse) => {
        const attrs = warehouse.attributes || {};
        const matchedStore = stores.find((s) => Number(s.id) === Number(attrs.store_id));
        return {
            date: getFormattedDate(attrs.created_at, allConfigData),
            time: moment(attrs.created_at).format('LT'),
            name: attrs.name,
            code: attrs.code || '',
            store_id: attrs.store_id || null,
            store_name: attrs.store_name || matchedStore?.attributes?.display_name || matchedStore?.attributes?.name || '',
            warehouse_type: attrs.warehouse_type || 'branch',
            phone: attrs.phone || '',
            country: attrs.country || '',
            city: attrs.city || '',
            address: attrs.address || '',
            email: attrs.email || '',
            zip_code: attrs.zip_code || '',
            pos_enabled: attrs.pos_enabled !== false,
            status: attrs.status !== false,
            id: warehouse.id,
        };
    });

    // Summary metrics computed strictly from real backend rows
    const summaryStats = useMemo(() => {
        const activeCount = itemsValue.filter((w) => w.status).length;
        const inactiveCount = itemsValue.filter((w) => !w.status).length;
        const posCount = itemsValue.filter((w) => w.pos_enabled).length;
        return {
            total: totalRecord || itemsValue.length,
            active: activeCount,
            inactive: inactiveCount,
            posEnabled: posCount,
        };
    }, [itemsValue, totalRecord]);

    const hasActiveFilters = Boolean(searchText || storeFilter || typeFilter || statusFilter || posFilter);

    const storeOptions = useMemo(
        () => [
            { value: '', label: 'All Stores' },
            ...stores.map((s) => ({
                value: String(s.id),
                label: s.attributes?.display_name || s.attributes?.name || `Store #${s.id}`,
            })),
        ],
        [stores]
    );

    const statusOptions = [
        { value: '', label: 'All Statuses' },
        { value: '1', label: 'Active' },
        { value: '0', label: 'Inactive' },
    ];

    const posOptions = [
        { value: '', label: 'All POS States' },
        { value: '1', label: 'POS Enabled' },
        { value: '0', label: 'POS Disabled' },
    ];

    const canView = getPermission(allConfigData?.permissions, Permissions.VIEW_WAREHOUSES);
    const canCreate = getPermission(allConfigData?.permissions, Permissions.CREATE_WAREHOUSES);
    const canEdit = getPermission(allConfigData?.permissions, Permissions.EDIT_WAREHOUSES);
    const canDelete = getPermission(allConfigData?.permissions, Permissions.DELETE_WAREHOUSES);

    const columns = [
        {
            name: 'Warehouse Name',
            selector: (row) => row.name,
            sortField: 'name',
            sortable: true,
            cell: (row) => (
                <div>
                    <Link to={`/user/warehouse/detail/${row.id}`} className="fw-semibold text-decoration-none" style={{ color: '#092B48' }}>
                        {row.name}
                    </Link>
                    {row.email && <div className="text-muted small">{row.email}</div>}
                </div>
            ),
        },
        {
            name: 'Code',
            selector: (row) => row.code,
            sortField: 'code',
            sortable: true,
            cell: (row) => (
                row.code
                    ? <span className="badge bg-light text-dark border font-monospace">{row.code}</span>
                    : <span className="text-muted small">—</span>
            ),
        },
        {
            name: 'Parent Store',
            selector: (row) => row.store_name,
            sortable: false,
            cell: (row) => (
                row.store_name
                    ? (
                        <Link to="/user/store" className="badge bg-light-primary text-decoration-none">
                            {row.store_name}
                        </Link>
                    )
                    : <span className="text-muted small">—</span>
            ),
        },
        {
            name: 'Type',
            selector: (row) => row.warehouse_type,
            sortable: true,
            cell: (row) => (
                <span className="text-capitalize badge bg-light text-secondary border">
                    {row.warehouse_type || 'branch'}
                </span>
            ),
        },
        {
            name: 'Contact',
            selector: (row) => row.phone,
            sortField: 'phone',
            sortable: true,
        },
        {
            name: 'Location',
            selector: (row) => row.city,
            sortField: 'city',
            sortable: true,
            cell: (row) => (
                <div>
                    <div>{[row.city, row.country].filter(Boolean).join(', ') || '—'}</div>
                    {row.address && <small className="text-muted d-block text-truncate" style={{ maxWidth: '180px' }}>{row.address}</small>}
                </div>
            ),
        },
        {
            name: 'POS',
            selector: (row) => row.pos_enabled,
            sortable: false,
            cell: (row) => (
                <span className={`badge ${row.pos_enabled ? 'bg-light-success text-success' : 'bg-light text-muted border'}`}>
                    {row.pos_enabled ? 'POS Enabled' : 'Disabled'}
                </span>
            ),
        },
        {
            name: 'Status',
            selector: (row) => row.status,
            sortable: false,
            cell: (row) => (
                <span className={`badge ${row.status ? 'bg-success' : 'bg-secondary'}`}>
                    {row.status ? 'Active' : 'Inactive'}
                </span>
            ),
        },
        {
            name: 'Created',
            selector: (row) => row.date,
            sortField: 'created_at',
            sortable: true,
            cell: (row) => (
                <span className="badge bg-light text-dark border fw-normal">
                    <div>{row.date}</div>
                </span>
            ),
        },
        {
            name: 'Actions',
            right: true,
            ignoreRowClick: true,
            allowOverflow: true,
            button: true,
            width: '155px',
            cell: (row) => (
                <div className="d-flex align-items-center gap-1">
                    {canView && (
                        <button
                            type="button"
                            className="btn btn-sm btn-light text-info"
                            title="View Details"
                            onClick={() => navigate(`/user/warehouse/detail/${row.id}`)}
                        >
                            <FontAwesomeIcon icon={faEye} />
                        </button>
                    )}
                    {canEdit && (
                        <>
                            <button
                                type="button"
                                className="btn btn-sm btn-light text-primary"
                                title="Edit Warehouse"
                                onClick={() => navigate(`/user/warehouse/edit/${row.id}`)}
                            >
                                <FontAwesomeIcon icon={faPenToSquare} />
                            </button>
                            <button
                                type="button"
                                className={`btn btn-sm btn-light ${row.status ? 'text-warning' : 'text-success'}`}
                                title={row.status ? 'Deactivate Warehouse' : 'Activate Warehouse'}
                                onClick={() => setStatusTarget(row)}
                            >
                                <FontAwesomeIcon icon={faPowerOff} />
                            </button>
                        </>
                    )}
                    {canDelete && (
                        <button
                            type="button"
                            className="btn btn-sm btn-light text-danger"
                            title="Delete Warehouse"
                            onClick={() => onClickDeleteModel(row)}
                        >
                            <FontAwesomeIcon icon={faTrash} />
                        </button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText('warehouse.title')} />

            {/* Header */}
            <div className="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <h2 className="fw-bold mb-1" style={{ color: '#092B48' }}>
                        <FontAwesomeIcon icon={faWarehouse} className="me-2" style={{ color: '#F97316' }} />
                        Warehouse Management
                    </h2>
                    <p className="text-muted mb-0">
                        Manage warehouse locations, inventory destinations and operational details across your stores.
                    </p>
                </div>
                <div className="d-flex flex-wrap gap-2">
                    <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => reloadList()}
                    >
                        <FontAwesomeIcon icon={faRotateRight} className="me-2" />
                        Refresh
                    </button>
                    {canCreate && (
                        <button
                            type="button"
                            className="btn text-white fw-semibold"
                            style={{ backgroundColor: '#F97316' }}
                            onClick={() => navigate('/user/warehouse/create')}
                        >
                            <FontAwesomeIcon icon={faPlus} className="me-2" />
                            Add Warehouse
                        </button>
                    )}
                </div>
            </div>

            {/* Real Backend Summary Cards */}
            <div className="row g-3 mb-4" data-testid="warehouse-summary-cards">
                <div className="col-sm-6 col-xl-3">
                    <div className="card border h-100">
                        <div className="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div className="text-muted small">Total Warehouses</div>
                                <div className="fs-2 fw-bold" style={{ color: '#092B48' }}>{summaryStats.total}</div>
                            </div>
                            <FontAwesomeIcon icon={faWarehouse} className="fs-2" style={{ color: '#F97316' }} />
                        </div>
                    </div>
                </div>
                <div className="col-sm-6 col-xl-3">
                    <div className="card border h-100">
                        <div className="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div className="text-muted small">Active Warehouses</div>
                                <div className="fs-2 fw-bold text-success">{summaryStats.active}</div>
                            </div>
                            <FontAwesomeIcon icon={faCheckCircle} className="fs-2 text-success" />
                        </div>
                    </div>
                </div>
                <div className="col-sm-6 col-xl-3">
                    <div className="card border h-100">
                        <div className="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div className="text-muted small">Inactive Warehouses</div>
                                <div className="fs-2 fw-bold text-secondary">{summaryStats.inactive}</div>
                            </div>
                            <FontAwesomeIcon icon={faBan} className="fs-2 text-secondary" />
                        </div>
                    </div>
                </div>
                <div className="col-sm-6 col-xl-3">
                    <div className="card border h-100">
                        <div className="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div className="text-muted small">POS Enabled Warehouses</div>
                                <div className="fs-2 fw-bold text-primary">{summaryStats.posEnabled}</div>
                            </div>
                            <FontAwesomeIcon icon={faCashRegister} className="fs-2 text-primary" />
                        </div>
                    </div>
                </div>
            </div>

            {/* Filters Toolbar */}
            <div className="card sm-filter-toolbar mb-4" data-testid="warehouse-filters">
                <div className="card-body">
                    <form onSubmit={handleSearchSubmit} className="sm-warehouse-filter-grid">
                        <div className="sm-warehouse-filter-col sm-warehouse-filter-search">
                            <label className="form-label small fw-semibold mb-1" htmlFor="warehouse-search-input">
                                Search Name or Code
                            </label>
                            <SearchInput
                                id="warehouse-search-input"
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                onClear={() => {
                                    setSearchText('');
                                    reloadList({ page: 1, search: '' });
                                }}
                                onSubmit={handleSearchSubmit}
                                placeholder="Search by name, code, store..."
                                ariaLabel="Search warehouses by name, code, city, or store"
                            />
                        </div>
                        <div className="sm-warehouse-filter-col sm-warehouse-filter-store">
                            <label className="form-label small fw-semibold mb-1" htmlFor="warehouse-store-filter">
                                Store
                            </label>
                            <ThemedSelect
                                inputId="warehouse-store-filter"
                                ariaLabel="Filter by Store"
                                options={storeOptions}
                                value={storeFilter}
                                onChange={(val) => setStoreFilter(val || '')}
                                placeholder="All Stores"
                                isSearchable={storeOptions.length > 6}
                            />
                        </div>
                        <div className="sm-warehouse-filter-col sm-warehouse-filter-type">
                            <label className="form-label small fw-semibold mb-1" htmlFor="warehouse-type-filter">
                                Warehouse Type
                            </label>
                            <ThemedSelect
                                inputId="warehouse-type-filter"
                                ariaLabel="Filter by Warehouse Type"
                                options={WAREHOUSE_TYPES}
                                value={typeFilter}
                                onChange={(val) => setTypeFilter(val || '')}
                                placeholder="All Types"
                                isSearchable={false}
                            />
                        </div>
                        <div className="sm-warehouse-filter-col sm-warehouse-filter-status">
                            <label className="form-label small fw-semibold mb-1" htmlFor="warehouse-status-filter">
                                Status
                            </label>
                            <ThemedSelect
                                inputId="warehouse-status-filter"
                                ariaLabel="Filter by Status"
                                options={statusOptions}
                                value={statusFilter}
                                onChange={(val) => setStatusFilter(val || '')}
                                placeholder="All Statuses"
                                isSearchable={false}
                            />
                        </div>
                        <div className="sm-warehouse-filter-col sm-warehouse-filter-pos">
                            <label className="form-label small fw-semibold mb-1" htmlFor="warehouse-pos-filter">
                                POS Availability
                            </label>
                            <ThemedSelect
                                inputId="warehouse-pos-filter"
                                ariaLabel="Filter by POS Availability"
                                options={posOptions}
                                value={posFilter}
                                onChange={(val) => setPosFilter(val || '')}
                                placeholder="All POS States"
                                isSearchable={false}
                            />
                        </div>
                        <div className="sm-warehouse-filter-actions">
                            <button type="submit" className="btn btn-sm sm-btn-orange" title="Apply Filters">
                                Apply
                            </button>
                            <button type="button" className="btn btn-sm sm-btn-reset" onClick={handleResetFilters}>
                                Reset
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {!isLoading && itemsValue.length === 0 ? (
                <div className="card border p-5 text-center" data-testid="warehouse-empty-state">
                    <FontAwesomeIcon icon={faWarehouse} className="fs-1 mb-3" style={{ color: '#F97316' }} />
                    <h5 className="fw-bold mb-1" style={{ color: '#092B48' }}>
                        {hasActiveFilters ? 'No warehouses match your filters' : 'No warehouses found'}
                    </h5>
                    <p className="text-muted small mb-3">
                        {hasActiveFilters
                            ? 'Try clearing or adjusting your search query, store, type, status, or POS availability filters.'
                            : 'Create a warehouse location to start managing inventory for the active store.'}
                    </p>
                    <div className="d-flex justify-content-center gap-2">
                        {hasActiveFilters && (
                            <button type="button" className="btn btn-sm sm-btn-reset px-3" onClick={handleResetFilters}>
                                Reset Filters
                            </button>
                        )}
                        {canCreate && (
                            <button
                                type="button"
                                className="btn btn-sm sm-btn-orange px-3"
                                onClick={() => navigate('/user/warehouse/create')}
                            >
                                <FontAwesomeIcon icon={faPlus} className="me-1" />
                                Add Warehouse
                            </button>
                        )}
                    </div>
                </div>
            ) : (
                <ReactDataTable
                    columns={columns}
                    items={itemsValue}
                    onChange={onChange}
                    isLoading={isLoading}
                    totalRows={totalRecord}
                    isCallFetchDataApi={isCallFetchDataApi}
                    isShowSearch={true}
                />
            )}

            <DeleteWarehouse onClickDeleteModel={onClickDeleteModel} deleteModel={deleteModel} onDelete={isDelete} />

            <Modal show={Boolean(statusTarget)} onHide={() => setStatusTarget(null)} centered>
                <Modal.Header closeButton>
                    <Modal.Title>
                        {statusTarget?.status ? 'Deactivate Warehouse' : 'Activate Warehouse'}
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    Are you sure you want to {statusTarget?.status ? 'deactivate' : 'activate'}{' '}
                    <strong>{statusTarget?.name}</strong>?
                    {statusTarget?.status && (
                        <div className="alert alert-warning mt-3 mb-0 small">
                            Inactive warehouses will not be eligible for new POS selections while preserving all historical inventory and transactions.
                        </div>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <button type="button" className="btn btn-secondary" onClick={() => setStatusTarget(null)}>
                        Cancel
                    </button>
                    <button
                        type="button"
                        className="btn text-white"
                        style={{ backgroundColor: '#F97316' }}
                        onClick={handleConfirmToggleStatus}
                    >
                        Confirm
                    </button>
                </Modal.Footer>
            </Modal>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => {
    const { warehouses, totalRecord, isLoading, allConfigData, isCallFetchDataApi } = state;
    return { warehouses, totalRecord, isLoading, allConfigData, isCallFetchDataApi };
};

export default connect(mapStateToProps, { fetchWarehouses })(Warehouses);
