import Auth from '../Auth.js';
import { rememberIntended, loginPathFor } from '../IntendedUrl.js';
import { isSellerUser, sellerUserCan, sellerLandingPath } from '../SellerUser.js';
import { createRouter, createWebHistory } from "vue-router";
import axios from "axios";
import { trackRecent } from '../utils/recentItems';
const Install = () => import("../views/Install");

// Auth
const Login = () => import("../views/Login");
const ForgotPassword = () => import("../views/ForgotPassword");
const ResetPassword = () => import("../views/ResetPassword");

// Containers
const TheContainer = () => import("../containers/TheContainer.vue");
const TheContainerSeller = () => import("../containers/TheContainerSeller");
const TheContainerDeliveryBoy = () => import("../containers/TheContainerDeliveryBoy");
const Settings = () => import('../views/Settings');

// Views
const Dashboard = () => import("../views/Dashboard.vue");
const Orders = () => import("../views/Orders/Orders.vue");
const DeliveryRoute = () => import("../views/Orders/DeliveryRoute.vue"); // delivery boy panel
const OrderGroups = () => import("../views/Orders/OrderGroups.vue"); // shared by the admin and seller panels
const ViewOrder = () => import("../views/Orders/ViewOrder");
const SelfPickupOrders = () => import("../views/Orders/SelfPickupOrders");
const ViewSelfPickupOrder = () => import("../views/Orders/ViewSelfPickupOrder");

// Notification Panel
const NotificationPanel = () => import("../views/NotificationPanel.vue");

// Categories
const ManageCategories = () => import(/* webpackChunkName: "manage_categories" */ "../views/Category/ManageCategories");

// Products
const Products = () => import("../views/Product/Products");
const EditProduct = () => import("../views/Product/EditProduct");
const CloneProduct = () => import("../views/Product/EditProduct");
const ApproveRequests = () => import("../views/Product/ApproveRequests");
const ViewProduct = () => import("../views/Product/ViewProduct");
const Taxes = () => import("../views/Product/Taxes/Taxes");
const TaxSettings = () => import("../views/Setting/TaxSettings");
const Media = () => import("../views/Product/Media");
const ProductOrder = () => import("../views/Product/ProductOrder");
const ProductRatings = () => import("../views/Product/ProductRatings");
const BulkUpload = () => import("../views/Product/BulkUpload");
const BulkUpdate = () => import("../views/Product/BulkUpdate");
const Brands = () => import("../views/Product/Brands/Brands");
const Addons = () => import("../views/Product/Addons/Addons");
const Attributes = () => import("../views/Product/Attributes/Attributes");
const CustomFields = () => import("../views/CustomFields/CustomFields");
const ManageStock = () => import("../views/Product/ManageStock");

const Sellers = () => import("../views/Seller/Sellers");
const RegisteredSellers = () => import("../views/Seller/RegisteredSellers");
const EditSeller = () => import("../views/Seller/EditSeller");
const ViewSeller = () => import("../views/Seller/ViewSeller");
const SellerWalletTransactions = () => import("../views/Seller/WalletTransactions/SellerWalletTransactions");

//Home Slider Images
const HomeBuilder = () => import("../views/HomeBuilder/HomeBuilder");
const HomeBuilderEditor = () => import("../views/HomeBuilder/HomeBuilderEditor");
const PageBuilder = () => import("../views/PageBuilder/PageBuilder");
const PageBuilderEditor = () => import("../views/PageBuilder/PageBuilderEditor");

//Promo Code
const PromoCode = () => import("../views/PromoCode/PromoCode");
const Rewards = () => import("../views/Rewards/Rewards");
const ReelsAdmin = () => import("../views/Reels/ReelsAdmin");
const SellerReels = () => import("../views/Reels/SellerReels");
const VideoSettings = () => import("../views/Setting/VideoSettings");

//Setting - TIme Slots
const TimeSlots = () => import("../views/Setting/TimeSlots/TimeSlots");
//Setting - Store Settings
const StoreSettings = () => import("../views/Setting/StoreSettings");
const SettingsHub = () => import("../views/Setting/SettingsHub");
const InvoiceSettings = () => import("../views/Setting/InvoiceSettings.vue");
const SystemLogs = () => import("../views/Setting/SystemLogs");
const SetupChecklist = () => import("../views/Setting/SetupChecklist.vue");
const SystemStatus = () => import("../views/Setting/SystemStatus.vue");
const MaintenanceMode = () => import("../views/Setting/MaintenanceMode.vue");
const CronJobs = () => import("../views/Setting/CronJobs.vue");
const DatabaseBackup = () => import("../views/Setting/DatabaseBackup.vue");
const NotificationSettings = () => import("../views/Setting/NotificationSettings.vue");
const AbandonedCarts = () => import("../views/Carts/AbandonedCarts.vue");
const StockAlerts = () => import("../views/Customers/StockAlerts.vue");
//Setting - Theme Settings
const ThemeSettings = () => import("../views/Setting/ThemeSettings");
//Setting - Payment Methods
const PaymentMethods = () => import("../views/Setting/PaymentMethods");
const UberDirectSettings = () => import("../views/Setting/UberDirectSettings");

//Setting - Additional Charges
const AdditionalCharges = () => import("../views/Setting/AdditionalCharges");

//Setting - Contact Us
const ContactUs = () => import("../views/Setting/ContactUs");

//Setting - Contact Us
const AboutUs = () => import("../views/Setting/AboutUs");

//Setting - Privacy Policy
const PrivacyPolicy = () => import("../views/Setting/PrivacyPolicy");
//Setting - Delivery Boy
const PrivacyPolicyDeliveryBoy = () => import("../views/Setting/PrivacyPolicyDeliveryBoy");

//Setting - Seller
const PrivacyPolicySeller = () => import("../views/Setting/PrivacyPolicySeller");

const FirebaseSettings = () => import("../views/Setting/FirebaseSettings");
const NotificationTemplates = () => import("../views/Setting/NotificationTemplates/NotificationTemplates");
const SmsSettings = () => import("../views/Setting/SmsSettings");
const Chat = () => import("../views/Chat/Chat");
const ChatSettings = () => import("../views/Setting/ChatSettings");
const AiSettings = () => import("../views/Setting/AiSettings");
const Plugins = () => import("../views/Plugins/Plugins");
const PluginSettings = () => import("../views/Plugins/PluginSettings");
const SellerShiprocket = () => import("../views/Seller/SellerShiprocket");
const ExternalStorage = () => import("../views/Setting/ExternalStorage");
const DeeplinkSettings = () => import("../views/Setting/DeeplinkSettings");
const RealtimeSettings = () => import("../views/Setting/RealtimeSettings");
const ModuleDeliverySettings = () => import("../views/Setting/ModuleDeliverySettings");
const SmsTemplates = () => import("../views/Setting/SmsTemplates/SmsTemplates");
const SeoSettings = () => import("../views/Setting/SeoSettings/SeoSettings");

//Notifications - Send Notifications
const Notifications = () => import("../views/Notifications/Notifications");
const Emails = () => import("../views/Emails/Emails");
const EmailTemplates = () => import("../views/Emails/EmailTemplates");
// Featured Section to show products
const Modules = () => import("../views/Modules/Modules");
// New Offers for Customers
const PopupOffer = () => import("../views/Offers/PopupOffer");

// DeliveryBoys
const DeliveryBoys = () => import("../views/DeliveryBoys/DeliveryBoys");
const EditDeliveryBoy = () => import("../views/DeliveryBoys/EditDeliveryBoy");
const ViewDeliveryBoy = () => import("../views/DeliveryBoys/ViewDeliveryBoy");
const RegisteredDeliveryBoys = () => import("../views/DeliveryBoys/RegisteredDeliveryBoys");

// Fund Transfers
const FundTransfers = () => import("../views/DeliveryBoys/FundTransfers/FundTransfers");

// Cash Collection
const CashCollection = () => import("../views/DeliveryBoys/CashCollection/CashCollection");

// Front End Header
const GeneralWebSettings = () => import("../views/WebSetings/GeneralWebSettings");
// Blogs
const BlogCategories = () => import("../views/Blogs/BlogCategories");
const Blogs = () => import("../views/Blogs/Blogs");

// Subscriptions
const Subscriptions = () => import("../views/Subscriptions/Subscriptions");
const SubscriptionsFaqs = () => import("../views/Subscriptions/SubscriptionsFaqs");

// Social Media
const SocialMedia = () => import("../views/WebSetings/SocialMedia/SocialMedia");

//Customers
const Customers = () => import("../views/Customers/Customers");
const ViewCustomer = () => import("../views/Customers/ViewCustomer");

//Customers Wallet Transactions
const WalletTransactions = () => import("../views/Customers/WalletTransactions/WalletTransactions");
// Transactions
const Transactions = () => import("../views/Customers/Transactions");
// Wishlists
const Wishlists = () => import("../views/Customers/Wishlists");
// Product Requests
const ProductRequests = () => import("../views/Customers/ProductRequests");

