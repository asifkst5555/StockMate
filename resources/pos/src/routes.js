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
const ExpenseCategory = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense-category/ExpenseCategory"));
const Expenses = lazy(() => import(/* webpackChunkName: "expenses" */ "./components/expense/Expenses"));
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
        permission: Permissions.MANAGE_DASHBOARD,
    },
    {
        path: "brands",
        ele: <Brands />,
        permission: Permissions.MANAGE_BRANDS,
    },
    // {
    //     path: "currencies",
    //     ele: <Currencies />,
    //     permission: Permissions.MANAGE_CURRENCY,
    // },
    {
        path: "warehouses",
        ele: <Warehouses />,
        permission: Permissions.MANAGE_WAREHOUSES,
    },
    {
        path: "warehouse/create",
        ele: <CreateWarehouse />,
        permission: Permissions.CREATE_WAREHOUSES,
    },
    {
        path: "warehouse/edit/:id",
        ele: <EditWarehouse />,
        permission: Permissions.EDIT_WAREHOUSES,
    },
    {
        path: "warehouse/detail/:id",
        ele: <WarehouseDetail />,
        permission: Permissions.VIEW_WAREHOUSES,
    },
    {
        path: "product-categories",
        ele: <ProductCategory />,
        permission: Permissions.MANAGE_PRODUCT_CATEGORIES,
    },
    {
        path: "product-categories/:categoryId/products",
        ele: <CategoryProductsPage />,
        permission: Permissions.VIEW_PRODUCTS,
    },
    {
        path: "variations",
        ele: <Variation />,
        permission: Permissions.MANAGE_VARIATIONS,
    },

    {
        path: "units",
        ele: <Units />,
        permission: Permissions.MANAGE_UNITS,
    },
    {
        path: "base-units",
        ele: <BaseUnits />,
        permission: Permissions.MANAGE_UNITS,
    },
    {
        path: "suppliers",
        ele: <Suppliers />,
        permission: Permissions.MANAGE_SUPPLIERS,
    },
    {
        path: "suppliers/create",
        ele: <CreateSupplier />,
        permission: Permissions.CREATE_SUPPLIERS,
    },
    {
        path: "suppliers/edit/:id",
        ele: <EditSupplier />,
        permission: Permissions.EDIT_SUPPLIERS,
    },
    {
        path: "suppliers/:id/ledger",
        ele: <SupplierLedger />,
        permission: Permissions.MANAGE_SUPPLIERS,
    },
    {
        path: "customers",
        ele: <Customers />,
        permission: Permissions.MANAGE_CUSTOMERS,
    },
    {
        path: "customers/create",
        ele: <CreateCustomer />,
        permission: Permissions.CREATE_CUSTOMERS,
    },
    {
        path: "customers/edit/:id",
        ele: <EditCustomer />,
        permission: Permissions.EDIT_CUSTOMERS,
    },
    {
        path: "users",
        ele: <User />,
        permission: Permissions.MANAGE_USER,
    },
    {
        path: "users/create",
        ele: <CreateUser />,
        permission: Permissions.CREATE_USERS,
    },
    {
        path: "users/edit/:id",
        ele: <EditUser />,
        permission: Permissions.EDIT_USERS,
    },
    {
        path: "users/detail/:id",
        ele: <UserDetail />,
        permission: Permissions.VIEW_USERS,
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
        permission: Permissions.MANAGE_PRODUCTS,
    },
    {
        path: "products/create",
        ele: <CreateProduct />,
        permission: Permissions.CREATE_PRODUCTS,
    },
    {
        path: "products/edit/:id",
        ele: <EditProduct />,
        permission: Permissions.EDIT_PRODUCTS,
    },
    {
        path: "products/detail/:id",
        ele: <ProductDetail />,
        permission: Permissions.VIEW_PRODUCTS,
    },
    {
        path: "adjustments",
        ele: <Adjustments />,
        permission: Permissions.MANAGE_ADJUSTMENTS,
    },
    {
        path: "adjustments/create",
        ele: <CreateAdjustment />,
        permission: Permissions.CREATE_ADJUSTMENTS,
    },
    {
        path: "adjustments/:id",
        ele: <EditAdjustMent />,
        permission: Permissions.EDIT_ADJUSTMENTS,
    },
    {
        path: "settings",
        ele: <Settings />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "store",
        ele: <Store />,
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
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "pos-display-order",
        ele: <PosDisplayOrder />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "dual-screen-settings",
        ele: <DualScreenSetting />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "backup-restore",
        ele: <StoreBackup />,
        permission: Permissions.MANAGE_SETTING,
    },
    {
        path: "dashboard-customization",
        ele: <DashboardCustomization />,
        permission: Permissions.MANAGE_SETTING,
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
        permission: Permissions.MANAGE_EXPENSES_CATEGORIES,
    },
    {
        path: "expenses",
        ele: <Expenses />,
        permission: Permissions.MANAGE_EXPENSES,
    },
    {
        path: "expenses/create",
        ele: <CreateExpense />,
        permission: Permissions.CREATE_EXPENSES,
    },
    {
        path: "expenses/edit/:id",
        ele: <EditExpense />,
        permission: Permissions.EDIT_EXPENSES,
    },
    {
        path: "purchases",
        ele: <Purchases />,
        permission: Permissions.MANAGE_PURCHASE,
    },
    {
        path: "purchases/create",
        ele: <CreatePurchase />,
        permission: Permissions.CREATE_PURCHASES,
    },
    {
        path: "purchases/edit/:id",
        ele: <EditPurchase />,
        permission: Permissions.EDIT_PURCHASES,
    },
    {
        path: "purchases/detail/:id",
        ele: <PurchaseDetails />,
        permission: Permissions.VIEW_PURCHASES,
    },
    {
        path: "purchases/return/:id",
        ele: <CreatePurchaseReturn />,
        permission: Permissions.CREATE_PURCHASES,
    },
    {
        path: "purchases/return/edit/:id",
        ele: <EditPurchaseReturn />,
        permission: Permissions.EDIT_PURCHASES,
    },
    {
        path: "pos",
        ele: <PosMainPage />,
        permission: Permissions.MANAGE_POS_SCREEN,
    },
    {
        path: "/payment",
        ele: <PrintData />,
        permission: "",
    },
    {
        path: "user-detail",
        ele: <UserDetail />,
        permission: Permissions.MANAGE_USER,
    },
    {
        path: "sales",
        ele: <Sales />,
        permission: Permissions.MANAGE_SALE,
    },
    {
        path: "sales/create",
        ele: <CreateSale />,
        permission: Permissions.CREATE_SALES,
    },
    {
        path: "sales/edit/:id",
        ele: <EditSale />,
        permission: Permissions.EDIT_SALES,
    },
    {
        path: "sales/return/:id",
        ele: <CreateSaleReturn />,
        permission: Permissions.CREATE_SALES,
    },
    {
        path: "sales/return/edit/:id",
        ele: <EditSaleReturnFromSale />,
        permission: Permissions.EDIT_SALES,
    },
    {
        path: "quotations",
        ele: <Quotations />,
        permission: Permissions.MANAGE_QUOTATION,
    },
    {
        path: "quotations/create",
        ele: <CreateQuotation />,
        permission: Permissions.CREATE_QUOTATIONS,
    },
    {
        path: "quotations/edit/:id",
        ele: <EditQuotation />,
        permission: Permissions.EDIT_QUOTATIONS,
    },
    {
        path: "quotations/Create_sale/:id",
        ele: <CreateQuotationSale />,
        permission: Permissions.CREATE_SALES,
    },
    {
        path: "quotations/detail/:id",
        ele: <QuotationDetails />,
        permission: Permissions.VIEW_QUOTATIONS,
    },
    {
        path: "sale-return",
        ele: <SaleReturn />,
        permission: Permissions.MANAGE_SALE_RETURN,
    },
    {
        path: "sale-return/edit/:id",
        ele: <EditSaleReturn />,
        permission: Permissions.EDIT_SALE_RETURN,
    },
    {
        path: "sale-return/detail/:id",
        ele: <SaleReturnDetails />,
        permission: Permissions.VIEW_SALE_RETURN,
    },
    {
        path: "sales/detail/:id",
        ele: <SaleDetails />,
        permission: Permissions.VIEW_SALES,
    },
    {
        path: "purchase-return",
        ele: <PurchaseReturn />,
        permission: Permissions.MANAGE_PURCHASE_RETURN,
    },
    {
        path: "purchase-return/create",
        ele: <CreatePurchaseReturn />,
        permission: Permissions.CREATE_PURCHASE_RETURN,
    },
    {
        path: "purchase-return/edit/:id",
        ele: <EditPurchaseReturnForm />,
        permission: Permissions.EDIT_PURCHASE_RETURN,
    },
    {
        path: "purchase-return/detail/:id",
        ele: <PurchaseReturnDetails />,
        permission: Permissions.VIEW_PURCHASE_RETURN,
    },
    {
        path: "report/report-warehouse",
        ele: <WarehouseReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/report-sale",
        ele: <SaleReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/report-stock",
        ele: <StockReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/report-detail-stock/:id",
        ele: <StockDetails />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/report-top-selling-products",
        ele: <TopSellingProductsReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/report-product-quantity",
        ele: <ProductQuantityReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/report-purchase",
        ele: <PurchaseReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/suppliers",
        ele: <SuppliersReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/profit-loss",
        ele: <ProfitLossReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "import-wizard",
        ele: <ImportWizardPage />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/custom-export",
        ele: <CustomExportPage />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/custom-builder",
        ele: <CustomReportBuilderPage />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "report/suppliers/details/:id",
        ele: <SupplierReportDetails />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "print/barcode",
        ele: <PrintBarcode />,
        permission: Permissions.MANAGE_PRODUCTS,
    },
    {
        path: "roles",
        ele: <Role />,
        permission: Permissions.MANAGE_ROLES,
    },
    {
        path: "roles/create",
        ele: <CreateRole />,
        permission: Permissions.CREATE_ROLES,
    },
    {
        path: "roles/edit/:id",
        ele: <EditRole />,
        permission: Permissions.EDIT_ROLES,
    },
    {
        path: "transfers",
        ele: <Transfers />,
        permission: Permissions.MANAGE_TRANSFERS,
    },
    {
        path: "transfers/create",
        ele: <CreateTransfer />,
        permission: Permissions.CREATE_TRANSFERS,
    },
    {
        path: "transfers/:id",
        ele: <EditTransfer />,
        permission: Permissions.EDIT_TRANSFERS,
    },
    {
        path: "email-templates",
        ele: <EmailTemplates />,
        permission: Permissions.MANAGE_EMAIL_TEMPLATES,
    },
    {
        path: "email-templates/:id",
        ele: <EditEmailTemplate />,
        permission: Permissions.MANAGE_EMAIL_TEMPLATES,
    },
    {
        path: "sms-templates",
        ele: <SmsTemplates />,
        permission: Permissions.MANAGE_SMS_TEMPLATES,
    },
    {
        path: "sms-templates/:id",
        ele: <EditSmsTemplate />,
        permission: Permissions.MANAGE_SMS_TEMPLATES,
    },
    {
        path: "report/best-customers",
        ele: <BestCustomerReport />,
        permission: "",
    },
    {
        path: "report/customers",
        ele: <CustomersReport />,
        permission: "",
    },
    {
        path: "report/customers/details/:id",
        ele: <CustomerReportDetails />,
        permission: "",
    },
    {
        path: "report/register",
        ele: <RegisterReport />,
        permission: Permissions.MANAGE_REPORTS,
    },
    {
        path: "sms-api",
        ele: <SmsApi />,
        permission: Permissions.MANAGE_SMS_API,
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
        permission: '',
    },
    {
        path: "customer-display",
        ele: <CustomerDisplay />,
        permission: "",
    },
];

export { adminRoute } from "./adminRoutes";
