import React from 'react';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import WarehouseInventoryValuationSection from '../components/report/warehouseReport/WarehouseInventoryValuationSection';
import apiConfig from '../config/apiConfig';

jest.mock('../config/apiConfig', () => ({
    get: jest.fn(),
}));

describe('WarehouseInventoryValuationSection', () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    it('renders loading state and then displays All Warehouses + individual warehouse cards in BDT', async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                data: {
                    currency_symbol: '৳',
                    all_warehouses_total_cost: 4380.0,
                    all_warehouses_sku_count: 4,
                    missing_cost_count: 1,
                    warehouses: [
                        {
                            warehouse_id: 731,
                            warehouse_name: 'Home',
                            total_cost_value: 2100.0,
                            total_quantity: 34,
                            sku_count: 3,
                            missing_cost_count: 1,
                        },
                        {
                            warehouse_id: 732,
                            warehouse_name: 'Restaurant',
                            total_cost_value: 2280.0,
                            total_quantity: 13,
                            sku_count: 2,
                            missing_cost_count: 0,
                        },
                    ],
                },
            },
        });

        render(
            <WarehouseInventoryValuationSection
                allConfigData={{ is_currency_right: 'false' }}
                frontSetting={{ value: { currency_symbol: '৳' } }}
            />
        );

        expect(screen.getByTestId('valuation-loading')).toBeInTheDocument();

        await waitFor(() => {
            expect(screen.getByTestId('valuation-card-all')).toBeInTheDocument();
        });

        expect(screen.getByText('Current Inventory Valuation')).toBeInTheDocument();
        expect(screen.getByText(/Independent of Date Filter/i)).toBeInTheDocument();
        expect(screen.getByTestId('valuation-card-all')).toHaveTextContent('৳ 4,380.00');
        expect(screen.getByTestId('valuation-card-warehouse-731')).toHaveTextContent('Home');
        expect(screen.getByTestId('valuation-card-warehouse-731')).toHaveTextContent('৳ 2,100.00');
        expect(screen.getByTestId('valuation-card-warehouse-731')).toHaveTextContent('1 missing cost');
        expect(screen.getByTestId('valuation-card-warehouse-732')).toHaveTextContent('Restaurant');
        expect(screen.getByTestId('valuation-card-warehouse-732')).toHaveTextContent('৳ 2,280.00');
        expect(screen.getByTestId('missing-cost-warning')).toHaveTextContent('1 SKU has missing/null unit cost');
    });

    it('renders empty state when no authorized warehouses are returned', async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                data: {
                    currency_symbol: '৳',
                    all_warehouses_total_cost: 0,
                    all_warehouses_sku_count: 0,
                    missing_cost_count: 0,
                    warehouses: [],
                },
            },
        });

        render(<WarehouseInventoryValuationSection allConfigData={{}} frontSetting={{}} />);

        await waitFor(() => {
            expect(screen.getByTestId('valuation-empty')).toBeInTheDocument();
        });
    });

    it('renders error state and retries on click', async () => {
        apiConfig.get
            .mockRejectedValueOnce({ response: { status: 500, data: { message: 'Server error' } } })
            .mockResolvedValueOnce({
                data: {
                    data: {
                        currency_symbol: '৳',
                        all_warehouses_total_cost: 500,
                        all_warehouses_sku_count: 1,
                        missing_cost_count: 0,
                        warehouses: [
                            {
                                warehouse_id: 731,
                                warehouse_name: 'Home',
                                total_cost_value: 500,
                                total_quantity: 5,
                                sku_count: 1,
                                missing_cost_count: 0,
                            },
                        ],
                    },
                },
            });

        render(<WarehouseInventoryValuationSection allConfigData={{}} frontSetting={{}} />);

        await waitFor(() => {
            expect(screen.getByTestId('valuation-error')).toHaveTextContent('Server error');
        });

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: /Retry/i }));
        });

        await waitFor(() => {
            expect(screen.getByTestId('valuation-card-all')).toHaveTextContent('৳ 500.00');
        });
    });

    it('hides valuation section gracefully when user receives 403 forbidden', async () => {
        apiConfig.get.mockRejectedValueOnce({ response: { status: 403 } });

        const { container } = render(
            <WarehouseInventoryValuationSection allConfigData={{}} frontSetting={{}} />
        );

        await waitFor(() => {
            expect(container.firstChild).toBeNull();
        });
    });
});