// Withdrawal Requests
const WithdrawalRequests = () => import("../views/WithdrawalRequests/WithdrawalRequests");

// Return Requests
const ReturnRequests = () => import("../views/ReturnRequests/ReturnRequests");

// Sales Reports
const SalesReports = () => import("../views/Reports/SalesReports");
const PosReports = () => import("../views/Reports/PosReports");

// Product Sales Reports
const ProductSalesReports = () => import("../views/Reports/ProductSalesReports");

// Commission Reports
const CommissionReports = () => import("../views/Reports/CommissionReports");
const ScheduledReports = () => import("../views/Reports/ScheduledReports");
const ReportPage = () => import("../views/Reports/ReportPage");
// Reports overview: every report as a card in topic groups (admin and seller)
const ReportsOverview = () => import("../views/Reports/ReportsOverview");

// System Users
const SystemUsers = () => import("../views/SystemUsers/SystemUsers");
const Role = () => import("../views/Role/Role");


// Errors
const PageNotFound = () => import("../views/errors/404");
const Unauthorized = () => import("../views/errors/403");
const ServerError = () => import("../views/errors/500");

//PurchaseCode for System Registration
const PurchaseCode = () => import("../views/Setting/PurchaseCode");
const SystemUpdater = () => import("../views/Setting/SystemUpdater");

// Location
const City = () => import("../views/City/City");
const EditCity = () => import("../views/City/EditCity");

//Faqs
const Faqs = () => import("../views/Faqs/Faqs");
// ProductInfo for  Sold Out Products
const ProductInfo = () => import("../views/Dashboard/ProductInfo");

// Languages
const Languages = () => import("../views/Languages/Languages")

// Countries
const Countries = () => import("../views/Countries/Countries")

/***********************************************************/
/*Seller*/
const SellerRegister = () => import("../views/Sellers/SellerRegister");
const SellerDetails = () => import("../views/Sellers/SellerDetails");
const SellerLogin = () => import("../views/Sellers/SellerLogin");

const SellerDashboard = () => import("../views/Sellers/Dashboard");
const SellerOrders = () => import("../views/Orders/Orders.vue"); // shared order list (seller panel mode)
const SellerViewOrder = () => import("../views/Orders/ViewOrder");

const SellerReturnRequests = () => import("../views/ReturnRequests/ReturnRequests");

const SellerProducts = () => import("../views/Product/Products");
const SellerEditProduct = () => import("../views/Product/EditProduct");
const SellerViewProduct = () => import("../views/Product/ViewProduct");
const SellerProductRatings = () => import("../views/Product/ProductRatings");
const SellerCloneProduct = () => import("../views/Product/EditProduct");
const SellerManageStock = () => import("../views/Product/ManageStock");
const SellerMedia = () => import("../views/Product/Media");
const SellerSettings = () => import('../views/Settings');
const SellerProfile = () => import("../views/Seller/EditSeller");
const SellerPointOfSale = () => import("../views/Sellers/PointOfSale");
const SellerPosRegisters = () => import("../views/Sellers/PosRegisters");
const SellerPosUsersReport = () => import("../views/Sellers/PosUsersReport");
const SellerPosReturnsReport = () => import("../views/Sellers/PosReturnsReport");
const SellerUsers = () => import("../views/SystemUsers/SystemUsers"); // shared with admin System Users (PanelContext)
const SellerActivityLogs = () => import("../views/Sellers/ActivityLogs");
const SellerRoles = () => import("../views/Role/Role"); // shared with admin Roles (PanelContext)

/***********************************************************/
/*Delivery Boy*/
const DeliveryBoyRegister = () => import("../views/DeliveryBoy/DeliveryBoyRegister");
const DeliveryBoyDetails = () => import("../views/DeliveryBoy/DeliveryBoyDetails");
const DeliveryBoyLogin = () => import("../views/DeliveryBoy/DeliveryBoyLogin");

const DeliveryBoyDashboard = () => import("../views/DeliveryBoy/Dashboard");

const DeliveryBoyOrders = () => import("../views/Orders/Orders.vue"); // shared order list (delivery boy panel mode)
const DeliveryBoyRequestedOrders = () => import("../views/DeliveryBoy/RequestedOrders");
const DeliveryBoyOrder = () => import("../views/Orders/ViewOrder");
const DeliveryBoyReturnRequests = () => import("../views/ReturnRequests/ReturnRequests");

const DeliverySettings = () => import('../views/Settings');
const DeliveryProfile = () => import("../views/DeliveryBoys/EditDeliveryBoy");

const DeliveryBoyViewProduct = () => import("../views/Product/ViewProduct");
const DeliveryBoySalary = () => import("../views/DeliveryBoys/Salary/DeliveryBoySalary");


let router = createRouter({
    history: createWebHistory(),
    // Back / forward restore the earlier scroll position (e.g. the settings card you opened); new pages start at the top.
    scrollBehavior: (to, from, savedPosition) => savedPosition || { top: 0 },
    routes: configRoutes(),
});

var roleSuperAdmin = "Super Admin";
var roleSeller = "Seller";
var roleDeliveryBoy = "Delivery Boy";
var roleName = "Super Admin";
var appName = window.appName;

// Browser-tab titles come from the language system. Most route titles map to the snake_case key of their English text;
// these use a different key (an existing one, or one whose snake_case key already holds other text).
var routeTitleKeys = {
    'Additional Charges': 'additional_charges',
    'Delivery boy cash': 'route_title_delivery_boy_cash',
    'Delivery Boy Requests': 'dlivery_boy_requests',
    'Forgot Password': 'route_title_forgot_password',
    'Invoice & Receipt Settings': 'invoice_settings',
    'Logs': 'system_logs',
    'Sms Templates': 'route_title_sms_templates',
    'Subscriptions Faqs': 'route_title_subscriptions_faqs',
};
function routeTitle(title) {
    var key = routeTitleKeys[title] || String(title).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    return typeof window.__ === 'function' ? window.__(key, title) : title;
}

router.beforeEach((to, from, next) => {
    //if (to.matched.some(record => record.meta.requiresAuth) ) {
    if (isInstalled) {
        if (to.name == 'install') {
            next('/404');
            return;
        }
        var title = routeTitle(to.meta && to.meta.title ? to.meta.title : 'Dashboard');
        window.document.title = title + ' - ' + appName;

        Auth.validate(to.path);
        var nonloginRoute = ['install', 'login', 'seller_register', 'delivery_boy_register', 'forgot_password', 'reset_password', 'seller_login', 'delivery_boy_login'];
        if (!nonloginRoute.includes(to.name)) {
            if (Auth.check()) {
                roleName = Auth.user.role.name;
                // Seller user (a login a seller made for its people): the seller panel only, and only the pages its Seller
                // role allows (meta.permission: one name or a list, any one). Owner-only pages (meta.ownerOnly) never.
                // The seller's status checks below are for the owner's own registration, not for its users.
                if (isSellerUser(Auth.user)) {
                    const landing = sellerLandingPath(Auth.user);
                    if (!landing) {
                        Auth.logout(); // the role allows no page at all
                        return;
                    }
                    if (!/^\/seller(\/|$)/.test(to.path) || to.name === 'seller_details') {
                        next(landing);
                        return;
                    }
                    const denied = to.matched.some(r => r.meta && (r.meta.ownerOnly || (r.meta.permission && !sellerUserCan(r.meta.permission, Auth.user))));
                    if (denied) {
                        next(landing);
                        return;
                    }
                    next();
                    return;
                }
                // Rejected request that may be corrected ("resubmission mode"): only the person's own registration
                // form. The server allows nothing else either (EnsurePanelAccess).
                if (Auth.user.role_id === 3 && Auth.user.seller_status === 2) {
                    if (to.name == "seller_details") {
                        next();
                        return;
                    }
                    next('/seller/details');
                    return;
                }
                if (Auth.user.role_id === 4 && Auth.user.delivery_boy_status === 2) {
                    if (to.name == "delivery_boy_details") {
                        next();
                        return;
                    }
                    next('/delivery_boy/details');
                    return;
                }
                //Seller
                if (Auth.user.role_id === 3 && Auth.user.seller_status === 0) {
                    if (to.name == "seller_details") {
                        next();
                        return;
                    }
                    next('/seller/details');
                    return;
                } else if (Auth.user.role_id === 3 && Auth.user.seller_status === 1 && to.name == "Dashboard") {

                    if (to.name == "seller_dashboard") {
                        next();
                        return;
                    }
                    next('/seller/dashboard');
                    return;
                } else if (Auth.user.role_id === 4 && Auth.user.delivery_boy_status === 0) {
                    //Delivery boy
                    if (to.name == "delivery_boy_details") {
                        next();
                        return;
                    }
                    next('/delivery_boy/details');
                    return;
                } else if (Auth.user.role_id === 4 && Auth.user.delivery_boy_status === 1 && to.name == "Dashboard") {
                    //Delivery boy
                    if (to.name == "deliveryBoy_dashboard") {
                        next();
                        return;
                    }
                    next('/delivery_boy/dashboard');
                    return;
                } else {

                    // Some pages (e.g. Addons) only make sense for a specific module - the
                    // sidebar already hides their link, but a direct URL hit or switching the
                    // module while already on the page (full reload) needs this too. Redirect
                    // target mirrors the role-wise check right below (each role has its own
                    // dashboard route name).
                    if (to.meta.moduleOnly) {
                        const activeModuleId = Number(localStorage.getItem('active_module_id')) || 1;
                        if (!to.meta.moduleOnly.includes(activeModuleId)) {
                            if (roleName == roleSeller) {
                                next('/seller');
                            } else if (roleName == roleDeliveryBoy) {
                                next('/delivery_boy');
                            } else {
                                next('/dashboard');
                            }
                            return;
                        }
                    }

                    // Store-wide pages (staff, roles, logs, credentials): not for a zone Super Admin.
                    if (to.meta.mainSuperAdmin && window.ZoneAdmin) {
                        next('/dashboard');
                        return;
                    }

                    //Check Role Wise Access
                    if (to.meta.role && !to.meta.role.includes(roleName)) {
                        if (roleName == roleSeller) {
                            next('/seller');
                            return;
                        } else if (roleName == roleDeliveryBoy) {
                            next('/delivery_boy');
                            return;
                        } else {
                            next('/dashboard');
                            return;
                        }
                    }

                    next();
                    return;
                }

            } else {
                // remember the requested page (with its query) so login can return here
                rememberIntended(to.fullPath);
                next(loginPathFor(to.fullPath));
            }
        } else {
            next();
        }

    } else {
        next();
    }

});
// Recently viewed records (orders, products, sellers, customers) for the command palette.
router.afterEach(to => { try { trackRecent(to); } catch (e) { /* never block navigation */ } });

