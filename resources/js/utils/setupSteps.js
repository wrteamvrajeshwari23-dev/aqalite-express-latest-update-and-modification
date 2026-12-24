// Labels and navigation for the setup checklist (GET /api/setup_progress), shared by the
// dashboard progress card and the Setup Checklist page. Text goes through vm.__() with an English
// fallback, so a language without these keys still reads well.

const STEPS = {
    module_management: ['Module management', 'At least one active module (Grocery, Pharmacy, …).', 'fas fa-cubes'],
    store_details: ['Store details', 'Store name, support email, support phone and logo.', 'fas fa-store'],
    store_address: ['Store address & map', 'Store address and map location; a Google Maps key when Google is the map provider.', 'fas fa-map-marker-alt'],
    currency: ['Currency', 'Currency symbol, currency code and decimal places for prices.', 'fas fa-coins'],
    date_time_zone: ['Date & time zone', 'Time zone, date format and time format.', 'fas fa-globe'],
    cities: ['Locations / cities', 'At least one delivery city. Sellers and delivery boys register against cities.', 'fas fa-city'],
    seller_settings: ['Seller settings', 'Seller commission. Seller registration stays closed until it is set.', 'fas fa-user-tie'],
    login_settings: ['Login settings', 'At least one customer sign-in method, and an OTP method when phone login is on.', 'fas fa-sign-in-alt'],
    firebase: ['Firebase', 'Firebase keys and service-account file for push notifications and phone OTP.', 'fas fa-fire'],
    payment_methods: ['Payment methods', 'At least one payment method switched on.', 'fas fa-credit-card'],
    theme: ['Theme settings', 'Optional. The default colours work as they are.', 'fas fa-paint-brush'],
    mail: ['Mail (SMTP)', 'Recommended. Needed for password reset and email notifications.', 'fas fa-envelope'],
    categories: ['Categories', 'At least one active main category in this module.', 'fas fa-th-large'],
    attributes: ['Attributes', 'At least one active attribute (size, weight, colour, …) in this module.', 'fas fa-tags'],
    time_slots: ['Delivery time slots', "Save this module's delivery settings; add a time slot when fixed time slots are on.", 'fas fa-clock'],
};

const MISSING = {
    active_module: 'No active module',
    app_name: 'Store name',
    support_email: 'Support email',
    support_number: 'Support phone',
    logo: 'Logo',
    store_address: 'Store address',
    map_latitude: 'Map location',
    map_longitude: 'Map location',
    google_place_api_key: 'Google Maps API key',
    currency: 'Currency symbol',
    currency_code: 'Currency code',
    decimal_point: 'Decimal places',
    system_timezone: 'Time zone',
    date_format: 'Date format',
    time_format: 'Time format',
    city: 'No city added',
    seller_commission: 'Seller commission',
    login_method: 'No sign-in method on',
    otp_method: 'No OTP method for phone login',
    firebase_apiKey: 'API key',
    projectId: 'Project ID',
    appId: 'App ID',
    messagingSenderId: 'Sender ID',
    service_account_file: 'Service account JSON file',
    payment_method: 'No payment method on',
    smtp_host: 'SMTP host',
    smtp_port: 'SMTP port',
    smtp_from_mail: 'From email',
    smtp_email_password: 'SMTP password',
    main_category: 'No main category',
    attribute: 'No attribute',
    delivery_settings_saved: 'Delivery settings not saved',
    time_slot: 'No active time slot',
};

export function setupTr(vm, key, fallback) {
    const v = vm.__(key);
    return v && v !== key ? v : fallback;
}

export function stepTitle(vm, item) {
    const s = STEPS[item.key];
    return setupTr(vm, 'setup_step_' + item.key, s ? s[0] : item.key);
}

export function stepDesc(vm, item) {
    const s = STEPS[item.key];
    return setupTr(vm, 'setup_step_' + item.key + '_desc', s ? s[1] : '');
}

export function stepIcon(item) {
    const s = STEPS[item.key];
    return s ? s[2] : 'fas fa-check';
}

// Readable "what is missing" labels, duplicates dropped (latitude + longitude = "Map location").
export function stepMissing(vm, item) {
    const out = [];
    (item.missing || []).forEach(k => {
        const label = setupTr(vm, 'setup_missing_' + k, MISSING[k] || k);
        if (!out.includes(label)) out.push(label);
    });
    return out;
}

export function currentModuleId() {
    return Number(localStorage.getItem('active_module_id') || 0) || null;
}

// Open a step's page. A step of another module switches the panel to that module first (same as
// the header module picker: store it, then load the page fresh so every request uses it).
export function openStep(vm, item) {
    const link = item.link || {};
    if (!link.path) return;
    if (item.scope === 'module' && item.module_id && Number(item.module_id) !== currentModuleId()) {
        localStorage.setItem('active_module_id', item.module_id);
        if (window.axios) window.axios.defaults.headers.common['X-Module-Id'] = item.module_id;
        const query = link.query ? '?' + new URLSearchParams(link.query).toString() : '';
        window.location.href = link.path + query;
        return;
    }
    vm.$router.push({ path: link.path, query: link.query || {} });
}
