import React, { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
    faWarehouse,
    faPenToSquare,
    faBoxesStacked,
    faTriangleExclamation,
    faCoins,
    faArrowLeft,
    faStore,
} from '@fortawesome/free-solid-svg-icons';
import MasterLayout from '../MasterLayout';
import TabTitle from '../../shared/tab-title/TabTitle';
import TopProgressBar from '../../shared/components/loaders/TopProgressBar';
import apiConfig from '../../config/apiConfig';
import { placeholderText } from '../../shared/sharedMethod';

const WarehouseDetail = () => {
    const { id } = useParams();
    const navigate = useNavigate();
    const [loading, setLoading] = useState(true);
    const [overview, setOverview] = useState(null);
    const [activeTab, setActiveTab] = useState('inventory');

    useEffect(() => {
        let mounted = true;
        setLoading(true);
        apiConfig
            .get(`warehouse-overview/${id}`)
            .then((res) => {
                if (mounted) {
                    setOverview(res?.data?.data || null);
                }
            })
            .catch(() => {
                if (mounted) setOverview(null);
            })
            .finally(() => {
                if (mounted) setLoading(false);
            });
        return () => {
            mounted = false;
        };
    }, [id]);

    const wh = overview?.warehouse?.attributes || {};
    const summary = overview?.summary || {};
    const inventory = overview?.inventory || [];
    const movements = overview?.recent_movements || [];
    const adjustments = overview?.adjustments || [];
    const transfers = overview?.transfers || [];
    const purchases = overview?.purchases || [];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText('warehouse.details.title')} />

            {/* Header */}
            <div className="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <div className="d-flex align-items-center gap-2 flex-wrap mb-1">
                        <h2 className="fw-bold mb-0" style={{ color: '#092B48' }}>
                            <FontAwesomeIcon icon={faWarehouse} className="me-2" style={{ color: '#F97316' }} />
                            {wh.name || `Warehouse #${id}`}
                        </h2>
                        {wh.code && <span className="badge bg-light text-dark border font-monospace">{wh.code}</span>}
                        <span className={`badge ${wh.status !== false ? 'bg-success' : 'bg-secondary'}`}>
                            {wh.status !== false ? 'Active' : 'Inactive'}
                        </span>
                        <span className={`badge ${wh.pos_enabled !== false ? 'bg-light-success text-success' : 'bg-light text-muted border'}`}>
                            {wh.pos_enabled !== false ? 'POS Enabled' : 'POS Disabled'}
                        </span>
                    </div>
                    {wh.store_name && (
                        <div className="text-muted small">
                            Parent Store:{' '}
                            <Link to="/user/store" className="fw-semibold text-decoration-none">
                                <FontAwesomeIcon icon={faStore} className="me-1" />
                                {wh.store_name}
                            </Link>
                        </div>
                    )}
                </div>
                <div className="d-flex flex-wrap gap-2">
                    <button
                        type="button"
                        className="btn btn-outline-secondary"
                        onClick={() => navigate('/user/warehouse')}
                    >
                        <FontAwesomeIcon icon={faArrowLeft} className="me-2" />
                        Back to Warehouses
                    </button>
                    <button
                        type="button"
                        className="btn text-white fw-semibold"
                        style={{ backgroundColor: '#F97316' }}
                        onClick={() => navigate(`/user/warehouse/edit/${id}`)}
                    >
                        <FontAwesomeIcon icon={faPenToSquare} className="me-2" />
                        Edit Warehouse
                    </button>
                </div>
            </div>

            {loading ? (
                <div className="card p-5 text-center text-muted">Loading warehouse overview...</div>
            ) : !overview ? (
                <div className="card p-5 text-center text-muted">Unable to load warehouse overview.</div>
            ) : (
                <>
                    {/* Summary Metrics */}
                    <div className="row g-3 mb-4" data-testid="warehouse-detail-metrics">
                        <div className="col-sm-6 col-xl-3">
                            <div className="card border h-100">
                                <div className="card-body">
                                    <div className="text-muted small">Total Products</div>
                                    <div className="fs-2 fw-bold" style={{ color: '#092B48' }}>{summary.total_products ?? 0}</div>
                                </div>
                            </div>
                        </div>
                        <div className="col-sm-6 col-xl-3">
                            <div className="card border h-100">
                                <div className="card-body d-flex justify-content-between align-items-center">
                                    <div>
                                        <div className="text-muted small">Total Stock Quantity</div>
                                        <div className="fs-2 fw-bold text-primary">{summary.total_stock_quantity ?? 0}</div>
                                    </div>
                                    <FontAwesomeIcon icon={faBoxesStacked} className="fs-2 text-primary" />
                                </div>
                            </div>
                        </div>
                        <div className="col-sm-6 col-xl-3">
                            <div className="card border h-100">
                                <div className="card-body d-flex justify-content-between align-items-center">
                                    <div>
                                        <div className="text-muted small">Low Stock Products</div>
                                        <div className="fs-2 fw-bold text-warning">{summary.low_stock_products ?? 0}</div>
                                    </div>
                                    <FontAwesomeIcon icon={faTriangleExclamation} className="fs-2 text-warning" />
                                </div>
                            </div>
                        </div>
                        <div className="col-sm-6 col-xl-3">
                            <div className="card border h-100">
                                <div className="card-body d-flex justify-content-between align-items-center">
                                    <div>
                                        <div className="text-muted small">Stock Valuation</div>
                                        <div className="fs-2 fw-bold text-success">
                                            {summary.valuation_authorized && summary.stock_valuation !== null
                                                ? Number(summary.stock_valuation).toLocaleString()
                                                : 'Unavailable'}
                                        </div>
                                    </div>
                                    <FontAwesomeIcon icon={faCoins} className="fs-2 text-success" />
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* A. Warehouse Information */}
                    <div className="card border mb-4">
                        <div className="card-body">
                            <h6 className="fw-bold mb-3" style={{ color: '#092B48' }}>Warehouse Information</h6>
                            <div className="row g-3 small">
                                <div className="col-md-3"><strong>Code:</strong> {wh.code || '—'}</div>
                                <div className="col-md-3"><strong>Type:</strong> <span className="text-capitalize">{wh.warehouse_type || 'branch'}</span></div>
                                <div className="col-md-3"><strong>Phone:</strong> {wh.phone || '—'}</div>
                                <div className="col-md-3"><strong>Email:</strong> {wh.email || '—'}</div>
                                <div className="col-md-6"><strong>Address:</strong> {[wh.address, wh.city, wh.zip_code, wh.country].filter(Boolean).join(', ') || '—'}</div>
                                <div className="col-md-3"><strong>Parent Store:</strong> {wh.store_name || '—'}</div>
                                <div className="col-md-3"><strong>Status:</strong> {wh.status !== false ? 'Active' : 'Inactive'}</div>
                            </div>
                        </div>
                    </div>

                    {/* Tabs: Inventory | Stock Movements | Related Operations */}
                    <div className="card border">
                        <div className="card-header bg-white d-flex flex-wrap gap-2 pt-3">
                            {[
                                { id: 'inventory', label: `Inventory (${inventory.length})` },
                                { id: 'movements', label: `Recent Movements (${movements.length})` },
                                { id: 'operations', label: `Operations (${adjustments.length + transfers.length + purchases.length})` },
                            ].map((tab) => (
                                <button
                                    key={tab.id}
                                    type="button"
                                    className={`btn btn-sm ${activeTab === tab.id ? 'text-white fw-semibold' : 'btn-light border'}`}
                                    style={activeTab === tab.id ? { backgroundColor: '#F97316' } : undefined}
                                    onClick={() => setActiveTab(tab.id)}
                                >
                                    {tab.label}
                                </button>
                            ))}
                        </div>
                        <div className="card-body table-responsive">
                            {activeTab === 'inventory' && (
                                inventory.length === 0 ? (
                                    <div className="text-center text-muted py-4">No inventory records in this warehouse.</div>
                                ) : (
                                    <table className="table table-hover align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Product Name</th>
                                                <th>SKU</th>
                                                <th className="text-end">Available Qty</th>
                                                <th className="text-end">Stock Value</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {inventory.map((item) => (
                                                <tr key={item.product_id}>
                                                    <td>
                                                        {item.product_name}
                                                        {item.is_low_stock && <span className="badge bg-warning text-dark ms-2">Low</span>}
                                                    </td>
                                                    <td className="font-monospace small">{item.sku || '—'}</td>
                                                    <td className="text-end fw-semibold">{item.quantity}</td>
                                                    <td className="text-end">{item.stock_value !== null ? Number(item.stock_value).toLocaleString() : '—'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )
                            )}

                            {activeTab === 'movements' && (
                                movements.length === 0 ? (
                                    <div className="text-center text-muted py-4">No stock movements recorded yet.</div>
                                ) : (
                                    <table className="table table-hover align-middle mb-0">
                                        <thead>
                                            <tr>
                                                <th>Product</th>
                                                <th>Movement Type</th>
                                                <th className="text-end">Qty Change</th>
                                                <th>Reference</th>
                                                <th>Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {movements.map((m) => (
                                                <tr key={m.id}>
                                                    <td>{m.product_name}</td>
                                                    <td><span className="badge bg-light text-dark border">{m.type}</span></td>
                                                    <td className={`text-end fw-semibold ${m.quantity_change >= 0 ? 'text-success' : 'text-danger'}`}>
                                                        {m.quantity_change > 0 ? `+${m.quantity_change}` : m.quantity_change}
                                                    </td>
                                                    <td className="small text-muted">{m.reference || '—'}</td>
                                                    <td className="small text-muted">{m.date || '—'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )
                            )}

                            {activeTab === 'operations' && (
                                <div className="row g-4">
                                    <div className="col-md-4">
                                        <h6 className="fw-bold">Recent Adjustments ({adjustments.length})</h6>
                                        {adjustments.length === 0 ? <div className="text-muted small">None</div> : (
                                            <ul className="list-group list-group-flush small">
                                                {adjustments.map((a) => (
                                                    <li key={a.id} className="list-group-item px-0 d-flex justify-content-between">
                                                        <span>{a.reference_code || `ADJ-${a.id}`}</span>
                                                        <span className="text-muted">{a.date}</span>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                    <div className="col-md-4">
                                        <h6 className="fw-bold">Recent Transfers ({transfers.length})</h6>
                                        {transfers.length === 0 ? <div className="text-muted small">None</div> : (
                                            <ul className="list-group list-group-flush small">
                                                {transfers.map((t) => (
                                                    <li key={t.id} className="list-group-item px-0">
                                                        <div className="fw-semibold">{t.reference_code || `TR-${t.id}`}</div>
                                                        <div className="text-muted">{t.from_warehouse} → {t.to_warehouse}</div>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                    <div className="col-md-4">
                                        <h6 className="fw-bold">Recent Purchases ({purchases.length})</h6>
                                        {purchases.length === 0 ? <div className="text-muted small">None</div> : (
                                            <ul className="list-group list-group-flush small">
                                                {purchases.map((p) => (
                                                    <li key={p.id} className="list-group-item px-0 d-flex justify-content-between">
                                                        <span>{p.reference_code || `PU-${p.id}`}</span>
                                                        <span className="text-muted">{p.date}</span>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </>
            )}
        </MasterLayout>
    );
};

export default WarehouseDetail;