export default router;

function configRoutes() {
    var roleSuperAdmin = "Super Admin";
    var roleAdmin = "Admin";
    var roleSeller = "Seller";
    var roleDeliveryBoy = "Delivery Boy";
    var roleName = "Super Admin";

    var adminSuperadminRoles = [roleSuperAdmin, roleAdmin];
    var sellerRoles = [roleSeller];
    var deliveryBoyRoles = [roleDeliveryBoy];

    // Admin routes carry no role list of their own (this was never filled in time when it was fetched).
    let adminRoles;
    return [
        {
            path: "/install",
            name: "install",
            component: Install,
            meta: {
                title: 'Install'
            },
        },
        {
            path: "/",
            redirect: "/dashboard",
            name: "Home",
            component: TheContainer,
            meta: {
                requiresAuth: true,
                role: adminRoles,
                title: 'Admin Dashboard'
            },
            children: [
                { path: "/unauthorized", component: Unauthorized, meta: { title: 'Unauthorized' } },
                {
                    path: "dashboard",
                    name: "Dashboard",
                    component: Dashboard,
                    meta: {
                        requiresAuth: true,
                        role: adminRoles,
                        title: 'Admin Dashboard'
                    },
                },
                {
                    path: "system_status",
                    name: "SystemStatus",
                    component: SystemStatus,
                    meta: {
                        requiresAuth: true,
                        role: adminRoles,
                        title: 'System Status'
                    },
                },
                {
                    path: "maintenance_mode",
                    name: "MaintenanceMode",
                    component: MaintenanceMode,
                    meta: { requiresAuth: true, role: adminRoles, permission: 'manage_store_settings', title: 'Maintenance Mode' },
                },
                {
                    path: "stock_alerts",
                    name: "StockAlerts",
                    component: StockAlerts,
                    meta: {
                        permission: 'manage_stock_alerts',
                        role: adminRoles,
                        title: 'Stock Alerts'
                    },
                },
                {
                    path: "abandoned_carts",
                    name: "AdminAbandonedCarts",
                    component: AbandonedCarts,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Abandoned Carts'
                    },
                },
                {
                    path: "setup_checklist",
                    name: "SetupChecklist",
                    component: SetupChecklist,
                    meta: {
                        requiresAuth: true,
                        role: adminRoles,
                        title: 'Setup Checklist'
                    },
                },
                {
                    path: "modules",
                    name: "Modules",
                    component: Modules,
                    meta: {
                        requiresAuth: true,
                        role: adminRoles,
                        title: 'Modules'
                    },
                },
                {
                    path: "order_groups",
                    name: "OrderGroups",
                    component: OrderGroups,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Order Groups'
                    },
                },
                {
                    path: "orders",
                    name: "Orders",
                    component: Orders,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Orders'
                    },
                },
                {
                    path: "self_pickup_orders",
                    name: "SelfPickupOrders",
                    component: SelfPickupOrders,
                    meta: {
                        permission: 'self_pickup_order_list',
                        role: adminRoles,
                        title: 'Self Pickup Orders'
                    },
                },
                {
                    path: "self_pickup_orders/view/:id",
                    name: "ViewSelfPickupOrder",
                    component: ViewSelfPickupOrder,
                    meta: {
                        permission: 'self_pickup_order_list',
                        role: adminRoles,
                        title: 'Self Pickup Order View'
                    },
                },
                {
                    path: "orders/view/:id",
                    name: "ViewOrder",
                    component: ViewOrder,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Order View'

                    },
                },
                {
                    // The old printable invoice page was removed (the order page prints the invoice PDF): old links open the order.
                    path: "orders/invoice/:id",
                    redirect: to => ({ name: 'ViewOrder', params: { id: to.params.id } }),
                },

                {
                    path: "notification_panel",
                    name: "NotificationPanel",
                    component: NotificationPanel,
                    meta: {
                        // Own notifications: every panel login (the server allows panel_notification for all).
                        role: adminRoles,
                        title: 'Notification'
                    },
                },
                {
                    path: "manage_categories/:create",
                    name: "manage_categories_create",
                    component: ManageCategories,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Categories'

                    },
                },
                {
                    path: "manage_categories",
                    name: "manage_categories",
                    component: ManageCategories,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Categories'

                    },
                },
                {
                    path: "categories_order",
                    redirect: "/manage_categories"
                },
                {
                    path: "manage_products",
                    name: "ManageProducts",
                    component: Products,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Manage Products'

                    },
                },
                {
                    path: "approve_requests",
                    name: "ApproveRequests",
                    component: ApproveRequests,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Approve Requests'

                    },
                },
                {
                    path: "manage_products/create",
                    name: "Add Product",
                    component: EditProduct,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Add Product'

                    },
                },
                {
                    path: "manage_products/edit/:id",
                    name: "EditProduct",
                    component: EditProduct,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Edit Product'

                    },
                },
                {
                    path: "manage_products/view/:id",
                    name: "ViewProduct",
                    component: ViewProduct,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Product View'

                    },
                },
                {
                    path: "product_ratings/view/:id",
                    name: "ProductRatings",
                    component: ProductRatings,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Product View'

                    },
                },
                {
                    path: "manage_products/clone/:id/:clone",
                    name: "CloneProduct",
                    component: CloneProduct,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Clone Product'

                    },
                },
                {
                    path: "bulk_upload",
                    name: "BulkUpload",
                    component: BulkUpload,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Bulk Upload'
                    },
                },
                {
                    path: "bulk_update",
                    name: "BulkUpdate",
                    component: BulkUpdate,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Bulk Update'
                    },
                },
                {
                    path: "settings/tax",
                    name: "Tax Settings",
                    component: TaxSettings,
                    meta: {
                        permission: 'taxes',
                        role: adminRoles,
                        title: 'Tax Settings'
                    },
                },
                {
                    path: "taxes",
                    name: "Taxes",
                    component: Taxes,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Taxes'

                    },
                },
                {
                    path: "brands",
                    name: "Brands",
                    component: Brands,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Brands'

                    },
                },
                {
                    path: "addons",
                    name: "Addons",
                    component: Addons,
                    meta: {
                        permission: 'addons',
                        role: adminRoles,
                        title: 'Addons',
                        moduleOnly: [4]

                    },
                },
                {
                    path: "attributes",
                    name: "Attributes",
                    component: Attributes,
                    meta: {
                        permission: 'attributes',
                        role: adminRoles,
                        title: 'Attributes'
                    },
                },
                {
                    path: "custom_fields/:module?",
                    name: "CustomFields",
                    component: CustomFields,
                    meta: {
                        permission: 'custom_field_list',
                        role: adminRoles,
                        title: 'Custom Fields'
                    },
                },
                {
                    path: "manage_stock",
                    name: "Stock Management",
                    component: ManageStock,
                    meta: {
                        permission: 'stock_management', // same as the sidebar entry
                        role: adminRoles,
                        title: 'Stock Management'

                    },
                },
                {
                    path: "registered_sellers",
                    name: "RegisteredSellers",
                    component: RegisteredSellers,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Seller Requests'
                    },
                },
                {
                    path: "sellers",
                    name: "Sellers",
                    component: Sellers,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Sellers'

                    },
                },
                {
                    path: "sellers/create",
                    name: "CreateSellers",
                    component: EditSeller,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Add Seller'

                    },
                },
                {
                    path: "sellers/view/:id",
                    name: "ViewSeller",
                    component: ViewSeller,
                    meta: {
                        permission: 'seller_list',
                        role: adminRoles,
                        title: 'Seller Details'
                    },
                },
                {
                    path: "sellers/invoice_settings/:id",
                    name: "SellerInvoiceSettings",
                    component: InvoiceSettings,
                    meta: {
                        permission: 'seller_list',
                        role: adminRoles,
                        title: 'Seller Invoice Settings',
                        invoiceScope: 'seller_admin'
                    },
                },
                {
                    path: "sellers/edit/:id",
                    name: "EditSeller",
                    component: EditSeller,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Edit Seller'

                    },
                },
                {
                    path: "seller_wallet_transactions",
                    name: "Seller Wallet Transactions",
                    component: SellerWalletTransactions,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Seller Wallet Transactions'

                    },
                },
                {
                    path: "promo_code/:create",
                    name: "promo_code_create",
                    component: PromoCode,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Promo Code Create'
                    },
                },
                {
                    path: "reels",
                    name: "ReelsAdmin",
                    component: ReelsAdmin,
                    meta: { permission: 'manage_reels', role: adminRoles, title: 'Scroll & Shop' },
                },
                {
                    path: "video-settings",
                    name: "VideoSettings",
                    component: VideoSettings,
                    meta: { permission: 'manage_reels', role: adminRoles, title: 'Videos and Scroll & Shop' },
                },
                {
                    // Old single page (and its ?tab= links): open the matching menu page.
                    path: "rewards",
                    redirect: to => ({ path: { cards: '/rewards/scratch_cards', activity: '/rewards/activity' }[to.query.tab] || '/rewards/spin_wheel', query: {} }),
                },
                {
                    path: "rewards/spin_wheel",
                    name: "RewardsSpinWheel",
                    component: Rewards,
                    meta: { permission: 'manage_rewards', role: adminRoles, title: 'Spin the wheel', rewardTab: 'spin' },
                },
                {
                    path: "rewards/spin_wheel/create",
                    name: "RewardsSpinWheelCreate",
                    component: Rewards,
                    meta: { permission: 'manage_rewards', role: adminRoles, title: 'New spin the wheel campaign', rewardTab: 'spin', spinEdit: true },
                },
                {
                    path: "rewards/spin_wheel/:id(\\d+)/edit",
                    name: "RewardsSpinWheelEdit",
                    component: Rewards,
                    meta: { permission: 'manage_rewards', role: adminRoles, title: 'Edit spin the wheel campaign', rewardTab: 'spin', spinEdit: true },
                },
                {
                    path: "rewards/scratch_cards",
                    name: "RewardsScratchCards",
                    component: Rewards,
                    meta: { permission: 'manage_rewards', role: adminRoles, title: 'Scratch cards', rewardTab: 'cards' },
                },
                {
                    path: "rewards/activity",
                    name: "RewardsActivity",
                    component: Rewards,
                    meta: { permission: 'manage_rewards', role: adminRoles, title: 'Rewards activity', rewardTab: 'activity' },
                },
                {
                    path: "promo_code",
                    name: "promo_code",
                    component: PromoCode,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Promo Code'
                    },
                },
                {
                    path: "delivery_settings",
                    name: "Delivery Settings",
                    component: TimeSlots,
                    meta: {
                        permission: 'delivery_settings',
                        role: adminRoles,
                        title: 'Delivery Settings'

                    },
                },
                {
                    path: "system_settings",
                    name: "System Settings",
                    component: SettingsHub,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Settings'

                    },
                },
                {
                    // Date-wise application logs - logged-in Super Admin only (the API checks it too)
                    path: "logs",
                    name: "System Logs",
                    component: SystemLogs,
                    meta: {
                        mainSuperAdmin: true,
                        role: [roleSuperAdmin],
                        title: 'Logs'
                    },
                },
                { path: "cron_jobs", name: "CronJobs", component: CronJobs, meta: { mainSuperAdmin: true, role: [roleSuperAdmin], title: 'Cron Jobs' } },
                { path: "database_backup", name: "DatabaseBackup", component: DatabaseBackup, meta: { mainSuperAdmin: true, role: [roleSuperAdmin], title: 'Database Backup' } },
                {
                    path: "invoice_settings",
                    name: "InvoiceSettings",
                    component: InvoiceSettings,
                    meta: {
                        permission: 'manage_store_settings',
                        role: adminRoles,
                        title: 'Invoice & Receipt Settings',
                        invoiceScope: 'admin'
                    },
                },
                {
                    path: "store_settings",
                    name: "Store Settings",
                    component: StoreSettings,
                    meta: {
                        permission: 'manage_store_settings',
                        role: adminRoles,
                        title: 'Store Settings'

                    },
                },
                {
                    path: "theme-settings",
                    name: "Theme Settings",
                    component: ThemeSettings,
                    meta: {
                        permission: 'theme_settings',
                        role: adminRoles,
                        title: 'Theme Settings'

                    },
                },
                {
                    path: "uber_direct",
                    name: "Uber Direct",
                    component: UberDirectSettings,
                    meta: { permission: 'manage_store_settings', role: adminRoles, title: 'Uber Direct' },
                },
                {
                    path: "payment_methods",
                    name: "Payment Methods",
                    component: PaymentMethods,
                    meta: {
                        permission: 'manage_payment_methods',
                        role: adminRoles,
                        title: 'Payment Methods'

                    },
                },
                {
                    path: "additional_charges",
                    name: "Additional Charges",
                    component: AdditionalCharges,
                    meta: {
                        permission: 'additional_charges_list',
                        role: adminRoles,
                        title: 'Additional Charges'

                    },
                },
                {
                    path: "contact_us",
                    name: "Contact Us",
                    component: ContactUs,
                    meta: {
                        permission: 'manage_contact_us',
                        role: adminRoles,
                        title: 'Contact Us'

                    },
                },
                {
                    path: "about_us",
                    name: "About Us",
                    component: AboutUs,
                    meta: {
                        permission: 'manage_about_us',
                        role: adminRoles,
                        title: 'About Us'

                    },
                },
                {
                    path: "privacy_policy",
                    name: "Privacy Policy",
                    component: PrivacyPolicy,
                    meta: {
                        permission: 'manage_privacy_policy',
                        role: adminRoles,
                        title: 'Privacy Policy'

                    },
                },
                {
                    path: "privacy_policy_delivery_boy",
                    name: "Privacy Policy Delivery Boy",
                    component: PrivacyPolicyDeliveryBoy,
                    meta: {
                        permission: 'manage_privacy_policy_delivery_boy',
                        role: adminRoles,
                        title: 'Privacy Policy Delivery Boy'

                    },
                },
                {
                    path: "privacy_policy_seller",
                    name: "Privacy Policy Seller",
                    component: PrivacyPolicySeller,
                    meta: {
                        permission: 'manage_privacy_policy_seller_app',
                        role: adminRoles,
                        title: 'Privacy Policy Seller'
                    },
                },
                {
                    path: "firebase-settings",
                    name: "FirebaseSettings",
                    component: FirebaseSettings,
                    meta: {
                        mainSuperAdmin: true,
                        permission: 'manage_Notification_settings',
                        role: adminRoles,
                        title: 'Firebase Settings'
                    },
                },
                {
                    path: "notification-templates",
                    name: "NotificationTemplates",
                    component: NotificationTemplates,
                    meta: {
                        permission: 'manage_Notification_settings',
                        role: adminRoles,
                        title: 'Notification Templates'
                    },
                },
                {
                    path: "external-storage",
                    name: "ExternalStorage",
                    component: ExternalStorage,
                    meta: {
                        permission: 'manage_store_settings',
                        role: adminRoles,
                        title: 'External Storage'
                    },
                },
                {
                    path: "chat",
                    name: "Chat",
                    component: Chat,
                    meta: { permission: 'chat_list', role: adminRoles, title: 'Chat', chatApi: '/chat', chatSide: 'admin' },
                },
                {
                    path: "chat-settings",
                    name: "ChatSettings",
                    component: ChatSettings,
                    meta: { permission: 'chat_settings', role: adminRoles, title: 'Chat Settings' },
                },
                {
                    path: "plugins",
                    name: "Plugins",
                    component: Plugins,
                    meta: { permission: 'manage_plugins', role: adminRoles, title: 'Add-ons' },
                },
                {
                    path: "plugins/:slug",
                    name: "PluginSettings",
                    component: PluginSettings,
                    // Shiprocket is set up in Store Settings > Seller Setting (mode and the admin's login together)
                    beforeEnter: (to) => (to.params.slug === 'shiprocket' ? { path: '/store_settings', query: { section: 'seller_setting' } } : true),
                    meta: { permission: 'manage_plugins', role: adminRoles, title: 'Add-on Settings' },
                },
                {
                    path: "ai-settings",
                    name: "AiSettings",
                    component: AiSettings,
                    meta: { permission: 'ai_settings', role: adminRoles, title: 'AI Settings' },
                },
                {
                    path: "sms-settings",
                    name: "SmsSettings",
                    component: SmsSettings,
                    meta: {
                        mainSuperAdmin: true,
                        permission: 'sms_settings',
                        role: [roleSuperAdmin], // the API allows the Super Admin only
                        title: 'SMS Settings'
                    },
                },
                {
                    path: "deeplink-settings",
                    name: "DeeplinkSettings",
                    component: DeeplinkSettings,
                    meta: {
                        permission: 'deeplink_settings',
                        role: adminRoles,
                        title: 'Deeplink Settings'
                    },
                },
                {
                    path: "realtime-settings",
                    name: "RealtimeSettings",
                    component: RealtimeSettings,
                    meta: {
                        permission: 'realtime_settings',
                        role: adminRoles,
                        title: 'Realtime Settings'
                    },
                },
                {
                    path: "auto-assign-settings",
                    name: "ModuleDeliverySettings",
                    component: ModuleDeliverySettings,
                    meta: {
                        permission: 'seller_delivery_boys',
                        role: adminRoles,
                        title: 'Delivery Boy Assignment'
                    },
                },
                {
                    path: "sms-templates",
                    name: "SmsTemplates",
                    component: SmsTemplates,
                    meta: {
                        permission: 'sms_templates_list',
                        role: adminRoles,
                        title: 'Sms Templates'
                    },
                },

                {
                    path: "seo-settings",
                    name: "SeoSettings",
                    component: SeoSettings,
                    meta: {
                        permission: 'seo_settings_list',
                        role: adminRoles,
                        title: 'SEO Settings'
                    },
                },

                {
                    path: "notifications/:create",
                    name: "SendNotifications_create",
                    component: Notifications,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Send Notification'

                    },
                },
                {
                    path: "notifications",
                    name: "SendNotifications",
                    component: Notifications,
                    meta: {
                        permission: 'notification_list',
                        role: adminRoles,
                        title: 'Manage Notifications'

                    },
                },
                {
                    path: "email_templates",
                    name: "EmailTemplates",
                    component: EmailTemplates,
                    meta: {
                        permission: 'email_templates',
                        role: adminRoles,
                        title: 'Manage Email Templates'

                    },
                },
                {
                    path: "emails/:create",
                    name: "SendEmails_create",
                    component: Emails,
                    meta: {
                        permission: 'manage_emails',
                        role: adminRoles,
                        title: 'Send Email'

                    },
                },
                {
                    path: "emails",
                    name: "SendEmails",
                    component: Emails,
                    meta: {
                        permission: 'manage_emails',
                        role: adminRoles,
                        title: 'Manage Emails'

                    },
                },
                {
                    path: "notification_settings",
                    name: "NotificationSettings",
                    component: NotificationSettings,
                    meta: { permission: 'manage_Notification_settings', role: adminRoles, title: 'Notification Settings' },
                },

                {
                    path: "home_builder",
                    name: "HomeBuilder",
                    component: HomeBuilder,
                    meta: { permission: 'home_builder_list', role: adminRoles, title: 'Home Builder' },
                },
                {
                    path: "home_builder/create",
                    name: "HomeBuilderCreate",
                    component: HomeBuilder,
                    meta: { permission: 'home_builder_create', role: adminRoles, title: 'Home Builder' },
                },
                {
                    path: "home_builder/edit/:id",
                    name: "HomeBuilderEdit",
                    component: HomeBuilderEditor,
                    meta: { permission: 'home_builder_update', role: adminRoles, title: 'Edit Home Page' },
                },
                {
                    path: "page_builder",
                    name: "PageBuilder",
                    component: PageBuilder,
                    meta: { permission: 'page_builder_list', role: adminRoles, title: 'Page Builder' },
                },
                {
                    path: "page_builder/edit/:id",
                    name: "PageBuilderEdit",
                    component: PageBuilderEditor,
                    meta: { permission: 'page_builder_update', role: adminRoles, title: 'Edit Page' },
                },
                {
                    path: "popup",
                    name: "PopupOffer",
                    component: PopupOffer,
                    meta: {
                        permission: 'popup_offer',
                        role: adminRoles,
                        title: 'Popup Offer'
                    },
                },
                {
                    path: "delivery_boys/create",
                    name: "CreateDeliveryBoy",
                    component: EditDeliveryBoy,
                    meta: {
                        permission: 'delivery_boy_create',
                        role: adminRoles,
                        title: 'Create Delivery Boy'

                    },
                },
                {
                    path: "delivery_boys/edit/:id",
                    name: "EditDeliveryBoy",
                    component: EditDeliveryBoy,
                    props: true,
                    meta: {
                        permission: 'delivery_boy_update',
                        role: adminRoles,
                        title: 'Edit Delivery Boy'

                    },
                },
                {
                    path: "registered_delivery_boys",
                    name: "RegisteredDeliveryBoys",
                    component: RegisteredDeliveryBoys,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Delivery Boys'

                    },
                },
                {
                    path: "delivery_boys/view/:id",
                    name: "ViewDeliveryBoy",
                    component: ViewDeliveryBoy,
                    meta: {
                        permission: 'delivery_boy_list',
                        role: adminRoles,
                        title: 'Delivery Boy Details'
                    },
                },
                {
                    path: "delivery_boys",
                    name: "DeliveryBoys",
                    component: DeliveryBoys,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Delivery Boys'

                    },
                },
                {
                    path: "fund_transfers",
                    name: "Fund Transfers",
                    component: FundTransfers,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Fund Transfers'

                    },
                },
                {
                    path: "Salary",
                    name: "Delivery Boy Salary",
                    component: DeliveryBoySalary,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Delivery Boy Salary'
                    },
                },
                {
                    path: "cash_collection",
                    name: "Delivery boy cash",
                    component: CashCollection,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Delivery boy cash'

                    },
                },
                
                {
                    path: "general_settings",
                    name: "GeneralWebSettings",
                    component: GeneralWebSettings,
                    meta: {
                        permission: 'general_settings',
                        role: adminRoles,
                        title: 'General Web Settings'

                    },
                },
                {
                    path: "blog_categories",
                    name: "Blog Categories",
                    component: BlogCategories,
                    meta: {
                        permission: 'blog_category_list',
                        role: adminRoles,
                        title: 'Blog Categories'
                    },
                },
                {
                    path: "blogs",
                    name: "Blogs",
                    component: Blogs,
                    meta: {
                        permission: 'blog_list',
                        role: adminRoles,
                        title: 'Blogs'
                    },
                },
                {
                    path: "subscriptions",
                    name: "Subscriptions",
                    component: Subscriptions,
                    meta: {
                        permission: 'subscription_list',
                        role: adminRoles,
                        title: 'Subscriptions'
                    },
                },
                {
                    path: "subscriptions_faqs",
                    name: "Subscriptions Faqs",
                    component: SubscriptionsFaqs,
                    meta: {
                        permission: 'subscription_faq_list',
                        role: adminRoles,
                        title: 'Subscriptions Faqs'
                    },
                },
                {
                    path: "social_media",
                    name: "SocialMedia",
                    component: SocialMedia,
                    meta: {
                        permission: 'manage_social_media_list',
                        role: adminRoles,
                        title: 'Social Media'

                    },
                },
                {
                    path: "users/view/:id",
                    name: "ViewCustomer",
                    component: ViewCustomer,
                    meta: {
                        permission: 'customer_list',
                        role: adminRoles,
                        title: 'Customer Details'
                    },
                },
                {
                    path: "users",
                    name: "Customers",
                    component: Customers,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Customers'

                    },
                },
                {
                    path: "wishlists",
                    name: "Wishlists",
                    component: Wishlists,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Wishlists'

                    },
                },
                {
                    path: "product_requests",
                    name: "Product Requests",
                    component: ProductRequests,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Product Requests'
                    },
                },
                {
                    path: "transactions",
                    name: "Transactions",
                    component: Transactions,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Transactions'

                    },
                },
                {
                    path: "wallet_transactions",
                    name: "Manage Customer Wallet",
                    component: WalletTransactions,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Manage Customer Wallet'

                    },
                },
                {
                    path: "withdrawal_requests",
                    name: "Withdrawal Requests",
                    component: WithdrawalRequests,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Withdrawal Requests'

                    },
                },
                {
                    path: "return_requests",
                    name: "Return Requests",
                    component: ReturnRequests,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Return Requests'

                    },
                },
                {
                    // Every report is in the sidebar Reports menu; /reports opens the first one
                    // (seller-wise; see ReportsApiController)
                    path: "reports",
                    redirect: "/reports/overview",
                },
                {
                    // Static path: matched before reports/:type
                    path: "reports/overview",
                    name: "ReportsOverview",
                    component: ReportsOverview,
                    meta: { role: adminRoles, title: 'Reports' },
                },
                {
                    path: "reports/:type",
                    name: "Report",
                    component: ReportPage,
                    meta: { permission: 'sales_reports', title: 'Reports' },
                },
                {
                    path: "product_sales_reports",
                    name: "Product Sales Reports",
                    component: ProductSalesReports,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Product Sales Reports'

                    },
                },
                {
                    path: "sales_reports",
                    name: "SalesReports",
                    component: SalesReports,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Sales Reports'

                    },
                },
                {
                    path: "commission_reports",
                    name: "Commission Reports",
                    component: CommissionReports,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Commission Reports'

                    },
                },
                {
                    path: "scheduled_reports",
                    name: "ScheduledReports",
                    component: ScheduledReports,
                    meta: { permission: 'sales_reports', role: adminRoles, title: 'Scheduled reports' },
                },
                {
                    path: "pos_reports",
                    name: "POS Reports",
                    component: PosReports,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'POS Reports'

                    },
                },
                {
                    path: "system_users",
                    name: "System Users",
                    component: SystemUsers,
                    meta: {
                        // Zone Super Admins too: the API keeps them to the users of their own zones.
                        permission: 'order_list',
                        role: [roleSuperAdmin], // Super Admin only, same as the sidebar and the API
                        title: 'System Users'

                    },
                },
                {
                    path: "role",
                    name: "Role",
                    component: Role,
                    meta: {
                        mainSuperAdmin: true,
                        permission: 'order_list',
                        role: [roleSuperAdmin], // Super Admin only, same as the sidebar and the API
                        title: 'Role'

                    },
                },
                {
                    path: "media",
                    name: "Media",
                    component: Media,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Media'

                    },
                },
                {

                    path: "/settings",
                    name: "Settings",
                    component: Settings,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Settings'

                    },
                },
                {
                    path: "product_order",
                    name: "Product Order",
                    component: ProductOrder,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Product Order'

                    },
                },
                {
                    path: "product_ratings",
                    name: "Product Ratings",
                    component: ProductRatings,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Product Ratings'

                    },
                },
                {
                    path: "purchase_code",
                    name: "System Registration",
                    component: PurchaseCode,
                    meta: {
                        permission: 'manage_system_registration',
                        role: adminRoles,
                        title: 'System Registration'

                    },
                },
                {
                    path: "system_updater",
                    name: "SystemUpdater",
                    component: SystemUpdater,
                    meta: {
                        permission: 'manage_system_updater',
                        role: adminRoles,
                        title: 'System Updater'

                    },
                },
                {
                    path: "cities",
                    name: "City",
                    component: City,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'City'

                    },
                },
                {
                    path: "cities/create",
                    name: "addCity",
                    component: EditCity,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'City Create'

                    },
                },
                {
                    path: "cities/edit/:id",
                    name: "EditCity",
                    component: EditCity,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'City Edit'
                    },
                },
                {
                    path: "faqs",
                    name: "FAQs",
                    component: Faqs,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'FAQs'

                    },
                },
                {
                    path: "product_info/:type",
                    name: "ProductInfo",
                    component: ProductInfo,
                    meta: {
                        permission: 'order_list',
                        role: adminRoles,
                        title: 'Product Info'

                    },
                },
                {
                    path: "languages/:create",
                    name: "languages_create",
                    component: Languages,
                    meta: {
                        permission: 'manage_dashboard',
                        role: adminRoles,
                        title: 'Languages'

                    },
                },
                {
                    path: "languages",
                    name: "languages",
                    component: Languages,
                    meta: {
                        permission: 'manage_dashboard',
                        role: adminRoles,
                        title: 'Languages'
                    },
                },
                {
                    path: "countries/:create",
                    name: "countries_create",
                    component: Countries,
                    meta: {
                        permission: 'manage_dashboard',
                        role: adminRoles,
                        title: 'Countries'

                    },
                },
                {
                    path: "countries",
                    name: "countries",
                    component: Countries,
                    meta: {
                        permission: 'manage_dashboard',
                        role: adminRoles,
                        title: 'Countries'
                    },
                },
            ],
        },
        {
            path: "/seller/login",
            name: "seller_login",
            component: SellerLogin,
            meta: {
                title: 'Seller Login'
            },
        },
        {
            path: "/seller/register",
            name: "seller_register",
            component: SellerRegister,
            meta: {
                title: 'Seller Register'
            },
        },
        {
            path: "/seller/details",
            name: "seller_details",
            component: SellerDetails,
            meta: {
                role: sellerRoles,
                title: 'Seller Details'
            }
        },
        {
            /* Here the name of the route is not usable. if you enable the name of this route then display the warning in the console.
            *[vue-router] Named Route 'Seller' has a default child route. When navigating to this named route (:to="{name: 'Seller'"),
            * the default child route will not be rendered. Remove the name from this route and use the name of the default child route for named links instead.
            * */

            path: "/seller",
            component: TheContainerSeller,
            // vue-router 4 drops an earlier route that shares a name, so this can't also be "Home" (the admin root).
            name: "SellerHome",
            children: [
                // Refused page inside the seller panel: the admin's /unauthorized would load the admin layout and sign out.
                { path: "unauthorized", component: Unauthorized, meta: { requiresAuth: true, role: sellerRoles, title: 'Unauthorized' } },
                {
                    path: "chat",
                    name: "SellerChat",
                    component: Chat,
                    meta: { permission: 'seller_chat', requiresAuth: true, role: sellerRoles, title: 'Chat', chatApi: '/seller/chat', chatSide: 'seller' },
                },
                // Store pages: the seller's own Page Builder (same views as the admin's, meta.builder = 'seller')
                {
                    path: "store_pages",
                    name: "SellerStorePages",
                    component: PageBuilder,
                    meta: { permission: 'seller_page_builder_list', requiresAuth: true, role: sellerRoles, title: 'Store pages', builder: 'seller' },
                },
                {
                    path: "store_pages/edit/:id",
                    name: "SellerStorePageEdit",
                    component: PageBuilderEditor,
                    meta: { permission: 'seller_page_builder_update', requiresAuth: true, role: sellerRoles, title: 'Edit store page', builder: 'seller' },
                },
                {
                    path: "",
                    name: "SellerDashboard",
                    component: SellerDashboard,
                    meta: {
                        permission: 'manage_dashboard',
                        requiresAuth: true,
                        role: sellerRoles,
                        title: 'Dashboard'
                    },
                },
                {
                    path: "dashboard",
                    name: "seller_dashboard",
                    component: SellerDashboard,
                    meta: {
                        permission: 'manage_dashboard',
                        requiresAuth: true,
                        role: sellerRoles,
                        title: 'Dashboard'
                    },
                },
                {
                    path: "order_groups",
                    name: "SellerOrderGroups",
                    component: OrderGroups,
                    meta: {
                        permission: 'order_list',
                        role: sellerRoles,
                        title: 'Order Groups'
                    },
                },
                {
                    path: "orders",
                    name: "SellerOrders",
                    component: SellerOrders,
                    meta: {
                        permission: 'order_list',
                        role: sellerRoles,
                        title: 'Orders'
                    },
                },
                {
                    path: "self_pickup_orders",
                    name: "SellerSelfPickupOrders",
                    component: SelfPickupOrders,
                    meta: {
                        permission: 'self_pickup_order_list',
                        role: sellerRoles,
                        title: 'Self Pickup Orders'
                    },
                },
                {
                    path: "self_pickup_orders/view/:id",
                    name: "SellerViewSelfPickupOrder",
                    component: ViewSelfPickupOrder,
                    meta: {
                        permission: 'self_pickup_order_list',
                        role: sellerRoles,
                        title: 'Self Pickup Order View'
                    },
                },
                {
                    path: "orders/view/:id",
                    name: "SellerViewOrder",
                    component: SellerViewOrder,
                    meta: {
                        permission: 'order_list',
                        role: sellerRoles,
                        title: 'Order View'
                    },
                },
                {
                    // The old printable invoice page was removed (the order page prints the invoice PDF): old links
                    // (/seller/orders/invoice/:id and the older /seller/seller/orders/invoice/:id) open the order.
                    path: "orders/invoice/:id",
                    redirect: to => ({ name: 'SellerViewOrder', params: { id: to.params.id } }),
                },
                {
                    path: "seller/orders/invoice/:id",
                    redirect: to => ({ name: 'SellerViewOrder', params: { id: to.params.id } }),
                },
                {
                    path: "seller/product_info/:type",
                    name: "SellerProductInfo",
                    component: ProductInfo,
                    meta: {
                        permission: 'manage_dashboard',
                        role: sellerRoles,
                        title: 'Product Info'

                    },
                },
                {
                    path: "categories",
                    name: "SellerCategories",
                    component: ManageCategories,
                    meta: {
                        permission: 'category_list',
                        role: sellerRoles,
                        title: 'Categories'
                    },
                },

                {
                    path: "manage_products",
                    name: "SellerManageProducts",
                    component: SellerProducts,
                    meta: {
                        permission: 'product_list',
                        role: sellerRoles,
                        title: 'Products'
                    },
                },

                {
                    path: "manage_products/create",
                    name: "SellerCreateProduct",
                    component: SellerEditProduct,
                    meta: {
                        permission: 'product_create',
                        role: sellerRoles,
                        title: 'Add Product'
                    },

                },
                {
                    path: "manage_products/edit/:id",
                    name: "SellerEditProduct",
                    component: SellerEditProduct,
                    props: true,
                    meta: {
                        permission: 'product_update',
                        role: sellerRoles,
                        title: 'Product Edit'
                    },
                },
                {
                    path: "manage_products/view/:id",
                    name: "SellerViewProduct",
                    component: SellerViewProduct,
                    props: true,
                    meta: {
                        permission: 'product_list',
                        role: sellerRoles,
                        title: 'Product View'
                    },
                },
                {
                    path: "product_ratings/view/:id",
                    name: "SellerProductRatings",
                    component: SellerProductRatings,
                    props: true,
                    meta: {
                        permission: ['product_ratings', 'product_list'],
                        role: sellerRoles,
                        title: 'Product View'
                    },
                },
                {
                    path: "manage_products/clone/:id/:clone",
                    name: "SellerCloneProduct",
                    component: SellerCloneProduct,
                    props: true,
                    meta: {
                        permission: 'product_create',
                        role: sellerRoles,
                        title: 'Clone Product'

                    },
                },
                {
                    path: "manage_stock",
                    name: "SellerManageStock",
                    component: SellerManageStock,
                    props: true,
                    meta: {
                        permission: 'stock_management',
                        role: sellerRoles,
                        title: 'Stock Management'

                    },
                },
                {
                    path: "/seller/media",
                    name: "seller_media",
                    component: SellerMedia,
                    meta: {
                        permission: 'manage_media',
                        role: sellerRoles,
                        title: 'Media'
                    },
                },
                {
                    path: "/seller/taxes",
                    name: "seller_taxes",
                    component: Taxes,
                    meta: {
                        permission: 'taxes',
                        role: sellerRoles,
                        title: 'Taxes'
                    },
                },
                {
                    path: "/seller/brands",
                    name: "seller_brands",
                    component: Brands,
                    meta: {
                        permission: 'brands',
                        role: sellerRoles,
                        title: 'Brands'
                    },
                },
                {
                    path: "/seller/reels",
                    name: "seller_reels",
                    component: SellerReels,
                    meta: { permission: 'product_list', role: sellerRoles, title: 'Scroll & Shop' },
                },
                {
                    path: "/seller/stock_alerts",
                    name: "seller_stock_alerts",
                    component: StockAlerts,
                    props: { seller: true },
                    meta: {
                        permission: 'stock_management',
                        role: sellerRoles,
                        title: 'Stock Alerts'
                    },
                },
                {
                    path: "/seller/carts",
                    name: "seller_carts",
                    component: AbandonedCarts,
                    meta: {
                        permission: 'seller_cart_list',
                        role: sellerRoles,
                        title: 'Abandoned Carts'
                    },
                },
                {
                    path: "/seller/delivery_boy_requests",
                    name: "seller_delivery_boy_requests",
                    component: RegisteredDeliveryBoys, // shared page, seller mode
                    meta: {
                        permission: 'seller_delivery_request_list',
                        role: sellerRoles,
                        title: 'Delivery Boy Requests'
                    },
                },
                {
                    path: "/seller/delivery_boy_salary",
                    name: "seller_delivery_boy_salary",
                    component: DeliveryBoySalary,
                    meta: {
                        permission: 'seller_delivery_salary_list',
                        role: sellerRoles,
                        title: 'Delivery Boy Salary'
                    },
                },
                {
                    // Cash the seller's own delivery boys hold, and recording their hand-ins (admin page, seller mode)
                    path: "/seller/delivery_fleet/cash_collection",
                    name: "seller_delivery_fleet_cash_collection",
                    component: CashCollection,
                    meta: {
                        permission: 'seller_delivery_boy_list',
                        role: sellerRoles,
                        title: 'Delivery boy cash'
                    },
                },
                {
                    path: "/seller/my_delivery_fleet",
                    name: "seller_my_delivery_fleet",
                    component: DeliveryBoys, // shared page, seller mode
                    meta: {
                        permission: 'seller_delivery_boy_list',
                        role: sellerRoles,
                        title: 'My Delivery Boys'
                    },
                },
                {
                    path: "/seller/addons",
                    name: "seller_addons",
                    component: Addons,
                    meta: {
                        permission: 'addons',
                        role: sellerRoles,
                        title: 'Addons',
                        moduleOnly: [4]
                    },
                },
                {
                    path: "/seller/attributes",
                    name: "seller_attributes",
                    component: Attributes,
                    meta: {
                        permission: 'attributes',
                        role: sellerRoles,
                        title: 'Attributes'
                    },
                },
                {
                    path: "/seller/custom_fields",
                    name: "seller_custom_fields",
                    component: CustomFields,
                    meta: {
                        permission: 'seller_custom_field_list',
                        role: sellerRoles,
                        title: 'Custom Fields'
                    },
                },
                {
                    path: "bulk_upload",
                    name: "SellerBulkUpload",
                    component: BulkUpload,
                    props: true,
                    meta: {
                        permission: 'manage_product_bulk_upload',
                        role: sellerRoles,
                        title: 'Bulk Upload'
                    },
                },
                {
                    path: "bulk_update",
                    name: "SellerBulkUpdate",
                    component: BulkUpdate,
                    props: true,
                    meta: {
                        permission: 'seller_product_bulk_update',
                        role: sellerRoles,
                        title: 'Bulk Update'
                    },
                },
                {
                    // Seller reports: same pages, locked to the seller's own items by the API
                    path: "reports",
                    redirect: "/seller/reports/overview",
                },
                {
                    // Static path: matched before reports/:type
                    path: "reports/overview",
                    name: "SellerReportsOverview",
                    component: ReportsOverview,
                    meta: { permission: ['sales_reports', 'product_sales_reports', 'seller_pos_report'], role: sellerRoles, panel: 'seller', title: 'Reports' },
                },
                {
                    path: "reports/:type",
                    name: "SellerReport",
                    component: ReportPage,
                    meta: { permission: 'sales_reports', role: sellerRoles, panel: 'seller', title: 'Reports' },
                },
                {
                    path: "product_sales_reports",
                    name: "SellerProductSalesReports",
                    component: ProductSalesReports,
                    meta: {
                        permission: 'product_sales_reports',
                        role: sellerRoles,
                        title: 'Product Sales Reports'
                    }
                },
                {
                    path: "sales_reports",
                    name: "SellerSalesReports",
                    component: SalesReports,
                    meta: {
                        permission: 'sales_reports',
                        role: sellerRoles,
                        title: 'Sales Reports'
                    }
                },
                {
                    path: "scheduled_reports",
                    name: "SellerScheduledReports",
                    component: ScheduledReports,
                    meta: { permission: 'sales_reports', role: sellerRoles, panel: 'seller', title: 'Scheduled reports' },
                },
                {
                    path: "pos_reports",
                    name: "SellerPosReports",
                    component: PosReports,
                    meta: {
                        permission: 'seller_pos_report',
                        role: sellerRoles,
                        title: 'POS Reports'
                    }
                },
                {
                    path: "pos_registers",
                    name: "SellerPosRegisters",
                    component: SellerPosRegisters,
                    meta: {
                        permission: ['seller_pos_register_list', 'seller_pos_register_open'],
                        role: sellerRoles,
                        title: 'Cash Registers'
                    }
                },
                {
                    path: "pos_returns_report",
                    name: "SellerPosReturnsReport",
                    component: SellerPosReturnsReport,
                    meta: {
                        permission: 'seller_pos_report',
                        role: sellerRoles,
                        title: 'POS Returns Report'
                    }
                },
                {
                    path: "pos_user_reports",
                    name: "SellerPosUsersReport",
                    component: SellerPosUsersReport,
                    meta: {
                        ownerOnly: true,
                        role: sellerRoles,
                        title: 'POS Sales by User'
                    }
                },
                {
                    path: "users",
                    name: "SellerUsers",
                    component: SellerUsers,
                    meta: {
                        ownerOnly: true,
                        role: sellerRoles,
                        title: 'Seller Users'
                    }
                },
                {
                    path: "activity_logs",
                    name: "SellerActivityLogs",
                    component: SellerActivityLogs,
                    meta: {
                        ownerOnly: true,
                        role: sellerRoles,
                        title: 'Activity Log'
                    }
                },
                {
                    path: "roles",
                    name: "SellerRoles",
                    component: SellerRoles,
                    meta: {
                        ownerOnly: true,
                        role: sellerRoles,
                        title: 'Seller Roles'
                    }
                },
                {
                    path: "settings",
                    name: "Settings_setting",
                    component: SellerSettings,
                    meta: {
                        ownerOnly: true,
                        role: sellerRoles,
                        title: 'Settings'

                    },
                },

             {
                    path: "/seller/invoice_settings",
                    name: "SellerOwnInvoiceSettings",
                    component: InvoiceSettings,
                    meta: {
                        permission: ['seller_settings_view', 'seller_settings_update'],
                        role: sellerRoles,
                        title: 'Invoice & Receipt Settings',
                        invoiceScope: 'seller'
                    },
                },
             {
                    path: "/seller/shiprocket",
                    name: "SellerShiprocket",
                    component: SellerShiprocket,
                    meta: { permission: ['seller_settings_view', 'seller_settings_update'], role: sellerRoles, title: 'Shiprocket' },
                },
             {
                    // The old "Thermal print settings" page moved to Invoice & Receipt settings > POS Invoice.
                    path: "/seller/setting",
                    redirect: { path: "/seller/invoice_settings", query: { tab: "pos" } },
                },


                {
                    path: "return_requests",
                    name: "SellerReturnRequests",
                    component: SellerReturnRequests,
                    meta: {
                        permission: 'return_request_list',
                        role: sellerRoles,
                        title: 'Return Requests'
                    },
                },
                {
                    path: "point_of_sale",
                    name: "SellerPointOfSale",
                    component: SellerPointOfSale,
                    meta: {
                        permission: ['seller_pos_view', 'seller_pos_sell', 'seller_pos_order_update'],
                        role: sellerRoles,
                        title: 'Point of Sale'
                    },
                },
                {
                    path: "profile",
                    name: "SellerProfile",
                    component: SellerProfile,
                    meta: {
                        ownerOnly: true,
                        role: sellerRoles,
                        title: 'My Profile'
                    },
                },
                {
                    path: "/seller/seller_wallet_transactions",
                    name: "SellerWalletTransactions",
                    component: SellerWalletTransactions,
                    meta: {
                        permission: 'seller_wallet_list',
                        role: sellerRoles,
                        title: 'Wallet Transactions'
                    },
                },
                {
                    path: "/seller/notification_panel",
                    name: "SellerNotificationPanel",
                    component: NotificationPanel,
                    meta: {
                        // Own notifications (a seller user's: its seller's): every seller login, any role.
                        role: sellerRoles,
                        title: 'Notification'
                    },
                },
                {
                    path: "/seller/withdrawal_requests",
                    name: "SellerWithdrawalRequests",
                    component: WithdrawalRequests,
                    meta: {
                        permission: ['seller_withdrawal_list', 'seller_withdrawal_create'],
                        role: sellerRoles,
                        title: 'Withdrawal Requests'
                    },
                },

            ],
        },
        {
            path: "/delivery_boy/login",
            name: "delivery_boy_login",
            component: DeliveryBoyLogin,
            meta: {
                title: 'Delivery Boy Login'
            },
        },
        {
            path: "/delivery_boy/register",
            name: "delivery_boy_register",
            component: DeliveryBoyRegister,
            meta: {
                title: 'Delivery Boy Register'
            }
        },
        {
            path: "/delivery_boy/details",
            name: "delivery_boy_details",
            component: DeliveryBoyDetails,
            meta: {
                role: deliveryBoyRoles,
                title: 'Delivery Boy Details'
            }
        },


        {
            /* Here the name of the route is not usable. if you enable the name of this route then display the warning in the console.
            * [vue-router] Named Route 'delivery_boy' has a default child route. When navigating to this named route (:to="{name: 'delivery_boy'"),
            * the default child route will not be rendered. Remove the name from this route and use the name of the default child route for named links instead.
            * */

            path: "/delivery_boy",
            // name: "delivery_boy",
            component: TheContainerDeliveryBoy,
            children: [
                { path: "unauthorized", component: Unauthorized, meta: { requiresAuth: true, role: deliveryBoyRoles, title: 'Unauthorized' } },
                {
                    path: "chat",
                    name: "DeliveryBoyChat",
                    component: Chat,
                    meta: { requiresAuth: true, role: deliveryBoyRoles, title: 'Chat', chatApi: '/delivery_boy/chat', chatSide: 'delivery_boy' },
                },
                {
                    path: "",
                    name: "DeliveryBoyDashboard",
                    component: DeliveryBoyDashboard,
                    meta: {
                        requiresAuth: true,
                        role: deliveryBoyRoles,
                        title: 'Dashboard'
                    },
                },
                {
                    path: "dashboard",
                    name: "deliveryBoy_dashboard",
                    component: DeliveryBoyDashboard,
                    meta: {
                        requiresAuth: true,
                        role: deliveryBoyRoles,
                        title: 'Dashboard'
                    },
                },

                {
                    path: "orders",
                    name: "DeliveryBoyOrders",
                    component: DeliveryBoyOrders,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Orders'
                    },
                },
                {
                    path: "my_route",
                    name: "DeliveryBoyMyRoute",
                    component: DeliveryRoute,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'My Route'
                    },
                },
                {
                    path: "requested_orders",
                    name: "DeliveryBoyRequestedOrders",
                    component: DeliveryBoyRequestedOrders,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Requested Orders'
                    },
                },
                {
                    path: "return_requests",
                    name: "DeliveryBoyReturnRequests",
                    component: DeliveryBoyReturnRequests,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Return Requests'
                    },
                },
                {
                    path: "orders/view/:id",
                    name: "DeliveryBoyOrder",
                    component: DeliveryBoyOrder,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'View Orders'
                    },
                },
                {
                    path: "/delivery_boy/withdrawal_requests",
                    name: "DeliveryBoyWithdrawalRequests",
                    component: WithdrawalRequests,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Withdrawal Requests'
                    },
                },
                {
                    path: "/delivery_boy/notification_panel",
                    name: "DeliveryBoyNotificationPanel",
                    component: NotificationPanel,
                    meta: {
                        role: deliveryBoyRoles,
                        title: 'Notification'
                    },
                },
                {
                    // The old printable invoice page was removed: old links open the order.
                    path: "/delivery_boy/orders/invoice/:id",
                    redirect: to => ({ name: 'DeliveryBoyOrder', params: { id: to.params.id } }),
                },
                {
                    path: "fund_transfers",
                    name: "DeliveryBoyFundTransfers",
                    component: FundTransfers, // shared page, delivery boy mode
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Fund Transfers'
                    },
                },
                {
                    path: "cash_collection",
                    name: "DeliveryBoyCashCollection",
                    component: CashCollection, // shared page, delivery boy mode
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Delivery boy cash'
                    },
                },
                {
                    path: "Salary",
                    name: "DeliveryBoySalary",
                    component: DeliveryBoySalary,
                    meta: {
                        permission: 'salary_list',
                        role: deliveryBoyRoles,
                        title: 'Delivery Boy Salary'
                    },
                },

                {
                    path: "product_sales_reports",
                    name: "DeliveryBoyProductSalesReports",
                    component: ProductSalesReports,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Product Sales Report'
                    }
                },
                {
                    path: "sales_reports",
                    name: "DeliveryBoySalesReports",
                    component: SalesReports,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Sales Report'
                    }
                },
                {
                    path: "settings",
                    name: "DeliverySettings",
                    component: DeliverySettings,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Settings'

                    },
                },
                {
                    path: "profile",
                    name: "DeliveryProfile",
                    component: DeliveryProfile,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'My Profile'
                    },
                },
                {
                    path: "manage_products/view/:id",
                    name: "DeliveryBoyViewProduct",
                    component: DeliveryBoyViewProduct,
                    props: true,
                    meta: {
                        permission: 'order_list',
                        role: deliveryBoyRoles,
                        title: 'Product View'
                    },
                },
            ],
        },

        {
            path: "/login",
            name: "login",
            component: Login,
            meta: {
                title: 'Login'
            },
        },
        {
            path: "/forgot-password",
            name: "forgot_password",
            component: ForgotPassword,
            meta: {
                title: 'Forgot Password'
            },
        },
        {
            path: "/reset-password",
            name: "reset_password",
            component: ResetPassword,
            meta: {
                title: 'Reset Password'
            },
        },

        /*Other Pages*/

        { path: "/error_500", component: ServerError, meta: { title: 'Server Error' } },
        { path: "/:pathMatch(.*)*", component: PageNotFound, meta: { title: '404 Page Not Found' } }

    ];
}

