// Seller users: logins a seller creates for its people (Seller users / Seller roles pages). They sign in on the normal
// seller login and use the seller panel as the seller, limited to their Seller role's permissions. The server enforces
// the same rules (App\Support\SellerUserAccess); this only hides what they may not open and picks their landing page.

// The signed-in login is a seller user: flag from the login answer, else the page flag from welcome.blade.php.
export function isSellerUser(user) {
    if (user && typeof user.is_seller_user === 'boolean') return user.is_seller_user;
    return window.IsSellerUser === true;
}

// Permission names of the signed-in login (array), from the page (welcome.blade.php) or the login answer.
export function userPermissions(user) {
    let list = window.UserPermissions;
    if (typeof list === 'string') {
        try { list = JSON.parse(list); } catch (e) { list = null; }
    }
    if (!Array.isArray(list) && user) list = user.permissions || user.allPermissions;
    return Array.isArray(list) ? list : [];
}

// May a seller user use something guarded by `permission` (a name or a list: any one)? Owners and admins: always.
export function sellerUserCan(permission, user) {
    if (!isSellerUser(user)) return true;
    if (!permission) return true;
    const held = userPermissions(user);
    const wanted = Array.isArray(permission) ? permission : [permission];
    return wanted.some(p => held.indexOf(p) !== -1);
}

// Point of Sale: any of these opens it.
export const POS_PERMISSIONS = ['seller_pos_view', 'seller_pos_sell', 'seller_pos_order_update'];

// Landing pages of a seller user, in order: the first one its role allows.
const LANDING = [
    ['/seller/dashboard', ['manage_dashboard']],
    ['/seller/point_of_sale', POS_PERMISSIONS],
    ['/seller/orders', ['order_list']],
    ['/seller/self_pickup_orders', ['self_pickup_order_list']],
    ['/seller/manage_products', ['product_list']],
    ['/seller/manage_products/create', ['product_create']],
    ['/seller/pos_registers', ['seller_pos_register_list', 'seller_pos_register_open']],
    ['/seller/return_requests', ['return_request_list']],
    ['/seller/carts', ['seller_cart_list']],
    ['/seller/categories', ['category_list']],
    ['/seller/manage_stock', ['stock_management']],
    ['/seller/media', ['manage_media']],
    ['/seller/taxes', ['taxes']],
    ['/seller/brands', ['brands']],
    ['/seller/addons', ['addons']],
    ['/seller/attributes', ['attributes']],
    ['/seller/custom_fields', ['seller_custom_field_list']],
    ['/seller/bulk_upload', ['manage_product_bulk_upload']],
    ['/seller/bulk_update', ['seller_product_bulk_update']],
    ['/seller/delivery_boy_requests', ['seller_delivery_request_list']],
    ['/seller/my_delivery_fleet', ['seller_delivery_boy_list']],
    ['/seller/delivery_boy_salary', ['seller_delivery_salary_list']],
    ['/seller/withdrawal_requests', ['seller_withdrawal_list', 'seller_withdrawal_create']],
    ['/seller/seller_wallet_transactions', ['seller_wallet_list']],
    ['/seller/reports', ['sales_reports']],
    ['/seller/product_sales_reports', ['product_sales_reports']],
    ['/seller/pos_reports', ['seller_pos_report']],
    ['/seller/invoice_settings', ['seller_settings_view', 'seller_settings_update']],
];

// First seller page this login may open (owners: the dashboard); null when the role allows no page at all.
export function sellerLandingPath(user) {
    if (!isSellerUser(user)) return '/seller/dashboard';
    const hit = LANDING.find(([, perms]) => sellerUserCan(perms, user));
    return hit ? hit[0] : null;
}
