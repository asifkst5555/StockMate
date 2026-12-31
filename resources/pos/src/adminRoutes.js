import { lazy } from "react";

const AdminDashboard = lazy(() => import(/* webpackChunkName: "superadmin-core" */ "./components/admin/dashboard/AdminDashboard"));
const Users = lazy(() => import(/* webpackChunkName: "superadmin-users" */ "./components/admin/users"));
const AdminSettings = lazy(() => import(/* webpackChunkName: "superadmin-settings" */ "./components/admin/AdminSettings"));
const Subscriptions = lazy(() => import(/* webpackChunkName: "superadmin-subscriptions" */ "./components/admin/subscriptions"));
const CashPayments = lazy(() => import(/* webpackChunkName: "superadmin-subscriptions" */ "./components/admin/cash-payments"));
const Plans = lazy(() => import(/* webpackChunkName: "superadmin-plans" */ "./components/admin/plans"));
const CreateAdminUser = lazy(() => import(/* webpackChunkName: "superadmin-users" */ "./components/admin/users/CreateAdminUser"));
const EditAdminUser = lazy(() => import(/* webpackChunkName: "superadmin-users" */ "./components/admin/users/EditAdminUser"));
const CreatePlan = lazy(() => import(/* webpackChunkName: "superadmin-plans" */ "./components/admin/plans/CreatePlan"));
const EditPlan = lazy(() => import(/* webpackChunkName: "superadmin-plans" */ "./components/admin/plans/EditPlan"));
const PrivateOffers = lazy(() => import(/* webpackChunkName: "superadmin-offers" */ "./components/admin/private-offers"));
const SubscriptionAuditLogs = lazy(() => import(/* webpackChunkName: "superadmin-audit" */ "./components/admin/audit-logs"));
const ModuleRegistry = lazy(() => import(/* webpackChunkName: "superadmin-modules" */ "./components/admin/modules/ModuleRegistry"));
const AiControlCenter = lazy(() => import(/* webpackChunkName: "superadmin-ai" */ "./components/admin/ai/AiControlCenter"));
const FeaturesRegistry = lazy(() => import(/* webpackChunkName: "superadmin-modules" */ "./components/admin/modules/FeaturesRegistry"));
const TenantEntitlements = lazy(() => import(/* webpackChunkName: "superadmin-modules" */ "./components/admin/modules/TenantEntitlements"));
const PaymentSettings = lazy(() => import(/* webpackChunkName: "superadmin-settings" */ "./components/admin/AdminSettings/PaymentSettings"));
const AuthSettings = lazy(() => import(/* webpackChunkName: "superadmin-settings" */ "./components/admin/AdminSettings/AuthSettings"));
const TrialSettings = lazy(() => import(/* webpackChunkName: "superadmin-settings" */ "./components/admin/AdminSettings/TrialSettings"));
const MailSettings = lazy(() => import(/* webpackChunkName: "superadmin-settings" */ "./components/admin/AdminSettings/MailSettings"));
const Transactions = lazy(() => import(/* webpackChunkName: "superadmin-subscriptions" */ "./components/admin/transactions"));
const AdminUserDetail = lazy(() => import(/* webpackChunkName: "superadmin-users" */ "./components/admin/users/AdminUserDetail"));
const HeroSection = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/heroSection"));
const Services = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/services"));
const Partners = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/partners"));
const WhyChooseUs = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/why-choose-us"));
const Testimonials = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/testimonials"));
const FAQs = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/FAQs"));
const ServicesForm = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/services/ServicesForm"));
const PrivacyPolicy = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/pages/PrivacyPolicy"));
const RefundPolicy = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/pages/RefundPolicy"));
const TermsAndConditions = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/pages/TermsAndConditions"));
const Inquiries = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/Inquiries"));
const Features = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/features"));
const Steps = lazy(() => import(/* webpackChunkName: "superadmin-cms" */ "./components/admin/front-cms/steps"));

