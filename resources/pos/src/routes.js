import { lazy } from "react";
import { Navigate } from "react-router-dom";
const Dashboard = lazy(() => import(/* webpackChunkName: "dashboard" */ "./components/dashboard/Dashboard"));
const Brands = lazy(() => import(/* webpackChunkName: "products" */ "./components/brands/Brands"));
const Currencies = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/currency/Currencies"));
const Warehouses = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/warehouse/Warehouses"));
const CreateWarehouse = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/warehouse/CreateWarehouse"));
const EditWarehouse = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/warehouse/EditWarehouse"));
const ProductCategory = lazy(() => import(/* webpackChunkName: "products" */ "./components/productCategory/ProductCategory"));
const CategoryProductsPage = lazy(() => import(/* webpackChunkName: "products" */ "./components/productCategory/CategoryProductsPage"));
const Units = lazy(() => import(/* webpackChunkName: "products" */ "./components/units/Units"));
const Suppliers = lazy(() => import(/* webpackChunkName: "people" */ "./components/supplier/Suppliers"));
const CreateSupplier = lazy(() => import(/* webpackChunkName: "people" */ "./components/supplier/CreateSupplier"));
const EditSupplier = lazy(() => import(/* webpackChunkName: "people" */ "./components/supplier/EditSupplier"));
const SupplierLedger = lazy(() => import(/* webpackChunkName: "people" */ "./components/supplier/SupplierLedger"));
const Customers = lazy(() => import(/* webpackChunkName: "people" */ "./components/customer/Customers"));
const CreateCustomer = lazy(() => import(/* webpackChunkName: "people" */ "./components/customer/CreateCustomer"));
const EditCustomer = lazy(() => import(/* webpackChunkName: "people" */ "./components/customer/EditCustomer"));
const User = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/users/User"));
const CreateUser = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/users/CreateUser"));
const EditUser = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/users/EditUser"));
const UserDetail = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/users/UserDetail"));
import UpdateProfile from "./components/user-profile/UpdateProfile";
import NotificationsPage from "./components/notifications/NotificationsPage";
import NotificationSettingsPage from "./components/notifications/NotificationSettingsPage";
const Product = lazy(() => import(/* webpackChunkName: "products" */ "./components/product/Product"));
const CreateProduct = lazy(() => import(/* webpackChunkName: "products" */ "./components/product/CreateProduct"));
const EditProduct = lazy(() => import(/* webpackChunkName: "products" */ "./components/product/EditProduct"));
const ProductDetail = lazy(() => import(/* webpackChunkName: "products" */ "./components/product/ProductDetail"));
const Settings = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/settings/Settings"));
const DashboardCustomization = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/dashboardCustomization/DashboardCustomization"));
const DashboardPreferences = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/dashboardPreferences/DashboardPreferences"));
const FormFieldSetting = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/formFieldSetting/FormFieldSetting"));
const PosDisplayOrder = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/settings/PosDisplayOrder"));
const StoreBackup = lazy(() => import(/* webpackChunkName: "store-backup" */ "./components/store_backup/StoreBackup"));
const LifecycleAuditViewer = lazy(() => import(/* webpackChunkName: "lifecycle-governance" */ "./shared/lifecycle/LifecycleAuditViewer"));
const ExpenseCategory = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense-category/ExpenseCategory"));
const Expenses = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense/Expenses"));
const RecurringExpenses = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense/RecurringExpenses"));
const RecurringExpenseHistory = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense/RecurringExpenseHistory"));
const CreateExpense = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense/CreateExpense"));
const EditExpense = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense/EditExpense"));
const Purchases = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchase/Purchases"));
const CreatePurchase = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchase/CreatePurchase"));
const EditPurchase = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchase/EditPurchase"));
const PurchaseDetails = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchase/PurchaseDetails"));
import PosMainPage from "./frontend/components/PosMainPage";
import PrintData from "./frontend/components/printModal/PrintData";
const Sales = lazy(() => import(/* webpackChunkName: "sales" */ "./components/sales/Sales"));
const CreateSale = lazy(() => import(/* webpackChunkName: "sales" */ "./components/sales/CreateSale"));
const EditSale = lazy(() => import(/* webpackChunkName: "sales" */ "./components/sales/EditSale"));
const SaleReturn = lazy(() => import(/* webpackChunkName: "sales" */ "./components/saleReturn/SaleReturn"));
const CreateSaleReturn = lazy(() => import(/* webpackChunkName: "sales" */ "./components/saleReturn/CreateSaleReturn"));
const EditSaleReturn = lazy(() => import(/* webpackChunkName: "sales" */ "./components/saleReturn/EditSaleReturn"));
const SaleReturnDetails = lazy(() => import(/* webpackChunkName: "sales" */ "./components/saleReturn/SaleReturnDetails"));
const SaleDetails = lazy(() => import(/* webpackChunkName: "sales" */ "./components/sales/SaleDetails"));
const PurchaseReturn = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchaseReturn/PurchaseReturn"));
const CreatePurchaseReturn = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchaseReturn/CreatePurchaseReturn"));
const EditPurchaseReturn = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchaseReturn/EditPurchaseReturn"));
const PurchaseReturnDetails = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchaseReturn/PurchaseReturnDetails"));
const WarehouseReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/warehouseReport/WarehouseReport"));
const SaleReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/saleReport/SaleReport"));
const PaymentReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/paymentReport/PaymentReport"));
const StockReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/stockReport/StockReport"));
const StockDetails = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/stockReport/StockDetails"));
const TopSellingProductsReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/topSellingReport/TopSellingProductsReport"));
const PurchaseReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/purchaseReport/PurchaseReport"));
const PrintBarcode = lazy(() => import(/* webpackChunkName: "products" */ "./components/printBarcode/PrintBarcode"));
import { Permissions } from "./constants";
const Role = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/roles/Role"));
const CreateRole = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/roles/CreateRole"));
const EditRole = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/roles/EditRole"));
const Adjustments = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/adjustments/Adjustments"));
const CreateAdjustment = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/adjustments/CreateAdjustment"));
const EditAdjustMent = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/adjustments/EditAdjustMent"));
const WarehouseDetail = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/warehouse/WarehouseDetail"));
const ProductQuantityReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/productQuantityReport/ProductQuantityReport"));
const ImportWizardPage = lazy(() => import(/* webpackChunkName: "import-export" */ "./components/importExport/ImportWizardPage"));
const CustomExportPage = lazy(() => import(/* webpackChunkName: "import-export" */ "./components/importExport/CustomExportPage"));
const CustomReportBuilderPage = lazy(() => import(/* webpackChunkName: "reports" */ "./components/importExport/CustomReportBuilderPage"));
const Transfers = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/transfers/Transfers"));
const EditTransfer = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/transfers/EditTransfer"));
const CreateTransfer = lazy(() => import(/* webpackChunkName: "inventory-ops" */ "./components/transfers/CreateTransfer"));
const Prefixes = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/settings/Prefixes"));
const SuppliersReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/supplier-report/SuppliersReport"));
const SupplierReportDetails = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/supplier-report/SupplierReportDetails"));
const EmailTemplates = lazy(() => import(/* webpackChunkName: "email-templates" */ "./components/Email-templates/EmailTemplates"));
const EditEmailTemplate = lazy(() => import(/* webpackChunkName: "email-templates" */ "./components/Email-templates/EditEmailTemplate"));
const Quotations = lazy(() => import(/* webpackChunkName: "quotations" */ "./components/quotations/Quotations"));
const CreateQuotation = lazy(() => import(/* webpackChunkName: "quotations" */ "./components/quotations/CreateQuotation"));
const EditQuotation = lazy(() => import(/* webpackChunkName: "quotations" */ "./components/quotations/EditQuotation"));
const CreateQuotationSale = lazy(() => import(/* webpackChunkName: "quotations" */ "./components/quotations/CreateQuotationSale"));
const QuotationDetails = lazy(() => import(/* webpackChunkName: "quotations" */ "./components/quotations/QuotationDetails"));
const MailSettings = lazy(() => import(/* webpackChunkName: "superadmin-settings" */ "./components/admin/AdminSettings/MailSettings"));
const SmsTemplates = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/sms-templates/SmsTemplates"));
const EditSmsTemplate = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/sms-templates/EditSmsTemplate"));
const BestCustomerReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/best-customerReport/BestCustomerReport"));
const ProfitLossReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/ProfitLossReport/ProfitLossReport"));
const CustomerReportDetails = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/customer-report/CustomerReportDetails"));
const CustomersReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/customer-report/CustomersReport"));
const SmsApi = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/sms-api/SmsApi"));
const EditSaleReturnFromSale = lazy(() => import(/* webpackChunkName: "sales" */ "./components/saleReturn/EditSaleReturnFromSale"));
const Language = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/languages/Language"));
const EditLanguageData = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/languages/EditLanguageData"));
const BaseUnits = lazy(() => import(/* webpackChunkName: "products" */ "./components/base-unit/BaseUnits"));
const RegisterReport = lazy(() => import(/* webpackChunkName: "reports" */ "./components/report/registerReport/RegisterReport"));
const Variation = lazy(() => import(/* webpackChunkName: "products" */ "./components/variation/Variation"));
const ReceiptSettings = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/settings/ReceiptSettings"));
const UpgradePlan = lazy(() => import(/* webpackChunkName: "subscription-portal" */ "./components/manage-subscription/upgrade-plan"));
const ComparePlan = lazy(() => import(/* webpackChunkName: "subscription-portal" */ "./components/manage-subscription/ComparePlan"));
// Phase 4 — Customer Subscription Portal
const SubscriptionPortal = lazy(() => import(/* webpackChunkName: "subscription-portal" */ "./components/subscription-portal"));
const PortalPublicPlanCatalog = lazy(() => import(/* webpackChunkName: "subscription-portal" */ "./components/subscription-portal/PublicPlanCatalog"));
const PortalPrivateOfferSection = lazy(() => import(/* webpackChunkName: "subscription-portal" */ "./components/subscription-portal/PrivateOfferSection"));
const PaymentSuccess = lazy(() => import(/* webpackChunkName: "subscription-portal" */ "./components/PaymentVerify/PaymentSuccess"));
const PaymentFailed = lazy(() => import(/* webpackChunkName: "subscription-portal" */ "./components/PaymentVerify/PaymentFailed"));
const Store = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/store"));
const EditPurchaseReturnForm = lazy(() => import(/* webpackChunkName: "purchases" */ "./components/purchaseReturn/EditPurchaseReturnForm"));
const Taxes = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/settings/Taxes/Taxes"));
const PosSetting = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/settings/PosSetting"));
const PaymentMethod = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/paymentMethod/PaymentMethod"));
import CustomerDisplay from "./components/customerDisplay/customerDisplay";
const DualScreenSetting = lazy(() => import(/* webpackChunkName: "settings-admin" */ "./components/dualScreenSetting/DualScreenSetting"));

