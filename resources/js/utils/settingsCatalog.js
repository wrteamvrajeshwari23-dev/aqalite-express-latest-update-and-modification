// Every Settings page / Store Settings section in one grouped list, shared by the Settings hub
// (/system_settings) and the command palette (Ctrl/Cmd + K). Pass the calling component (vm) for
// translations. Visibility: canSeeSetting(vm, card) — same rule as the sidebar.

export function settingsCatalog(vm) {
    const tr = (key, fallback) => { const v = vm.__(key); return v && v !== key ? v : fallback; };
    const section = (key, icon, descKey, descFallback, titleKey) => ({
        key: 'section_' + key,
        title: vm.__(titleKey || key),
        desc: tr(descKey, descFallback),
        icon,
        to: { path: '/store_settings', query: { section: key } },
        permission: 'manage_store_settings',
    });
    const page = (key, title, url, permission, icon, descKey, descFallback) => ({
        key,
        title,
        desc: tr(descKey, descFallback),
        icon,
        to: url,
        permission,
    });
    // Grouped by topic: every card holds the fields that belong to that topic only.
    return [
        {
            key: 'store', title: tr('settings_group_store', 'Store'),
            cards: [
                section('store_setting', 'fas fa-store', 'store_setting_desc', 'Store name, support contacts, logos and copyright text.'),
                section('address_setting', 'fas fa-map-marker-alt', 'store_address_settings_desc', 'Store address, map location and the map provider with its API keys.'),
                section('currency_setting', 'fas fa-coins', 'currency_setting_desc', 'Currency symbol, currency code and the decimal places used for every price.'),
                section('regional_setting', 'fas fa-globe', 'regional_setting_desc', 'Time zone, date and time formats, and the default country code for phone numbers.'),
                page('languages', vm.__('languages'), '/languages', 'language_list', 'fas fa-language', 'languages_settings_desc', 'Panel, app and website languages and their translations.'),
                page('countries', vm.__('manage_countries'), '/countries', 'country_list', 'fas fa-flag', 'countries_settings_desc', 'Countries with their phone codes, used for addresses and phone numbers.'),
            ],
        },
        {
            key: 'selling', title: tr('settings_group_selling', 'Selling'),
            cards: [
                section('cart_setting', 'fas fa-shopping-cart', 'cart_setting_desc', 'Cart limits, minimum order amount, refunds and abandoned-cart reminders.'),
                section('product_setting', 'fas fa-boxes', 'product_setting_desc', 'Low stock alerts, category levels and product ratings.'),
                page('payment_methods', vm.__('payment_methods'), '/payment_methods', 'manage_payment_methods', 'fas fa-credit-card', 'payment_methods_desc', 'Turn payment gateways on or off and enter their credentials and currency.'),
                page('taxes', vm.__('taxes'), '/settings/tax', 'taxes', 'fas fa-percent', 'taxes_settings_desc', 'Tax rates and how tax is charged on products.'),
                page('additional_charges', vm.__('additional_charge'), '/additional_charges', 'additional_charges_list', 'fas fa-receipt', 'additional_charge_desc', 'Extra charges (packaging, handling, etc.) added to orders at checkout.'),
                page('invoice_settings', tr('invoice_settings', 'Invoice & Receipt Settings'), '/invoice_settings', 'manage_store_settings', 'fas fa-file-invoice', 'invoice_settings_card_desc', 'Invoice and delivery receipt layout: paper size, logo, colours, notes, tax summary and signature. Defaults for sellers.'),
                section('seller_setting', 'fas fa-user-tie', 'seller_setting_desc', 'One-seller cart and self pickup.'),
                section('login_setting', 'fas fa-sign-in-alt', 'login_setting_desc', 'Sign-in methods available to customers.'),
                section('refer_earn_setting', 'fas fa-gift', 'refer_earn_setting_desc', 'Referral rewards for customers who invite new users.'),
            ],
        },
        {
            key: 'delivery', title: tr('settings_group_delivery', 'Delivery'),
            cards: [
                page('delivery_settings', vm.__('delivery_settings'), '/delivery_settings', 'delivery_settings', 'fas fa-clock', 'time_slot_config_desc', 'Turn delivery time slots on or off and choose how customers pick a delivery time.'),
                page('delivery_boy_assignment', tr('delivery_boy_assignment', 'Delivery Boy Assignment'), '/auto-assign-settings', 'seller_delivery_boys', 'fas fa-motorcycle', 'delivery_boy_assignment_desc', 'How orders are given to delivery boys: manual, or automatic by distance and load.'),
            ],
        },
        {
            key: 'channels', title: tr('settings_group_channels', 'Apps & Website'),
            cards: [
                section('app_setting', 'fas fa-mobile-alt', 'app_setting_desc', 'App store links and version control for the customer, seller and delivery boy apps.'),
                page('deeplink_settings', vm.__('deeplink_settings'), '/deeplink-settings', 'deeplink_settings', 'fas fa-link', 'deeplink_settings_desc', 'Deeplink configuration used by the website and the mobile apps to open in-app screens.'),
                page('general_web_settings', vm.__('general_web_settings'), '/general_settings', 'general_settings', 'fas fa-globe-asia', 'general_web_settings_desc', 'Website header, footer, app download section and other web content.'),
                page('seo_settings', vm.__('seo_settings'), '/seo-settings', 'seo_settings_list', 'fas fa-search', 'seo_settings_desc', 'Meta titles, descriptions and keywords used by search engines.'),
                page('maintenance_mode', tr('maintenance_mode', 'Maintenance Mode'), '/maintenance_mode', 'manage_store_settings', 'fas fa-tools', 'maintenance_mode_card_desc', 'Take the website, customer, seller or delivery boy app offline with a message and an optional schedule.'),
                page('social_media', vm.__('social_media'), '/social_media', 'manage_social_media_list', 'fas fa-share-alt', 'social_media_desc', 'Social media links shown in the website footer.'),
            ],
        },
        {
            key: 'content', title: tr('settings_group_content_policies', 'Content & Policies'),
            cards: [
                page('contact_us', vm.__('contact_us'), '/contact_us', 'manage_contact_us', 'fas fa-address-book', 'contact_us_desc', 'Contact details shown on the Contact Us page of your store, per language.'),
                page('about_us', vm.__('about_us'), '/about_us', 'manage_about_us', 'fas fa-info-circle', 'about_us_desc', 'Content shown on the About Us page of your store, per language.'),
                page('customer_policies', vm.__('customer_policies'), '/privacy_policy', 'manage_privacy_policy', 'fas fa-user-shield', 'customer_policies_desc', 'Customer-facing policies shown in the app and website, per language.'),
                page('seller_policies', vm.__('policies_seller'), '/privacy_policy_seller', 'manage_privacy_policy_seller_app', 'fas fa-file-contract', 'seller_policies_desc', 'Privacy policy and terms that sellers accept, per language.'),
                page('delivery_boy_policies', vm.__('delivery_boy_policies'), '/privacy_policy_delivery_boy', 'manage_privacy_policy_delivery_boy', 'fas fa-shield-alt', 'delivery_boy_policies_desc', 'Privacy policy and terms that delivery boys accept, per language.'),
            ],
        },
        {
            key: 'communication', title: tr('settings_group_communication', 'Communication'),
            cards: [
                section('smtp_mail_setting', 'fas fa-envelope', 'smtp_mail_setting_desc', 'Mail server used to send emails, plus a test email.'),
                { ...page('sms_settings', vm.__('sms_settings'), '/sms-settings', 'sms_settings', 'fas fa-sms', 'sms_settings_desc', 'SMS gateway (Twilio, MSG91, Fast2SMS or 2Factor) used for verification codes and order SMS.'), role: true },
                page('ai_settings', vm.__('ai_settings'), '/ai-settings', 'ai_settings', 'fas fa-robot', 'ai_settings_desc', 'AI service and model (OpenAI, Claude, Gemini, Groq, DeepSeek, ...) for chat replies, blogs and translations.'),
                page('videos_and_reels', vm.__('videos_and_reels'), '/video-settings', 'manage_reels', 'fas fa-film', 'videos_and_reels_desc', 'Product videos in the image slider, and Scroll & Shop per module: on / off, size, length and aspect ratio.'),
                page('rewards', vm.__('rewards'), '/rewards/spin_wheel', 'manage_rewards', 'fas fa-trophy', 'rewards_desc', 'Spin the wheel and scratch cards: how customers earn them, the prizes, chances and daily budgets.'),
                page('chat_settings', vm.__('chat_settings'), '/chat-settings', 'chat_settings', 'fas fa-comments', 'chat_settings_desc', 'Which chats are on, how long order chats stay open, images and AI reply suggestions.'),
                page('firebase_settings', vm.__('firebase_settings'), '/firebase-settings', 'manage_Notification_settings', 'fas fa-fire', 'firebase_settings_desc', 'Firebase project keys and service-account file used for push notifications and phone login.'),
                page('notification_templates', vm.__('notification_templates'), '/notification-templates', 'manage_Notification_settings', 'fas fa-bell', 'notification_templates_desc', 'Title and message of the push notifications sent for each event.'),
                page('email_templates', vm.__('email_templates'), '/email_templates', 'email_templates', 'fas fa-envelope-open-text', 'email_templates_desc', 'Subject and text of the emails sent for each event.'),
                page('notification_settings', vm.__('notification_settings'), '/notification_settings', 'manage_Notification_settings', 'fas fa-sliders-h', 'notification_settings_desc', 'Turn mail, SMS and push on or off for each notification and audience.'),
                page('sms_templates', vm.__('sms_templates'), '/sms-templates', 'sms_templates_list', 'fas fa-comment-dots', 'sms_templates_desc', 'Text of the SMS messages sent for OTP and order updates.'),
                page('realtime_settings', tr('realtime_settings', 'Realtime Settings'), '/realtime-settings', 'realtime_settings', 'fas fa-bolt', 'realtime_settings_desc', 'Choose how realtime order-offer alerts reach delivery boys; only the selected driver is used.'),
            ],
        },
        {
            key: 'integrations', title: tr('settings_group_integrations', 'Integrations'),
            cards: [
                page('addons', tr('plugin_addons', 'Add-ons'), '/plugins', 'manage_plugins', 'fas fa-puzzle-piece', 'addons_desc', 'Install paid add-ons such as Shiprocket shipping with their purchase code, switch them on or off and change their settings.'),
                page('external_storage', tr('external_storage', 'External Storage'), '/external-storage', 'manage_store_settings', 'fas fa-cloud-upload-alt', 'external_storage_desc', 'Store uploaded images and files in an S3-compatible bucket instead of this server.'),
                section('third_party_api_credentials', 'fas fa-key', 'third_party_api_credentials_desc', 'AI content key used to write product descriptions and translations.'),
            ],
        },
        {
            key: 'system', title: tr('settings_group_system', 'System'),
            cards: [
                page('system_status', tr('system_status', 'System Status'), '/system_status', 'manage_store_settings', 'fas fa-heartbeat', 'system_status_desc', 'Health of the scheduler, queue, storage, disk, mail, SMS, Firebase and server settings.'),
                page('setup_checklist', tr('setup_checklist', 'Setup Checklist'), '/setup_checklist', 'manage_store_settings', 'fas fa-tasks', 'setup_checklist_desc', 'Minimum settings and data each module needs before sellers, delivery boys and customers can start.'),
                section('announcement_setting', 'fas fa-bullhorn', 'announcement_setting_desc', 'The scrolling notice at the top of the admin and seller panels.'),
                page('clear_cache', tr('clear_system_cache', 'Clear System Cache'), { path: '/system_settings', query: { action: 'clear_cache' } }, 'manage_store_settings', 'fas fa-broom', 'clear_system_cache_desc', 'Clear cached settings, translations, config, routes and views so saved changes show up right away.'),
                { ...page('system_logs', tr('system_logs', 'Logs'), '/logs', null, 'fas fa-file-alt', 'system_logs_desc', 'Application logs by date, and the admin activity log: who changed what, and panel sign-ins.'), role: true },
                { ...page('cron_jobs', tr('cron_jobs', 'Cron Jobs'), '/cron_jobs', null, 'fas fa-clock', 'cron_jobs_desc', 'Cron and queue worker setup, the scheduled tasks with Run now, and the background jobs.'), role: true },
                { ...page('database_backup', tr('database_backup', 'Database Backup'), '/database_backup', null, 'fas fa-database', 'database_backup_desc', 'Create, download and delete database backups (the newest 10 are kept).'), role: true },
                page('system_registration', vm.__('system_registration'), '/purchase_code', 'manage_system_registration', 'fas fa-certificate', 'purchase_code_desc', 'Register this installation with your purchase code to unlock updates and support.'),
                page('system_updater', vm.__('system_updater'), '/system_updater', 'manage_system_updater', 'fas fa-sync-alt', 'system_updater_desc', 'Review the changes in this release, then update the system.'),
            ],
        },
    ];
}

// Every page a Settings card opens (paths only, e.g. /languages, /cron_jobs), for the shared page header: on these
// pages it shows "← Settings" and the breadcrumb Dashboard > Settings > page, so going back leads to Settings.
let settingsPaths = null;
export function isSettingsPage(path) {
    if (!settingsPaths) {
        const stub = { __: k => k, $can: () => true, $role: () => true, $mainSuperAdmin: () => true };
        settingsPaths = new Set();
        settingsCatalog(stub).forEach(g => g.cards.forEach(c => {
            const to = typeof c.to === 'string' ? c.to : c.to && c.to.path;
            if (to && to !== '/system_settings' && to !== '/store_settings') settingsPaths.add(to.replace(/\/+$/, ''));
        }));
    }
    return settingsPaths.has(String(path || '').replace(/\/+$/, ''));
}

export function canSeeSetting(vm, card) {
    return card.role ? vm.$mainSuperAdmin() : !!(card.permission && vm.$can(card.permission));
}