const Language = lazy(() => import(/* webpackChunkName: "superadmin-shared" */ "./components/languages/Language"));
const EditLanguageData = lazy(() => import(/* webpackChunkName: "superadmin-shared" */ "./components/languages/EditLanguageData"));
const Currencies = lazy(() => import(/* webpackChunkName: "superadmin-shared" */ "./components/currency/Currencies"));
const UpdateProfile = lazy(() => import(/* webpackChunkName: "superadmin-shared" */ "./components/user-profile/UpdateProfile"));
const NotificationsPage = lazy(() => import(/* webpackChunkName: "superadmin-shared" */ "./components/notifications/NotificationsPage"));
const NotificationSettingsPage = lazy(() => import(/* webpackChunkName: "superadmin-shared" */ "./components/notifications/NotificationSettingsPage"));

export const adminRoute = [
    { path: "dashboard", ele: <AdminDashboard />, permission: "" },
    { path: "users", ele: <Users />, permission: "" },
    { path: "users/create", ele: <CreateAdminUser />, permission: "" },
    { path: "users/edit/:id", ele: <EditAdminUser />, permission: "" },
    { path: "users/detail/:id", ele: <AdminUserDetail />, permission: "" },
    { path: "subscriptions", ele: <Subscriptions />, permission: "" },
    { path: "transactions", ele: <Transactions />, permission: "" },
    { path: "cash-payments", ele: <CashPayments />, permission: "" },
    { path: "languages", ele: <Language />, permission: "" },
    { path: "languages/:id", ele: <EditLanguageData />, permission: "" },
    { path: "currencies", ele: <Currencies />, permission: "" },
    { path: "plans", ele: <Plans />, permission: "" },
    { path: "plans/create", ele: <CreatePlan />, permission: "" },
    { path: "plans/edit/:id", ele: <EditPlan />, permission: "" },
    { path: "private-offers", ele: <PrivateOffers />, permission: "" },
    { path: "subscription-audit-logs", ele: <SubscriptionAuditLogs />, permission: "" },
    { path: "settings", ele: <AdminSettings />, permission: "" },
    { path: "front-cms/hero-section", ele: <HeroSection />, permission: "" },
    { path: "front-cms/services", ele: <Services />, permission: "" },
    { path: "front-cms/services/edit/:id", ele: <ServicesForm />, permission: "" },
    { path: "front-cms/partners", ele: <Partners />, permission: "" },
    { path: "front-cms/why-choose-us", ele: <WhyChooseUs />, permission: "" },
    { path: "front-cms/testimonials", ele: <Testimonials />, permission: "" },
    { path: "front-cms/faqs", ele: <FAQs />, permission: "" },
    { path: "front-cms/steps", ele: <Steps />, permission: "" },
    { path: "mail-settings", ele: <MailSettings />, permission: "" },
    { path: "auth-settings", ele: <AuthSettings />, permission: "" },
    { path: "payment-settings", ele: <PaymentSettings />, permission: "" },
    { path: "trial-settings", ele: <TrialSettings />, permission: "" },
    { path: "modules", ele: <ModuleRegistry />, permission: "" },
    { path: "ai", ele: <AiControlCenter />, permission: "" },
    { path: "ai/:tab", ele: <AiControlCenter />, permission: "" },
    { path: "features", ele: <FeaturesRegistry />, permission: "" },
    { path: "tenant-entitlements", ele: <TenantEntitlements />, permission: "" },
    { path: "profile/edit", ele: <UpdateProfile />, permission: "" },
    { path: "notifications", ele: <NotificationsPage />, permission: "" },
    { path: "notification-settings", ele: <NotificationSettingsPage />, permission: "" },
    { path: "front-cms/pages/privacy-policy", ele: <PrivacyPolicy />, permission: "" },
    { path: "front-cms/pages/refund-policy", ele: <RefundPolicy />, permission: "" },
    { path: "front-cms/pages/terms-conditions", ele: <TermsAndConditions />, permission: "" },
    { path: "front-cms/features", ele: <Features />, permission: "" },
    { path: "inquiries", ele: <Inquiries />, permission: "" },
];