export const route = [
    {
        path: "dashboard",
        ele: <Dashboard />,
        permission: [Permissions.VIEW_DASHBOARD, Permissions.MANAGE_DASHBOARD],
    },
    {
        path: "brands",
        ele: <Brands />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_BRANDS,
            Permissions.CREATE_BRANDS,
            Permissions.EDIT_BRANDS,
            Permissions.DELETE_BRANDS,
            Permissions.MANAGE_BRANDS,
        ],
    },
    // {
    //     path: "currencies",
    //     ele: <Currencies />,
    //     permission: Permissions.MANAGE_CURRENCY,
    // },
    {
        path: "warehouses",
        ele: <Warehouses />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_WAREHOUSES,
            Permissions.CREATE_WAREHOUSES,
            Permissions.EDIT_WAREHOUSES,
            Permissions.DELETE_WAREHOUSES,
            Permissions.MANAGE_WAREHOUSES,
        ],
    },
    {
        path: "warehouse/create",
        ele: <CreateWarehouse />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_WAREHOUSES, Permissions.MANAGE_WAREHOUSES],
    },
    {
        path: "warehouse/edit/:id",
        ele: <EditWarehouse />,
        planFeature: "inventory_management",
        permission: [Permissions.EDIT_WAREHOUSES, Permissions.MANAGE_WAREHOUSES],
    },
    {
        path: "warehouse/detail/:id",
        ele: <WarehouseDetail />,
        planFeature: "inventory_management",
        permission: [Permissions.VIEW_WAREHOUSES, Permissions.MANAGE_WAREHOUSES],
    },
    {
        path: "product-categories",
        ele: <ProductCategory />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_PRODUCT_CATEGORIES,
            Permissions.CREATE_PRODUCT_CATEGORIES,
            Permissions.EDIT_PRODUCT_CATEGORIES,
            Permissions.DELETE_PRODUCT_CATEGORIES,
            Permissions.MANAGE_PRODUCT_CATEGORIES,
        ],
    },
    {
        path: "product-categories/:categoryId/products",
        ele: <CategoryProductsPage />,
        planFeature: "inventory_management",
        permission: [Permissions.VIEW_PRODUCTS, Permissions.MANAGE_PRODUCTS],
    },
    {
        path: "variations",
        ele: <Variation />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_VARIATIONS,
            Permissions.CREATE_VARIATIONS,
            Permissions.EDIT_VARIATIONS,
            Permissions.DELETE_VARIATIONS,
            Permissions.MANAGE_VARIATIONS,
        ],
    },

    {
        path: "units",
        ele: <Units />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_UNITS,
            Permissions.CREATE_UNITS,
            Permissions.EDIT_UNITS,
            Permissions.DELETE_UNITS,
            Permissions.MANAGE_UNITS,
        ],
    },
    {
        path: "base-units",
        ele: <BaseUnits />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_UNITS,
            Permissions.CREATE_UNITS,
            Permissions.EDIT_UNITS,
            Permissions.DELETE_UNITS,
            Permissions.MANAGE_UNITS,
        ],
    },
    {
        path: "suppliers",
        ele: <Suppliers />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_SUPPLIERS,
            Permissions.CREATE_SUPPLIERS,
            Permissions.EDIT_SUPPLIERS,
            Permissions.DELETE_SUPPLIERS,
            Permissions.MANAGE_SUPPLIERS,
        ],
    },
    {
        path: "suppliers/create",
        ele: <CreateSupplier />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_SUPPLIERS, Permissions.MANAGE_SUPPLIERS],
    },
    {
        path: "suppliers/edit/:id",
        ele: <EditSupplier />,
        planFeature: "inventory_management",
        permission: [Permissions.EDIT_SUPPLIERS, Permissions.MANAGE_SUPPLIERS],
    },
    {
        path: "suppliers/:id/ledger",
        ele: <SupplierLedger />,
        planFeature: "inventory_management",
        permission: [Permissions.VIEW_SUPPLIERS, Permissions.MANAGE_SUPPLIERS],
    },
    {
        path: "customers",
        ele: <Customers />,
        planFeature: "pos_management",
        permission: [
            Permissions.VIEW_CUSTOMERS,
            Permissions.CREATE_CUSTOMERS,
            Permissions.EDIT_CUSTOMERS,
            Permissions.DELETE_CUSTOMERS,
            Permissions.MANAGE_CUSTOMERS,
        ],
    },
    {
        path: "customers/create",
        ele: <CreateCustomer />,
        planFeature: "pos_management",
        permission: [Permissions.CREATE_CUSTOMERS, Permissions.MANAGE_CUSTOMERS],
    },
    {
        path: "customers/edit/:id",
        ele: <EditCustomer />,
        planFeature: "pos_management",
        permission: [Permissions.EDIT_CUSTOMERS, Permissions.MANAGE_CUSTOMERS],
    },
    {
        path: "users",
        ele: <User />,
        permission: [
            Permissions.VIEW_USERS,
            Permissions.CREATE_USERS,
            Permissions.EDIT_USERS,
            Permissions.DELETE_USERS,
            Permissions.MANAGE_USER,
        ],
    },
    {
        path: "users/create",
        ele: <CreateUser />,
        permission: [Permissions.CREATE_USERS, Permissions.MANAGE_USER],
    },
    {
        path: "users/edit/:id",
        ele: <EditUser />,
        permission: [Permissions.EDIT_USERS, Permissions.MANAGE_USER],
    },
    {
        path: "users/detail/:id",
        ele: <UserDetail />,
        permission: [Permissions.VIEW_USERS, Permissions.MANAGE_USER],
    },
    {
        path: "profile/edit",
        ele: <UpdateProfile />,
        permission: "",
    },
    {
        path: "notifications",
        ele: <NotificationsPage />,
        permission: "",
    },
    {
        path: "notification-settings",
        ele: <NotificationSettingsPage />,
        permission: "",
    },
    {
        path: "products",
        ele: <Product />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_PRODUCTS,
            Permissions.CREATE_PRODUCTS,
            Permissions.EDIT_PRODUCTS,
            Permissions.DELETE_PRODUCTS,
            Permissions.MANAGE_PRODUCTS,
        ],
    },
    {
        path: "products/create",
        ele: <CreateProduct />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_PRODUCTS, Permissions.MANAGE_PRODUCTS],
    },
    {
        path: "products/edit/:id",
        ele: <EditProduct />,
        planFeature: "inventory_management",
        permission: [Permissions.EDIT_PRODUCTS, Permissions.MANAGE_PRODUCTS],
    },
    {
        path: "products/detail/:id",
        ele: <ProductDetail />,
        planFeature: "inventory_management",
        permission: [Permissions.VIEW_PRODUCTS, Permissions.MANAGE_PRODUCTS],
    },
    {
        path: "adjustments",
        ele: <Adjustments />,
        planFeature: "adjustments",
        permission: [
            Permissions.VIEW_ADJUSTMENTS,
            Permissions.CREATE_ADJUSTMENTS,
            Permissions.EDIT_ADJUSTMENTS,
            Permissions.DELETE_ADJUSTMENTS,
            Permissions.MANAGE_ADJUSTMENTS,
        ],
    },
    {
        path: "adjustments/create",
        ele: <CreateAdjustment />,
        planFeature: "adjustments",
        permission: [Permissions.CREATE_ADJUSTMENTS, Permissions.MANAGE_ADJUSTMENTS],
    },
    {
        path: "adjustments/:id",
        ele: <EditAdjustMent />,
        planFeature: "adjustments",
        permission: [Permissions.EDIT_ADJUSTMENTS, Permissions.MANAGE_ADJUSTMENTS],
    },
    {
        path: "settings",
        ele: <Settings />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "store",
        ele: <Store />,
        adminOnly: true,
        permission: "",
    },
    {
        path: "prefixes",
        ele: <Prefixes />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "receipt-settings",
        ele: <ReceiptSettings />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "taxes",
        ele: <Taxes />,
        permission: Permissions.MANAGE_SETTING
    },
    {
        path: "pos-settings",
        ele: <PosSetting />,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "pos-display-order",
        ele: <PosDisplayOrder />,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "dual-screen-settings",
        ele: <DualScreenSetting />,
        planFeature: "pos_management",
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "backup-restore",
        ele: <StoreBackup />,
        accountOwnerOnly: true,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "dashboard-customization",
        ele: <DashboardCustomization />,
        permission: [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SETTING],
    },
    {
        path: "dashboard-preferences",
        ele: <DashboardPreferences />,
        permission: "",
    },
    {
        path: "form-field-settings",
        ele: <FormFieldSetting />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "expense-categories",
        ele: <ExpenseCategory />,
        permission: [
            Permissions.VIEW_EXPENSE_CATEGORIES,
            Permissions.CREATE_EXPENSE_CATEGORIES,
            Permissions.EDIT_EXPENSE_CATEGORIES,
            Permissions.DELETE_EXPENSE_CATEGORIES,
            Permissions.MANAGE_EXPENSES_CATEGORIES,
        ],
    },
    {
        path: "expenses",
        ele: <Expenses />,
        permission: [
            Permissions.VIEW_EXPENSES,
            Permissions.CREATE_EXPENSES,
            Permissions.EDIT_EXPENSES,
            Permissions.DELETE_EXPENSES,
            Permissions.MANAGE_EXPENSES,
        ],
    },
    {
        path: "expenses/create",
        ele: <CreateExpense />,
        permission: [Permissions.CREATE_EXPENSES, Permissions.MANAGE_EXPENSES],
    },
    {
        path: "expenses/edit/:id",
        ele: <EditExpense />,
        permission: [Permissions.EDIT_EXPENSES, Permissions.MANAGE_EXPENSES],
    },
    {
        path: "recurring-expenses",
        ele: <RecurringExpenses />,
        permission: [
            Permissions.VIEW_EXPENSES,
            Permissions.CREATE_EXPENSES,
            Permissions.EDIT_EXPENSES,
            Permissions.DELETE_EXPENSES,
            Permissions.MANAGE_EXPENSES,
        ],
    },
    {
        path: "recurring-expenses/history",
        ele: <RecurringExpenseHistory />,
        permission: [
            Permissions.VIEW_EXPENSES,
            Permissions.CREATE_EXPENSES,
            Permissions.EDIT_EXPENSES,
            Permissions.DELETE_EXPENSES,
            Permissions.MANAGE_EXPENSES,
        ],
    },
    {
        path: "purchases",
        ele: <Purchases />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_PURCHASES,
            Permissions.CREATE_PURCHASES,
            Permissions.EDIT_PURCHASES,
            Permissions.DELETE_PURCHASES,
            Permissions.MANAGE_PURCHASE,
        ],
    },
    {
        path: "purchases/create",
        ele: <CreatePurchase />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_PURCHASES, Permissions.MANAGE_PURCHASE],
    },
    {
        path: "purchases/edit/:id",
        ele: <EditPurchase />,
        planFeature: "inventory_management",
        permission: [Permissions.EDIT_PURCHASES, Permissions.MANAGE_PURCHASE],
    },
    {
        path: "purchases/detail/:id",
        ele: <PurchaseDetails />,
        planFeature: "inventory_management",
        permission: [Permissions.VIEW_PURCHASES, Permissions.MANAGE_PURCHASE],
    },
    {
        path: "purchases/return/:id",
        ele: <CreatePurchaseReturn />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_PURCHASE_RETURN, Permissions.MANAGE_PURCHASE_RETURN, Permissions.CREATE_PURCHASES, Permissions.MANAGE_PURCHASE],
    },
    {
        path: "purchases/return/edit/:id",
        ele: <EditPurchaseReturn />,
        planFeature: "inventory_management",
        permission: [Permissions.EDIT_PURCHASE_RETURN, Permissions.MANAGE_PURCHASE_RETURN, Permissions.EDIT_PURCHASES, Permissions.MANAGE_PURCHASE],
    },
    {
        path: "pos",
        ele: <PosMainPage />,
        planFeature: "pos_management",
        permission: [Permissions.VIEW_POS_SCREEN, Permissions.MANAGE_POS_SCREEN],
    },
    {
        path: "/payment",
        ele: <PrintData />,
        permission: "",
    },
    {
        path: "user-detail",
        ele: <UserDetail />,
        permission: [Permissions.VIEW_USERS, Permissions.MANAGE_USER],
    },
    {
        path: "sales",
        ele: <Sales />,
        planFeature: "pos_management",
        permission: [
            Permissions.VIEW_SALES,
            Permissions.CREATE_SALES,
            Permissions.EDIT_SALES,
            Permissions.DELETE_SALES,
            Permissions.MANAGE_SALE,
        ],
    },
    {
        path: "sales/create",
        ele: <CreateSale />,
        planFeature: "pos_management",
        permission: [Permissions.CREATE_SALES, Permissions.MANAGE_SALE],
    },
    {
        path: "sales/edit/:id",
        ele: <EditSale />,
        planFeature: "pos_management",
        permission: [Permissions.EDIT_SALES, Permissions.MANAGE_SALE],
    },
    {
        path: "sales/return/:id",
        ele: <CreateSaleReturn />,
        planFeature: "pos_management",
        permission: [Permissions.CREATE_SALE_RETURN, Permissions.MANAGE_SALE_RETURN, Permissions.CREATE_SALES, Permissions.MANAGE_SALE],
    },
    {
        path: "sales/return/edit/:id",
        ele: <EditSaleReturnFromSale />,
        planFeature: "pos_management",
        permission: [Permissions.EDIT_SALE_RETURN, Permissions.MANAGE_SALE_RETURN, Permissions.EDIT_SALES, Permissions.MANAGE_SALE],
    },
    {
        path: "quotations",
        ele: <Quotations />,
        planFeature: "pos_management",
        permission: [
            Permissions.VIEW_QUOTATIONS,
            Permissions.CREATE_QUOTATIONS,
            Permissions.EDIT_QUOTATIONS,
            Permissions.DELETE_QUOTATIONS,
            Permissions.MANAGE_QUOTATION,
        ],
    },
    {
        path: "quotations/create",
        ele: <CreateQuotation />,
        planFeature: "pos_management",
        permission: [Permissions.CREATE_QUOTATIONS, Permissions.MANAGE_QUOTATION],
    },
    {
        path: "quotations/edit/:id",
        ele: <EditQuotation />,
        planFeature: "pos_management",
        permission: [Permissions.EDIT_QUOTATIONS, Permissions.MANAGE_QUOTATION],
    },
    {
        path: "quotations/Create_sale/:id",
        ele: <CreateQuotationSale />,
        planFeature: "pos_management",
        permission: [Permissions.CREATE_SALES, Permissions.MANAGE_SALE],
    },
    {
        path: "quotations/detail/:id",
        ele: <QuotationDetails />,
        planFeature: "pos_management",
        permission: [Permissions.VIEW_QUOTATIONS, Permissions.MANAGE_QUOTATION],
    },
    {
        path: "sale-return",
        ele: <SaleReturn />,
        planFeature: "pos_management",
        permission: [
            Permissions.VIEW_SALE_RETURN,
            Permissions.CREATE_SALE_RETURN,
            Permissions.EDIT_SALE_RETURN,
            Permissions.DELETE_SALE_RETURN,
            Permissions.MANAGE_SALE_RETURN,
        ],
    },
    {
        path: "sale-return/edit/:id",
        ele: <EditSaleReturn />,
        planFeature: "pos_management",
        permission: [Permissions.EDIT_SALE_RETURN, Permissions.MANAGE_SALE_RETURN],
    },
    {
        path: "sale-return/detail/:id",
        ele: <SaleReturnDetails />,
        planFeature: "pos_management",
        permission: [Permissions.VIEW_SALE_RETURN, Permissions.MANAGE_SALE_RETURN],
    },
    {
        path: "sales/detail/:id",
        ele: <SaleDetails />,
        planFeature: "pos_management",
        permission: [Permissions.VIEW_SALES, Permissions.MANAGE_SALE],
    },
    {
        path: "purchase-return",
        ele: <PurchaseReturn />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_PURCHASE_RETURN,
            Permissions.CREATE_PURCHASE_RETURN,
            Permissions.EDIT_PURCHASE_RETURN,
            Permissions.DELETE_PURCHASE_RETURN,
            Permissions.MANAGE_PURCHASE_RETURN,
        ],
    },
    {
        path: "purchase-return/create",
        ele: <CreatePurchaseReturn />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_PURCHASE_RETURN, Permissions.MANAGE_PURCHASE_RETURN],
    },
    {
        path: "purchase-return/edit/:id",
        ele: <EditPurchaseReturnForm />,
        planFeature: "inventory_management",
        permission: [Permissions.EDIT_PURCHASE_RETURN, Permissions.MANAGE_PURCHASE_RETURN],
    },
    {
        path: "purchase-return/detail/:id",
        ele: <PurchaseReturnDetails />,
        planFeature: "inventory_management",
        permission: [Permissions.VIEW_PURCHASE_RETURN, Permissions.MANAGE_PURCHASE_RETURN],
    },
    {
        path: "report/report-warehouse",
        ele: <WarehouseReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_OPERATIONAL_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/report-sale",
        ele: <SaleReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_SALES_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/report-payment",
        ele: <PaymentReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_SALES_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/report-stock",
        ele: <StockReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_OPERATIONAL_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/report-detail-stock/:id",
        ele: <StockDetails />,
        planFeature: "reports",
        permission: [Permissions.VIEW_OPERATIONAL_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/report-top-selling-products",
        ele: <TopSellingProductsReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_OPERATIONAL_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/report-product-quantity",
        ele: <ProductQuantityReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_OPERATIONAL_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/report-purchase",
        ele: <PurchaseReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_COST_MARGIN_REPORTS, Permissions.MANAGE_PURCHASE, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/suppliers",
        ele: <SuppliersReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/profit-loss",
        ele: <ProfitLossReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_PROFIT_LOSS_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "import-wizard",
        ele: <ImportWizardPage />,
        permission: [
            Permissions.CREATE_PRODUCTS,
            Permissions.MANAGE_PRODUCTS,
            Permissions.MANAGE_PRODUCT_CATEGORIES,
            Permissions.MANAGE_BRANDS,
            Permissions.MANAGE_UNITS,
            Permissions.MANAGE_CUSTOMERS,
            Permissions.CREATE_SUPPLIERS,
            Permissions.MANAGE_SUPPLIERS,
            Permissions.CREATE_WAREHOUSES,
            Permissions.MANAGE_WAREHOUSES,
            Permissions.MANAGE_ADJUSTMENTS,
            Permissions.MANAGE_TRANSFERS,
            Permissions.CREATE_PURCHASES,
            Permissions.MANAGE_PURCHASE,
            Permissions.MANAGE_PURCHASE_RETURN,
            Permissions.MANAGE_SALE,
            Permissions.MANAGE_SALE_RETURN,
            Permissions.MANAGE_EXPENSES,
            Permissions.MANAGE_REPORTS,
        ],
    },
    {
        path: "report/custom-export",
        ele: <CustomExportPage />,
        planFeature: "reports",
        permission: [Permissions.EXPORT_CUSTOM_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/custom-builder",
        ele: <CustomReportBuilderPage />,
        planFeature: "reports",
        permission: [Permissions.EXPORT_CUSTOM_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/suppliers/details/:id",
        ele: <SupplierReportDetails />,
        planFeature: "reports",
        permission: [Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "print/barcode",
        ele: <PrintBarcode />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_PRODUCTS, Permissions.EDIT_PRODUCTS, Permissions.MANAGE_PRODUCTS],
    },
    {
        path: "roles",
        ele: <Role />,
        planFeature: "roles_permission",
        permission: [
            Permissions.VIEW_ROLES,
            Permissions.CREATE_ROLES,
            Permissions.EDIT_ROLES,
            Permissions.DELETE_ROLES,
            Permissions.MANAGE_ROLES,
        ],
    },
    {
        path: "roles/create",
        ele: <CreateRole />,
        planFeature: "roles_permission",
        permission: [Permissions.CREATE_ROLES, Permissions.MANAGE_ROLES],
    },
    {
        path: "roles/edit/:id",
        ele: <EditRole />,
        planFeature: "roles_permission",
        permission: [Permissions.EDIT_ROLES, Permissions.MANAGE_ROLES],
    },
    {
        path: "roles/view/:id",
        ele: <EditRole isReadOnly={true} />,
        planFeature: "roles_permission",
        permission: [Permissions.VIEW_ROLES, Permissions.MANAGE_ROLES],
    },
    {
        path: "transfers",
        ele: <Transfers />,
        planFeature: "inventory_management",
        permission: [
            Permissions.VIEW_TRANSFERS,
            Permissions.CREATE_TRANSFERS,
            Permissions.EDIT_TRANSFERS,
            Permissions.DELETE_TRANSFERS,
            Permissions.MANAGE_TRANSFERS,
        ],
    },
    {
        path: "transfers/create",
        ele: <CreateTransfer />,
        planFeature: "inventory_management",
        permission: [Permissions.CREATE_TRANSFERS, Permissions.MANAGE_TRANSFERS],
    },
    {
        path: "transfers/:id",
        ele: <EditTransfer />,
        planFeature: "inventory_management",
        permission: [Permissions.EDIT_TRANSFERS, Permissions.MANAGE_TRANSFERS],
    },
    {
        path: "lifecycle-governance",
        ele: <LifecycleAuditViewer />,
        allowOwnerAccess: true,
        permission: [
            Permissions.VIEW_LIFECYCLE_AUDIT,
            Permissions.APPROVE_SENSITIVE_OPERATIONS,
        ],
    },
    {
        path: "email-templates",
        ele: <EmailTemplates />,
        planFeature: "emails_support",
        permission: [Permissions.EDIT_EMAIL_TEMPLATES, Permissions.MANAGE_EMAIL_TEMPLATES],
    },
    {
        path: "email-templates/:id",
        ele: <EditEmailTemplate />,
        planFeature: "emails_support",
        permission: [Permissions.EDIT_EMAIL_TEMPLATES, Permissions.MANAGE_EMAIL_TEMPLATES],
    },
    {
        path: "sms-templates",
        ele: <SmsTemplates />,
        planFeature: "sms_support",
        permission: [Permissions.EDIT_SMS_TEMPLATES, Permissions.MANAGE_SMS_TEMPLATES],
    },
    {
        path: "sms-templates/:id",
        ele: <EditSmsTemplate />,
        planFeature: "sms_support",
        permission: [Permissions.EDIT_SMS_TEMPLATES, Permissions.MANAGE_SMS_TEMPLATES],
    },
    {
        path: "report/best-customers",
        ele: <BestCustomerReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/customers",
        ele: <CustomersReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/customers/details/:id",
        ele: <CustomerReportDetails />,
        planFeature: "reports",
        permission: [Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "report/register",
        ele: <RegisterReport />,
        planFeature: "reports",
        permission: [Permissions.VIEW_SALES_REPORTS, Permissions.MANAGE_REPORTS],
    },
    {
        path: "sms-api",
        ele: <SmsApi />,
        planFeature: "sms_support",
        permission: [Permissions.EDIT_SMS_APIS, Permissions.MANAGE_SMS_API],
    },
    // {
    //     path: "languages",
    //     ele: <Language />,
    //     permission: Permissions.MANAGE_LANGUAGES,
    // },
    // {
    //     path: "languages/:id",
    //     ele: <EditLanguageData />,
    //     permission: Permissions.MANAGE_LANGUAGES,
    // },
    {
        path: "manage-subscription",
        ele: <Navigate replace to="/user/manage-subscription/portal" />,
        permission: "",
    },
    {
        path: "manage-subscription/upgrade",
        ele: <UpgradePlan />,
        permission: "",
    },
    {
        path: "compare-plan/:id",
        ele: <ComparePlan />,
        permission: "",
    },
    // Phase 4 — Customer Subscription Portal routes
    {
        path: "manage-subscription/portal",
        ele: <SubscriptionPortal />,
        permission: "",
    },
    {
        path: "manage-subscription/portal/plans",
        ele: <PortalPublicPlanCatalog />,
        permission: "",
    },
    {
        path: "manage-subscription/portal/offers",
        ele: <PortalPrivateOfferSection />,
        permission: "",
    },
    {
        path: "payment-success",
        ele: <PaymentSuccess />,
        permission: "",
    },
    {
        path: "payment-failed",
        ele: <PaymentFailed />,
        permission: "",
    },
    {
        path: "payment-methods",
        ele: <PaymentMethod />,
        adminOnly: true,
        accountOwnerOnly: true,
        permission: '',
    },
    {
        path: "customer-display",
        ele: <CustomerDisplay />,
        permission: "",
    },
];

export { adminRoute } from "./adminRoutes";
